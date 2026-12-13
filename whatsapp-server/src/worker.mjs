/**
 * ShebaFile WhatsApp server.
 *
 * Links one WhatsApp number (as a "linked device", like WhatsApp Web) and sends the messages the website queues for
 * WhatsApp, using the same API as the SMS app (docs/sms-gateway-api.md, docs/whatsapp-gateway-api.md).
 *
 * Usage: node shebafile-wa.mjs <data-dir>
 *   <data-dir>/config.json  {"server":"https://shebafile.com","token":"gxsms_…"}  written by the website (php artisan shebafile:whatsapp)
 *   <data-dir>/auth/         the WhatsApp session (keep private: whoever has it can send as your number)
 *   <data-dir>/worker.pid, alive   process id and a heartbeat file the website's watchdog reads
 *
 * On shared hosting the website's per-minute cron starts this process when it is not running, so a crash, a server
 * restart or the host stopping long processes only means a short pause: the WhatsApp session is saved on disk.
 */
import fs from 'node:fs';
import path from 'node:path';
import makeWASocket, { Browsers, DisconnectReason, fetchLatestBaileysVersion, fetchLatestWaWebVersion, useMultiFileAuthState } from 'baileys';
import { HttpsProxyAgent } from 'https-proxy-agent';

const VERSION = '1.1.1';

// Check from the command line that this server can get a QR from WhatsApp (nothing is linked or sent):
//   node shebafile-wa.mjs --probe
if (process.argv[2] === '--probe') {
    const tmp = fs.mkdtempSync(path.join((await import('node:os')).tmpdir(), 'sf-wa-'));
    const quietLog = { level: 'silent', child: () => quietLog, trace() {}, debug() {}, info() {}, warn() {}, error() {}, fatal() {} };
    const { version, isLatest } = await fetchLatestBaileysVersion().catch(() => ({}));
    const { state } = await useMultiFileAuthState(tmp);
    const done = (msg, code) => { console.log(msg); fs.rmSync(tmp, { recursive: true, force: true }); process.exit(code); };
    const s = makeWASocket({ auth: state, logger: quietLog, browser: Browsers.ubuntu('ShebaFile'), ...(version ? { version } : {}) });
    s.ev.on('connection.update', ({ qr, connection, lastDisconnect }) => {
        if (qr) { try { s.end(undefined); } catch {} done(`OK: WhatsApp sent a QR (web version ${version?.join('.')}${isLatest ? '' : ', built-in'})`, 0); }
        if (connection === 'close') done(`FAILED: closed ${lastDisconnect?.error?.output?.statusCode || ''} ${lastDisconnect?.error?.message || ''}`, 1);
    });
    setTimeout(() => done('FAILED: no answer from WhatsApp in 45 seconds', 1), 45_000);
    await new Promise(() => {});
}

const dir = path.resolve(process.argv[2] || '.');
const file = (name) => path.join(dir, name);
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const now = () => Math.floor(Date.now() / 1000);
const log = (...a) => console.log(new Date().toISOString(), ...a);

const config = JSON.parse(fs.readFileSync(file('config.json'), 'utf8'));
const api = config.server.replace(/\/+$/, '') + '/api/sms/v1';

// ---- one process per data dir -------------------------------------------------------------------------------------
try {
    const old = parseInt(fs.readFileSync(file('worker.pid'), 'utf8'), 10);
    if (old && old !== process.pid) {
        process.kill(old, 0); // throws when it is gone
        log('already running as', old);
        process.exit(0);
    }
} catch {}
fs.writeFileSync(file('worker.pid'), String(process.pid));
const alive = () => { try { fs.writeFileSync(file('alive'), String(now())); } catch {} };
alive();
setInterval(alive, 20_000).unref();

// A silent logger: Baileys is very chatty and the log lives on a small disk.
const quiet = { level: 'silent', child: () => quiet, trace() {}, debug() {}, info() {}, warn() {}, error() {}, fatal() {} };

// ---- website API --------------------------------------------------------------------------------------------------
let revoked = false;
async function call(endpoint, body = {}) {
    const res = await fetch(api + endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', Authorization: 'Bearer ' + config.token, 'User-Agent': 'ShebaFile-WhatsApp/' + VERSION },
        body: JSON.stringify(body),
        signal: AbortSignal.timeout(30_000),
    });
    if (res.status === 401) {
        revoked = true;
        throw new Error('token revoked');
    }
    const json = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(`${endpoint} ${res.status} ${json?.error?.code || json?.message || ''}`);
    return json;
}

