<?php

use App\Http\Controllers\AiAgentsController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CustomerIdentityController;
use App\Http\Controllers\Api\DataController;
use App\Http\Controllers\Api\DigitalMenuController;
use App\Http\Controllers\Api\MarketplaceWebhookController;
use App\Http\Controllers\Api\OnlinePaymentController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PrintAgentController;
use App\Http\Controllers\IntegrationOAuthController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\MarketingController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;

// ═══════════════════════════════════════════
// ROTAS PÚBLICAS (com rate limiting)
// ═══════════════════════════════════════════

Route::middleware(['throttle:public-menu', EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, 'tenant.context'])->group(function () {
    Route::get('/digital-menu', [DigitalMenuController::class, 'index']);
    Route::post('/digital-menu/delivery-quote', [DigitalMenuController::class, 'deliveryQuote']);
    Route::post('/digital-menu/validate-coupon', [MarketingController::class, 'validateCouponApi']);
    Route::post('/digital-menu/cart-heartbeat', [MarketingController::class, 'recordCartHeartbeat']);
    Route::get('/digital-menu/customer-loyalty', [MarketingController::class, 'customerLoyalty']);
    Route::post('/landing/trial-leads', [LandingController::class, 'registerTrial']);
    Route::post('/customers/logout', [CustomerIdentityController::class, 'logout']);
});

Route::post('/customers/identify', [CustomerIdentityController::class, 'identify'])
    ->middleware(['throttle:15,1', EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, 'tenant.context']);

// Payment status polling — relaxed throttle to prevent 429 on 5-second intervals
Route::middleware(['throttle:payment-status', EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, 'tenant.context'])->group(function () {
    Route::get('/orders/{order}/payment-status', [OnlinePaymentController::class, 'paymentStatus']);
});

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

// Online Payment (público — o cliente faz o pedido sem login, rate limiter isolado)
Route::post('/online-orders', [OnlinePaymentController::class, 'store'])
    ->middleware(['throttle:online-orders', EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, 'tenant.context']);

Route::post('/payments/webhook/{tenantSlug?}', [OnlinePaymentController::class, 'webhook'])
    ->middleware('throttle:60,1');

Route::get('/webhooks/omnichannel/{tenantSlug?}', [AiAgentsController::class, 'verifyWebhookChallenge'])
    ->middleware('throttle:120,1');
Route::post('/webhooks/omnichannel/{tenantSlug?}', [AiAgentsController::class, 'webhookOmnichannel'])
    ->middleware('throttle:120,1');

Route::get('/webhooks/coexy/{tenantSlug?}', [AiAgentsController::class, 'verifyWebhookChallenge'])
    ->middleware('throttle:120,1');
Route::post('/webhooks/coexy/{tenantSlug?}', [AiAgentsController::class, 'webhookOmnichannel'])
    ->middleware('throttle:120,1');

Route::post('/webhooks/marketplace/{tenantSlug?}', [MarketplaceWebhookController::class, 'receive'])
    ->middleware('throttle:120,1');

Route::post('/webhooks/meta/data-deletion', [IntegrationOAuthController::class, 'metaDataDeletionCallback'])
    ->middleware('throttle:30,1')
    ->name('webhooks.meta.data-deletion');

// ═══════════════════════════════════════════
// LOCAL PRINT AGENT API (ESC/POS RAW)
// ═══════════════════════════════════════════
Route::middleware('throttle:print-agent')->group(function () {
    Route::match(['get', 'post'], '/print-agent/poll', [PrintAgentController::class, 'poll']);
    Route::post('/print-agent/jobs/{printJob}/ack', [PrintAgentController::class, 'ack']);
});

Route::middleware(['auth:sanctum', 'tenant.context'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    Route::middleware('role:admin,cashier,caixa,waiter,garcom')->group(function () {
        Route::get('/sync', [DataController::class, 'index']);
        Route::post('/orders', [OrderController::class, 'store']);
        Route::get('/tables/{table}/orders', [OrderController::class, 'getByTable']);
        Route::get('/orders/active', [OrderController::class, 'getAllActive']);
        Route::get('/orders/ready', [OrderController::class, 'getReady']);
        Route::post('/tables/{table}/pay', [OrderController::class, 'payAndCloseTable'])
            ->middleware('can:payAndClose,table');
    });

    Route::middleware('role:admin,cashier,caixa')->group(function () {
        Route::post('/tables/{table}/close', [OrderController::class, 'closeTable'])
            ->middleware(['throttle:10,1', 'can:closeWithoutPayment,table']);
    });
});
