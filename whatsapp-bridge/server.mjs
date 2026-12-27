/**
 * Pedido Feito 2.0 — Multi-Tenant WhatsApp QR Code Bridge (Baileys)
 * Desenvolvido por Pixirica Tecnologias
 *
 * Listens strictly on 127.0.0.1 (never exposed publicly), authenticated via X-Bridge-Secret.
 * Forwards inbound messages & human-takeover signals to Laravel webhooks signed with HMAC-SHA256.
 */

import http from 'node:http';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import makeWASocket, {
    DisconnectReason,
    downloadMediaMessage,
    fetchLatestBaileysVersion,
    useMultiFileAuthState,
} from '@whiskeysockets/baileys';
import pino from 'pino';
import QRCode from 'qrcode';

const __dirname = path.dirname(fileURLToPath(import.meta.url));

// Auto-load parent Laravel .env values for any variables not already provided by Supervisor
(function loadParentEnv() {
    const envPath = path.join(__dirname, '..', '.env');
    if (!fs.existsSync(envPath)) return;
    try {
        const lines = fs.readFileSync(envPath, 'utf8').split(/\r?\n/);
        for (const rawLine of lines) {
            const line = rawLine.trim();
            if (!line || line.startsWith('#')) continue;
            const eqIdx = line.indexOf('=');
            if (eqIdx <= 0) continue;
            const key = line.slice(0, eqIdx).trim();
            if (!key || process.env[key] !== undefined) continue;
            let val = line.slice(eqIdx + 1).trim();
            if ((val.startsWith('"') && val.endsWith('"')) || (val.startsWith("'") && val.endsWith("'"))) {
                val = val.slice(1, -1);
            }
            process.env[key] = val;
        }
    } catch {
        // Ignore unreadable .env
    }
})();

const HOST = process.env.WHATSAPP_BRIDGE_HOST || '127.0.0.1';
const PORT = Number(process.env.WHATSAPP_BRIDGE_PORT || 3010);
const SECRET = String(process.env.WHATSAPP_BRIDGE_SECRET || '').trim();
const WEBHOOK_BASE_URL = String(
    process.env.WHATSAPP_BRIDGE_WEBHOOK_BASE_URL || process.env.APP_URL || 'https://www.pedidofeito.tech'
).replace(/\/+$/, '');
const SESSIONS_ROOT = path.resolve(
    process.env.WHATSAPP_SESSIONS_DIR || path.join(__dirname, '..', 'storage', 'app', 'private', 'whatsapp-sessions')
);

const SAFE_TENANT_ID_RE = /^[a-zA-Z0-9_-]{1,64}$/;
const MAX_BODY_BYTES = 1_048_576; // 1 MB
const MAX_MEDIA_BYTES = 6 * 1024 * 1024; // 6 MB
const MAX_MESSAGE_AGE_SECONDS = 120;
const SENT_ID_TTL_MS = 5 * 60 * 1000;

if (!fs.existsSync(SESSIONS_ROOT)) {
    fs.mkdirSync(SESSIONS_ROOT, { recursive: true, mode: 0o700 });
}

const silentLogger = pino({ level: 'silent' });
const sessions = new Map();

function log(msg, level = 'INFO') {
    const ts = new Date().toISOString();
    console.log(`[${ts}] [wa-bridge] [${level}] ${msg}`);
}

function timingSafeSecretMatch(provided) {
    if (!SECRET || !provided) return false;
    const a = Buffer.from(SECRET, 'utf8');
    const b = Buffer.from(String(provided), 'utf8');
    if (a.length !== b.length) return false;
    return crypto.timingSafeEqual(a, b);
}

function signPayload(rawBody) {
    if (!SECRET) return '';
    return crypto.createHmac('sha256', SECRET).update(rawBody, 'utf8').digest('hex');
}

function sanitizeTenantId(raw) {
    const clean = String(raw || '').trim();
    if (!SAFE_TENANT_ID_RE.test(clean)) {
        return null;
    }
    return clean;
}

function getSessionDir(tenantId) {
    return path.join(SESSIONS_ROOT, tenantId);
}

function readMeta(tenantId) {
    const metaPath = path.join(getSessionDir(tenantId), 'meta.json');
    try {
        if (fs.existsSync(metaPath)) {
            return JSON.parse(fs.readFileSync(metaPath, 'utf8'));
        }
    } catch {
        // Ignore corrupt metadata
    }
    return {};
}

