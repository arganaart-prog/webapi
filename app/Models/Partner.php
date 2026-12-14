<?php

namespace App\Models;

use App\Enums\PartnerStatus;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Partner extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'business_name',
        'contact_person',
        'whatsapp_number',
        'email',
        'address',
        'service_areas',
        'city',
        'province',
        'status',
        'communication_consent',
        'notes',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'status' => PartnerStatus::class,
        'communication_consent' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the products associated with this partner.
     */
    public function products()
    {
        return $this->belongsToMany(Product::class, 'partner_products')
                    ->withPivot(
                        'code',
                        'design_name',
                        'partner_price',
                        'floragate_price',
                        'availability',
                        'production_estimate_hours',
                        'last_confirmation_at',
                        'service_areas',
                        'service_area_unavailable',
                        'status',
                        'notes'
                    )
                    ->withTimestamps();
    }

    /**
     * Get the partner products.
     */
    public function partnerProducts()
    {
        return $this->hasMany(PartnerProduct::class);
    }

    /**
     * Get the stock requests for this partner.
     */
    public function stockRequests()
    {
        return $this->hasMany(StockRequest::class);
    }

    /**
     * Get the stock responses from this partner.
     */
    public function stockResponses()
    {
        return $this->hasMany(StockResponse::class);
    }

    /**
     * Get the orders assigned to this partner.
     */
    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Check if partner serves a specific area.
     */
    public function servesArea(string $area): bool
    {
        return in_array($area, $this->service_areas, true);
    }

    protected function serviceAreas(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value): array => $this->normalizeServiceAreas($value),
            set: fn (mixed $value): string => json_encode(
                $this->normalizeServiceAreas($value),
                JSON_THROW_ON_ERROR
            )
        );
    }

    /**
     * @return array<int, string>
     */
    private function normalizeServiceAreas(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $value = $decoded;
            }
        }

        if (is_string($value)) {
            $value = preg_split('/[,;\r\n]+/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }

        if (!is_array($value)) {
            return [];
        }

        $areas = array_map(
            static fn (mixed $area): string => is_scalar($area) ? trim((string) $area) : '',
            $value
        );

        return array_values(array_unique(array_filter($areas, static fn (string $area): bool => $area !== '')));
    }
}