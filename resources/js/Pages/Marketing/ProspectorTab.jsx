import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import axios from 'axios';

const SEGMENT_PRESETS = [
    'Pizzaria',
    'Hamburgueria',
    'Restaurante Sushi',
    'Restaurante',
    'Açaiteria',
    'Marmitaria',
    'Lanchonete',
];

const SOURCE_LABELS = {
    landing: 'Landing',
    google_places: 'Google Places',
    whatsapp: 'WhatsApp',
    instagram: 'Instagram',
    facebook: 'Facebook',
    tiktok: 'TikTok',
    google_business: 'Google Negócios',
    manual: 'Manual',
};

export default function ProspectorTab({
    leads = [],
    googlePlacesConfigured = false,
    saasLeadStats = {},
}) {
    const [segment, setSegment] = useState('Pizzaria');
    const [city, setCity] = useState('Torres, RS');
    const [searching, setSearching] = useState(false);
    const [importing, setImporting] = useState(false);
    const [searchResults, setSearchResults] = useState([]);
    const [selectedIds, setSelectedIds] = useState([]);
    const [nextPageToken, setNextPageToken] = useState(null);
    const [searchFeedback, setSearchFeedback] = useState(null);
    const [sourceFilter, setSourceFilter] = useState('all');

    const [manualForm, setManualForm] = useState({
        restaurant_name: '',
        name: '',
        segment: 'Pizzaria',
        city: 'Torres, RS',
        phone: '',
        email: '',
    });
    const [savingManual, setSavingManual] = useState(false);
    const [pitchingId, setPitchingId] = useState(null);

    const handleSearch = async (pageToken = null) => {
        if (searching) return;
        setSearching(true);
        setSearchFeedback(null);
        try {
            const res = await axios.post('/marketing/prospector/search', {
                segment,
                city,
                page_token: pageToken,
            });
            const incoming = res.data.results || [];
            setSearchResults((prev) => (pageToken ? [...prev, ...incoming] : incoming));
            setNextPageToken(res.data.next_page_token || null);
            if (!pageToken) {
                setSelectedIds(incoming.filter((r) => !r.already_in_crm).map((r) => r.google_place_id));
            }
            if (incoming.length === 0) {
                setSearchFeedback({ type: 'info', text: 'Nenhum estabelecimento retornado para esta busca.' });
            }
        } catch (err) {
            const data = err.response?.data || {};
            setSearchFeedback({
                type: data.requires_credentials ? 'warning' : 'error',
                text: data.error || 'Não foi possível consultar a Google Places API.',
                requiresCredentials: Boolean(data.requires_credentials),
            });
        } finally {
            setSearching(false);
        }
    };

    const toggleSelect = (placeId) => {
        setSelectedIds((prev) => (prev.includes(placeId) ? prev.filter((id) => id !== placeId) : [...prev, placeId]));
    };

    const handleImportSelected = async (subset = null) => {
        const items = subset || searchResults.filter((r) => selectedIds.includes(r.google_place_id));
        if (items.length === 0 || importing) return;
        setImporting(true);
        try {
            const res = await axios.post('/marketing/prospector/import', { prospects: items });
            setSearchFeedback({ type: 'success', text: res.data.message || 'Leads importados!' });
            setSearchResults((prev) =>
                prev.map((r) =>
                    items.some((it) => it.google_place_id === r.google_place_id)
                        ? { ...r, already_in_crm: true }
                        : r
                )
            );
            setSelectedIds([]);
            router.reload({ preserveScroll: true });
        } catch (err) {
            setSearchFeedback({
                type: 'error',
                text: err.response?.data?.message || 'Erro ao salvar leads selecionados.',
            });
        } finally {
            setImporting(false);
        }
    };

    const handleAddManualLead = (e) => {
        e.preventDefault();
        if (!manualForm.restaurant_name.trim() || !manualForm.phone.trim() || savingManual) return;
        setSavingManual(true);
        router.post('/marketing/prospector/manual-lead', manualForm, {
            preserveScroll: true,
            onSuccess: () => {
                setManualForm({ restaurant_name: '', name: '', segment: 'Pizzaria', city: 'Torres, RS', phone: '', email: '' });
            },
            onFinish: () => setSavingManual(false),
        });
    };

    const handlePitchLeadWhatsApp = async (lead) => {
        if (!lead.phone || pitchingId) return;
        setPitchingId(lead.id);
        const msg = `Olá ${lead.name || 'parceiro(a)'}! Vi a *${lead.restaurant_name}* e queria te mostrar como ter Cardápio Digital com *0% de comissão*, PDV, KDS e 11 IAs no WhatsApp pagando teto fixo a partir de R$ 120/mês. Liberamos 15 dias grátis aqui: https://www.pedidofeito.tech/planos`;
        try {
            const res = await axios.post('/marketing/direct-dispatch', {
                customer_name: lead.restaurant_name,
                phone: lead.phone,
                message: msg,
            });
            if (res.data.wa_me_url && typeof window !== 'undefined') {
                window.open(res.data.wa_me_url, '_blank', 'noopener,noreferrer');
            }
            router.reload({ preserveScroll: true });
        } catch (err) {
            alert('Erro ao registrar abordagem: ' + (err.response?.data?.message || err.message));
        } finally {
            setPitchingId(null);
        }
    };

    const filteredLeads = sourceFilter === 'all'
        ? leads
        : leads.filter((l) => (l.source || 'landing') === sourceFilter);

    return (
        <div className="space-y-5">
            {/* Summary Cards */}
            <div className="grid grid-cols-2 md:grid-cols-4 gap-3.5">
                <div className="bg-surface border border-border-subtle rounded-xl p-4">
                    <p className="text-[11px] text-text-muted font-semibold">Total no Funil SaaS</p>
                    <p className="text-xl font-bold font-mono text-white">{saasLeadStats?.total_leads ?? leads.length}</p>
                </div>
                <div className="bg-surface border border-border-subtle rounded-xl p-4">
                    <p className="text-[11px] text-text-muted font-semibold">Prospectados (Novos)</p>
                    <p className="text-xl font-bold font-mono text-amber-400">{saasLeadStats?.prospected_count ?? 0}</p>
                </div>
                <div className="bg-surface border border-border-subtle rounded-xl p-4">
                    <p className="text-[11px] text-text-muted font-semibold">Abordados no WhatsApp</p>
                    <p className="text-xl font-bold font-mono text-purple-400">{saasLeadStats?.contacted_count ?? 0}</p>
                </div>
                <div className="bg-surface border border-border-subtle rounded-xl p-4">
                    <p className="text-[11px] text-text-muted font-semibold">Convertidos em Trial</p>
                    <p className="text-xl font-bold font-mono text-emerald-400">{saasLeadStats?.converted_count ?? 0}</p>
                </div>
            </div>

            {/* Google Places Active Prospector */}
            <div className="bg-surface border border-border-subtle rounded-2xl p-5 space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 className="text-sm font-bold text-white flex items-center gap-2">
                            <span className="material-symbols-outlined text-amber-400 text-[18px]">travel_explore</span>
                            Buscador Ativo de Restaurantes (Google Places API New)
                        </h2>
                        <p className="text-xs text-text-muted">
                            Pesquise pizzarias, hamburguerias e deliveries por cidade, veja telefone/nota/site e salve direto no CRM do Pedido Feito HQ.
                        </p>
                    </div>
                    <span className={`px-2.5 py-1 rounded-full text-[10px] font-bold border ${googlePlacesConfigured ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 border-emerald-500/30' : 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-500/30'}`}>
                        {googlePlacesConfigured ? 'Google Places API Conectada' : 'API Key Pendente no HQ'}
                    </span>
                </div>

                <div className="flex flex-wrap gap-1.5">
                    {SEGMENT_PRESETS.map((preset) => (
                        <button
                            key={preset}
                            type="button"
                            onClick={() => setSegment(preset)}
                            className={`h-7 px-2.5 rounded-full text-[11px] font-semibold border cursor-pointer transition-colors ${
                                segment === preset
                                    ? 'bg-purple-600 pf-keep-white text-white border-purple-500'
                                    : 'bg-background-dark border-border-subtle text-text-muted hover:text-white'
                            }`}
                        >
                            {preset}
                        </button>
                    ))}
                </div>

                <div className="grid grid-cols-1 md:grid-cols-12 gap-2.5">
                    <input
                        type="text"
                        value={segment}
                        onChange={(e) => setSegment(e.target.value)}
                        placeholder="Segmento (ex: Pizzaria, Hamburgueria)"
                        className="md:col-span-5 h-9 px-3 rounded-xl border border-border-subtle bg-background-dark text-xs text-white"
                    />
                    <input
                        type="text"
                        value={city}
                        onChange={(e) => setCity(e.target.value)}
                        placeholder="Cidade / UF (ex: Torres, RS ou Capão da Canoa, RS)"
                        className="md:col-span-5 h-9 px-3 rounded-xl border border-border-subtle bg-background-dark text-xs text-white"
                    />
                    <button
                        type="button"
                        onClick={() => handleSearch(null)}
                        disabled={searching}
                        className="md:col-span-2 h-9 px-4 rounded-xl bg-purple-600 hover:bg-purple-700 pf-keep-white text-white text-xs font-bold inline-flex items-center justify-center gap-1.5 cursor-pointer disabled:opacity-60"
                    >
                        <span className="material-symbols-outlined text-[16px]">search</span>
                        {searching ? 'Buscando...' : 'Buscar'}
                    </button>
                </div>

                {searchFeedback && (
                    <div className={`p-3 rounded-xl border text-xs flex flex-wrap items-center justify-between gap-2 ${
                        searchFeedback.type === 'success'
                            ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-300'
                            : searchFeedback.type === 'warning'
                                ? 'bg-amber-500/10 border-amber-500/30 text-amber-300'
                                : 'bg-red-500/10 border-red-500/30 text-red-300'
                    }`}>
                        <span>{searchFeedback.text}</span>
                        {searchFeedback.requiresCredentials && (
                            <Link href="/settings?tab=integracoes" className="px-2.5 py-1 rounded-lg bg-amber-500 text-slate-950 font-bold text-[11px]">
                                Configurar Google Places Key →
                            </Link>
                        )}
                    </div>
                )}

                {searchResults.length > 0 && (
                    <div className="space-y-3 pt-2 border-t border-border-subtle">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <p className="text-xs font-bold text-white">
                                {searchResults.length} estabelecimento(s) encontrados ({selectedIds.length} selecionado(s))
                            </p>
                            <div className="flex items-center gap-2">
                                {nextPageToken && (
                                    <button
                                        type="button"
                                        onClick={() => handleSearch(nextPageToken)}
                                        disabled={searching}
                                        className="h-8 px-3 rounded-lg border border-border-subtle text-xs font-semibold text-white hover:bg-surface-hover cursor-pointer"
                                    >
                                        Carregar mais 20
                                    </button>
                                )}
                                <button
                                    type="button"
                                    onClick={() => handleImportSelected()}
                                    disabled={importing || selectedIds.length === 0}
                                    className="h-8 px-3.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                                >
                                    {importing ? 'Salvando...' : `Salvar ${selectedIds.length} Lead(s) no Funil`}
                                </button>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-2 gap-2.5 max-h-[380px] overflow-y-auto pr-1">
                            {searchResults.map((item) => {
                                const checked = selectedIds.includes(item.google_place_id);
                                return (
                                    <div key={item.google_place_id || item.restaurant_name} className="p-3 rounded-xl border border-border-subtle bg-background-dark/60 flex items-start justify-between gap-2.5">
                                        <label className="flex items-start gap-2.5 min-w-0 cursor-pointer">
                                            <input
                                                type="checkbox"
                                                checked={checked}
                                                disabled={item.already_in_crm}
                                                onChange={() => toggleSelect(item.google_place_id)}
                                                className="mt-1 rounded text-purple-600"
                                            />
                                            <div className="min-w-0 space-y-0.5">
                                                <div className="flex items-center gap-1.5 flex-wrap">
                                                    <span className="text-xs font-bold text-white truncate">{item.restaurant_name}</span>
                                                    {item.is_hot_lead && (
                                                        <span className="px-1.5 py-0.2 rounded bg-rose-500/15 text-rose-300 border border-rose-500/30 text-[9px] font-bold">
                                                            SEM SITE (QUENTE)
                                                        </span>
                                                    )}
                                                    {item.already_in_crm && (
                                                        <span className="px-1.5 py-0.2 rounded bg-emerald-500/15 text-emerald-300 text-[9px] font-bold">
                                                            NO FUNIL
                                                        </span>
                                                    )}
                                                </div>
                                                <p className="text-[11px] text-text-muted truncate">{item.address}</p>
                                                <p className="text-[11px] font-mono text-purple-300">
                                                    {item.phone_formatted || 'Sem telefone'} {item.google_rating ? `· ★ ${item.google_rating} (${item.google_reviews_count || 0})` : ''}
                                                </p>
                                            </div>
                                        </label>
                                        {!item.already_in_crm && (
                                            <button
                                                type="button"
                                                onClick={() => handleImportSelected([item])}
                                                className="h-7 px-2 rounded-lg bg-purple-600/20 hover:bg-purple-600 text-purple-300 hover:text-white text-[10px] font-bold shrink-0 cursor-pointer"
                                            >
                                                Salvar
                                            </button>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                )}
            </div>

            {/* Quick Manual Lead Form + CRM Pipeline */}
            <div className="grid grid-cols-1 lg:grid-cols-12 gap-5">
                <form onSubmit={handleAddManualLead} className="lg:col-span-4 bg-surface border border-border-subtle rounded-2xl p-4 space-y-2.5 text-xs">
                    <h3 className="text-sm font-bold text-white">Cadastrar Lead B2B Manualmente</h3>
                    <input
                        type="text"
                        required
                        value={manualForm.restaurant_name}
                        onChange={(e) => setManualForm({ ...manualForm, restaurant_name: e.target.value })}
                        placeholder="Nome do restaurante / pizzaria"
                        className="w-full h-8 px-2.5 rounded-lg border border-border-subtle bg-background-dark text-white"
                    />
                    <input
                        type="text"
                        value={manualForm.name}
                        onChange={(e) => setManualForm({ ...manualForm, name: e.target.value })}
                        placeholder="Nome do dono / gestor"
                        className="w-full h-8 px-2.5 rounded-lg border border-border-subtle bg-background-dark text-white"
                    />
                    <div className="grid grid-cols-2 gap-2">
                        <input
                            type="text"
                            value={manualForm.segment}
                            onChange={(e) => setManualForm({ ...manualForm, segment: e.target.value })}
                            placeholder="Segmento"
                            className="w-full h-8 px-2.5 rounded-lg border border-border-subtle bg-background-dark text-white"
                        />
                        <input
                            type="text"
                            value={manualForm.city}
                            onChange={(e) => setManualForm({ ...manualForm, city: e.target.value })}
                            placeholder="Cidade - UF"
                            className="w-full h-8 px-2.5 rounded-lg border border-border-subtle bg-background-dark text-white"
                        />
                    </div>
                    <input
                        type="text"
                        required
                        value={manualForm.phone}
                        onChange={(e) => setManualForm({ ...manualForm, phone: e.target.value })}
                        placeholder="WhatsApp (ex: 51999887766)"
                        className="w-full h-8 px-2.5 rounded-lg border border-border-subtle bg-background-dark text-white font-mono"
                    />
                    <input
                        type="email"
                        value={manualForm.email}
                        onChange={(e) => setManualForm({ ...manualForm, email: e.target.value })}
                        placeholder="E-mail (opcional)"
                        className="w-full h-8 px-2.5 rounded-lg border border-border-subtle bg-background-dark text-white"
                    />
                    <button
                        type="submit"
                        disabled={savingManual}
                        className="w-full h-8 rounded-xl bg-purple-600 hover:bg-purple-700 pf-keep-white text-white font-bold cursor-pointer"
                    >
                        {savingManual ? 'Salvando...' : 'Adicionar ao Funil HQ'}
                    </button>
                </form>

                <div className="lg:col-span-8 bg-surface border border-border-subtle rounded-2xl overflow-hidden">
                    <div className="px-4 py-3 border-b border-border-subtle flex flex-wrap items-center justify-between gap-2">
                        <h3 className="text-sm font-bold text-white">Funil CRM de Leads SaaS ({filteredLeads.length})</h3>
                        <select
                            value={sourceFilter}
                            onChange={(e) => setSourceFilter(e.target.value)}
                            className="h-7 px-2 rounded-lg border border-border-subtle bg-background-dark text-[11px] text-white"
                        >
                            <option value="all">Todas as Origens</option>
                            {Object.entries(SOURCE_LABELS).map(([k, label]) => (
                                <option key={k} value={k}>{label}</option>
                            ))}
                        </select>
                    </div>
                    <div className="overflow-x-auto max-h-[360px] overflow-y-auto">
                        <table className="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr className="border-b border-border-subtle text-[10px] uppercase text-text-muted bg-background-dark/50">
                                    <th className="py-2 px-4">Restaurante</th>
                                    <th className="py-2 px-3">Origem</th>
                                    <th className="py-2 px-3">WhatsApp</th>
                                    <th className="py-2 px-3">Status</th>
                                    <th className="py-2 px-4 text-right">Ação</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border-subtle">
                                {filteredLeads.length === 0 ? (
                                    <tr>
                                        <td colSpan={5} className="py-8 text-center text-text-muted">
                                            Nenhum lead nesta origem ainda.
                                        </td>
                                    </tr>
                                ) : (
                                    filteredLeads.map((lead) => (
                                        <tr key={lead.id} className="hover:bg-surface-hover/50">
                                            <td className="py-2.5 px-4">
                                                <p className="font-bold text-white">{lead.restaurant_name}</p>
                                                <p className="text-[10.5px] text-text-muted">
                                                    {lead.city || lead.segment || lead.name}
                                                    {lead.google_rating ? ` · ★ ${lead.google_rating}` : ''}
                                                </p>
                                            </td>
                                            <td className="py-2.5 px-3">
                                                <span className="px-2 py-0.5 rounded-full bg-purple-500/15 text-purple-300 text-[10px] font-semibold">
                                                    {SOURCE_LABELS[lead.source] || lead.source}
                                                </span>
                                            </td>
                                            <td className="py-2.5 px-3 font-mono text-[11px] text-text-muted">{lead.phone || '—'}</td>
                                            <td className="py-2.5 px-3">
                                                <span className={`px-2 py-0.5 rounded-full text-[10px] font-semibold ${
                                                    lead.converted_tenant_id
                                                        ? 'bg-emerald-500/15 text-emerald-400'
                                                        : 'bg-amber-500/15 text-amber-300'
                                                }`}>
                                                    {lead.converted_tenant_id ? 'Convertido Trial' : lead.status}
                                                </span>
                                            </td>
                                            <td className="py-2.5 px-4 text-right space-x-1.5">
                                                {lead.phone && (
                                                    <button
                                                        type="button"
                                                        onClick={() => handlePitchLeadWhatsApp(lead)}
                                                        disabled={pitchingId === lead.id}
                                                        className="h-7 px-2.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 pf-keep-white text-white text-[10px] font-bold cursor-pointer"
                                                    >
                                                        {pitchingId === lead.id ? '...' : 'Abordar WhatsApp'}
                                                    </button>
                                                )}
                                                <Link href="/saas-admin" className="text-[10px] font-semibold text-purple-400 hover:underline">
                                                    Converter →
                                                </Link>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    );
}
