import { useState } from 'react';
import { Link, useForm } from '@inertiajs/react';
import AuthSplitShell from './AuthSplitShell';
import LandingIcon from '@/Components/Brand/LandingIcon';
import { formatPhoneMask } from '@/utils/phoneMask';

export default function ForgotPassword({
    storeName = 'Pedido Feito',
    supportWhatsapp = '5551997004458',
    status = null,
}) {
    const [loginMode, setLoginMode] = useState('email');

    const { data, setData, post, processing, errors, clearErrors } = useForm({
        login_mode: 'email',
        email: '',
        phone: '',
    });

    const handleSwitchMode = (mode) => {
        setLoginMode(mode);
        setData('login_mode', mode);
        clearErrors();
    };

    const submit = (e) => {
        e.preventDefault();
        post('/forgot-password');
    };

    const activeError = loginMode === 'phone' ? errors.phone : errors.email;

    return (
        <AuthSplitShell
            headTitle="Recuperar Senha no Pedido Feito | Acesso Seguro 2.0"
            headDescription="Recupere sua senha de acesso ao Pedido Feito informando seu e-mail ou celular cadastrado e volte a operar seu restaurante. Pixirica Tecnologias."
            storeName={storeName}
            supportWhatsapp={supportWhatsapp}
        >
            {({ openSupport }) => (
                <div className="space-y-6">
                    <div className="space-y-1.5 text-center lg:text-left">
                        <Link
                            href="/login"
                            className="inline-flex items-center gap-1 text-xs font-semibold text-[#7C3AED] hover:underline mb-2"
                        >
                            <LandingIcon name="arrow_back" className="w-[15px] h-[15px]" />
                            Voltar para o login
                        </Link>
                        <h1 className="text-2xl sm:text-[28px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                            Esqueceu sua senha?
                        </h1>
                        <p className="text-sm text-slate-500 dark:text-slate-400">
                            Informe seu e-mail ou celular cadastrado para solicitar a redefinição.
                        </p>
                    </div>

                    {status && (
                        <div className="rounded-xl bg-emerald-500/10 border border-emerald-500/30 px-4 py-3 text-xs font-medium text-emerald-700 dark:text-emerald-300 flex items-start gap-2">
                            <LandingIcon name="check_circle" className="w-4 h-4 shrink-0 mt-0.5" />
                            <span>{status}</span>
                        </div>
                    )}

                    {/* Mode Toggle */}
                    <div className="grid grid-cols-2 p-1 rounded-xl bg-[#F4F5F7] dark:bg-[#14141B] border border-black/8 dark:border-white/10">
                        <button
                            type="button"
                            onClick={() => handleSwitchMode('email')}
                            className={`h-9 rounded-lg text-xs font-bold transition-all cursor-pointer ${
                                loginMode === 'email'
                                    ? 'bg-white dark:bg-[#222230] text-slate-900 dark:text-white shadow-xs'
                                    : 'text-slate-500 dark:text-slate-400'
                            }`}
                        >
                            E-mail
                        </button>
                        <button
                            type="button"
                            onClick={() => handleSwitchMode('phone')}
                            className={`h-9 rounded-lg text-xs font-bold transition-all cursor-pointer ${
                                loginMode === 'phone'
                                    ? 'bg-white dark:bg-[#222230] text-slate-900 dark:text-white shadow-xs'
                                    : 'text-slate-500 dark:text-slate-400'
                            }`}
                        >
                            Celular
                        </button>
                    </div>

                    <form onSubmit={submit} className="space-y-4">
                        {loginMode === 'email' ? (
                            <div>
                                <label
                                    htmlFor="recovery-email"
                                    className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5"
                                >
                                    E-mail cadastrado
                                </label>
                                <div className="relative">
                                    <LandingIcon
                                        name="mail"
                                        className="w-[18px] h-[18px] pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"
                                    />
                                    <input
                                        id="recovery-email"
                                        type="email"
                                        value={data.email}
                                        onChange={(e) => setData('email', e.target.value)}
                                        placeholder="voce@restaurante.com"
                                        required
                                        autoFocus
                                        className="w-full h-11 rounded-xl border border-black/15 dark:border-white/15 bg-white dark:bg-[#14141B] pl-10 pr-4 text-sm text-slate-900 dark:text-white outline-none focus:border-[#7C3AED] focus:ring-2 focus:ring-[#7C3AED]/20"
                                    />
                                </div>
                            </div>
                        ) : (
                            <div>
                                <label
                                    htmlFor="recovery-phone"
                                    className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5"
                                >
                                    Celular cadastrado
                                </label>
                                <div className="relative">
                                    <LandingIcon
                                        name="smartphone"
                                        className="w-[18px] h-[18px] pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"
                                    />
                                    <input
                                        id="recovery-phone"
                                        type="tel"
                                        value={data.phone}
                                        onChange={(e) => setData('phone', formatPhoneMask(e.target.value))}
                                        placeholder="(51) 99700-4458"
                                        required
                                        autoFocus
                                        className="w-full h-11 rounded-xl border border-black/15 dark:border-white/15 bg-white dark:bg-[#14141B] pl-10 pr-4 text-sm text-slate-900 dark:text-white outline-none focus:border-[#7C3AED] focus:ring-2 focus:ring-[#7C3AED]/20"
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

                        <button
                            type="submit"
                            disabled={processing}
                            className="w-full h-11 rounded-xl bg-[#7C3AED] hover:bg-[#6D28D9] text-white text-sm font-bold flex items-center justify-center gap-2 shadow-lg shadow-purple-600/20 transition-all disabled:opacity-60 cursor-pointer"
                        >
                            {processing ? 'Enviando...' : 'Solicitar redefinição de senha'}
                        </button>

                        <button
                            type="button"
                            onClick={openSupport}
                            className="w-full h-10 rounded-xl border border-black/12 dark:border-white/15 hover:bg-black/5 dark:hover:bg-white/5 text-xs font-semibold text-slate-700 dark:text-slate-300 flex items-center justify-center gap-1.5 cursor-pointer"
                        >
                            <LandingIcon name="support_agent" className="w-4 h-4 text-[#7C3AED]" />
                            Precisa de liberação urgente? Falar com o suporte
                        </button>
                    </form>
                </div>
            )}
        </AuthSplitShell>
    );
}
