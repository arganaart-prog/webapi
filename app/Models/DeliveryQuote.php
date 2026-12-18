<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryQuote extends Model
{
    protected $fillable = [
        'whatsapp_webhook_event_id',
        'partner_product_id',
        'customer_id',
        'conversation_id',
        'service_area',
        'destination_name',
        'destination_address',
        'location_source_url',
        'status',
        'quoted_fee',
        'partner_response',
        'partner_request_message_id',
        'partner_response_event_id',
        'requested_at',
        'responded_at',
        'expires_at',
    ];

    protected $casts = [
        'quoted_fee' => 'decimal:2',
        'requested_at' => 'datetime',
        'responded_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function partnerProduct(): BelongsTo
    {
        return $this->belongsTo(PartnerProduct::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function webhookEvent(): BelongsTo
    {
        return $this->belongsTo(WhatsAppWebhookEvent::class, 'whatsapp_webhook_event_id');
    }

    public function partnerResponseEvent(): BelongsTo
    {
        return $this->belongsTo(WhatsAppWebhookEvent::class, 'partner_response_event_id');
    }
}
