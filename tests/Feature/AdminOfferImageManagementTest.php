<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Partner;
use App\Models\PartnerProduct;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use App\Services\Catalog\ImageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminOfferImageManagementTest extends TestCase
{
    use RefreshDatabase;

    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        parent::tearDown();
    }

    public function test_active_offer_stores_private_and_public_images_under_200_kb(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $admin = $this->createAdmin();
        $product = Product::factory()->for(Category::factory())->create([
            'status' => 'active',
        ]);
        $partner = $this->createPartner();
        $showcase = $this->makeNoisyJpeg('showcase');
        $reference = $this->makeNoisyJpeg('reference');

        $this->actingAs($admin)->post(route('admin.offers.store'), [
            'product_id' => $product->id,
            'partner_id' => $partner->id,
            'design_name' => 'Mawar Ceria',
            'partner_price' => '350000',
            'floragate_price' => '550000',
            'service_areas' => 'Jakarta Selatan',
            'production_estimate_hours' => '24',
            'status' => 'active',
            'showcase_image' => $showcase,
            'partner_reference_image' => $reference,
        ])->assertRedirect();

        $offer = PartnerProduct::firstOrFail();
        $this->assertSame('active', $offer->status);
        $this->get(route('admin.offers.edit', $offer))
            ->assertOk()
            ->assertSee('Gambar showcase pelanggan')
            ->assertSee('Referensi privat untuk mitra');

        $showcaseImage = ProductImage::where('partner_product_id', $offer->id)
            ->where('image_type', 'showcase')
            ->where('is_current', true)
            ->firstOrFail();
        $referenceImage = ProductImage::where('partner_product_id', $offer->id)
            ->where('image_type', 'partner_reference')
            ->where('is_current', true)
            ->firstOrFail();

        $this->assertSame('public', $showcaseImage->disk);
        $this->assertSame('local', $referenceImage->disk);
        $this->assertLessThanOrEqual(ImageService::MAX_OUTPUT_BYTES, Storage::disk('public')->size($showcaseImage->image_path));
        $this->assertLessThanOrEqual(ImageService::MAX_OUTPUT_BYTES, Storage::disk('local')->size($referenceImage->image_path));
        Storage::disk('public')->assertExists($showcaseImage->image_path);
        Storage::disk('local')->assertExists($referenceImage->image_path);
        $this->assertFalse(Storage::disk('public')->exists($referenceImage->image_path));
        $this->assertSame($offer->id, $showcaseImage->partner_product_id);
        $this->assertSame($offer->id, $referenceImage->partner_product_id);

        $this->get(route('admin.offers.reference-image', $offer))
            ->assertOk();
        $this->get('/storage/'.$referenceImage->image_path)->assertForbidden();
        auth()->logout();
        $this->get(route('admin.offers.reference-image', $offer))
            ->assertRedirect(route('admin.login'));

        $this->assertFalse(
            Product::with('images')->findOrFail($product->id)->images
                ->contains(fn (ProductImage $image): bool => $image->image_type === 'partner_reference')
        );
    }

    public function test_offer_cannot_be_activated_without_both_images(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $admin = $this->createAdmin();
        $product = Product::factory()->for(Category::factory())->create(['status' => 'active']);
        $partner = $this->createPartner();

        $this->actingAs($admin)
            ->from(route('admin.offers.create'))
            ->post(route('admin.offers.store'), [
                'product_id' => $product->id,
                'partner_id' => $partner->id,
                'design_name' => 'Desain Belum Lengkap',
                'partner_price' => '100000',
                'floragate_price' => '150000',
                'service_areas' => 'Jakarta',
                'status' => 'active',
                'showcase_image' => $this->makeNoisyJpeg('only-showcase'),
            ])
            ->assertRedirect(route('admin.offers.create'))
            ->assertSessionHasErrors('partner_reference_image');

        $this->get(route('admin.offers.create'))
            ->assertOk()
            ->assertSee('Jakarta')
            ->assertSee('Gambar showcase pelanggan');

        $this->assertDatabaseCount('partner_products', 0);
        $this->assertDatabaseCount('product_images', 0);
    }

    public function test_image_replacement_failure_keeps_the_existing_image_and_offer_association(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $product = Product::factory()->for(Category::factory())->create();
        $partner = $this->createPartner();
        $offer = PartnerProduct::create([
            'product_id' => $product->id,
            'partner_id' => $partner->id,
            'code' => 'FG-IMAGE-001',
            'design_name' => 'Desain Tersimpan',
            'status' => 'draft',
        ]);
        $service = app(ImageService::class);
        $existing = $service->uploadPartnerOfferImage(
            $offer,
            $this->makeNoisyJpeg('existing'),
            'showcase'
        );

        try {
            $service->uploadPartnerOfferImage(
                $offer,
                UploadedFile::fake()->create('not-an-image.txt', 2, 'text/plain'),
                'showcase'
            );
            $this->fail('Invalid upload should have been rejected.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('Only JPEG, PNG, and WebP', $exception->getMessage());
        }

        $this->assertTrue(Storage::disk('public')->exists($existing->image_path));
        $this->assertDatabaseHas('product_images', [
            'id' => $existing->id,
            'partner_product_id' => $offer->id,
            'is_current' => 1,
        ]);
    }

    public function test_successful_image_replacement_removes_old_file_after_saving_new_record(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $product = Product::factory()->for(Category::factory())->create();
        $partner = $this->createPartner();
        $offer = PartnerProduct::create([
            'product_id' => $product->id,
            'partner_id' => $partner->id,
            'code' => 'FG-IMAGE-REPLACE',
            'design_name' => 'Desain Pengganti',
            'status' => 'draft',
        ]);
        $service = app(ImageService::class);
        $oldImage = $service->uploadPartnerOfferImage(
            $offer,
            $this->makeNoisyJpeg('old'),
            'showcase'
        );
        $newImage = $service->uploadPartnerOfferImage(
            $offer,
            $this->makeNoisyJpeg('new'),
            'showcase'
        );

        $this->assertNotSame($oldImage->image_path, $newImage->image_path);
        Storage::disk('public')->assertMissing($oldImage->image_path);
        Storage::disk('public')->assertExists($newImage->image_path);
        $this->assertDatabaseHas('product_images', [
            'id' => $oldImage->id,
            'is_current' => 0,
        ]);
        $this->assertDatabaseHas('product_images', [
            'id' => $newImage->id,
            'partner_product_id' => $offer->id,
            'is_current' => 1,
        ]);
    }

    public function test_deleting_a_publication_image_downgrades_active_offer_to_draft(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $admin = $this->createAdmin();
        $product = Product::factory()->for(Category::factory())->create(['status' => 'active']);
        $partner = $this->createPartner();
        $offer = PartnerProduct::create([
            'product_id' => $product->id,
            'partner_id' => $partner->id,
            'code' => 'FG-IMAGE-DELETE',
            'design_name' => 'Desain Hapus',
            'partner_price' => 100000,
            'floragate_price' => 150000,
            'service_areas' => ['Jakarta'],
            'status' => 'active',
        ]);
        $image = app(ImageService::class)->uploadPartnerOfferImage(
            $offer,
            $this->makeNoisyJpeg('delete'),
            'showcase'
        );

        $this->actingAs($admin)
            ->delete(route('admin.offers.images.destroy', [$offer, $image->id]))
            ->assertRedirect(route('admin.offers.edit', $offer));

        $this->assertDatabaseHas('partner_products', ['id' => $offer->id, 'status' => 'draft']);
        $this->assertDatabaseMissing('product_images', ['id' => $image->id]);
        Storage::disk('public')->assertMissing($image->image_path);
    }

    private function makeNoisyJpeg(string $label): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'floragate-'.$label.'-');
        $this->assertNotFalse($path);
        $this->temporaryFiles[] = $path;

        $width = 1400;
        $height = 1400;
        $image = imagecreatetruecolor($width, $height);
        mt_srand(97);

        for ($y = 0; $y < $height; $y += 7) {
            for ($x = 0; $x < $width; $x += 7) {
                $color = imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255));
                imagefilledrectangle($image, $x, $y, min($x + 6, $width), min($y + 6, $height), $color);
            }
        }

        imagejpeg($image, $path, 100);
        imagedestroy($image);
        $this->assertGreaterThan(ImageService::MAX_OUTPUT_BYTES, filesize($path));

        return new UploadedFile($path, "{$label}.jpg", 'image/jpeg', null, true);
    }

    private function createPartner(): Partner
    {
        return Partner::create([
            'business_name' => 'Florist Image',
            'contact_person' => 'Mawar',
            'whatsapp_number' => '+6281234567890',
            'service_areas' => ['Jakarta'],
            'status' => 'active',
        ]);
    }

    private function createAdmin(): User
    {
        $user = User::factory()->create();
        $user->role = 'admin';
        $user->save();

        return $user;
    }
}
