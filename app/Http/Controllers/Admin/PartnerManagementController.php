<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PartnerStatus;
use App\Http\Controllers\Controller;
use App\Models\Partner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PartnerManagementController extends Controller
{
    public function index(Request $request): View
    {
        $partners = Partner::query()
            ->withCount([
                'partnerProducts',
                'partnerProducts as delivery_eligible_offers_count' => fn ($query) => $query
                    ->published()
                    ->whereJsonLength('service_areas', '>', 0),
            ])
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim((string) $request->input('search'));
                $query->where(function ($searchQuery) use ($search) {
                    $searchQuery->where('business_name', 'like', "%{$search}%")
                        ->orWhere('contact_person', 'like', "%{$search}%")
                        ->orWhere('whatsapp_number', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->orderBy('business_name')
            ->paginate(15)
            ->withQueryString();

        return view('admin.partners.index', [
            'partners' => $partners,
            'statuses' => ['active', 'inactive', 'pending', 'suspended'],
        ]);
    }

    public function create(): View
    {
        return view('admin.partners.form', [
            'partner' => new Partner(['status' => PartnerStatus::Active]),
            'heading' => 'Tambah mitra',
            'action' => route('admin.partners.store'),
            'method' => 'POST',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedData($request);
        $partner = Partner::create($this->attributes($data));

        return redirect()
            ->route('admin.partners.edit', $partner)
            ->with('success', 'Mitra berhasil dibuat.');
    }

    public function edit(Partner $partner): View
    {
        return view('admin.partners.form', [
            'partner' => $partner,
            'heading' => 'Edit mitra',
            'action' => route('admin.partners.update', $partner),
            'method' => 'PUT',
        ]);
    }

    public function update(Request $request, Partner $partner): RedirectResponse
    {
        $data = $this->validatedData($request, $partner);
        $partner->update($this->attributes($data));

        return redirect()
            ->route('admin.partners.edit', $partner)
            ->with('success', 'Data mitra berhasil diperbarui.');
    }

    public function destroy(Partner $partner): RedirectResponse
    {
        if ($partner->partnerProducts()->exists()
            || $partner->stockRequests()->exists()
            || $partner->stockResponses()->exists()
            || $partner->orders()->exists()) {
            return redirect()
                ->route('admin.partners.index')
                ->with('error', 'Mitra tidak dapat dihapus permanen karena masih memiliki penawaran atau riwayat transaksi.');
        }

        $partner->forceDelete();

        return redirect()
            ->route('admin.partners.index')
            ->with('success', 'Mitra berhasil dihapus permanen.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request, ?Partner $partner = null): array
    {
        $request->merge([
            'whatsapp_number' => $this->normalizeWhatsapp((string) $request->input('whatsapp_number')),
            'service_areas' => $this->splitList((string) $request->input('service_areas')),
        ]);

        $allowedStatuses = ['active', 'inactive'];
        if ($partner && in_array($partner->status->value, ['pending', 'suspended'], true)) {
            $allowedStatuses[] = $partner->status->value;
        }

        return $request->validate([
            'business_name' => ['required', 'string', 'max:255'],
            'contact_person' => ['required', 'string', 'max:255'],
            'whatsapp_number' => [
                'required',
                'regex:/^\+[1-9]\d{7,14}$/',
                Rule::unique('partners', 'whatsapp_number')->ignore($partner?->id),
            ],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:5000'],
            'service_areas' => ['required', 'array', 'min:1'],
            'service_areas.*' => ['required', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            'status' => ['required', Rule::in($allowedStatuses)],
            'communication_consent' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $data['service_areas'] = array_values($data['service_areas']);
        $data['communication_consent'] = (bool) ($data['communication_consent'] ?? false);

        return $data;
    }

    private function normalizeWhatsapp(string $number): string
    {
        $number = trim($number);
        $digits = preg_replace('/\D+/', '', $number) ?? '';

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (!str_starts_with($digits, '62')) {
            $digits = '62'.$digits;
        }

        return '+'.$digits;
    }

    /**
     * @return array<int, string>
     */
    private function splitList(string $values): array
    {
        $items = preg_split('/[,;\r\n]+/', $values, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter(array_map('trim', $items))));
    }
}