// Reports wait in a file until the website has them, so nothing is lost when the network or the process drops.
const reportsFile = file('reports.json');
let reports = [];
try { reports = JSON.parse(fs.readFileSync(reportsFile, 'utf8')); } catch {}
// Written to a temporary file and renamed, so a crash mid-write never leaves half a file (and lost reports).
function writeJsonAtomic(target, data) {
    const tmp = target + '.tmp';
    fs.writeFileSync(tmp, JSON.stringify(data));
    fs.renameSync(tmp, target);
}
const saveReports = () => writeJsonAtomic(reportsFile, reports);
function report(id, status, error) {
    reports.push({ id, status, at: now(), ...(error ? { error: String(error).slice(0, 240) } : {}) });
    saveReports();
}
async function flushReports() {
    while (reports.length) {
        const batch = reports.slice(0, 100);
        await call('/messages/report', { reports: batch });
        reports = reports.slice(batch.length);
        saveReports();
    }
}

// WhatsApp message id → website message id, to turn ticks into delivered / read reports (kept 7 days).
const sentFile = file('sent.json');
let sent = {};
try { sent = JSON.parse(fs.readFileSync(sentFile, 'utf8')); } catch {}
function remember(waId, uuid) {
    const cutoff = now() - 7 * 86400;
    for (const [k, v] of Object.entries(sent)) if (v.t < cutoff) delete sent[k];
    sent[waId] = { id: uuid, t: now(), s: 'sent' };
    writeJsonAtomic(sentFile, sent);
}
function tick(waId, status) {
    const m = sent[waId];
    const rank = { sent: 1, delivered: 2, read: 3 };
    if (!m || rank[status] <= rank[m.s]) return;
    m.s = status;
    writeJsonAtomic(sentFile, sent);
    report(m.id, status);
}

// ---- WhatsApp -----------------------------------------------------------------------------------------------------
let sock = null;
let linked = false;     // connection open and registered
let link = { state: 'idle' };
let wantLink = false;   // the admin has the "Link WhatsApp" window open
let pairPhone = null;   // number for a pairing code instead of a QR
let codeAsked = false;
let cfg = { enabled: true, poll_seconds: 20, heartbeat_seconds: 300, send_gap_ms: 3000 };
let failures = 0;       // connections WhatsApp closed before showing a QR or linking
let retryAt = 0;        // no new connection before this time (ms), so a refusing WhatsApp is not hammered
const hasSession = () => fs.existsSync(path.join(dir, 'auth', 'creds.json'));
const proxy = config.proxy || process.env.SHEBAFILE_WA_PROXY;
const agent = proxy ? new HttpsProxyAgent(proxy) : undefined;

// WhatsApp refuses old WhatsApp Web versions (closes with 405), so use the current one: Baileys' own list, else
// web.whatsapp.com, kept for 6 hours (and fetched again after a refusal). Falls back to the built-in one.
async function waVersion(fresh = false) {
    const cache = file('wa-version.json');
    try {
        const c = JSON.parse(fs.readFileSync(cache, 'utf8'));
        if (!fresh && Array.isArray(c.version) && now() - c.at < 6 * 3600) return c.version;
    } catch {}
    for (const get of [fetchLatestBaileysVersion, fetchLatestWaWebVersion]) {
        try {
            const r = await get();
            if (r?.isLatest && Array.isArray(r.version)) {
                fs.writeFileSync(cache, JSON.stringify({ version: r.version, at: now() }));
                log('WhatsApp Web version', r.version.join('.'));
                return r.version;
            }
        } catch {}
    }
    return undefined; // Baileys' built-in version
}

async function setLink(next) {
    link = next;
    try {
        const r = await call('/whatsapp/link', { ...link, app_version: VERSION });
        applyLinkAnswer(r);
    } catch (e) { log('link report failed:', e.message); }
}
function applyLinkAnswer(r) {
    wantLink = !!r.want_link;
    pairPhone = r.pair_phone || null;
    if (r.command === 'logout') logout();
    if (r.command === 'restart' && !linked && sock) {
        // Switch between QR and pairing code: start a fresh connection.
        const old = sock;
        sock = null;
        try { old.end(undefined); } catch {}
    }
}

async function logout() {
    log('unlinking WhatsApp');
    try { await sock?.logout(); } catch {}
    sock = null;
    linked = false;
    fs.rmSync(path.join(dir, 'auth'), { recursive: true, force: true });
    await setLink({ state: 'logged_out' });
}

