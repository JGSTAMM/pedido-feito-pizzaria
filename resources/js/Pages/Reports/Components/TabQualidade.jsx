import { useState } from 'react';
import axios from 'axios';

export default function TabQualidade({ qualityStats = {} }) {
    const [filter, setFilter] = useState('all'); // 'all' | 'answered' | 'attention'
    const [reviews, setReviews] = useState(qualityStats.reviews || []);
    const [generatingStory, setGeneratingStory] = useState(false);
    const [storyPreview, setStoryPreview] = useState(null);
    const [testPhone, setTestPhone] = useState('');
    const [sendingTest, setSendingTest] = useState(false);
    const [testFeedback, setTestFeedback] = useState(null);

    const avgRating = Number(qualityStats.avg_rating || 0).toFixed(1);
    const totalAnswered = Number(qualityStats.total_answered || 0);
    const pendingCount = Number(qualityStats.pending_count || 0);
    const needsAttention = reviews.filter((r) => r.needs_human_attention).length;
    const breakdown = qualityStats.breakdown || { 5: 0, 4: 0, 3: 0, 2: 0, 1: 0 };

    const filteredReviews = reviews.filter((r) => {
        if (filter === 'answered') return r.rating !== null;
        if (filter === 'attention') return Boolean(r.needs_human_attention);
        return true;
    });

    const handleGenerateStory = async () => {
        setGeneratingStory(true);
        try {
            const res = await axios.post('/reports/quality/story');
            if (res.data?.url) {
                setStoryPreview(res.data);
            }
        } catch {
            alert('Não foi possível gerar o card de Stories agora.');
        } finally {
            setGeneratingStory(false);
        }
    };

    const handleSendTestSurvey = async (e) => {
        e.preventDefault();
        setSendingTest(true);
        setTestFeedback(null);
        try {
            const res = await axios.post('/reports/quality/test-send', { phone: testPhone });
            setTestFeedback({ ok: true, text: res.data?.message || 'Pesquisa de teste disparada!' });
            if (res.data?.review) {
                setReviews((prev) => [res.data.review, ...prev]);
            }
        } catch (err) {
            setTestFeedback({
                ok: false,
                text: err?.response?.data?.message || 'Não foi possível enviar a pesquisa teste agora.',
            });
        } finally {
            setSendingTest(false);
        }
    };

    const handleResolveAttention = async (id) => {
        try {
            const res = await axios.post(`/reports/quality/${id}/resolve`);
            if (res.data?.success) {
                setReviews((prev) => prev.map((r) => (r.id === id ? { ...r, needs_human_attention: false } : r)));
            }
        } catch {
            // ignore
        }
    };

    return (
        <div className="space-y-6">
            <div className="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 className="text-lg font-bold text-white flex items-center gap-2">
                        <span className="material-symbols-outlined text-amber-400">star</span>
                        Qualidade &amp; Pesquisa de Satisfação (1–5)
                    </h2>
                    <p className="text-xs text-text-muted mt-0.5">
                        Notas enviadas no WhatsApp após o pedido. Notas 4–5 convidam para avaliar no Google Meu Negócio; notas ≤ 3 alertam a loja.
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <form onSubmit={handleSendTestSurvey} className="flex items-center gap-1.5">
                        <input
                            type="text"
                            value={testPhone}
                            onChange={(e) => setTestPhone(e.target.value)}
                            placeholder="WhatsApp teste (DDD+num)"
                            className="h-9 w-44 px-3 rounded-xl bg-surface border border-border-subtle text-xs text-white placeholder:text-text-muted outline-none focus:border-emerald-500/50"
                        />
                        <button
                            type="submit"
                            disabled={sendingTest}
                            className="h-9 px-3.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
                        >
                            <span className="material-symbols-outlined text-[15px]">send</span>
                            {sendingTest ? 'Enviando...' : 'Enviar Pesquisa Teste'}
                        </button>
                    </form>

                    <button
                        type="button"
                        onClick={handleGenerateStory}
                        disabled={generatingStory}
                        className="h-9 px-4 rounded-xl bg-gradient-to-r from-purple-600 to-fuchsia-600 hover:from-purple-500 hover:to-fuchsia-500 text-white text-xs font-bold inline-flex items-center gap-2 cursor-pointer disabled:opacity-50"
                    >
                        <span className="material-symbols-outlined text-[16px]">auto_awesome</span>
                        {generatingStory ? 'Gerando Arte...' : 'Gerar Compilado de Feedbacks (Stories)'}
                    </button>
                </div>
            </div>

            {testFeedback && (
                <div className={`rounded-xl border px-4 py-2.5 text-xs font-semibold ${
                    testFeedback.ok
                        ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-300'
                        : 'bg-red-500/10 border-red-500/30 text-red-300'
                }`}>
                    {testFeedback.text}
                </div>
            )}

            {storyPreview?.url && (
                <div className="rounded-2xl border border-purple-500/30 bg-purple-500/10 p-4 flex flex-col sm:flex-row items-center gap-4">
                    <img
                        src={storyPreview.url}
                        alt="Compilado de Feedbacks 1080x1920 para Instagram Stories"
                        className="w-28 h-48 object-cover rounded-xl border border-white/15 shrink-0"
                    />
                    <div className="space-y-2 text-xs">
                        <p className="font-bold text-white">Arte 1080×1920 pronta para postar nos Stories!</p>
                        <p className="text-text-muted">
                            Média atual: <strong className="text-amber-400">{storyPreview.avg_rating} ⭐</strong> ({storyPreview.reviews_count} destaque(s) positivo(s) incluídos).
                        </p>
                        <div className="flex items-center gap-2 pt-1">
                            <a
                                href={storyPreview.url}
                                download="feedbacks_stories.png"
                                target="_blank"
                                rel="noreferrer"
                                className="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold inline-flex items-center gap-1.5"
                            >
                                <span className="material-symbols-outlined text-[15px]">download</span>
                                Baixar PNG Stories
                            </a>
                        </div>
                    </div>
                </div>
            )}

            {/* KPIs & Distribution */}
            <div className="grid grid-cols-1 lg:grid-cols-12 gap-4">
                <div className="lg:col-span-5 grid grid-cols-2 gap-3">
                    <div className="bg-surface border border-border-subtle rounded-2xl p-4">
                        <p className="text-[11px] font-bold uppercase text-text-muted">Nota Média Geral</p>
                        <p className="text-3xl font-black text-amber-400 font-mono mt-2">{avgRating} ⭐</p>
                        <p className="text-[11px] text-text-muted mt-1">{totalAnswered} resposta(s)</p>
                    </div>
                    <div className="bg-surface border border-border-subtle rounded-2xl p-4">
                        <p className="text-[11px] font-bold uppercase text-text-muted">Atenção Humana (≤ 3)</p>
                        <p className={`text-3xl font-black font-mono mt-2 ${needsAttention > 0 ? 'text-red-400' : 'text-emerald-400'}`}>
                            {needsAttention}
                        </p>
                        <p className="text-[11px] text-text-muted mt-1">{pendingCount} aguardando resposta</p>
                    </div>
                </div>

                <div className="lg:col-span-7 bg-surface border border-border-subtle rounded-2xl p-4 space-y-2">
                    <p className="text-[11px] font-bold uppercase text-text-muted mb-2">Distribuição de Notas</p>
                    {[5, 4, 3, 2, 1].map((star) => {
                        const count = Number(breakdown[star] || 0);
                        const pct = totalAnswered > 0 ? Math.round((count / totalAnswered) * 100) : 0;
                        return (
                            <div key={star} className="flex items-center gap-3 text-xs">
                                <span className="w-12 font-mono font-bold text-amber-400">{star} ★</span>
                                <div className="flex-1 h-2 bg-white/5 rounded-full overflow-hidden">
                                    <div
                                        className={`h-full rounded-full ${star >= 4 ? 'bg-emerald-500' : star === 3 ? 'bg-amber-400' : 'bg-red-500'}`}
                                        style={{ width: `${pct}%` }}
                                    />
                                </div>
                                <span className="w-14 text-right text-text-muted font-mono">{count} ({pct}%)</span>
                            </div>
                        );
                    })}
                </div>
            </div>

            {/* Reviews Table */}
            <div className="bg-surface border border-border-subtle rounded-2xl overflow-hidden">
                <div className="px-5 py-3.5 border-b border-border-subtle flex flex-wrap items-center justify-between gap-3">
                    <h3 className="text-xs font-bold text-white uppercase tracking-wider">Avaliações Recebidas</h3>
                    <div className="flex items-center gap-1.5 text-xs">
                        {[
                            { key: 'all', label: 'Todas' },
                            { key: 'answered', label: 'Com Nota' },
                            { key: 'attention', label: `Notas Baixas (${needsAttention})` },
                        ].map((tab) => (
                            <button
                                key={tab.key}
                                type="button"
                                onClick={() => setFilter(tab.key)}
                                className={`px-3 py-1 rounded-lg font-bold cursor-pointer ${
                                    filter === tab.key ? 'bg-primary text-white' : 'bg-white/5 text-text-muted hover:text-white'
                                }`}
                            >
                                {tab.label}
                            </button>
                        ))}
                    </div>
                </div>

                {filteredReviews.length === 0 ? (
                    <p className="p-8 text-center text-xs text-text-muted">
                        Nenhuma avaliação registrada nesta visualização ainda. Ative a pesquisa em Atendimento → Automações.
                    </p>
                ) : (
                    <div className="divide-y divide-border-subtle">
                        {filteredReviews.map((rev) => (
                            <div key={rev.id} className="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                                <div className="space-y-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-bold text-white">{rev.customer_name}</span>
                                        <span className="font-mono text-text-muted">{rev.customer_phone}</span>
                                        {rev.rating !== null ? (
                                            <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${
                                                rev.rating >= 4
                                                    ? 'bg-emerald-500/15 text-emerald-400'
                                                    : 'bg-red-500/15 text-red-400'
                                            }`}>
                                                {rev.rating}/5 ⭐
                                            </span>
                                        ) : (
                                            <span className="px-2 py-0.5 rounded-full bg-white/5 text-text-muted text-[10px] font-bold">
                                                Aguardando resposta
                                            </span>
                                        )}
                                        {rev.needs_human_attention && (
                                            <span className="px-2 py-0.5 rounded-full bg-red-500/20 text-red-300 text-[10px] font-bold">
                                                Atenção Humana Necessária
                                            </span>
                                        )}
                                    </div>
                                    {rev.comment && <p className="text-slate-300 italic">"{rev.comment}"</p>}
                                    <p className="text-[11px] text-text-muted">
                                        {rev.answered_at_human ? `Respondida em ${rev.answered_at_human}` : `Enviada em ${rev.sent_at_human || '-'}`}
                                    </p>
                                </div>

                                {rev.needs_human_attention && (
                                    <button
                                        type="button"
                                        onClick={() => handleResolveAttention(rev.id)}
                                        className="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-[11px] font-bold cursor-pointer shrink-0"
                                    >
                                        Marcar como Tratada
                                    </button>
                                )}
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </div>
    );
}