function readLidMap(tenantId) {
    const mapPath = path.join(getSessionDir(tenantId), 'lid-map.json');
    try {
        if (fs.existsSync(mapPath)) {
            const parsed = JSON.parse(fs.readFileSync(mapPath, 'utf8'));
            return {
                phoneToLid: parsed && typeof parsed.phoneToLid === 'object' ? parsed.phoneToLid : {},
                lidToPhone: parsed && typeof parsed.lidToPhone === 'object' ? parsed.lidToPhone : {},
            };
        }
    } catch {
        // Ignore corrupt lid-map
    }
    return { phoneToLid: {}, lidToPhone: {} };
}

function writeLidMap(tenantId, lidMap) {
    const dir = getSessionDir(tenantId);
    try {
        if (!fs.existsSync(dir)) {
            fs.mkdirSync(dir, { recursive: true, mode: 0o700 });
        }
        fs.writeFileSync(path.join(dir, 'lid-map.json'), JSON.stringify(lidMap, null, 2), { mode: 0o600 });
    } catch {
        // Best-effort persistence
    }
}

function recordLidMapping(state, rawPhoneOrJid, rawLidOrJid) {
    if (!state || !rawPhoneOrJid || !rawLidOrJid) return;
    const phoneDigits = extractPhoneFromJid(rawPhoneOrJid);
    const lidStr = String(rawLidOrJid).includes('@lid')
        ? String(rawLidOrJid).trim()
        : (extractPhoneFromJid(rawLidOrJid) ? `${extractPhoneFromJid(rawLidOrJid)}@lid` : '');

    // Real Brazilian/E.164 phone numbers are 10-13 digits; LIDs are typically 14-15+ digits
    if (!phoneDigits || phoneDigits.length < 10 || phoneDigits.length > 13 || !lidStr) {
        return;
    }

    const lidDigits = extractPhoneFromJid(lidStr);
    if (!lidDigits) return;

    const changed = state.lidMap.phoneToLid[phoneDigits] !== lidStr
        || state.lidMap.lidToPhone[lidDigits] !== phoneDigits;

    if (changed) {
        state.lidMap.phoneToLid[phoneDigits] = lidStr;
        state.lidMap.lidToPhone[lidDigits] = phoneDigits;
        // Also store 9th-digit variant for Brazilian numbers (55 + DD + 9 + 8 digits)
        if (phoneDigits.startsWith('55') && phoneDigits.length === 13 && phoneDigits[4] === '9') {
            const alt = phoneDigits.slice(0, 4) + phoneDigits.slice(5);
            state.lidMap.phoneToLid[alt] = lidStr;
        } else if (phoneDigits.startsWith('55') && phoneDigits.length === 12) {
            const alt = phoneDigits.slice(0, 4) + '9' + phoneDigits.slice(4);
            state.lidMap.phoneToLid[alt] = lidStr;
        }
        writeLidMap(state.tenantId, state.lidMap);
    }
}

function writeMeta(tenantId, data) {
    const dir = getSessionDir(tenantId);
    if (!fs.existsSync(dir)) {
        fs.mkdirSync(dir, { recursive: true, mode: 0o700 });
    }
    const existing = readMeta(tenantId);
    const merged = { ...existing, ...data, updated_at: new Date().toISOString() };
    fs.writeFileSync(path.join(dir, 'meta.json'), JSON.stringify(merged, null, 2), { mode: 0o600 });
}

function createEmptySessionState(tenantId, meta = {}) {
    return {
        tenantId,
        tenantSlug: meta.tenant_slug || null,
        webhookUrl: meta.webhook_url || null,
        sock: null,
        status: 'disconnected', // disconnected | connecting | qr_ready | connected
        qrDataUrl: null,
        qrUpdatedAt: null,
        phoneNumber: meta.phone_number || null,
        lastError: null,
        reconnectAttempts: 0,
        reconnectTimer: null,
        manualDisconnect: false,
        sentMessageIds: new Map(),
        lidMap: readLidMap(tenantId),
    };
}

