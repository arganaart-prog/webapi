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
     * @return array{place_name: string, area: string, source_url: string}|null
     */
    public function resolve(string $destination): ?array
    {
        $query = $this->searchQuery($destination);
        if ($query === '') {
            return null;
        }

        $cacheKey = 'osm_place_search_'.hash(
            'sha256',
            (string) config('services.openstreetmap.nominatim_url').'|'.mb_strtolower($query)
        );
        $result = Cache::remember($cacheKey, now()->addDays(7), fn (): ?array => $this->search($query));
        if (!is_array($result) || !($result['resolved'] ?? false)) {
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
            'place_name' => $placeName,
            'area' => $result['area'],
            'source_url' => $result['source_url'],
        ];
    }

    private function searchQuery(string $destination): string
    {
        $query = trim(preg_replace('/\s+/u', ' ', $destination) ?? '');
        if ($query === '' || mb_strlen($query) > 120) {
            return '';
        }

        if (preg_match(
            '/\b(?:alamat|jalan|jl\.?|gang|gg\.?|rt|rw|nomor|no\.?|blok|perumahan|perum|komplek|kompleks|rumah(?!\s+sakit))\b/iu',
            $query
        ) === 1) {
            return '';
        }

        $query = self::QUERY_ALIASES[$this->aliasKey($query)] ?? $query;
        $query = preg_replace('/\b(?:no\.?|nomor|rt|rw)\s*[:#]?\s*\d[\w\/-]*/iu', ' ', $query) ?? $query;
        $query = preg_replace('/(?<!\p{L})\d{1,5}(?!\p{L})/u', ' ', $query) ?? $query;

        return trim(preg_replace('/\s+/u', ' ', $query) ?? '');
    }

    private function aliasKey(string $value): string
    {
        $normalized = mb_strtolower(trim($value));

        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $normalized) ?? $normalized);
    }

    /**
     * @return array{resolved: bool, place_name?: string, area?: string, source_url?: string}|null
     */
    private function search(string $query): ?array
    {
        try {
            return Cache::lock('osm_nominatim_request_lock', 15)->block(10, function () use ($query): array {
                $lastRequestAt = Cache::get('osm_nominatim_last_request_at');
                if (is_numeric($lastRequestAt)) {
                    $remainingMicroseconds = 1_000_000 - (int) ((microtime(true) - (float) $lastRequestAt) * 1_000_000);
                    if ($remainingMicroseconds > 0) {
                        usleep($remainingMicroseconds);
                    }
                }

                Cache::put('osm_nominatim_last_request_at', microtime(true), now()->addMinute());

                $response = Http::acceptJson()
                    ->withHeaders([
                        'User-Agent' => sprintf(
                            '%s location resolver (%s)',
                            config('app.name', 'Floragate'),
                            config('app.url')
                        ),
                        'Referer' => config('app.url'),
                    ])
                    ->timeout(8)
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
        } catch (ConnectionException|RequestException $exception) {
            Log::warning('OpenStreetMap location search failed.', [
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

    /**
     * @param array<int, mixed> $results
     * @return array{resolved: bool, place_name?: string, area?: string, source_url?: string}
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
                'province' => is_string($address['state'] ?? null)
                    ? trim($address['state'])
                    : '',
                'source_url' => $this->openStreetMapUrl($result),
            ];
        }

        if ($matchingResults === [] || $hasUnlocatedMatch) {
            return ['resolved' => false];
        }

        $areas = collect($matchingResults)
            ->pluck('area')
            ->map(fn (string $area): string => $this->areaComparisonKey($area))
            ->unique()
            ->values();
        $provinces = collect($matchingResults)
            ->pluck('province')
            ->map(fn (string $province): string => mb_strtolower($province))
            ->unique()
            ->values();

        if ($areas->count() !== 1 || $provinces->count() > 1) {
            return ['resolved' => false];
        }

        $bestResult = $matchingResults[0];
        return ['resolved' => true] + $bestResult;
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

    private function areaComparisonKey(string $area): string
    {
        $normalized = mb_strtolower(trim($area));

        return preg_replace('/^kota\s+/u', '', $normalized) ?? $normalized;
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
