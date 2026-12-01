<?php

namespace Tests\Feature;

use App\Models\AiConversation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\SocialPost;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\AutonomousAgentsService;
use App\Services\BannerGeneratorService;
use App\Services\GoogleMapsService;
use App\Services\IfoodIntegrationService;
use App\Services\MetaSocialPublishService;
use App\Services\OmnichannelAiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ZeroLocalMockupsFullIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_pillar_1_schema_encryption_dynamic_smtp_and_legacy_cleanup(): void
    {
        $this->assertTrue(Schema::hasColumns('store_settings', [
            'ifood_client_id',
            'ifood_client_secret',
            'ifood_auto_accept',
            'google_business_account_id',
            'google_business_location_id',
            'google_oauth_client_id',
            'google_oauth_client_secret',
            'google_oauth_refresh_token',
            'google_business_agent_token',
            'tiktok_access_token',
            'tiktok_open_id',
            'meta_webhook_verify_token',
            'delivery_base_fee',
            'delivery_fee_per_km',
            'smtp_host',
            'smtp_port',
            'smtp_username',
            'smtp_password',
            'smtp_encryption',
            'mail_from_address',
            'mail_from_name',
        ]));

        $this->assertTrue(Schema::hasColumns('orders', [
            'external_order_id',
            'external_metadata',
        ]));

        $this->assertTrue(Schema::hasColumns('ai_conversations', [
            'external_recipient_id',
            'external_thread_id',
        ]));

        $settings = StoreSetting::current();
        $settings->update([
            'ifood_client_id' => 'ifood_client_123',
            'ifood_client_secret' => 'secret_ifood_999',
            'ifood_auto_accept' => true,
            'google_oauth_client_secret' => 'google_secret_777',
            'google_oauth_refresh_token' => 'google_refresh_888',
            'tiktok_access_token' => 'tiktok_tok_555',
            'meta_webhook_verify_token' => 'meta_verify_444',
            'smtp_host' => 'smtp.pedidofeito.tech',
            'smtp_port' => 587,
            'smtp_username' => 'mailer@pedidofeito.tech',
            'smtp_password' => 'smtp_pass_111',
            'smtp_encryption' => 'tls',
            'mail_from_address' => 'no-reply@pedidofeito.tech',
            'mail_from_name' => 'Pedido Feito Pizzaria',
        ]);

        // Raw database values must be encrypted (not plain text)
        $raw = DB::table('store_settings')->where('id', $settings->id)->first();
        $this->assertNotSame('secret_ifood_999', $raw->ifood_client_secret);
        $this->assertNotSame('google_refresh_888', $raw->google_oauth_refresh_token);
        $this->assertNotSame('tiktok_tok_555', $raw->tiktok_access_token);
        $this->assertNotSame('smtp_pass_111', $raw->smtp_password);

        // Decrypted via Eloquent mutators
        $fresh = $settings->fresh();
        $this->assertSame('secret_ifood_999', $fresh->ifood_client_secret);
        $this->assertSame('google_refresh_888', $fresh->google_oauth_refresh_token);
        $this->assertSame('tiktok_tok_555', $fresh->tiktok_access_token);
        $this->assertSame('smtp_pass_111', $fresh->smtp_password);
        $this->assertTrue($fresh->ifood_auto_accept);

        // Dynamic SMTP configuration
        $applied = StoreSetting::applyDynamicMailConfig($fresh);
        $this->assertTrue($applied);
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp.pedidofeito.tech', config('mail.mailers.smtp.host'));
        $this->assertSame(587, config('mail.mailers.smtp.port'));
        $this->assertSame('smtp_pass_111', config('mail.mailers.smtp.password'));
        $this->assertSame('no-reply@pedidofeito.tech', config('mail.from.address'));

        // Order external tracking columns
        $order = Order::create([
            'type' => 'delivery',
            'status' => Order::STATUS_PENDING,
            'customer_name' => 'Cliente iFood',
            'total_amount' => 89.90,
            'source_channel' => 'ifood',
            'external_order_id' => 'ifood-uuid-0001',
            'external_metadata' => ['displayId' => '1042'],
        ]);
        $this->assertSame('ifood-uuid-0001', $order->fresh()->external_order_id);
        $this->assertSame('1042', $order->fresh()->external_metadata['displayId']);

        // AiConversation external recipient columns
        $conv = AiConversation::create([
            'channel' => 'instagram',
            'customer_name' => 'Cliente IG',
            'external_recipient_id' => 'igsid_999888',
            'external_thread_id' => 'thread_111222',
            'status' => 'bot_attending',
            'ai_enabled' => true,
        ]);
        $this->assertSame('igsid_999888', $conv->fresh()->external_recipient_id);
        $this->assertSame('thread_111222', $conv->fresh()->external_thread_id);

        // Legacy cleanup checks
        $this->assertFalse(method_exists(OmnichannelAiService::class, 'ensureSeedConversations'));
        $this->assertFileDoesNotExist(base_path('resources/js/Pages/Settings/Components/TabIntegracoes.jsx'));
    }

    public function test_pillar_2_real_ai_banner_generation_gemini_openai_and_social_post_card(): void
    {
        // Create a real valid 64x64 JPEG in memory and encode to base64
        $tmpImg = imagecreatetruecolor(64, 64);
        $red = imagecolorallocate($tmpImg, 220, 38, 38);
        imagefilledrectangle($tmpImg, 0, 0, 64, 64, $red);
        ob_start();
        imagejpeg($tmpImg, null, 85);
        $rawJpeg = (string) ob_get_clean();
        imagedestroy($tmpImg);
        $base64Jpeg = base64_encode($rawJpeg);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['inlineData' => ['mimeType' => 'image/jpeg', 'data' => $base64Jpeg]],
                            ],
                        ],
                    ],
                ],
            ], 200),
            'api.openai.com/v1/images/generations' => Http::response([
                'data' => [
                    ['b64_json' => $base64Jpeg],
                ],
            ], 200),
        ]);

        $settings = StoreSetting::current();
        $settings->update([
            'ai_provider' => 'gemini',
            'ai_api_key' => 'test-gemini-key-123',
        ]);

        $product = Product::create([
            'name' => 'Pizza Marguerita Artesanal',
            'price' => 62.90,
            'promotional_price' => 54.90,
            'category' => 'Pizzas',
            'is_active_delivery' => true,
            'is_active_pos' => true,
        ]);

        $service = app(BannerGeneratorService::class);

        // 1. Gemini AI banner generation
        $banner = $service->generateForProduct($product, 'Forno a lenha italiano');
        $this->assertNotEmpty($banner->image_url);
        $this->assertFileExists(public_path(ltrim($banner->image_url, '/')));

        Http::assertSent(fn ($req) => str_contains($req->url(), 'generativelanguage.googleapis.com'));

        // 2. OpenAI DALL-E 3 AI illustration generation
        $settings->update([
            'ai_provider' => 'openai',
            'ai_api_key' => 'sk-test-openai-key',
        ]);
        $aiPhotoPath = $service->requestAiFoodIllustration('Pizza Pepperoni Especial', 'Luz quente', $settings->fresh());
        $this->assertNotNull($aiPhotoPath);
        $this->assertFileExists($aiPhotoPath);

        Http::assertSent(fn ($req) => str_contains($req->url(), 'api.openai.com/v1/images/generations'));

        // 3. SocialPost 1080x1080 square card generation
        $socialPost = SocialPost::create([
            'platform' => 'instagram',
            'post_type' => 'feed',
            'title' => 'Noite da Marguerita',
            'caption' => 'Massa de longa fermentação e manjericão fresco!',
            'product_id' => $product->id,
            'status' => 'scheduled',
        ]);

        $socialUrl = $service->generateForSocialPost($socialPost, $product);
        $this->assertStringContainsString('/images/banners/social_', $socialUrl);
        $this->assertSame($socialUrl, $socialPost->fresh()->image_url);
    }

    public function test_pillar_3_ifood_oauth_polling_order_import_acknowledgment_and_two_way_kds_callbacks(): void
    {
        Http::fake([
            'merchant-api.ifood.com.br/authentication/v1.0/oauth/token' => Http::response([
                'accessToken' => 'ifood_bearer_token_abc123',
                'type' => 'bearer',
                'expiresIn' => 3600,
            ], 200),
            'merchant-api.ifood.com.br/merchant/v1.0/merchants/merch-999/status' => Http::response([
                ['state' => 'OK'],
            ], 200),
            'merchant-api.ifood.com.br/order/v1.0/events:polling' => Http::response([
                [
                    'id' => 'evt-placed-001',
                    'code' => 'PLC',
                    'fullCode' => 'PLACED',
                    'orderId' => 'ifood-order-uuid-777',
                ],
            ], 200),
            'merchant-api.ifood.com.br/order/v1.0/orders/ifood-order-uuid-777' => Http::response([
                'id' => 'ifood-order-uuid-777',
                'displayId' => '4812',
                'orderType' => 'DELIVERY',
                'customer' => [
                    'name' => 'Eduardo iFood',
                    'phone' => ['number' => '5551991234567'],
                ],
                'delivery' => [
                    'deliveryAddress' => [
                        'streetName' => 'Av. Barão do Rio Branco',
                        'streetNumber' => '320',
                        'neighborhood' => 'Centro',
                        'city' => 'Torres',
                    ],
                ],
                'items' => [
                    [
                        'name' => 'Pizza Grande Calabresa',
                        'quantity' => 1,
                        'unitPrice' => 68.00,
                        'observations' => 'Sem cebola',
                    ],
                ],
                'total' => [
                    'deliveryFee' => 9.00,
                    'orderAmount' => 77.00,
                ],
                'payments' => [
                    'prepaid' => true,
                ],
            ], 200),
            'merchant-api.ifood.com.br/order/v1.0/events/acknowledgment' => Http::response([], 202),
            'merchant-api.ifood.com.br/order/v1.0/orders/ifood-order-uuid-777/*' => Http::response([], 202),
        ]);

        $settings = StoreSetting::current();
        $settings->update([
            'ifood_client_id' => 'client_ifood_test',
            'ifood_client_secret' => 'secret_ifood_test',
            'ifood_merchant_id' => 'merch-999',
            'ifood_auto_accept' => false,
        ]);

        $ifood = app(IfoodIntegrationService::class);
        $this->assertTrue($ifood->isConfigured($settings));

        // 1. Verify OAuth + Merchant Status
        $health = $ifood->verifyConnection($settings);
        $this->assertTrue($health['connected']);
        $this->assertSame('OK', $health['state']);

        // 2. Poll PLACED event -> import Order + OrderItem -> Acknowledge event
        $pollResult = $ifood->pollAndProcessEvents($settings);
        $this->assertTrue($pollResult['success'], $pollResult['error'] ?? 'Unknown polling error');
        $this->assertSame(1, $pollResult['events_processed']);
        $this->assertSame(1, $pollResult['orders_imported']);

        $importedOrder = Order::where('external_order_id', 'ifood-order-uuid-777')->first();
        $this->assertNotNull($importedOrder);
        $this->assertSame('ifood', $importedOrder->source_channel);
        $this->assertSame('Eduardo iFood', $importedOrder->customer_name);
        $this->assertEqualsWithDelta(77.00, (float) $importedOrder->total_amount, 0.01);
        $this->assertCount(1, $importedOrder->items);

        Http::assertSent(fn ($req) => str_contains($req->url(), '/order/v1.0/events/acknowledgment')
            && ($req->data()[0]['id'] ?? '') === 'evt-placed-001');

        // 3. Two-way KDS & Order lifecycle callbacks back to iFood
        $confirmRes = $ifood->syncOrderStatus($importedOrder, Order::STATUS_ACCEPTED, null, $settings);
        $this->assertTrue($confirmRes['synced']);
        $this->assertSame('confirm', $confirmRes['action']);

        $prepRes = $ifood->syncOrderStatus($importedOrder, Order::STATUS_PREPARING, null, $settings);
        $this->assertTrue($prepRes['synced']);
        $this->assertSame('startPreparation', $prepRes['action']);

        $readyRes = $ifood->syncOrderStatus($importedOrder, Order::STATUS_READY, null, $settings);
        $this->assertTrue($readyRes['synced']);
        $this->assertSame('readyToPickup', $readyRes['action']);

        $dispatchRes = $ifood->syncOrderStatus($importedOrder, Order::STATUS_DISPATCHED, null, $settings);
        $this->assertTrue($dispatchRes['synced']);
        $this->assertSame('dispatch', $dispatchRes['action']);

        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/orders/ifood-order-uuid-777/confirm'));
        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/orders/ifood-order-uuid-777/startPreparation'));
        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/orders/ifood-order-uuid-777/readyToPickup'));
        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/orders/ifood-order-uuid-777/dispatch'));
    }

    public function test_pillar_4_omnichannel_meta_challenge_instagram_messenger_and_google_business_inbound_outbound(): void
    {
        Http::fake([
            'graph.facebook.com/v22.0/17841400001/messages' => Http::response([
                'recipient_id' => 'igsid_user_555',
                'message_id' => 'm_ig_out_001',
            ], 200),
            'graph.facebook.com/v22.0/1029384756/messages' => Http::response([
                'recipient_id' => 'psid_user_777',
                'message_id' => 'm_fb_out_001',
            ], 200),
            'businesscommunications.googleapis.com/v1/conversations/gbm-conv-999/messages' => Http::response([
                'name' => 'conversations/gbm-conv-999/messages/gbm-msg-out-1',
            ], 200),
        ]);

        $settings = StoreSetting::current();
        $settings->update([
            'meta_access_token' => 'EAAG_meta_live_token',
            'meta_page_id' => '1029384756',
            'meta_ig_user_id' => '17841400001',
            'meta_webhook_verify_token' => 'my_secret_verify_token_2026',
            'google_business_agent_token' => 'ya29.gbm_live_token',
        ]);

        // 1. Official Meta GET Webhook Challenge Verification
        $challengeRes = $this->get('/api/webhooks/omnichannel?hub.mode=subscribe&hub.verify_token=my_secret_verify_token_2026&hub.challenge=987654321');
        $challengeRes->assertStatus(200);
        $this->assertSame('987654321', $challengeRes->getContent());

        $badChallenge = $this->get('/api/webhooks/omnichannel?hub.mode=subscribe&hub.verify_token=wrong_token&hub.challenge=987654321');
        $badChallenge->assertStatus(403);

        // 2. Inbound Instagram Direct Webhook -> AI processes -> Outbound Instagram Send API
        $igPayload = [
            'object' => 'instagram',
            'entry' => [
                [
                    'id' => '17841400001',
                    'time' => 1710000000000,
                    'messaging' => [
                        [
                            'sender' => ['id' => 'igsid_user_555'],
                            'recipient' => ['id' => '17841400001'],
                            'timestamp' => 1710000000000,
                            'message' => [
                                'mid' => 'mid.ig.0001',
                                'text' => 'Oi! Vocês estão abertos no Instagram?',
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $igRes = $this->postJson('/api/webhooks/omnichannel', $igPayload);
        $igRes->assertStatus(200)->assertJson([
            'success' => true,
            'source' => 'meta_messaging_api',
            'processed_count' => 1,
        ]);

        $igConv = AiConversation::where('channel', 'instagram')->where('external_recipient_id', 'igsid_user_555')->first();
        $this->assertNotNull($igConv);
        Http::assertSent(fn ($req) => str_contains($req->url(), '/17841400001/messages')
            && ($req['recipient']['id'] ?? '') === 'igsid_user_555');

        // 3. Inbound Facebook Page Messenger Webhook -> AI processes -> Outbound Messenger Send API
        $fbPayload = [
            'object' => 'page',
            'entry' => [
                [
                    'id' => '1029384756',
                    'time' => 1710000001000,
                    'messaging' => [
                        [
                            'sender' => ['id' => 'psid_user_777'],
                            'recipient' => ['id' => '1029384756'],
                            'timestamp' => 1710000001000,
                            'message' => [
                                'mid' => 'mid.fb.0001',
                                'text' => 'Boa noite pelo Messenger! Qual o cardápio?',
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $fbRes = $this->postJson('/api/webhooks/omnichannel', $fbPayload);
        $fbRes->assertStatus(200)->assertJson([
            'success' => true,
            'source' => 'meta_messaging_api',
            'processed_count' => 1,
        ]);

        $fbConv = AiConversation::where('channel', 'facebook')->where('external_recipient_id', 'psid_user_777')->first();
        $this->assertNotNull($fbConv);
        Http::assertSent(fn ($req) => str_contains($req->url(), '/1029384756/messages')
            && ($req['recipient']['id'] ?? '') === 'psid_user_777'
            && ($req['messaging_type'] ?? '') === 'RESPONSE');

        // 4. Inbound Google Business Messages Webhook -> AI processes -> Outbound Google Business Communications API
        $gbmPayload = [
            'conversationId' => 'gbm-conv-999',
            'context' => [
                'userInfo' => ['displayName' => 'Juliana Google Maps'],
            ],
            'message' => [
                'messageId' => 'gbm-in-001',
                'text' => 'Olá pelo Google Maps! Vocês entregam no Centro?',
            ],
        ];

        $gbmRes = $this->postJson('/api/webhooks/omnichannel', $gbmPayload);
        $gbmRes->assertStatus(200)->assertJson([
            'success' => true,
            'source' => 'google_business_messages',
        ]);

        $gbmConv = AiConversation::where('channel', 'google_business')->where('external_thread_id', 'gbm-conv-999')->first();
        $this->assertNotNull($gbmConv);
        Http::assertSent(fn ($req) => str_contains($req->url(), 'businesscommunications.googleapis.com/v1/conversations/gbm-conv-999/messages'));
    }

    public function test_pillar_5_real_publishing_google_business_tiktok_instagram_and_zero_fake_local_schedule(): void
    {
        $service = app(MetaSocialPublishService::class);
        $settings = StoreSetting::current();

        // 1. Unconfigured Google Business post MUST NOT fake publication (remains scheduled with publish_error)
        $unconfiguredPost = SocialPost::create([
            'platform' => 'google_business',
            'post_type' => 'google_update',
            'title' => 'Post Sem Credencial',
            'caption' => 'Teste transparência sem fake local_schedule',
            'status' => 'scheduled',
        ]);

        $unconfRes = $service->publishPost($unconfiguredPost, $settings);
        $this->assertFalse($unconfRes['published_externally']);
        $this->assertTrue($unconfRes['requires_credentials'] ?? false);
        $this->assertSame('scheduled', $unconfiguredPost->fresh()->status);
        $this->assertNotEmpty($unconfiguredPost->fresh()->publish_error);

        // 2. Real Google Business Profile OAuth2 + LocalPosts v4 publish
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.google_live_access_token',
                'expires_in' => 3600,
            ], 200),
            'mybusiness.googleapis.com/v4/accounts/acc-100/locations/loc-200/localPosts' => Http::response([
                'name' => 'accounts/acc-100/locations/loc-200/localPosts/post-300',
                'searchUrl' => 'https://local.google.com/place?id=300',
            ], 200),
            'open.tiktokapis.com/v2/post/publish/content/init/' => Http::response([
                'data' => ['publish_id' => 'v_pub_tiktok_9001'],
            ], 200),
            'graph.facebook.com/v22.0/17841400001/media' => Http::response([
                'id' => 'ig_container_501',
            ], 200),
            'graph.facebook.com/v22.0/17841400001/media_publish' => Http::response([
                'id' => 'ig_published_502',
            ], 200),
        ]);

        $settings->update([
            'google_business_account_id' => 'acc-100',
            'google_business_location_id' => 'loc-200',
            'google_oauth_client_id' => 'g_client_id',
            'google_oauth_client_secret' => 'g_client_secret',
            'google_oauth_refresh_token' => '1//g_refresh_tok',
            'tiktok_access_token' => 'act.tiktok_token_live',
            'meta_access_token' => 'EAAG_ig_token',
            'meta_ig_user_id' => '17841400001',
        ]);

        $gmbPost = SocialPost::create([
            'platform' => 'google_business',
            'post_type' => 'google_update',
            'title' => 'Oferta Google Maps',
            'caption' => 'Peça direto com 0% taxa no cardápio oficial!',
            'cta_url' => 'https://pedidofeito.tech/menu',
            'status' => 'scheduled',
        ]);

        $gmbRes = $service->publishPost($gmbPost, $settings->fresh());
        $this->assertTrue($gmbRes['published_externally']);
        $this->assertSame('published', $gmbPost->fresh()->status);
        $this->assertSame('accounts/acc-100/locations/loc-200/localPosts/post-300', $gmbPost->fresh()->external_post_id);
        $this->assertSame('https://local.google.com/place?id=300', $gmbPost->fresh()->permalink_url);

        // 3. Real TikTok Content Posting API v2 publish (auto-generates social image when missing)
        $tiktokPost = SocialPost::create([
            'platform' => 'tiktok',
            'post_type' => 'feed',
            'title' => 'Pizza Crocante no TikTok',
            'caption' => 'Borda recheada saindo do forno!',
            'status' => 'scheduled',
        ]);

        $ttRes = $service->publishPost($tiktokPost, $settings->fresh());
        $this->assertTrue($ttRes['published_externally']);
        $this->assertSame('published', $tiktokPost->fresh()->status);
        $this->assertSame('v_pub_tiktok_9001', $tiktokPost->fresh()->external_post_id);
        $this->assertNotEmpty($tiktokPost->fresh()->image_url);

        // 4. Real Instagram Story publish (auto-generates social image + media_type STORIES)
        $igStory = SocialPost::create([
            'platform' => 'instagram',
            'post_type' => 'story',
            'title' => 'Story Quentinho',
            'caption' => 'Arraste e peça!',
            'status' => 'scheduled',
        ]);

        $igStoryRes = $service->publishPost($igStory, $settings->fresh());
        $this->assertTrue($igStoryRes['published_externally']);
        $this->assertSame('published', $igStory->fresh()->status);
        $this->assertSame('ig_published_502', $igStory->fresh()->external_post_id);

        Http::assertSent(fn ($req) => str_contains($req->url(), '/17841400001/media')
            && ($req['media_type'] ?? '') === 'STORIES');
    }

    public function test_pillar_6_google_maps_distance_matrix_quote_autonomous_agents_live_sync_and_scheduler_ifood_poll(): void
    {
        Http::fake([
            'maps.googleapis.com/maps/api/geocode/json*' => Http::response([
                'status' => 'OK',
                'results' => [
                    [
                        'formatted_address' => 'Av. Barão do Rio Branco, 100 - Centro, Torres - RS, Brasil',
                        'geometry' => ['location' => ['lat' => -29.3351, 'lng' => -49.7268]],
                    ],
                ],
            ], 200),
            'maps.googleapis.com/maps/api/distancematrix/json*' => Http::response([
                'status' => 'OK',
                'origin_addresses' => ['Torres, RS'],
                'destination_addresses' => ['Praia da Cal, Torres, RS'],
                'rows' => [
                    [
                        'elements' => [
                            [
                                'status' => 'OK',
                                'distance' => ['text' => '3,5 km', 'value' => 3500],
                                'duration' => ['text' => '9 min', 'value' => 540],
                            ],
                        ],
                    ],
                ],
            ], 200),
            'https://graph.facebook.com/v22.0/act_777/campaigns' => Http::response(['id' => 'meta_camp_auto_1'], 200),
            'https://graph.facebook.com/v22.0/act_777/adsets' => Http::response(['id' => 'meta_adset_auto_1'], 200),
            'https://graph.facebook.com/v22.0/act_777/adcreatives' => Http::response(['id' => 'meta_cre_auto_1'], 200),
            'https://graph.facebook.com/v22.0/act_777/ads' => Http::response(['id' => 'meta_ad_auto_1'], 200),
            'merchant-api.ifood.com.br/authentication/v1.0/oauth/token' => Http::response([
                'accessToken' => 'ifood_sched_tok',
                'expiresIn' => 3600,
            ], 200),
            'merchant-api.ifood.com.br/order/v1.0/events:polling' => Http::response([], 204),
        ]);

        $settings = StoreSetting::current();
        $settings->update([
            'google_maps_api_key' => 'AIzaSyTestMapsKey123',
            'delivery_base_fee' => 6.00,
            'delivery_fee_per_km' => 2.00,
            'meta_access_token' => 'EAAG_auto_tok',
            'meta_ad_account_id' => 'act_777',
            'meta_page_id' => 'page_999',
            'ifood_client_id' => 'if_cid',
            'ifood_client_secret' => 'if_sec',
            'ifood_merchant_id' => 'if_merch',
        ]);

        // 1. Verify Google Maps Geocoding + Distance Matrix endpoint
        $gmaps = app(GoogleMapsService::class);
        $verify = $gmaps->verifyConnection($settings->fresh());
        $this->assertTrue($verify['connected']);

        $quoteRes = $this->postJson('/api/digital-menu/delivery-quote', [
            'address' => 'Rua Kalil Sehbe, 250 - Praia da Cal, Torres - RS',
        ]);
        $quoteRes->assertStatus(200)->assertJson([
            'success' => true,
            'quote' => [
                'provider' => 'google_maps_distance_matrix',
                'distance_km' => 3.5,
                'duration_minutes' => 9,
                'delivery_fee' => 13.00, // 6.00 base + (3.5 * 2.00)
            ],
        ]);

        // 2. Autonomous Agent Theo ('anderson') publishes directly to Meta Graph API v22.0
        $autoService = app(AutonomousAgentsService::class);
        $theoRun = $autoService->executeAgent('anderson', 'autonomous');
        $this->assertSame('meta_camp_auto_1', $theoRun->payload['meta_campaign_id'] ?? null);

        // 3. Autonomous Agent Samuel ('wilson') checks all live integrations
        $samuelRun = $autoService->executeAgent('wilson', 'manual');
        $this->assertTrue($samuelRun->payload['meta_ads_configured'] ?? false);
        $this->assertTrue($samuelRun->payload['ifood_oauth_configured'] ?? false);
        $this->assertTrue($samuelRun->payload['google_maps_configured'] ?? false);

        // 4. pf:run-automations executes iFood polling when configured
        $this->artisan('pf:run-automations')->assertExitCode(0);
        Http::assertSent(fn ($req) => str_contains($req->url(), 'merchant-api.ifood.com.br/order/v1.0/events:polling'));
    }

    public function test_pillar_7_settings_integrations_persistence_and_live_verification_across_all_8_providers(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
            'is_super_admin' => true,
        ]);

        // Unlock admin PIN session so updateIntegrations succeeds
        session(['delivery_fee_admin_unlocked_until' => now()->addMinutes(30)->timestamp]);

        $saveRes = $this->actingAs($admin)->post('/settings/integrations', [
            'ifood_client_id' => 'cid_900',
            'ifood_client_secret' => 'sec_900',
            'ifood_merchant_id' => 'merch_900',
            'ifood_auto_accept' => true,
            'google_maps_api_key' => 'AIzaSy_LiveTest_900',
            'delivery_base_fee' => 7.50,
            'delivery_fee_per_km' => 2.50,
            'google_business_account_id' => 'accounts/555',
            'google_business_location_id' => 'locations/666',
            'google_oauth_refresh_token' => 'ya29.direct_google_tok',
            'tiktok_access_token' => 'act.tiktok_900',
            'smtp_host' => 'smtp.resend.com',
            'smtp_port' => 587,
            'smtp_username' => 'resend',
            'smtp_password' => 're_secret_900',
            'smtp_encryption' => 'tls',
            'mail_from_address' => 'no-reply@pedidofeito.tech',
            'mail_from_name' => 'Pedido Feito',
        ]);
        $saveRes->assertRedirect();

        $settings = StoreSetting::current()->fresh();
        $this->assertSame('cid_900', $settings->ifood_client_id);
        $this->assertSame('sec_900', $settings->ifood_client_secret);
        $this->assertSame('AIzaSy_LiveTest_900', $settings->google_maps_api_key);
        $this->assertSame('smtp.resend.com', $settings->smtp_host);
        $this->assertSame('re_secret_900', $settings->smtp_password);

        Http::fake([
            'merchant-api.ifood.com.br/authentication/v1.0/oauth/token' => Http::response(['accessToken' => 'tok_if_1', 'expiresIn' => 3600], 200),
            'merchant-api.ifood.com.br/merchant/v1.0/merchants/merch_900/status' => Http::response([['state' => 'OK']], 200),
            'maps.googleapis.com/maps/api/geocode/json*' => Http::response(['status' => 'OK', 'results' => [['formatted_address' => 'Torres, RS']]], 200),
            'open.tiktokapis.com/v2/post/publish/creator_info/query/' => Http::response(['data' => ['creator_username' => 'pedidofeito']], 200),
            'api.mercadopago.com/v1/payment_methods' => Http::response([['id' => 'pix']], 200),
        ]);

        foreach (['ifood', 'google_maps', 'social', 'mercadopago', 'smtp'] as $provider) {
            $testRes = $this->actingAs($admin)->postJson('/settings/integrations/test', [
                'provider' => $provider,
            ]);
            $testRes->assertStatus(200)->assertJson(['success' => true, 'provider' => $provider]);
        }
    }

    public function test_unified_orders_kds_printing_and_inertia_safety(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
            'is_super_admin' => true,
        ]);

        $product = Product::create([
            'name' => 'Pizza Calabresa Especial',
            'price' => 65.00,
            'category' => 'Pizzas',
            'is_active_delivery' => true,
            'is_active_pos' => true,
        ]);

        $order = Order::create([
            'type' => 'delivery',
            'status' => Order::STATUS_PENDING,
            'customer_name' => 'Cliente Impressão',
            'customer_phone' => '51997004459',
            'delivery_address' => 'Rua Central, 100',
            'total_amount' => 65.00,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'type' => 'product',
            'description' => 'Pizza Calabresa Especial',
            'quantity' => 1,
            'unit_price' => 65.00,
            'subtotal' => 65.00,
        ]);

        // 1. JSON print endpoint enqueues both receipt and kitchen print jobs cleanly
        $this->actingAs($admin)
            ->postJson("/orders/{$order->id}/print", ['target' => 'both'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('print_jobs', ['order_id' => $order->id, 'type' => 'bill']);
        $this->assertDatabaseHas('print_jobs', ['order_id' => $order->id, 'type' => 'kitchen']);

        // 2. X-Inertia request to /orders/{order}/print or /kds/{order}/print never returns raw JSON (redirects safely)
        $this->actingAs($admin)
            ->post("/orders/{$order->id}/print", ['target' => 'both'], ['X-Inertia' => 'true'])
            ->assertRedirect();

        $this->actingAs($admin)
            ->post("/kds/{$order->id}/print", [], ['X-Inertia' => 'true'])
            ->assertRedirect();

        // 3. Unified /orders and /kds both render Orders/Index cleanly
        $this->actingAs($admin)->get('/orders')->assertOk();
        $this->actingAs($admin)->get('/kds')->assertOk();
    }
}