function pruneSentIds(state) {
    const cutoff = Date.now() - SENT_ID_TTL_MS;
    for (const [id, ts] of state.sentMessageIds.entries()) {
        if (ts < cutoff) {
            state.sentMessageIds.delete(id);
        }
    }
}

function recordSentId(state, id) {
    if (!id) return;
    pruneSentIds(state);
    state.sentMessageIds.set(String(id), Date.now());
}

function extractPhoneFromJid(jid) {
    if (!jid) return '';
    const left = String(jid).split('@')[0] || '';
    const withoutDevice = left.split(':')[0] || '';
    return withoutDevice.replace(/\D+/g, '');
}

function extractInboundText(message) {
    if (!message || typeof message !== 'object') return '';
    if (message.conversation) return String(message.conversation);
    if (message.extendedTextMessage?.text) return String(message.extendedTextMessage.text);
    if (message.imageMessage?.caption) return String(message.imageMessage.caption);
    if (message.videoMessage?.caption) return String(message.videoMessage.caption);
    if (message.buttonsResponseMessage?.selectedDisplayText) {
        return String(message.buttonsResponseMessage.selectedDisplayText);
    }
    if (message.listResponseMessage?.title) {
        return String(message.listResponseMessage.title);
    }
    if (message.templateButtonReplyMessage?.selectedDisplayText) {
        return String(message.templateButtonReplyMessage.selectedDisplayText);
    }
    return '';
}

async function postToLaravelWebhook(state, payload) {
    const slug = state.tenantSlug ? encodeURIComponent(state.tenantSlug) : '';
    const targetUrl = state.webhookUrl
        || (slug ? `${WEBHOOK_BASE_URL}/api/webhooks/omnichannel/${slug}` : `${WEBHOOK_BASE_URL}/api/webhooks/omnichannel`);

    const rawBody = JSON.stringify({
        source: 'whatsapp_bridge',
        tenant_id: state.tenantId,
        ...payload,
    });

    const headers = {
        'Content-Type': 'application/json',
        Accept: 'application/json',
    };
    const sig = signPayload(rawBody);
    if (sig) {
        headers['X-Bridge-Signature'] = sig;
    }

    try {
        const res = await fetch(targetUrl, {
            method: 'POST',
            headers,
            body: rawBody,
            signal: AbortSignal.timeout(45000),
        });
        if (!res.ok) {
            const text = await res.text().catch(() => '');
            log(`Webhook ${targetUrl} returned HTTP ${res.status}: ${text.slice(0, 200)}`, 'WARN');
        }
    } catch (err) {
        log(`Webhook error (${targetUrl}): ${err.message}`, 'ERROR');
    }
}

