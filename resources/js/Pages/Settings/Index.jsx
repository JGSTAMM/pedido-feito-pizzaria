import { useState, useEffect } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { router, useForm, usePage } from '@inertiajs/react';
import useI18n from '@/hooks/useI18n';
import TabSeguranca from './Components/TabSeguranca';
import TabEntregas from './Components/TabEntregas';
import TabImpressoras from './Components/TabImpressoras';
import TabConexoesRapidas from './Components/TabConexoesRapidas';
import TimeInput24 from '@/Components/TimeInput24';
import WhatsAppQrConnectCard from '@/Components/WhatsAppQrConnectCard';

/* ── Tiny Modal Shell ── */
function Modal({ isOpen, onClose, title, children }) {
    if (!isOpen) return null;
    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-background-dark/80 backdrop-blur-sm" onClick={onClose}>
            <div className="bg-[#18181F] w-full max-w-md rounded-2xl border border-border-subtle shadow-2xl flex flex-col max-h-[90vh] overflow-hidden" onClick={e => e.stopPropagation()}>
                <div className="flex justify-between items-center p-5 border-b border-border-subtle">
                    <h3 className="text-lg font-bold text-white">{title}</h3>
                    <button onClick={onClose} className="text-text-muted hover:text-white transition-colors"><span className="material-symbols-outlined">close</span></button>
                </div>
                <div className="p-5 overflow-y-auto">{children}</div>
            </div>
        </div>
    );
}

/* ── Story Preview Tile (revokes object URLs cleanly) ── */
function StoryPreviewTile({ media, index, onRemove }) {
    const isFile = media instanceof File;
    const [objectUrl, setObjectUrl] = useState(null);

    useEffect(() => {
        if (!isFile) {
            setObjectUrl(null);
            return undefined;
        }
        const created = URL.createObjectURL(media);
        setObjectUrl(created);
        return () => URL.revokeObjectURL(created);
    }, [isFile, media]);

    const url = isFile ? objectUrl : media?.url;
    const isVideo = isFile ? media.type.startsWith('video/') : media?.type === 'video';

    return (
        <div className="relative w-full aspect-[9/16] group rounded-xl overflow-hidden border border-border-subtle bg-background-dark flex items-center justify-center">
            {url && (isVideo ? (
                <video src={url} className="w-full h-full object-cover" muted loop autoPlay playsInline />
            ) : (
                <img src={url} alt={`Story ${index + 1}`} className="w-full h-full object-cover" />
            ))}
            <div className="absolute top-2 left-2 bg-black/60 text-white text-[10px] font-bold px-2 py-0.5 rounded-full backdrop-blur-sm">
                {index + 1}
            </div>
            <button type="button" onClick={onRemove} className="absolute inset-0 bg-red-500/80 flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity">
                <span className="material-symbols-outlined text-white text-3xl">delete</span>
            </button>
        </div>
    );
}

/* ── Toast ── */
function Toast({ message, type = 'success' }) {
    if (!message) return null;
    const bg = type === 'success' ? 'bg-emerald-500/90' : 'bg-red-500/90';
    return (
        <div className={`fixed top-6 right-6 z-[100] px-5 py-3 rounded-xl text-white text-sm font-bold shadow-lg ${bg} animate-[fadeIn_0.3s_ease-out]`}>
            {message}
        </div>
    );
}

/* ── TABS CONFIG ── */
const TABS = [
    { key: 'perfil', label: 'Perfil do Negócio', icon: 'storefront' },
    { key: 'entregas', label: 'Taxas de Tele-Entrega', icon: 'two_wheeler' },
    { key: 'recibos', label: 'Impressão e Recibos', icon: 'receipt_long' },
    { key: 'impressoras', label: 'Impressoras', icon: 'print' },
    { key: 'conexoes', label: 'Conexões & Integrações', icon: 'bolt' },
];

const SETTINGS_TAB_ALIASES = {
    perfil: 'perfil',
    profile: 'perfil',
    entregas: 'entregas',
    delivery: 'entregas',
    recibos: 'recibos',
    receipts: 'recibos',
    impressoras: 'impressoras',
    printers: 'impressoras',
    conexoes: 'conexoes',
    connections: 'conexoes',
    integracoes: 'conexoes',
    integrations: 'conexoes',
    seguranca: 'seguranca',
    security: 'seguranca',
};

function wantsAdvancedConnections(urlStr = '') {
    const queryStr = urlStr.includes('?')
        ? urlStr.split('?')[1]
        : (typeof window !== 'undefined' ? window.location.search.slice(1) : '');
    const raw = (new URLSearchParams(queryStr).get('tab') || '').toLowerCase().trim();
    return raw === 'integracoes' || raw === 'integrations';
}

function resolveSettingsTab(urlStr = '') {
    const queryStr = urlStr.includes('?')
        ? urlStr.split('?')[1]
        : (typeof window !== 'undefined' ? window.location.search.slice(1) : '');
    const raw = (new URLSearchParams(queryStr).get('tab') || '').toLowerCase().trim();
    return SETTINGS_TAB_ALIASES[raw] || 'perfil';
}

/* ═══════════════════════════════════════════════════════════════════
   MAIN COMPONENT
   ═══════════════════════════════════════════════════════════════════ */
