<?php

namespace App\Http\Middleware;

use App\Models\SaasTenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSubscriptionIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || (bool) ($user->is_super_admin ?? false) || empty($user->saas_tenant_id)) {
            return $next($request);
        }

        $tenant = SaasTenant::find($user->saas_tenant_id);
        if (! $tenant) {
            return $next($request);
        }

        if ($tenant->isBlockedByBilling()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Acesso temporariamente suspenso por pendência de mensalidade.',
                    'redirect_url' => route('subscription.blocked'),
                ], 402);
            }

            return redirect()->route('subscription.blocked');
        }

        return $next($request);
    }
}
