<?php

namespace App\Http\Controllers;

use App\Models\PartnerRestaurant;
use App\Models\AiTenantUsage;
use App\Models\SaasInvoice;
use App\Models\SaasPlan;
use App\Models\SaasTenant;
use App\Models\StoreSetting;
use App\Models\TrialLead;
use App\Models\User;
use App\Services\PaymentGatewayService;
use App\Services\SaasBillingService;
use App\Services\TenantProvisioningService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Inertia;

class SaasAdminController extends Controller
{
    public function index(SaasBillingService $billingService, PaymentGatewayService $gateway)
    {
        $today = now();
        $monthStart = $today->copy()->startOfMonth();

        $monthStr = $today->format('Y-m');
        $aiUsageByTenant = AiTenantUsage::withoutGlobalScopes()
            ->where('year_month', $monthStr)
            ->get()
            ->keyBy('saas_tenant_id');

        $tenants = SaasTenant::clientTenants()
            ->with(['plan', 'owner', 'partnerRestaurant'])
            ->withCount('users')
            ->orderByDesc('created_at')
            ->get()
            ->map(function (SaasTenant $t) use ($today, $billingService, $aiUsageByTenant) {
                $openInvoice = $t->invoices()
                    ->whereIn('status', ['pending', 'overdue'])
                    ->orderBy('due_date')
                    ->first();

                $billingSnapshot = $billingService->buildBillingSnapshot($t);

                return [
                    'id' => $t->id,
                    'restaurant_name' => $t->restaurant_name,
                    'slug' => $t->slug,
                    'cnpj_cpf' => $t->cnpj_cpf,
                    'segment' => $t->segment,
                    'city' => $t->city,
                    'state' => $t->state,
                    'menu_url' => $t->menu_url,
                    'owner_name' => $t->owner_name,
                    'owner_email' => $t->owner_email,
                    'owner_phone' => $t->owner_phone,
                    'owner_phone_formatted' => User::formatPhone($t->owner_phone),
                    'owner_user_id' => $t->owner_user_id,
                    'partner_restaurant_id' => $t->partner_restaurant_id,
                    'show_in_carousel' => (bool) ($t->partnerRestaurant?->is_active ?? false),
                    'saas_plan_id' => $t->saas_plan_id,
                    'plan_name' => $t->plan?->name ?? 'Plano',
                    'monthly_fee' => (float) $t->monthly_fee,
                    'billing_day' => (int) $t->billing_day,
                    'grace_period_days' => (int) $t->grace_period_days,
                    'ai_monthly_message_limit' => $t->effectiveAiMonthlyLimit(),
                    'ai_messages_used_month' => (int) ($aiUsageByTenant->get($t->id)?->messages_count ?? 0),
                    'subscription_status' => $t->subscription_status,
                    'trial_ends_at' => $t->trial_ends_at?->toDateString(),
                    'trial_ends_human' => $t->trial_ends_at?->format('d/m/Y'),
                    'started_at' => $t->started_at?->toDateString(),
                    'next_due_date' => $t->next_due_date?->toDateString(),
                    'next_due_human' => $t->next_due_date?->format('d/m/Y'),
                    'days_overdue' => $t->daysOverdue($today),
                    'is_overdue' => $t->isOverdue($today),
                    'is_blocked' => $t->isBlockedByBilling($today),
                    'users_count' => (int) ($t->users_count ?? 0),
                    'notes' => $t->notes,
                    'billing_snapshot' => $billingSnapshot,
                    'open_invoice' => $openInvoice ? [
                        'id' => $openInvoice->id,
                        'amount' => (float) $openInvoice->amount,
                        'due_date' => $openInvoice->due_date?->format('d/m/Y'),
                        'reference_month' => $openInvoice->reference_month,
                        'status' => $openInvoice->status,
                        'has_pix' => ! empty($openInvoice->pix_qr_code),
                    ] : null,
                ];
            })
            ->values();

        $plans = SaasPlan::withCount(['tenants' => fn ($q) => $q->where('is_internal_hq', false)])
            ->orderBy('sort_order')
            ->orderBy('monthly_price')
            ->get()
            ->values();

        $invoices = SaasInvoice::with('tenant')
            ->orderByDesc('due_date')
            ->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->map(fn (SaasInvoice $inv) => [
                'id' => $inv->id,
                'saas_tenant_id' => $inv->saas_tenant_id,
                'restaurant_name' => $inv->tenant?->restaurant_name ?? 'Cliente',
                'owner_phone' => $inv->tenant?->owner_phone,
                'reference_month' => $inv->reference_month,
                'amount' => (float) $inv->amount,
                'due_date' => $inv->due_date?->toDateString(),
                'due_human' => $inv->due_date?->format('d/m/Y'),
                'paid_human' => $inv->paid_at?->format('d/m/Y H:i'),
                'payment_method' => $inv->payment_method,
                'status' => $inv->status,
                'notes' => $inv->notes,
                'pix_qr_code' => $inv->pix_qr_code,
                'pix_qr_code_base64' => $inv->pix_qr_code_base64,
            ])
            ->values();

        $trialLeads = TrialLead::with('convertedTenant:id,restaurant_name')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (TrialLead $lead) => [
                'id' => $lead->id,
                'name' => $lead->name,
                'restaurant_name' => $lead->restaurant_name,
                'segment' => $lead->segment,
                'city' => collect([$lead->city, $lead->state])->filter()->implode(' - '),
                'source' => $lead->source ?: 'landing',
                'phone' => $lead->phone,
                'phone_formatted' => User::formatPhone($lead->phone),
                'email' => $lead->email,
                'monthly_revenue' => $lead->monthly_revenue,
                'status' => $lead->status,
                'converted_tenant_id' => $lead->converted_tenant_id,
                'converted_restaurant_name' => $lead->convertedTenant?->restaurant_name,
                'created_human' => $lead->created_at?->format('d/m/Y H:i'),
            ])
            ->values();