async function connect() {
    if (sock) return;
    const { state, saveCreds } = await useMultiFileAuthState(path.join(dir, 'auth'));
    const version = await waVersion(failures > 0);
    codeAsked = false;
    let shown = false; // this connection showed a QR / code or linked
    sock = makeWASocket({
        ...(version ? { version } : {}),
        auth: state,
        logger: quiet,
        browser: Browsers.ubuntu('ShebaFile'),
        markOnlineOnConnect: false,
        syncFullHistory: false,
        shouldSyncHistoryMessage: () => false,
        generateHighQualityLinkPreview: false,
        // Only when the host forces outgoing traffic through a proxy.
        ...(agent ? { agent } : {}),
    });
    const me = sock;
    me.ev.on('creds.update', saveCreds);

    me.ev.on('connection.update', async ({ connection, lastDisconnect, qr }) => {
        if (me !== sock) return;
        if (qr) {
            shown = true;
            failures = 0;
            if (pairPhone && !codeAsked) {
                codeAsked = true;
                try {
                    const code = await me.requestPairingCode(pairPhone.replace(/\D/g, ''));
                    await setLink({ state: 'code', code });
                } catch (e) {
                    await setLink({ state: 'error', error: 'pairing code: ' + e.message });
                }
            } else if (!pairPhone) {
                await setLink({ state: 'qr', qr });
            }
        }
        if (connection === 'open') {
            shown = true;
            failures = 0;
            linked = true;
            const phone = (me.user?.id || '').split(':')[0].split('@')[0];
            log('linked as', phone);
            await setLink({ state: 'connected', phone, name: me.user?.name || null });
        }
        if (connection === 'close') {
            linked = false;
            sock = null;
            const code = lastDisconnect?.error?.output?.statusCode;
            log('connection closed', code, lastDisconnect?.error?.message || '');
            if (code === DisconnectReason.loggedOut) {
                // Removed from WhatsApp → Linked devices on the phone: start over.
                fs.rmSync(path.join(dir, 'auth'), { recursive: true, force: true });
                await setLink({ state: 'logged_out' });
            } else if (code === DisconnectReason.connectionReplaced) {
                retryAt = Date.now() + 60_000;
                await setLink({ state: 'error', error: 'Another copy of the WhatsApp server took over this number.' });
            } else if (!shown && code !== DisconnectReason.restartRequired) {
                // Closed before any QR: refused (405 = old version, fetched again next time) or unreachable. Wait longer
                // each time (15 s … 10 min) and tell the admin from the third try, so the window does not spin forever.
                failures++;
                const wait = Math.min(600, 15 * 2 ** (failures - 1));
                retryAt = Date.now() + wait * 1000;
                const why = lastDisconnect?.error?.message || 'no answer';
                if (failures >= 3) await setLink({ state: 'error', error: `WhatsApp refused the connection (${code || ''} ${why}). Trying again in ${wait < 60 ? wait + ' seconds' : Math.round(wait / 60) + ' minutes'}.` });
            } else if (!hasSession()) {
                await setLink({ state: 'idle' }); // the QR codes ran out before anyone scanned one
            } else {
                retryAt = Date.now() + (code === DisconnectReason.restartRequired ? 500 : 5000);
            }
        }
    });

    // Ticks: two grey = delivered, blue = read (or played).
    me.ev.on('messages.update', (updates) => {
        for (const { key, update } of updates) {
            if (!key?.fromMe || update?.status == null) continue;
            if (update.status === 3) tick(key.id, 'delivered');
            if (update.status >= 4) tick(key.id, 'read');
        }
    });
    me.ev.on('message-receipt.update', (updates) => {
        for (const { key, receipt } of updates) {
            if (!key?.fromMe) continue;
            if (receipt?.readTimestamp || receipt?.playedTimestamp) tick(key.id, 'read');
            else if (receipt?.receiptTimestamp) tick(key.id, 'delivered');
        }
    });

    // Replies (and STOP) go to the website's inbox.
    me.ev.on('messages.upsert', async ({ messages, type }) => {
        if (type !== 'notify') return;
        const inbox = [];
        for (const m of messages) {
            const jid = m.key?.remoteJid || '';
            if (m.key?.fromMe || jid.endsWith('@g.us') || jid.endsWith('@broadcast') || jid.endsWith('@newsletter')) continue;
            // Newer chats use a hidden id (@lid); the phone number then comes as the "alt" id.
            const pn = jid.endsWith('@s.whatsapp.net') ? jid : (m.key?.remoteJidAlt || m.key?.participantAlt || m.key?.senderPn || '');
            const from = pn.split('@')[0].split(':')[0];
            const body = m.message?.conversation || m.message?.extendedTextMessage?.text || m.message?.buttonsResponseMessage?.selectedDisplayText || '';
            if (from && body) inbox.push({ from: '+' + from, body: body.slice(0, 2000), received_at: Number(m.messageTimestamp) || now() });
        }
        if (inbox.length) {
            try { await call('/inbox', { messages: inbox }); } catch (e) { log('inbox failed:', e.message); }
        }
    });
}

