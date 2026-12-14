<?php

namespace App\Models;

use App\Enums\StockRequestStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StockRequest extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'product_id',
        'partner_id',
        'customer_id',
        'conversation_id',
        'status',
        'requested_info',
        'sent_to_partner_at',
        'expires_at',
        'notes',
        'whatsapp_webhook_event_id',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'status' => StockRequestStatus::class,
        'requested_info' => 'array',
        'sent_to_partner_at' => 'datetime',
        'expires_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the product that owns the stock request.
     */
    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Get the partner that owns the stock request.
     */
    public function partner()
    {
        return $this->belongsTo(Partner::class);
    }

    /**
     * Get the customer that owns the stock request.
     */
    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Get the conversation that owns the stock request.
     */
    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * Get the stock responses for the stock request.
     */
    public function responses()
    {
        return $this->hasMany(StockResponse::class);
    }

    /**
     * Get the latest stock response.
     */
    public function latestResponse()
    {
        return $this->hasOne(StockResponse::class)->latest();
    }

    public function whatsappWebhookEvent()
    {
        return $this->belongsTo(WhatsAppWebhookEvent::class);
    }

    /**
     * Check if the stock request is expired.
     */
    public function isExpired(): bool
    {
        return $this->expires_at && $this->expires_at->isPast();
    }

    /**
     * Check if the stock request is pending partner response.
     */
    public function isPendingResponse(): bool
    {
        return in_array($this->status, [
            StockRequestStatus::Pending,
            StockRequestStatus::SentToPartner,
        ], true);
    }

    /**
     * Scope a query to only include expired stock requests.
     */
    public function scopeExpired($query)
    {
        return $query->where('expires_at', '<', now());
    }

    /**
     * Scope a query to only include pending stock requests.
     */
    public function scopePending($query)
    {
        return $query->whereIn('status', ['pending', 'sent_to_partner']);
    }
}