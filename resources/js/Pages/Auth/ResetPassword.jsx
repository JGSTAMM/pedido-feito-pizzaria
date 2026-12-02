import { useState } from 'react';
import { Link, useForm } from '@inertiajs/react';
import AuthSplitShell from './AuthSplitShell';

export default function ResetPassword({
    token,
    email = '',
    storeName = 'Pedido Feito',
    supportWhatsapp = '5551997004458',
}) {
    const [showPassword, setShowPassword] = useState(false);

    const { data, setData, post, processing, errors } = useForm({
        token,
        email,
        password: '',
        password_confirmation: '',
    });

    const submit = (e) => {
        e.preventDefault();
        post('/reset-password');
    };

    return (
        <AuthSplitShell
            headTitle="Definir Nova Senha no Pedido Feito | Acesso Seguro"
            headDescription="Crie uma nova senha para voltar a acessar o painel administrativo, PDV e salão do Pedido Feito com segurança. Pixirica Tecnologias."
            storeName={storeName}
            supportWhatsapp={supportWhatsapp}
        >
            {() => (
                <div className="space-y-6">
                    <div className="space-y-1.5 text-center lg:text-left">
                        <Link
                            href="/login"
                            className="inline-flex items-center gap-1 text-xs font-semibold text-[#7C3AED] hover:underline mb-2"
                        >
                            <span className="material-symbols-outlined text-[15px]">arrow_back</span>
                            Voltar para o login
                        </Link>
                        <h1 className="text-2xl sm:text-[28px] font-extrabold tracking-tight text-slate-900 dark:text-white">
                            Definir nova senha
                        </h1>
                        <p className="text-sm text-slate-500 dark:text-slate-400">
                            Escolha uma nova senha segura para acessar o painel.
                        </p>
                    </div>

                    <form onSubmit={submit} className="space-y-4">
                        <div>
                            <label
                                htmlFor="reset-email"
                                className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5"
                            >
                                E-mail da conta
                            </label>
                            <input
                                id="reset-email"
                                type="email"
                                value={data.email}
                                onChange={(e) => setData('email', e.target.value)}
                                required
                                className="w-full h-11 rounded-xl border border-black/15 dark:border-white/15 bg-white dark:bg-[#14141B] px-4 text-sm text-slate-900 dark:text-white outline-none focus:border-[#7C3AED] focus:ring-2 focus:ring-[#7C3AED]/20"
                            />
                            {errors.email && <p className="text-red-500 text-xs mt-1">{errors.email}</p>}
                        </div>

                        <div>
                            <label
                                htmlFor="reset-password"
                                className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5"
                            >
                                Nova senha
                            </label>
                            <div className="relative">
                                <input
                                    id="reset-password"
                                    type={showPassword ? 'text' : 'password'}
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    placeholder="Mínimo 4 caracteres"
                                    required
                                    autoFocus
                                    className="w-full h-11 rounded-xl border border-black/15 dark:border-white/15 bg-white dark:bg-[#14141B] pl-4 pr-11 text-sm text-slate-900 dark:text-white outline-none focus:border-[#7C3AED] focus:ring-2 focus:ring-[#7C3AED]/20"
                                />
                                <button
                                    type="button"
                                    onClick={() => setShowPassword((prev) => !prev)}
                                    className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 dark:hover:text-white cursor-pointer"
                                >
                                    <span className="material-symbols-outlined text-[18px]">
                                        {showPassword ? 'visibility_off' : 'visibility'}
                                    </span>
                                </button>
                            </div>
                            {errors.password && <p className="text-red-500 text-xs mt-1">{errors.password}</p>}
                        </div>

                        <div>
                            <label
                                htmlFor="reset-password-confirm"
                                className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5"
                            >
                                Confirmar nova senha
                            </label>
                            <input
                                id="reset-password-confirm"
                                type={showPassword ? 'text' : 'password'}
                                value={data.password_confirmation}
                                onChange={(e) => setData('password_confirmation', e.target.value)}
                                placeholder="Repita a nova senha"
                                required
                                className="w-full h-11 rounded-xl border border-black/15 dark:border-white/15 bg-white dark:bg-[#14141B] px-4 text-sm text-slate-900 dark:text-white outline-none focus:border-[#7C3AED] focus:ring-2 focus:ring-[#7C3AED]/20"
                            />
                        </div>

                        <button
                            type="submit"
                            disabled={processing}
                            className="w-full h-11 rounded-xl bg-[#7C3AED] hover:bg-[#6D28D9] text-white text-sm font-bold flex items-center justify-center gap-2 shadow-lg shadow-purple-600/20 transition-all disabled:opacity-60 cursor-pointer"
                        >
                            {processing ? 'Salvando...' : 'Atualizar senha'}
                        </button>
                    </form>
                </div>
            )}
        </AuthSplitShell>
    );
}
