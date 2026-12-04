<?php

namespace Tests\Feature;

use App\Models\AiMessage;
use App\Models\Product;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Services\TenantProvisioningService;
use App\Services\WhatsAppMediaTranscriptionService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppMediaTranscriptionTest extends TestCase
{
    use RefreshDatabase;

    private function createProvisionedTenant(string $name = 'Pizzaria Maya'): SaasTenant
    {
        $plan = SaasPlan::create([
            'name' => 'Plano Único',
            'slug' => 'plano-unico-'.uniqid(),
            'monthly_price' => 120,
            'trial_days' => 15,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $tenant = SaasTenant::create([
            'restaurant_name' => $name,
            'slug' => SaasTenant::makeUniqueSlug($name),
            'owner_name' => 'Dono',
            'owner_email' => uniqid().'@maya.test',
            'saas_plan_id' => $plan->id,
            'monthly_fee' => 120,
            'billing_day' => 10,
            'grace_period_days' => 5,
            'subscription_status' => 'active',
        ]);

        app(TenantProvisioningService::class)->provision($tenant);

        return $tenant;
    }

    public function test_whatsapp_audio_webhook_downloads_media_and_transcribes_with_gemini_to_add_product_to_cart(): void
    {
        $tenant = $this->createProvisionedTenant('Pizzaria Áudio Real');

        app(TenantContext::class)->runForTenant($tenant, function (): void {
            StoreSetting::firstOrFail()->update([
                'whatsapp_gateway_url' => 'https://api.coexy.com.br/functions/v1/meta-proxy',
                'whatsapp_gateway_token' => 'coexy_test_token',
                'whatsapp_gateway_instance' => '10987654321',
                'ai_provider' => 'gemini',
                'ai_api_key' => 'gemini_test_key_123',
            ]);

            Product::create([
                'name' => 'Pizza Grande Calabresa',
                'price' => 58.00,
                'category' => 'Pizzas',
                'is_active_delivery' => true,
                'is_active_pos' => true,
                'show_on_digital_menu' => true,
            ]);
        });

        Http::fake([
            'https://api.coexy.com.br/functions/v1/meta-proxy/media_audio_999' => Http::response([
                'url' => 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=media_audio_999',
                'mime_type' => 'audio/ogg; codecs=opus',
            ], 200),
            'https://lookaside.fbsbx.com/*' => Http::response('FAKE_OGG_AUDIO_BYTES', 200, ['Content-Type' => 'audio/ogg']),
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => 'Quero 2 Pizza Grande Calabresa para entrega na Rua das Flores, 120',
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $response = $this->withHeaders(['X-Skip-External-Dispatch' => '1'])
            ->postJson("/api/webhooks/omnichannel/{$tenant->slug}", [
                'object' => 'whatsapp_business_account',
                'entry' => [[
                    'changes' => [[
                        'value' => [
                            'contacts' => [['profile' => ['name' => 'João Áudio'], 'wa_id' => '5551991234567']],
                            'messages' => [[
                                'id' => 'wamid.audio.real.1',
                                'from' => '5551991234567',
                                'type' => 'audio',
                                'audio' => [
                                    'id' => 'media_audio_999',
                                    'mime_type' => 'audio/ogg; codecs=opus',
                                ],
                            ]],
                        ],
                    ]],
                ]],
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('processed.0.transcription_status', 'transcribed')
            ->assertJsonPath('processed.0.transcribed_text', 'Quero 2 Pizza Grande Calabresa para entrega na Rua das Flores, 120');

        app(TenantContext::class)->runForTenant($tenant, function (): void {
            $clientMsg = AiMessage::where('sender', 'client')->latest('created_at')->firstOrFail();
            $this->assertStringContainsString('Pizza Grande Calabresa', $clientMsg->content);
            $this->assertSame('transcribed', $clientMsg->metadata['transcription_status'] ?? null);
            $this->assertSame('gemini', $clientMsg->metadata['transcription_provider'] ?? null);
        });
    }

    public function test_whatsapp_audio_without_ai_key_returns_explicit_honest_fallback_with_tenant_slug_link(): void
    {
        config(['services.ai.gemini_key' => null, 'services.ai.openai_key' => null, 'app.url' => 'https://www.pedidofeito.tech']);
        $tenant = $this->createProvisionedTenant('Pizzaria Sem Chave');

        $response = $this->withHeaders(['X-Skip-External-Dispatch' => '1'])
            ->postJson("/api/webhooks/omnichannel/{$tenant->slug}", [
                'object' => 'whatsapp_business_account',
                'entry' => [[
                    'changes' => [[
                        'value' => [
                            'contacts' => [['profile' => ['name' => 'Ana Fallback'], 'wa_id' => '5551988887777']],
                            'messages' => [[
                                'id' => 'wamid.audio.fallback.1',
                                'from' => '5551988887777',
                                'type' => 'audio',
                                'audio' => ['id' => 'media_no_key', 'mime_type' => 'audio/ogg'],
                            ]],
                        ],
                    ]],
                ]],
            ]);

        $response->assertOk()
            ->assertJsonPath('processed.0.transcription_status', 'fallback_no_ai_key');

        $reply = (string) $response->json('processed.0.reply');
        $this->assertStringContainsString('https://www.pedidofeito.tech/'.$tenant->slug, $reply);
        $this->assertStringNotContainsString('Quero fazer um pedido', $reply);
    }

    public function test_whatsapp_image_webhook_analyzes_image_with_openai_vision_and_blocks_ssrf_urls(): void
    {
        $service = app(WhatsAppMediaTranscriptionService::class);
        $this->assertFalse($service->isAllowedMediaUrl('http://169.254.169.254/latest/meta-data/'));
        $this->assertFalse($service->isAllowedMediaUrl('https://127.0.0.1/secret.ogg'));
        $this->assertFalse($service->isAllowedMediaUrl('https://evil.example.com/file.jpg'));
        $this->assertTrue($service->isAllowedMediaUrl('https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=1'));

        $tenant = $this->createProvisionedTenant('Pizzaria Visão OpenAI');
        app(TenantContext::class)->runForTenant($tenant, function (): void {
            StoreSetting::firstOrFail()->update([
                'whatsapp_gateway_url' => 'https://api.coexy.com.br/functions/v1/meta-proxy',
                'whatsapp_gateway_token' => 'coexy_tok',
                'whatsapp_gateway_instance' => '10987654321',
                'ai_provider' => 'openai',
                'ai_api_key' => 'sk-test-openai',
            ]);
        });

        Http::fake([
            'https://api.coexy.com.br/functions/v1/meta-proxy/media_img_77' => Http::response([
                'url' => 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=media_img_77',
                'mime_type' => 'image/jpeg',
            ], 200),
            'https://lookaside.fbsbx.com/*' => Http::response('FAKE_JPEG_BYTES', 200, ['Content-Type' => 'image/jpeg']),
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => 'Comprovante PIX no valor de R$ 68,00 enviado pelo cliente.',
                    ],
                ]],
            ], 200),
        ]);

        $response = $this->withHeaders(['X-Skip-External-Dispatch' => '1'])
            ->postJson("/api/webhooks/omnichannel/{$tenant->slug}", [
                'object' => 'whatsapp_business_account',
                'entry' => [[
                    'changes' => [[
                        'value' => [
                            'contacts' => [['profile' => ['name' => 'Pedro Comprovante'], 'wa_id' => '5551977776666']],
                            'messages' => [[
                                'id' => 'wamid.img.real.1',
                                'from' => '5551977776666',
                                'type' => 'image',
                                'image' => [
                                    'id' => 'media_img_77',
                                    'mime_type' => 'image/jpeg',
                                    'caption' => 'Segue meu PIX',
                                ],
                            ]],
                        ],
                    ]],
                ]],
            ]);

        $response->assertOk()
            ->assertJsonPath('processed.0.transcription_status', 'image_analyzed');
        $this->assertStringContainsString('Comprovante PIX', (string) $response->json('processed.0.transcribed_text'));
    }
}