        $mrr = $tenants
            ->where('subscription_status', 'active')
            ->sum('monthly_fee');

        $monthReceived = (float) SaasInvoice::where('status', 'paid')
            ->where('paid_at', '>=', $monthStart)
            ->sum('amount');

        return Inertia::render('SaasAdmin/Index', [
            'tenants' => $tenants,
            'plans' => $plans,
            'invoices' => $invoices,
            'trialLeads' => $trialLeads,
            'kpis' => [
                'mrr' => round((float) $mrr, 2),
                'active_tenants' => $tenants->where('subscription_status', 'active')->count(),
                'trial_tenants' => $tenants->where('subscription_status', 'trial')->count(),
                'overdue_or_blocked' => $tenants->filter(fn ($t) => $t['is_overdue'] || $t['is_blocked'])->count(),
                'month_received' => round($monthReceived, 2),
                'new_leads' => $trialLeads->whereNull('converted_tenant_id')->count(),
            ],
            'currentMonth' => $today->format('Y-m'),
            'hasSaasMercadoPago' => $gateway->resolveSaasPlatformAccessToken() !== '',
        ]);
    }

    public function storeTenant(Request $request)
    {
        $validated = $request->validate([
            'restaurant_name' => ['required', 'string', 'max:160'],
            'cnpj_cpf' => ['nullable', 'string', 'max:30'],
            'segment' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:10'],
            'menu_url' => ['nullable', 'string', 'max:500'],
            'owner_name' => ['required', 'string', 'max:150'],
            'owner_email' => ['required', 'email', 'max:160'],
            'owner_phone' => ['nullable', 'string', 'max:25'],
            'owner_password' => ['nullable', 'string', 'min:4', 'max:100'],
            'saas_plan_id' => ['required', 'uuid', 'exists:saas_plans,id'],
            'monthly_fee' => ['nullable', 'numeric', 'min:0'],
            'billing_day' => ['required', 'integer', 'min:1', 'max:28'],
            'grace_period_days' => ['nullable', 'integer', 'min:0', 'max:30'],
            'ai_monthly_message_limit' => ['nullable', 'integer', 'min:50', 'max:1000000'],
            'subscription_status' => ['required', 'in:trial,active,past_due,suspended'],
            'next_due_date' => ['nullable', 'date'],
            'show_in_carousel' => ['nullable', 'boolean'],
            'create_first_invoice' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $plan = SaasPlan::findOrFail($validated['saas_plan_id']);
        $normalizedPhone = User::normalizePhone($validated['owner_phone'] ?? null);
        $ownerEmail = strtolower(trim($validated['owner_email']));

        $existingByEmail = User::where('email', $ownerEmail)->first();
        if ($normalizedPhone) {
            $phoneConflict = User::where('phone', $normalizedPhone)
                ->when($existingByEmail, fn ($q) => $q->where('id', '!=', $existingByEmail->id))
                ->exists();
            if ($phoneConflict) {
                return redirect()->back()->withErrors([
                    'owner_phone' => 'Este celular já está vinculado a outro login no sistema.',
                ]);
            }
        }

        DB::transaction(function () use ($validated, $plan, $normalizedPhone, $ownerEmail, $existingByEmail, $request) {
            $owner = $existingByEmail;
            if (! $owner) {
                $password = ! empty($validated['owner_password']) ? $validated['owner_password'] : 'pedido123';
                $owner = User::create([
                    'name' => $validated['owner_name'],
                    'email' => $ownerEmail,
                    'phone' => $normalizedPhone,
                    'password' => Hash::make($password),
                    'role' => 'admin',
                    'is_active' => $validated['subscription_status'] !== 'suspended',
                    'is_super_admin' => false,
                ]);
            }

            $tenantSlug = SaasTenant::makeUniqueSlug($validated['restaurant_name']);
            $resolvedMenuUrl = (! empty($validated['menu_url']) && trim((string) $validated['menu_url']) !== '/menu')
                ? trim((string) $validated['menu_url'])
                : '/'.$tenantSlug;

            $partner = null;
            if ($request->boolean('show_in_carousel')) {
                $partner = PartnerRestaurant::create([
                    'name' => $validated['restaurant_name'],
                    'slug' => PartnerRestaurant::makeUniqueSlug($validated['restaurant_name']),
                    'initials' => PartnerRestaurant::deriveInitials($validated['restaurant_name']),
                    'segment' => $validated['segment'] ?? null,
                    'city' => collect([$validated['city'] ?? null, $validated['state'] ?? null])->filter()->implode(' - ') ?: null,
                    'menu_url' => $resolvedMenuUrl,
                    'sort_order' => PartnerRestaurant::count() + 1,
                    'is_active' => true,
                ]);
            }

            $billingDay = (int) $validated['billing_day'];
            $nextDueDate = ! empty($validated['next_due_date'])
                ? Carbon::parse($validated['next_due_date'])
                : ($validated['subscription_status'] === 'trial'
                    ? now()->addDays($plan->trial_days ?: 15)
                    : now()->addMonthNoOverflow()->day(min($billingDay, now()->addMonthNoOverflow()->daysInMonth)));

            $tenant = SaasTenant::create([
                'restaurant_name' => $validated['restaurant_name'],
                'slug' => $tenantSlug,
                'cnpj_cpf' => $validated['cnpj_cpf'] ?? null,
                'segment' => $validated['segment'] ?? null,
                'city' => $validated['city'] ?? null,
                'state' => $validated['state'] ?? null,
                'menu_url' => $resolvedMenuUrl,
                'owner_name' => $validated['owner_name'],
                'owner_email' => $ownerEmail,
                'owner_phone' => $normalizedPhone,
                'owner_user_id' => $owner->id,
                'partner_restaurant_id' => $partner?->id,
                'saas_plan_id' => $plan->id,
                'monthly_fee' => $validated['monthly_fee'] ?? $plan->monthly_price,
                'billing_day' => $billingDay,
                'grace_period_days' => (int) ($validated['grace_period_days'] ?? 5),
                'ai_monthly_message_limit' => (int) ($validated['ai_monthly_message_limit'] ?? config('services.ai.default_monthly_quota', 1000)),
                'subscription_status' => $validated['subscription_status'],
                'trial_ends_at' => $validated['subscription_status'] === 'trial'
                    ? now()->addDays($plan->trial_days ?: 15)
                    : null,
                'started_at' => now()->toDateString(),
                'next_due_date' => $nextDueDate->toDateString(),
                'suspended_at' => $validated['subscription_status'] === 'suspended' ? now() : null,
                'notes' => $validated['notes'] ?? null,
            ]);

            if (! $owner->is_super_admin) {
                $owner->forceFill(['saas_tenant_id' => $tenant->id])->save();
            }

            app(TenantProvisioningService::class)->provision($tenant);

            if ($request->boolean('create_first_invoice', $validated['subscription_status'] === 'active')) {
                SaasInvoice::create([
                    'saas_tenant_id' => $tenant->id,
                    'reference_month' => $nextDueDate->format('Y-m'),
                    'amount' => $tenant->monthly_fee,
                    'due_date' => $nextDueDate->toDateString(),
                    'payment_method' => 'pix',
                    'status' => 'pending',
                ]);
            }
        });

        return redirect()->back()->with('success', 'Cliente mensal cadastrado e login provisionado com sucesso!');
    }

    public function updateTenant(Request $request, SaasTenant $tenant)
    {
        $validated = $request->validate([
            'restaurant_name' => ['required', 'string', 'max:160'],
            'cnpj_cpf' => ['nullable', 'string', 'max:30'],
            'segment' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:10'],
            'menu_url' => ['nullable', 'string', 'max:500'],
            'owner_name' => ['required', 'string', 'max:150'],
            'owner_email' => ['required', 'email', 'max:160'],
            'owner_phone' => ['nullable', 'string', 'max:25'],
            'owner_password' => ['nullable', 'string', 'min:4', 'max:100'],
            'saas_plan_id' => ['required', 'uuid', 'exists:saas_plans,id'],
            'monthly_fee' => ['required', 'numeric', 'min:0'],
            'billing_day' => ['required', 'integer', 'min:1', 'max:28'],
            'grace_period_days' => ['required', 'integer', 'min:0', 'max:30'],
            'ai_monthly_message_limit' => ['nullable', 'integer', 'min:50', 'max:1000000'],
            'subscription_status' => ['required', 'in:trial,active,past_due,suspended,cancelled'],
            'next_due_date' => ['nullable', 'date'],
            'show_in_carousel' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $normalizedPhone = User::normalizePhone($validated['owner_phone'] ?? null);
        $ownerEmail = strtolower(trim($validated['owner_email']));

        DB::transaction(function () use ($validated, $tenant, $normalizedPhone, $ownerEmail, $request) {
            $owner = $tenant->owner;
            if (! $owner) {
                $owner = User::where('email', $ownerEmail)->first();
            }

            if ($owner && ! $owner->is_super_admin) {
                $emailInUse = User::where('email', $ownerEmail)->where('id', '!=', $owner->id)->exists();
                $phoneInUse = $normalizedPhone
                    ? User::where('phone', $normalizedPhone)->where('id', '!=', $owner->id)->exists()
                    : false;

                $ownerUpdate = [
                    'name' => $validated['owner_name'],
                    'saas_tenant_id' => $tenant->id,
                    'is_active' => ! in_array($validated['subscription_status'], ['suspended', 'cancelled'], true),
                ];
                if (! $emailInUse) {
                    $ownerUpdate['email'] = $ownerEmail;
                }
                if (! $phoneInUse) {
                    $ownerUpdate['phone'] = $normalizedPhone;
                }
                if (! empty($validated['owner_password'])) {
                    $ownerUpdate['password'] = Hash::make($validated['owner_password']);
                }
                $owner->forceFill($ownerUpdate)->save();
            }

            $partnerId = $tenant->partner_restaurant_id;
            $showInCarousel = $request->boolean('show_in_carousel');
            if ($showInCarousel) {
                if ($tenant->partnerRestaurant) {
                    $tenant->partnerRestaurant->update([
                        'name' => $validated['restaurant_name'],
                        'segment' => $validated['segment'] ?? null,
                        'city' => collect([$validated['city'] ?? null, $validated['state'] ?? null])->filter()->implode(' - ') ?: null,
                        'menu_url' => ($validated['menu_url'] ?? '') !== '' ? $validated['menu_url'] : '/menu',
                        'is_active' => true,
                    ]);
                } else {
                    $partner = PartnerRestaurant::create([
                        'name' => $validated['restaurant_name'],
                        'slug' => PartnerRestaurant::makeUniqueSlug($validated['restaurant_name']),
                        'initials' => PartnerRestaurant::deriveInitials($validated['restaurant_name']),
                        'segment' => $validated['segment'] ?? null,
                        'city' => collect([$validated['city'] ?? null, $validated['state'] ?? null])->filter()->implode(' - ') ?: null,
                        'menu_url' => ($validated['menu_url'] ?? '') !== '' ? $validated['menu_url'] : '/menu',
                        'sort_order' => PartnerRestaurant::count() + 1,
                        'is_active' => true,
                    ]);
                    $partnerId = $partner->id;
                }
            } elseif ($tenant->partnerRestaurant) {
                $tenant->partnerRestaurant->update(['is_active' => false]);
            }

            $tenant->update([
                'restaurant_name' => $validated['restaurant_name'],
                'cnpj_cpf' => $validated['cnpj_cpf'] ?? null,
                'segment' => $validated['segment'] ?? null,
                'city' => $validated['city'] ?? null,
                'state' => $validated['state'] ?? null,
                'menu_url' => ($validated['menu_url'] ?? '') !== '' ? $validated['menu_url'] : '/menu',
                'owner_name' => $validated['owner_name'],
                'owner_email' => $ownerEmail,
                'owner_phone' => $normalizedPhone,
                'owner_user_id' => $owner?->id ?? $tenant->owner_user_id,
                'partner_restaurant_id' => $partnerId,
                'saas_plan_id' => $validated['saas_plan_id'],
                'monthly_fee' => $validated['monthly_fee'],
                'billing_day' => (int) $validated['billing_day'],
                'grace_period_days' => (int) $validated['grace_period_days'],
                'ai_monthly_message_limit' => ! empty($validated['ai_monthly_message_limit']) ? (int) $validated['ai_monthly_message_limit'] : $tenant->effectiveAiMonthlyLimit(),
                'subscription_status' => $validated['subscription_status'],
                'next_due_date' => $validated['next_due_date'] ?? $tenant->next_due_date,
                'suspended_at' => in_array($validated['subscription_status'], ['suspended', 'cancelled'], true)
                    ? ($tenant->suspended_at ?? now())
                    : null,
                'notes' => $validated['notes'] ?? null,
            ]);
        });

        return redirect()->back()->with('success', 'Cadastro e assinatura do cliente atualizados!');
    }

    public function toggleSuspension(SaasTenant $tenant)
    {
        if ((bool) $tenant->is_internal_hq) {
            return redirect()->back()->withErrors(['error' => 'O workspace interno Pedido Feito HQ não pode ser suspenso.']);
        }

        $isCurrentlyBlocked = in_array($tenant->subscription_status, ['suspended', 'cancelled'], true);

        if ($isCurrentlyBlocked) {
            $tenant->update([
                'subscription_status' => 'active',
                'suspended_at' => null,
            ]);

            User::where('saas_tenant_id', $tenant->id)
                ->where('is_super_admin', false)
                ->update(['is_active' => true]);

            return redirect()->back()->with('success', "Acesso de {$tenant->restaurant_name} reativado!");
        }

        $tenant->update([
            'subscription_status' => 'suspended',
            'suspended_at' => now(),
        ]);

        return redirect()->back()->with('success', "Assinatura de {$tenant->restaurant_name} suspensa. O painel do cliente exibirá a tela de regularização.");
    }

    public function impersonateTenant(Request $request, SaasTenant $tenant)
    {
        $request->session()->put('impersonated_tenant_id', $tenant->id);

        return redirect('/dashboard')->with('success', "Modo suporte ativo no painel de {$tenant->restaurant_name}.");
    }

    public function stopImpersonation(Request $request)
    {
        $request->session()->forget('impersonated_tenant_id');
        $redirectTo = in_array($request->input('redirect_to'), ['/dashboard', '/saas-admin'], true)
            ? (string) $request->input('redirect_to')
            : '/saas-admin';

        return redirect($redirectTo)->with('success', 'Modo suporte encerrado.');
    }

    public function destroyTenant(SaasTenant $tenant)
    {
        if ((bool) $tenant->is_internal_hq) {
            return redirect()->back()->withErrors(['error' => 'O workspace interno Pedido Feito HQ não pode ser excluído.']);
        }

        User::where('saas_tenant_id', $tenant->id)
            ->where('is_super_admin', false)
            ->update(['saas_tenant_id' => null]);

        $tenant->delete();

        return redirect()->back()->with('success', 'Cliente removido da gestão SaaS.');
    }

    public function storeInvoice(Request $request)
    {
        $validated = $request->validate([
            'saas_tenant_id' => ['required', 'uuid', 'exists:saas_tenants,id'],
            'reference_month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'due_date' => ['required', 'date'],
            'payment_method' => ['required', 'in:pix,credit_card,boleto,manual'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        SaasInvoice::create([
            'saas_tenant_id' => $validated['saas_tenant_id'],
            'reference_month' => $validated['reference_month'],
            'amount' => $validated['amount'],
            'due_date' => $validated['due_date'],
            'payment_method' => $validated['payment_method'],
            'status' => 'pending',
            'notes' => $validated['notes'] ?? null,
        ]);

        return redirect()->back()->with('success', 'Mensalidade lançada com sucesso!');
    }

    public function markInvoicePaid(Request $request, SaasInvoice $invoice)
    {
        $method = $request->input('payment_method', $invoice->payment_method ?: 'pix');
        $this->confirmInvoiceSettlement($invoice, $method);

        return redirect()->back()->with('success', 'Mensalidade confirmada! Acesso do cliente liberado e próximo vencimento atualizado.');
    }

    public function cancelInvoice(SaasInvoice $invoice)
    {
        $invoice->update(['status' => 'cancelled']);

        return redirect()->back()->with('success', 'Mensalidade cancelada.');
    }

    public function generateMonthlyBatch(Request $request, SaasBillingService $billingService)
    {
        $referenceMonth = (string) $request->input('reference_month', now()->format('Y-m'));
        if (! preg_match('/^\d{4}-\d{2}$/', $referenceMonth)) {
            $referenceMonth = now()->format('Y-m');
        }

        $pricingMode = (string) $request->input('pricing_mode', 'revenue_auto');
        [$year, $month] = array_map('intval', explode('-', $referenceMonth));
        $monthStart = Carbon::createFromDate($year, $month, 1);
        $measurementMonth = $monthStart->copy()->subMonthNoOverflow()->format('Y-m');

        $tenants = SaasTenant::clientTenants()
            ->whereIn('subscription_status', ['active', 'past_due'])
            ->get();
        $created = 0;

        foreach ($tenants as $tenant) {
            $exists = SaasInvoice::where('saas_tenant_id', $tenant->id)
                ->where('reference_month', $referenceMonth)
                ->where('status', '!=', 'cancelled')
                ->exists();

            if ($exists) {
                continue;
            }

            $day = min(max(1, (int) $tenant->billing_day), $monthStart->daysInMonth);
            $dueDate = $monthStart->copy()->day($day);

            $amount = (float) $tenant->monthly_fee;
            $notes = null;

            if ($pricingMode === 'revenue_auto') {
                $snapshot = $billingService->buildBillingSnapshot($tenant, $measurementMonth);
                $amount = $snapshot['suggested_fee'];
                $notes = $snapshot['notes'];
                $tenant->update(['monthly_fee' => $amount]);
            }

            SaasInvoice::create([
                'saas_tenant_id' => $tenant->id,
                'reference_month' => $referenceMonth,
                'amount' => $amount,
                'due_date' => $dueDate->toDateString(),
                'payment_method' => 'pix',
                'status' => $dueDate->lt(now()->startOfDay()) ? 'overdue' : 'pending',
                'notes' => $notes,
            ]);
            $created++;
        }

        return redirect()->back()->with('success', "{$created} mensalidade(s) gerada(s) para {$referenceMonth}.");
    }

    public function generateInvoicePix(SaasInvoice $invoice, PaymentGatewayService $gateway)
    {
        if (! in_array($invoice->status, ['pending', 'overdue'], true)) {
            return response()->json([
                'success' => false,
                'error' => 'Somente faturas pendentes ou vencidas podem gerar PIX.',
            ], 422);
        }

        if (! empty($invoice->pix_qr_code) && ! empty($invoice->gateway_payment_id)) {
            return response()->json([
                'success' => true,
                'data' => [
                    'invoice_id' => $invoice->id,
                    'gateway_payment_id' => $invoice->gateway_payment_id,
                    'qr_code' => $invoice->pix_qr_code,
                    'qr_code_base64' => $invoice->pix_qr_code_base64,
                ],
            ]);
        }

        $tenant = $invoice->tenant;
        $result = $gateway->createSaasInvoicePixPayment(
            $invoice,
            (string) ($tenant?->owner_email ?: 'financeiro@pedidofeito.tech'),
            (string) ($tenant?->restaurant_name ?: 'Cliente Pedido Feito')
        );

        if (! ($result['success'] ?? false)) {
            return response()->json($result, 422);
        }

        $result['data']['invoice_id'] = $invoice->id;

        return response()->json($result);
    }

    public function convertLead(Request $request, TrialLead $lead)
    {
        if ($lead->converted_tenant_id) {
            return redirect()->back()->withErrors(['error' => 'Este lead já foi convertido em cliente.']);
        }

        $validated = $request->validate([
            'saas_plan_id' => ['required', 'uuid', 'exists:saas_plans,id'],
            'monthly_fee' => ['nullable', 'numeric', 'min:0'],
            'billing_day' => ['required', 'integer', 'min:1', 'max:28'],
            'owner_password' => ['nullable', 'string', 'min:4', 'max:100'],
        ]);

        $plan = SaasPlan::findOrFail($validated['saas_plan_id']);
        $normalizedPhone = User::normalizePhone($lead->phone);
        $ownerEmail = strtolower(trim((string) ($lead->email ?: Str::slug($lead->restaurant_name).'@pedidofeito.com')));
        $password = ! empty($validated['owner_password']) ? $validated['owner_password'] : 'pedido123';

        DB::transaction(function () use ($lead, $plan, $validated, $normalizedPhone, $ownerEmail, $password) {
            $owner = User::where('email', $ownerEmail)->first();
            if (! $owner) {
                $phoneTaken = $normalizedPhone ? User::where('phone', $normalizedPhone)->exists() : false;
                $owner = User::create([
                    'name' => $lead->name,
                    'email' => $ownerEmail,
                    'phone' => $phoneTaken ? null : $normalizedPhone,
                    'password' => Hash::make($password),
                    'role' => 'admin',
                    'is_active' => true,
                    'is_super_admin' => false,
                ]);
            }

            $trialEnds = now()->addDays($plan->trial_days ?: 15);
            $tenantSlug = SaasTenant::makeUniqueSlug($lead->restaurant_name);

            $tenant = SaasTenant::create([
                'restaurant_name' => $lead->restaurant_name,
                'slug' => $tenantSlug,
                'owner_name' => $lead->name,
                'owner_email' => $ownerEmail,
                'owner_phone' => $normalizedPhone,
                'owner_user_id' => $owner->id,
                'saas_plan_id' => $plan->id,
                'monthly_fee' => $validated['monthly_fee'] ?? $plan->monthly_price,
                'billing_day' => (int) $validated['billing_day'],
                'grace_period_days' => 5,
                'subscription_status' => 'trial',
                'trial_ends_at' => $trialEnds,
                'started_at' => now()->toDateString(),
                'next_due_date' => $trialEnds->toDateString(),
                'menu_url' => '/'.$tenantSlug,
            ]);

            if (! $owner->is_super_admin) {
                $owner->forceFill(['saas_tenant_id' => $tenant->id])->save();
            }

            app(TenantProvisioningService::class)->provision($tenant);

            $lead->update([
                'status' => 'converted',
                'converted_tenant_id' => $tenant->id,
                'converted_at' => now(),
            ]);
        });

        return redirect()->back()->with('success', "Lead {$lead->restaurant_name} convertido em cliente com 15 dias de teste grátis!");
    }

    public function storePlan(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'monthly_price' => ['required', 'numeric', 'min:0'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:90'],
            'max_users' => ['nullable', 'integer', 'min:1'],
            'features_text' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $features = collect(explode("\n", (string) ($validated['features_text'] ?? '')))
            ->map(fn ($line) => trim($line))
            ->filter()
            ->values()
            ->all();

        SaasPlan::create([
            'name' => $validated['name'],
            'slug' => SaasPlan::makeUniqueSlug($validated['name']),
            'description' => $validated['description'] ?? null,
            'monthly_price' => $validated['monthly_price'],
            'trial_days' => (int) $validated['trial_days'],
            'max_users' => $validated['max_users'] ?? null,
            'features' => $features,
            'sort_order' => (int) ($validated['sort_order'] ?? (SaasPlan::count() + 1)),
            'is_active' => true,
        ]);

        return redirect()->back()->with('success', 'Plano mensal criado!');
    }

    public function updatePlan(Request $request, SaasPlan $plan)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'monthly_price' => ['required', 'numeric', 'min:0'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:90'],
            'max_users' => ['nullable', 'integer', 'min:1'],
            'features_text' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $features = collect(explode("\n", (string) ($validated['features_text'] ?? '')))
            ->map(fn ($line) => trim($line))
            ->filter()
            ->values()
            ->all();

        $plan->update([
            'name' => $validated['name'],
            'slug' => SaasPlan::makeUniqueSlug($validated['name'], $plan->id),
            'description' => $validated['description'] ?? null,
            'monthly_price' => $validated['monthly_price'],
            'trial_days' => (int) $validated['trial_days'],
            'max_users' => $validated['max_users'] ?? null,
            'features' => $features,
            'sort_order' => (int) ($validated['sort_order'] ?? $plan->sort_order),
        ]);

        return redirect()->back()->with('success', 'Plano mensal atualizado!');
    }

    public function togglePlan(SaasPlan $plan)
    {
        $plan->update(['is_active' => ! $plan->is_active]);

        return redirect()->back()->with('success', 'Status do plano atualizado.');
    }

    public function showBlockedScreen(Request $request, PaymentGatewayService $gateway, SaasBillingService $billingService)
    {
        $user = Auth::user();
        if ((bool) ($user->is_super_admin ?? false) || empty($user->saas_tenant_id)) {
            return redirect('/pos');
        }

        $tenant = SaasTenant::with('plan')->find($user->saas_tenant_id);
        if (! $tenant || ! $tenant->isBlockedByBilling()) {
            return redirect('/pos');
        }

        $openInvoice = $this->resolveOrCreateCurrentInvoice($tenant, $billingService);
        $storeSetting = StoreSetting::current();
        $digits = preg_replace('/\D+/', '', (string) (config('services.whatsapp.support_number') ?: '51997004458'));
        $supportWhatsapp = str_starts_with((string) $digits, '55') ? $digits : '55'.$digits;
        $hasMercadoPago = $gateway->resolveSaasPlatformAccessToken() !== '';

        return Inertia::render('Auth/SubscriptionBlocked', [
            'tenant' => [
                'id' => $tenant->id,
                'restaurant_name' => $tenant->restaurant_name,
                'plan_name' => $tenant->plan?->name ?? 'Plano Único',
                'monthly_fee' => (float) $tenant->monthly_fee,
                'subscription_status' => $tenant->subscription_status,
                'next_due_human' => $tenant->next_due_date?->format('d/m/Y'),
                'days_overdue' => $tenant->daysOverdue(),
            ],
            'invoice' => [
                'id' => $openInvoice->id,
                'reference_month' => $openInvoice->reference_month,
                'amount' => (float) $openInvoice->amount,
                'due_human' => $openInvoice->due_date?->format('d/m/Y'),
                'notes' => $openInvoice->notes,
                'pix_qr_code' => $openInvoice->pix_qr_code,
                'pix_qr_code_base64' => $openInvoice->pix_qr_code_base64,
            ],
            'supportWhatsapp' => $supportWhatsapp,
            'hasMercadoPago' => $hasMercadoPago,
            'storeName' => $storeSetting->store_name ?: 'Pedido Feito',
        ]);
    }

    public function generateBlockedInvoicePix(Request $request, PaymentGatewayService $gateway, SaasBillingService $billingService)
    {
        $user = Auth::user();
        $tenant = $user->saas_tenant_id ? SaasTenant::find($user->saas_tenant_id) : null;
        if (! $tenant) {
            return response()->json(['success' => false, 'error' => 'Assinatura não encontrada.'], 404);
        }

        $invoice = $this->resolveOrCreateCurrentInvoice($tenant, $billingService);
        if (! empty($invoice->pix_qr_code) && ! empty($invoice->gateway_payment_id)) {
            return response()->json([
                'success' => true,
                'data' => [
                    'invoice_id' => $invoice->id,
                    'gateway_payment_id' => $invoice->gateway_payment_id,
                    'qr_code' => $invoice->pix_qr_code,
                    'qr_code_base64' => $invoice->pix_qr_code_base64,
                ],
            ]);
        }

        $result = $gateway->createSaasInvoicePixPayment(
            $invoice,
            $tenant->owner_email ?: $user->email,
            $tenant->restaurant_name
        );

        if (! ($result['success'] ?? false)) {
            return response()->json($result, 422);
        }

        $result['data']['invoice_id'] = $invoice->id;

        return response()->json($result);
    }

    public function checkBlockedInvoicePixStatus(Request $request, SaasInvoice $invoice, PaymentGatewayService $gateway)
    {
        $user = Auth::user();
        if ($invoice->saas_tenant_id !== $user->saas_tenant_id) {
            abort(403);
        }

        if ($invoice->status === 'paid') {
            return response()->json(['paid' => true, 'redirect_url' => '/pos']);
        }

        if (! empty($invoice->gateway_payment_id)) {
            $status = $gateway->checkSaasInvoicePaymentStatus($invoice->gateway_payment_id);
            if ($status === 'approved') {
                $this->confirmInvoiceSettlement($invoice, 'pix');

                return response()->json(['paid' => true, 'redirect_url' => '/pos']);
            }
        }

        return response()->json(['paid' => false]);
    }

    private function confirmInvoiceSettlement(SaasInvoice $invoice, string $method = 'pix'): void
    {
        DB::transaction(function () use ($invoice, $method) {
            $invoice->update([
                'status' => 'paid',
                'paid_at' => now(),
                'payment_method' => $method,
            ]);

            $tenant = $invoice->tenant;
            if (! $tenant) {
                return;
            }

            $baseDate = $tenant->next_due_date && $tenant->next_due_date->gte(now()->startOfDay())
                ? $tenant->next_due_date
                : now();
            $nextDue = $tenant->computeNextCycleDueDate($baseDate);

            $tenant->update([
                'subscription_status' => 'active',
                'suspended_at' => null,
                'next_due_date' => $nextDue->toDateString(),
            ]);

            User::where('saas_tenant_id', $tenant->id)
                ->where('is_super_admin', false)
                ->update(['is_active' => true]);
        });
    }

    private function resolveOrCreateCurrentInvoice(SaasTenant $tenant, ?SaasBillingService $billingService = null): SaasInvoice
    {
        $open = $tenant->invoices()
            ->whereIn('status', ['pending', 'overdue'])
            ->orderBy('due_date')
            ->first();

        if ($open) {
            return $open;
        }

        $billingService ??= app(SaasBillingService::class);
        $dueDate = $tenant->next_due_date ?? now();
        $snapshot = $billingService->buildBillingSnapshot($tenant);
        $amount = $snapshot['measured_revenue'] > 0 || $snapshot['current_month_revenue'] > 0
            ? $snapshot['suggested_fee']
            : ($tenant->monthly_fee > 0 ? $tenant->monthly_fee : SaasBillingService::MIN_FEE);

        return SaasInvoice::create([
            'saas_tenant_id' => $tenant->id,
            'reference_month' => $dueDate->format('Y-m'),
            'amount' => $amount,
            'due_date' => $dueDate->toDateString(),
            'payment_method' => 'pix',
            'status' => $dueDate->lt(now()->startOfDay()) ? 'overdue' : 'pending',
            'notes' => $snapshot['notes'],
        ]);
    }
}
