<?php

namespace App\Models;

use App\Enums\ActiveStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'code',
        'name',
        'category_id',
        'description',
        'short_description',
        'keywords',
        'catalog_price',
        'specifications',
        'status',
        'is_featured',
        'sort_order',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'specifications' => 'array',
        'keywords' => 'array',
        'catalog_price' => 'decimal:2',
        'is_featured' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the category that owns the product.
     */
    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Get the images for the product.
     */
    public function images()
    {
        return $this->hasMany(ProductImage::class)
            ->whereNull('partner_product_id')
            ->where('image_type', '!=', 'partner_reference')
            ->where('is_current', true);
    }

    /**
     * Get the partners that supply this product.
     */
    public function partners()
    {
        return $this->belongsToMany(Partner::class, 'partner_products')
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
     * Get the primary image for the product.
     */
    public function primaryImage()
    {
        return $this->hasOne(ProductImage::class)
            ->whereNull('partner_product_id')
            ->where('image_type', '!=', 'partner_reference')
            ->where('is_current', true)
            ->where('is_primary', true);
    }

    /**
     * Get the stock requests for this product.
     */
    public function stockRequests()
    {
        return $this->hasMany(StockRequest::class);
    }

    /**
     * Get the order items for this product.
     */
    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Scope a query to only include featured products.
     */
    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    /**
     * Scope a query to only include active products.
     */
    public function scopeActive($query)
    {
        return $query->where('status', ActiveStatus::Active->value);
    }

    /**
     * Scope a query to search products.
     */
    public function scopeSearch($query, $search)
    {
        return $query->where(function ($q) use ($search) {
            $q->where('code', 'LIKE', "%{$search}%")
              ->orWhere('name', 'LIKE', "%{$search}%")
              ->orWhere('description', 'LIKE', "%{$search}%");
        });
    }
}