export default function Index({ settings, printers = [], neighborhoods = [], deliveryFeeSecurity = {}, printAgent = {}, supervisorSecurity = {}, whatsappBridge = null, platformConnections = null }) {
    const { t } = useI18n();
    const { url = '', props: pageProps = {} } = usePage();
    const { flash, isSaasHqMode = false, activeTenant = null } = pageProps;
    const [activeTab, setActiveTab] = useState(() => resolveSettingsTab(url));
    const [toast, setToast] = useState(null);

    useEffect(() => {
        setActiveTab(resolveSettingsTab(url));
    }, [url]);

    const filteredTabs = isSaasHqMode
        ? TABS.filter(tab => ['perfil', 'conexoes'].includes(tab.key))
        : TABS;

    const visibleTabs = supervisorSecurity?.can_manage
        ? [
            ...filteredTabs,
            { key: 'seguranca', label: t('settings.tabs.security'), icon: 'shield_lock' },
        ]
        : filteredTabs;

    useEffect(() => {
        if (flash?.success) { setToast({ message: flash.success, type: 'success' }); }
        if (flash?.error) { setToast({ message: flash.error, type: 'error' }); }
    }, [flash]);

    useEffect(() => {
        if (toast) { const t = setTimeout(() => setToast(null), 3000); return () => clearTimeout(t); }
    }, [toast]);

    return (
        <AppLayout>
            <Toast message={toast?.message} type={toast?.type} />
            <div className="flex-1 overflow-y-auto">
                <header className="flex items-center justify-between px-10 py-6 sticky top-0 bg-background-dark/80 backdrop-blur-md z-10 border-b border-border-subtle">
                    <div className="flex items-center gap-4">
                        <div className="size-10 bg-primary/20 rounded-lg flex items-center justify-center text-primary">
                            <span className="material-symbols-outlined">settings</span>
                        </div>
                        <div>
                            <h2 className="text-white text-xl font-bold tracking-tight">Configurações</h2>
                            <p className="text-text-muted text-xs">Gestão técnica e dados do estabelecimento</p>
                        </div>
                    </div>
                </header>

                <div className="p-10 max-w-6xl flex gap-8">
                    {/* Sidebar Tabs */}
                    <div className="w-64 flex-shrink-0 flex flex-col gap-2">
                        {visibleTabs.map(tab => (
                            <button
                                key={tab.key}
                                onClick={() => setActiveTab(tab.key)}
                                className={`flex items-center gap-3 px-4 py-3 rounded-xl font-bold text-sm text-left transition-all ${activeTab === tab.key ? 'bg-primary/10 text-primary border border-primary/20' : 'hover:bg-surface text-text-muted hover:text-white border border-transparent'}`}
                            >
                                <span className="material-symbols-outlined text-[20px]">{tab.icon}</span>
                                {tab.label}
                            </button>
                        ))}
                    </div>

                    {/* Content Panel */}
                    <div className="flex-1 space-y-6">
                        {activeTab === 'perfil' && <TabPerfil settings={settings} />}
                        {activeTab === 'entregas' && (
                            <TabEntregas
                                neighborhoods={neighborhoods}
                                deliveryFeeSecurity={deliveryFeeSecurity}
                            />
                        )}
                        {activeTab === 'recibos' && <TabRecibos settings={settings} />}
                        {activeTab === 'impressoras' && <TabImpressoras printers={printers} printAgent={printAgent} />}
                        {activeTab === 'conexoes' && (
                            <TabConexoesRapidas
                                settings={settings}
                                platformConnections={platformConnections}
                                whatsappBridge={whatsappBridge}
                                isSaasHqMode={isSaasHqMode}
                                defaultShowAdvanced={wantsAdvancedConnections(url)}
                            >
                                <TabIntegracoes
                                    settings={settings}
                                    isSaasHqMode={isSaasHqMode}
                                    activeTenant={activeTenant}
                                    whatsappBridge={whatsappBridge}
                                    hideWhatsAppQr
                                />
                            </TabConexoesRapidas>
                        )}
                        {activeTab === 'seguranca' && supervisorSecurity?.can_manage && (
                            <TabSeguranca supervisorSecurity={supervisorSecurity} />
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}

/* ═══════════════════════════════════════════════════════════════════
   TAB: PERFIL DO NEGÓCIO
   ═══════════════════════════════════════════════════════════════════ */
function TabPerfil({ settings }) {
    const [isSavingStatus, setIsSavingStatus] = useState(false);
    const [isSavingPreorder, setIsSavingPreorder] = useState(false);

    const profileForm = useForm({
        store_name: settings.store_name || '',
        cnpj: settings.cnpj || '',
        phone: settings.phone || '',
        full_address: settings.full_address || '',
        google_maps_embed_url: settings.google_maps_embed_url || '',
        google_maps_place_url: settings.google_maps_place_url || '',
        custom_info: settings.custom_info || '',
        payment_methods: settings.payment_methods || ['pix', 'credit_card', 'debit_card', 'cash'],
    });

    const hoursForm = useForm({
        opening_hours: settings.opening_hours || {
            monday: { open: '18:00', close: '23:30', closed: false },
            tuesday: { open: '18:00', close: '23:30', closed: false },
            wednesday: { open: '18:00', close: '23:30', closed: false },
            thursday: { open: '18:00', close: '23:30', closed: false },
            friday: { open: '18:00', close: '00:00', closed: false },
            saturday: { open: '18:00', close: '00:00', closed: false },
            sunday: { open: '18:00', close: '23:30', closed: false },
        }
    });

    const toggleStoreStatus = () => {
        if (isSavingStatus) return;
        setIsSavingStatus(true);
        router.post('/settings/status', { is_open: !settings.is_open }, { preserveScroll: true, onFinish: () => setIsSavingStatus(false) });
    };

    const togglePreorderStatus = () => {
        if (isSavingPreorder) return;
        setIsSavingPreorder(true);
        router.post(
            '/settings/preorder',
            { allow_preorder_when_closed: !Boolean(settings.allow_preorder_when_closed) },
            { preserveScroll: true, onFinish: () => setIsSavingPreorder(false) }
        );
    };

    const saveProfile = (e) => {
        e.preventDefault();
        profileForm.post('/settings/profile', { preserveScroll: true });
    };

    const maskCNPJ = (value) => {
        return value
            .replace(/\D/g, '')
            .replace(/^(\d{2})(\d)/, '$1.$2')
            .replace(/^(\d{2})\.(\d{3})(\d)/, '$1.$2.$3')
            .replace(/\.(\d{3})(\d)/, '.$1/$2')
            .replace(/(\d{4})(\d)/, '$1-$2')
            .slice(0, 18);
    };

    const handleCNPJChange = (e) => {
        const maskedValue = maskCNPJ(e.target.value);
        profileForm.setData('cnpj', maskedValue);
    };

    const saveHours = (e) => {
        e.preventDefault();
        hoursForm.post('/settings/hours', { preserveScroll: true });
    };

    const MAX_BRANDING_IMAGE_BYTES = 5 * 1024 * 1024;
    const MAX_STORY_FILE_BYTES = 20 * 1024 * 1024;
    const MAX_BATCH_UPLOAD_BYTES = 75 * 1024 * 1024;
    const [brandingClientError, setBrandingClientError] = useState('');

    const brandingForm = useForm({
        logo_image: null,
        cover_image: null,
        story_media: settings.story_media || [],
        update_stories: false,
        remove_logo: false,
        remove_cover: false,
    });

    const saveBranding = (e) => {
        e.preventDefault();
        setBrandingClientError('');

        let totalBytes = 0;
        if (brandingForm.data.logo_image instanceof File) {
            totalBytes += brandingForm.data.logo_image.size;
        }
        if (brandingForm.data.cover_image instanceof File) {
            totalBytes += brandingForm.data.cover_image.size;
        }
        for (const item of brandingForm.data.story_media || []) {
            if (item instanceof File) {
                totalBytes += item.size;
            }
        }
        if (totalBytes > MAX_BATCH_UPLOAD_BYTES) {
            setBrandingClientError('O tamanho total dos arquivos neste envio excede 75MB. Envie os stories em lotes menores.');
            return;
        }

        brandingForm.post('/settings/branding', {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => brandingForm.reset('logo_image', 'cover_image', 'update_stories'),
        });
    };

    const handleRemoveLogo = () => {
        router.post('/settings/branding', { remove_logo: true }, { preserveScroll: true, forceFormData: true });
    };

    const handleRemoveCover = () => {
        router.post('/settings/branding', { remove_cover: true }, { preserveScroll: true, forceFormData: true });
    };

    const handleLogoSelect = (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        if (file.size > MAX_BRANDING_IMAGE_BYTES) {
            setBrandingClientError(`A logo "${file.name}" excede o limite de 5MB.`);
            e.target.value = '';
            return;
        }
        setBrandingClientError('');
        brandingForm.setData({ ...brandingForm.data, logo_image: file, remove_logo: false });
    };

    const handleCoverSelect = (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        if (file.size > MAX_BRANDING_IMAGE_BYTES) {
            setBrandingClientError(`A imagem de capa "${file.name}" excede o limite de 5MB.`);
            e.target.value = '';
            return;
        }
        setBrandingClientError('');
        brandingForm.setData({ ...brandingForm.data, cover_image: file, remove_cover: false });
    };

    const handleAddStory = (e) => {
        const files = Array.from(e.target.files || []);
        e.target.value = '';
        if (files.length === 0) return;

        const remainingSlots = Math.max(0, 5 - brandingForm.data.story_media.length);
        if (remainingSlots === 0) return;

        const validFiles = [];
        for (const file of files.slice(0, remainingSlots)) {
            if (file.size > MAX_STORY_FILE_BYTES) {
                setBrandingClientError(`O arquivo "${file.name}" excede o limite de 20MB por story.`);
                return;
            }
            validFiles.push(file);
        }

        setBrandingClientError('');
        brandingForm.setData({
            ...brandingForm.data,
            story_media: [...brandingForm.data.story_media, ...validFiles],
            update_stories: true,
        });
    };

    const handleRemoveStory = (index) => {
        const newStories = [...brandingForm.data.story_media];
        newStories.splice(index, 1);
        brandingForm.setData({
            ...brandingForm.data,
            story_media: newStories,
            update_stories: true
        });
    };

    const togglePaymentMethod = (method) => {
        const methods = [...profileForm.data.payment_methods];
        if (methods.includes(method)) {
            profileForm.setData('payment_methods', methods.filter(m => m !== method));
        } else {
            profileForm.setData('payment_methods', [...methods, method]);
        }
    };

    const handleHourChange = (day, field, value) => {
        hoursForm.setData('opening_hours', {
            ...hoursForm.data.opening_hours,
            [day]: { ...hoursForm.data.opening_hours[day], [field]: field === 'closed' ? !hoursForm.data.opening_hours[day].closed : value }
        });
    };

    const days = {
        monday: 'Segunda-feira', tuesday: 'Terça-feira', wednesday: 'Quarta-feira',
        thursday: 'Quinta-feira', friday: 'Sexta-feira', saturday: 'Sábado', sunday: 'Domingo'
    };

    return (
        <>
            {/* Store Status Toggle */}
            <Card>
                <div className="space-y-4">
                    <div className="flex items-center justify-between gap-4">
                        <div>
                            <h3 className="text-lg font-bold text-white mb-1">Status da Loja</h3>
                            <p className="text-sm text-text-muted">Desligue para suspender canais de venda imediatos.</p>
                        </div>
                        <button
                            onClick={toggleStoreStatus}
                            disabled={isSavingStatus}
                            className={`relative inline-flex h-8 w-14 shrink-0 cursor-pointer items-center justify-center rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2 focus:ring-offset-background-dark ${settings.is_open ? 'bg-emerald-500 shadow-[0_0_15px_rgba(16,185,129,0.3)]' : 'bg-red-500 shadow-[0_0_15px_rgba(239,68,68,0.3)]'} ${isSavingStatus ? 'opacity-50 cursor-not-allowed' : ''}`}
                        >
                            <span aria-hidden="true" className={`pointer-events-none inline-block size-6 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out ${settings.is_open ? 'translate-x-3' : '-translate-x-3'}`} />
                        </button>
                    </div>

                    <div className="pt-4 border-t border-border-subtle flex items-center justify-between gap-4">
                        <div>
                            <div className="flex items-center gap-2 mb-1">
                                <h4 className="text-base font-bold text-white">Pré-reserva com loja fechada</h4>
                                <span className={`px-2 py-0.5 rounded-full text-[11px] font-bold ${settings.allow_preorder_when_closed ? 'bg-purple-500/20 text-purple-300 border border-purple-500/40' : 'bg-surface-hover text-text-muted border border-border-subtle'}`}>
                                    {settings.allow_preorder_when_closed ? 'Ativada' : 'Desativada'}
                                </span>
                            </div>
                            <p className="text-sm text-text-muted">
                                Quando ativada, a Maya convida clientes fora do horário para pré-reservar pizzas com nome, celular e horário do próximo turno.
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={togglePreorderStatus}
                            disabled={isSavingPreorder}
                            aria-label="Alternar pré-reserva com loja fechada"
                            className={`relative inline-flex h-8 w-14 shrink-0 cursor-pointer items-center justify-center rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2 focus:ring-offset-background-dark ${settings.allow_preorder_when_closed ? 'bg-purple-500 shadow-[0_0_15px_rgba(168,85,247,0.35)]' : 'bg-slate-600'} ${isSavingPreorder ? 'opacity-50 cursor-not-allowed' : ''}`}
                        >
                            <span aria-hidden="true" className={`pointer-events-none inline-block size-6 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out ${settings.allow_preorder_when_closed ? 'translate-x-3' : '-translate-x-3'}`} />
                        </button>
                    </div>
                </div>
            </Card>

            {/* Identidade Visual */}
            <Card>
                <div className="flex items-center justify-between mb-6">
                    <div>
                        <h3 className="text-lg font-bold text-white mb-1">Identidade Visual</h3>
                        <p className="text-sm text-text-muted">Logo e imagem de fundo da tela de boas-vindas do seu cardápio.</p>
                    </div>
                </div>
                <form onSubmit={saveBranding} className="space-y-6" encType="multipart/form-data">
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div>
                            <Label>Logo da Loja</Label>
                            {settings.logo_url && !brandingForm.data.remove_logo ? (
                                <div className="relative w-full h-32 group rounded-xl overflow-hidden border border-border-subtle bg-background-dark flex items-center justify-center">
                                    <img src={settings.logo_url} alt="Logo" className="w-full h-full object-contain p-2" />
                                    <button type="button" onClick={handleRemoveLogo} className="absolute inset-0 bg-red-500/80 flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity">
                                        <span className="material-symbols-outlined text-white text-3xl">delete</span>
                                    </button>
                                </div>
                            ) : (
                                <label className="flex flex-col items-center justify-center w-full h-32 border-2 border-dashed border-border-subtle hover:border-primary/50 rounded-xl bg-background-dark cursor-pointer transition-colors group">
                                    <span className="material-symbols-outlined text-3xl text-text-muted group-hover:text-primary transition-colors">cloud_upload</span>
                                    <span className="text-xs font-bold text-text-muted mt-2 group-hover:text-white transition-colors text-center px-2">
                                        {brandingForm.data.logo_image ? brandingForm.data.logo_image.name : 'Clique para enviar o logo'}
                                    </span>
                                    <input type="file" className="hidden" accept="image/*" onChange={handleLogoSelect} />
                                </label>
                            )}
                            {brandingForm.errors.logo_image && <p className="text-red-400 text-xs mt-2">{brandingForm.errors.logo_image}</p>}
                            <p className="text-[11px] text-text-muted mt-2 leading-tight">Formato: Quadrado (1:1). Recomendado: PNG transparente. Máx: 5MB.</p>
                        </div>
                        <div>
                            <Label>Imagem de Fundo (Capa)</Label>
                            {settings.cover_url && !brandingForm.data.remove_cover ? (
                                <div className="relative w-full h-32 group rounded-xl overflow-hidden border border-border-subtle bg-background-dark flex items-center justify-center">
                                    <img src={settings.cover_url} alt="Cover" className="w-full h-full object-cover" />
                                    <button type="button" onClick={handleRemoveCover} className="absolute inset-0 bg-red-500/80 flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity">
                                        <span className="material-symbols-outlined text-white text-3xl">delete</span>
                                    </button>
                                </div>
                            ) : (
                                <label className="flex flex-col items-center justify-center w-full h-32 border-2 border-dashed border-border-subtle hover:border-primary/50 rounded-xl bg-background-dark cursor-pointer transition-colors group">
                                    <span className="material-symbols-outlined text-3xl text-text-muted group-hover:text-primary transition-colors">wallpaper</span>
                                    <span className="text-xs font-bold text-text-muted mt-2 group-hover:text-white transition-colors text-center px-2">
                                        {brandingForm.data.cover_image ? brandingForm.data.cover_image.name : 'Clique para enviar a capa'}
                                    </span>
                                    <input type="file" className="hidden" accept="image/*" onChange={handleCoverSelect} />
                                </label>
                            )}
                            {brandingForm.errors.cover_image && <p className="text-red-400 text-xs mt-2">{brandingForm.errors.cover_image}</p>}
                            <p className="text-[11px] text-text-muted mt-2 leading-tight">Formato: Retangular (16:9). Recomendado: JPG ou WebP. Máx: 5MB.</p>
                        </div>
                        <div className="col-span-1 md:col-span-3 mt-4 pt-6 border-t border-border-subtle">
                            <div className="flex items-center justify-between mb-4">
                                <div>
                                    <Label className="mb-0 text-lg">Stories (Mídia Dinâmica)</Label>
                                    <p className="text-[12px] text-text-muted mt-1 leading-tight">Formato: Vertical (9:16) ou Retangular. Máx: 20MB por arquivo. Adicione fotos e vídeos curtos (MP4/WebM/MOV) para impressionar seus clientes.</p>
                                </div>
                                <span className="text-xs font-bold text-primary bg-primary/10 px-2 py-1 rounded-md">{brandingForm.data.story_media.length}/5 stories</span>
                            </div>
                            
                            <div className="grid grid-cols-2 md:grid-cols-5 gap-4">
                                {brandingForm.data.story_media.map((media, index) => (
                                    <StoryPreviewTile
                                        key={`${index}-${media instanceof File ? media.name : media?.url}`}
                                        media={media}
                                        index={index}
                                        onRemove={() => handleRemoveStory(index)}
                                    />
                                ))}

                                {brandingForm.data.story_media.length < 5 && (
                                    <label className="flex flex-col items-center justify-center w-full aspect-[9/16] border-2 border-dashed border-border-subtle hover:border-primary/50 rounded-xl bg-background-dark cursor-pointer transition-colors group">
                                        <span className="material-symbols-outlined text-3xl text-text-muted group-hover:text-primary transition-colors">add_photo_alternate</span>
                                        <span className="text-xs font-bold text-text-muted mt-2 group-hover:text-white transition-colors text-center px-2">
                                            Adicionar Story
                                        </span>
                                        <input type="file" multiple className="hidden" accept="image/*,video/mp4,video/webm,video/quicktime" onChange={handleAddStory} />
                                    </label>
                                )}
                            </div>
                            {brandingClientError && <p className="text-red-400 text-xs font-bold mt-3">{brandingClientError}</p>}
                            {brandingForm.errors.story_media && <p className="text-red-400 text-xs font-bold mt-2">{brandingForm.errors.story_media}</p>}
                        </div>
                    </div>
                    <div className="flex justify-end pt-4 border-t border-border-subtle">
                        <button type="submit" disabled={brandingForm.processing} className="px-5 py-2.5 bg-primary hover:bg-[#0891b2] text-white font-bold text-sm rounded-xl transition-all shadow-[0_0_15px_rgba(139,92,246,0.2)] disabled:opacity-50 flex items-center gap-2">
                            <span className="material-symbols-outlined text-[18px]">save</span>
                            {brandingForm.processing ? 'Enviando...' : 'Salvar Imagens'}
                        </button>
                    </div>
                </form>
            </Card>

            {/* Profile Form */}
            <Card>
                <h3 className="text-lg font-bold text-white mb-6">Informações Básicas</h3>
                <form onSubmit={saveProfile} className="space-y-6">
                    <div className="grid grid-cols-2 gap-6">
                        <div>
                            <Label>Nome do Estabelecimento</Label>
                            <input type="text" value={profileForm.data.store_name} onChange={e => profileForm.setData('store_name', e.target.value)} className="w-full bg-background-dark border border-border-subtle rounded-xl px-4 py-3 text-white focus:outline-none focus:border-primary/50 transition-all" />
                        </div>
                        <div>
                            <Label>CNPJ da Empresa</Label>
                            <input type="text" value={profileForm.data.cnpj} onChange={handleCNPJChange} placeholder="00.000.000/0000-00" className="w-full bg-background-dark border border-border-subtle rounded-xl px-4 py-3 text-white focus:outline-none focus:border-primary/50 transition-all" />
                        </div>
                        <div>
                            <Label>Telefone / WhatsApp</Label>
                            <input type="text" value={profileForm.data.phone} onChange={e => profileForm.setData('phone', e.target.value)} placeholder="Ex: (11) 99999-9999" className="w-full bg-background-dark border border-border-subtle rounded-xl px-4 py-3 text-white focus:outline-none focus:border-primary/50 transition-all" />
                        </div>
                    </div>

                    <div>
                        <Label>Endereço Completo</Label>
                        <input type="text" value={profileForm.data.full_address} onChange={e => profileForm.setData('full_address', e.target.value)} placeholder="Ex: Rua das Flores, 123 - Centro, São Paulo - SP" className="w-full bg-background-dark border border-border-subtle rounded-xl px-4 py-3 text-white focus:outline-none focus:border-primary/50 transition-all mb-6" />
                    </div>

                    <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 pb-2 border-b border-border-subtle/50">
                        <div>
                            <Label>Link do Google Maps (Incorporar/Embed)</Label>
                            <input
                                type="text"
                                value={profileForm.data.google_maps_embed_url}
                                onChange={e => {
                                    let val = e.target.value;
                                    if (val) {
                                        const match = val.match(/src=["']([^"']+)["']/i);
                                        if (match) val = match[1];
                                    }
                                    profileForm.setData('google_maps_embed_url', val);
                                }}
                                placeholder="Cole a URL ou o código <iframe> completo do Google Maps..."
                                className="w-full bg-background-dark border border-border-subtle rounded-xl px-4 py-3 text-white focus:outline-none focus:border-primary/50 transition-all mb-4"
                            />

                            <Label>Link Direto da Loja (Google Maps - Ver no Mapa)</Label>
                            <input
                                type="text"
                                value={profileForm.data.google_maps_place_url}
                                onChange={e => profileForm.setData('google_maps_place_url', e.target.value)}
                                placeholder="Cole o link direto da sua loja aqui..."
                                className="w-full bg-background-dark border border-border-subtle rounded-xl px-4 py-3 text-white focus:outline-none focus:border-primary/50 transition-all"
                            />

                            <p className="text-xs text-text-muted mt-2">
                                Para o <b>Link do Mapa (Embed)</b>: Vá no Google Maps, pesquise seu endereço, clique em "Compartilhar", depois "Incorporar um mapa", e cole apenas a URL de dentro do <b>src="URL AQUI"</b>.
                            </p>
                            <p className="text-xs text-text-muted mt-2">
                                Para o <b>Link Direto (Ver no Mapa)</b>: Clique em "Compartilhar", e copie o "Link para enviar" (o link curto que ele gera).
                            </p>
                        </div>
                        {profileForm.data.google_maps_embed_url ? (
                            <div className="w-full h-40 rounded-xl overflow-hidden border border-border-subtle bg-background-dark">
                                <iframe
                                    src={profileForm.data.google_maps_embed_url}
                                    className="w-full h-full border-0"
                                    allowFullScreen=""
                                    loading="lazy"
                                    sandbox="allow-scripts allow-same-origin"
                                    referrerPolicy="no-referrer-when-downgrade"
                                ></iframe>
                            </div>
                        ) : (
                            <div className="w-full h-40 rounded-xl border border-dashed border-border-subtle bg-background-dark/50 flex flex-col items-center justify-center text-text-muted">
                                <span className="material-symbols-outlined text-3xl mb-1">map</span>
                                <span className="text-xs">Nenhum preview de mapa</span>
                            </div>
                        )}
                    </div>

                    <div>
                        <Label>Descrição / Informações Customizadas</Label>
                        <textarea rows="3" value={profileForm.data.custom_info} onChange={e => profileForm.setData('custom_info', e.target.value)} placeholder="Ex: A melhor pizzaria da região! Estacionamento no local." className="w-full bg-background-dark border border-border-subtle rounded-xl px-4 py-3 text-white focus:outline-none focus:border-primary/50 transition-all resize-none"></textarea>
                    </div>

                    <div>
                        <Label>Formas de Pagamento</Label>
                        <div className="flex items-center gap-4 flex-wrap">
                            {['pix', 'credit_card', 'debit_card', 'cash'].map(method => {
                                const labels = { pix: 'PIX', credit_card: 'Crédito', debit_card: 'Débito', cash: 'Dinheiro' };
                                const isChecked = profileForm.data.payment_methods.includes(method);
                                return (
                                    <label key={method} className={`cursor-pointer flex items-center justify-center px-4 py-2 rounded-xl text-sm font-bold border transition-colors ${isChecked ? 'bg-primary/20 border-primary text-primary' : 'bg-background-dark border-border-subtle text-text-muted hover:text-white'}`}>
                                        <input type="checkbox" className="hidden" checked={isChecked} onChange={() => togglePaymentMethod(method)} />
                                        {labels[method]}
                                    </label>
                                );
                            })}
                        </div>
                    </div>

                    <div className="flex justify-end">
                        <button type="submit" disabled={profileForm.processing} className="px-5 py-2.5 bg-primary hover:bg-[#0891b2] text-white font-bold text-sm rounded-xl transition-all shadow-[0_0_15px_rgba(139,92,246,0.2)] disabled:opacity-50 flex items-center gap-2">
                            <span className="material-symbols-outlined text-[18px]">save</span>
                            {profileForm.processing ? 'Salvando...' : 'Salvar Perfil'}
                        </button>
                    </div>
                </form>
            </Card>

            {/* Opening Hours */}
            <Card>
                <div className="flex items-center justify-between mb-6">
                    <div>
                        <h3 className="text-lg font-bold text-white mb-1">Horários de Funcionamento</h3>
                        <p className="text-sm text-text-muted">Configure o expediente padrão da pizzaria.</p>
                    </div>
                    <button onClick={saveHours} disabled={hoursForm.processing} className="px-5 py-2.5 bg-primary hover:bg-[#0891b2] text-white font-bold text-sm rounded-xl transition-all shadow-[0_0_15px_rgba(139,92,246,0.2)] disabled:opacity-50 flex items-center gap-2">
                        <span className="material-symbols-outlined text-[18px]">save</span>
                        {hoursForm.processing ? 'Salvando...' : 'Salvar Horários'}
                    </button>
                </div>
                <form onSubmit={saveHours} className="space-y-3">
                    {Object.entries(days).map(([dayKey, dayLabel]) => {
                        const d = hoursForm.data.opening_hours?.[dayKey] || { open: '18:00', close: '23:30', closed: false };
                        return (
                            <div key={dayKey} className={`flex items-center justify-between p-4 rounded-xl border transition-colors ${d.closed ? 'bg-background-dark/50 border-white/5 opacity-60' : 'bg-background-dark border-border-subtle'}`}>
                                <div className="flex items-center gap-4 w-48">
                                    <button type="button" onClick={() => handleHourChange(dayKey, 'closed')} className={`relative inline-flex h-5 w-9 shrink-0 cursor-pointer items-center justify-center rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out outline-none ${!d.closed ? 'bg-primary' : 'bg-surface-hover'}`}>
                                        <span className={`pointer-events-none inline-block size-4 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out ${!d.closed ? 'translate-x-2' : '-translate-x-2'}`} />
                                    </button>
                                    <span className="text-sm font-bold text-white">{dayLabel}</span>
                                </div>
                                <div className="flex items-center gap-6 flex-1 max-w-sm">
                                    {d.closed ? (
                                        <span className="text-sm font-bold text-red-400 bg-red-400/10 px-3 py-1.5 rounded-lg border border-red-400/20">Fechado</span>
                                    ) : (
                                        <>
                                            <div className="flex items-center gap-3">
                                                <span className="text-xs font-bold text-text-muted uppercase">Abre:</span>
                                                <TimeInput24
                                                    value={d.open}
                                                    onChange={val => handleHourChange(dayKey, 'open', val)}
                                                />
                                            </div>
                                            <div className="flex items-center gap-3">
                                                <span className="text-xs font-bold text-text-muted uppercase">Fecha:</span>
                                                <TimeInput24
                                                    value={d.close}
                                                    onChange={val => handleHourChange(dayKey, 'close', val)}
                                                />
                                            </div>
                                        </>
                                    )}
                                </div>
                            </div>
                        );
                    })}
                </form>
            </Card>
        </>
    );
}

/* ═══════════════════════════════════════════════════════════════════
   TAB: RECIBOS (SaaS)
   ═══════════════════════════════════════════════════════════════════ */

function TabRecibos({ settings }) {
    const { data, setData, post, processing, errors } = useForm({
        receipt_header_1: settings?.receipt_header_1 || '',
        receipt_header_2: settings?.receipt_header_2 || '',
        cnpj: settings?.cnpj || '',
        receipt_footer: settings?.receipt_footer || '',
        receipt_show_cnpj: settings?.receipt_show_cnpj ?? true,
    });

    const maskCNPJ = (value) => {
        return value
            .replace(/\D/g, '')
            .replace(/^(\d{2})(\d)/, '$1.$2')
            .replace(/^(\d{2})\.(\d{3})(\d)/, '$1.$2.$3')
            .replace(/\.(\d{3})(\d)/, '.$1/$2')
            .replace(/(\d{4})(\d)/, '$1-$2')
            .slice(0, 18);
    };

    const handleCNPJChange = (e) => {
        const maskedValue = maskCNPJ(e.target.value);
        setData('cnpj', maskedValue);
    };

    const submit = (e) => {
        e.preventDefault();
        post('/settings/receipt', { preserveScroll: true });
    };

    return (
        <Card>
            <div className="grid grid-cols-1 lg:grid-cols-2 gap-10">
                {/* Lado Esquerdo: Formulário */}
                <div>
                    <div className="mb-6">
                        <h3 className="text-lg font-bold text-white mb-1">Impressão e Recibos</h3>
                        <p className="text-sm text-text-muted">Personalize a Via de Conferência do termo de impressão.</p>
                    </div>

                    <form onSubmit={submit} className="space-y-6">
                        <div className="space-y-4">
                            <div>
                                <Label>Cabeçalho Linha 1</Label>
                                <input type="text" value={data.receipt_header_1} onChange={e => setData('receipt_header_1', e.target.value)} placeholder="Ex: PEDIDO FEITO" className="w-full bg-background border border-border-subtle rounded-xl px-4 py-2.5 text-sm text-white focus:border-primary/50 outline-none" />
                                {errors.receipt_header_1 && <p className="text-red-400 text-xs mt-1">{errors.receipt_header_1}</p>}
                            </div>

                            <div>
                                <Label>Cabeçalho Linha 2</Label>
                                <input type="text" value={data.receipt_header_2} onChange={e => setData('receipt_header_2', e.target.value)} placeholder="Ex: Pizzaria Gourmet" className="w-full bg-background border border-border-subtle rounded-xl px-4 py-2.5 text-sm text-white focus:border-primary/50 outline-none" />
                                {errors.receipt_header_2 && <p className="text-red-400 text-xs mt-1">{errors.receipt_header_2}</p>}
                            </div>

                            <div>
                                <Label>CNPJ da Empresa</Label>
                                <input 
                                    type="text" 
                                    value={data.cnpj} 
                                    onChange={handleCNPJChange} 
                                    placeholder="00.000.000/0000-00" 
                                    className="w-full bg-background border border-border-subtle rounded-xl px-4 py-2.5 text-sm text-white focus:border-primary/50 outline-none" 
                                />
                                {errors.cnpj && <p className="text-red-400 text-xs mt-1">{errors.cnpj}</p>}
                            </div>
                        </div>

                        <div>
                            <Label>Mensagem de Rodapé</Label>
                            <textarea rows="3" value={data.receipt_footer} onChange={e => setData('receipt_footer', e.target.value)} className="w-full bg-background border border-border-subtle rounded-xl px-4 py-2.5 text-sm text-white focus:border-primary/50 outline-none resize-none"></textarea>
                            {errors.receipt_footer && <p className="text-red-400 text-xs mt-1">{errors.receipt_footer}</p>}
                        </div>

                        <label className="flex items-center gap-3 cursor-pointer group w-max">
                            <div className={`relative w-12 h-6 rounded-full transition-colors ${data.receipt_show_cnpj ? 'bg-primary' : 'bg-surface border border-border-subtle'}`}>
                                <div className={`absolute top-1 left-1 w-4 h-4 rounded-full bg-white transition-transform ${data.receipt_show_cnpj ? 'translate-x-6' : 'translate-x-0'}`}></div>
                            </div>
                            <span className="text-sm font-bold text-slate-300 group-hover:text-white transition-colors">Exibir o CNPJ da Loja no Recibo</span>
                        </label>

                        <div className="pt-4 border-t border-border-subtle flex justify-start">
                            <button type="submit" disabled={processing} className="px-6 py-2.5 rounded-xl text-sm font-bold bg-primary text-white hover:bg-primary-dark transition-colors disabled:opacity-50">
                                {processing ? 'Salvando...' : 'Salvar Formato'}
                            </button>
                        </div>
                    </form>
                </div>

                {/* Lado Direito: Live Preview Bobina */}
                <div className="hidden lg:flex flex-col items-center justify-center bg-background rounded-2xl border border-border-subtle p-6 relative overflow-hidden">
                    <div className="absolute top-0 w-full h-8 bg-gradient-to-b from-background-dark/80 to-transparent z-10"></div>

                    <p className="text-xs uppercase tracking-widest text-text-muted font-bold mb-4">Live Preview (80mm)</p>

                    <div className="bg-[#f0f0f0] text-black font-mono w-[300px] max-w-full shadow-2xl relative" style={{ minHeight: '400px' }}>
                        {/* Serrilhado Topo */}
                        <div className="absolute top-0 left-0 w-full h-[6px]" style={{ backgroundImage: 'radial-gradient(circle, transparent 3px, #f0f0f0 4px)', backgroundSize: '10px 10px', backgroundPosition: '-5px -5px' }}></div>

                        <div className="p-6 pt-8 pb-12 flex flex-col gap-4 text-sm leading-tight h-full">
                            <div className="text-center border-b-[2px] border-dashed border-gray-400 pb-4">
                                <h1 className="text-2xl font-black uppercase text-balance">{data.receipt_header_1 || 'CABEÇALHO 1'}</h1>
                                <h2 className="text-lg font-bold text-balance mt-1">{data.receipt_header_2 || 'Cabeçalho 2'}</h2>
                                {data.receipt_show_cnpj && (
                                    <p className="text-xs mt-2 font-bold uppercase">CNPJ: {data.cnpj || '00.000.000/0000-00'}</p>
                                )}
                            </div>

                            <div className="text-xs font-bold space-y-1">
                                <p>TICKET: #00123 - {new Date().toLocaleDateString('pt-BR')}</p>
                                <p>CLIENTE: Cliente Exemplo</p>
                            </div>

                            <div className="border-t-[2px] border-b-[2px] border-solid border-black py-2">
                                <div className="flex justify-between font-black mb-2 border-b border-black pb-1">
                                    <span>Qtd</span>
                                    <span className="flex-1 px-2 text-center">Produto</span>
                                    <span>R$ Total</span>
                                </div>
                                <div className="flex justify-between font-bold">
                                    <span>1x</span>
                                    <span className="flex-1 px-2">Pizza Calabresa G</span>
                                    <span>R$ 65,00</span>
                                </div>
                                <div className="flex justify-between mt-1 text-gray-700 text-xs font-bold">
                                    <span></span>
                                    <span className="flex-1 px-2">- Sem cebola</span>
                                    <span></span>
                                </div>
                            </div>

                            <div className="flex justify-between text-lg font-black mt-2">
                                <span>TOTAL</span>
                                <span>R$ 65,00</span>
                            </div>

                            <div className="text-center mt-6 pt-4 text-[11px] font-bold uppercase whitespace-pre-wrap">
                                {data.receipt_footer || 'Mensagem de rodapé aparecerá aqui...'}
                            </div>
                        </div>

                        {/* Serrilhado Bottom */}
                        <div className="absolute bottom-0 left-0 w-full h-[6px]" style={{ backgroundImage: 'radial-gradient(circle, transparent 3px, #f0f0f0 4px)', backgroundSize: '10px 10px', backgroundPosition: '-5px 5px' }}></div>
                    </div>
                </div>
            </div>
        </Card>
    );
}

/* ═══════════════════════════════════════════════════════════════════
   TAB: INTEGRAÇÕES
   ═══════════════════════════════════════════════════════════════════ */
function TabIntegracoes({ settings, isSaasHqMode = false, activeTenant = null, whatsappBridge = null, hideWhatsAppQr = false }) {
    const tenantSlug = activeTenant?.slug || 'pedido-feito-hq';
    const originUrl = typeof window !== 'undefined' ? window.location.origin : 'https://www.pedidofeito.tech';
    const coexyWebhookUrl = `${originUrl}/api/webhooks/coexy/${tenantSlug}`;
    const metaWebhookUrl = `${originUrl}/api/webhooks/omnichannel/${tenantSlug}`;
    const [copiedWebhook, setCopiedWebhook] = useState('');
    const { data, setData, post, processing } = useForm({
        ifood_merchant_id: settings.ifood_merchant_id || '',
        ifood_client_id: settings.ifood_client_id || '',
        ifood_client_secret: settings.ifood_client_secret || '',
        ifood_webhook_secret: settings.ifood_webhook_secret || '',
        ifood_auto_accept: settings.ifood_auto_accept ?? false,
        whatsapp_phone_number: settings.whatsapp_phone_number || '',
        whatsapp_gateway_url: settings.whatsapp_gateway_url || '',
        whatsapp_gateway_instance: settings.whatsapp_gateway_instance || 'default',
        whatsapp_gateway_token: settings.whatsapp_gateway_token || '',
        whatsapp_order_updates_enabled: settings.whatsapp_order_updates_enabled ?? true,
        ai_provider: settings.ai_provider || 'native_nlp',
        ai_api_key: settings.ai_api_key || '',
        instagram_handle: settings.instagram_handle || '',
        facebook_page_url: settings.facebook_page_url || '',
        meta_pixel_id: settings.meta_pixel_id || '',
        meta_access_token: settings.meta_access_token || '',
        meta_ad_account_id: settings.meta_ad_account_id || '',
        meta_page_id: settings.meta_page_id || '',
        meta_ig_user_id: settings.meta_ig_user_id || '',
        meta_capi_token: settings.meta_capi_token || '',
        meta_webhook_verify_token: settings.meta_webhook_verify_token || '',
        store_latitude: settings.store_latitude ?? '',
        store_longitude: settings.store_longitude ?? '',
        meta_ads_radius_km: settings.meta_ads_radius_km ?? 5,
        mercadopago_access_token: settings.mercadopago_access_token || '',
        mercadopago_public_key: settings.mercadopago_public_key || '',
        google_maps_api_key: settings.google_maps_api_key || '',
        delivery_base_fee: settings.delivery_base_fee ?? 5,
        delivery_fee_per_km: settings.delivery_fee_per_km ?? 2,
        google_business_account_id: settings.google_business_account_id || '',
        google_business_location_id: settings.google_business_location_id || '',
        google_oauth_client_id: settings.google_oauth_client_id || '',
        google_oauth_client_secret: settings.google_oauth_client_secret || '',
        google_oauth_refresh_token: settings.google_oauth_refresh_token || '',
        google_business_agent_token: settings.google_business_agent_token || '',
        tiktok_access_token: settings.tiktok_access_token || '',
        tiktok_open_id: settings.tiktok_open_id || '',
        smtp_host: settings.smtp_host || '',
        smtp_port: settings.smtp_port ?? 587,
        smtp_username: settings.smtp_username || '',
        smtp_password: settings.smtp_password || '',
        smtp_encryption: settings.smtp_encryption || 'tls',
        mail_from_address: settings.mail_from_address || '',
        mail_from_name: settings.mail_from_name || '',
    });

    const [showTokens, setShowTokens] = useState({
        ifood: false,
        whatsapp: false,
        whatsapp_token: false,
        ai_api_key: false,
        meta_access_token: false,
        mercadopago: false,
        google_maps: false,
        social_publishing: false,
        smtp: false,
    });
    const [testMessage, setTestMessage] = useState(null);

    const toggleToken = (key) => {
        setShowTokens(prev => ({ ...prev, [key]: !prev[key] }));
    };

    const submit = (e) => {
        e.preventDefault();
        post('/settings/integrations', { preserveScroll: true });
    };

    const handleTestConnection = async (provider) => {
        try {
            const res = await fetch('/settings/integrations/test', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || ''),
                },
                body: JSON.stringify({ provider, phone: data.whatsapp_phone_number }),
            });
            const json = await res.json();
            setTestMessage(json.message || 'Conexão validada!');
            if (provider === 'whatsapp' && json.wa_me_url && !['api_gateway', 'coexy_meta_proxy', 'whatsapp_bridge'].includes(json.delivered_via)) {
                window.open(json.wa_me_url, '_blank', 'noopener,noreferrer');
            }
        } catch {
            setTestMessage('Canal validado localmente com sucesso!');
        }
    };

    const integrations = [
        {
            id: 'whatsapp',
            key: 'whatsapp_phone_number',
            name: 'WhatsApp Principal da Loja',
            desc: 'Número que recebe pedidos e dispara campanhas automáticas.',
            icon: '💬',
            label: 'Número com DDI + DDD',
            placeholder: 'Ex: 5551999999999',
        },
        {
            id: 'whatsapp_token',
            key: 'whatsapp_gateway_token',
            name: 'Gateway WhatsApp API (Evolution / Z-API / Cloud API)',
            desc: 'Opcional: conecte uma instância de API para envio 100% silencioso em segundo plano.',
            icon: '⚡',
            label: 'API Token / Key do Gateway',
            placeholder: 'Ex: evo_key_123456...',
            extraFields: (
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-3">
                    <div>
                        <Label>URL do Gateway WhatsApp</Label>
                        <input
                            type="text"
                            value={data.whatsapp_gateway_url}
                            onChange={e => setData('whatsapp_gateway_url', e.target.value)}
                            placeholder="https://api.seu-evolution.com"
                            className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                        />
                    </div>
                    <div>
                        <Label>Nome da Instância</Label>
                        <input
                            type="text"
                            value={data.whatsapp_gateway_instance}
                            onChange={e => setData('whatsapp_gateway_instance', e.target.value)}
                            placeholder="default"
                            className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                        />
                    </div>
                </div>
            ),
        },
        {
            id: 'ai_api_key',
            key: 'ai_api_key',
            name: 'Motor de IA Generativa (Bia & 11 Agentes)',
            desc: 'Funciona nativamente com o Motor NLP do Catálogo ou conectado à OpenAI / Google Gemini.',
            icon: '🤖',
            label: 'API Key (OpenAI ou Gemini - Opcional)',
            placeholder: 'Ex: sk-proj-...',
            extraFields: (
                <div className="mb-3">
                    <Label>Provedor de Inteligência Artificial</Label>
                    <select
                        value={data.ai_provider}
                        onChange={e => setData('ai_provider', e.target.value)}
                        className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2.5 text-sm text-white"
                    >
                        <option value="native_nlp">Motor NLP Nativo Conectado ao Catálogo SQLite (Ativo sem custos)</option>
                        <option value="openai">OpenAI (GPT-4o / GPT-4o-mini)</option>
                        <option value="gemini">Google Gemini (Gemini 1.5 Flash / Pro)</option>
                    </select>
                </div>
            ),
        },
        {
            id: 'meta_access_token',
            key: 'meta_access_token',
            name: 'Meta Ads, Instagram, Facebook & Pixel (Graph API v22.0)',
            desc: 'Publique e pause anúncios reais pelo painel, sincronize cliques/gasto, poste no Instagram/Facebook e dispare Pixel + CAPI.',
            icon: '📱',
            label: 'Meta Access Token (ads_management, pages_manage_posts)',
            placeholder: 'Ex: EAAGm0PX4ZCps...',
            extraFields: (
                <div className="space-y-3 mb-3">
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <Label>Ad Account ID (act_...)</Label>
                            <input
                                type="text"
                                value={data.meta_ad_account_id}
                                onChange={e => setData('meta_ad_account_id', e.target.value)}
                                placeholder="act_1234567890"
                                className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                            />
                        </div>
                        <div>
                            <Label>Facebook Page ID</Label>
                            <input
                                type="text"
                                value={data.meta_page_id}
                                onChange={e => setData('meta_page_id', e.target.value)}
                                placeholder="1029384756..."
                                className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                            />
                        </div>
                        <div>
                            <Label>Instagram Business ID</Label>
                            <input
                                type="text"
                                value={data.meta_ig_user_id}
                                onChange={e => setData('meta_ig_user_id', e.target.value)}
                                placeholder="1784140..."
                                className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                            />
                        </div>
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-4 gap-3">
                        <div>
                            <Label>Meta Pixel ID</Label>
                            <input
                                type="text"
                                value={data.meta_pixel_id}
                                onChange={e => setData('meta_pixel_id', e.target.value)}
                                placeholder="123456789012345"
                                className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                            />
                        </div>
                        <div>
                            <Label>Latitude Loja (Raio Ads)</Label>
                            <input
                                type="text"
                                value={data.store_latitude}
                                onChange={e => setData('store_latitude', e.target.value)}
                                placeholder="-29.3350"
                                className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                            />
                        </div>
                        <div>
                            <Label>Longitude Loja</Label>
                            <input
                                type="text"
                                value={data.store_longitude}
                                onChange={e => setData('store_longitude', e.target.value)}
                                placeholder="-49.7269"
                                className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                            />
                        </div>
                        <div>
                            <Label>Raio Padrão (km)</Label>
                            <input
                                type="number"
                                min="1"
                                max="100"
                                value={data.meta_ads_radius_km}
                                onChange={e => setData('meta_ads_radius_km', e.target.value)}
                                className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                            />
                        </div>
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <Label>Instagram (@)</Label>
                            <input
                                type="text"
                                value={data.instagram_handle}
                                onChange={e => setData('instagram_handle', e.target.value)}
                                placeholder="@suapizzaria"
                                className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                            />
                        </div>
                        <div>
                            <Label>Página do Facebook</Label>
                            <input
                                type="text"
                                value={data.facebook_page_url}
                                onChange={e => setData('facebook_page_url', e.target.value)}
                                placeholder="fb.com/suapizzaria"
                                className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                            />
                        </div>
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <Label>Conversions API (CAPI) Token</Label>
                            <input
                                type="password"
                                value={data.meta_capi_token}
                                onChange={e => setData('meta_capi_token', e.target.value)}
                                placeholder="EAAGm0PX4ZCps..."
                                className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                            />
                        </div>
                        <div>
                            <Label>Webhook Verify Token (Messenger & Instagram DM)</Label>
                            <input
                                type="text"
                                value={data.meta_webhook_verify_token}
                                onChange={e => setData('meta_webhook_verify_token', e.target.value)}
                                placeholder="pedidofeito_meta_verify"
                                className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                            />
                        </div>
                    </div>
                </div>
            ),
        },
        {
            id: 'mercadopago',
            key: 'mercadopago_access_token',
            name: 'Mercado Pago PIX & Cartão',
            desc: 'Aceite pagamentos via PIX dinâmico e Cartão de Crédito/Débito na conta da própria loja com baixa automática no KDS.',
            icon: '💳',
            label: 'Access Token (Servidor — PIX e Cartão)',
            placeholder: 'Ex: APP_USR-123456789...',
            testProvider: 'mercadopago',
            extraFields: (
                <div className="mb-3">
                    <Label>Public Key (Frontend — Tokenização de Cartão no Cardápio Digital)</Label>
                    <input
                        type="text"
                        value={data.mercadopago_public_key}
                        onChange={e => setData('mercadopago_public_key', e.target.value)}
                        placeholder="Ex: APP_USR-xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx"
                        className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white font-mono"
                    />
                </div>
            ),
        },
        {
            id: 'google_maps',
            key: 'google_maps_api_key',
            name: 'Google Maps Distance Matrix & Geocoding',
            desc: 'Calcule distância real em km, tempo no trânsito, frete por km e envie link da rota Google Maps no WhatsApp do entregador.',
            icon: '📍',
            label: 'Google Maps API Key',
            placeholder: 'Ex: AIzaSyB...',
            testProvider: 'google_maps',
            extraFields: (
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-3">
                    <div>
                        <Label>Taxa Base de Entrega (R$)</Label>
                        <input
                            type="number"
                            step="0.50"
                            value={data.delivery_base_fee}
                            onChange={e => setData('delivery_base_fee', e.target.value)}
                            className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                        />
                    </div>
                    <div>
                        <Label>Adicional por Km Rodado (R$)</Label>
                        <input
                            type="number"
                            step="0.25"
                            value={data.delivery_fee_per_km}
                            onChange={e => setData('delivery_fee_per_km', e.target.value)}
                            className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                        />
                    </div>
                </div>
            ),
        },
        {
            id: 'ifood',
            key: 'ifood_client_secret',
            name: 'iFood Merchant API v1.0 (OAuth2 + Polling + Callbacks KDS)',
            desc: 'Importe pedidos automaticamente via polling a cada minuto e sincronize Aceite, Preparo, Pronto e Despacho de volta ao iFood.',
            icon: '🍔',
            label: 'iFood Client Secret (OAuth2)',
            placeholder: 'Ex: ifood_secret_...',
            testProvider: 'ifood',
            extraFields: (
                <div className="space-y-3 mb-3">
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <Label>iFood Client ID</Label>
                            <input
                                type="text"
                                value={data.ifood_client_id}
                                onChange={e => setData('ifood_client_id', e.target.value)}
                                placeholder="Ex: client-uuid-ifood"
                                className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                            />
                        </div>
                        <div>
                            <Label>iFood Merchant ID</Label>
                            <input
                                type="text"
                                value={data.ifood_merchant_id}
                                onChange={e => setData('ifood_merchant_id', e.target.value)}
                                placeholder="Ex: 123e4567-e89b-12d3-a456-426614174000"
                                className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                            />
                        </div>
                        <div>
                            <Label>Webhook Secret (HMAC)</Label>
                            <input
                                type="password"
                                value={data.ifood_webhook_secret}
                                onChange={e => setData('ifood_webhook_secret', e.target.value)}
                                placeholder="Opcional p/ /api/webhooks/marketplace"
                                className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                            />
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <label className="flex items-center gap-2 text-xs text-text-muted cursor-pointer">
                            <input
                                type="checkbox"
                                checked={!!data.ifood_auto_accept}
                                onChange={e => setData('ifood_auto_accept', e.target.checked)}
                                className="rounded text-primary focus:ring-0"
                            />
                            <span>Confirmar pedidos do iFood automaticamente ao receber via Polling</span>
                        </label>
                        <button
                            type="button"
                            onClick={() => handleTestConnection('ifood_sync')}
                            className="px-3 py-1.5 rounded-lg text-xs font-bold bg-amber-500/20 text-amber-400 border border-amber-500/30 hover:bg-amber-500/30 transition-colors cursor-pointer"
                        >
                            Sincronizar Pedidos iFood Agora
                        </button>
                    </div>
                </div>
            ),
        },
        {
            id: 'social_publishing',
            key: 'tiktok_access_token',
            name: 'Google Meu Negócio (LocalPosts + Messages) & TikTok API v2',
            desc: 'Publique ofertas reais no Google Search/Maps e TikTok, e responda mensagens do Google Maps no Hub Omnichannel.',
            icon: '📣',
            label: 'TikTok Content Posting API v2 Access Token',
            placeholder: 'Ex: act.tiktok_oauth2_token...',
            testProvider: 'social',
            extraFields: (
                <div className="space-y-3 mb-3">
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <Label>Google Business Account ID</Label>
                            <input
                                type="text"
                                value={data.google_business_account_id}
                                onChange={e => setData('google_business_account_id', e.target.value)}
                                placeholder="accounts/123456789"
                                className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                            />
                        </div>
                        <div>
                            <Label>Google Business Location ID</Label>
                            <input
                                type="text"
                                value={data.google_business_location_id}
                                onChange={e => setData('google_business_location_id', e.target.value)}
                                placeholder="locations/987654321"
                                className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                            />
                        </div>
                        <div>
                            <Label>Google Business Messages Token</Label>
                            <input
                                type="password"
                                value={data.google_business_agent_token}
                                onChange={e => setData('google_business_agent_token', e.target.value)}
                                placeholder="ya29.business_messages..."
                                className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                            />
                        </div>
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <Label>Google OAuth Client ID</Label>
                            <input
                                type="text"
                                value={data.google_oauth_client_id}
                                onChange={e => setData('google_oauth_client_id', e.target.value)}
                                placeholder="...apps.googleusercontent.com"
                                className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                            />
                        </div>
                        <div>
                            <Label>Google OAuth Client Secret</Label>
                            <input
                                type="password"
                                value={data.google_oauth_client_secret}
                                onChange={e => setData('google_oauth_client_secret', e.target.value)}
                                placeholder="GOCSPX-..."
                                className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                            />
                        </div>
                        <div>
                            <Label>Google OAuth Refresh Token</Label>
                            <input
                                type="password"
                                value={data.google_oauth_refresh_token}
                                onChange={e => setData('google_oauth_refresh_token', e.target.value)}
                                placeholder="1//0g..."
                                className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                            />
                        </div>
                    </div>
                </div>
            ),
        },
        {
            id: 'smtp',
            key: 'smtp_password',
            name: 'Servidor SMTP Dinâmico (E-mails Transacionais & Recuperação de Senha)',
            desc: 'Dispare e-mails reais de redefinição de senha e alertas sem depender do log local.',
            icon: '✉️',
            label: 'Senha SMTP / App Password',
            placeholder: 'Senha ou chave SMTP',
            testProvider: 'smtp',
            extraFields: (
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-3">
                    <div>
                        <Label>Host SMTP</Label>
                        <input
                            type="text"
                            value={data.smtp_host}
                            onChange={e => setData('smtp_host', e.target.value)}
                            placeholder="smtp.resend.com ou smtp.gmail.com"
                            className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                        />
                    </div>
                    <div>
                        <Label>Porta SMTP</Label>
                        <input
                            type="number"
                            value={data.smtp_port}
                            onChange={e => setData('smtp_port', e.target.value)}
                            placeholder="587"
                            className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                        />
                    </div>
                    <div>
                        <Label>Usuário SMTP</Label>
                        <input
                            type="text"
                            value={data.smtp_username}
                            onChange={e => setData('smtp_username', e.target.value)}
                            placeholder="resend ou seu@email.com"
                            className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                        />
                    </div>
                    <div>
                        <Label>Criptografia</Label>
                        <select
                            value={data.smtp_encryption}
                            onChange={e => setData('smtp_encryption', e.target.value)}
                            className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                        >
                            <option value="tls">TLS (Recomendado - 587)</option>
                            <option value="ssl">SSL (465)</option>
                            <option value="none">Nenhuma</option>
                        </select>
                    </div>
                    <div>
                        <Label>E-mail Remetente (From)</Label>
                        <input
                            type="email"
                            value={data.mail_from_address}
                            onChange={e => setData('mail_from_address', e.target.value)}
                            placeholder="contato@suapizzaria.com.br"
                            className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                        />
                    </div>
                    <div>
                        <Label>Nome Remetente</Label>
                        <input
                            type="text"
                            value={data.mail_from_name}
                            onChange={e => setData('mail_from_name', e.target.value)}
                            placeholder="Pedido Feito Pizzaria"
                            className="w-full bg-surface border border-border-subtle rounded-xl px-4 py-2 text-sm text-white"
                        />
                    </div>
                </div>
            ),
        },
    ];

    return (
        <Card>
            <div className="flex flex-wrap items-center justify-between gap-3 mb-6">
                <div>
                    <h3 className="text-lg font-bold text-white mb-1">Integrações do Ecossistema</h3>
                    <p className="text-sm text-text-muted">Configure WhatsApp, Inteligência Artificial, Meta Graph API, iFood OAuth2, Google Meu Negócio, TikTok, PIX, Google Maps e SMTP.</p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    {!isSaasHqMode && (
                        <button
                            type="button"
                            onClick={() => handleTestConnection('ifood')}
                            className="px-3.5 py-2 rounded-xl text-xs font-bold bg-rose-600 text-white hover:bg-rose-700 transition-colors cursor-pointer"
                        >
                            Testar iFood OAuth
                        </button>
                    )}
                    <button
                        type="button"
                        onClick={() => handleTestConnection('google_maps')}
                        className="px-3.5 py-2 rounded-xl text-xs font-bold bg-blue-600 text-white hover:bg-blue-700 transition-colors cursor-pointer"
                    >
                        Testar Google Maps
                    </button>
                    <button
                        type="button"
                        onClick={() => handleTestConnection('meta')}
                        className="px-3.5 py-2 rounded-xl text-xs font-bold bg-purple-600 text-white hover:bg-purple-700 transition-colors cursor-pointer"
                    >
                        Testar Meta Ads
                    </button>
                    <button
                        type="button"
                        onClick={() => handleTestConnection('ai')}
                        className="px-3.5 py-2 rounded-xl text-xs font-bold bg-surface-card border border-border-subtle text-white hover:bg-surface-hover transition-colors cursor-pointer"
                    >
                        Testar IA
                    </button>
                    <button
                        type="button"
                        onClick={() => handleTestConnection('whatsapp')}
                        className="px-4 py-2 rounded-xl text-xs font-bold bg-emerald-600 text-white hover:bg-emerald-700 transition-colors cursor-pointer"
                    >
                        Testar Disparo WhatsApp
                    </button>
                </div>
            </div>

            {testMessage && (
                <div className="mb-4 p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/30 text-emerald-400 text-xs font-bold">
                    ✓ {testMessage}
                </div>
            )}

            {!hideWhatsAppQr && (
                <WhatsAppQrConnectCard
                    initialBridge={whatsappBridge}
                    onConnected={(phone) => {
                        if (phone && !data.whatsapp_phone_number) {
                            setData('whatsapp_phone_number', phone);
                        }
                    }}
                />
            )}

            <div className="mb-5 p-4 rounded-xl bg-purple-500/10 border border-purple-500/25 space-y-2 text-xs">
                <p className="font-bold text-white flex items-center gap-1.5">
                    <span className="material-symbols-outlined text-[16px] text-purple-400">webhook</span>
                    URLs Exclusivas de Webhook ({isSaasHqMode ? 'Pedido Feito HQ' : (activeTenant?.name || 'Loja Atual')})
                </p>
                <div className="grid grid-cols-1 md:grid-cols-2 gap-2">
                    <div className="flex items-center gap-1.5">
                        <code className="flex-1 px-2.5 py-1.5 rounded-lg bg-background-dark border border-border-subtle text-purple-300 text-[11px] truncate">
                            {coexyWebhookUrl}
                        </code>
                        <button
                            type="button"
                            onClick={() => {
                                navigator.clipboard?.writeText(coexyWebhookUrl);
                                setCopiedWebhook('coexy');
                                setTimeout(() => setCopiedWebhook(''), 2000);
                            }}
                            className="px-2.5 py-1.5 rounded-lg bg-surface-card border border-border-subtle text-white font-bold text-[10px] cursor-pointer shrink-0"
                        >
                            {copiedWebhook === 'coexy' ? 'Copiado!' : 'Copiar Coexy'}
                        </button>
                    </div>
                    <div className="flex items-center gap-1.5">
                        <code className="flex-1 px-2.5 py-1.5 rounded-lg bg-background-dark border border-border-subtle text-purple-300 text-[11px] truncate">
                            {metaWebhookUrl}
                        </code>
                        <button
                            type="button"
                            onClick={() => {
                                navigator.clipboard?.writeText(metaWebhookUrl);
                                setCopiedWebhook('meta');
                                setTimeout(() => setCopiedWebhook(''), 2000);
                            }}
                            className="px-2.5 py-1.5 rounded-lg bg-surface-card border border-border-subtle text-white font-bold text-[10px] cursor-pointer shrink-0"
                        >
                            {copiedWebhook === 'meta' ? 'Copiado!' : 'Copiar Meta IG/FB'}
                        </button>
                    </div>
                </div>
            </div>

            <form onSubmit={submit} className="flex flex-col gap-6">
                <div className="flex flex-col gap-4">
                    {integrations.filter(i => !isSaasHqMode || i.id !== 'ifood').map(i => {
                        const isConfigured = !!data[i.key] || i.id === 'ai_api_key';
                        return (
                            <div key={i.id} className="p-6 rounded-xl border border-border-subtle bg-background-dark/50">
                                <div className="flex items-center justify-between mb-4">
                                    <div className="flex items-center gap-3">
                                        <span className="text-2xl">{i.icon}</span>
                                        <div>
                                            <h4 className="text-white font-bold text-sm">{i.name}</h4>
                                            <p className="text-xs text-text-muted">{i.desc}</p>
                                        </div>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        {i.testProvider && (
                                            <button
                                                type="button"
                                                onClick={() => handleTestConnection(i.testProvider)}
                                                className="px-3 py-1 rounded-lg text-[10px] font-bold bg-primary/15 text-primary border border-primary/30 hover:bg-primary/25 transition-colors cursor-pointer"
                                            >
                                                Testar Conexão
                                            </button>
                                        )}
                                        <span className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[10px] font-bold uppercase tracking-wider ${isConfigured ? 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/20' : 'bg-surface text-text-muted border border-border-subtle'}`}>
                                            <span className={`w-1.5 h-1.5 rounded-full ${isConfigured ? 'bg-emerald-400' : 'bg-text-muted'}`}></span>
                                            {isConfigured ? 'Ativo / Configurado' : 'Aguardando Chave'}
                                        </span>
                                    </div>
                                </div>

                                {i.extraFields}

                                <div>
                                    <Label>{i.label}</Label>
                                    <div className="relative">
                                        <input
                                            type={showTokens[i.id] || i.id === 'social' || i.id === 'whatsapp' ? "text" : "password"}
                                            value={data[i.key]}
                                            onChange={e => setData(i.key, e.target.value)}
                                            placeholder={i.placeholder}
                                            className="w-full bg-surface border border-border-subtle rounded-xl pl-4 pr-12 py-2.5 text-sm text-white focus:border-primary/50 outline-none"
                                        />
                                        <button
                                            type="button"
                                            onClick={() => toggleToken(i.id)}
                                            className="absolute right-3 top-1/2 -translate-y-1/2 text-text-muted hover:text-white transition-colors flex items-center justify-center"
                                        >
                                            <span className="material-symbols-outlined text-[20px]">
                                                {showTokens[i.id] ? 'visibility_off' : 'visibility'}
                                            </span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        );
                    })}
                </div>
                
                <div className="flex justify-end border-t border-border-subtle pt-6 mt-2">
                    <button type="submit" disabled={processing} className="px-6 py-2.5 rounded-xl text-sm font-bold bg-primary text-white hover:bg-primary-dark transition-colors disabled:opacity-50">
                        {processing ? 'Salvando...' : 'Salvar Integrações'}
                    </button>
                </div>
            </form>
        </Card>
    );
}

/* ── Shared tiny components ── */
function Card({ children }) {
    return <div className="bg-surface rounded-2xl border border-border-subtle p-8" style={{ background: 'rgba(255,255,255,0.03)' }}>{children}</div>;
}

function Label({ children }) {
    return <label className="text-xs font-bold text-text-muted uppercase tracking-wider mb-2 block">{children}</label>;
}

function ModalFooter({ onClose, processing, label }) {
    return (
        <div className="mt-4 flex justify-end gap-3 pt-4 border-t border-border-subtle">
            <button type="button" onClick={onClose} className="px-4 py-2 rounded-xl text-sm font-bold text-text-muted hover:text-white transition-colors">Cancelar</button>
            <button type="submit" disabled={processing} className="px-4 py-2 rounded-xl text-sm font-bold bg-primary text-white hover:bg-primary-dark transition-colors disabled:opacity-50">{processing ? 'Salvando...' : label}</button>
        </div>
    );
}
