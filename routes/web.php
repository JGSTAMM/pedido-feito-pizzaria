<?php

use App\Http\Controllers\AiAgentsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CashRegisterController;
use App\Http\Controllers\CmvRecipeController;
use App\Http\Controllers\ComplementGroupController;
use App\Http\Controllers\CourierController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerMenuController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\FlavorController;
use App\Http\Controllers\FloorController;
use App\Http\Controllers\IntegrationOAuthController;
use App\Http\Controllers\KdsController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\NeighborhoodController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PublicOrderPaymentController;
use App\Http\Controllers\PartnerRestaurantController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SaasAdminController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SizeController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WaiterController;
use App\Models\Order;
use Illuminate\Support\Facades\Route;

Route::get('/', [LandingController::class, 'index'])->name('home');
Route::get('/landing', [LandingController::class, 'index'])->name('landing');
Route::get('/planos', [LandingController::class, 'plans'])->name('landing.plans');
Route::get('/calcule-seu-cmv', [LandingController::class, 'cmvCalculator'])->name('landing.cmv');
Route::get('/integracoes', [LandingController::class, 'integrations'])->name('landing.integrations');
Route::get('/sobre-nos', [LandingController::class, 'about'])->name('landing.about');
Route::get('/parceiros', [LandingController::class, 'partners'])->name('landing.partners');
Route::get('/politica-de-privacidade', [LandingController::class, 'privacyPolicy'])->name('landing.privacy');
Route::get('/termos-de-uso', [LandingController::class, 'termsOfUse'])->name('landing.terms');
Route::get('/exclusao-de-dados', [LandingController::class, 'dataDeletion'])->name('landing.data-deletion');
Route::get('/funcionalidades/{slug}', [LandingController::class, 'feature'])
    ->where('slug', '[a-z0-9-]+')
    ->name('landing.feature');
Route::get('/r/{code}', [LandingController::class, 'referralRedirect'])
    ->where('code', '[A-Za-z0-9_-]+')
    ->name('landing.referral');
Route::post('/landing/trial', [LandingController::class, 'registerTrial'])->middleware('throttle:10,1')->name('landing.trial');

Route::redirect('/admin', '/dashboard');

Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::get('/forgot-password', [AuthController::class, 'showForgotPasswordForm'])->name('password.request');
Route::post('/forgot-password', [AuthController::class, 'sendPasswordResetLink'])->middleware('throttle:5,1')->name('password.email');
Route::get('/reset-password/{token}', [AuthController::class, 'showResetPasswordForm'])->name('password.reset');
Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1')->name('password.update');

Route::get('/menu', [CustomerMenuController::class, 'index'])->name('customer-menu.index');
Route::get('/menu/reset-locale', [CustomerMenuController::class, 'resetLocale'])->name('customer-menu.reset-locale');
Route::get('/menu/checkout', [CustomerMenuController::class, 'checkout'])->name('customer-menu.checkout');
Route::get('/menu/orders', [CustomerMenuController::class, 'orders'])->name('customer-menu.orders');
Route::get('/menu/cart', [CustomerMenuController::class, 'cart'])->name('customer-menu.cart');
Route::get('/menu/store-profile', [CustomerMenuController::class, 'storeProfile'])->name('customer-menu.store-profile');
Route::get('/menu/order/{order}/status', [CustomerMenuController::class, 'status'])->name('customer-menu.status');