async function startSession(tenantId, options = {}) {
    let state = sessions.get(tenantId);
    if (!state) {
        state = createEmptySessionState(tenantId, readMeta(tenantId));
        sessions.set(tenantId, state);
    }

    if (options.tenantSlug) state.tenantSlug = options.tenantSlug;
    if (options.webhookUrl) state.webhookUrl = options.webhookUrl;
    writeMeta(tenantId, {
        tenant_slug: state.tenantSlug,
        webhook_url: state.webhookUrl,
    });

    if (state.reconnectTimer) {
        clearTimeout(state.reconnectTimer);
        state.reconnectTimer = null;
    }

    if (state.sock && (state.status === 'connected' || state.status === 'connecting' || state.status === 'qr_ready')) {
        return state;
    }

    state.manualDisconnect = false;
    state.status = 'connecting';
    state.lastError = null;

    const sessionDir = getSessionDir(tenantId);
    const { state: authState, saveCreds } = await useMultiFileAuthState(sessionDir);

    let version;
    try {
        const fetched = await fetchLatestBaileysVersion();
        version = fetched.version;
    } catch {
        version = undefined;
    }

    const sock = makeWASocket({
        ...(version ? { version } : {}),
        auth: authState,
        printQRInTerminal: false,
        browser: ['Pedido Feito 2.0', 'Chrome', '1.0.0'],
        logger: silentLogger,
        syncFullHistory: false,
        markOnlineOnConnect: false,
        generateHighQualityLinkPreview: false,
    });

    state.sock = sock;

    sock.ev.on('creds.update', saveCreds);

    const ingestContacts = (contacts) => {
        if (!Array.isArray(contacts)) return;
        for (const c of contacts) {
            const id = String(c?.id || '');
            const lid = String(c?.lid || '');
            const phone = String(c?.phoneNumber || '');
            if (id.endsWith('@s.whatsapp.net') && lid.endsWith('@lid')) {
                recordLidMapping(state, id, lid);
            } else if (id.endsWith('@lid') && phone) {
                recordLidMapping(state, phone, id);
            }
        }
    };
    sock.ev.on('contacts.upsert', ingestContacts);
    sock.ev.on('contacts.update', ingestContacts);

    sock.ev.on('connection.update', async (update) => {
        const { connection, lastDisconnect, qr } = update;

        if (qr) {
            try {
                state.qrDataUrl = await QRCode.toDataURL(qr, { width: 320, margin: 2 });
                state.qrUpdatedAt = new Date().toISOString();
                state.status = 'qr_ready';
                state.lastError = null;
                log(`QR Code generated for tenant ${tenantId}`);
            } catch (qrErr) {
                state.lastError = `Falha ao gerar QR Code: ${qrErr.message}`;
            }
        }

        if (connection === 'open') {
            const phone = extractPhoneFromJid(sock.user?.id || '');
            state.status = 'connected';
            state.phoneNumber = phone || state.phoneNumber;
            state.qrDataUrl = null;
            state.qrUpdatedAt = null;
            state.lastError = null;
            state.reconnectAttempts = 0;

            writeMeta(tenantId, {
                phone_number: state.phoneNumber,
                connected_at: new Date().toISOString(),
            });

            log(`Tenant ${tenantId} connected as ${state.phoneNumber || 'unknown'}`);
            await postToLaravelWebhook(state, {
                event: 'bridge_connected',
                phone_number: state.phoneNumber,
            });
        }

        if (connection === 'close') {
            state.sock = null;
            const statusCode = lastDisconnect?.error?.output?.statusCode;
            const reasonMsg = lastDisconnect?.error?.message || `status=${statusCode || 'unknown'}`;

            if (state.manualDisconnect || statusCode === DisconnectReason.loggedOut) {
                state.status = 'disconnected';
                state.qrDataUrl = null;
                state.phoneNumber = null;
                state.lastError = state.manualDisconnect ? null : 'Sessão desconectada no aparelho. Gere um novo QR Code.';
                log(`Tenant ${tenantId} logged out (${reasonMsg})`);

                try {
                    fs.rmSync(sessionDir, { recursive: true, force: true });
                } catch {
                    // Ignore cleanup error
                }

                await postToLaravelWebhook(state, {
                    event: 'bridge_disconnected',
                    reason: reasonMsg,
                });
                return;
            }

            state.status = 'connecting';
            state.lastError = `Reconectando (${reasonMsg})...`;
            state.reconnectAttempts += 1;
            const delayMs = Math.min(30_000, 2000 * Math.pow(2, Math.min(state.reconnectAttempts - 1, 4)));
            log(`Tenant ${tenantId} disconnected (${reasonMsg}); retrying in ${delayMs}ms`, 'WARN');

            state.reconnectTimer = setTimeout(() => {
                startSession(tenantId).catch((err) => {
                    state.status = 'disconnected';
                    state.lastError = err.message;
                    log(`Reconnect failed for tenant ${tenantId}: ${err.message}`, 'ERROR');
                });
            }, delayMs);
        }
    });

    sock.ev.on('messages.upsert', async ({ messages, type }) => {
        if (type !== 'notify' || !Array.isArray(messages)) return;

        for (const msg of messages) {
            try {
                const remoteJid = String(msg?.key?.remoteJid || '');
                if (!remoteJid || remoteJid.endsWith('@g.us') || remoteJid === 'status@broadcast') {
                    continue;
                }

                const messageId = String(msg?.key?.id || '');
                const msgTs = Number(msg?.messageTimestamp || 0);
                if (msgTs > 0 && Math.floor(Date.now() / 1000) - msgTs > MAX_MESSAGE_AGE_SECONDS) {
                    continue;
                }

                // Prefer real phone JID when Baileys provides remoteJidAlt or lid-map has a known phone
                const remoteJidAlt = String(msg?.key?.remoteJidAlt || '');
                if (remoteJid.endsWith('@lid') && remoteJidAlt.endsWith('@s.whatsapp.net')) {
                    recordLidMapping(state, remoteJidAlt, remoteJid);
                } else if (remoteJid.endsWith('@s.whatsapp.net') && remoteJidAlt.endsWith('@lid')) {
                    recordLidMapping(state, remoteJid, remoteJidAlt);
                }

                const remoteDigits = extractPhoneFromJid(remoteJid);
                const mappedPhone = remoteJid.endsWith('@lid') ? (state.lidMap?.lidToPhone?.[remoteDigits] || '') : '';
                const effectiveJid = remoteJidAlt || remoteJid;
                const phone = mappedPhone || extractPhoneFromJid(effectiveJid) || remoteDigits;

                if (msg.key.fromMe) {
                    pruneSentIds(state);
                    if (messageId && state.sentMessageIds.has(messageId)) {
                        continue; // Bot's own message — ignore
                    }

                    const outboundUnwrapped = msg.message?.ephemeralMessage?.message
                        || msg.message?.viewOnceMessage?.message
                        || msg.message?.viewOnceMessageV2?.message
                        || msg.message;
                    const outboundText = outboundUnwrapped ? extractInboundText(outboundUnwrapped).trim() : '';
                    const hasOutboundMedia = Boolean(
                        outboundUnwrapped?.imageMessage
                        || outboundUnwrapped?.audioMessage
                        || outboundUnwrapped?.videoMessage
                        || outboundUnwrapped?.documentMessage
                    );

                    // Ignore protocol/receipt/reaction-only fromMe events with no human content
                    if (!outboundText && !hasOutboundMedia) {
                        continue;
                    }

                    // Manual reply sent by store staff from the WhatsApp phone -> pause AI
                    await postToLaravelWebhook(state, {
                        event: 'human_takeover',
                        phone,
                        remote_jid: remoteJid,
                        message_id: messageId,
                        customer_name: msg.pushName || null,
                        text: outboundText || null,
                    });
                    continue;
                }

                const unwrapped = msg.message?.ephemeralMessage?.message
                    || msg.message?.viewOnceMessage?.message
                    || msg.message?.viewOnceMessageV2?.message
                    || msg.message;

                if (!unwrapped) continue;

                const text = extractInboundText(unwrapped).trim();
                const audioMsg = unwrapped.audioMessage || null;
                const imageMsg = unwrapped.imageMessage || null;

                let mediaType = null;
                let mediaBase64 = null;
                let mediaMimeType = null;

                if (audioMsg) {
                    mediaType = 'audio';
                    mediaMimeType = audioMsg.mimetype || 'audio/ogg';
                    const declaredBytes = Number(audioMsg.fileLength || 0);
                    if (declaredBytes <= 0 || declaredBytes <= MAX_MEDIA_BYTES) {
                        try {
                            const buf = await downloadMediaMessage(msg, 'buffer', {}, {
                                logger: silentLogger,
                                reuploadRequest: sock.updateMediaMessage,
                            });
                            if (Buffer.isBuffer(buf) && buf.length > 0 && buf.length <= MAX_MEDIA_BYTES) {
                                mediaBase64 = buf.toString('base64');
                            }
                        } catch (dlErr) {
                            log(`Audio download failed for tenant ${tenantId}: ${dlErr.message}`, 'WARN');
                        }
                    }
                } else if (imageMsg) {
                    mediaType = 'image';
                    mediaMimeType = imageMsg.mimetype || 'image/jpeg';
                    const declaredBytes = Number(imageMsg.fileLength || 0);
                    if (declaredBytes <= 0 || declaredBytes <= MAX_MEDIA_BYTES) {
                        try {
                            const buf = await downloadMediaMessage(msg, 'buffer', {}, {
                                logger: silentLogger,
                                reuploadRequest: sock.updateMediaMessage,
                            });
                            if (Buffer.isBuffer(buf) && buf.length > 0 && buf.length <= MAX_MEDIA_BYTES) {
                                mediaBase64 = buf.toString('base64');
                            }
                        } catch (dlErr) {
                            log(`Image download failed for tenant ${tenantId}: ${dlErr.message}`, 'WARN');
                        }
                    }
                }

                if (!text && !mediaType) {
                    continue;
                }

                await postToLaravelWebhook(state, {
                    event: 'inbound_message',
                    channel: 'whatsapp',
                    phone,
                    remote_jid: remoteJid,
                    message_id: messageId,
                    customer_name: msg.pushName || 'Cliente WhatsApp',
                    message: text,
                    media_type: mediaType,
                    media_base64: mediaBase64,
                    media_mime_type: mediaMimeType,
                });
            } catch (msgErr) {
                log(`Error processing inbound message for ${tenantId}: ${msgErr.message}`, 'ERROR');
            }
        }
    });

    return state;
}

