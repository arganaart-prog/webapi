<?php

namespace Database\Seeders;

use App\Models\AISetting;
use App\Models\Category;
use App\Models\Customer;
use App\Models\MessageTemplate;
use App\Models\Partner;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class FloragateSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Create admin user
        $admin = User::create([
            'name' => 'Floragate Admin',
            'email' => 'admin@floragate.local',
            'password' => Hash::make('FloragateLocal-4817'),
            'email_verified_at' => now(),
        ]);

        // Create AI Settings
        $aiSetting = AISetting::create([
            'personality_name' => 'Floragate Standard',
            'system_instructions' => 'Anda adalah Floragate AI, asisten virtual untuk Floragate - The Gateway to Meaningful Moments. Tanggapi dengan profesional, sopan, dan membantu dalam bahasa Indonesia.',
            'model_name' => 'gemini-2.0-flash',
            'temperature' => 0.7,
            'max_tokens' => 1000,
            'context_window' => 10,
            'is_active' => true,
        ]);

        // Create message templates
        $templates = [
            [
                'name' => 'Greeting Template',
                'category' => 'greeting',
                'language' => 'id',
                'content' => "Selamat datang di Floragate - The Gateway to Meaningful Moments. Terima kasih telah menghubungi kami. Ada yang dapat kami bantu hari ini?",
                'variables' => ['customer_name'],
                'is_approved' => true,
                'is_active' => true,
            ],
            [
                'name' => 'Stock Inquiry Template',
                'category' => 'stock_inquiry',
                'language' => 'id',
                'content' => "Selamat siang, Mitra Floragate.

Mohon konfirmasi ketersediaan produk berikut:

Kode Produk: {{product_code}}
Nama Produk: {{product_name}}
Kategori: {{category}}
Area Pengiriman: {{delivery_area}}

Mohon informasikan:
1. Apakah produk tersedia?
2. Harga terbaru.
3. Estimasi pengerjaan.

Terima kasih.",
                'variables' => ['product_code', 'product_name', 'category', 'delivery_area'],
                'is_approved' => true,
                'is_active' => true,
            ],
            [
                'name' => 'Order Confirmation Template',
                'category' => 'order_confirmation',
                'language' => 'id',
                'content' => "Halo Bapak/Ibu {{customer_name}},

Berikut detail pesanan Anda:

Nomor Pesanan: {{order_number}}
Tanggal: {{order_date}}
Total: {{total_amount}}

Produk:
{{product_list}}

Terima kasih telah memilih Floragate.",
                'variables' => ['customer_name', 'order_number', 'order_date', 'total_amount', 'product_list'],
                'is_approved' => true,
                'is_active' => true,
            ],
        ];

        foreach ($templates as $template) {
            MessageTemplate::create($template);
        }

        // Create categories
        $categories = [
            ['name' => 'Bunga Papan', 'slug' => 'bunga-papan', 'sort_order' => 1],
            ['name' => 'Bunga Papan Duka Cita', 'slug' => 'bunga-papan-duka-cita', 'sort_order' => 2],
            ['name' => 'Bunga Papan Wedding', 'slug' => 'bunga-papan-wedding', 'sort_order' => 3],
            ['name' => 'Bunga Papan Congratulations', 'slug' => 'bunga-papan-congratulations', 'sort_order' => 4],
            ['name' => 'Hand Bouquet', 'slug' => 'hand-bouquet', 'sort_order' => 5],
            ['name' => 'Standing Flower', 'slug' => 'standing-flower', 'sort_order' => 6],
            ['name' => 'Bunga Meja', 'slug' => 'bunga-meja', 'sort_order' => 7],
            ['name' => 'Produk Florist Lainnya', 'slug' => 'produk-florist-lainnya', 'sort_order' => 8],
        ];

        foreach ($categories as $categoryData) {
            Category::create($categoryData);
        }

        // Create sample customers
        $customers = [
            [
                'name' => 'Budi Santoso',
                'whatsapp_number' => '+6281234567890',
                'email' => 'budi@example.com',
                'city' => 'Malang',
                'province' => 'Jawa Timur',
                'is_active' => true,
            ],
            [
                'name' => 'Sari Dewi',
                'whatsapp_number' => '+6289876543210',
                'email' => 'sari@example.com',
                'city' => 'Surabaya',
                'province' => 'Jawa Timur',
                'is_active' => true,
            ],
        ];

        foreach ($customers as $customerData) {
            Customer::create($customerData);
        }

        // Create sample partners
        $partners = [
            [
                'business_name' => 'Florist Indah Malang',
                'contact_person' => 'Pak Agus',
                'whatsapp_number' => '+6281111111111',
                'email' => 'floristindah@example.com',
                'address' => 'Jl. Merdeka No. 123, Malang',
                'service_areas' => json_encode(['Malang', 'Malang Kota', 'Batu']),
                'city' => 'Malang',
                'province' => 'Jawa Timur',
                'status' => 'active',
                'communication_consent' => true,
            ],
            [
                'business_name' => 'Kembang Surabaya',
                'contact_person' => 'Bu Rina',
                'whatsapp_number' => '+6282222222222',
                'email' => 'kembangsurabaya@example.com',
                'address' => 'Jl. Sudirman No. 45, Surabaya',
                'service_areas' => json_encode(['Surabaya', 'Sidoarjo', 'Gresik']),
                'city' => 'Surabaya',
                'province' => 'Jawa Timur',
                'status' => 'active',
                'communication_consent' => true,
            ],
        ];

        $createdPartners = [];
        foreach ($partners as $partnerData) {
            $createdPartners[] = Partner::create($partnerData);
        }

        // Create sample products
        $products = [
            [
                'code' => 'BP-001',
                'name' => 'Bunga Papan Wedding Premium',
                'category_id' => Category::where('slug', 'bunga-papan-wedding')->first()->id,
                'description' => 'Bunga papan untuk pernikahan dengan desain premium.',
                'catalog_price' => 1500000,
                'status' => 'active',
                'sort_order' => 1,
            ],
            [
                'code' => 'BP-002',
                'name' => 'Bunga Papan Duka Cita',
                'category_id' => Category::where('slug', 'bunga-papan-duka-cita')->first()->id,
                'description' => 'Bunga papan untuk duka cita dengan desain elegan.',
                'catalog_price' => 1200000,
                'status' => 'active',
                'sort_order' => 2,
            ],
            [
                'code' => 'HB-001',
                'name' => 'Hand Bouquet Roses',
                'category_id' => Category::where('slug', 'hand-bouquet')->first()->id,
                'description' => 'Bouquet tangan dengan bunga mawar segar.',
                'catalog_price' => 350000,
                'status' => 'active',
                'sort_order' => 3,
            ],
            [
                'code' => 'SF-001',
                'name' => 'Standing Flower Orchid',
                'category_id' => Category::where('slug', 'standing-flower')->first()->id,
                'description' => 'Standing flower dengan anggrek premium.',
                'catalog_price' => 750000,
                'status' => 'active',
                'sort_order' => 4,
            ],
        ];

        $createdProducts = [];
        foreach ($products as $productData) {
            $createdProducts[] = Product::create($productData);
        }

        // Assign products to partners (partner_products)
        if (!empty($createdPartners) && !empty($createdProducts)) {
            $malangPartner = $createdPartners[0];
            $surabayaPartner = $createdPartners[1];

            // Assign products to Malang partner
            $malangPartner->products()->attach($createdProducts[0]->id, [
                'partner_price' => 1450000,
                'availability' => 'in_stock',
                'production_estimate_hours' => 4,
            ]);

            $malangPartner->products()->attach($createdProducts[1]->id, [
                'partner_price' => 1150000,
                'availability' => 'in_stock',
                'production_estimate_hours' => 3,
            ]);

            $malangPartner->products()->attach($createdProducts[2]->id, [
                'partner_price' => 340000,
                'availability' => 'in_stock',
                'production_estimate_hours' => 1,
            ]);

            // Assign products to Surabaya partner
            $surabayaPartner->products()->attach($createdProducts[0]->id, [
                'partner_price' => 1480000,
                'availability' => 'pre_order',
                'production_estimate_hours' => 6,
            ]);

            $surabayaPartner->products()->attach($createdProducts[3]->id, [
                'partner_price' => 730000,
                'availability' => 'in_stock',
                'production_estimate_hours' => 2,
            ]);

            $surabayaPartner->products()->attach($createdProducts[2]->id, [
                'partner_price' => 330000,
                'availability' => 'in_stock',
                'production_estimate_hours' => 1,
            ]);
        }

        $this->command->info('Sample data seeded successfully!');
        $this->command->info('Admin credentials: admin@floragate.local / FloragateLocal-4817');
    }
}