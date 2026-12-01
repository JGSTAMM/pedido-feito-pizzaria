<?php

namespace App\Http\Controllers;

use App\Models\PartnerRestaurant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;

class UserController extends Controller
{
    public function index()
    {
        $actor = Auth::user();
        abort_if(strtolower((string) $actor->role) !== 'admin', 403, 'Acesso Negado: Apenas Administradores podem gerenciar logins e usuários.');

        $isSuperAdmin = (bool) ($actor->is_super_admin ?? false);
        $activeTenantId = app(TenantContext::class)->id() ?: $actor->saas_tenant_id;

        $sessionCounts = DB::table('sessions')
            ->whereNotNull('user_id')
            ->select('user_id', DB::raw('COUNT(*) as total'))
            ->groupBy('user_id')
            ->pluck('total', 'user_id');

        $users = User::when(! $isSuperAdmin || ! empty($activeTenantId), function ($query) use ($isSuperAdmin, $activeTenantId) {
            if (! $isSuperAdmin) {
                $query->where('is_super_admin', false);
            }
            if (! empty($activeTenantId)) {
                $query->where('saas_tenant_id', $activeTenantId);
            } elseif (! $isSuperAdmin) {
                $query->whereNull('saas_tenant_id');
            }
        })
            ->orderBy('name')
            ->get()
            ->map(function (User $user) use ($sessionCounts) {
                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'phone_formatted' => User::formatPhone($user->phone),
                    'role' => $user->role,
                    'is_active' => (bool) ($user->is_active ?? true),
                    'is_super_admin' => (bool) ($user->is_super_admin ?? false),
                    'saas_tenant_id' => $user->saas_tenant_id,
                    'has_pin' => ! empty($user->pin_hash),
                    'active_sessions' => (int) ($sessionCounts[$user->id] ?? 0),
                    'last_login_at' => $user->last_login_at?->toIso8601String(),
                    'last_login_human' => $user->last_login_at?->format('d/m/Y H:i'),
                    'last_login_ip' => $user->last_login_ip,
                    'password_reset_requested_at' => $user->password_reset_requested_at?->toIso8601String(),
                    'password_reset_requested_human' => $user->password_reset_requested_at?->format('d/m/Y H:i'),
                    'created_at' => $user->created_at?->format('d/m/Y'),
                ];
            })
            ->values();

        $partners = $isSuperAdmin
            ? PartnerRestaurant::orderBy('sort_order')->orderBy('name')->get()->values()
            : [];

