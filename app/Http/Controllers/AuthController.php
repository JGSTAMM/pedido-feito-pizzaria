<?php

namespace App\Http\Controllers;

use App\Models\PartnerRestaurant;
use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AuthController extends Controller
{
    /**
     * Display the split-screen login view.
     */
    public function showLoginForm(Request $request)
    {
        if (Auth::check()) {
            $user = Auth::user();
            $role = strtolower(trim((string) $user->role));
            if (in_array($role, ['waiter', 'garcom'], true)) {
                session()->forget('url.intended');

                return redirect('/waiter');
            }

            if ((bool) ($user->is_super_admin ?? false)) {
                return redirect()->intended('/dashboard');
            }

            return redirect()->intended('/pos');
        }

        $storeSetting = StoreSetting::current();
        $intendedUrl = (string) session('url.intended', '');
        $isWaiterApp = $request->query('app') === 'waiter' || str_contains($intendedUrl, '/waiter');

        return Inertia::render('Auth/Login', [
            'storeName' => $storeSetting->store_name ?: 'Pedido Feito',
            'supportWhatsapp' => $this->resolveSupportWhatsapp($storeSetting),
            'partnerTestimonial' => $this->resolvePartnerTestimonial(),
            'isWaiterApp' => $isWaiterApp,
            'status' => session('status'),
        ]);
    }

    /**
     * Handle authentication by e-mail or phone (celular).
     */
    public function login(Request $request)
    {
        $loginMode = $request->input('login_mode', 'email') === 'phone' ? 'phone' : 'email';

        if ($loginMode === 'phone') {
            $request->validate([
                'phone' => ['required', 'string', 'min:8', 'max:25'],
                'password' => ['required', 'string'],
            ]);

            $rawPhone = (string) $request->input('phone');
            $candidates = User::phoneSearchCandidates($rawPhone);
            $normalizedPhone = User::normalizePhone($rawPhone) ?? preg_replace('/\D+/', '', $rawPhone);
            $throttleKey = 'phone:'.$normalizedPhone.'|'.$request->ip();

            if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
                $seconds = RateLimiter::availableIn($throttleKey);
                throw ValidationException::withMessages([
                    'phone' => "Muitas tentativas de login. Tente novamente em {$seconds} segundos.",
                ]);
            }

            $user = ! empty($candidates)
                ? User::whereIn('phone', $candidates)->first()
                : null;

            if ($user && Hash::check((string) $request->input('password'), $user->password)) {
                if (! $this->userCanAuthenticate($user)) {
                    return back()->withErrors([
                        'phone' => 'Este acesso está bloqueado ou desativado. Fale com o suporte ou administrador.',
                    ])->onlyInput('phone');
                }

                Auth::login($user, $request->boolean('remember'));

                return $this->completeAuthenticatedSession($request, $user, $throttleKey);
            }

            RateLimiter::hit($throttleKey, 60);

            return back()->withErrors([
                'phone' => 'Celular ou senha incorretos.',
            ])->onlyInput('phone');
        }

        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        $throttleKey = Str::transliterate(Str::lower((string) $request->input('email')).'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            throw ValidationException::withMessages([
                'email' => "Muitas tentativas de login. Tente novamente em {$seconds} segundos.",
            ]);
        }

        $existingUser = User::where('email', Str::lower((string) $credentials['email']))->first();
        if (
            $existingUser
            && Hash::check((string) $credentials['password'], $existingUser->password)
            && ! $this->userCanAuthenticate($existingUser)
        ) {
            return back()->withErrors([
                'email' => 'Este acesso está bloqueado ou desativado. Fale com o suporte ou administrador.',
            ])->onlyInput('email');
        }

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            /** @var User $authUser */
            $authUser = Auth::user();
            if (! $this->userCanAuthenticate($authUser)) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->withErrors([
                    'email' => 'Este acesso está bloqueado ou desativado. Fale com o suporte ou administrador.',
                ])->onlyInput('email');
            }

            return $this->completeAuthenticatedSession($request, $authUser, $throttleKey);
        }

        RateLimiter::hit($throttleKey, 60);

        return back()->withErrors([
            'email' => 'As credenciais fornecidas estão incorretas.',
        ])->onlyInput('email');
    }

    /**
     * Display the forgot-password request view.
     */
    public function showForgotPasswordForm()
    {
        $storeSetting = StoreSetting::current();

        return Inertia::render('Auth/ForgotPassword', [
            'storeName' => $storeSetting->store_name ?: 'Pedido Feito',
            'supportWhatsapp' => $this->resolveSupportWhatsapp($storeSetting),
            'status' => session('status'),
        ]);
    }

    /**
     * Handle forgot-password request by e-mail or phone.
     */
    public function sendPasswordResetLink(Request $request)
    {
        $loginMode = $request->input('login_mode', 'email') === 'phone' ? 'phone' : 'email';

        if ($loginMode === 'phone') {
            $request->validate([
                'phone' => ['required', 'string', 'min:8', 'max:25'],
            ]);
            $candidates = User::phoneSearchCandidates((string) $request->input('phone'));
            $user = ! empty($candidates) ? User::whereIn('phone', $candidates)->first() : null;
        } else {
            $request->validate([
                'email' => ['required', 'email'],
            ]);
            $user = User::where('email', Str::lower((string) $request->input('email')))->first();
        }

        if ($user && $this->userCanAuthenticate($user)) {
            $user->forceFill(['password_reset_requested_at' => now()])->save();

            try {
                $token = Password::broker()->createToken($user);
                $resetUrl = url("/reset-password/{$token}?email=".urlencode($user->email));
                Log::info('Password reset token generated for user.', [
                    'user_id' => $user->id,
                    'mode' => $loginMode,
                ]);

                if (config('mail.default') && ! in_array(config('mail.default'), ['log', 'array'], true)) {
                    $user->sendPasswordResetNotification($token);
                }

                // Store safe non-public server trace only in logs; admin panel can issue 1-click link directly.
                unset($resetUrl);
            } catch (\Throwable $e) {
                Log::warning('Password reset email dispatch skipped/failed; admin recovery remains available.', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return back()->with(
            'status',
            'Solicitação registrada! Se houver uma conta ativa correspondente, as instruções de redefinição foram enviadas e o administrador já foi sinalizado no painel.'
        );
    }

    /**
     * Display the password reset form.
     */
    public function showResetPasswordForm(Request $request, string $token)
    {
        $storeSetting = StoreSetting::current();

        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
            'storeName' => $storeSetting->store_name ?: 'Pedido Feito',
            'supportWhatsapp' => $this->resolveSupportWhatsapp($storeSetting),
        ]);
    }

    /**
     * Reset the user password using Laravel's Password broker.
     */
    public function resetPassword(Request $request)
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:4', 'confirmed'],
        ]);

        $status = Password::broker()->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'password_reset_requested_at' => null,
                ])->setRememberToken(Str::random(60));

                $user->save();

                DB::table('sessions')->where('user_id', $user->id)->delete();

                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')->with(
                'status',
                'Senha redefinida com sucesso! Entre com sua nova senha.'
            );
        }

        return back()->withErrors([
            'email' => 'Link de redefinição inválido ou expirado. Solicite um novo ao suporte ou administrador.',
        ]);
    }

    /**
     * Destroy an authenticated session.
     */
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }

    private function userCanAuthenticate(User $user): bool
    {
        return (bool) ($user->is_active ?? true)
            && strtolower(trim((string) $user->role)) !== 'revoked';
    }

    private function completeAuthenticatedSession(Request $request, User $user, string $throttleKey)
    {
        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
            'password_reset_requested_at' => null,
        ])->save();

        $role = strtolower(trim((string) $user->role));
        if (in_array($role, ['waiter', 'garcom'], true)) {
            session()->forget('url.intended');

            return redirect('/waiter');
        }

        if ((bool) ($user->is_super_admin ?? false)) {
            return redirect()->intended('/dashboard');
        }

        if (in_array($role, ['admin', 'supervisor', 'cashier', 'caixa'], true)) {
            return redirect()->intended('/pos');
        }

        return redirect()->intended('/pos');
    }

    private function resolveSupportWhatsapp(StoreSetting $storeSetting): string
    {
        $digits = preg_replace('/\D+/', '', (string) ($storeSetting->whatsapp_phone_number ?: '51997004458'));
        if ($digits === '' || $digits === null) {
            return '5551997004458';
        }

        return str_starts_with($digits, '55') ? $digits : '55'.$digits;
    }

    /**
     * @return array<string, string>|null
     */
    private function resolvePartnerTestimonial(): ?array
    {
        $partner = PartnerRestaurant::where('is_active', true)
            ->whereNotNull('testimonial_quote')
            ->orderBy('sort_order')
            ->first();

        if (! $partner) {
            return [
                'author' => 'Sr. & Sra. Lucchese Pizzaria',
                'location' => 'Torres - RS · Pizzaria Artesanal',
                'quote' => 'Saímos das taxas de marketplace para controlar salão, cozinha e delivery próprio em uma única tela com o Pedido Feito.',
            ];
        }

        return [
            'author' => $partner->testimonial_author ?: $partner->name,
            'location' => collect([$partner->segment, $partner->city])->filter()->implode(' | ') ?: $partner->name,
            'quote' => $partner->testimonial_quote,
        ];
    }
}