async function disconnectSession(tenantId) {
    const state = sessions.get(tenantId);
    const sessionDir = getSessionDir(tenantId);

    if (state) {
        state.manualDisconnect = true;
        if (state.reconnectTimer) {
            clearTimeout(state.reconnectTimer);
            state.reconnectTimer = null;
        }
        if (state.sock) {
            try {
                await state.sock.logout();
            } catch {
                try {
                    state.sock.end();
                } catch {
                    // Ignore close error
                }
            }
            state.sock = null;
        }
        state.status = 'disconnected';
        state.qrDataUrl = null;
        state.qrUpdatedAt = null;
        state.phoneNumber = null;
        state.lastError = null;
    }

    try {
        fs.rmSync(sessionDir, { recursive: true, force: true });
    } catch {
        // Ignore cleanup failure
    }
}

function buildBrazilianPhoneVariants(digits) {
    const list = [];
    if (!digits) return list;
    list.push(digits);
    if (digits.startsWith('55') && digits.length === 13 && digits[4] === '9') {
        list.push(digits.slice(0, 4) + digits.slice(5));
    } else if (digits.startsWith('55') && digits.length === 12) {
        list.push(digits.slice(0, 4) + '9' + digits.slice(4));
    }
    return list;
}

async function resolveTargetCandidates(state, phone, explicitJid) {
    const candidates = [];
    const seen = new Set();
    const pushUnique = (val) => {
        const clean = String(val || '').trim();
        if (clean && !seen.has(clean)) {
            seen.add(clean);
            candidates.push(clean);
        }
    };

    const digits = String(phone || '').replace(/\D+/g, '');
    let resolvedLid = null;
    let resolvedPhone = (digits.length >= 10 && digits.length <= 13) ? digits : null;

    if (explicitJid && String(explicitJid).includes('@')) {
        pushUnique(explicitJid);
        if (String(explicitJid).endsWith('@lid')) {
            resolvedLid = String(explicitJid).trim();
            const lidDigits = extractPhoneFromJid(resolvedLid);
            const mappedPhone = state.lidMap?.lidToPhone?.[lidDigits];
            if (mappedPhone) {
                resolvedPhone = mappedPhone;
                pushUnique(`${mappedPhone}@s.whatsapp.net`);
            }
        }
    }

    // Raw 14-15+ digit number without explicitJid is almost certainly a WhatsApp LID
    if (digits.length >= 14) {
        const lidJid = `${digits}@lid`;
        resolvedLid = resolvedLid || lidJid;
        pushUnique(lidJid);
        const mappedPhone = state.lidMap?.lidToPhone?.[digits];
        if (mappedPhone) {
            resolvedPhone = mappedPhone;
            pushUnique(`${mappedPhone}@s.whatsapp.net`);
        }
    } else if (digits.length >= 10) {
        const variants = buildBrazilianPhoneVariants(digits);

        // 1. Check persisted phone -> lid cache first
        for (const variant of variants) {
            const cachedLid = state.lidMap?.phoneToLid?.[variant];
            if (cachedLid) {
                resolvedLid = resolvedLid || cachedLid;
                pushUnique(cachedLid);
            }
        }

        // 2. Ask WhatsApp USync (returns BOTH canonical jid and lid in Baileys 6.7.24+)
        // Prefer LID first (eliminates bad-request on first send) and never blind-fallback to an unverified variant
        let usyncFound = false;
        for (const variant of variants) {
            try {
                const results = await state.sock.onWhatsApp(`${variant}@s.whatsapp.net`);
                if (Array.isArray(results) && results[0]?.exists) {
                    usyncFound = true;
                    const hit = results[0];
                    if (hit.lid) {
                        const normalizedLid = String(hit.lid).includes('@') ? String(hit.lid) : `${hit.lid}@lid`;
                        resolvedLid = resolvedLid || normalizedLid;
                        pushUnique(normalizedLid);
                        recordLidMapping(state, hit.jid || variant, normalizedLid);
                    }
                    if (hit.jid) {
                        resolvedPhone = extractPhoneFromJid(hit.jid) || resolvedPhone;
                        pushUnique(hit.jid);
                    }
                    break;
                }
            } catch {
                // Fall through cleanly to next variant
            }
        }

        // 3. Only keep the exact original number as final fallback if USync could not verify
        if (!usyncFound) {
            pushUnique(`${digits}@s.whatsapp.net`);
        }
    }

    if (candidates.length === 0) {
        throw new Error('Número de telefone inválido para envio.');
    }

    return { candidates, resolvedLid, resolvedPhone };
}

