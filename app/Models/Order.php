<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'customer_id',
        'order_number',
        'status',
        'partner_id',
        'total_price',
        'payment_status',
        'delivery_info',
        'delivery_date',
        'delivery_time',
        'special_instructions',
        'flower_board_text',
        'metadata',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'status' => OrderStatus::class,
        'total_price' => 'decimal:2',
        'delivery_info' => 'array',
        'delivery_date' => 'date',
        'metadata' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Boot the model.
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($order) {
            if (empty($order->order_number)) {
                $order->order_number = 'FG-' . date('Ymd') . '-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
            }
        });
    }

    /**
     * Get the customer that owns the order.
     */
    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Get the partner that owns the order.
     */
    public function partner()
    {
        return $this->belongsTo(Partner::class);
    }

    /**
     * Get the items for the order.
     */
    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Get the conversation associated with the order.
     */
    public function conversation()
    {
        return $this->hasOne(Conversation::class, 'customer_id', 'customer_id')
                    ->whereHas('messages', function ($query) {
                        $query->where('content', 'LIKE', "%{$this->order_number}%");
                    });
    }

    /**
     * Calculate the total price based on items.
     */
    public function calculateTotal(): float
    {
        return $this->items->sum('subtotal');
    }

    /**
     * Check if the order can be processed.
     */
    public function canBeProcessed(): bool
    {
        return in_array($this->status, ['draft', 'pending', 'confirmed']);
    }

    /**
     * Get formatted delivery information.
     */
    public function getDeliveryAddressAttribute(): ?string
    {
        if (!$this->delivery_info) {
            return null;
        }

        $info = $this->delivery_info;
        return implode(', ', array_filter([
            $info['address'] ?? null,
            $info['city'] ?? null,
            $info['province'] ?? null,
        ]));
    }

    /**
     * Get formatted delivery date and time.
     */
    public function getDeliveryDateTimeAttribute(): string
    {
        if (!$this->delivery_date) {
            return 'Belum ditentukan';
        }

        $date = $this->delivery_date->format('d/m/Y');
        $time = $this->delivery_time ? $this->delivery_time->format('H:i') : '';

        return $time ? "{$date} {$time}" : $date;
    }
}