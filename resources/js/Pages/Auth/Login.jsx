import { useEffect, useState } from 'react';
import { Link, useForm } from '@inertiajs/react';
import AuthSplitShell from './AuthSplitShell';
import LandingIcon from '@/Components/Brand/LandingIcon';
import { formatPhoneMask } from '@/utils/phoneMask';

export default function Login({
    storeName = 'Pedido Feito',
    supportWhatsapp = '5551997004458',
    partnerTestimonial = null,
    isWaiterApp = false,
    status = null,
}) {
    const [loginMode, setLoginMode] = useState('email');
    const [showPassword, setShowPassword] = useState(false);

    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
        login_mode: 'email',
        email: '',
        phone: '',
        password: '',
        remember: false,
    });

    useEffect(() => {
        return () => {
            reset('password');
        };
    }, []);

    const handleSwitchMode = (mode) => {
        setLoginMode(mode);
        setData('login_mode', mode);
        clearErrors();
    };

    const submit = (e) => {
        e.preventDefault();
        post('/login');
    };

    const activeError = loginMode === 'phone' ? errors.phone : errors.email;

    return (
        <AuthSplitShell
            headTitle="Entrar no Pedido Feito | Painel Delivery, Salão e IA 2.0"
            headDescription="Acesse o painel Pedido Feito por e-mail ou celular para gerenciar delivery, PDV, cozinha, mesas e agentes de IA. Pixirica Tecnologias."
            storeName={storeName}
            supportWhatsapp={supportWhatsapp}
            partnerTestimonial={partnerTestimonial}
        >
            {() => (
                <div className="space-y-6">
                    {/* Header Copy (Brendi Reference Style) */}
                    <div className="space-y-1.5 text-center lg:text-left">
                        {isWaiterApp && (
                            <span className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-[#F3E8FF] dark:bg-purple-500/20 text-[#6D28D9] dark:text-purple-300 text-[10px] font-mono font-bold uppercase mb-1">
                                App do Garçom
                            </span>
                        )}
                        <h1 className="text-2xl sm:text-[28px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                            Bem-vindo de volta
                        </h1>
                        <p className="text-sm text-slate-500 dark:text-slate-400">
                            {isWaiterApp
                                ? 'Entre para acessar o salão e lançar comandas.'
                                : 'Entre para acessar o painel do seu restaurante.'}
                        </p>
                    </div>

                    {/* Status Flash Banner (after password reset) */}
                    {status && (
                        <div className="rounded-xl bg-emerald-500/10 border border-emerald-500/30 px-4 py-3 text-xs font-medium text-emerald-700 dark:text-emerald-300 flex items-start gap-2">
                            <LandingIcon name="check_circle" className="w-4 h-4 shrink-0 mt-0.5" />
                            <span>{status}</span>
                        </div>
                    )}

                    {/* Segmented Toggle: E-mail | Celular */}
                    <div
                        role="tablist"
                        aria-label="Método de login"
                        className="grid grid-cols-2 p-1 rounded-xl bg-[#F4F5F7] dark:bg-[#14141B] border border-black/8 dark:border-white/10"
                    >
                        <button
                            type="button"
                            role="tab"
                            aria-selected={loginMode === 'email'}
                            onClick={() => handleSwitchMode('email')}
                            className={`h-9 rounded-lg text-xs font-bold transition-all cursor-pointer ${
                                loginMode === 'email'
                                    ? 'bg-white dark:bg-[#222230] text-slate-900 dark:text-white shadow-xs'
                                    : 'text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                            }`}
                        >
                            E-mail
                        </button>
                        <button
                            type="button"
                            role="tab"
                            aria-selected={loginMode === 'phone'}
                            onClick={() => handleSwitchMode('phone')}
                            className={`h-9 rounded-lg text-xs font-bold transition-all cursor-pointer ${
                                loginMode === 'phone'
                                    ? 'bg-white dark:bg-[#222230] text-slate-900 dark:text-white shadow-xs'
                                    : 'text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                            }`}
                        >
                            Celular
                        </button>
                    </div>

                    <form onSubmit={submit} className="space-y-4">
                        {loginMode === 'email' ? (
                            <div>
                                <label
                                    htmlFor="email"
                                    className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5"
                                >
                                    E-mail
                                </label>
                                <div className="relative">
                                    <LandingIcon
                                        name="mail"
                                        className="w-[18px] h-[18px] pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"
                                    />
                                    <input
                                        id="email"
                                        type="email"
                                        name="email"
                                        value={data.email}
                                        onChange={(e) => setData('email', e.target.value)}
                                        placeholder="voce@restaurante.com"
                                        autoComplete="username"
                                        required
                                        autoFocus
                                        className={`w-full h-11 rounded-xl border bg-white dark:bg-[#14141B] pl-10 pr-4 text-sm text-slate-900 dark:text-white placeholder-slate-400 outline-none transition-all ${
                                            errors.email
                                                ? 'border-red-500 focus:ring-2 focus:ring-red-500/30'
                                                : 'border-black/15 dark:border-white/15 focus:border-[#7C3AED] focus:ring-2 focus:ring-[#7C3AED]/20'
                                        }`}
                                    />
                                </div>
                            </div>
                        ) : (
                            <div>
                                <label
                                    htmlFor="phone"
                                    className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5"
                                >
                                    Celular
                                </label>
                                <div className="relative">
                                    <LandingIcon
                                        name="smartphone"
                                        className="w-[18px] h-[18px] pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"
                                    />
                                    <input
                                        id="phone"
                                        type="tel"
                                        name="phone"
                                        value={data.phone}
                                        onChange={(e) => setData('phone', formatPhoneMask(e.target.value))}
                                        placeholder="(51) 99700-4458"
                                        autoComplete="tel"
                                        required
                                        autoFocus
                                        className={`w-full h-11 rounded-xl border bg-white dark:bg-[#14141B] pl-10 pr-4 text-sm text-slate-900 dark:text-white placeholder-slate-400 outline-none transition-all ${
                                            errors.phone
                                                ? 'border-red-500 focus:ring-2 focus:ring-red-500/30'
                                                : 'border-black/15 dark:border-white/15 focus:border-[#7C3AED] focus:ring-2 focus:ring-[#7C3AED]/20'
                                        }`}
                                    />
                                </div>
                            </div>
                        )}

                        {activeError && (
                            <p className="text-red-500 text-xs flex items-center gap-1.5">
                                <LandingIcon name="error" className="w-[15px] h-[15px] shrink-0" />
                                <span>{activeError}</span>
                            </p>
                        )}

                        {/* Password Field + Forgot Password Link */}
                        <div>
                            <div className="flex items-center justify-between mb-1.5">
                                <label
                                    htmlFor="password"
                                    className="block text-xs font-semibold text-slate-700 dark:text-slate-300"
                                >
                                    Senha
                                </label>
                                <Link
                                    href="/forgot-password"
                                    className="text-xs font-semibold text-[#7C3AED] hover:text-[#6D28D9] hover:underline"
                                >
                                    Esqueceu a senha?
                                </Link>
                            </div>
                            <div className="relative">
                                <LandingIcon
                                    name="lock"
                                    className="w-[18px] h-[18px] pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"
                                />
                                <input
                                    id="password"
                                    type={showPassword ? 'text' : 'password'}
                                    name="password"
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    placeholder="Sua senha"
                                    autoComplete="current-password"
                                    required
                                    className={`w-full h-11 rounded-xl border bg-white dark:bg-[#14141B] pl-10 pr-11 text-sm text-slate-900 dark:text-white placeholder-slate-400 outline-none transition-all ${
                                        errors.password
                                            ? 'border-red-500 focus:ring-2 focus:ring-red-500/30'
                                            : 'border-black/15 dark:border-white/15 focus:border-[#7C3AED] focus:ring-2 focus:ring-[#7C3AED]/20'
                                    }`}
                                />
                                <button
                                    type="button"
                                    onClick={() => setShowPassword((prev) => !prev)}
                                    aria-label={showPassword ? 'Ocultar senha' : 'Mostrar senha'}
                                    className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 dark:hover:text-white cursor-pointer flex items-center justify-center"
                                >
                                    <LandingIcon name={showPassword ? 'visibility_off' : 'visibility'} className="w-[18px] h-[18px]" />
                                </button>
                            </div>
                            {errors.password && (
                                <p className="text-red-500 text-xs mt-1.5 flex items-center gap-1">
                                    <LandingIcon name="error" className="w-[15px] h-[15px] shrink-0" />
                                    <span>{errors.password}</span>
                                </p>
                            )}
                        </div>

                        <label className="flex items-center gap-2 text-xs text-slate-600 dark:text-slate-400 cursor-pointer select-none">
                            <input
                                type="checkbox"
                                checked={data.remember}
                                onChange={(e) => setData('remember', e.target.checked)}
                                className="rounded border-black/20 dark:border-white/20 text-[#7C3AED] focus:ring-[#7C3AED]"
                            />
                            <span>Manter conectado neste dispositivo</span>
                        </label>

                        <button
                            type="submit"
                            disabled={processing}
                            className="w-full h-11 rounded-xl bg-[#7C3AED] hover:bg-[#6D28D9] active:bg-[#5B21B6] text-white text-sm font-bold flex items-center justify-center gap-2 shadow-lg shadow-purple-600/20 transition-all disabled:opacity-60 cursor-pointer"
                        >
                            {processing ? (
                                <>
                                    <LandingIcon name="progress_activity" className="w-[18px] h-[18px] animate-spin" />
                                    <span>Entrando...</span>
                                </>
                            ) : (
                                <span>Entrar</span>
                            )}
                        </button>
                    </form>
                </div>
            )}
        </AuthSplitShell>
    );
}
