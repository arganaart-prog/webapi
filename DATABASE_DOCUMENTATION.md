# DATABASE DOCUMENTATION - Floragate AI Platform

## Database Schema Overview

Floragate AI menggunakan MySQL dengan Laravel Eloquent ORM. Database dirancang untuk mendukung:
- Manajemen pelanggan dan percakapan WhatsApp
- Katalog produk dan kategori
- Manajemen mitra florist
- Permintaan dan konfirmasi stok otomatis
- Permintaan estimasi ongkos kirim yang dirutekan dan idempoten
- Manajemen pesanan
- Konfigurasi AI dan template pesan

---

## TABEL DATABASE

### 1. `users` (Default Laravel)
- **Purpose**: Akun administrator dan staff
- **Key Fields**: `name`, `email`, `password`, `email_verified_at`
- **Relations**: `Conversation.assigned_admin_id`

### 2. `customers`
- **Purpose**: Data pelanggan yang menghubungi Floragate
- **Key Fields**:
  - `whatsapp_number` (UNIQUE) - Nomor WhatsApp pelanggan
  - `name` - Nama pelanggan
  - `city`, `province` - Lokasi pelanggan
  - `metadata` (JSON) - Data tambahan pelanggan
- **Relations**: `Conversation`, `Order`, `StockRequest`

### 3. `partners`
- **Purpose**: Mitra florist yang bekerja sama dengan Floragate
- **Key Fields**:
  - `business_name` - Nama usaha florist
  - `contact_person` - Nama kontak
  - `whatsapp_number` (UNIQUE) - Nomor WhatsApp mitra
  - `service_areas` (JSON) - Area layanan (array kota)
  - `status` - Status mitra (active/inactive/suspended/pending)
  - `communication_consent` - Persetujuan komunikasi otomatis
- **Relations**: `PartnerProduct`, `StockRequest`, `StockResponse`, `Order`

### 4. `categories`
- **Purpose**: Kategori produk florist
- **Key Fields**:
  - `name` - Nama kategori
  - `slug` (UNIQUE) - Slug untuk URL
  - `is_active` - Status aktif/tidak
- **Relations**: `Product`

### 5. `products`
- **Purpose**: Produk-produk florist dalam katalog
- **Key Fields**:
  - `code` (UNIQUE) - Kode produk (contoh: BP-001)
  - `name` - Nama produk
  - `category_id` - Foreign ke categories
  - `catalog_price` - Harga katalog (saran)
  - `status` - Status produk (draft/active/inactive/discontinued/archived)
  - `keywords` (JSON, nullable) - Kata kunci dan sinonim pencarian
  - `is_featured` - Penanda produk unggulan
  - `specifications` (JSON) - Spesifikasi produk
- **Relations**: `Category`, `ProductImage`, `PartnerProduct`, `StockRequest`, `OrderItem`

### 6. `partner_products`
- **Purpose**: Penawaran/desain dari mitra untuk produk utama; satu pasangan mitra-produk dapat memiliki banyak penawaran
- **Key Fields**:
  - `partner_id`, `product_id` - Foreign key mitra dan produk utama; pasangan ini tidak unik
  - `code` (UNIQUE) - Kode penawaran yang stabil
  - `design_name` - Nama desain mitra
  - `partner_price` - Harga mitra
  - `floragate_price` - Harga katalog Floragate, terpisah dari harga mitra
  - `availability` - Status ketersediaan (in_stock/out_of_stock/pre_order/custom_order)
  - `production_estimate_hours` - Estimasi waktu pengerjaan
  - `last_confirmation_at` - Waktu konfirmasi terakhir
  - `service_areas` (JSON) dan `service_area_unavailable` - Area layanan penawaran
  - `status` - Status penawaran (draft/active/inactive/archived)
- **Relations**: `Partner`, `Product`, `ProductImage`