// ---- sending ------------------------------------------------------------------------------------------------------
async function sendOne(m) {
    if (m.expires_at && now() > m.expires_at) return report(m.id, 'failed', 'expired');
    const digits = String(m.to).replace(/\D/g, '');
    // The socket this send uses: the connection can drop (sock becomes null) while we wait below.
    const s = sock;
    if (!s || !linked) return; // not reported: the website releases the claim and it is sent later
    try {
        const [found] = await s.onWhatsApp(digits + '@s.whatsapp.net');
        if (!found?.exists) return report(m.id, 'failed', 'NOT_ON_WHATSAPP');
        const jid = found.jid;
        // Look like a person: show "typing…" for a moment that fits the length of the text.
        await s.presenceSubscribe(jid).catch(() => {});
        await s.sendPresenceUpdate('composing', jid).catch(() => {});
        await sleep(Math.min(6000, 1200 + m.body.length * 25));
        await s.sendPresenceUpdate('paused', jid).catch(() => {});
        if (sock !== s) {
            log('connection dropped before sending', m.id, '; it will be retried');
            return;
        }
        const res = await s.sendMessage(jid, { text: m.body });
        remember(res.key.id, m.id);
        report(m.id, 'sent');
    } catch (e) {
        if (sock !== s) {
            // Disconnected mid-send: leave it for a retry instead of marking it failed for good.
            log('send interrupted by a disconnect', m.id, e.message || '');
            return;
        }
        report(m.id, 'failed', e.message || 'send failed');
    }
}

// ---- main loop ----------------------------------------------------------------------------------------------------
let stopping = false;
for (const sig of ['SIGTERM', 'SIGINT', 'SIGHUP']) {
    process.on(sig, () => { stopping = true; setTimeout(() => process.exit(0), 3000).unref(); });
}
process.on('unhandledRejection', (e) => log('unhandled:', e?.message || e));

log('ShebaFile WhatsApp server', VERSION, 'starting for', config.server);
let lastBeat = 0;
let nextPoll = 0;
while (!stopping && !revoked) {
    if (!fs.existsSync(file('enabled'))) {
        log('switched off in the admin; stopping');
        break;
    }
    try {
        if (!sock && (hasSession() || wantLink) && Date.now() >= retryAt) await connect();

        if (!linked && !sock) {
            // Nothing to do until the admin opens "Link WhatsApp": ask every 10 seconds.
            await setLink(link.state === 'error' && wantLink ? link : { state: hasSession() ? 'starting' : 'idle' });
            await sleep(10_000);
            continue;
        }
        if (!linked) {
            // Waiting for a scan or a code: keep the admin's window fresh, stop when it is closed.
            if (!hasSession() && !wantLink && link.state !== 'starting') {
                try { sock?.end(undefined); } catch {}
                sock = null;
            }
            await sleep(5000);
            if (link.state === 'qr' || link.state === 'code') await setLink(link);
            continue;
        }

        if (now() - lastBeat >= (cfg.heartbeat_seconds || 300)) {
            const r = await call('/heartbeat', { app_version: VERSION, network: 'server', phone_number: link.phone || undefined });
            cfg = { ...cfg, ...(r.config || {}) };
            lastBeat = now();
            await setLink(link); // also picks up "unlink" from the admin
        }
        await flushReports();

        if (cfg.enabled && now() >= nextPoll) {
            const r = await call('/messages/claim', { max: 3 });
            for (const m of r.messages || []) {
                if (stopping || !linked) break;
                await sendOne(m);
                await flushReports().catch(() => {});
                // A random, human gap between messages (at least the admin's gap, 5–20 s by default).
                const gap = Math.max(cfg.send_gap_ms || 0, 5000);
                await sleep(gap + Math.random() * Math.max(15_000, gap));
            }
            nextPoll = now() + (r.next_poll_seconds || cfg.poll_seconds || 20);
        }
        await sleep(2000);
    } catch (e) {
        log('loop error:', e.message);
        await sleep(revoked ? 0 : 15_000);
    }
}
if (revoked) log('the website revoked this server\'s token; stopping');
try { sock?.end(undefined); } catch {}
try { fs.rmSync(file('worker.pid')); } catch {}
process.exit(0);
