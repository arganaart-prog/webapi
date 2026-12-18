<?php

namespace App\Services\Location;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenStreetMapLocationService
{
    private const QUERY_ALIASES = [
        'its' => 'Institut Teknologi Sepuluh Nopember',
        'ub' => 'Universitas Brawijaya',
        'univ brawijaya' => 'Universitas Brawijaya',
        'kampus ub' => 'Universitas Brawijaya',
    ];

    /**
     * @return array{resolution: 'resolved', place_name: string, area: string, full_address: string, source_url: string}|array{resolution: 'ambiguous', candidates: array<int, array{place_name: string, area: string, province: string}>}|null
     */
    public function resolve(string $destination): ?array
    {
        $query = $this->searchQuery($destination);
        if ($query === '') {
            return null;
        }

        $cacheKey = 'osm_place_search_v2_'.hash(
            'sha256',
            (string) config('services.openstreetmap.nominatim_url').'|'.mb_strtolower($query)
        );
        $result = Cache::remember($cacheKey, now()->addDays(7), fn (): ?array => $this->search($query));
        if (!is_array($result)) {
            return null;
        }
        if (($result['resolution'] ?? null) === 'ambiguous') {
            return $result;
        }
        if (($result['resolution'] ?? null) !== 'resolved') {
            return null;
        }

        $requestedName = trim($destination);
        $aliasKey = $this->aliasKey($requestedName);
        $alias = self::QUERY_ALIASES[$aliasKey] ?? null;
        $placeName = $result['place_name'];
        if ($alias !== null && mb_strtolower($alias) !== mb_strtolower($requestedName)) {
            $aliasLabel = match ($aliasKey) {
                'its' => 'ITS',
                'ub' => 'UB',
                default => $requestedName,
            };
            $placeName = $alias.' ('.$aliasLabel.')';
        }

        return [
            'resolution' => 'resolved',
            'place_name' => $placeName,
            'area' => $result['area'],
            'full_address' => $result['full_address'],
            'source_url' => $result['source_url'],
        ];
    }

    /**
     * @return array{place_name: string, area: string, full_address: string, source_url: string}|null
     */
    public function resolveCoordinates(float $latitude, float $longitude): ?array
    {
        if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            return null;
        }

        $reverseUrl = (string) config('services.openstreetmap.nominatim_reverse_url');
        $cacheKey = 'osm_reverse_v1_'.hash(
            'sha256',
            $reverseUrl.'|'.number_format($latitude, 5, '.', '').'|'.number_format($longitude, 5, '.', '')
        );