### 7. `product_images`
- **Purpose**: Gambar-gambar produk
- **Key Fields**:
  - `product_id` - Foreign ke products
  - `partner_product_id` (nullable) - Foreign ke penawaran pemilik gambar
  - `image_path` - Path gambar
  - `image_type` - Tipe gambar, termasuk showcase dan partner_reference
  - `disk` - Disk penyimpanan; showcase publik, partner_reference privat melalui aplikasi
  - `is_current` - Penanda gambar yang sedang digunakan
  - `is_primary` - Gambar utama untuk produk
  - `sort_order` - Urutan tampilan
- **Relations**: `Product`, `PartnerProduct`
- Gambar penawaran dimiliki berdasarkan `partner_product_id`, bukan hanya `product_id`. Partner reference disimpan pada disk privat dan tidak untuk endpoint katalog publik.

### 8. `conversations`
- **Purpose**: Percakapan WhatsApp dengan pelanggan
- **Key Fields**:
  - `customer_id` - Foreign ke customers
  - `whatsapp_conversation_id` (UNIQUE) - ID percakapan WhatsApp
  - `status` - Status percakapan (active/paused/completed/escalated/waiting_for_partner/waiting_partner/waiting_admin)
  - `ai_enabled` - AI aktif/tidak untuk percakapan ini
  - `assigned_admin_id` - Admin yang ditugaskan
  - `last_message_at` - Waktu pesan terakhir
  - `context_data` (JSON) - Konteks percakapan
- **Relations**: `Customer`, `User` (assigned_admin), `Message`, `StockRequest`
  and `DeliveryQuote`
- `waiting_partner` and `waiting_admin` lock automated customer replies until a
  partner or admin response is relayed; the older `waiting_for_partner` value is
  retained for existing records.

### 9. `messages`
- **Purpose**: Riwayat pesan dalam percakapan
- **Key Fields**:
  - `conversation_id` - Foreign ke conversations
  - `sender_type` - Pengirim (customer/ai/admin/partner)
  - `message_type` - Tipe pesan (text/image/document/audio/video/template)
  - `whatsapp_message_id` (UNIQUE) - ID pesan WhatsApp
  - `media_url` - URL untuk media
  - `delivery_status` - Status pengiriman (sent/delivered/read/failed)
  - `metadata` (JSON) - Metadata tambahan
- **Relations**: `Conversation`

### 10. `stock_requests`
- **Purpose**: Permintaan konfirmasi stok ke mitra
- **Key Fields**:
  - `product_id`, `partner_id`, `customer_id`, `conversation_id`
  - `status` - Status permintaan (pending/sent_to_partner/partner_responded/confirmed/expired/failed)
  - `requested_info` (JSON) - Informasi yang diminta
  - `sent_to_partner_at` - Waktu dikirim ke partner
  - `expires_at` - Waktu kadaluarsa
- **Relations**: `Product`, `Partner`, `Customer`, `Conversation`, `StockResponse`

### 11. `stock_responses`
- **Purpose**: Respons dari mitra terhadap permintaan stok
- **Key Fields**:
  - `stock_request_id` - Foreign ke stock_requests
  - `partner_id` - Foreign ke partners
  - `availability` - Ketersediaan (available/not_available/pre_order/custom_order)
  - `confirmed_price` - Harga yang dikonfirmasi
  - `production_estimate_hours` - Estimasi pengerjaan
  - `original_partner_response` - Respons mentah dari partner
  - `parsed_data` (JSON) - Data yang sudah diparsing
- **Relations**: `StockRequest`, `Partner`

### Additional: `delivery_quotes` (migration `200006`)
- **Purpose**: Permintaan estimasi ongkos kirim dari pelanggan ke mitra yang sesuai
- **Key Fields**:
  - `whatsapp_webhook_event_id`, `partner_product_id` - Event permintaan dan penawaran terkait
  - `customer_id`, `conversation_id`, `service_area` - Konteks pelanggan dan tujuan
  - `status` - `requested`, `needs_clarification`, atau `responded`
  - `quoted_fee` - Ongkos kirim yang dinyatakan mitra; nullable sampai terverifikasi
  - `partner_response` - Balasan mentah untuk audit
  - `partner_request_message_id` - ID pesan WhatsApp keluar
  - `partner_response_event_id` - Event balasan mitra
  - `expires_at` - Batas waktu satu hari untuk menerima balasan
