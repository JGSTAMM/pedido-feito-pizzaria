<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Order;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\PaymentGatewayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class CheckoutProWalletPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_online_order_with_checkout_pro_creates_awaiting_payment_order_and_returns_mp_checkout_url(): void
    {
        $cashier = User::factory()->create(['role' => 'admin']);
        CashRegister::create([
            'user_id' => $cashier->id,
            'status' => 'open',
            'opening_balance' => 100.00,
            'opened_at' => now(),
        ]);

        StoreSetting::create([
            'store_name' => 'Pizzaria Lucchese',
            'is_open' => true,
            'opening_hours' => [
                'sunday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'monday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'tuesday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'wednesday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'thursday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'friday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
                'saturday' => ['is_open' => true, 'open' => '00:00', 'close' => '23:59'],
            ],
            'mercadopago_access_token' => 'APP_USR-test-token',
            'mercadopago_public_key' => 'APP_USR-test-pub',
        ]);

        $product = Product::create([
            'name' => 'Pizza Calabresa',
            'price' => 69.90,
            'category' => 'Pizzas',
            'is_active_delivery' => true,
            'is_active_pos' => true,
            'show_on_digital_menu' => true,
        ]);

        $mockGateway = Mockery::mock(PaymentGatewayService::class)->makePartial();
        $mockGateway->shouldReceive('createCheckoutPreference')
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'preference_id' => 'pref_wallet_123',
                    'init_point' => 'https://www.mercadopago.com.br/checkout/v1/redirect?pref_id=pref_wallet_123',
                ],
            ]);
        $this->app->instance(PaymentGatewayService::class, $mockGateway);

        $res = $this->postJson('/api/online-orders', [
            'customer_name' => 'Lucas ApplePay',
            'customer_phone' => '51999990011',
            'type' => 'pickup',
            'payment_method' => 'checkout_pro',
            'items' => [
                [
                    'type' => 'product',
                    'product_id' => $product->id,
                    'quantity' => 1,
                ],
            ],
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('payment.checkout_url', 'https://www.mercadopago.com.br/checkout/v1/redirect?pref_id=pref_wallet_123')
            ->assertJsonPath('payment.status', 'pending_checkout_pro');

        $orderId = $res->json('order_id');
        $order = Order::findOrFail($orderId);
        $this->assertSame(Order::STATUS_AWAITING_PAYMENT, $order->status);
        $this->assertSame(0, PrintJob::count());
    }
}