async function sendMessagesForTenant(tenantId, { phone, jid, text, messages }) {
    const state = sessions.get(tenantId);
    if (!state || !state.sock || state.status !== 'connected') {
        throw new Error('WhatsApp não está conectado para esta loja.');
    }

    const list = Array.isArray(messages) && messages.length > 0
        ? messages.map((m) => String(m || '').trim()).filter(Boolean)
        : (text ? [String(text).trim()] : []);

    if (list.length === 0) {
        throw new Error('Mensagem vazia.');
    }

    const { candidates, resolvedLid, resolvedPhone } = await resolveTargetCandidates(state, phone, jid);
    const messageIds = [];
    let activeJid = candidates[0];
    let lastSendErr = null;

    // Send first message trying candidates in order (handles @s.whatsapp.net <-> @lid bad-request gracefully)
    let firstSent = null;
    for (const candidateJid of candidates) {
        try {
            try {
                await state.sock.sendPresenceUpdate('composing', candidateJid);
            } catch {
                // Presence update is optional
            }
            firstSent = await state.sock.sendMessage(candidateJid, { text: list[0] });
            activeJid = candidateJid;
            lastSendErr = null;
            break;
        } catch (sendErr) {
            lastSendErr = sendErr;
            log(`Send attempt failed for tenant ${tenantId} on ${candidateJid}: ${sendErr.message}`, 'WARN');
        }
    }

    if (!firstSent && lastSendErr) {
        throw lastSendErr;
    }

    const firstId = firstSent?.key?.id || null;
    if (firstId) {
        recordSentId(state, firstId);
        messageIds.push(firstId);
    }

    for (let i = 1; i < list.length; i += 1) {
        await new Promise((r) => setTimeout(r, 700));
        const sent = await state.sock.sendMessage(activeJid, { text: list[i] });
        const sentId = sent?.key?.id || null;
        if (sentId) {
            recordSentId(state, sentId);
            messageIds.push(sentId);
        }
    }

    try {
        await state.sock.sendPresenceUpdate('paused', activeJid);
    } catch {
        // Optional
    }

    return {
        ok: true,
        jid: activeJid,
        lid: resolvedLid || (activeJid.endsWith('@lid') ? activeJid : null),
        phone: resolvedPhone,
        message_ids: messageIds,
    };
}