- Unique constraints mencegah duplikasi penawaran per event dan penggunaan ulang satu event balasan.
- Balasan hanya diterima dari mitra pemilik penawaran dan nominal hanya diparsing dari format eksplisit `FGDQ-{id} ONGKIR: [nominal]`.

### 12. `orders`
- **Purpose**: Pesanan dari pelanggan
- **Key Fields**:
  - `customer_id` - Foreign ke customers
  - `order_number` (UNIQUE) - Nomor pesanan (format: FG-YYYYMMDD-XXXX)
  - `status` - Status pesanan (draft/pending/confirmed/processing/ready_for_delivery/delivered/cancelled)
  - `partner_id` - Mitra yang menangani
  - `total_price` - Total harga
  - `payment_status` - Status pembayaran (pending/partial/paid/failed)
  - `delivery_info` (JSON) - Informasi pengiriman
  - `delivery_date`, `delivery_time` - Tanggal dan waktu pengiriman
  - `flower_board_text` - Teks untuk bunga papan
- **Relations**: `Customer`, `Partner`, `OrderItem`

### 13. `order_items`
- **Purpose**: Item-item dalam pesanan
- **Key Fields**:
  - `order_id` - Foreign ke orders
  - `product_id` - Foreign ke products
  - `partner_product_id` (nullable) - Penawaran yang dipilih; menjadi null jika penawaran dihapus
  - `quantity` - Jumlah
  - `unit_price` - Harga satuan
  - `subtotal` - Quantity × unit_price (computed column)
- **Relations**: `Order`, `Product`, `PartnerProduct`

### 14. `ai_settings`
- **Purpose**: Konfigurasi AI untuk Floragate
- **Key Fields**:
  - `personality_name` - Nama kepribadian AI
  - `system_instructions` - Instruksi sistem untuk AI
  - `model_name` - Model AI (default: gemini-2.0-flash)
  - `temperature` - Temperature untuk AI
  - `max_tokens` - Maksimum token
  - `context_window` - Jumlah pesan dalam konteks
  - `is_active` - Aktif/tidak
  - `config_overrides` (JSON) - Override konfigurasi
- **Relations**: Tidak ada

### 15. `message_templates`
- **Purpose**: Template pesan untuk WhatsApp
- **Key Fields**:
  - `name` - Nama template
  - `category` - Kategori (greeting/stock_inquiry/order_confirmation, dll.)
  - `language` - Bahasa (default: id)
  - `content` - Konten template dengan variabel
  - `variables` (JSON) - Variabel yang tersedia
  - `is_approved` - Disetujui untuk penggunaan
  - `meta_template_id` - ID template dari Meta Business API
  - `meta_approval_status` - Status persetujuan dari Meta
- **Relations**: Tidak ada

---

## RELASI UTAMA

```mermaid
graph TD
    Customer --> Conversation
    Customer --> Order
    Customer --> StockRequest
    
    Conversation --> Message
    Conversation --> StockRequest
    Conversation --> User[Assigned Admin]
    
    Category --> Product
    Product --> ProductImage
    Product --> PartnerProduct
    Product --> StockRequest
    Product --> OrderItem
    
    Partner --> PartnerProduct
    Partner --> StockRequest
    Partner --> StockResponse
    Partner --> Order
    
    PartnerProduct --> Product
    PartnerProduct --> Partner
    
    StockRequest --> StockResponse
    StockRequest --> Product
    StockRequest --> Partner
    StockRequest --> Customer
    StockRequest --> Conversation
    
    Order --> OrderItem
    Order --> Customer
    Order --> Partner
    
    OrderItem --> Product
```