        return Inertia::render('Admin/Users/Index', [
            'users' => $users,
            'partners' => $partners,
            'canManagePartners' => $isSuperAdmin,
            'kpis' => [
                'total_users' => $users->count(),
                'active_users' => $users->where('is_active', true)->where('role', '!=', 'revoked')->count(),
                'blocked_users' => $users->filter(fn ($u) => ! $u['is_active'] || $u['role'] === 'revoked')->count(),
                'active_sessions' => $users->sum('active_sessions'),
                'reset_requests' => $users->whereNotNull('password_reset_requested_at')->count(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $actor = Auth::user();
        abort_if(strtolower((string) $actor->role) !== 'admin', 403, 'Acesso Negado');

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'phone' => 'nullable|string|max:25',
            'password' => 'required|string|min:4',
            'role' => 'required|in:admin,supervisor,caixa,garcom',
            'pin' => 'nullable|digits:4',
            'is_active' => 'nullable|boolean',
        ]);

        $normalizedPhone = User::normalizePhone($validated['phone'] ?? null);
        if ($normalizedPhone && User::where('phone', $normalizedPhone)->exists()) {
            return redirect()->back()->withErrors([
                'phone' => 'Este número de celular já está vinculado a outro login.',
            ]);
        }

        $targetTenantId = app(TenantContext::class)->id() ?: ((bool) ($actor->is_super_admin ?? false) ? null : $actor->saas_tenant_id);

        $pinHash = null;
        if (! empty($validated['pin'])) {
            if (! in_array($validated['role'], ['admin', 'supervisor'], true)) {
                return redirect()->back()->withErrors([
                    'pin' => 'Apenas Administrador e Supervisor utilizam PIN de autorização.',
                ]);
            }
            if ($this->pinInUseByAnotherUser($validated['pin'], null, $targetTenantId)) {
                return redirect()->back()->withErrors([
                    'pin' => 'Este PIN já está em uso por outro supervisor/admin.',
                ]);
            }
            $pinHash = Hash::make($validated['pin']);
        }

        $user = User::create([
            'name' => $validated['name'],
            'email' => strtolower(trim($validated['email'])),
            'phone' => $normalizedPhone,
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
            'is_super_admin' => false,
            'saas_tenant_id' => $targetTenantId,
        ]);

        if ($pinHash) {
            $user->forceFill(['pin_hash' => $pinHash])->save();
        }

        return redirect()->back()->with('success', 'Login e usuário cadastrados com sucesso!');
    }

    public function update(Request $request, User $user)
    {
        $actor = Auth::user();
        abort_if(strtolower((string) $actor->role) !== 'admin', 403, 'Acesso Negado');
        $this->assertCanManageTarget($actor, $user);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,'.$user->id,
            'phone' => 'nullable|string|max:25',
            'role' => 'required|in:admin,supervisor,caixa,garcom',
            'password' => 'nullable|string|min:4',
            'pin' => 'nullable|digits:4',
            'is_active' => 'nullable|boolean',
        ]);

        $normalizedPhone = User::normalizePhone($validated['phone'] ?? null);
        if ($normalizedPhone && User::where('phone', $normalizedPhone)->where('id', '!=', $user->id)->exists()) {
            return redirect()->back()->withErrors([
                'phone' => 'Este número de celular já está vinculado a outro login.',
            ]);
        }

        $isActive = array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : (bool) ($user->is_active ?? true);
        if (Auth::id() === $user->id && ! $isActive) {
            return redirect()->back()->withErrors([
                'error' => 'Você não pode bloquear o seu próprio usuário enquanto está conectado.',
            ]);
        }

        $credentialsOrRoleChanged = ! empty($validated['password'])
            || $user->role !== $validated['role']
            || $user->email !== strtolower(trim($validated['email']))
            || $user->phone !== $normalizedPhone
            || ! $isActive;

        $updatePayload = [
            'name' => $validated['name'],
            'email' => strtolower(trim($validated['email'])),
            'phone' => $normalizedPhone,
            'role' => $validated['role'],
            'is_active' => $isActive,
        ];

        if (! empty($validated['password'])) {
            $updatePayload['password'] = Hash::make($validated['password']);
            $updatePayload['password_reset_requested_at'] = null;
        }

        $user->update($updatePayload);

        if (! in_array(strtolower(trim((string) $user->role)), ['admin', 'supervisor'], true)) {
            $user->forceFill(['pin_hash' => null])->save();
        } elseif (! empty($validated['pin'])) {
            if ($this->pinInUseByAnotherUser($validated['pin'], $user->id, $user->saas_tenant_id)) {
                return redirect()->back()->withErrors([
                    'pin' => 'Este PIN já está em uso por outro supervisor/admin.',
                ]);
            }
            $user->forceFill(['pin_hash' => Hash::make($validated['pin'])])->save();
        }

        if ($credentialsOrRoleChanged) {
            $user->tokens()->delete();
            if (Auth::id() !== $user->id) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
        }