// ── React/Inertia Tenant Routes ──
Route::middleware(['auth'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/subscription-blocked', [SaasAdminController::class, 'showBlockedScreen'])->name('subscription.blocked');
    Route::post('/subscription-blocked/generate-pix', [SaasAdminController::class, 'generateBlockedInvoicePix'])->name('subscription.blocked.pix');
    Route::get('/subscription-blocked/pix-status/{invoice}', [SaasAdminController::class, 'checkBlockedInvoicePixStatus'])->name('subscription.blocked.pix-status');

    Route::middleware(['super_admin'])->prefix('saas-admin')->group(function () {
        Route::get('/', [SaasAdminController::class, 'index'])->name('saas-admin.index');
        Route::post('/tenants', [SaasAdminController::class, 'storeTenant'])->name('saas-admin.tenants.store');
        Route::put('/tenants/{tenant}', [SaasAdminController::class, 'updateTenant'])->name('saas-admin.tenants.update');
        Route::patch('/tenants/{tenant}/toggle-suspension', [SaasAdminController::class, 'toggleSuspension'])->name('saas-admin.tenants.toggle-suspension');
        Route::post('/tenants/{tenant}/impersonate', [SaasAdminController::class, 'impersonateTenant'])->name('saas-admin.tenants.impersonate');
        Route::post('/stop-impersonation', [SaasAdminController::class, 'stopImpersonation'])->name('saas-admin.stop-impersonation');
        Route::delete('/tenants/{tenant}', [SaasAdminController::class, 'destroyTenant'])->name('saas-admin.tenants.destroy');

        Route::post('/invoices', [SaasAdminController::class, 'storeInvoice'])->name('saas-admin.invoices.store');
        Route::post('/invoices/batch', [SaasAdminController::class, 'generateMonthlyBatch'])->name('saas-admin.invoices.batch');
        Route::post('/invoices/{invoice}/generate-pix', [SaasAdminController::class, 'generateInvoicePix'])->name('saas-admin.invoices.generate-pix');
        Route::post('/invoices/{invoice}/mark-paid', [SaasAdminController::class, 'markInvoicePaid'])->name('saas-admin.invoices.mark-paid');
        Route::patch('/invoices/{invoice}/cancel', [SaasAdminController::class, 'cancelInvoice'])->name('saas-admin.invoices.cancel');

        Route::post('/leads/{lead}/convert', [SaasAdminController::class, 'convertLead'])->name('saas-admin.leads.convert');

        Route::post('/plans', [SaasAdminController::class, 'storePlan'])->name('saas-admin.plans.store');
        Route::put('/plans/{plan}', [SaasAdminController::class, 'updatePlan'])->name('saas-admin.plans.update');
        Route::patch('/plans/{plan}/toggle', [SaasAdminController::class, 'togglePlan'])->name('saas-admin.plans.toggle');
    });

    Route::middleware(['super_admin'])->group(function () {
        Route::post('/partner-restaurants', [PartnerRestaurantController::class, 'store'])->name('partners.store');
        Route::post('/partner-restaurants/{partnerRestaurant}', [PartnerRestaurantController::class, 'update'])->name('partners.update');
        Route::patch('/partner-restaurants/{partnerRestaurant}/toggle', [PartnerRestaurantController::class, 'toggle'])->name('partners.toggle');
        Route::delete('/partner-restaurants/{partnerRestaurant}', [PartnerRestaurantController::class, 'destroy'])->name('partners.destroy');
    });

    Route::middleware(['role:admin,supervisor,cashier,caixa', 'subscription.active'])->group(function () {
        Route::get('/nav-previews/{section}', [\App\Http\Controllers\NavigationPreviewController::class, 'show'])
            ->name('nav.preview');
        Route::get('/dashboard', [DashboardController::class, 'index']);
        Route::get('/pos', [PosController::class, 'index']);
        Route::post('/pos/order', [PosController::class, 'store']);
        Route::post('/pos/generate-pix', [PosController::class, 'generatePix'])
            ->middleware('throttle:20,1');
        Route::get('/pos/pix-status/{gatewayPaymentId}', [PosController::class, 'pixPaymentStatus'])
            ->middleware('throttle:30,1');
        Route::get('/api/customers/search', [CustomerController::class, 'search']);
        Route::get('/orders', [OrderController::class, 'index']);
        Route::post('/orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.update-status');
        Route::post('/orders/{order}/assign-courier', [OrderController::class, 'assignCourier'])->name('orders.assign-courier');
        Route::get('/reports', [ReportController::class, 'index']);
        Route::post('/reports/cmv', [ReportController::class, 'saveCmv'])->name('reports.cmv.save');
        Route::get('/reports/export', [ReportController::class, 'export']);
        Route::post('/reports/quality/story', [ReportController::class, 'generateReviewsStory'])->name('reports.quality.story');
        Route::post('/reports/quality/test-send', [ReportController::class, 'sendTestReviewSurvey'])->name('reports.quality.test-send');
        Route::post('/reports/quality/{review}/resolve', [ReportController::class, 'markReviewResolved'])->name('reports.quality.resolve');
        Route::get('/reports/customers/csv-template', [ReportController::class, 'downloadCustomersCsvTemplate'])->name('reports.customers.csv-template');
        Route::get('/reports/customers/csv-export', [ReportController::class, 'exportCustomersCsv'])->name('reports.customers.csv-export');
        Route::post('/reports/customers/csv-preview', [ReportController::class, 'previewCustomersCsv'])->name('reports.customers.csv-preview');
        Route::post('/reports/customers/csv-import', [ReportController::class, 'commitCustomersCsv'])->name('reports.customers.csv-import');

        Route::get('/couriers', [CourierController::class, 'index'])->name('couriers.index');
        Route::post('/couriers', [CourierController::class, 'store'])->name('couriers.store');
        Route::put('/couriers/{courier}', [CourierController::class, 'update'])->name('couriers.update');
        Route::delete('/couriers/{courier}', [CourierController::class, 'destroy'])->name('couriers.destroy');
        Route::post('/couriers/{courier}/call', [CourierController::class, 'callCourier'])
            ->middleware('throttle:30,1')
            ->name('couriers.call');

        Route::get('/marketing', [MarketingController::class, 'index'])->name('marketing.index');
        Route::post('/marketing/smart-rules', [MarketingController::class, 'saveSmartRules'])->name('marketing.smart-rules.save');
        Route::post('/marketing/chat-recovery', [MarketingController::class, 'saveChatRecoverySettings'])->name('marketing.chat-recovery.save');
        Route::post('/marketing/campaigns', [MarketingController::class, 'storeCampaign'])->name('marketing.campaigns.store');
        Route::post('/marketing/campaigns/{campaign}/toggle', [MarketingController::class, 'toggleCampaign'])->name('marketing.campaigns.toggle');
        Route::post('/marketing/campaigns/{campaign}/dispatch', [MarketingController::class, 'triggerDispatch'])->name('marketing.campaigns.dispatch');
        Route::post('/marketing/direct-dispatch', [MarketingController::class, 'sendDirectCustomerWhatsApp'])->name('marketing.direct-dispatch');
        Route::delete('/marketing/campaigns/{campaign}', [MarketingController::class, 'deleteCampaign'])->name('marketing.campaigns.destroy');
        Route::post('/marketing/abandoned-carts/{cart}/recover', [MarketingController::class, 'triggerCartRecovery'])->name('marketing.abandoned-carts.recover');
        Route::post('/marketing/ad-campaigns', [MarketingController::class, 'storeAdCampaign'])->name('marketing.ad-campaigns.store');
        Route::post('/marketing/ad-campaigns/sync-all', [MarketingController::class, 'syncAllAdCampaigns'])->name('marketing.ad-campaigns.sync-all');
        Route::post('/marketing/ad-campaigns/{adCampaign}/sync', [MarketingController::class, 'syncAdCampaign'])->name('marketing.ad-campaigns.sync');
        Route::post('/marketing/ad-campaigns/{adCampaign}/toggle', [MarketingController::class, 'toggleAdCampaign'])->name('marketing.ad-campaigns.toggle');
        Route::delete('/marketing/ad-campaigns/{adCampaign}', [MarketingController::class, 'deleteAdCampaign'])->name('marketing.ad-campaigns.destroy');
        Route::post('/marketing/coupons', [MarketingController::class, 'storeCoupon'])->name('marketing.coupons.store');
        Route::put('/marketing/coupons/{coupon}', [MarketingController::class, 'updateCoupon'])->name('marketing.coupons.update');
        Route::patch('/marketing/coupons/{coupon}/toggle', [MarketingController::class, 'toggleCoupon'])->name('marketing.coupons.toggle');
        Route::delete('/marketing/coupons/{coupon}', [MarketingController::class, 'destroyCoupon'])->name('marketing.coupons.destroy');
        Route::post('/marketing/loyalty', [MarketingController::class, 'updateLoyalty'])->name('marketing.loyalty.update');
        Route::post('/marketing/prospector/search', [MarketingController::class, 'searchProspects'])->name('marketing.prospector.search');
        Route::post('/marketing/prospector/import', [MarketingController::class, 'importProspects'])->name('marketing.prospector.import');
        Route::post('/marketing/prospector/manual-lead', [MarketingController::class, 'storeManualLead'])->name('marketing.prospector.manual');
        Route::patch('/marketing/leads/{lead}/status', [MarketingController::class, 'updateLeadStatus'])->name('marketing.leads.status');
        Route::post('/marketing/saas-creative', [MarketingController::class, 'generateSaasCreative'])->name('marketing.saas-creative');

        Route::get('/ai-agents', [AiAgentsController::class, 'index'])->name('ai-agents.index');
        Route::get('/ai-agents/team', [AiAgentsController::class, 'team'])->name('ai-agents.team');
        Route::post('/ai-agents/team/message', [AiAgentsController::class, 'postTeamMessage'])->name('ai-agents.team.message');
        Route::get('/ai-agents/team/message/{message}/status', [AiAgentsController::class, 'getTeamMessageStatus'])->name('ai-agents.team.message-status');
        Route::post('/ai-agents/team/actions/{pendingAction}/approve', [AiAgentsController::class, 'approvePendingAction'])->name('ai-agents.team.actions.approve');
        Route::post('/ai-agents/team/actions/{pendingAction}/reject', [AiAgentsController::class, 'rejectPendingAction'])->name('ai-agents.team.actions.reject');
        Route::post('/ai-agents/whatsapp-config', [AiAgentsController::class, 'updateWhatsappConfig'])->name('ai-agents.whatsapp-config');
        Route::post('/ai-agents/simulate', [AiAgentsController::class, 'simulateChat'])->name('ai-agents.simulate');
        Route::post('/ai-agents/conversations', [AiAgentsController::class, 'createConversation'])->name('ai-agents.conversations.store');
        Route::post('/ai-agents/conversations/{conversation}/operator-message', [AiAgentsController::class, 'sendOperatorMessage'])->name('ai-agents.conversations.operator-message');
        Route::post('/ai-agents/conversations/{conversation}/toggle-ai', [AiAgentsController::class, 'toggleConversationAi'])->name('ai-agents.conversations.toggle-ai');
        Route::post('/ai-agents/toggle-global-ai', [AiAgentsController::class, 'toggleGlobalAi'])->name('ai-agents.toggle-global-ai');
        Route::post('/ai-agents/conversations/{conversation}/save-lead', [AiAgentsController::class, 'saveLeadFromChat'])->name('ai-agents.conversations.save-lead');
        Route::post('/ai-agents/conversations/{conversation}/convert-trial', [AiAgentsController::class, 'convertConversationToTrial'])->name('ai-agents.conversations.convert-trial');
        Route::post('/ai-agents/create-order', [AiAgentsController::class, 'createOrderFromChat'])->name('ai-agents.create-order');
        Route::post('/ai-agents/run-all-autonomous', [AiAgentsController::class, 'runAllAutonomous'])->name('ai-agents.run-all');
        Route::post('/ai-agents/social-posts', [AiAgentsController::class, 'storeSocialPost'])->name('ai-agents.social-posts.store');
        Route::post('/ai-agents/social-posts/{post}/publish', [AiAgentsController::class, 'publishSocialPost'])->name('ai-agents.social-posts.publish');
        Route::delete('/ai-agents/social-posts/{post}', [AiAgentsController::class, 'deleteSocialPost'])->name('ai-agents.social-posts.destroy');
        Route::post('/ai-agents/{agentId}/action', [AiAgentsController::class, 'executeAgentAction'])->name('ai-agents.execute-action');
        Route::post('/ai-agents/{agentId}/toggle-autonomy', [AiAgentsController::class, 'toggleAgentAutonomy'])->name('ai-agents.toggle-autonomy');

        Route::get('/attendance', [AiAgentsController::class, 'attendance'])->name('attendance.index');
        Route::post('/attendance/block-contact', [AiAgentsController::class, 'blockContact'])->name('attendance.block-contact');
        Route::delete('/attendance/blocked-contacts/{blockedContact}', [AiAgentsController::class, 'unblockContact'])->name('attendance.unblock-contact');
        Route::post('/attendance/recovery-coupon', [AiAgentsController::class, 'updateRecoveryCoupon'])->name('attendance.recovery-coupon');
        Route::post('/attendance/customers/{customer}/flags', [AiAgentsController::class, 'toggleCustomerFlags'])->name('attendance.customers.flags');
        Route::post('/attendance/automations', [AiAgentsController::class, 'saveAttendanceAutomations'])->name('attendance.automations.save');

        Route::get('/cash-register', [CashRegisterController::class, 'index']);
        Route::post('/cash-register/open', [CashRegisterController::class, 'open']);
        Route::post('/cash-register/movement', [CashRegisterController::class, 'storeMovement'])->name('cash-register.movement');
        Route::post('/cash-register/close', [CashRegisterController::class, 'close'])
            ->middleware('can:closeCashRegister,'.Order::class);

        Route::resource('/expenses', ExpenseController::class)->except(['create', 'show', 'edit']);

        Route::get('/products', [ProductController::class, 'index'])->name('products');
        Route::get('/products/banners', [ProductController::class, 'banners'])->name('products.banners');
        Route::post('/products/banners/generate', [ProductController::class, 'generateBanner'])->name('products.banners.generate');
        Route::post('/products/banners/{banner}/regenerate', [ProductController::class, 'regenerateBanner'])->name('products.banners.regenerate');
        Route::post('/products/banners/reorder', [ProductController::class, 'reorderBanners'])->name('products.banners.reorder');
        Route::post('/products/banners/{banner}/toggle', [ProductController::class, 'toggleBanner'])->name('products.banners.toggle');
        Route::delete('/products/banners/{banner}', [ProductController::class, 'destroyBanner'])->name('products.banners.destroy');
        Route::post('/products/complement-groups', [ComplementGroupController::class, 'store'])->name('products.complement-groups.store');
        Route::put('/products/complement-groups/{complementGroup}', [ComplementGroupController::class, 'update'])->name('products.complement-groups.update');
        Route::patch('/products/complement-groups/{complementGroup}/status', [ComplementGroupController::class, 'toggleStatus'])->name('products.complement-groups.status');
        Route::delete('/products/complement-groups/{complementGroup}', [ComplementGroupController::class, 'destroy'])->name('products.complement-groups.destroy');
        Route::post('/products/category-schedules', [ProductController::class, 'updateCategorySchedules'])->name('products.category-schedules');
        Route::post('/products/ingredients', [CmvRecipeController::class, 'storeIngredient'])->name('products.ingredients.store');
        Route::put('/products/ingredients/{ingredient}', [CmvRecipeController::class, 'updateIngredient'])->name('products.ingredients.update');
        Route::delete('/products/ingredients/{ingredient}', [CmvRecipeController::class, 'destroyIngredient'])->name('products.ingredients.destroy');
        Route::post('/products/recipes', [CmvRecipeController::class, 'saveRecipe'])->name('products.recipes.save');
        Route::post('/products/recipes/suggest-ai', [CmvRecipeController::class, 'suggestWithAi'])->name('products.recipes.suggest-ai');
        Route::post('/products/nfe/preview', [CmvRecipeController::class, 'previewNfeXml'])->name('products.nfe.preview');
        Route::post('/products/nfe/apply', [CmvRecipeController::class, 'applyNfeXml'])->name('products.nfe.apply');
        Route::get('/products/cmv/consumption', [CmvRecipeController::class, 'consumption'])->name('products.cmv.consumption');
        Route::post('/products', [ProductController::class, 'store']);
        Route::post('/products/toggle-category', [ProductController::class, 'toggleCategoryStatus'])->name('products.toggle-category');
        Route::post('/products/remove-category-discounts', [ProductController::class, 'removeCategoryDiscounts'])->name('products.remove-category-discounts');
        Route::put('/products/{product}', [ProductController::class, 'update']);
        Route::patch('/products/{product}/stock', [ProductController::class, 'updateStock'])->name('products.stock');
        Route::patch('/products/{product}/toggle-status', [ProductController::class, 'toggleStatus']);
        Route::patch('/products/{product}/toggle-promotion', [ProductController::class, 'togglePromotion'])->name('products.toggle-promotion');
        Route::delete('/products/{product}', [ProductController::class, 'destroy']);

        Route::get('/flavors', [FlavorController::class, 'index'])->name('flavors');
        Route::post('/flavors', [FlavorController::class, 'store']);
        Route::put('/flavors/{flavor}', [FlavorController::class, 'update']);
        Route::patch('/flavors/{flavor}/toggle-status', [FlavorController::class, 'toggleStatus']);
        Route::delete('/flavors/{flavor}', [FlavorController::class, 'destroy']);

        Route::get('/sizes', [SizeController::class, 'index'])->name('sizes');
        Route::post('/sizes', [SizeController::class, 'store']);
        Route::put('/sizes/{size}', [SizeController::class, 'update']);
        Route::delete('/sizes/{size}', [SizeController::class, 'destroy']);

        Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
        Route::post('/settings/status', [SettingsController::class, 'updateStoreStatus']);
        Route::post('/settings/high-demand', [SettingsController::class, 'toggleHighDemand'])->name('settings.high-demand');
        Route::post('/settings/preorder', [SettingsController::class, 'togglePreorder'])->name('settings.preorder');
        Route::post('/settings/hours', [SettingsController::class, 'updateOpeningHours']);
        Route::post('/settings/receipt', [SettingsController::class, 'updateReceipt']);
        Route::post('/settings/printers/test-agent', [SettingsController::class, 'testPrint']);

        Route::middleware('role:admin')->group(function () {
            Route::resource('/users', UserController::class)->except(['create', 'show', 'edit']);
            Route::patch('/users/{user}/toggle-active', [UserController::class, 'toggleActive'])->name('users.toggle-active');
            Route::post('/users/{user}/revoke-sessions', [UserController::class, 'revokeSessions'])->name('users.revoke-sessions');
            Route::post('/users/{user}/reset-link', [UserController::class, 'generateResetLink'])->name('users.reset-link');

            Route::post('/settings/profile', [SettingsController::class, 'updateProfile']);
            Route::post('/settings/branding', [SettingsController::class, 'updateBranding']);
            Route::post('/settings/integrations', [SettingsController::class, 'updateIntegrations']);
            Route::post('/settings/integrations/test', [SettingsController::class, 'testIntegration'])->name('settings.integrations.test');
            Route::get('/settings/whatsapp/status', [SettingsController::class, 'whatsappBridgeStatus'])->name('settings.whatsapp.status');
            Route::post('/settings/whatsapp/connect', [SettingsController::class, 'connectWhatsAppBridge'])->name('settings.whatsapp.connect');
            Route::post('/settings/whatsapp/disconnect', [SettingsController::class, 'disconnectWhatsAppBridge'])->name('settings.whatsapp.disconnect');
            Route::post('/settings/printers', [SettingsController::class, 'storePrinter']);
            Route::put('/settings/printers/{printer}', [SettingsController::class, 'updatePrinter']);
            Route::delete('/settings/printers/{printer}', [SettingsController::class, 'destroyPrinter']);
            Route::post('/settings/printers/regenerate-token', [SettingsController::class, 'regenerateAgentToken']);
            Route::post('/settings/printers/agent-config', [SettingsController::class, 'updateAgentConfig']);
            Route::get('/settings/printers/download-agent', [SettingsController::class, 'downloadPrintAgent'])->name('settings.printers.download-agent');
            Route::get('/settings/printers/download-config', [SettingsController::class, 'downloadPrintConfig'])->name('settings.printers.download-config');
            Route::post('/settings/printers/clear-queue', [SettingsController::class, 'clearPrintQueue']);
            Route::post('/settings/printers/retry-failed', [SettingsController::class, 'retryFailedPrintJobs']);

            Route::get('/oauth/{provider}/redirect', [IntegrationOAuthController::class, 'redirect'])->name('oauth.redirect');
            Route::get('/oauth/{provider}/callback', [IntegrationOAuthController::class, 'callback'])->name('oauth.callback');
            Route::post('/oauth/{provider}/select-assets', [IntegrationOAuthController::class, 'selectAssets'])->name('oauth.select-assets');
            Route::post('/oauth/{provider}/disconnect', [IntegrationOAuthController::class, 'disconnect'])->name('oauth.disconnect');
        });
    });

    Route::middleware(['role:admin,supervisor,cashier,caixa,waiter,garcom', 'subscription.active'])->group(function () {
        Route::get('/neighborhoods', [NeighborhoodController::class, 'index'])->name('neighborhoods.index');
        Route::post('/neighborhoods/validate-admin-pin', [NeighborhoodController::class, 'validateAdminPin'])
            ->middleware('throttle:5,1')
            ->name('neighborhoods.validate-admin-pin');
        Route::post('/neighborhoods/lock-admin-pin', [NeighborhoodController::class, 'lockAdminPin'])
            ->name('neighborhoods.lock-admin-pin');
        Route::post('/neighborhoods/bulk-update', [NeighborhoodController::class, 'bulkUpdate'])
            ->middleware('throttle:15,1')
            ->name('neighborhoods.bulk-update');
        Route::post('/neighborhoods', [NeighborhoodController::class, 'store'])
            ->middleware('throttle:15,1')
            ->name('neighborhoods.store');
        Route::put('/neighborhoods/{neighborhood}', [NeighborhoodController::class, 'update'])
            ->middleware('throttle:15,1')
            ->name('neighborhoods.update');
        Route::delete('/neighborhoods/{neighborhood}', [NeighborhoodController::class, 'destroy'])
            ->middleware('throttle:15,1')
            ->name('neighborhoods.destroy');

        Route::get('/kds', [KdsController::class, 'index']);
        Route::post('/kds/{order}/status/{status}', [KdsController::class, 'updateStatus']);
        Route::post('/kds/{order}/print', [KdsController::class, 'reprint']);
        Route::post('/orders/{order}/print', [OrderController::class, 'printOrder'])->name('orders.print');
        Route::get('/kds/print-agent-status', [KdsController::class, 'agentStatus']);
        Route::get('/api/customers/search', [CustomerController::class, 'search']);
        Route::post('/orders/{order}/delete-with-pin', [OrderController::class, 'destroyWithPin'])
            ->middleware('throttle:10,1')
            ->name('orders.destroy-with-pin');
        Route::post('/orders/{order}/cancel-refund', [OrderController::class, 'cancelAndRefund'])
            ->middleware('throttle:10,1')
            ->name('orders.cancel-refund');
        Route::post('/orders/{order}/items/{item}/delete-with-pin', [OrderController::class, 'destroyItemWithPin'])
            ->middleware('throttle:10,1')
            ->name('orders.items.destroy-with-pin');
        Route::post('/orders/{order}/pay', [OrderController::class, 'receivePayment'])
            ->middleware('throttle:15,1')
            ->name('orders.receive-payment');
        Route::post('/orders/{order}/print-bill', [OrderController::class, 'printBill'])
            ->middleware('throttle:15,1')
            ->name('orders.print-bill');
        Route::post('/orders/{order}/transfer-to-table', [OrderController::class, 'transferToTable'])
            ->middleware('throttle:20,1')
            ->name('orders.transfer-to-table');
        Route::get('/floor', [FloorController::class, 'index']);
        Route::post('/floor/{table}/add-items', [FloorController::class, 'addItems']);
        Route::post('/floor/{table}/clear-comanda', [FloorController::class, 'clearComanda'])
            ->middleware('throttle:10,1')
            ->name('floor.clear-comanda');
        Route::post('/floor/{table}/transfer', [FloorController::class, 'transfer'])
            ->middleware('throttle:20,1')
            ->name('floor.transfer');
        Route::post('/floor/{table}/release', [FloorController::class, 'releaseEmpty'])
            ->middleware('throttle:20,1')
            ->name('floor.release');
        Route::post('/floor/validate-supervisor-pin', [FloorController::class, 'validateSupervisorPin'])
            ->middleware('throttle:5,1');
        Route::post('/floor/{table}/pay', [FloorController::class, 'payAndClose'])
            ->middleware('throttle:15,1');
        Route::post('/floor/{table}/print-bill', [FloorController::class, 'printBill']);
        Route::post('/floor/{table}/generate-pix', [FloorController::class, 'generatePix'])
            ->middleware('throttle:20,1');
        Route::get('/floor/pix-status/{order}', [FloorController::class, 'pixPaymentStatus'])
            ->middleware('throttle:30,1');
    });

    Route::middleware('role:admin')->group(function () {
        Route::post('/floor', [FloorController::class, 'store']);
        Route::put('/floor/{table}', [FloorController::class, 'update']);
        Route::delete('/floor/{table}', [FloorController::class, 'destroy']);
        Route::post('/settings/supervisor-pin', [SettingsController::class, 'updateSupervisorPin'])
            ->name('settings.supervisor-pin.update');
        Route::delete('/settings/supervisor-pin/{user}', [SettingsController::class, 'clearSupervisorPin'])
            ->name('settings.supervisor-pin.destroy');
    });

    Route::middleware(['role:admin,supervisor,cashier,caixa,waiter,garcom', 'subscription.active'])->group(function () {
        Route::get('/waiter', [WaiterController::class, 'index']);
        Route::get('/waiter/counter', [WaiterController::class, 'counter'])->name('waiter.counter');
        Route::post('/waiter/counter/order', [WaiterController::class, 'storeCounterOrder'])->name('waiter.counter.store');
        Route::get('/waiter/orders', [WaiterController::class, 'orders']);
        Route::get('/waiter/profile', [WaiterController::class, 'profile']);
    });
});