---

## INDEXES DAN CONSTRAINTS

### UNIQUE Constraints:
- `customers.whatsapp_number` - UNIQUE
- `partners.whatsapp_number` - UNIQUE  
- `products.code` - UNIQUE
- `categories.slug` - UNIQUE
- `conversations.whatsapp_conversation_id` - UNIQUE
- `messages.whatsapp_message_id` - UNIQUE
- `orders.order_number` - UNIQUE
- `partner_products.code` - UNIQUE
- `partner_products(partner_id, product_id)` - NOT unique; supports multiple designs per partner/product

### Foreign Key Constraints:
- Semua relasi menggunakan foreign key constraints dengan ON DELETE yang sesuai
- `ON DELETE CASCADE` untuk hubungan yang harus terhapus bersamaan
- `ON DELETE RESTRICT` untuk mencegah penghapusan data yang masih digunakan
- `ON DELETE SET NULL` untuk relasi opsional
- `product_images.partner_product_id` and `order_items.partner_product_id` use `ON DELETE SET NULL`

### Indexes untuk Performa:
- `partner_products.partner_id` - Index pendukung foreign key dan pencarian penawaran mitra
- `partner_products(status)` - Filter status penawaran
- `product_images(partner_product_id, image_type, is_current)` - Pencarian gambar penawaran
- `messages(conversation_id, created_at)` - Untuk query pesan percakapan
- `stock_requests(status, expires_at)` - Untuk query permintaan kedaluwarsa
- `stock_requests(partner_id, product_id)` - Untuk query berdasarkan partner dan produk
- `orders(status, delivery_date)` - Untuk query pesanan berdasarkan status dan tanggal
- `orders(customer_id, created_at)` - Untuk query riwayat pesanan pelanggan

---

## DATA SAMPLE

### Kategori Produk:
1. Bunga Papan
2. Bunga Papan Duka Cita
3. Bunga Papan Wedding  
4. Bunga Papan Congratulations
5. Hand Bouquet
6. Standing Flower
7. Bunga Meja
8. Produk Florist Lainnya

### Produk Sample:
- `BP-001` - Bunga Papan Wedding Premium (Rp 1,500,000)
- `BP-002` - Bunga Papan Duka Cita (Rp 1,200,000)
- `HB-001` - Hand Bouquet Roses (Rp 350,000)
- `SF-001` - Standing Flower Orchid (Rp 750,000)

### Partner Sample:
1. **Florist Indah Malang**
   - Area: Malang, Malang Kota, Batu
   - WhatsApp: +6281111111111
   
2. **Kembang Surabaya**
   - Area: Surabaya, Sidoarjo, Gresik
   - WhatsApp: +6282222222222

### Pelanggan Sample:
1. Budi Santoso (+6281234567890) - Malang
2. Sari Dewi (+6289876543210) - Surabaya

---

## MIGRATION NOTES

Semua migrations menggunakan:
- `timestamps()` untuk `created_at` dan `updated_at`
- `softDeletes()` untuk tabel yang perlu soft delete
- Appropriate `enum` fields menggunakan Enums dari `app/Enums/`
- JSON fields untuk data fleksibel
- Decimal fields dengan precision yang sesuai untuk harga
- Migration `2026_12_13_200005_add_visual_review_state` and `2026_12_13_200006_create_delivery_quotes_table` are pending in the development database and must not be run against the runtime database.

---

## BEST PRACTICES

1. **Validasi**: Semua input divalidasi di tingkat model dan controller
2. **Transaksi**: Operasi database kritis menggunakan database transactions
3. **Indexing**: Query yang sering digunakan di-index untuk performa
4. **Soft Delete**: Data penting menggunakan soft delete
5. **Audit Trail**: Semua perubahan dicatat melalui timestamps
6. **Data Integrity**: Foreign key constraints untuk menjaga integritas data

---

*Last Updated: December 13, 2026*