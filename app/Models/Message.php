<?php

namespace App\Models;

use App\Enums\MessageSenderType;
use App\Enums\MessageType;
use App\Enums\DeliveryStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'conversation_id',
        'sender_type',
        'content',
        'message_type',
        'whatsapp_message_id',
        'media_url',
        'delivery_status',
        'metadata',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'sender_type' => MessageSenderType::class,
        'message_type' => MessageType::class,
        'delivery_status' => DeliveryStatus::class,
        'metadata' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the conversation that owns the message.
     */
    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * Scope a query to only include messages from customers.
     */
    public function scopeFromCustomer($query)
    {
        return $query->where('sender_type', 'customer');
    }

    /**
     * Scope a query to only include messages from AI.
     */
    public function scopeFromAi($query)
    {
        return $query->where('sender_type', 'ai');
    }

    /**
     * Scope a query to only include messages from admins.
     */
    public function scopeFromAdmin($query)
    {
        return $query->where('sender_type', 'admin');
    }

    /**
     * Scope a query to only include text messages.
     */
    public function scopeTextOnly($query)
    {
        return $query->where('message_type', 'text');
    }

    /**
     * Check if the message is from a customer.
     */
    public function isFromCustomer(): bool
    {
        return $this->sender_type === MessageSenderType::Customer;
    }

    /**
     * Check if the message is from AI.
     */
    public function isFromAi(): bool
    {
        return $this->sender_type === MessageSenderType::AI;
    }
}