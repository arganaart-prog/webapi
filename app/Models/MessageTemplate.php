<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MessageTemplate extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'message_templates';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'category',
        'language',
        'content',
        'variables',
        'is_approved',
        'meta_template_id',
        'meta_approval_status',
        'is_active',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'variables' => 'array',
        'is_approved' => 'boolean',
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Scope a query to only include active templates.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope a query to only include approved templates.
     */
    public function scopeApproved($query)
    {
        return $query->where('is_approved', true);
    }

    /**
     * Scope a query to only include templates by category.
     */
    public function scopeByCategory($query, $category)
    {
        return $query->where('category', $category);
    }

    /**
     * Scope a query to only include templates in specific language.
     */
    public function scopeByLanguage($query, $language = 'id')
    {
        return $query->where('language', $language);
    }

    /**
     * Check if template is ready for WhatsApp (approved by Meta).
     */
    public function isReadyForWhatsApp(): bool
    {
        return $this->is_approved && $this->meta_approval_status === 'approved' && !empty($this->meta_template_id);
    }

    /**
     * Format template content with variables.
     */
    public function format(array $variables = []): string
    {
        $content = $this->content;

        foreach ($variables as $key => $value) {
            $content = str_replace("{{{$key}}}", $value, $content);
        }

        return $content;
    }

    /**
     * Get available variables for this template.
     */
    public function getAvailableVariables(): array
    {
        return $this->variables ?? [];
    }

    /**
     * Get greeting template.
     */
    public static function getGreetingTemplate()
    {
        return static::active()
                    ->approved()
                    ->byCategory('greeting')
                    ->byLanguage('id')
                    ->first();
    }

    /**
     * Get stock inquiry template.
     */
    public static function getStockInquiryTemplate()
    {
        return static::active()
                    ->approved()
                    ->byCategory('stock_inquiry')
                    ->byLanguage('id')
                    ->first();
    }

    /**
     * Get order confirmation template.
     */
    public static function getOrderConfirmationTemplate()
    {
        return static::active()
                    ->approved()
                    ->byCategory('order_confirmation')
                    ->byLanguage('id')
                    ->first();
    }
}