// Store slug menu routes (e.g. www.pedidofeito.tech/sresralucchese) — kept last to avoid route collisions
Route::prefix('{storeSlug}')
    ->where(['storeSlug' => '[a-z0-9-]+'])
    ->group(function () {
        Route::get('/', [CustomerMenuController::class, 'storeBySlug'])->name('customer-menu.store-slug');
        Route::get('/mesa/{tableId}', [CustomerMenuController::class, 'tableQrBySlug'])->name('customer-menu.slug.table-qr');
        Route::post('/mesa/sair', [CustomerMenuController::class, 'exitTableQrBySlug'])->name('customer-menu.slug.table-qr-exit');
        Route::get('/checkout', [CustomerMenuController::class, 'checkoutBySlug'])->name('customer-menu.slug.checkout');
        Route::get('/orders', [CustomerMenuController::class, 'ordersBySlug'])->name('customer-menu.slug.orders');
        Route::get('/cart', [CustomerMenuController::class, 'cartBySlug'])->name('customer-menu.slug.cart');
        Route::get('/store-profile', [CustomerMenuController::class, 'storeProfileBySlug'])->name('customer-menu.slug.store-profile');
        Route::get('/order/{order}/status', [CustomerMenuController::class, 'statusBySlug'])->name('customer-menu.slug.status');
        Route::get('/pagar/{order}', [PublicOrderPaymentController::class, 'show'])->name('public.order.pay');
        Route::middleware('signed')->group(function () {
            Route::get('/pagar/{order}/status', [PublicOrderPaymentController::class, 'status'])->name('public.order.pay.status');
            Route::post('/pagar/{order}/pix', [PublicOrderPaymentController::class, 'generatePix'])->name('public.order.pay.pix');
            Route::post('/pagar/{order}/card-link', [PublicOrderPaymentController::class, 'createCardLink'])->name('public.order.pay.card');
        });
    });
