<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(401);
        }

        if (! (bool) ($user->is_super_admin ?? false)) {
            abort(403, 'Acesso restrito ao Administrador Master do Pedido Feito.');
        }

        return $next($request);
    }
}