        return Cache::remember($cacheKey, now()->addDays(7), function () use (
            $latitude,
            $longitude,
            $reverseUrl
        ): ?array {
            $result = $this->requestNominatim(
                'reverse:'.number_format($latitude, 5, '.', '').','.number_format($longitude, 5, '.', ''),
                function () use ($latitude, $longitude, $reverseUrl): ?array {
                    $response = $this->nominatimRequest()
                        ->get($reverseUrl, [
                            'lat' => $latitude,
                            'lon' => $longitude,
                            'format' => 'jsonv2',
                            'addressdetails' => 1,
                            'zoom' => 18,
                            'accept-language' => 'id',
                        ]);
                    $response->throw();
                    $data = $response->json();

                    if (!is_array($data)) {
                        return null;
                    }

                    $address = is_array($data['address'] ?? null) ? $data['address'] : [];
                    $area = $this->administrativeArea($address);
                    $displayName = is_string($data['display_name'] ?? null)
                        ? trim($data['display_name'])
                        : '';
                    if ($area === null || $displayName === '') {
                        return null;
                    }

                    $placeName = is_string($data['name'] ?? null) ? trim($data['name']) : '';
                    if ($placeName === '') {
                        $placeName = trim(explode(',', $displayName, 2)[0]);
                    }

                    return [
                        'place_name' => $placeName !== '' ? $placeName : $area,
                        'area' => $area,
                        'full_address' => $displayName,
                        'source_url' => $this->openStreetMapUrl($data),
                    ];
                }
            );

            return is_array($result) ? $result : null;
        });
    }

    private function searchQuery(string $destination): string
    {
        $query = trim(preg_replace('/\s+/u', ' ', $destination) ?? '');
        if ($query === '' || mb_strlen($query) > 120) {
            return '';
        }

        return self::QUERY_ALIASES[$this->aliasKey($query)] ?? $query;
    }

    private function aliasKey(string $value): string
    {
        $normalized = mb_strtolower(trim($value));

        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $normalized) ?? $normalized);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function search(string $query): ?array
    {
        return $this->requestNominatim($query, function () use ($query): array {
            $response = $this->nominatimRequest()
                ->get((string) config('services.openstreetmap.nominatim_url'), [
                    'q' => $query.', Indonesia',
                    'format' => 'jsonv2',
                    'addressdetails' => 1,
                    'namedetails' => 1,
                    'limit' => 5,
                    'countrycodes' => 'id',
                    'accept-language' => 'id',
                ]);
            $response->throw();
            $results = $response->json();

            return $this->selectResult(is_array($results) ? $results : [], $query);
        });
    }

    /**
     * @param array<int, mixed> $results
     * @return array<string, mixed>
     */
    private function selectResult(array $results, string $query): array
    {
        $matchingResults = [];
        $needle = mb_strtolower($query);
        $hasUnlocatedMatch = false;

        foreach ($results as $result) {
            if (!is_array($result)) {
                continue;
            }

            $displayName = is_string($result['display_name'] ?? null) ? $result['display_name'] : '';
            $placeName = is_string($result['name'] ?? null) ? trim($result['name']) : '';
            if ($placeName === '') {
                $displayNameParts = explode(',', $displayName, 2);
                $placeName = trim($displayNameParts[0] ?? '');
            }
            if ($placeName === '' || !str_contains(mb_strtolower($placeName.' '.$displayName), $needle)) {
                continue;
            }

            $address = is_array($result['address'] ?? null) ? $result['address'] : [];
            $area = $this->administrativeArea($address);
            if ($area === null) {
                $hasUnlocatedMatch = true;
                continue;
            }

            $matchingResults[] = [
                'place_name' => $placeName,
                'area' => $area,
                'full_address' => $displayName,
                'province' => is_string($address['state'] ?? null)
                    ? trim($address['state'])
                    : '',
                'source_url' => $this->openStreetMapUrl($result),
            ];
        }

        if ($matchingResults === []) {
            return ['resolution' => 'not_found'];
        }

        $distinctResults = collect($matchingResults)
            ->unique(fn (array $result): string => mb_strtolower(
                $result['place_name'].'|'.$result['area'].'|'.$result['province']
            ))
            ->values();
        if ($distinctResults->count() > 1 || $hasUnlocatedMatch) {
            return [
                'resolution' => 'ambiguous',
                'candidates' => $distinctResults
                    ->map(fn (array $result): array => [
                        'place_name' => $result['place_name'],
                        'area' => $result['area'],
                        'province' => $result['province'],
                    ])
                    ->all(),
            ];
        }

        return ['resolution' => 'resolved'] + $distinctResults->first();
    }

    private function requestNominatim(string $query, \Closure $request): ?array
    {
        try {
            return Cache::lock('osm_nominatim_request_lock', 15)->block(10, function () use ($query, $request): ?array {
                $lastRequestAt = Cache::get('osm_nominatim_last_request_at');
                if (is_numeric($lastRequestAt)) {
                    $remainingMicroseconds = 1_000_000 - (int) ((microtime(true) - (float) $lastRequestAt) * 1_000_000);
                    if ($remainingMicroseconds > 0) {
                        usleep($remainingMicroseconds);
                    }
                }

                Cache::put('osm_nominatim_last_request_at', microtime(true), now()->addMinute());

                return $request();
            });
        } catch (ConnectionException|RequestException $exception) {
            Log::warning('OpenStreetMap location request failed.', [
                'exception' => $exception::class,
                'query_hash' => hash('sha256', mb_strtolower($query)),
            ]);

            return null;
        } catch (LockTimeoutException $exception) {
            Log::notice('OpenStreetMap location search was deferred by the shared rate limit.', [
                'query_hash' => hash('sha256', mb_strtolower($query)),
            ]);

            return null;
        }
    }

    private function nominatimRequest(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::acceptJson()
            ->withHeaders([
                'User-Agent' => sprintf(
                    '%s location resolver (%s)',
                    config('app.name', 'Floragate'),
                    config('app.url')
                ),
                'Referer' => config('app.url'),
            ])
            ->timeout(8);
    }

    private function administrativeArea(array $address): ?string
    {
        foreach (['city', 'town', 'municipality', 'county', 'state_district'] as $key) {
            $value = $address[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    private function openStreetMapUrl(array $result): string
    {
        $latitude = $result['lat'] ?? null;
        $longitude = $result['lon'] ?? null;
        if (!is_numeric($latitude) || !is_numeric($longitude)) {
            return 'https://www.openstreetmap.org/';
        }

        return sprintf(
            'https://www.openstreetmap.org/?mlat=%s&mlon=%s#map=17/%s/%s',
            $latitude,
            $longitude,
            $latitude,
            $longitude
        );
    }
}
