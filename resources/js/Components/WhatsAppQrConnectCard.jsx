import { useState, useEffect, useCallback } from 'react';
import axios from 'axios';

export default function WhatsAppQrConnectCard({ initialBridge = null, onConnected = null }) {
    const [bridge, setBridge] = useState(
        initialBridge || {
            configured: false,
            status: 'disconnected',
            connected: false,
            phone_number: null,
            qr_data_url: null,
            last_error: null,
        }
    );
    const [loadingAction, setLoadingAction] = useState(false);

    const fetchStatus = useCallback(async () => {
        try {
            const res = await axios.get('/settings/whatsapp/status');
            if (res.data) {
                setBridge(res.data);
                if (res.data.connected && typeof onConnected === 'function') {
                    onConnected(res.data.phone_number);
                }
            }
        } catch {
            // Keep last known state
        }
    }, [onConnected]);

    useEffect(() => {
        if (bridge.status !== 'qr_ready' && bridge.status !== 'connecting') {
            return undefined;
        }
        const timer = setInterval(fetchStatus, 3000);
        return () => clearInterval(timer);
    }, [bridge.status, fetchStatus]);

    const handleConnect = async () => {
        setLoadingAction(true);
        try {
            const res = await axios.post('/settings/whatsapp/connect');
            if (res.data) {
                setBridge(res.data);
                if (res.data.connected && typeof onConnected === 'function') {
                    onConnected(res.data.phone_number);
                }
            }
        } catch (err) {
            setBridge((prev) => ({
                ...prev,
                status: 'error',
                last_error: err?.response?.data?.last_error || err?.response?.data?.message || 'Erro ao iniciar conexão WhatsApp.',
            }));
        } finally {
            setLoadingAction(false);
        }
    };

    const handleDisconnect = async () => {
        setLoadingAction(true);
        try {
            const res = await axios.post('/settings/whatsapp/disconnect');
            if (res.data) {
                setBridge(res.data);
            }
        } catch {
            // Ignore
        } finally {
            setLoadingAction(false);
        }
    };

    const statusBadge = bridge.connected
        ? { text: 'Conectado ao vivo', cls: 'bg-emerald-500/15 text-emerald-500 border-emerald-500/30' }
        : bridge.status === 'qr_ready'
            ? { text: 'Aguardando leitura do QR', cls: 'bg-amber-500/15 text-amber-500 border-amber-500/30' }
            : bridge.status === 'connecting'
                ? { text: 'Conectando...', cls: 'bg-blue-500/15 text-blue-500 border-blue-500/30' }
                : { text: 'Desconectado', cls: 'bg-zinc-500/15 text-text-muted border-border-subtle' };

    return (
        <div className="mb-5 p-5 rounded-2xl bg-emerald-500/5 border border-emerald-500/25 space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex items-center gap-3">
                    <div className="w-11 h-11 rounded-xl bg-emerald-500/15 text-emerald-500 flex items-center justify-center text-xl shrink-0">
                        📱
                    </div>
                    <div>
                        <div className="flex items-center gap-2 flex-wrap">
                            <h4 className="text-sm font-extrabold text-text-main">Conexão Direta WhatsApp (QR Code)</h4>
                            <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold border ${statusBadge.cls}`}>
                                {statusBadge.text}
                            </span>
                        </div>
                        <p className="text-xs text-text-muted mt-0.5">
                            {bridge.connected && bridge.phone_number
                                ? `Número conectado: +${bridge.phone_number} — pronto para responder clientes, anotar pedidos e enviar links PIX/Cartão.`
                                : 'Escaneie o QR Code com o WhatsApp da loja para atender clientes, lançar pedidos no Kanban e enviar link de pagamento automaticamente.'}
                        </p>
                    </div>
                </div>

                <div className="flex items-center gap-2">
                    {bridge.connected ? (
                        <button
                            type="button"
                            disabled={loadingAction}
                            onClick={handleDisconnect}
                            className="px-3.5 py-2 rounded-xl text-xs font-bold bg-red-500/15 border border-red-500/30 text-red-500 hover:bg-red-500/25 disabled:opacity-50 transition-colors cursor-pointer"
                        >
                            {loadingAction ? 'Desconectando...' : 'Desconectar WhatsApp'}
                        </button>
                    ) : (
                        <button
                            type="button"
                            disabled={loadingAction}
                            onClick={handleConnect}
                            className="px-4 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white disabled:opacity-50 transition-colors cursor-pointer"
                        >
                            {loadingAction
                                ? 'Gerando QR Code...'
                                : bridge.status === 'qr_ready'
                                    ? 'Atualizar QR Code'
                                    : 'Conectar WhatsApp (QR Code)'}
                        </button>
                    )}
                </div>
            </div>

            {bridge.last_error && (
                <div className="p-3 rounded-xl bg-amber-500/10 border border-amber-500/30 text-amber-600 dark:text-amber-400 text-xs font-semibold">
                    ⚠️ {bridge.last_error}
                </div>
            )}

            {bridge.status === 'qr_ready' && bridge.qr_data_url && (
                <div className="flex flex-col sm:flex-row items-center gap-5 p-4 rounded-xl bg-surface border border-border-subtle">
                    <div className="p-3 bg-white rounded-xl border border-slate-200 shrink-0">
                        <img
                            src={bridge.qr_data_url}
                            alt="QR Code para conectar o WhatsApp da loja"
                            className="w-52 h-52"
                        />
                    </div>
                    <ol className="text-xs text-text-muted space-y-2 list-decimal list-inside">
                        <li>Abra o <strong>WhatsApp</strong> no celular da pizzaria.</li>
                        <li>Toque em <strong>Mais opções (⋮)</strong> ou <strong>Configurações</strong> e selecione <strong>Aparelhos conectados</strong>.</li>
                        <li>Toque em <strong>Conectar um aparelho</strong> e aponte a câmera para este QR Code.</li>
                        <li>Assim que parear, o status muda automaticamente para <strong>Conectado ao vivo</strong>.</li>
                    </ol>
                </div>
            )}
        </div>
    );
}