function serializeState(state) {
    if (!state) {
        return {
            status: 'disconnected',
            connected: false,
            phone_number: null,
            qr_data_url: null,
            qr_updated_at: null,
            last_error: null,
        };
    }

    return {
        status: state.status,
        connected: state.status === 'connected',
        phone_number: state.phoneNumber,
        qr_data_url: state.qrDataUrl,
        qr_updated_at: state.qrUpdatedAt,
        last_error: state.lastError,
    };
}

function readJsonBody(req) {
    return new Promise((resolve, reject) => {
        const chunks = [];
        let size = 0;
        req.on('data', (chunk) => {
            size += chunk.length;
            if (size > MAX_BODY_BYTES) {
                reject(new Error('Payload too large'));
                req.destroy();
                return;
            }
            chunks.push(chunk);
        });
        req.on('end', () => {
            if (chunks.length === 0) {
                resolve({});
                return;
            }
            try {
                resolve(JSON.parse(Buffer.concat(chunks).toString('utf8')));
            } catch {
                reject(new Error('Invalid JSON body'));
            }
        });
        req.on('error', reject);
    });
}

function sendJson(res, statusCode, payload) {
    const body = JSON.stringify(payload);
    res.writeHead(statusCode, {
        'Content-Type': 'application/json; charset=utf-8',
        'Content-Length': Buffer.byteLength(body),
    });
    res.end(body);
}

