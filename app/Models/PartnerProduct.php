<?php

namespace App\Models;

use App\Enums\Availability;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PartnerProduct extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'partner_id',
        'product_id',
        'code',
        'design_name',
        'partner_price',
        'floragate_price',
        'availability',
        'production_estimate_hours',
        'last_confirmation_at',
        'service_areas',
        'service_area_unavailable',
        'production_notes',
        'status',
        'notes',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'partner_price' => 'decimal:2',
        'floragate_price' => 'decimal:2',
        'availability' => Availability::class,
        'service_areas' => 'array',
        'service_area_unavailable' => 'boolean',
        'last_confirmation_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the partner that owns the partner product.
     */
    public function partner()
    {
        return $this->belongsTo(Partner::class);
    }

    /**
     * Get the product that owns the partner product.
     */
    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function images()
    {
        return $this->hasMany(ProductImage::class);
    }

    public function deliveryQuotes(): HasMany
    {
        return $this->hasMany(DeliveryQuote::class);
    }

    public function showcaseImage()
    {
        return $this->hasOne(ProductImage::class)
            ->where('image_type', 'showcase')
            ->where('is_current', true);
    }

    public function partnerReferenceImage()
    {
        return $this->hasOne(ProductImage::class)
            ->where('image_type', 'partner_reference')
            ->where('is_current', true);
    }

    /**
     * Scope a query to only include available products.
     */
    public function scopeAvailable($query)
    {
        return $query->where('availability', Availability::InStock->value);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopePublished($query)
    {
        return $query->where('status', 'active')
            ->whereNotNull('partner_price')
            ->whereNotNull('floragate_price')
            ->where(function ($areaQuery) {
                $areaQuery->where('service_area_unavailable', true)
                    ->orWhereJsonLength('service_areas', '>', 0);
            })
            ->whereHas('partner', fn ($partnerQuery) => $partnerQuery->where('status', 'active'))
            ->whereHas('product', fn ($productQuery) => $productQuery->where('status', 'active'))
            ->whereHas('showcaseImage', fn ($imageQuery) => $imageQuery->where('disk', 'public'))
            ->whereHas('partnerReferenceImage', fn ($imageQuery) => $imageQuery->where('disk', 'local'));
    }

    /**
     * Scope a query to only include products from active partners.
     */
    public function scopeFromActivePartners($query)
    {
        return $query->whereHas('partner', function ($q) {
            $q->where('status', 'active');
        });
    }
}