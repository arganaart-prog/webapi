<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsAppWebhookEvent extends Model
{
    protected $table = 'whatsapp_webhook_events';

    protected $fillable = [
        'wamid',
        'event_type',
        'payload',
        'status',
        'response_message_id',
        'showcase_message_id',
        'stock_response_id',
        'visual_match_data',
        'matched_partner_product_id',
        'review_message_id',
        'visual_review_sent_at',
        'delivery_escalation_message_id',
        'delivery_escalation_sent_at',
        'admin_escalation_message_id',
        'admin_escalation_sent_at',
        'admin_escalation_image_message_id',
        'processed_at',
        'failure_reason',
    ];

    protected $casts = [
        'payload' => 'array',
        'processed_at' => 'datetime',
        'visual_match_data' => 'array',
        'visual_review_sent_at' => 'datetime',
        'delivery_escalation_sent_at' => 'datetime',
        'admin_escalation_sent_at' => 'datetime',
    ];

    public function responseMessage(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'response_message_id');
    }

    public function showcaseMessage(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'showcase_message_id');
    }

    public function stockResponse(): BelongsTo
    {
        return $this->belongsTo(StockResponse::class);
    }

    public function matchedPartnerProduct(): BelongsTo
    {
        return $this->belongsTo(PartnerProduct::class, 'matched_partner_product_id');
    }

    public function reviewMessage(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'review_message_id');
    }

    public function deliveryQuotes(): HasMany
    {
        return $this->hasMany(DeliveryQuote::class);
    }
}