        return redirect()->back()->with('success', 'Dados do login atualizados!');
    }

    public function toggleActive(User $user)
    {
        $actor = Auth::user();
        abort_if(strtolower((string) $actor->role) !== 'admin', 403, 'Acesso Negado');
        $this->assertCanManageTarget($actor, $user);

        if (Auth::id() === $user->id) {
            return redirect()->back()->withErrors(['error' => 'Você não pode bloquear seu próprio acesso.']);
        }

        $nextActive = ! (bool) ($user->is_active ?? true);
        $user->forceFill(['is_active' => $nextActive])->save();

        if (! $nextActive) {
            $user->tokens()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        return redirect()->back()->with(
            'success',
            $nextActive ? "Login de {$user->name} reativado!" : "Login de {$user->name} bloqueado e sessões encerradas."
        );
    }

    public function revokeSessions(User $user)
    {
        $actor = Auth::user();
        abort_if(strtolower((string) $actor->role) !== 'admin', 403, 'Acesso Negado');
        $this->assertCanManageTarget($actor, $user);

        $user->tokens()->delete();
        $query = DB::table('sessions')->where('user_id', $user->id);
        if (Auth::id() === $user->id && session()->getId()) {
            $query->where('id', '!=', session()->getId());
        }
        $query->delete();

        return redirect()->back()->with('success', "Todas as sessões remotas de {$user->name} foram encerradas.");
    }

    public function generateResetLink(User $user)
    {
        $actor = Auth::user();
        abort_if(strtolower((string) $actor->role) !== 'admin', 403, 'Acesso Negado');
        $this->assertCanManageTarget($actor, $user);

        $token = Password::broker()->createToken($user);
        $resetUrl = url("/reset-password/{$token}?email=".urlencode($user->email));

        $whatsappUrl = null;
        if (! empty($user->phone)) {
            $digits = str_starts_with($user->phone, '55') ? $user->phone : '55'.$user->phone;
            $text = urlencode("Olá {$user->name}! Aqui está seu link seguro para redefinir a senha no Pedido Feito: {$resetUrl}");
            $whatsappUrl = "https://wa.me/{$digits}?text={$text}";
        }

        return response()->json([
            'success' => true,
            'user_name' => $user->name,
            'reset_url' => $resetUrl,
            'whatsapp_url' => $whatsappUrl,
        ]);
    }

    public function destroy(User $user)
    {
        $actor = Auth::user();
        abort_if(strtolower((string) $actor->role) !== 'admin', 403, 'Acesso Negado');
        $this->assertCanManageTarget($actor, $user);

        if (Auth::id() === $user->id) {
            return redirect()->back()->withErrors(['error' => 'Você não pode excluir a si mesmo da plataforma.']);
        }

        $user->tokens()->delete();
        DB::table('sessions')->where('user_id', $user->id)->delete();

        try {
            $user->delete();
        } catch (QueryException) {
            $user->forceFill([
                'password' => Hash::make(bin2hex(random_bytes(24))),
                'pin_hash' => null,
                'remember_token' => null,
                'is_active' => false,
                'role' => 'revoked',
            ])->save();

            return redirect()->back()->with('success', 'Acesso, PIN e sessões do funcionário foram revogados (histórico de caixa preservado).');
        }

        return redirect()->back()->with('success', 'Funcionário desligado do sistema.');
    }

    private function assertCanManageTarget(User $actor, User $target): void
    {
        if ((bool) ($actor->is_super_admin ?? false)) {
            return;
        }

        if ((bool) ($target->is_super_admin ?? false) || $target->saas_tenant_id !== $actor->saas_tenant_id) {
            abort(403, 'Você só pode gerenciar usuários da sua própria loja.');
        }
    }

    private function pinInUseByAnotherUser(string $pin, ?string $ignoreUserId = null, ?string $tenantId = null): bool
    {
        return User::whereIn('role', ['admin', 'supervisor'])
            ->when($ignoreUserId, fn ($q) => $q->where('id', '!=', $ignoreUserId))
            ->when($tenantId !== null, fn ($q) => $q->where('saas_tenant_id', $tenantId), fn ($q) => $q->whereNull('saas_tenant_id'))
            ->whereNotNull('pin_hash')
            ->get(['id', 'pin_hash'])
            ->contains(fn (User $other) => Hash::check($pin, $other->pin_hash));
    }
}
