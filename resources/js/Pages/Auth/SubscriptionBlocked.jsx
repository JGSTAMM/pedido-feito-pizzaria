import { useEffect, useState } from 'react';
import { Link } from '@inertiajs/react';
import axios from 'axios';
import AuthSplitShell from './AuthSplitShell';

export default function SubscriptionBlocked({
    tenant = {},
    invoice = {},
    supportWhatsapp = '5551997004458',
    hasMercadoPago = false,
    storeName = 'Pedido Feito',
}) {
    const [pixData, setPixData] = useState(
        invoice?.pix_qr_code
            ? {
                  invoice_id: invoice.id,
                  qr_code: invoice.pix_qr_code,
                  qr_code_base64: invoice.pix_qr_code_base64,
              }
            : null
    );
    const [generatingPix, setGeneratingPix] = useState(false);
    const [pixError, setPixError] = useState(null);
    const [copied, setCopied] = useState(false);

    useEffect(() => {
        if (!pixData?.invoice_id) return undefined;

        const timer = setInterval(async () => {
            try {
                const { data } = await axios.get(`/subscription-blocked/pix-status/${pixData.invoice_id}`);
                if (data?.paid) {
                    window.location.href = data.redirect_url || '/pos';
                }
            } catch {
                // Keep polling silently
            }
        }, 5000);

        return () => clearInterval(timer);
    }, [pixData?.invoice_id]);

    const handleGeneratePix = async () => {
        setGeneratingPix(true);
        setPixError(null);
        try {
            const { data } = await axios.post('/subscription-blocked/generate-pix');
            if (data?.success && data?.data) {
                setPixData(data.data);
            } else {
                setPixError(data?.error || 'Não foi possível gerar o PIX no momento.');
            }
        } catch (err) {
            setPixError(err?.response?.data?.error || 'Gateway PIX indisponível no momento. Envie o comprovante pelo WhatsApp.');
        } finally {
            setGeneratingPix(false);
        }
    };

    const whatsappHref = `https://wa.me/${String(supportWhatsapp).replace(/\D/g, '')}?text=${encodeURIComponent(
        `Olá! Gostaria de regularizar a mensalidade do Pedido Feito para ${tenant.restaurant_name} (Ref. ${invoice?.reference_month || ''} - R$ ${Number(invoice?.amount || tenant.monthly_fee || 0).toFixed(2).replace('.', ',')}).`
    )}`;

    return (
        <AuthSplitShell
            headTitle="Regularizar Assinatura no Pedido Feito | Painel Mensal"
            headDescription="Regularize a mensalidade do seu restaurante no Pedido Feito via PIX ou suporte financeiro para reativar imediatamente o painel, PDV e delivery. Pixirica Tecnologias."
            storeName={storeName}
            supportWhatsapp={supportWhatsapp}
        >
            {() => (
                <div className="space-y-5">
                    <div className="space-y-1.5 text-center lg:text-left">
                        <span className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-red-500/15 text-red-500 text-[10px] font-mono font-bold uppercase">
                            Assinatura Pendente
                        </span>
                        <h1 className="text-2xl font-extrabold tracking-tight text-slate-900 dark:text-white">
                            Mensalidade em aberto
                        </h1>
                        <p className="text-xs text-slate-500 dark:text-slate-400">
                            O acesso de <strong>{tenant.restaurant_name}</strong> foi pausado temporariamente. Regularize para voltar a vender no mesmo segundo.
                        </p>
                    </div>

                    <div className="rounded-2xl bg-[#F4F5F7] dark:bg-[#14141B] border border-black/10 dark:border-white/10 p-4 space-y-2 text-xs">
                        <div className="flex justify-between">
                            <span className="text-slate-500 dark:text-slate-400">Plano</span>
                            <span className="font-bold text-slate-900 dark:text-white">{tenant.plan_name}</span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-slate-500 dark:text-slate-400">Referência / Vencimento</span>
                            <span className="font-bold text-slate-900 dark:text-white">
                                {invoice?.reference_month} ({invoice?.due_human || tenant.next_due_human || 'Em aberto'})
                            </span>
                        </div>
                        <div className="flex justify-between pt-2 border-t border-black/8 dark:border-white/10">
                            <span className="font-bold text-slate-700 dark:text-slate-300">Valor da mensalidade</span>
                            <span className="text-base font-black font-mono text-[#7C3AED]">
                                R$ {Number(invoice?.amount || tenant.monthly_fee || 0).toFixed(2).replace('.', ',')}
                            </span>
                        </div>
                        {invoice?.notes && (
                            <p className="text-[11px] text-slate-500 dark:text-slate-400 pt-1">
                                {invoice.notes}
                            </p>
                        )}
                    </div>

                    {pixData?.qr_code && (
                        <div className="rounded-2xl border border-[#7C3AED]/30 bg-white dark:bg-[#14141B] p-4 space-y-3 text-center">
                            {pixData.qr_code_base64 && (
                                <img
                                    src={`data:image/png;base64,${pixData.qr_code_base64}`}
                                    alt="QR Code PIX para pagamento da mensalidade Pedido Feito"
                                    className="w-40 h-40 mx-auto rounded-xl border border-black/10"
                                />
                            )}
                            <p className="text-[11px] font-mono text-slate-600 dark:text-slate-300 break-all bg-[#F4F5F7] dark:bg-[#0D0D12] p-2.5 rounded-lg">
                                {pixData.qr_code}
                            </p>
                            <button
                                type="button"
                                onClick={() => {
                                    navigator.clipboard?.writeText(pixData.qr_code);
                                    setCopied(true);
                                }}
                                className="w-full h-9 rounded-xl bg-[#7C3AED] hover:bg-[#6D28D9] text-white text-xs font-bold cursor-pointer"
                            >
                                {copied ? 'Código PIX copiado! Aguardando confirmação...' : 'Copiar PIX Copia e Cola'}
                            </button>
                        </div>
                    )}

                    {pixError && (
                        <p className="text-xs text-red-500 bg-red-500/10 border border-red-500/20 rounded-xl p-3">{pixError}</p>
                    )}

                    <div className="space-y-2.5">
                        {hasMercadoPago && !pixData?.qr_code && (
                            <button
                                type="button"
                                onClick={handleGeneratePix}
                                disabled={generatingPix}
                                className="w-full h-11 rounded-xl bg-[#7C3AED] hover:bg-[#6D28D9] text-white text-xs font-bold flex items-center justify-center gap-2 cursor-pointer disabled:opacity-60"
                            >
                                <span className="material-symbols-outlined text-[18px]">qr_code_2</span>
                                {generatingPix ? 'Gerando PIX...' : 'Pagar agora com PIX Automático'}
                            </button>
                        )}

                        <a
                            href={whatsappHref}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="w-full h-11 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold flex items-center justify-center gap-2"
                        >
                            <span className="material-symbols-outlined text-[18px]">chat</span>
                            Enviar Comprovante / Falar com Financeiro
                        </a>

                        <Link
                            href="/logout"
                            method="post"
                            as="button"
                            className="w-full h-10 rounded-xl border border-black/15 dark:border-white/15 hover:bg-black/5 dark:hover:bg-white/5 text-xs font-semibold flex items-center justify-center gap-1.5 cursor-pointer"
                        >
                            <span className="material-symbols-outlined text-[16px]">logout</span>
                            Sair da conta
                        </Link>
                    </div>
                </div>
            )}
        </AuthSplitShell>
    );
}
