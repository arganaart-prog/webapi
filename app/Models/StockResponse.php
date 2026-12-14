<?php

namespace App\Models;

use App\Enums\Availability;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StockResponse extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'stock_request_id',
        'partner_id',
        'availability',
        'confirmed_price',
        'production_estimate_hours',
        'original_partner_response',
        'parsed_data',
        'confirmation_at',
        'notes',
        'whatsapp_webhook_event_id',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'availability' => Availability::class,
        'confirmed_price' => 'decimal:2',
        'parsed_data' => 'array',
        'confirmation_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the stock request that owns the stock response.
     */
    public function stockRequest()
    {
        return $this->belongsTo(StockRequest::class);
    }

    /**
     * Get the partner that owns the stock response.
     */
    public function partner()
    {
        return $this->belongsTo(Partner::class);
    }

    /**
     * Check if the response indicates availability.
     */
    public function isAvailable(): bool
    {
        return $this->availability === Availability::Available;
    }

    /**
     * Get the confirmed price with currency formatting.
     */
    public function getFormattedPriceAttribute(): string
    {
        return 'Rp ' . number_format($this->confirmed_price ?? 0, 0, ',', '.');
    }

    /**
     * Get the production estimate in readable format.
     */
    public function getProductionEstimateAttribute(): string
    {
        if (!$this->production_estimate_hours) {
            return 'Belum ada estimasi';
        }

        if ($this->production_estimate_hours < 24) {
            return $this->production_estimate_hours . ' jam';
        }

        $days = floor($this->production_estimate_hours / 24);
        $hours = $this->production_estimate_hours % 24;

        if ($hours === 0) {
            return $days . ' hari';
        }

        return $days . ' hari ' . $hours . ' jam';
    }
}