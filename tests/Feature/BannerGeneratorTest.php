<?php

namespace Tests\Feature;

use App\Models\MenuBanner;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\BannerGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class BannerGeneratorTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->admin = User::factory()->create(['role' => 'admin']);
        StoreSetting::create(['store_name' => 'Pizzaria Lucchese', 'is_open' => true]);

        $this->product = Product::create([
            'name' => 'Pizza do Dia (Calabresa, Mussarela e Frango c/ Catupiry)',
            'price' => 70.00,
            'category' => 'Pizzas',
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);
    }

    public function test_banner_generation_creates_hd_widescreen_image_with_smart_badge(): void
    {
        $generator = app(BannerGeneratorService::class);
        $banner = $generator->generateForProduct($this->product, 'Luz quente de estúdio');

        $this->assertNotNull($banner);
        $this->assertEquals('Pizza do Dia (Calabresa, Mussarela e Frango c/ Catupiry)', $banner->title);
        $this->assertEquals('OFERTA DO DIA', $banner->badge_text);
        $this->assertTrue($banner->is_active);

        $fullPath = public_path(ltrim($banner->image_url, '/'));
        $this->assertFileExists($fullPath);
        $dims = getimagesize($fullPath);
        $this->assertSame(1200, $dims[0]);
        $this->assertSame(540, $dims[1]);

        @unlink($fullPath);
    }

    public function test_banners_admin_routes_support_generate_upload_regenerate_and_toggle(): void
    {
        $this->actingAs($this->admin)
            ->get('/products/banners')
            ->assertOk();

        $this->actingAs($this->admin)
            ->post('/products/banners/generate', [
                'product_id' => $this->product->id,
                'theme' => 'Forno a lenha artesanal',
                'studio_preset' => 'pizza-salgada',
                'badge_text' => 'QUENTINHA DO FORNO',
            ])
            ->assertRedirect();

        $banner = MenuBanner::where('product_id', $this->product->id)->first();
        $this->assertNotNull($banner);
        $this->assertSame('QUENTINHA DO FORNO', $banner->badge_text);
        $oldImageUrl = $banner->image_url;

        // Regenerate in place
        $this->actingAs($this->admin)
            ->post("/products/banners/{$banner->id}/regenerate", [
                'studio_preset' => 'combo-bebida',
            ])
            ->assertRedirect();

        $banner->refresh();
        $this->assertNotSame($oldImageUrl, $banner->image_url);
        $this->assertFileExists(public_path(ltrim($banner->image_url, '/')));
        $this->assertFileDoesNotExist(public_path(ltrim($oldImageUrl, '/')));

        // Toggle active
        $this->actingAs($this->admin)
            ->post("/products/banners/{$banner->id}/toggle", ['field' => 'is_active'])
            ->assertRedirect();

        $banner->refresh();
        $this->assertFalse($banner->is_active);

        // Custom photo upload
        $fakePhoto = UploadedFile::fake()->image('minha-pizza-real.jpg', 1200, 800);
        $this->actingAs($this->admin)
            ->post('/products/banners/generate', [
                'product_id' => $this->product->id,
                'image' => $fakePhoto,
                'badge_text' => 'FOTO REAL',
            ])
            ->assertRedirect();

        $uploadedBanner = MenuBanner::where('badge_text', 'FOTO REAL')->first();
        $this->assertNotNull($uploadedBanner);
        $this->assertFileExists(public_path(ltrim($uploadedBanner->image_url, '/')));

        @unlink(public_path(ltrim($banner->image_url, '/')));
        @unlink(public_path(ltrim($uploadedBanner->image_url, '/')));
    }
}