const server = http.createServer(async (req, res) => {
    const url = new URL(req.url || '/', `http://${req.headers.host || '127.0.0.1'}`);
    const pathname = url.pathname;

    if (req.method === 'GET' && pathname === '/health') {
        return sendJson(res, 200, {
            ok: true,
            active_sessions: sessions.size,
            connected_sessions: Array.from(sessions.values()).filter((s) => s.status === 'connected').length,
        });
    }

    if (!timingSafeSecretMatch(req.headers['x-bridge-secret'])) {
        return sendJson(res, 401, { ok: false, error: 'Unauthorized' });
    }

    const match = pathname.match(/^\/sessions\/([^/]+)\/(connect|status|disconnect|send)$/);
    if (!match) {
        return sendJson(res, 404, { ok: false, error: 'Not found' });
    }

    const tenantId = sanitizeTenantId(decodeURIComponent(match[1]));
    const action = match[2];
    if (!tenantId) {
        return sendJson(res, 400, { ok: false, error: 'Invalid tenant id' });
    }

    try {
        if (action === 'status' && req.method === 'GET') {
            return sendJson(res, 200, { ok: true, ...serializeState(sessions.get(tenantId)) });
        }

        if (action === 'connect' && req.method === 'POST') {
            const body = await readJsonBody(req);
            const state = await startSession(tenantId, {
                tenantSlug: body.tenant_slug || null,
                webhookUrl: body.webhook_url || null,
            });

            // Wait briefly (up to 4.5s) for QR code or immediate reconnect so first UI response already shows it
            const deadline = Date.now() + 4500;
            while (state.status === 'connecting' && !state.qrDataUrl && Date.now() < deadline) {
                await new Promise((r) => setTimeout(r, 250));
            }

            return sendJson(res, 200, { ok: true, ...serializeState(state) });
        }

        if (action === 'disconnect' && req.method === 'POST') {
            await disconnectSession(tenantId);
            return sendJson(res, 200, { ok: true, ...serializeState(sessions.get(tenantId)) });
        }

        if (action === 'send' && req.method === 'POST') {
            const body = await readJsonBody(req);
            const result = await sendMessagesForTenant(tenantId, body);
            return sendJson(res, 200, result);
        }

        return sendJson(res, 405, { ok: false, error: 'Method not allowed' });
    } catch (err) {
        log(`Request error [${action}] for tenant ${tenantId}: ${err.message}`, 'ERROR');
        return sendJson(res, 500, { ok: false, error: err.message });
    }
});

async function restorePersistedSessions() {
    try {
        const entries = fs.readdirSync(SESSIONS_ROOT, { withFileTypes: true });
        for (const entry of entries) {
            if (!entry.isDirectory()) continue;
            const tenantId = sanitizeTenantId(entry.name);
            if (!tenantId) continue;
            const credsPath = path.join(SESSIONS_ROOT, tenantId, 'creds.json');
            if (!fs.existsSync(credsPath)) continue;

            const meta = readMeta(tenantId);
            log(`Restoring persisted WhatsApp session for tenant ${tenantId}...`);
            startSession(tenantId, {
                tenantSlug: meta.tenant_slug || null,
                webhookUrl: meta.webhook_url || null,
            }).catch((err) => {
                log(`Failed to restore session ${tenantId}: ${err.message}`, 'ERROR');
            });
        }
    } catch (err) {
        log(`Error scanning persisted sessions: ${err.message}`, 'WARN');
    }
}

process.on('unhandledRejection', (reason) => {
    log(`Unhandled promise rejection (kept alive): ${reason instanceof Error ? reason.message : String(reason)}`, 'ERROR');
});

process.on('uncaughtException', (err) => {
    log(`Uncaught exception (kept alive): ${err?.message || String(err)}`, 'ERROR');
});

server.listen(PORT, HOST, () => {
    log(`WhatsApp QR Bridge listening on http://${HOST}:${PORT}`);
    if (!SECRET) {
        log('WARNING: WHATSAPP_BRIDGE_SECRET is empty — all protected endpoints will return 401!', 'WARN');
    }
    restorePersistedSessions();
});
