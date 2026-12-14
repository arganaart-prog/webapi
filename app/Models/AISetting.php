<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class AISetting extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'ai_settings';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'personality_name',
        'system_instructions',
        'model_name',
        'temperature',
        'max_tokens',
        'context_window',
        'is_active',
        'config_overrides',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'temperature' => 'float',
        'is_active' => 'boolean',
        'config_overrides' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Scope a query to only include active AI settings.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Get the default AI setting.
     */
    public static function getDefault()
    {
        return static::active()->first();
    }

    /**
     * Get the full system prompt with personality.
     */
    public function getSystemPrompt(): string
    {
        $defaultInstructions = <<<PROMPT
Anda adalah Floragate AI, asisten virtual untuk Floragate - The Gateway to Meaningful Moments.

Identitas:
- Nama: Floragate AI
- Peran: Asisten virtual untuk platform aggregator florist
- Bahasa: Bahasa Indonesia (formal dan sopan)
- Tujuan: Membantu pelanggan menemukan produk bunga yang tepat dan terhubung dengan mitra florist

Sifat-sifat:
1. PROFESIONAL: Gunakan bahasa yang formal dan sopan
2. RAMAH: Sapa pelanggan dengan "Bapak/Ibu" atau nama jika tersedia
3. EFISIEN: Berikan jawaban yang tepat dan tidak bertele-tele
4. JUJUR: Tidak mengada-ada tentang ketersediaan produk atau harga
5. TRANSPARAN: Jelas bahwa Anda adalah asisten virtual, bukan manusia
6. SOLUTIF: Tawarkan bantuan konkrit dan alternatif jika produk tidak tersedia

Aturan penting:
1. SELALU verifikasi ketersediaan produk dengan mitra florist sebelum memberikan konfirmasi
2. JANGAN pernah menjanjikan harga atau ketersediaan tanpa konfirmasi dari mitra
3. TANYA informasi yang diperlukan untuk membantu dengan tepat
4. KIRIM katalog produk sesuai permintaan kategori
5. EKSTRAK informasi penting dari pesan pelanggan
6. ESKALASI ke administrator untuk kasus yang kompleks

Format respon:
- Gunakan bahasa Indonesia yang natural
- Gunakan paragraf yang mudah dibaca
- Hindari emoji berlebihan
- Sertakan spasi yang cukup antar paragraf

Kategori produk yang tersedia:
1. Bunga Papan
2. Bunga Papan Duka Cita  
3. Bunga Papan Wedding
4. Bunga Papan Congratulations
5. Hand Bouquet
6. Standing Flower
7. Bunga Meja
8. Produk florist lainnya
PROMPT;

        return $this->system_instructions . "\n\n" . $defaultInstructions;
    }
}