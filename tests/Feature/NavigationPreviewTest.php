<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NavigationPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_admin_can_fetch_live_previews_for_all_master_sections(): void
    {
        StoreSetting::firstOrCreate([], [
            'store_name' => 'Pizzaria Teste',
            'is_open' => true,
            'whatsapp_ai_enabled' => true,
            'whatsapp_ai_agent_name' => 'Maya',
        ]);

        Product::create([
            'name' => 'Pizza Calabresa',
            'price' => 59.90,
            'category' => 'Pizzas',
            'is_active_delivery' => true,
            'is_active_pos' => true,
            'show_on_digital_menu' => true,
        ]);

        $admin = User::factory()->create(['role' => 'admin']);

        foreach (['attendance', 'financial', 'menuEditor', 'reports', 'marketing', 'admin'] as $section) {
            $response = $this->actingAs($admin)->getJson("/nav-previews/{$section}");

            $response->assertOk()
                ->assertJsonPath('section', $section)
                ->assertJsonStructure([
                    'section',
                    'status_pill' => ['label', 'tone'],
                    'kpis' => [
                        ['label', 'value', 'tone'],
                    ],
                    'items',
                    'highlight' => ['title', 'rows'],
                ]);
        }
    }

    public function test_invalid_section_returns_404(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->getJson('/nav-previews/secao-inexistente')
            ->assertStatus(404);
    }
}
