<?php

namespace Tests\Feature;

use App\Models\MenuBanner;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\BannerGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        StoreSetting::create(['store_name' => 'Burger do Zé', 'is_open' => true]);

        $this->product = Product::create([
            'name' => 'Combo do Zé',
            'price' => 45.90,
            'category' => 'Combos',
            'is_active_delivery' => true,
            'show_on_digital_menu' => true,
        ]);
    }

    public function test_banner_generation_creates_real_image_and_record(): void
    {
        $generator = app(BannerGeneratorService::class);
        $banner = $generator->generateForProduct($this->product, 'Luz quente de estúdio');

        $this->assertNotNull($banner);
        $this->assertEquals('Combo do Zé', $banner->title);
        $this->assertFileExists(public_path($banner->image_url));
        $this->assertTrue($banner->is_active);
    }

    public function test_banners_admin_routes_work(): void
    {
        $this->actingAs($this->admin)
            ->get('/products/banners')
            ->assertOk();

        $this->actingAs($this->admin)
            ->post('/products/banners/generate', [
                'product_id' => $this->product->id,
                'theme' => 'Tema Especial Hamburgueria',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('menu_banners', ['product_id' => $this->product->id]);

        $banner = MenuBanner::where('product_id', $this->product->id)->first();
        $this->actingAs($this->admin)
            ->post("/products/banners/{$banner->id}/toggle", ['field' => 'is_active'])
            ->assertRedirect();

        $banner->refresh();
        $this->assertFalse($banner->is_active);
    }
}
