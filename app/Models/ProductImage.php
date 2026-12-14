<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductImage extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'product_id',
        'partner_product_id',
        'image_path',
        'disk',
        'image_type',
        'alt_text',
        'sort_order',
        'is_primary',
        'is_current',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_primary' => 'boolean',
        'is_current' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the product that owns the image.
     */
    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function partnerProduct()
    {
        return $this->belongsTo(PartnerProduct::class);
    }

    /**
     * Scope a query to only include catalog images.
     */
    public function scopeCatalog($query)
    {
        return $query->where('image_type', 'catalog')
            ->whereNull('partner_product_id')
            ->where('is_current', true);
    }

    /**
     * Get the URL for the image.
     */
    public function getUrlAttribute(): string
    {
        if ($this->image_type === 'partner_reference') {
            return route('admin.offers.reference-image', $this->partner_product_id);
        }

        return \Illuminate\Support\Facades\Storage::disk($this->disk)->url($this->image_path);
    }
}