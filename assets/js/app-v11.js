/* ==========================================================================
   Optms Rx — Core Application Shell (Stage 1)
   --------------------------------------------------------------------------
   Responsibilities:
   - Sidebar / topbar rendering from a single NAV registry
   - Global search (Ctrl+K), notifications, quick actions, profile menu
   - Toasts, confirm dialogs, printable receipts, CSV export
   - Pharmacy domain helpers (stock, batch status, expiry buckets)
   - MF.Api — backend-ready stub mapped to future PHP REST endpoints
   ========================================================================== */

window.MF = window.MF || {};

(function () {
  const MF = window.MF;
  const D = window.MF_DATA;

  /* ----------------------------------------------------------------------
     API LAYER — Stage 2 live.
     MF.Api.live = true  → fetch() against PHP REST endpoints (assets/js/config.js)
     MF.Api.live = false → offline demo mode (all data from assets/js/data.js)
     Endpoints: auth/login · bootstrap · medicines · batches · customers ·
     suppliers · payments · pos/checkout · wholesale/invoice · sales-invoices · purchase-invoices · customer-dues · supplier-dues · purchases ·
     returns/sales · returns/purchase · users · settings
     ---------------------------------------------------------------------- */
  MF.Config = window.MF_CONFIG || { backend: false, apiBase: 'api/v1' };

  /* ---------------- Offline layer (Phase A+B) ----------------
     The last live boot is mirrored into IndexedDB, so with zero internet the app
     still OPENS (service worker) and shows the REAL last-synced masters — not the
     demo catalog. Writes stay hard-blocked until Phase C (offline sale journal +
     sync) lands; the design sits in OFFLINE-POS-DESIGN.md. */
  MF.offline = false; MF.snapAt = 0; MF.netDown = false;
  /* Set when the SERVER answered with an error. A 500 is not an offline condition, and saying so
     in one place only is what let a broken bootstrap.php masquerade as "sign in with internet". */
  MF.serverError = 0; MF.failedEndpoint = '';
  MF.build = 'app-v11.pilot24';  /* printed at every boot + shown in the offline pill — if the till's console does not show this, the file on disk is not the file I sent */
  console.info('[Optms Rx] build', MF.build);
  /* navigator.onLine only reports "a network interface is up", so a router with no
     WAN (the common Indian-shop outage) leaves it true and the app would believe
     itself online. Anything we would rather not send into the void is gated on the
     verified state, not the browser's. */
  MF.isOffline = () => navigator.onLine === false || MF.netDown === true;
  const SNAP_DB = 'optms-offline', SNAP_ST = 'snap';
  MF.snapSave = async (obj) => {
    try { await MF.Off.tx('snap', 'readwrite', (st) => st.put(Object.assign({ at: Date.now() }, obj), 'boot')); }
    catch (_) { /* private mode / quota — offline viewing just won't be rich */ }
  };
  MF.snapLoad = async () => {
    try { const v = await MF.Off.tx('snap', 'readonly', (st) => st.get('boot')); return v || null; }
    catch (_) { return null; }
  };
  MF.snapClear = async () => {
    try { await MF.Off.tx('snap', 'readwrite', (st) => st.delete('boot')); } catch (_) { }
    try { if (navigator.serviceWorker && navigator.serviceWorker.controller) navigator.serviceWorker.controller.postMessage('purge'); } catch (_) { }
  };
  MF._hideOffline = function () {
    const b = document.getElementById('mf-offline');
    if (b && b.parentNode) b.parentNode.removeChild(b);
    if (MF._retryT) { clearTimeout(MF._retryT); MF._retryT = 0; }
    MF.serverError = 0; MF.failedEndpoint = '';   /* only _offlineBanner sets it again on a new failure */
  };

  /* Recover the CURRENT page without throwing away where the user was. A successful boot
     only refills MF_DATA — the dashboard had already painted from the emptied version, and
     its init does not re-run on its own. navSwap re-runs the page's own script; when the
     page is not interceptable (a till) a reload is the honest equivalent, and it is
     announced rather than silent. */
  MF.retryBoot = function (why) {
    if (MF._retrying) return Promise.resolve(false);
    MF._retrying = true;
    if (MF._retryT) { clearTimeout(MF._retryT); MF._retryT = 0; }
    MF._bootP = null;              /* boot() returns the cached promise; this forces a fresh attempt */
    return Promise.resolve(MF.boot()).then(function () {
      MF._retrying = false;
      if (MF.toast) { try { MF.toast(why === 'manual' ? 'Back online — data refreshed' : 'Connection restored — data reloaded', 'ok'); } catch (e) {} }
      /* Clean URLs give '/dashboard'; a direct hit gives '/dashboard.php'. Appending
         unconditionally produced '/dashboard.php.php' on the second, so the swap missed
         and fell through to a reload. */
      let here = location.pathname.replace(/\/+$/, '');
      if (!/\.php$/i.test(here)) here += '.php';
      let swapped = false;
      try { swapped = navSwap(here, false) !== false; } catch (e) { swapped = false; }
      if (!swapped) { try { location.reload(); } catch (e) {} }
      return true;
    }).catch(function () {
      MF._retrying = false;
      /* Failures stay visible and finite: 10s, 30s, 90s, then stop — no hammering a sick server. */
      const n = (MF._retries = (MF._retries || 0) + 1);
      if (n <= 3 && MF._offlineBanner) MF._offlineBanner(true);
      if (n <= 3) MF._retryT = setTimeout(function () { MF._retryT = 0; MF.retryBoot(); }, [10000, 30000, 90000][n - 1]);
      return false;
    });
  };

  MF._offlineBanner = function (fresh) {
    let b = document.getElementById('mf-offline');
    if (!b) {
      b = document.createElement('div');
      b.id = 'mf-offline';
      b.setAttribute('style', 'position:fixed;left:50%;transform:translateX(-50%);bottom:14px;z-index:1200;background:#12291F;color:#DFF3EC;border:1px solid #295243;border-radius:12px;padding:9px 16px;font:700 12.5px/1.45 Inter,system-ui,sans-serif;box-shadow:0 12px 30px rgba(8,20,14,.35);display:flex;gap:9px;align-items:center;max-width:92vw');
      document.body.appendChild(b);
    }
    const t = MF.snapAt ? new Date(MF.snapAt).toLocaleString() : 'an unknown time';
    b.innerHTML = '<span style="width:8px;height:8px;border-radius:50%;background:' + (fresh ? '#E5484D' : '#F0B429') + ';flex:none"></span>'
      + '<span>' + (fresh
        ? 'OFFLINE \u00b7 no synced data on this device \u00b7 nothing can be billed until the connection returns'
        : 'OFFLINE \u00b7 data synced ' + t + ' \u00b7 billing &amp; saves disabled until the connection returns')
      + (MF.serverError
        ? ' \u00b7 <b>SERVER ERROR ' + MF.serverError + (MF.failedEndpoint ? ' on ' + MF.failedEndpoint : '')
          + '</b> \u00b7 the server answered, so this is not your connection'
        : '')
      + '<a href="#" id="mf-retry" style="margin-left:10px;text-decoration:underline">Retry now</a></span>';
  };
  /* One retry is cheap and it is the difference between "blank until you think of
     refreshing" and "it came back by itself". */
  document.addEventListener('click', function (e) {
    const a = e.target && e.target.closest ? e.target.closest('#mf-retry') : null;
    if (!a) return;
    e.preventDefault();
    if (MF.toast) { try { MF.toast('Reconnecting…', 'info'); } catch (x) {} }
    MF.retryBoot('manual');
  });
  if ('serviceWorker' in navigator && location.protocol === 'https:') {
    window.addEventListener('load', () => {
      navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => { /* not deployed yet — fine */ });
      if (!document.querySelector('link[rel=manifest]')) {
        const l = document.createElement('link'); l.rel = 'manifest'; l.href = 'manifest.json';
        document.head.appendChild(l);
      }
    });
  }
  window.addEventListener('online', async () => {
    try { await MF.Off.sync(); } catch (_) { }
    if (MF.offline) location.reload();
  });

  /* ---------------- Phase C — offline billing engine ----------------
     While the store is offline AND an owner-armed ticket is valid, retail sales
     are journalled in IndexedDB (never silently lost, never half-posted) and the
     till keeps trading. Sync replays them through the store's own sales API.
     PINs are verified locally via PBKDF2 against a hash the server only ever
     saw as a hash. Full contract: OFFLINE-POS-DESIGN.md §3.5 + §5. */
  MF.Off = {
    armed: false, unlocked: false, syncing: false, ticket: null, claims: null,
    deviceId: '', attempt: 0, timer: null, db: null,
    async open() {
      if (this.db) return this.db;
      this.db = await new Promise((res, rej) => {
        if (!('indexedDB' in window)) { rej(new Error('no idb')); return; }
        const r = indexedDB.open(SNAP_DB, 2);
        r.onupgradeneeded = () => { const dbs = r.result; if (!dbs.objectStoreNames.contains('snap')) dbs.createObjectStore('snap'); ['journal', 'meta'].forEach((n) => { if (!dbs.objectStoreNames.contains(n)) dbs.createObjectStore(n); }); };
        r.onsuccess = () => res(r.result); r.onerror = () => rej(r.error || new Error('idb'));
      });
      return this.db;
    },
    async tx(store, mode, fn) {
      const db = await this.open();
      return new Promise((res, rej) => {
        const t = db.transaction(store, mode);
        const r = fn(t.objectStore(store));
        t.oncomplete = () => res(r && 'result' in r ? r.result : undefined);
        t.onerror = t.onabort = () => rej(t.error);
      });
    },
    getMeta(k) { return this.tx('meta', 'readonly', (s) => s.get(k)).catch(() => undefined); },
    setMeta(k, v) { return this.tx('meta', 'readwrite', (s) => s.put(v, k)).catch(() => { }); },
    async ensureDeviceId() { // NB: name must not clash with the deviceId property (object-literal dup key bug fixed 2026-11-02)
      if (this.deviceId) return this.deviceId;
      let id = await this.getMeta('deviceId');
      if (!id) {
        const buf = new Uint8Array(5);
        (window.crypto && crypto.getRandomValues ? crypto.getRandomValues(buf) : buf.forEach((_, i) => { buf[i] = Math.floor(Math.random() * 256); }));
        id = 'DEV-' + Array.from(buf).map((b) => b.toString(16).padStart(2, '0')).join('').toUpperCase();
        await this.setMeta('deviceId', id);
      }
      return (this.deviceId = id);
    },
    rows() { return this.tx('journal', 'readonly', (s) => s.getAll()).catch(() => []); },
    parseTicket(t) {
      try {
        const b64 = String(t).split('.')[0].replace(/-/g, '+').replace(/_/g, '/');
        return JSON.parse(decodeURIComponent(escape(atob(b64))));
      } catch (_) { return null; }
    },
    async derivePin(saltHex, pin) {
      if (!(window.crypto && crypto.subtle)) return '';
      try {
        const salt = Uint8Array.from(String(saltHex).match(/../g) || [], (h) => parseInt(h, 16));
        const k = await crypto.subtle.importKey('raw', new TextEncoder().encode(String(pin)), 'PBKDF2', false, ['deriveBits']);
        const bits = await crypto.subtle.deriveBits({ name: 'PBKDF2', salt, iterations: 120000, hash: 'SHA-256' }, k, 256);
        return Array.from(new Uint8Array(bits)).map((b) => b.toString(16).padStart(2, '0')).join('');
      } catch (_) { return ''; }
    },
    async bootOnline() {
      try {
        const d = await this.ensureDeviceId();
        const res = await MF.Api.get('offline.php?d=' + encodeURIComponent(d));
        const data = (res && res.data) || {};
        if (data.policy) { D.offlinePolicy = data.policy; await this.setMeta('offlinePolicy', data.policy); }
        this.ticket = data.ticket || null;
        await this.setMeta('ticket', this.ticket || '');
        const rows = await this.rows();
        if (rows.length) { await this.sync(); }
      } catch (_) { /* old deploy without the endpoint — offline billing stays off */ }
    },
    async bootOffline() {
      let pol = D.offlinePolicy || (await this.getMeta('offlinePolicy'));
      if (pol && !pol.enabled) return this._refuse('policy_off');
      let t = this.ticket;
      if (!t) { t = await this.getMeta('ticket'); }
      if (!t) return this._refuse('no_ticket');
      const cl = this.parseTicket(t);
      if (!cl) return this._refuse('ticket_unreadable');
      const d = await this.ensureDeviceId().catch(() => '');
      if (!d) return this._refuse('no_device_id');
      if (cl.d !== d) return this._refuse('ticket_device_mismatch', 'ticket=' + cl.d + ' this=' + d);
      if (Number(cl.exp) * 1000 < Date.now()) return this._refuse('ticket_expired', new Date(Number(cl.exp) * 1000).toLocaleString());
      const ageH = MF.snapAt ? (Date.now() - MF.snapAt) / 36e5 : Infinity;
      const maxH = pol ? (Number(pol.snapMaxH) || 72) : 72;
      if (ageH > maxH) return this._refuse('snapshot_stale', ageH.toFixed(1) + 'h > ' + maxH + 'h');
      this.ticket = t; this.claims = cl; this.armed = true; this.refused = '';
      this.unlocked = sessionStorage.getItem('mf-off-ok') === '1';
    },
    /* Offline arming is deliberately strict, so every refusal is named: a till
       that cannot bill offline must say exactly why instead of going silent. */
    _refuse(code, detail) {
      this.armed = false; this.refused = code; this.refuseDetail = detail || '';
      try { console.warn('[Optms Rx] offline billing not armed:', code, detail || ''); } catch (_) { }
      try { this.paint(); } catch (_) { }
      return false;
    },
    refuseMsg() {
      /* A server error is not a missing ticket, and "sign in once with internet" is the wrong
         advice when the internet is fine and the endpoint is failing. Checked FIRST because this
         message is what a fresh account actually sees. */
      if (window.MF && MF.serverError) {
        return 'SERVER ERROR ' + MF.serverError + (MF.failedEndpoint ? ' on ' + MF.failedEndpoint : '')
          + ' - the server is reachable but failing, this is not your connection';
      }
      const m = { policy_off: 'offline billing is switched off by the owner',
        no_ticket: 'no offline ticket on this machine yet - sign in once with internet',
        ticket_unreadable: 'offline ticket is unreadable - re-pair this counter',
        no_device_id: 'device id unavailable - storage blocked (private window?)',
        ticket_device_mismatch: 'ticket was issued for a different counter - re-pair on this browser',
        ticket_expired: 'offline ticket expired - sign in once with internet to renew',
        snapshot_stale: 'last synced data is too old - sign in once with internet to refresh' };
      return (m[this.refused] || this.refused || 'offline billing unavailable') + (this.refuseDetail ? ' (' + this.refuseDetail + ')' : '');
    },
    async replayJournal() {
      const rows = await this.rows();
      rows.forEach((e) => { try { this.applyDelta(e); } catch (_) { } });
    },
    applyDelta(e) {
      const p = (e && e.payload) || {};
      (p.items || []).forEach((it) => {
        const b = (D.batches || []).find((x) => String(x.id) === String(it.batchId));
        if (b) b.qty = Math.max(0, (Number(b.qty) || 0) - (Number(it.qty) || 0));
      });
      const due = Number((e.meta && e.meta.due) || 0);
      if (due > 0 && p.customerId) {
        const c = (D.customers || []).find((x) => String(x.id) === String(p.customerId));
        if (c) c.due = Math.round(((Number(c.due) || 0) + due) * 100) / 100;
      }
    },
    async capture(payload) {
      if (!this.armed) return null;
      if (!MF.isOffline()) throw new Error('Offline capture refused while the server is reachable.');
      if (!this.unlocked && sessionStorage.getItem('mf-off-ok') !== '1') return null;
      let rows, seq, inv;
      try {
        rows = await this.rows();
        seq = (await this.getMeta('seq')) || 0;
        seq += 1; await this.setMeta('seq', seq);
        const short = (this.deviceId || '').replace(/^DEV-?/, '');
        inv = 'OFF-' + short + '-' + new Date().toISOString().slice(2, 10).replace(/-/g, '') + '-' + String(seq).padStart(4, '0');
      } catch (_) { return null; }
      const meta = (payload && payload._meta) || {};
      const grand = Math.round((Number(meta.grandTotal) || 0) * 100) / 100;
      const cap = Number((this.claims || {}).mb || 0);
      if (cap > 0 && grand > cap) { throw new Error('Offline bills are capped at ' + MF.fmt(cap) + ' per policy — finish this one online.'); }
      if ((payload || {}).paymentMode === 'credit' && !(Number((this.claims || {}).cc) === 1)) { throw new Error('Credit sales are switched off for offline billing by the owner.'); }
      const entry = { clientKey: (this.deviceId || 'DEV') + '-' + seq, at: Date.now(), kind: 'sale', payload, meta: { grandTotal: grand, due: Math.round((Number(meta.due) || 0) * 100) / 100, invoiceNo: inv } };
      try { await this.tx('journal', 'readwrite', (s) => s.put(entry, entry.clientKey)); } catch (_) { return null; }
      try { this.applyDelta(entry); } catch (_) { }
      return { ok: true, offline: true, invoiceNo: inv, grandTotal: grand, balanceDue: entry.meta.due };
    },
    async sync() {
      if (this.syncing || navigator.onLine === false) return;
      const rows = await this.rows();
      if (!rows.length) return;
      this.syncing = true;
      try {
        const d = await this.ensureDeviceId();
        const t = await this.getMeta('ticket') || this.ticket || '';
        const res = await MF.Api.post('offline-sync.php', { device: d, ticket: t, entries: rows.map((e) => ({ clientKey: e.clientKey, kind: e.kind, payload: e.payload, meta: e.meta })) });
        const rs = ((res && res.data) || {}).results || [];
        let applied = 0, held = 0;
        for (const r of rs) {
          if (r.status === 'applied' || r.status === 'dup' || r.status === 'voided') {
            try { await this.tx('journal', 'readwrite', (s) => s.delete(r.clientKey)); } catch (_) { }
            if (r.status === 'applied') applied += 1;
          } else { held += 1; }
        }
        const left = rows.length - applied - held;
        if (applied) { MF.toast(applied + ' offline sale(s) synced' + (held ? ' · ' + held + ' waiting for owner approval on Offline Billing' : ''), held ? 'warn' : 'success', 'Offline sync'); this.attempt = 0; }
        const gone = rows.length;
        const still = (await this.rows()).length;
        if (still && navigator.onLine !== false) { this.scheduleRetry(); }
        else if (applied) { setTimeout(() => location.reload(), 600); }
        else if (left > 0 && still < gone) { this.scheduleRetry(); }
      } catch (err) {
        this.scheduleRetry();
      } finally { this.syncing = false; }
    },
    scheduleRetry() {
      clearTimeout(this.timer);
      this.attempt = (this.attempt || 0) + 1;
      this.timer = setTimeout(() => { this.sync(); }, Math.min(900000, 30000 * Math.pow(2, this.attempt)));
    },
    async countLabel() {
      const rows = await this.rows();
      return rows.length ? ' · ' + rows.length + ' queued' : '';
    },
    async paint() {
      if (!MF.isOffline()) return;
      const label = 'OFFLINE';
      let b = document.getElementById('mf-offline');
      if (!b) { b = document.createElement('div'); b.id = 'mf-offline'; b.setAttribute('style', 'position:fixed;left:50%;transform:translateX(-50%);bottom:14px;z-index:1200;background:#12291F;color:#DFF3EC;border:1px solid #295243;border-radius:12px;padding:9px 16px;font:700 12.5px/1.45 Inter,system-ui,sans-serif;box-shadow:0 12px 30px rgba(8,20,14,.35);display:flex;gap:9px;align-items:center;max-width:92vw'); document.body.appendChild(b); }
      const n = (await this.rows()).length;
      if (!this.armed) {
        b.innerHTML = '<span style="width:8px;height:8px;border-radius:50%;background:#F0B429;flex:none"></span><span>OFFLINE \u00b7 ' + MF.esc(this.refuseMsg()) + '</span><button id="mfOffBtn" style="border:1px solid #F0B429;background:transparent;color:#F7DFA5;border-radius:8px;padding:4px 10px;font:inherit;cursor:pointer">Retry</button>';
        const rb = document.getElementById('mfOffBtn');
        if (rb) rb.addEventListener('click', () => { Promise.resolve(this.bootOffline()).then(() => this.replayJournal()).then(() => this.paint()); });
        return;
      }
      if (!this.unlocked) {
        b.innerHTML = '<span style="width:8px;height:8px;border-radius:50%;background:#34B399;flex:none"></span><span>OFFLINE BILLING READY · sign in to this till to start' + (n ? ' · ' + n + ' queued' : '') + '</span><button id="mfOffBtn" style="border:1px solid #34B399;background:transparent;color:#9FE8D7;border-radius:8px;padding:4px 10px;font:inherit;cursor:pointer">Unlock</button>';
      } else {
        b.innerHTML = '<span style="width:8px;height:8px;border-radius:50%;background:#34B399;flex:none"></span><span>OFFLINE BILLING ON · saved on device' + (n ? ' · ' + n + ' queued for sync' : '') + '</span>';
      }
      const btn = document.getElementById('mfOffBtn');
      if (btn) btn.addEventListener('click', () => this.gate());
      b.insertAdjacentHTML('beforeend', '<span style="opacity:.45;font-size:10px;margin-left:4px">' + (MF.build || '?') + '</span>');
    },
    gate() {
      if (document.getElementById('mf-offgate')) return;
      const card = document.createElement('div');
      card.id = 'mf-offgate';
      card.setAttribute('style', 'position:fixed;inset:0;z-index:1210;background:rgba(8,20,14,.55);display:flex;align-items:center;justify-content:center');
      const cl = this.claims || {};
      const who = (D.users || []).find((u) => String(u.id) === String(cl.u || ''));
      card.innerHTML = '<div style="background:#fff;border-radius:16px;padding:22px 24px;min-width:300px;box-shadow:0 24px 60px rgba(8,20,14,.45);font-family:Inter,system-ui,sans-serif">'
        + '<h6 style="margin:0 0 2px;font-size:.95rem;font-weight:800;color:#12291F">Continue offline as ' + MF.esc((who && who.name) || 'this till') + '</h6>'
        + '<p style="margin:0 0 12px;font-size:.78rem;color:#8b9bb0">Store PIN unlocks offline billing · expires ' + new Date((Number(cl.exp) || 0) * 1000).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) + '</p>'
        + '<input id="mfOffPin" type="password" inputmode="numeric" autocomplete="off" maxlength="8" placeholder="••••" style="width:100%;border:1px solid #e3ebf4;border-radius:10px;padding:10px 12px;font-size:1rem;letter-spacing:.3em;text-align:center;outline:0">'
        + '<div style="display:flex;gap:8px;margin-top:12px;justify-content:flex-end"><button id="mfOffNo" style="border:1px solid #e3ebf4;background:#fff;border-radius:9px;padding:7px 14px;font-weight:700;font-size:.8rem;cursor:pointer;color:#516278">Later</button>'
        + '<button id="mfOffYes" style="border:0;background:#176B5B;color:#fff;border-radius:9px;padding:7px 16px;font-weight:800;font-size:.8rem;cursor:pointer">Unlock</button></div>'
        + '<p id="mfOffMsg" style="margin:8px 0 0;font-size:.72rem;color:#B02A37;min-height:1em"></p></div>';
      document.body.appendChild(card);
      const inp = card.querySelector('#mfOffPin');
      inp.focus();
      const done = () => { card.remove(); try { this.paint(); } catch (_) { } };
      card.querySelector('#mfOffNo').addEventListener('click', done);
      card.addEventListener('click', (e) => { if (e.target === card) done(); });
      const submit = async () => {
        const fails = Number(sessionStorage.getItem('mf-off-fail') || 0);
        if (fails >= 5) { card.querySelector('#mfOffMsg').textContent = 'Too many tries — offline unlock locked until the next online sign-in.'; return; }
        const ok = await this.unlock(inp.value);
        if (ok) { sessionStorage.removeItem('mf-off-fail'); done(); MF.toast('Offline billing unlocked — bills will queue and sync automatically.', 'success', 'Offline'); this.paint(); return; }
        sessionStorage.setItem('mf-off-fail', String(fails + 1));
        card.querySelector('#mfOffMsg').textContent = 'Wrong PIN (' + (fails + 1) + '/5).';
        inp.value = ''; inp.focus();
      };
      card.querySelector('#mfOffYes').addEventListener('click', submit);
      inp.addEventListener('keydown', (e) => { if (e.key === 'Enter') submit(); });
    },
    async unlock(pin) {
      const cl = this.claims;
      if (!cl || !cl.s || !cl.h) return false;
      const got = await this.derivePin(cl.s, pin);
      const ok = got && got === String(cl.h).toLowerCase();
      if (ok) { this.unlocked = true; sessionStorage.setItem('mf-off-ok', '1'); }
      return !!ok;
    },
  };

  MF.Api = {
    live: !!MF.Config.backend,
    base: MF.Config.apiBase || 'api/v1',
    async request(path, method = 'GET', payload = null) {
      if (!this.live) return { ok: true, demo: true, data: null };
      if (method !== 'GET' && MF.isOffline()) {
        if (path === 'sales.php' && MF.Off) {
          const jr = await MF.Off.capture(payload);
          if (jr) return jr;
        }
        throw new Error('Offline \u2014 this change needs the internet. Nothing was saved.');
      }
      const res = await fetch(this.base + '/' + path, {
        method,
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'fetch' },
        credentials: 'same-origin',
        body: payload ? JSON.stringify(payload) : undefined,
      });
      if (res.status === 401) {
        if (!onLoginPage()) location.replace('login.php');
        throw new Error('Session expired');
      }
      let json = {};
      try { json = await res.json(); } catch (_) { /* non-JSON response */ }
      if (!res.ok || !json.ok) throw new Error(json.error || 'Request failed (HTTP ' + res.status + ')');
      return json;
    },
    get(p) { return this.request(p, 'GET'); },
    post(p, b) { return this.request(p, 'POST', b); },
    put(p, b) { return this.request(p, 'PUT', b); },
    del(p) { return this.request(p, 'DELETE'); },
  };

  /* Fill medicine fields bootstrap may omit. medicines.php is the save contract. */
  const MEDICINE_FIELDS = ['name', 'generic', 'brandRef', 'composition', 'category', 'manufacturer', 'hsn', 'gst', 'gstSource', 'gstExplicit', 'unit', 'form', 'packSize', 'packQty', 'subUnit', 'allowLoose', 'mrp', 'purchaseRate', 'retailRate', 'wholesaleRate', 'minStock', 'reorderLevel', 'schedule', 'rxRequired', 'barcode', 'genericGroup', 'genericGroupId', 'substitutes', 'expiryAlertDays', 'boxQty', 'boxUnit', 'rack', 'defaultDiscount', 'discountType', 'batchNo', 'openingQty', 'expiry', 'status'];
  function mergeMedicineCatalog(data, json) {
    const rows = json && Array.isArray(json.data) ? json.data : null;
    if (!rows || !Array.isArray(data.medicines)) return;
    const byId = new Map(rows.filter((m) => m && m.id != null && m.name != null).map((m) => [String(m.id), m]));
    if (!byId.size) return;
    data.medicines.forEach((m) => {
      const row = byId.get(String(m.id));
      if (!row) return;
      MEDICINE_FIELDS.forEach((k) => { if (Object.prototype.hasOwnProperty.call(row, k)) m[k] = row[k]; });
    });
    rows.forEach((m) => {
      if (m && m.id != null && m.name != null && !data.medicines.some((x) => String(x.id) === String(m.id))) data.medicines.unshift(m);
    });
    const batches = Array.isArray(json.batches) ? json.batches : [];
    if (batches.length && Array.isArray(data.batches)) {
      batches.forEach((b) => {
        if (!b || b.medId == null || b.batchNo == null) return;
        const idx = data.batches.findIndex((x) => String(x.medId) === String(b.medId) && String(x.batchNo) === String(b.batchNo));
        if (idx >= 0) Object.assign(data.batches[idx], b);
        else data.batches.push(b);
      });
    }
  }
  MF.mergeMedicineCatalog = mergeMedicineCatalog;

  /* Repair pass, run after every data source writes MF_DATA. chrome and pos.js read
     D.notifications / D.batches / D.medicines directly, without a guard, so an absent
     list must be impossible rather than a page-wide crash. */
  const REQUIRED_LISTS = ['medicines', 'batches', 'customers', 'suppliers', 'notifications',
    'salesInvoices', 'purchaseInvoices', 'categories', 'manufacturers', 'doctors', 'users', 'prescriptions'];
  function ensureLists() {
    REQUIRED_LISTS.forEach(function (k) { if (!Array.isArray(D[k])) D[k] = []; });
  }
  MF.ensureLists = ensureLists;
  /* Immediately, not only after boot: renderTopbar()/renderSidebar() run on
     DOMContentLoaded, which is BEFORE the first API reply. If a list was missing
     from MF_DATA at that moment, the whole shell died before it ever drew. */
  ensureLists();

  /* Which catalog groups a page can actually change. MF.rehydrate(scope) uses
     this so that adding a supplier at the till does not re-download every
     medicine in the shop. Unknown page = full refresh, never a guess. */
  const REHYDRATE_GROUPS = {
    'customers.php': ['customers'], 'customer-dues.php': ['customers'],
    'suppliers.php': ['suppliers'], 'supplier-dues.php': ['suppliers'],
    /* purchase.php:360/460 rehydrate only after the inline "add supplier" box. */
    /* purchase.php:572 posts a purchase — its own toast says "stock updated for N
       batch(es)" — so batches and supplier dues both move. :460 is the inline
       "add supplier" box. */
    'purchase.php': ['suppliers', 'batches', 'medicines'],
    'purchase-invoices.php': ['suppliers', 'batches'],
    'doctors.php': ['doctors'],
    'categories.php': ['categories'], 'manufacturers.php': ['manufacturers'],
    /* retail-pos.php:813/841 rehydrate after capturing a doctor or a walk-in
       patient mid-sale. Neither touches the medicine master, so the catalog and
       the batches must NOT be re-read at the counter. */
    /* retail-pos.php posts the sale through pos.js, and pos.js:3026 awaits rehydrate
       with the comment "refresh D.batches so stock levels are current". Stock MUST come
       back from this call, so batches and medicines belong here even though the capture
       modals (813/841) only needed doctors/customers. Still much lighter than a full
       bootstrap: no suppliers, no purchase/sale aggregates, no settings. */
    'retail-pos.php': ['medicines', 'batches', 'customers'],
    /* wholesale-billing.php:513 adds a dealer, :1051 posts the whole invoice and then
       render()s — so stock has to be re-read here too. */
    'wholesale-billing.php': ['medicines', 'batches', 'customers'],
    'sales-return.php': ['customers'], 'payments.php': ['customers', 'suppliers'],
    'cash-book.php': ['store'], 'settings.php': ['store'],
    /* medicine-master.php saves a medicine (1986/2315), edits batches (2279/2539/2678)
       and deletes a medicine (2315) — categories and manufacturers are what a new
       medicine can auto-create. Deliberately NOT doctors/suppliers/store. */
    'medicine-master.php': ['medicines', 'batches', 'categories', 'manufacturers'],
  };

  /* data.js is the Stage-1 demo catalog (Dolo, Paracetamol, fake customers). It
     is still loaded by every page on purpose, so offline demo mode keeps working.
     But in backend mode it must never be mistaken for the shop's real stock: a
     till that booted with no server AND no synced snapshot used to sit there with
     26 fake medicines in the picker and MF.offline still false, so the offline
     guards never armed and the sale looked completely normal. */
  const DEMO_KEYS = ['medicines', 'batches', 'customers', 'suppliers', 'doctors', 'categories',
    'manufacturers', 'users', 'salesInvoices', 'purchaseInvoices', 'notifications', 'auditLogs'];
  function stripDemoCatalog(reason) {
    if (!MF.Config || !MF.Config.backend) return false;   // demo mode: leave it alone
    let had = false;
    DEMO_KEYS.forEach(function (k) {
      const v = D[k];
      if (Array.isArray(v) && v.length) had = true;
      D[k] = Array.isArray(v) ? [] : v;
    });
    if (had) {
      console.warn('[Optms Rx] demo catalog cleared (' + reason + ') — nothing is billable until the server or a synced snapshot answers.');
    }
    return had;
  }

  /* Hydrate MF_DATA from the backend once (shape-compatible with data.js).
     Every page awaits MF.boot() before rendering; call MF.rehydrate() after
     any mutation to pull fresh server state. */
  MF.boot = function () {
    if (!MF.Api.live) return Promise.resolve(window.MF_DATA);
    if (!MF._bootP) {
      MF._bootP = (async () => {
        /* navigator.onLine only says "an interface is up", so a router with no
           WAN still reports true: the no-store read below is the real test. */
        if (navigator.onLine === false) throw new Error('sw-cached-boot');
        /* ONE no-store bootstrap read. It is both the payload and the proof that
           the server is genuinely there. It used to be fetched twice — once
           through the service worker's API cache and then again with no-store to
           verify — which put the entire catalogue on the critical path twice
           before the menu could paint. */
        let res;
        try {
          const live = await fetch(MF.Api.base + '/bootstrap.php', {
            cache: 'no-store',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'fetch' },
            credentials: 'same-origin',
          });
          if (live && live.status === 401) {
            navCacheClear();
            if (!onLoginPage()) location.replace('login.php');
            throw new Error('Session expired');
          }
          if (!live || !live.ok) {
            /* Reproduced live: a new client's bootstrap.php returned 500 (it joins
               generic_groups, a table nothing in the migrations creates) and the UI told the user
               to "sign in once with internet" while their connection was fine. Keep the status. */
            MF.serverError = (live && live.status) ? Number(live.status) : 0;
            MF.failedEndpoint = 'bootstrap.php';
            throw new Error(MF.serverError ? 'server-error' : 'probe-unreachable');
          }
          res = await live.json();
        } catch (e) {
          if (e && e.message === 'Session expired') throw e;
          MF.netDown = true;
          throw new Error('no-live-server');
        }
        Object.assign(window.MF_DATA, (res && res.data) || {});
        ensureLists();
        /* whoami + permissions + nav-state fly together: one round trip
           instead of three in series. */
        const [wr, pr, nr] = await Promise.all([
          MF.Api.get('whoami.php').catch(() => null),
          MF.Api.get('role-permissions.php?mine=1').catch(() => null),
          MF.Api.get('nav-state.php').catch(() => null),
        ]);
        MF._me = (wr && wr.data) || {};
        MF._prms = (pr && pr.data) || [];
        MF._feats = ((nr && nr.data) || {}).features || null;
        MF.snapSave({ data: window.MF_DATA, feats: MF._feats, prms: MF._prms, me: MF._me });
        navCacheSave();
        /* The catalogue merge is NOT a gate any more. bootstrap.php already carries
           medicines, batches and stock; medicines.php only tops up the fields
           bootstrap omits (form, substitutes, rack, discount columns) plus any row
           bootstrap filtered out. Every screen reads MF_DATA.medicines live at paint
           time, so nothing needs re-rendering when it lands: the whole medicine
           catalogue used to be the largest thing the browser waited for on every
           single navigation, and it no longer is. */
        MF.Api.get('medicines.php')
          .then((extra) => {
            if (!extra) { return; }
            mergeMedicineCatalog(window.MF_DATA, extra);
            return MF.snapSave({ data: window.MF_DATA, feats: MF._feats, prms: MF._prms, me: MF._me });
          })
          .catch(() => {});
        MF.Off.bootOnline();
        /* A boot that SUCCEEDS clears the offline state. Before this, MF.offline and
           MF.netDown were only ever set true here (525/536) and reset at module load (33),
           so a session whose FIRST boot failed stayed flagged "offline" forever even after
           every later request worked: the banner kept saying billing was disabled and
           nothing repainted the dashboard the failed boot had emptied at 539. That is the
           user's report — blank dashboard, fetches everything after a refresh — because a
           refresh is the only thing that ever reached line 33. */
        MF.offline = false; MF.netDown = false; MF.snapAt = Date.now();
        MF._hideOffline && MF._hideOffline();
        return window.MF_DATA;
      })()
        .catch(async (e) => {
          MF._bootP = null;
          if (e.message === 'Session expired') throw e; // redirect already issued
          const snap = await MF.snapLoad();
          if (snap && snap.data) {
            MF.offline = true; MF.snapAt = Number(snap.at) || 0;
            Object.assign(window.MF_DATA, snap.data);
            ensureLists();
            if (snap.feats !== undefined) MF._feats = snap.feats;
            if (snap.prms) MF._prms = snap.prms;
            if (snap.me) MF._me = snap.me;
            MF._offlineBanner();
            Promise.resolve(MF.Off.bootOffline()).then(() => MF.Off.replayJournal()).then(() => MF.Off.paint()).catch(() => { });
          } else if (MF.Config && MF.Config.backend) {
            /* No snapshot to fall back on. Say so and make it true: offline,
               nothing synced, nothing billable, and the demo catalog gone. */
            MF.offline = true; MF.netDown = true; MF.snapAt = 0;
            stripDemoCatalog('no server, no snapshot');
            ensureLists();
            D.dashboard = { stockValue: 0 };
            MF._offlineBanner(true);
            Promise.resolve(MF.Off.bootOffline()).catch(() => { });
          }
          console.warn('[Optms Rx] Backend unreachable —', (snap && snap.data) ? 'serving last synced data (offline).' : 'offline with no snapshot; demo data only.', e.message);
          return window.MF_DATA;
        });
    }
    return MF._bootP;
  };
  /* MF.rehydrate(scope) — refresh after a write.
     No scope (or true): the original full boot refetch, exactly as before.
     A group list, or nothing given on a page that REHYDRATE_GROUPS knows: only
     those groups are re-read, through api/v1/refresh.php. The refresh is always
     AWAITED and still comes from the server, so a page that renders right after
     it still gets real server ids and any cascade a delete caused — the only
     thing that stops is re-downloading the entire medicine catalog to learn that
     one supplier was added. */
  MF.rehydrate = function (scope) {
    const groups = scope === true ? null
      : Array.isArray(scope) ? scope
        : (scope && typeof scope === 'object') ? Object.keys(scope)
          : (REHYDRATE_GROUPS[navKey(location.href) + '.php'] || REHYDRATE_GROUPS[navKey(location.href)] || null);
    if (!groups || !MF._bootP) { MF._bootP = null; return MF.boot(); }
    if (MF.offline) { return MF._bootP.then(function () { return window.MF_DATA; }); }
    MF._bootP = MF._bootP
      .then(function () {
        return MF.Api.get('refresh.php?groups=' + encodeURIComponent(groups.join(',')));
      })
      .then(function (res) {
        const d = (res && res.data) || null;
        if (!d || !Array.isArray(d.refreshedGroups) || !d.refreshedGroups.length) {
          MF._bootP = null; return MF.boot();
        }
        /* Only overwrite a list the server ACTUALLY sent. If a group is missing from
           the reply, assigning undefined here would blank the POS mid-sale and blow up
           on the very next D.batches.find(...) — far worse than a stale list. */
        d.refreshedGroups.forEach(function (k) {
          if (k === 'refreshedGroups' || !Object.prototype.hasOwnProperty.call(d, k)) return;
          if (Array.isArray(window.MF_DATA[k]) && !Array.isArray(d[k])) {
            console.warn('[Optms Rx] refresh skipped "' + k + '": server sent ' + d[k]);
            return;
          }
          if (d[k] === undefined || d[k] === null) return;
          window.MF_DATA[k] = d[k];
        });
        ensureLists();
        /* Awaited: an offline load reads this snapshot, and a save that raced past
           it could leave the till with the previous catalog. */
        return MF.snapSave({ data: window.MF_DATA, feats: MF._feats, prms: MF._prms, me: MF._me })
          .then(function () { return window.MF_DATA; });
      })
      .catch(function () { MF._bootP = null; return MF.boot(); });
    return MF._bootP;
  };

  /* Platform feature key for a sidebar label — must equal MenuGate::featKey()
     and the CLIENT_FEATURE_GROUPS slugs: lowercase, non-alphanumerics → '_'. */
  MF._featKey = (l) => 'menu_' + String(l).toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');

  /* Menu permission gate — matrix lives in Settings → Roles & Permissions.
     Owner/Admin or privileged roles: full access. Unconfigured menu: allowed
     (fail-open) — a menu is only hidden once an admin has explicitly unticked it. */
  MF.menuAllowed = function (label) {
    if (MF._feats && MF._feats[MF._featKey(label)] === false) return false; // super-admin kill-switch — binds owners too
    const me = MF._me;
    if (!me) return true;
    const role = String(me.role || '');
    if (me.privileged === true || /owner|admin/i.test(role)) return true;
    if (!Array.isArray(MF._prms)) return true;
    const row = MF._prms.find((r) => String(r.role).toLowerCase() === role.toLowerCase()
      && String(r.module).toLowerCase() === String(label).toLowerCase());
    if (!row) return true;
    return !!Number(row.allowed);
  };

  /* ---------------- Formatting & date helpers ---------------- */
  MF.fmt = (n, dec = 0) =>
    '₹' + Number(n || 0).toLocaleString('en-IN', { minimumFractionDigits: dec, maximumFractionDigits: dec });
  MF.num = (n) => Number(n || 0).toLocaleString('en-IN');
  MF.today = () => new Date().toISOString().slice(0, 10);
  // Accepts 'YYYY-MM-DD', 'YYYY-MM-DD HH:MM:SS' (MySQL timestamps), ISO strings,
  // Date objects and epoch numbers — and NEVER returns "Invalid Date".
  MF.parseDate = (v) => {
    if (v === null || v === undefined || v === '') return null;
    if (v instanceof Date) return isNaN(v) ? null : v;
    let d;
    if (typeof v === 'number') { d = new Date(v < 1e12 ? v * 1000 : v); }
    else {
      const s = String(v).trim();
      const iso = s.includes('T') ? s : (s.includes(' ') ? s.replace(' ', 'T') : s + 'T00:00:00');
      d = new Date(iso);
    }
    return isNaN(d) ? null : d;
  };
  MF.fmtDate = (v) => {
    const d = MF.parseDate(v);
    return d ? d.toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' }) : '—';
  };
  MF.fmtDateTime = (v) => {
    const d = MF.parseDate(v);
    return d ? d.toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' }) + ' · '
             + d.toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' }) : '—';
  };
  /* Stored time -> 12-hour clock with seconds ("4:35:12 PM"). Accepts "HH:MM",
     "HH:MM:SS" or a full datetime; returns '' when there is no time at all, so a
     date-only column never gets a fabricated midnight. */
  MF.clock = (v) => {
    const m = String(v == null ? '' : v).trim()
      .match(/^(?:\d{4}-\d{2}-\d{2}[ T])?(\d{1,2}):(\d{2})(?::(\d{2}))?$/);
    if (!m) return '';
    let h = Number(m[1]);
    if (!Number.isFinite(h) || h > 23) return '';
    const ap = h >= 12 ? 'PM' : 'AM';
    h = h % 12 || 12;
    return h + ':' + m[2] + ':' + (m[3] || '00') + ' ' + ap;
  };
  /* Small neutral label, e.g. which book a payment came from. */
  MF.tag = (txt) => '<span class="badge text-bg-light border" style="font-weight:600">' + MF.esc(String(txt == null ? '' : txt)) + '</span>';
  MF.fmtMonthYear = (v) => {
    const d = MF.parseDate(v);
    return d ? d.toLocaleDateString('en-IN', { month: 'short', year: 'numeric' }) : '—';
  };
  MF.daysTo = (iso) => {
    const now = new Date(MF.today() + 'T00:00:00');
    return Math.round((new Date(iso + 'T00:00:00') - now) / 86400000);
  };
  MF.esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  /* ---------------- Domain lookups ---------------- */
  // Loose equality (==) is deliberate here: IDs from <select> values or
  // dataset attributes are always strings ("5"), but real IDs from the
  // database are numbers (5). Strict equality would silently fail to
  // match them, breaking every page that reads an ID off the DOM.
  /* These four are the app's most-called data reads, and every one of them used to
     assume its list existed. One malformed API reply could therefore take out the
     sidebar, the notification bell and the sale button at once with
     "Cannot read properties of undefined (reading 'find')". */
  MF.med = (id) => (D.medicines || []).find((m) => m.id == id);
  MF.cust = (id) => (D.customers || []).find((c) => c.id == id);
  MF.sup = (id) => (D.suppliers || []).find((s) => s.id == id);
  MF.batchesOf = (medId) => (D.batches || []).filter((b) => b.medId == medId);
  MF.stockOf = (medId) => MF.batchesOf(medId).reduce((s, b) => s + b.qty, 0);

  /* Loose Sale: total sub-units sellable right now — loose stock already broken
     out of a pack, plus what every sealed pack could still yield if opened. */
  MF.looseAvailable = (medId) => {
    const med = MF.med(medId);
    const packQty = med && med.packQty ? med.packQty : 1;
    return MF.batchesOf(medId).reduce((s, b) => s + (b.looseQty || 0) + (b.qty - (b.reserved || 0)) * packQty, 0);
  };

  /* Generic/substitute linking: other active medicines sharing the same generic
     group that currently have sellable stock — useful when the searched item is out. */
  function groupKey(med) {
    if (!med) return '';
    const parts = String(med.genericGroup || '').split(/[,;+]|\s+\/\s+/).map((s) => s.trim().toLowerCase()).filter(Boolean).sort();
    if (parts.length) return 'g:' + parts.join('|');
    if (med.genericGroupId) return 'id:' + med.genericGroupId;
    return '';
  }
  MF.substitutesOf = (medId) => {
    const med = MF.med(medId);
    const key = groupKey(med);
    if (!key) return [];
    return D.medicines.filter((m) => m.id != medId && groupKey(m) === key && MF.stockOf(m.id) > 0);
  };

  MF.batchStatus = (b) => {
    const days = MF.daysTo(b.expiry);
    if (days < 0) return 'Expired';
    if (days <= 90) return 'Near Expiry';
    const med = MF.med(b.medId);
    if (med && MF.stockOf(med.id) <= Number(med.reorderLevel ?? med.minStock ?? 0)) return 'Low Stock';
    return 'Active';
  };

  MF.badge = (label, tone) => `<span class="badge badge-soft-${tone}">${label}</span>`;
  MF.statusBadge = (s) =>
    MF.badge(s, { Paid: 'success', Active: 'success', Due: 'danger', Expired: 'danger', Partial: 'warning', 'Low Stock': 'warning', 'Near Expiry': 'warning', Credit: 'warning', Inactive: 'secondary', Returned: 'danger', 'Part returned': 'warning' }[s] || 'secondary');

  MF.stockBadge = (med) => {
    const st = MF.stockOf(med.id);
    if (st === 0) return MF.badge('Out of Stock', 'danger');
    if (st <= Number(med.reorderLevel ?? med.minStock ?? 0)) return MF.badge('Low Stock', 'warning');
    return MF.badge('In Stock', 'success');
  };

  /* FEFO pick: earliest non-expired batch with stock */
  MF.pickBatch = (medId) => {
    return MF.batchesOf(medId)
      .filter((b) => b.qty > 0 && MF.daysTo(b.expiry) >= 0)
      .sort((a, b) => a.expiry.localeCompare(b.expiry))[0] || null;
  };

  /* ---------------- Toasts ---------------- */
  MF.toast = function (message, type = 'success', title) {
    let wrap = document.getElementById('mf-toasts');
    if (!wrap) {
      wrap = document.createElement('div');
      wrap.id = 'mf-toasts';
      wrap.className = 'toast-container position-fixed top-0 end-0 p-3';
      document.body.appendChild(wrap);
    }
    const icons = { success: 'check-circle', warn: 'exclamation-triangle', err: 'x-circle', info: 'info-circle' };
    const cls = type === 'success' ? '' : type;
    const titles = { success: 'Success', warn: 'Attention', err: 'Error', info: 'Info' };
    const el = document.createElement('div');
    el.className = `toast toast-mf ${cls}`;
    el.innerHTML = `
      <div class="d-flex align-items-start gap-2 p-3">
        <i class="bi bi-${icons[type] || 'check-circle'} fs-6 ${type === 'err' ? 'text-danger' : type === 'warn' ? 'text-warning' : type === 'info' ? 'text-info' : 'text-success'}"></i>
        <div class="flex-grow-1">
          <div class="fw-bold">${MF.esc(title || titles[type] || 'Success')}</div>
          <div class="text-2">${MF.esc(message)}</div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="toast"></button>
      </div>`;
    wrap.appendChild(el);
    const t = new bootstrap.Toast(el, { delay: 3400 });
    t.show();
    el.addEventListener('hidden.bs.toast', () => el.remove());
  };

  /* ---------------- Confirm dialog (promise-based) ---------------- */
  MF.confirm = function ({ title = 'Are you sure?', message = '', confirmText = 'Confirm', cancelText = 'Cancel', tone = 'primary' } = {}) {
    return new Promise((resolve) => {
      let host = document.getElementById('mf-confirm-root');
      if (!host) { host = document.createElement('div'); host.id = 'mf-confirm-root'; document.body.appendChild(host); }
      host.innerHTML = `
        <div class="modal fade" tabindex="-1">
          <div class="modal-dialog modal-dialog-centered modal-mf-sm">
            <div class="modal-content">
              <div class="modal-body p-4 text-center">
                <div class="kpi-icon tone-${tone === 'danger' ? 'danger' : 'primary'} mx-auto mb-3" style="width:52px;height:52px;flex-basis:52px">
                  <i class="bi bi-${tone === 'danger' ? 'question-lg' : 'shield-check'}"></i>
                </div>
                <h6 class="fw-bold mb-1">${MF.esc(title)}</h6>
                <p class="text-2 mb-0 small">${MF.esc(message)}</p>
              </div>
              <div class="modal-footer justify-content-center border-0 pt-0 flex-wrap">
                <button type="button" class="btn btn-light-mf px-4" data-act="cancel" title="Esc">${MF.esc(cancelText)}</button>
                <button type="button" class="btn btn-mf px-4" data-act="ok" title="Enter">${MF.esc(confirmText)}</button>
                <div class="w-100 text-center mt-1" style="font-size:.68rem;color:#8B9BB0;font-weight:600"><kbd>Enter</kbd> ${MF.esc(confirmText)} &nbsp;·&nbsp; <kbd>Esc</kbd> ${MF.esc(cancelText)}</div>
              </div>
            </div>
          </div>
        </div>`;
      const modalEl = host.querySelector('.modal');
      const modal = new bootstrap.Modal(modalEl);
      const okBtn = host.querySelector('[data-act="ok"]');
      const cancelBtn = host.querySelector('[data-act="cancel"]');
      okBtn.onclick = () => { modal.hide(); resolve(true); };
      cancelBtn.onclick = () => { modal.hide(); resolve(false); };
      /* Keyboard control: Enter confirms (unless Cancel itself is focused),
         Esc dismisses (Bootstrap hide → resolves false below). */
      modalEl.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && document.activeElement !== cancelBtn) { e.preventDefault(); okBtn.click(); }
      });
      modalEl.addEventListener('shown.bs.modal', () => okBtn.focus(), { once: true });
      modalEl.addEventListener('hidden.bs.modal', () => resolve(false), { once: true });
      modal.show();
    });
  };

  /* ---------------- Stage-2 module modal ---------------- */
  MF.openStage2 = function (module) {
    let host = document.getElementById('mf-stage-root');
    if (!host) { host = document.createElement('div'); host.id = 'mf-stage-root'; document.body.appendChild(host); }
    host.innerHTML = `
      <div class="modal fade" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
          <div class="modal-content">
            <div class="modal-body p-4 text-center">
              <div class="kpi-icon tone-info mx-auto mb-3" style="width:52px;height:52px;flex-basis:52px"><i class="bi bi-rocket-takeoff"></i></div>
              <h6 class="fw-bold mb-2">${MF.esc(module)} — scoped for Stage 2</h6>
              <p class="text-2 small mb-1">This module is part of the production roadmap and will be built on the same</p>
              <p class="text-2 small mb-3">PHP 8 + MySQL + PDO backend as the modules in this demo.</p>
              <span class="badge badge-soft-primary">Backend-ready</span>
              <span class="badge badge-soft-secondary">UI kit shared</span>
            </div>
            <div class="modal-footer justify-content-center border-0 pt-0">
              <button type="button" class="btn btn-light-mf px-4" data-bs-dismiss="modal">Close</button>
              <button type="button" class="btn btn-mf px-4" id="mfStageRoadmap">View roadmap</button>
            </div>
          </div>
        </div>
      </div>`;
    host.querySelector('#mfStageRoadmap').onclick = () => {
      bootstrap.Modal.getInstance(host.querySelector('.modal')).hide();
      MF.toast('Stage 2: Prescriptions, Accounts, Stock Transfer, Audit trails, GSTR export', 'info', 'Roadmap');
    };
    new bootstrap.Modal(host.querySelector('.modal')).show();
  };

  /* ---------------- Print helper ---------------- */
  MF.printFrame = function (innerHtml) {
    let frame = document.getElementById('mf-print-frame');
    if (!frame) {
      frame = document.createElement('iframe');
      frame.id = 'mf-print-frame';
      frame.setAttribute('aria-hidden', 'true');
      frame.style.cssText = 'position:fixed;width:0;height:0;border:0;left:0;top:0';
      document.body.appendChild(frame);
    }
    const doc = frame.contentDocument || frame.contentWindow.document;
    doc.open();
    doc.write('<!doctype html><html><head><meta charset="utf-8"><title>Prescription</title><style>body{font-family:Arial,Helvetica,sans-serif;color:#111;margin:18px;}table{width:100%;border-collapse:collapse;}@page{margin:14mm;}</style></head><body>' + innerHtml + '</body></html>');
    doc.close();
    const win = frame.contentWindow;
    setTimeout(() => { win.focus(); win.print(); }, 60);
  };

  MF.printHtml = function (innerHtml) {
    let host = document.getElementById('mf-print-root');
    if (!host) { host = document.createElement('div'); host.id = 'mf-print-root'; document.body.appendChild(host); }
    host.innerHTML = `
      <div class="modal fade" tabindex="-1" style="z-index:1085">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
          <div class="modal-content">
            <div class="modal-header">
              <h5 class="modal-title"><i class="bi bi-printer me-2 text-success"></i>Print Preview</h5>
              <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body bg-light"><div class="mf-print-area bg-white border rounded p-4">${innerHtml}</div></div>
            <div class="modal-footer">
              <button class="btn btn-light-mf" data-bs-dismiss="modal" type="button">Close</button>
              <button class="btn btn-mf" type="button" id="mf-do-print"><i class="bi bi-printer me-1"></i>Print</button>
            </div>
          </div>
        </div>
      </div>`;
    const modalEl = host.querySelector('.modal');
    modalEl.addEventListener('shown.bs.modal', () => {
      document.querySelectorAll('.modal-backdrop').forEach((el, i, all) => {
        if (i === all.length - 1) el.style.zIndex = '1080';
      });
    });
    host.querySelector('#mf-do-print').addEventListener('click', () => MF.printFrame(innerHtml));
    new bootstrap.Modal(modalEl).show();
  };

  /* ---------------- CSV export ---------------- */
  MF.exportCSV = function (filename, headers, rows) {
    const esc = (v) => `"${String(v ?? '').replace(/"/g, '""')}"`;
    const csv = [headers.map(esc).join(','), ...rows.map((r) => r.map(esc).join(','))].join('\n');
    const blob = new Blob(['\uFEFF' + csv], { type: 'text/csv;charset=utf-8;' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = filename;
    a.click();
    URL.revokeObjectURL(a.href);
    MF.toast(`${rows.length} rows exported to ${filename}`, 'success', 'Export complete');
  };

  /* ---------------- Navigation registry ---------------- */
  /* Collapsible navigation — top-level groups open as submenus.
     The group containing the active page auto-expands. */
  const NAV = [
    { label: 'Dashboard', icon: 'grid-1x2-fill', page: 'dashboard', href: 'dashboard.php' },
    /* R118: page 'branch' matches <body data-page="branch"> on branch.php, so itemActive() lights it
       up without anything else being wired. The LABEL is a placeholder on purpose — see E10: the chrome
       block repaints it to name the branch the server says you are viewing. */
    { label: 'Branches', icon: 'buildings', page: 'branch', href: 'branch.php' },
    {
      label: 'Sales', icon: 'cart-check', items: [
        { label: 'Retail POS', icon: 'cart3', page: 'retail-pos', href: 'retail-pos.php' },
        { label: 'Wholesale Billing', icon: 'receipt', page: 'wholesale-billing', href: 'wholesale-billing.php' },
        { label: 'Sales Invoices', icon: 'file-earmark-text', page: 'sales-invoices', href: 'sales-invoices.php' },
        { label: 'Sales Returns', icon: 'arrow-counterclockwise', page: 'sales-return', href: 'sales-return.php' },
        { label: 'Customers', icon: 'people', page: 'customers', href: 'customers.php' },
        { label: 'Customer Dues', icon: 'cash-stack', page: 'customer-dues', href: 'customer-dues.php' },
      ]
    },
    {
      label: 'Purchase', icon: 'bag-plus', items: [
        { label: 'New Purchase', icon: 'bag-plus-fill', page: 'purchase', href: 'purchase.php' },
        { label: 'Purchase Invoices', icon: 'file-earmark-ruled', page: 'purchase-invoices', href: 'purchase-invoices.php' },
        { label: 'Purchase Returns', icon: 'box-arrow-in-left', page: 'purchase-return', href: 'purchase-return.php' },
        { label: 'Suppliers', icon: 'truck', page: 'suppliers', href: 'suppliers.php' },
        { label: 'Supplier Dues', icon: 'wallet2', page: 'supplier-dues', href: 'supplier-dues.php' },
      ]
    },
    {
      label: 'Inventory', icon: 'boxes', items: [
        { label: 'Products / Medicines', icon: 'capsule', page: 'medicine-master', href: 'medicine-master.php' },
        { label: 'Stock Overview', icon: 'box-seam', page: 'stock-overview', href: 'stock-overview.php' },
        { label: 'Medicine Ledger', icon: 'journal-text', page: 'medicine-ledger', href: 'medicine-ledger.php' },
        { label: 'Batch Management', icon: 'collection', page: 'batch-management', href: 'batch-management.php' },
        { label: 'Expiry Management', icon: 'calendar2-x', page: 'expiry-management', href: 'expiry-management.php' },
        { label: 'Low Stock', icon: 'exclamation-triangle', href: 'medicine-master.php?stock=low' },
        { label: 'Stock Adjustment', icon: 'sliders', page: 'stock-adjustment', href: 'stock-adjustment.php' },
        { label: 'Stock Transfer', icon: 'arrow-left-right', page: 'stock-transfer', href: 'stock-transfer.php' }
      ]
    },
    {
      label: 'Pharmacy', icon: 'heart-pulse', items: [
        { label: 'Prescriptions', icon: 'file-medical', page: 'prescriptions', href: 'prescriptions.php' },
        { label: 'Doctors', icon: 'heart-pulse', page: 'doctors', href: 'doctors.php' },
        { label: 'Manufacturers', icon: 'buildings', page: 'manufacturers', href: 'manufacturers.php' },
        { label: 'Medicine Categories', icon: 'tags', page: 'categories', href: 'categories.php' },
        { label: 'Schedule / Class', icon: 'shield-check', page: 'schedules', href: 'schedules.php' },
        { label: 'Compliance Register', icon: 'clipboard2-pulse', page: 'compliance-reports', href: 'compliance-reports.php' }
      ]
    },
    {
      label: 'Accounts', icon: 'wallet2', items: [
        { label: 'Payments', icon: 'credit-card-2-front', page: 'payments', href: 'payments.php' },
        { label: 'Expenses', icon: 'cash-coin', page: 'expenses', href: 'expenses.php' },
        { label: 'Cash Book', icon: 'journal-text', page: 'cash-book', href: 'cash-book.php' },
        { label: 'GST', icon: 'percent', href: 'reports.php?tab=gst&view=summary' }
      ]
    },
    {
      label: 'Reports', icon: 'graph-up', items: [
        { label: 'Sales Reports', icon: 'graph-up', href: 'reports.php?tab=sales' },
        { label: 'Purchase Reports', icon: 'receipt-cutoff', href: 'reports.php?tab=purchase' },
        { label: 'Stock Reports', icon: 'box-seam', href: 'reports.php?tab=stock' },
        { label: 'Expiry Reports', icon: 'calendar-x', href: 'reports.php?tab=expiry' },
        { label: 'Profit Reports', icon: 'currency-rupee', href: 'reports.php?tab=profit' },
        { label: 'GST Reports', icon: 'percent', href: 'reports.php?tab=gst' },
        { label: 'Due Reports', icon: 'clock-history', href: 'reports.php?tab=dues' }
      ]
    },
    {
      label: 'Help', icon: 'life-preserver', items: [
        { label: 'Notifications', icon: 'bell', page: 'notifications', href: 'notifications.php' },
        { label: 'Help & Support', icon: 'question-circle', page: 'help-support', href: 'help-support.php' }
      ]
    },
    {
      label: 'Administration', icon: 'gear', items: [
        { label: 'Users', icon: 'person-badge', href: 'settings.php?tab=users' },
        { label: 'Roles & Permissions', icon: 'shield-lock', href: 'settings.php?tab=roles' },
        { label: 'Store Settings', icon: 'shop', href: 'settings.php?tab=store' },
        { label: 'WhatsApp', icon: 'whatsapp', page: 'whatsapp', href: 'whatsapp.php' },
        { label: 'Offline Billing', icon: 'wifi-off', page: 'offline-admin', href: 'offline-admin.php' },
        { label: 'Invoice Settings', icon: 'file-earmark-text', href: 'settings.php?tab=invoice' },
        { label: 'Tax Settings', icon: 'calculator', href: 'settings.php?tab=tax' },
        { label: 'Audit Logs', icon: 'journal-check', href: 'settings.php?tab=audit' },
        { label: 'My Subscription', icon: 'credit-card-2-front', href: 'subscription.php' }
      ]
    }
  ];
  const allNavItems = NAV.flatMap((s) => s.items || [s]);

  /* ---------------- Sidebar active-state matching ----------------
     An item is active when its target matches the current URL:
     - items with `page`  → match body[data-page]
     - items with `href`  → same file AND identical query params
       (default tabs applied, so ?tab= is implied on reports/settings) */
  const DEFAULT_TAB = { 'reports.php': 'sales', 'settings.php': 'store' };

  function hrefMatches(href) {
    /* under clean URLs the live path is /manufacturers while the menu href still
       reads manufacturers.php, so compare suffix-blind and key the tab defaults
       by both forms — otherwise the default tab is never implied and the highlight
       silently drops. */
    const curPath = navKey(location.href) || 'index';
    const [itemPath, qs] = href.split('?');
    if (navKey(itemPath) !== curPath) return false;
    const curFile = curPath + '.php';
    const curParams = new URLSearchParams(location.search);
    const dflt = DEFAULT_TAB[curFile] || DEFAULT_TAB[curPath];
    if (dflt && !curParams.has('tab')) curParams.set('tab', dflt);
    const a = [...new URLSearchParams(qs || '').entries()].sort();
    const b = [...curParams.entries()].sort();
    return a.length === b.length && a.every(([k, v], i) => b[i][0] === k && b[i][1] === v);
  }

  /* ---------------- Sidebar ---------------- */
  function itemActive(it, page, hrefActiveHere) {
    if (it.href && hrefMatches(it.href)) return true;
    if (it.page && it.page === page && !hrefActiveHere) return true;
    return false;
  }

  function navLinkHtml(it, page, hrefActiveHere) {
    const active = itemActive(it, page, hrefActiveHere) ? ' active' : '';
    const href = it.stub ? '#' : it.href;
    /* data-mf-page: after an intercepted swap there is no item object to consult, only
       the DOM — so each link carries the page name it stands for. Without it the second
       half of itemActive() (line 996) cannot be reproduced. */
    return `<a class="mf-nav-link${active}" href="${href}" ${it.stub ? `data-stub="${MF.esc(it.label)}"` : ''}${it.page ? ` data-mf-page="${MF.esc(it.page)}"` : ''}>
      <i class="bi bi-${it.icon}"></i>${it.label}</a>`;
  }

  /* ── navigation speed ───────────────────────────────────────────────────────
     The menu used to appear only after boot() finished. Boot was: a bootstrap
     read, then a SECOND no-store bootstrap read to prove the server was alive
     (the whole catalogue, twice), then whoami, role-permissions, nav-state and
     medicines fetched one after the other — six sequential trips before the
     sidebar could paint. On a shop's connection that is a second or two of
     blank navigation on every menu click, which is the "menu disappears then
     comes back" you were seeing.

     Fix: the menu's only server dependency is its permission inputs (feature
     kill-switch, role row, my identity), so those three small objects are cached
     locally and the chrome is painted from them immediately, then corrected in
     place when the network answers. No shop data is cached here, and the cache
     is dropped on sign-out, an expired session, or when it is over a day old. */
  const NAV_CACHE = 'mf.navcache.v1';
  function navCacheSave() {
    try {
      localStorage.setItem(NAV_CACHE, JSON.stringify({
        f: MF._feats || null, p: MF._prms || null, m: MF._me || null, at: Date.now(),
      }));
    } catch (_) { /* private mode or quota — all that is lost is the head start */ }
  }
  function navCacheLoad() {
    try {
      const o = JSON.parse(localStorage.getItem(NAV_CACHE) || 'null');
      if (!o || typeof o !== 'object') return null;
      if (Date.now() - Number(o.at || 0) > 86400000) return null;
      return o;
    } catch (_) { return null; }
  }
  function navCacheClear() { try { localStorage.removeItem(NAV_CACHE); } catch (_) { /* nothing stored */ } }
  function navCacheRestore() {
    const o = navCacheLoad();
    if (!o) return false;
    MF._feats = o.f || null;
    MF._prms = Array.isArray(o.p) ? o.p : null;
    MF._me = o.m || null;
    return true;
  }
  let lastNavHtml = '';
  let lastTopHtml = '';

  /* Hovering a menu item is ~200 ms of free time the browser can spend fetching
     the page it is about to load. Harmlessly ignored where prefetch is not
     allowed, and capped so a mouse sweep cannot flood the queue. */
  const navWarm = new Set();
  function navSpeed() {
    const warm = (a) => {
      if (!a || !a.getAttribute) return;
      const href = a.getAttribute('href') || '';
      if (!/\.php/.test(href) || href.charAt(0) === '#' || /^javascript:/i.test(href)) return;
      if (navWarm.size > 24 || navWarm.has(href)) return;
      navWarm.add(href);
      const l = document.createElement('link');
      l.rel = 'prefetch';
      l.href = href;
      document.head.appendChild(l);
    };
    document.addEventListener('pointerover', (e) => {
      const a = e.target && e.target.closest ? e.target.closest('.mf-nav-link, .dropdown-item') : null;
      if (a) warm(a);
    }, true);
    document.addEventListener('keydown', (e) => {
      if (e.key !== 'Tab') return;
      const a = document.activeElement;
      if (a && a.closest) warm(a.closest('.mf-nav-link, .dropdown-item'));
    });
  }


  /* ══ MENU INTERCEPTION · PILOT ═══════════════════════════════════════
     A sidebar click used to hand the browser a URL. The browser then threw the
     whole application away and built it again: shell, sidebar, topbar, every
     script, every request. That is the blink, and that is the slowness.

     Here the click is answered inside the live document instead: fetch the
     target page, take its <main> and its modals, run its own inline script, and
     leave the sidebar and topbar completely untouched. Nothing that blinks is
     ever redrawn.

     MF.intercept is the ONLY switch and it is an ALLOWLIST. A pathname that is
     not in it falls through to a plain, ordinary link — so at this moment
     exactly one page in the whole app behaves differently, and setting the array
     to [] returns every page, including this one, to what it did yesterday.

     What is deliberately NOT intercepted, and why:
       · Ctrl/Cmd/Shift/Alt-click, middle-click, target=_blank, download  - the
         user asked for a new tab or a save; stealing that is a bug.
       · any link whose href has no .php, plus the '#' stub items
       · cross-origin hrefs
       · anything a page vetoes through MF.navGuards. The veto path does NOT call
         preventDefault, so the browser still navigates and STILL runs the
         beforeunload guard (pos.js:2966) that protects a cashier mid-tender.
         Interception can never swallow unsaved work.
       · every failure: bad status, network error, a response that is not really
         the page (a session-expiry redirect), a page without main.mf-main. Those
         say so and fall back to a real navigation, so a click is never dead.
  */
  /*
        ══════════════════════════════════════════════════════════════════════
  The code below is the whole feature; nothing outside it changes behaviour.
  ══════════════════════════════════════════════════════════════════ */
  /* Grown after pilot3 was confirmed live end to end. Every name here was audited in
     the PHP file before it was added: exists, has <main class="mf-main">, one inline
     script with ZERO top-level const/let (so re-running it cannot throw "already
     declared") — either IIFE-wrapped or opening straight into a DOMContentLoaded callback,
     and every modal an id'd <div> outside </main>, which is what navCollect can carry,
     an immediately-invoked
     (async function(){ await MF.boot(); load(); })(), and no location.reload /
     location.href= / history.replaceState that would fight pushState.
     NEVER add: retail-pos.php, wholesale-billing.php, purchase.php — interception does
     not fire beforeunload, so a page holding an open cart or tender must keep real links. */
  MF.intercept = ['manufacturers.php', 'stock-overview.php', 'supplier-dues.php',
    'purchase-invoices.php', 'medicine-ledger.php', 'categories.php', 'doctors.php',
    'expenses.php', 'suppliers.php', 'customers.php', 'sales-invoices.php', 'customer-dues.php',
    'dashboard.php',
    /* batch 2 (2026-09): audited with the SAME rules that qualified the 13 above — see
       tools/phpparse/allowlist.cjs — and each one then swapped into by tools/phpparse/pages.cjs
       against its real file: chips present, one topbar, no duplicate ids, no script errors.
       settings/prescriptions/medicine-master stay OUT: deferred deliberately, not forgotten. */
    'cash-book.php', 'payments.php', 'schedules.php', 'subscription.php', 'whatsapp.php',
    'sales-return.php', 'compliance-reports.php', 'offline-admin.php',
    /* batch 3 (2026-09): the last two shell pages that audit clean. prescriptions.php is still
       OUT — it appends #mf-print-root straight to document.body at :993-996 (after navCollect
       has snapshotted, so it survives every later swap) and jumps with location.href at :802. */
    'settings.php', 'medicine-master.php',
    /* batch 4 (2026-09): the six menu pages whose files the user sent. Audited by
       tools/phpparse/allowlist.cjs against the same rules, then swapped into by
       tools/phpparse/pages.cjs using these very files. NOTE they arrived as SAVED HTML
       (uploads/*.html), i.e. server OUTPUT — good for structure, but a PHP conditional that
       renders different markup in another state would not show here.
       reports.php also serves 7 other menu links as reports.php?tab=... */
    'purchase-return.php', 'batch-management.php', 'expiry-management.php',
    'stock-adjustment.php', 'stock-transfer.php', 'reports.php',
    /* last shell page. Its two flags were resolved, not waved away: the :802
       location.href to the till is a post-dispense action jump (retail-pos is deliberately
       non-interceptable, so a hard load there is correct), and the runtime #mf-print-root is
       now removed by navTeardown via MF.navLeaveSel above. */
    'prescriptions.php'];
  MF.navInitTimeout = 2500;   /* ms to wait for a page's own init before calling the swap done */
  MF.navGuards = [];                     /* fn({to,from}) -> reason to veto   */
  /* A page script that never finishes loading must not freeze the rest of the page.
     Without this guard a dead CDN or a blocked subresource leaves the swap awaiting an
     event that never arrives, and the arriving page has no behaviour at all. */
  MF.navScriptTimeout = 8000;
  /* app.js and app-v11.js are the SAME program under two names — dashboard.php:273 still
     references app.js, and I keep that copy uploaded so it works either way. Deduping by
     resolved URL alone would let a swap append app-v11.js next to a live app.js and boot
     the app twice. These names are shared by every page, so their basename is what matters. */
  MF.navShared = ['app.js', 'app-v11.js', 'data.js', 'config.js'];
  /* Nodes a page appends to document.body AFTER navCollect has snapshotted it: teardown cannot
     see them in navPageNodes, so they survive into every page visited afterwards, and returning
     re-creates a second copy. Selectors, not ids, because two of the three real cases have no id.
     Verified case by case across all 30 pages:
       #mf-print-root  prescriptions.php:996   print modal host   (no self-removal)
       #mf-print-frame prescriptions.php:1027  print iframe       (no self-removal)
       #rxx            prescriptions.php:1081  photo viewer       (no self-removal)
       .mm-select-menu medicine-master.php:2736 shared dropdown panel, appended at script eval
     DELIBERATELY NOT listed: the print iframes in sales-invoices.php:535, sales-return.php:580
     and compliance-reports.php:290 self-remove via `done()` (frame.remove(), :540/:585/:295) even
     if a swap happens first, and customer-dues.php:308 removes its QR host in `finally` (:314).
     settings.php's body append is a browser-extension blob captured in a saved page, not app code. */
  MF.navLeaveSel = ['#mf-print-root', '#mf-print-frame', '#rxx', '.mm-select-menu',
    '#siDocDialog'];   /* sales-invoices.php:623-633 creates a <dialog> on body at script eval and
     never removes it, so a second visit appended a SECOND #siDocDialog: a duplicate id and a
     dialog stacked on a dialog. This was live on an already-shipped page, found by the audit. */

  let navPageNodes = [];   /* nodes belonging to the page currently displayed */
  let navPageHooks = [];   /* window/document listeners that page added       */
  let navPageTimers = [];  /* intervals that page started                     */
  /* Deferred page inits, one promise per page. THE RACE THIS FIXES: the shim below runs a
     page's DOMContentLoaded init in a microtask and, until now, the swap never waited for it.
     A second click landing while that init was still awaiting MF.boot() let the FIRST page's
     continuation touch DOM the SECOND swap had already replaced — reproduced as
     sales-invoices.php:710 `$('#siSearch').addEventListener` throwing on null while another
     page was on screen. Awaiting here makes a swap mean "the page is live", not "the HTML is
     pasted". Bounded by MF.navInitTimeout so a slow page can never cause a dead click. */
  let navPageInits = [];
  let navStyleNodes = [];  /* <style>/<link> that page shipped in its <head>   */
  /* Page-owned <script src> nodes we appended. They MUST leave with the page:
     navScripts() skips anything still present in the live document, so a script that
     survives a visit is never re-fetched on the next one. Measured on dashboard.php,
     which publishes window.MFCharts from assets/js/charts.js and then guards on it
     (:380) and creates charts at :555 with no destroy() — leaving and returning was as
     broken as entering had been. */
  let navPageScripts = [];
  /* POS adoption (app.js:2001) MOVES the till's own #posRxPend/#posScanRx pills into
     #mfRxChips. Those nodes belong to the POS page, so a later swap has to hand them back,
     or they are torn down with the page and the slot stays empty forever: that is the exact
     sequence reported — retail-pos first, then sales-invoices, chips gone, and
     wireRxChips() had returned early on POS so #mfRxChipCss was never injected either. */
  let navAdoptedPills = [];
  let navAttributing = false;
  let navSeq = 0;

  function navBase(url) {
    try { return new URL(url, location.href).pathname.split('/').pop(); } catch (e) { return ''; }
  }

  /* With the .htaccess extension rule live, a real page load ends at /manufacturers while
     the menu link still reads manufacturers.php, and app.js also runs on installs without
     that rule. navKey() is the single comparison both forms agree on. */
  /* A page's own URL is the one thing the extension rule rewrites, so every
     "am I on page X" test has to ignore the suffix. The first version of the
     session guard read location.pathname.endsWith('login.php'); with clean URLs
     live that is /login, the test is always false, and the page replaces itself
     with login.php -> 301 -> /login -> replaces itself again: an endless refresh. */
  function onPage(name) { return navKey(location.href) === name; }
  function onLoginPage() { return onPage('login'); }

  /* THE PUSHED URL. Your .htaccess 301s every GET /name.php to /name (:43-45) and maps /name
     back to name.php internally (:53-55), so a REFRESHED page always sits extension-less while a
     SWAPPED one stayed at /name.php. The address bar was the one place a swap and a refresh were
     still visibly different — and it is the place bookmarks, back-button history and a pasted link
     come from. Membership is unaffected: navKey() strips .php on both sides (app.js:1817). */
  function navPushUrl(href) {
    try {
      const u = new URL(href, location.href);
      const clean = u.pathname.replace(/\.php$/i, '');
      if (!clean || clean === '/' || /\/$/.test(u.pathname)) return u.pathname + u.search + u.hash;
      return clean + u.search + u.hash;
    } catch (e) { return href; }
  }

  function navKey(url) {
    return navBase(url).replace(/\.php$/, '');
  }

  /* Fallback seam: everything that gives up and asks the browser to navigate
     for real goes through here, so the behaviour has exactly one shape. */
  MF.forceNav = function (url) { window.location.assign(url); };
  MF.forceReload = function () { window.location.reload(); };

  function navBar(on) {
    let b = document.getElementById('mf-navbusy');
    if (!b) {
      b = document.createElement('div');
      b.id = 'mf-navbusy';
      b.setAttribute('aria-hidden', 'true');
      b.style.cssText = 'position:fixed;top:0;left:0;height:2px;width:0;opacity:0;z-index:2000;'
        + 'background:linear-gradient(90deg,#6D63F6,#4F46E5);pointer-events:none;'
        + 'transition:width .2s ease,opacity .3s ease';
      document.body.appendChild(b);
    }
    if (on) {
      b.style.opacity = '1';
      b.style.width = '30%';
      requestAnimationFrame(function () { b.style.width = '72%'; });
    } else {
      b.style.width = '100%';
      setTimeout(function () { b.style.opacity = '0'; b.style.width = '0'; }, 240);
    }
  }

  /* The page's own DOM: <main>, plus the modals these PHP pages keep as
     siblings AFTER </main> (manufacturers.php:110 and :161) — swapping <main>
     alone would have destroyed the Add/Edit form. */
  function navCollect(doc) {
    const out = [];
    const m = doc.querySelector('main.mf-main');
    if (m) out.push(m);
    doc.querySelectorAll('div.modal[id]').forEach(function (d) {
      if (!m || !m.contains(d)) out.push(d);
    });
    /* Page CSS that lives in <body> instead of <head>. Ten such blocks exist across nine
       of these pages — cash-book, compliance-reports, customer-dues, medicine-master,
       payments, prescriptions x2, sales-invoices, sales-return, wholesale-billing — and
       every single one sits AFTER </main>, so a swap that carried only <main> would lose
       them exactly the way the head case did. A <style> in body still applies normally. */
    if (doc.body) doc.body.querySelectorAll('style').forEach(function (st) {
      if (st.id) return;
      /* #mfRxChipCss is app.js's own, injected after the snapshot below is taken; a body
         <style> inside the topbar would likewise be chrome, not page content. */
      if (st.closest && st.closest('#mfRxChips, #mf-topbar')) return;
      if (m && m.contains(st)) return;   /* already travelling inside <main> */
      out.push(st);
    });
    return out;
  }

  /* Page-scoped CSS is the thing a partial swap forgets. manufacturers.php ships a
     3,747-character inline <style> holding 34 rules — .mf-stat, .mf-chip,
     .mf-ledger-search, .mf-name, .mf-wide, .mf-ledger .table-mf — i.e. the stat chips,
     the search box and the table you can see unstyled in the screenshot. Swap <main>
     without carrying those rules and the page arrives structurally perfect but visually
     naked, and a refresh "fixes" it because a refresh loads the real <head>.
     Shared sheets (bootstrap, icons, style.css, fonts) already exist in the live head and
     are matched by resolved href, so they are never duplicated nor removed. */
  function navStyles(doc) {
    const out = [];
    if (!doc.head) return out;
    doc.head.querySelectorAll('style').forEach(function (st) {
      if (st.id) return;
      if ((st.textContent || '').trim()) out.push(st);
    });
    /* Compare resolved-by-hand URLs: a DOMParser document inherits no useful base, so
       link.href on the incoming side can be empty while the live side is absolute. */
    const key = function (l) {
      const h = l.getAttribute && l.getAttribute('href');
      if (!h) return '';
      try { return new URL(h, location.href).href; } catch (e) { return String(h); }
    };
    const have = {};
    document.head.querySelectorAll('link[rel~="stylesheet"]').forEach(function (l) { have[key(l)] = 1; });
    doc.head.querySelectorAll('link[rel~="stylesheet"]').forEach(function (l) {
      const k = key(l);
      if (!k || have[k]) return;
      have[k] = 1;
      out.push(l);
    });
    return out;
  }

  /* Page scripts, in DOCUMENT ORDER, as {src} or {code} items.
     Two kinds matter. Inline blocks are the page's own logic. External ones are NOT all
     shared: customer-dues.php:145 loads assets/js/qrcode.min.js, and its line 324 is
     guarded by `typeof QRCode !== 'undefined'` — so an intercepted visit used to render
     the UPI QR button as nothing at all, quietly. Same trap on dashboard.php:274 with
     assets/js/charts.js. Anything already present in the live document (app-v11.js,
     data.js, config.js, the bootstrap CDN) is matched by resolved URL and skipped —
     re-running app-v11.js would boot the whole app a second time. */
  function navScripts(doc) {
    const out = [];
    if (!doc.body) return out;
    const loaded = {};
    const keyOf = function (src) {
      try { return new URL(src, location.href).href; } catch (e) { return String(src); }
    };
    const shared = (MF.navShared || []);
    const liveBase = {};
    document.querySelectorAll('script[src]').forEach(function (l) {
      const h = l.getAttribute('src');
      if (!h) return;
      loaded[keyOf(h)] = 1;
      liveBase[h.split('/').pop()] = 1;
    });
    const alreadyShared = function (base) {
      if (shared.indexOf(base) === -1) return false;
      for (let i = 0; i < shared.length; i++) { if (liveBase[shared[i]]) return true; }
      return false;
    };
    doc.body.querySelectorAll('script').forEach(function (sc) {
      const src = sc.getAttribute('src');
      if (src) {
        const k = keyOf(src);
        if (loaded[k] || alreadyShared(src.split('/').pop())) return;
        loaded[k] = 1;
        out.push({ src: k });
        return;
      }
      const t = sc.textContent || '';
      if (t.replace(/\s/g, '').length > 24) out.push({ code: t });
    });
    return out;
  }

  function navDispose(el) {
    const bs = window.bootstrap;
    if (!bs) return;
    ['Modal', 'Offcanvas', 'Tooltip', 'Popover', 'Dropdown'].forEach(function (k) {
      const cls = bs[k];
      if (!cls || !cls.getInstance) return;
      let inst = null;
      try { inst = cls.getInstance(el); } catch (e) { inst = null; }
      /* The registry keys on the element, not the DOM. A modal left registered
         while its node is removed makes the NEXT element with that id refuse to
         open, which looks like a dead button on the page you just arrived on. */
      if (inst) { try { inst.dispose(); } catch (e) {} }
    });
  }

  /* `keep` is the node about to be replaced in place: <main> has to stay attached
     or replaceWith() is a silent no-op on a detached element. That was the first
     bug in this file and it failed as an empty page, not an error. */
  function navRewireChips() {
    const slot = document.getElementById('mfRxChips');
    if (!slot) return;                       /* no topbar on this page: nothing to do */
    /* Clear it: the pills that were in there have already been handed back to their own markup
       by navTeardown, and renderTopbar may have re-parented one into this fresh slot. Leaving
       that behind both blocks the rebuild (dedupe guard) and shows a stale till button. */
    while (slot.firstChild) slot.removeChild(slot.firstChild);
    /* No "is this the till?" test here: navTeardown hands the adopted pills back to their own
       markup first, so an empty slot genuinely means nobody wired it. wireRxChips is idempotent
       and adopts on its own if #posScanRx happens to be on screen. */
    if (typeof wireRxChips === 'function') wireRxChips(false);
  }

  /* Let the page currently on screen FINISH its own init before anything tears it down.
     Awaiting at the END of a swap is not enough: a second click runs concurrently, and the
     first page's `await MF.boot()` continuation then lands on DOM the second swap replaced.
     Bounded by MF.navInitTimeout — a page that hangs must never become a dead click. */
  function navDrain() {
    if (!navPageInits.length) return Promise.resolve();
    /* Snapshot, do NOT splice: my first version emptied the list here, so an init that was
       still running dropped off the books and a second click draining concurrently waited
       for nothing. Measured as __SAW="GONE". Entries retire when they settle instead. */
    const pend = navPageInits.slice();
    const cap = Math.max(0, Number(MF.navInitTimeout) || 2500);
    return Promise.race([
      Promise.allSettled(pend),
      new Promise(function (r) { setTimeout(r, cap); }),
    ]);
  }

  function navTeardown(keep) {
    navAttributing = false;
    if (navHoldT) { clearTimeout(navHoldT); navHoldT = 0; }
    navPageNodes.forEach(function (host) {
      if (host.nodeType !== 1) return;
      if (host.matches && host.matches('.modal')) navDispose(host);
      if (host.querySelectorAll) host.querySelectorAll('.modal').forEach(navDispose);
    });
    navPageHooks.forEach(function (L) {
      try { L[0].removeEventListener(L[1], L[2], L[3]); } catch (e) {}
    });
    navPageHooks = [];
    navPageTimers.forEach(function (id) { try { clearInterval(id); } catch (e) {} });
    navPageTimers = [];
    /* Handed back BEFORE <main> is detached: if the pills' original parent is already out of
       the document, re-inserting them would put the till buttons in an orphan. Measured — with
       the wrong order the adopted pill stayed in the slot, which looks like a leftover POS
       button in the chrome. */
    navAdoptedPills.forEach(function (a) {
      try {
        /* Detach from the slot FIRST. renderTopbar() re-appends any in-document node back into
           the freshly built slot (app.js:1763) and its `lastTopHtml === topHtml` guard then
           SKIPS the rebuild — so a pill left in the DOM at this point reappears in the new
           chrome and the two global chips never get built. Measured, not theorised. */
        if (a.el.parentNode) a.el.parentNode.removeChild(a.el);
        if (a.parent && a.parent.isConnected) a.parent.insertBefore(a.el, a.next || null);
      } catch (e) {}
    });
    navAdoptedPills = [];
    navPageNodes.forEach(function (el) { if (el !== keep && el.parentNode) el.parentNode.removeChild(el); });
    /* Leaving a page must also take its CSS with it, or page A's .mf-stat rules keep
       painting page B — the leak is invisible until two pages style one class apart. */
    navPageScripts.forEach(function (n) { if (n.parentNode) n.parentNode.removeChild(n); });
    navPageScripts = [];
    navStyleNodes.forEach(function (n) { if (n.parentNode) n.parentNode.removeChild(n); });
    navStyleNodes = [];
    navPageNodes = [];
    (MF.navLeaveSel || []).forEach(function (sel) {
      /* Never let the list reach chrome, whatever it contains. */
      if (/#mf-(topbar|sidebar)|#mfRxChips/.test(sel)) return;
      document.querySelectorAll('body > ' + sel).forEach(function (el) {
        if (el.parentNode) el.parentNode.removeChild(el);
      });
    });
    document.querySelectorAll('.modal-backdrop').forEach(function (b) { b.remove(); });
    document.body.classList.remove('modal-open');
  }

  /* Attribute listener/timer registrations to the page that is starting. Set
     around the script text AND around the deferred init, because a page's real
     setup happens inside `async` continuations, not in the first tick. */
  /* Attribution is held for a quiet period, NOT for the duration of one call.
     Measured in jsdom: an inline <script> appended by the swap executed AFTER the call that
     inserted it had already restored the flag, so its listeners were never recorded and its
     DOMContentLoaded init was never shimmed — the page looked fine but was inert. A browser
     runs an inserted classic script synchronously, but its async continuations still outlive
     the call, so a time-based hold is the correct model for both: the page owns anything it
     registers until it has gone quiet for NAV_HOLD_MS. */
  const NAV_HOLD_MS = 450;
  let navHoldT = 0;
  function navHold(ms) {
    navAttributing = true;
    if (navHoldT) clearTimeout(navHoldT);
    navHoldT = setTimeout(function () { navAttributing = false; navHoldT = 0; }, ms || NAV_HOLD_MS);
  }
  function navAttributingRun(fn) {
    navHold();
    try {
      const r = fn();
      if (r && typeof r.then === 'function') {
        return r.then(function (v) { navHold(); return v; },
                      function (e) { navHold(); throw e; });
      }
      navHold();
      return r;
    } catch (e) { navHold(); throw e; }
  }

  (function navInstallShims() {
    if (typeof EventTarget === 'undefined' || !EventTarget.prototype) return;
    const proto = EventTarget.prototype;
    if (proto.__mfNavPatched) return;
    proto.__mfNavPatched = 1;
    const realAdd = proto.addEventListener;
    proto.addEventListener = function (type, fn, opt) {
      if (navAttributing && (this === window || this === document)) {
        /* This document finished loading long ago. The browser will never replay
           DOMContentLoaded, and manufacturers.php:517 gates its ENTIRE init on
           it — without this, an intercepted page arrives as an empty shell. */
        if (type === 'DOMContentLoaded' && document.readyState !== 'loading') {
          /* Generation guard. The init is deferred a microtask so an inserted script still
             runs — but if another swap has happened since, this page's DOM is already gone and
             its continuation would touch a vanished element: reproduced as
             sales-invoices.php:710 `$('#siSearch').addEventListener` throwing while
             customers.php was on screen. Skipping a stale init is correct; a browser never
             replays DOMContentLoaded for a page that has already been replaced. */
          const atSeq = navSeq;
          const p11 = Promise.resolve().then(function () {
            if (atSeq !== navSeq) return;   /* superseded while the microtask was queued */
            return navAttributingRun(function () {
              try {
                /* the RETURN is load-bearing twice: a page's init is `async`, so attribution
                   has to survive its awaits, AND the caller has to be able to await it. */
                if (typeof fn === 'function') return fn.call(document, { type: type, target: document });
                if (fn && fn.handleEvent) return fn.handleEvent({ type: type, target: document });
              } catch (e) { console.error('[nav] page init failed', e); }
            });
          });
          navPageInits.push(p11);
          /* retire when settled, not when awaited */
          p11.then(function () { const i = navPageInits.indexOf(p11); if (i > -1) navPageInits.splice(i, 1); },
                  function () { const i = navPageInits.indexOf(p11); if (i > -1) navPageInits.splice(i, 1); });
          return;
        }
        navPageHooks.push([this, type, fn, opt]);
      }
      return realAdd.call(this, type, fn, opt);
    };
    if (window.setInterval) {
      const realIv = window.setInterval;
      window.setInterval = function () {
        const id = realIv.apply(window, arguments);
        if (navAttributing) navPageTimers.push(id);
        return id;
      };
    }
  })();

  /* hrefMatches() (app.js:982) cannot see across the extension rule: it compares the
     item's 'manufacturers.php' with location's basename 'manufacturers'. Same comparison,
     suffix ignored on both sides, query parameters still matched exactly. */
  function navHrefOk(href) {
    const cur = navKey(location.href) || 'index';
    const parts = String(href).split('?');
    const itemPath = (parts[0] || '').split('/').pop().replace(/\.php$/, '');
    if (itemPath !== cur) return false;
    const a = [...new URLSearchParams(parts[1] || '').entries()].sort();
    const b = [...new URLSearchParams(location.search).entries()].sort();
    return a.length === b.length && a.every(function (kv, i) { return b[i][0] === kv[0] && b[i][1] === kv[1]; });
  }

  function navMarkActive() {
    /* Rule-for-rule the same decision a full page load makes (itemActive, line 994):
       1. hrefMatches() — the app's OWN matcher, which compares the current URL's
          BASENAME against the item path and then compares query parameters.
       2. failing that, item.page === body.dataset.page — needed because
          DEFAULT_TAB (line 980) appends tab=sales / tab=store to the current params
          for reports.php and settings.php, so a plain href="settings.php" can never
          match by rule 1 even though it is the right item.

       The first version here compared location.pathname ('/manufacturers.php') against
       a relative href ('manufacturers.php') with ===. Those strings are never equal, so
       every item was toggled off and the sidebar showed no selection at all.
       Must be called AFTER pushState — it reads window.location. */
    const page = document.body.dataset.page || '';
    let hit = null;
    document.querySelectorAll('.mf-nav-link').forEach(function (a) {
      const href = a.getAttribute('href') || '';
      let on = false;
      if (href.indexOf('.php') > -1) {
        try { on = hrefMatches(href) || navHrefOk(href); } catch (e) { on = false; }
      }
      if (on && !hit) hit = a;
      a.classList.toggle('active', on);
      a.setAttribute('aria-current', on ? 'page' : 'false');
      a.dataset.mfHit = on ? '1' : '';
    });
    if (!hit && page) {
      const same = [];
      document.querySelectorAll('.mf-nav-link[data-mf-page]').forEach(function (a) {
        if (a.dataset.mfPage === page) same.push(a);
      });
      if (same.length === 1) { hit = same[0]; hit.classList.add('active'); hit.setAttribute('aria-current', 'page'); }
      else if (same.length > 1) { hit = same[0]; hit.classList.add('active'); }
      /* more than one item sharing a page name (e.g. two deep links into the same file):
         the first wins, which is what hrefActiveHere would have produced anyway */
    }
    if (!hit) return;   /* unknown page: leave the menu exactly as the user left it */
    /* renderSidebar derives THREE classes from hasActive (lines 1483-1485): the leaf,
       .open on the group, and .has-active + aria-expanded on the section button. Marking
       only the leaf leaves the section header dim and its group collapsed, which is what
       reads as "the side menu is not highlighting". */
    document.querySelectorAll('.mf-nav-group').forEach(function (g) {
      const on = g.contains(hit);
      g.classList.toggle('open', on);
      const btn = g.querySelector('.mf-nav-parent');
      if (!btn) return;
      btn.classList.toggle('has-active', on);
      btn.setAttribute('aria-expanded', on ? 'true' : 'false');
    });
  }

  function navVeto(to) {
    const g = MF.navGuards || [];
    for (let i = 0; i < g.length; i++) {
      let r = null;
      try { r = g[i]({ to: to, from: location.href }); } catch (e) { r = 'nav guard threw'; }
      if (r) return String(r);
    }
    return '';
  }
  MF.navVeto = navVeto;

  async function navSwap(href, doPush) {
    const seq = ++navSeq;
    let url = null;
    try { url = new URL(href, location.href); } catch (e) { return false; }
    navBar(true);
    let doc = null, res = null;
    try {
      /* default cache on purpose: hovering already prefetched this (navSpeed,
         line 1053), so a warm click is usually served from the HTTP cache. */
      res = await fetch(url.href, { credentials: 'same-origin' });
      if (!res.ok) throw new Error('HTTP ' + res.status);
      if (res.redirected && /login/i.test(res.url || '')) throw new Error('session expired');
      /* The extension rule answers manufacturers.php with a 301 to /manufacturers.
         Adopting the FINAL url is what keeps the address bar, navKey() and the active
         item agreeing with what a normal reload would have produced. */
      if (res.url) { try { url = new URL(res.url, location.href); } catch (e) {} }
      doc = new DOMParser().parseFromString(await res.text(), 'text/html');
      if (!doc.querySelector('main.mf-main')) throw new Error('page markup not found');
    } catch (e) {
      if (seq !== navSeq) return false;
      navBar(false);
      /* R26: a failure must be visible AND must still get the user there. */
      if (MF.toast) { try { MF.toast('Opening it as a full page (' + e.message + ')', 'warn'); } catch (x) {} }
      MF.forceNav(url.href);
      return false;
    }
    if (seq !== navSeq) return false;   /* a newer click superseded this one */

    const nextNodes = navCollect(doc);
    const scripts = navScripts(doc);
    const liveMain = document.querySelector('main.mf-main');
    const newMain = doc.querySelector('main.mf-main');

    await navDrain();          /* previous page's init first, while its DOM is still there */
    navTeardown(liveMain);

    /* replaceWith keeps <main> inside its real wrapper (.mf-layout etc), so the
       page cannot lose its CSS context. Modals are overlays: body-level is fine. */
    if (liveMain && newMain) liveMain.replaceWith(newMain);
    else if (newMain) {
      const wrap = document.querySelector('.mf-layout') || document.body;
      wrap.appendChild(newMain);
    }
    nextNodes.forEach(function (n) { if (n.tagName !== 'MAIN') document.body.appendChild(n); });

    const styles = navStyles(doc);
    styles.forEach(function (n) {
      try { n.setAttribute('data-mf-navpage', navBase(url.href)); } catch (e) {}
      document.head.appendChild(n);   /* appended last: same cascade position it had */
      navStyleNodes.push(n);
    });

    navPageNodes = navCollect(document);

    if (doc.title) document.title = doc.title;
    try { document.body.dataset.page = navBase(url.href).replace(/\.php$/, ''); } catch (e) {}
    if (doPush) {
      /* mfNav keeps the .php identity on purpose: popstate re-swaps from it and navScripts
         dedupes against the live document by that key. */
      try { history.pushState({ mfNav: url.href }, '', navPushUrl(url.href)); } catch (e) {}
    }
    navMarkActive();   /* AFTER pushState: the matcher reads window.location */
    try { window.scrollTo(0, 0); } catch (e) {}

    try {
      /* awaited so attribution stays on across the network wait, and so an inline script
         never runs before the external file it depends on */
      await navAttributingRun(async function () {
        for (const item of scripts) {
          if (item.src) {
            await new Promise(function (done) {
              let settled = false;
              var guard = 0;
              const finish = function () {
                if (settled) return;
                settled = true;
                if (guard) clearTimeout(guard);
                done();
              };
              const wait = Number(MF.navScriptTimeout);
              guard = setTimeout(function () {
                if (MF.toast) { try { MF.toast('Still waiting on ' + item.src.split('/').pop() + ' — continuing without it', 'warn'); } catch (x) {} }
                finish();
              }, wait > 0 ? wait : 8000);
              const sc = document.createElement('script');
              sc.src = item.src;
              sc.addEventListener('load', finish);
              sc.addEventListener('error', function () {
                if (MF.toast) { try { MF.toast('Could not load ' + item.src.split('/').pop(), 'warn'); } catch (x) {} }
                finish();
              });
              document.body.appendChild(sc);
              navPageScripts.push(sc);
            });
            continue;
          }
          const sc = document.createElement('script');
          sc.textContent = item.code;
          document.body.appendChild(sc);   /* classic script: executes in order */
        }
      });
    } catch (e) {
      console.error('[nav] page script error', e);
      if (MF.toast) { try { MF.toast('This page reported an error: ' + e.message, 'err'); } catch (x) {} }
    }
    /* Await this page's init (see navPageInits). Skipped when a newer click has already
       superseded this one, and capped so a page that never settles cannot hang the nav. */
    await navDrain();
    /* The chips are always-on chrome, but wireRxChips() runs once at boot and the POS branch
       returns early without injecting them. Re-wire after each swap — cheap, idempotent, and
       it refuses to double up: if the slot already holds buttons (adopted or global) we leave
       it alone, and #mfRxChipCss is guarded by id inside wireRxChips(). */
    try { navRewireChips(); } catch (e) {}
    navBar(false);
    return true;
  }
  MF.navSwap = function (href) { return navSwap(href, true); };

  /* Introspection for exactly one question: is the current page's bookkeeping
     actually being recorded? Read it after a click, before and after a swap. */
  MF.navDebug = function () {
    return { intercept: (MF.intercept || []).slice(), hooks: navPageHooks.length,
      nodes: navPageNodes.length, timers: navPageTimers.length, page: navBase(location.href),
      attributing: navAttributing };
  };

  function navIntercept() {
    /* Idempotent on purpose. DOMContentLoaded can be dispatched more than once
       (a page script replaying it, an extension, a future refactor), and a second
       install would run two swaps per click: the second one's teardown deletes
       nodes the first one inserted, which looks like a blank page. Measured. */
    if (navIntercept.on) return;
    navIntercept.on = true;
    navPageNodes = navCollect(document);   /* so the FIRST swap can clean up */
    /* Snapshot the <style> nodes the SERVER put in this head: they belong to the page
       you arrived on, so they have to leave when you do. Taken now, before any swap, so
       a <style> app.js injects later is never mistaken for page CSS. */
    /* ID'd <style> nodes are app.js's own: payFX() injects #mf-pay-fx and the rx chip
       injects #mfRxChipCss, and payFX runs BEFORE this line, so an unfiltered snapshot
       would have deleted the payment animation on the first swap. Page CSS has no id
       (manufacturers.php and settings.php both ship a bare <style>). */
    navStyleNodes = [].slice.call(document.head.querySelectorAll('style')).filter(function (n) { return !n.id; });

    document.addEventListener('click', function (e) {
      if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      const a = e.target && e.target.closest ? e.target.closest('a.mf-nav-link') : null;
      if (!a) return;
      if (a.target && a.target !== '_self') return;
      if (a.hasAttribute && a.hasAttribute('download')) return;
      const href = a.getAttribute('href') || '';
      if (href.charAt(0) === '#' || /^javascript:/i.test(href) || href.indexOf('.php') === -1) return;
      let url = null;
      try { url = new URL(href, location.href); } catch (x) { return; }
      if (url.origin !== location.origin) return;
      const want = navKey(url.href);
      if (!Array.isArray(MF.intercept) || MF.intercept.map(navKey).indexOf(want) === -1) return;
      if (want === navKey(location.href) && url.search === location.search) { e.preventDefault(); return; }
      if (navVeto(url.href)) return;   /* no preventDefault: beforeunload must still fire */
      e.preventDefault();
      navSwap(url.href, true);
    }, true);

    window.addEventListener('popstate', function (e) {
      const st = e.state;
      if (st && st.mfNav) { navSwap(st.mfNav, false); return; }
      /* Back onto the page we genuinely loaded: its nodes were removed by the
         first swap, so the only honest answer is to load it again. */
      MF.forceReload();
    });
  }

  function renderSidebar() {
    const el = document.getElementById('mf-sidebar');
    if (!el) return;
    const page = document.body.dataset.page || '';
    /* If a deep-link item matches on this page, it wins over the generic page item
       (e.g. "Low Stock" instead of "Products / Medicines") */
    const hrefActiveHere = allNavItems.some((it) => it.href && hrefMatches(it.href));
    let html = `
      <div class="mf-brand">
        <span class="mf-brand-tile" aria-hidden="true">Rx</span>
        <div class="mf-brand-name">Optms Rx<span>by Optms Tech</span></div>
      </div>
      <nav class="mf-sidebar-nav">`;
    NAV.forEach((sec) => {
      if (!sec.items) {
        if (!MF.menuAllowed(sec.label)) return;
        html += navLinkHtml(sec, page, hrefActiveHere);
        return;
      }
      /* The parent is gated too: switching "Reports" off in the portal must hide
         the whole group, not just a leaf that happens to share the name. (A
         missing MenuGate row still means allow, so untracked groups are safe.) */
      if (!MF.menuAllowed(sec.label)) return;
      const visItems = sec.items.filter((it) => MF.menuAllowed(it.label));
      if (!visItems.length) return;
      const hasActive = visItems.some((it) => itemActive(it, page, hrefActiveHere));
      html += `<div class="mf-nav-group${hasActive ? ' open' : ''}">
        <button type="button" class="mf-nav-parent${hasActive ? ' has-active' : ''}" aria-expanded="${hasActive}">
          <i class="bi bi-${sec.icon}"></i><span>${sec.label}</span><i class="bi bi-chevron-down mf-caret"></i>
        </button>
        <div class="mf-nav-sub"><div class="mf-nav-sub-inner">`;
      visItems.forEach((it) => { html += navLinkHtml(it, page, hrefActiveHere); });
      html += `</div></div></div>`;
    });
    html += `</nav>
      <div class="mf-sidebar-foot d-flex align-items-center justify-content-between">
        <span id="mfSideFoot"><i class="bi bi-shop me-1"></i></span>
        <span class="badge badge-soft-primary">build ${String(MF.build).replace(/^app-v11\./, '')}</span>
      </div>`;
    /* Identical menu? Then leave the DOM alone. Rewriting it closes whatever
       submenu the user just opened — that churn is the "menu blinks" itself. */
    if (html === lastNavHtml && el.firstElementChild) return;
    lastNavHtml = html;
    el.innerHTML = html;
    /* R118: NAV is a const literal, so "Branch · Ring Road" cannot be computed where the menu is declared.
       The chrome block holds the name api/v1/topbar.php reported for this request and repaints the link's
       text node here, after every render. Guarded: a page whose app.js predates the chrome block still
       renders the menu, it just carries the generic title. */
    if (MF.navBranchLabel) { MF.navBranchLabel(); }

    el.querySelectorAll('.mf-nav-parent').forEach((btn) => btn.addEventListener('click', () => {
      const g = btn.closest('.mf-nav-group');
      g.classList.toggle('open');
      btn.setAttribute('aria-expanded', g.classList.contains('open'));
    }));
    el.querySelectorAll('[data-stub]').forEach((a) => {
      a.addEventListener('click', (e) => { e.preventDefault(); MF.openStage2(a.dataset.stub); });
    });
    el.querySelectorAll('.mf-nav-link').forEach((a) => {
      a.addEventListener('click', () => document.querySelector('.mf-layout')?.classList.remove('sidebar-open'));
    });
  }

  /* ---------------- Topbar ---------------- */
  function renderTopbar() {
    const el = document.getElementById('mf-topbar');
    if (!el) return;
    /* R114: the feed is built by api/v1/topbar.php and painted into #mfNotifList after the
       shell has painted, so a slow feed never delays first paint and a re-render never
       closes an open dropdown under the cursor. */

    const topHtml = `
      <div class="mf-topbar-inner">
        <button class="mf-icon-btn d-lg-none" id="mfSidebarToggle" aria-label="Menu"><i class="bi bi-list"></i></button>
        <div class="mf-page-id d-none d-sm-flex" id="mfPageId" title="Store">
          <b id="mfPageName"></b>
          <span id="mfPageStore"></span>
        </div>
        <div class="mf-search-trigger" id="mfSearchTrigger" role="button" tabindex="0">
          <i class="bi bi-search"></i>
          <span>Search medicine, batch, invoice, customer...</span>
          <kbd>Ctrl K</kbd>
        </div>
        <div class="ms-auto d-flex align-items-center gap-2">
          <span id="mfRxChips" class="d-flex align-items-center gap-2"></span>

          <!-- FY / calendar chip — the year the invoices are numbered with, not a decoration -->
          <div class="dropdown d-none d-md-block">
            <button class="mf-chip" id="mfFyBtn" type="button" data-bs-toggle="dropdown" data-bs-auto-close="true"
              aria-label="Financial year and calendar">
              <i class="bi bi-calendar3 mf-chip-ico" style="--c:#B45309;--b:#FEF3E2"></i>
              <span class="mf-chip-txt"><span class="mf-chip-k">FY</span><b id="mfFyLabel">…</b></span>
            </button>
            <div class="dropdown-menu dropdown-menu-end shadow mf-drop" id="mfFyMenu" style="min-width:264px"></div>
          </div>

          <!-- Branch chip — honest about what a branch means here today.
               R123: an id on the WRAPPER and it starts hidden. A chip reading "No branch yet" is a badge
               that answers nothing and switches to nothing, so paintChrome() unhides it only when this
               tenant really has a branch. Starting hidden rather than removing it after the feed also
               means a slow feed never shows a chip that then vanishes. -->
          <div class="dropdown d-none d-lg-block is-hidden" id="mfBranchWrap">
            <button class="mf-chip" id="mfBranchBtn" type="button" data-bs-toggle="dropdown" data-bs-auto-close="true"
              aria-label="Branches">
              <i class="bi bi-diagram-3 mf-chip-ico" style="--c:#0E7490;--b:#E0F2FE"></i>
              <span class="mf-chip-txt mf-chip-col"><b id="mfBranchLabel">Store</b><span class="mf-chip-sub" id="mfBranchSub"></span></span>
            </button>
            <div class="dropdown-menu dropdown-menu-end shadow mf-drop" id="mfBranchMenu" style="min-width:290px"></div>
          </div>

          <div class="dropdown">
            <button class="mf-icon-btn mf-qa-btn" data-bs-toggle="dropdown" aria-label="Quick actions" title="Quick actions">
              <i class="bi bi-lightning-charge-fill"></i>
            </button>
            <div class="dropdown-menu dropdown-menu-end shadow mf-drop" style="min-width:262px" id="mfQaMenu">
              <h6 class="dropdown-header small-xs text-uppercase">Start something</h6>
              <a class="dropdown-item mf-qa" href="retail-pos.php"><span class="mf-qa-ico" style="--c:#176B5B;--b:#E6F1EE"><i class="bi bi-cart-plus"></i></span>New retail sale</a>
              <a class="dropdown-item mf-qa" href="wholesale-billing.php"><span class="mf-qa-ico" style="--c:#0E7490;--b:#E0F2FE"><i class="bi bi-receipt-cutoff"></i></span>New wholesale bill</a>
              <a class="dropdown-item mf-qa" href="purchase.php"><span class="mf-qa-ico" style="--c:#5B21B6;--b:#F1EDFD"><i class="bi bi-bag-plus"></i></span>Enter purchase</a>
              <a class="dropdown-item mf-qa" href="medicine-master.php?action=add"><span class="mf-qa-ico" style="--c:#C2417A;--b:#FDEDF4"><i class="bi bi-capsule"></i></span>Add medicine</a>
              <a class="dropdown-item mf-qa" href="customers.php?action=add"><span class="mf-qa-ico" style="--c:#B45309;--b:#FEF3E2"><i class="bi bi-person-plus"></i></span>Add customer</a>
              <div class="dropdown-divider"></div>
              <h6 class="dropdown-header small-xs text-uppercase">Look something up</h6>
              <a class="dropdown-item mf-qa" href="stock-overview.php"><span class="mf-qa-ico" style="--c:#1D4ED8;--b:#E8EEFD"><i class="bi bi-box-seam"></i></span>Stock position</a>
              <a class="dropdown-item mf-qa" href="customer-dues.php"><span class="mf-qa-ico" style="--c:#DC3545;--b:#FDEBEC"><i class="bi bi-cash-stack"></i></span>Who owes me</a>
              <a class="dropdown-item mf-qa" href="expiry-management.php"><span class="mf-qa-ico" style="--c:#198754;--b:#E7F5EE"><i class="bi bi-calendar2-x"></i></span>Expiry centre</a>
            </div>
          </div>

          <div class="dropdown">
            <button class="mf-icon-btn" id="mfBellBtn" data-bs-toggle="dropdown" data-bs-auto-close="outside"
              aria-label="Notifications" title="Notifications">
              <i class="bi bi-bell"></i><span class="mf-badge d-none" id="mfBellCount">0</span>
            </button>
            <div class="dropdown-menu dropdown-menu-end shadow p-0 mf-drop" style="width:360px" id="mfBellMenu">
              <div class="d-flex align-items-center justify-content-between px-3 pt-2 pb-1">
                <span class="fw-bold small"><i class="bi bi-bell-fill me-1 mf-ic-primary"></i>Notifications</span>
                <span class="d-flex align-items-center gap-2">
                  <button class="btn btn-link btn-sm text-decoration-none p-0 mf-link-xs" id="mfNotifRefresh" title="Check again now"><i class="bi bi-arrow-clockwise"></i></button>
                  <button class="btn btn-link btn-sm text-decoration-none p-0 mf-link-xs" id="mfNotifRead">Mark all read</button>
                </span>
              </div>
              <div class="mf-nfilters px-3 pb-2" id="mfNotifFilters"></div>
              <div id="mfNotifList" style="max-height:352px;overflow:auto"></div>
              <div class="d-flex align-items-center justify-content-between border-top px-3 py-2">
                <span class="small-xs text-2" id="mfNotifStamp"></span>
                <a class="btn btn-link btn-sm text-decoration-none mf-link-xs" id="mfNotifAll" href="notifications.php">Open activity centre<i class="bi bi-chevron-right ms-1"></i></a>
              </div>
            </div>
          </div>

          <a class="mf-icon-btn d-none d-sm-flex" id="mfHelpBtn" href="help-support.php" title="Help &amp; support" aria-label="Help and support">
            <i class="bi bi-question-circle"></i>
          </a>
          <div class="mf-vr d-none d-sm-block"></div>
          <!-- Segmented control: the identity half opens the profile MODAL, the caret half opens the
               menu. Both were asked for, and a single button cannot do two different things without
               the user having to remember which half does what. -->
          <div class="dropdown mf-user-group">
            <button class="btn mf-user-btn" id="mfProfileBtn" type="button" aria-label="My profile" title="My profile">
              <span class="mf-avatar" id="mfUserIni">··</span>
              <span class="mf-user-name d-none d-md-block text-start">
                <span class="d-block fw-semibold" id="mfUserName"></span>
                <span class="d-block text-2 small-xs" id="mfUserRole"></span>
              </span>
            </button><button class="btn mf-user-btn mf-user-caret" id="mfUserMenuBtn" type="button"
              data-bs-toggle="dropdown" data-bs-auto-close="true" aria-label="Account menu" title="Account menu">
              <i class="bi bi-chevron-down"></i>
            </button>
            <div class="dropdown-menu dropdown-menu-end shadow mf-drop" style="min-width:222px">
              <div class="mf-menu-head d-md-none"><b id="mfUserNameSm"></b></div>
              <a class="dropdown-item mf-qa" href="#" id="mfProfileFromMenu"><span class="mf-qa-ico is-flat" style="--c:#176B5B"><i class="bi bi-person-badge"></i></span>My profile card</a>
              <a class="dropdown-item mf-qa" href="settings.php?tab=users"><span class="mf-qa-ico is-flat" style="--c:#0E7490"><i class="bi bi-people"></i></span>Users &amp; roles</a>
              <a class="dropdown-item mf-qa" href="settings.php?tab=store"><span class="mf-qa-ico is-flat" style="--c:#5B21B6"><i class="bi bi-shop"></i></span>Store settings</a>
              <a class="dropdown-item mf-qa" href="notifications.php"><span class="mf-qa-ico is-flat" style="--c:#B45309"><i class="bi bi-bell"></i></span>Activity centre</a>
              <a class="dropdown-item mf-qa" href="help-support.php"><span class="mf-qa-ico is-flat" style="--c:#1D4ED8"><i class="bi bi-life-preserver"></i></span>Help &amp; support</a>
              <div class="dropdown-divider"></div>
              <a class="dropdown-item mf-qa mf-danger" href="#" id="mfLogoutMenu"><span class="mf-qa-ico is-flat" style="--c:#DC3545"><i class="bi bi-box-arrow-right"></i></span>Sign out</a>
            </div>
          </div>
        </div>
      </div>`;

    if (topHtml === lastTopHtml && el.firstElementChild) return;
    lastTopHtml = topHtml;
    el.innerHTML = topHtml;

    el.querySelector('#mfSidebarToggle').addEventListener('click', () =>
      document.querySelector('.mf-layout')?.classList.toggle('sidebar-open'));
    el.querySelector('#mfSearchTrigger').addEventListener('click', openSearch);
    el.querySelector('#mfSearchTrigger').addEventListener('keydown', (e) => { if (e.key === 'Enter') openSearch(); });
    /* ================= chrome module: feed, badge, profile, FY, branch =================
       Everything below is driven by api/v1/topbar.php, fetched AFTER the shell paints.
       Counts live in the DOM nodes, never in topHtml — a re-render that changed the markup
       on every poll would close an open dropdown under the user's cursor. */
    const READ_KEY = 'mf.notif.read.v1';
    const readMap = () => {
      try { const m = JSON.parse(localStorage.getItem(READ_KEY) || '{}'); return (m && typeof m === 'object') ? m : {}; }
      catch (_) { return {}; }
    };
    const markRead = (keys) => {
      try {
        const m = readMap();
        const now = Date.now();
        keys.forEach((k) => { if (k) { m[k] = now; } });
        const keep = Object.keys(m).slice(-500);          // never grow without bound
        const out = {}; keep.forEach((k) => { out[k] = m[k]; });
        localStorage.setItem(READ_KEY, JSON.stringify(out));
      } catch (_) { /* private mode, quota — the badge just stays honest */ }
    };

    const feedItems = () => {
      const f = MF._feed;
      if (f && Array.isArray(f.items)) {
        const rd = readMap();
        return f.items.map((it) => Object.assign({}, it, { unread: !rd[it.key] }));
      }
      /* Demo mode (no PHP behind the page): data.js still ships a sample feed, and the mock-up
         pages deserve a bell that is not empty. Named locally so nothing here keeps a live
         dependency on the demo dataset. */
      const demo = (!MF.Api.live && D && Array.isArray(D.notifications)) ? D.notifications : [];
      if (demo.length) {
        return demo.map((n, i) => ({
          key: 'demo:' + i, group: 'compliance', priority: 2,
          tone: n.tone === 'primary' ? 'primary' : (n.tone || 'info'), icon: n.icon || 'bell',
          title: n.title, body: n.body, meta: n.time || '', href: 'notifications.php', unread: true,
        }));
      }
      return [];
    };

    let nFilter = 'all';
    const GROUPS = [
      { id: 'compliance', label: 'Compliance', icon: 'shield-check', c: '#DC3545', b: '#FDEBEC' },
      { id: 'money', label: 'Money', icon: 'cash-stack', c: '#B45309', b: '#FEF3E2' },
      { id: 'rx', label: 'Prescriptions', icon: 'file-medical', c: '#5B21B6', b: '#F1EDFD' },
      { id: 'system', label: 'Sync', icon: 'cloud-arrow-up', c: '#0E7490', b: '#E0F2FE' },
    ];
    const groupMeta = (id) => GROUPS.find((g) => g.id === id) || { label: id, icon: 'bell', c: '#6B7280', b: '#F1F3F5' };

    /* clip(n): the first n characters, then a real ellipsis (U+2026), with trailing punctuation dropped so
       "Green Pharmacy," does not become "Green Pharmar…". Array.from rather than .slice so an emoji or a
       combined character in a shop name is never cut in half. The full value always goes in the title
       attribute, so a clipped name is still readable in one hover. */
    function clipTxt(v, n) {
        const g = Array.from(String(v == null ? '' : v).trim());
        if (g.length <= n) { return g.join(''); }
        return g.slice(0, n).join('').replace(/[\s.,;:\-]+$/, '') + '\u2026';
    }
    MF.clip = clipTxt;

    function paintBell() {
      const items = feedItems();
      const unread = items.filter((i) => i.unread).length;
      const b = document.getElementById('mfBellCount');
      if (!b) return;
      b.textContent = unread > 99 ? '99+' : String(unread);
      b.classList.toggle('d-none', unread === 0);
      const btn = document.getElementById('mfBellBtn');
      if (btn) { btn.classList.toggle('has-unread', unread > 0); btn.title = unread ? unread + ' unread notification' + (unread === 1 ? '' : 's') : 'No unread notifications'; }
    }

    function paintNotifList() {
      const box = document.getElementById('mfNotifList');
      const bar = document.getElementById('mfNotifFilters');
      if (!box) return;
      const items = feedItems();
      const counts = { all: items.length };
      GROUPS.forEach((g) => { counts[g.id] = items.filter((i) => i.group === g.id).length; });
      if (bar) {
        bar.innerHTML = [`<button type="button" class="mf-nf ${nFilter === 'all' ? 'is-on' : ''}" data-f="all">All <span>${counts.all}</span></button>`]
          .concat(GROUPS.filter((g) => counts[g.id]).map((g) =>
            `<button type="button" class="mf-nf ${nFilter === g.id ? 'is-on' : ''}" data-f="${g.id}" style="--c:${g.c};--b:${g.b}">${g.label} <span>${counts[g.id]}</span></button>`)).join('');
        bar.querySelectorAll('.mf-nf').forEach((b) => b.addEventListener('click', () => { nFilter = b.getAttribute('data-f'); paintNotifList(); }));
      }
      const shown = items.filter((i) => nFilter === 'all' || i.group === nFilter);
      if (!shown.length) {
        box.innerHTML = `<div class="mf-nempty">
            <div class="mf-nempty-ico"><i class="bi bi-${items.length ? 'funnel' : 'check2-circle'}"></i></div>
            <div class="fw-semibold" style="font-size:.85rem">${items.length ? 'Nothing in this group' : 'Nothing needs you right now'}</div>
            <div class="small-xs text-2 mt-1">${items.length ? 'Pick another group above.' : 'The bell watches expiry, stock levels, overdue dues, pending prescriptions and unsynced offline bills.'}</div>
          </div>`;
        return;
      }
      box.innerHTML = shown.map((it) => {
        const g = groupMeta(it.group);
        return `<a class="mf-notif mf-notif-link ${it.unread ? 'is-unread' : ''}" href="${MF.esc(it.href || 'notifications.php')}" data-key="${MF.esc(it.key || '')}">
            <div class="mf-notif-icon kpi-icon" style="background:${g.b};color:${g.c}"><i class="bi bi-${MF.esc(it.icon || g.icon)}"></i></div>
            <div class="flex-grow-1">
              <div class="fw-semibold" style="font-size:.79rem;color:var(--mf-text)">${MF.esc(it.title)}</div>
              <div class="text-2 small-xs mt-1">${MF.esc(it.body)}</div>
              <div class="d-flex align-items-center gap-2 mt-1">
                <span class="mf-ntag" style="background:${g.b};color:${g.c}">${g.label}</span>
                <span class="text-2 small-xs"><i class="bi bi-box-arrow-up-right me-1"></i>${MF.esc(it.meta || 'Open')}</span>
              </div>
            </div>
            ${it.unread ? '<span class="mf-nun" title="Unread"></span>' : ''}
          </a>`;
      }).join('');
      box.querySelectorAll('.mf-notif-link').forEach((a) => a.addEventListener('click', () => {
        markRead([a.getAttribute('data-key')]);
        setTimeout(() => { paintBell(); paintNotifList(); }, 0);   // back-navigations should not resurrect it
      }));
      const st = document.getElementById('mfNotifStamp');
      if (st) {
        const at = (MF._feed && MF._feed.generatedAt) ? new Date(MF._feed.generatedAt) : null;
        st.textContent = at ? ('checked ' + at.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })) : 'waiting for the first check';
      }
    }

    /* ================= R123 · two painters the chrome never had =========================
       paintPageId() fills the top bar's new left column, setAvatar() puts the user's own photo
       in the identity button. Both are idempotent and both refuse to claim data they do not
       have: an unknown store name renders nothing rather than 'Store', and a missing photo
       renders the initials that were always there. */
    function pageNameGuess() {
      /* The page's own <h1 class="page-title"> is the truth about what this screen is called —
         every page already carries one, and it is what the client's screenshot shows. Only when
         a page has none do we fall back to the NAV label for data-page, then document.title. */
      const h = document.querySelector('h1.page-title');
      const t = h ? String(h.textContent || '').replace(/\s+/g, ' ').trim() : '';
      if (t) return t.slice(0, 46);
      const pg = String((document.body && document.body.dataset.page) || '');
      if (typeof NAV !== 'undefined' && Array.isArray(NAV)) {
        for (const sec of NAV) {
          if (pg && sec.page === pg && sec.label) { return String(sec.label).slice(0, 46); }
          const hit = (sec.items || []).filter((it) => it.page === pg || (it.href && it.href.split('?')[0] === pg + '.php'))[0];
          if (hit) return String(hit.label).slice(0, 46);
        }
      }
      const d = String(document.title || '').split('\u00b7')[0].replace(/\s+/g, ' ').trim();
      return d ? d.slice(0, 46) : '';
    }
    function paintPageId() {
      const wrap = document.getElementById('mfPageId');
      const pn = document.getElementById('mfPageName');
      const ps = document.getElementById('mfPageStore');
      if (!wrap && !pn) return;
      const c = MF._chrome || {}, D = window.MF_DATA || {};
      const page = pageNameGuess();
      const identity = window.MF_STORE_IDENTITY || {};
      const store = String((c.store && c.store.name) || identity.name || (D.store && D.store.name) || '').trim();
      const gstin = String((c.store && c.store.gstin) || identity.gstin || (D.store && D.store.gstin) || '').trim();
      if (pn) {
        const chars = Array.from(store);
        pn.textContent = chars.length > 15 ? chars.slice(0, 15).join('') + '…' : store;
      }
      if (ps) {
        ps.textContent = gstin ? 'GSTIN : ' + gstin : 'GSTIN : —';
        ps.classList.remove('d-none');
      }
      if (wrap) { wrap.title = store; }
    }

    MF.setAvatar = function (u) {
      const host = document.getElementById('mfUserIni');
      const nm = String((u && u.name) || '').trim();
      const ini = nm.split(/\s+/).map((x) => x[0] || '').join('').slice(0, 2).toUpperCase() || '\u00b7\u00b7';
      /* whoami.php publishes the same relative path users-api.php wrote to users.avatar. Leading
         slashes are stripped so the value can only ever resolve under the site root. */
      const av = String((u && u.avatar) || '').replace(/^\/+/, '');
      if (host) {
        host.textContent = '';
        if (av) {
          const im = document.createElement('img');
          im.src = '/' + av;
          im.alt = nm;
          /* A photo that has been deleted on disk must not leave a torn square in the bar. */
          im.addEventListener('error', function () { host.textContent = ini; });
          host.appendChild(im);
        } else {
          host.textContent = ini;
        }
        host.title = nm ? (nm + (av ? '' : ' \u00b7 no photo yet')) : 'My profile';
      }
      return ini;
    };

    function paintChrome() {
      paintPageId();
      const c = MF._chrome || {};
      const fy = c.fy || {};
      const lbl = document.getElementById('mfFyLabel');
      if (lbl) { lbl.textContent = fy.label || (c.fyFallback ? '' : ''); }
      if (lbl && !lbl.textContent) {
        const n = new Date(), sm = 4;
        const s = (n.getMonth() + 1) >= sm ? n.getFullYear() : n.getFullYear() - 1;
        lbl.textContent = s + '-' + String(s + 1).slice(-2);
      }
      const fm = document.getElementById('mfFyMenu');
      if (fm) {
        const today = new Date();
        fm.innerHTML = `<div class="mf-fy-head">
              <div><div class="small-xs text-uppercase text-2">Financial year</div>
              <div class="mf-fy-big">FY ${MF.esc(fy.label || '—')}</div>
              <div class="small-xs text-2">${fy.from ? MF.fmtDate(fy.from) + ' → ' + (fy.to ? MF.fmtDate(fy.to) : '') : ''}</div></div>
              <div class="mf-fy-q">${MF.esc(fy.quarter || '')}</div>
            </div>
            <div class="px-3 py-2">
              <div class="d-flex justify-content-between small-xs text-2 mb-1"><span>Year progress</span><span>${fy.daysLeft != null ? fy.daysLeft + ' days left' : ''}</span></div>
              <div class="mf-fy-bar"><i style="width:${Math.round((fy.yearProgress || 0) * 100)}%"></i></div>
            </div>
            <div class="dropdown-divider"></div>
            <h6 class="dropdown-header small-xs text-uppercase">Jump to</h6>
            <a class="dropdown-item mf-qa" href="reports.php?tab=sales"><span class="mf-qa-ico" style="--c:#176B5B;--b:#E6F1EE"><i class="bi bi-graph-up"></i></span>Sales this year</a>
            <a class="dropdown-item mf-qa" href="reports.php?tab=gst"><span class="mf-qa-ico" style="--c:#0E7490;--b:#E0F2FE"><i class="bi bi-percent"></i></span>GST returns for the year</a>
            <a class="dropdown-item mf-qa" href="cash-book.php"><span class="mf-qa-ico" style="--c:#B45309;--b:#FEF3E2"><i class="bi bi-journal-text"></i></span>Cash book</a>
            <a class="dropdown-item mf-qa" href="settings.php?tab=store"><span class="mf-qa-ico" style="--c:#5B21B6;--b:#F1EDFD"><i class="bi bi-sliders"></i></span>Change the year-start month</a>
            ${fy.startMonthName ? `<div class="px-3 pb-2 small-xs text-2">Your invoices are numbered for a year that starts in ${MF.esc(fy.startMonthName)}.</div>` : ''}`;
      }

      const br = c.branch || {};
      const bl = document.getElementById('mfBranchLabel');
      const bs = document.getElementById('mfBranchSub');
      const list = Array.isArray(br.list) ? br.list : [];
      /* The STORE name goes on top, not the first branch: a shop owner reads this as "which shop am I in",
         and picking list[0] made the chip show whichever branch happened to sort first. api/v1/topbar.php
         now also says which row is main, so the caption under the name can be a fact rather than a guess:
         "Main branch" for a single-shop client, a count for a multi-shop one, and plain "Single location" /
         "No branch yet" when the table is missing or empty — never "Main branch" for a row the database
         does not actually mark as main. */
      const storeNm = String((c.store && c.store.name) || 'Store');
      /* R123 · the chip earns its space only if this tenant has a branch. kind 'none' = the locations
         table is empty, 'absent' = the table does not exist, and an empty list covers both plus a feed
         that could not read it. Hiding the whole wrapper beats printing "No branch yet": that badge
         answers no question, and its switcher would have exactly one thing to switch to. A single-branch
         tenant KEEPS the chip (it names the shop a bill is being written into) but loses the caption —
         with one location there is no other branch for it to be main of. */
      const brKind = br.kind || (list.length ? (list.length > 1 ? 'multi' : 'unnamed') : 'none');
      const brWrap = document.getElementById('mfBranchWrap');
      if (brWrap) { brWrap.classList.toggle('is-hidden', !(list.length > 0 && brKind !== 'none')); }
      if (bl) {
        bl.textContent = clipTxt(storeNm, 11);
        bl.title = storeNm;
      }
      if (bs) {
        const kind = brKind;
        const CAP = {
          'single': '',
          'multi-main': list.length + ' branches',
          'multi': list.length + ' branches',
          'unnamed': list.length + (list.length > 1 ? ' locations' : ' location'),
          'absent': 'Single location',
          'none': 'No branch yet'
        };
        /* `in`, not `||`: 'single' maps to an EMPTY caption on purpose (R123) and an empty string is
           falsy, so a || fallback turned the single-branch caption into "1 branches". Caught by running
           the painter, not by reading it. */
        const txt = (kind in CAP) ? CAP[kind] : (list.length + ' branches');
        bs.textContent = txt;
        bs.classList.toggle('d-none', txt === '');
        bs.title = br.main
          ? 'Main branch: ' + br.main + (br.mainCode ? ' (' + br.mainCode + ')' : '')
          : (txt || storeNm) + ' \u2014 this store has one location';
        bs.classList.toggle('is-multi', !!br.multi);
      }
      /* ---- R117 · the chip becomes the switcher, using only what the server already decided --------
         api/v1/topbar.php sends data.scope = {installed, known, id, name, pinned, canSwitch, options[]},
         and Scope::options() already includes the synthetic id 0 "All branches" row plus a current flag.
         canSwitch is computed by core/Scope.php as isManager() && !pinned, so this file never decides
         permission from a role label: your users.role holds a DISPLAY string ('Owner / Admin'), and a
         client-side guess at that is exactly how an owner gets locked out of their own switcher.
         When canSwitch is false the menu is R116's read-only list, character for character. */
      const sc = c.scope || {};
      const canSwitch = sc.canSwitch === true && Array.isArray(sc.options) && sc.options.length > 0;
      /* ---- R118 ask 3 · the sidebar entry names the branch this request is looking at ----------------
         NAV in app.js is a const literal, so "Branch · Ring Road" cannot be computed where the menu is
         declared; patch9 E10 calls MF.navBranchLabel() at the end of every renderSidebar() instead, which is
         why an intercepted page swap cannot silently revert the title. Three rules this keeps:
           · nodeValue, never innerHTML — a branch name is data out of locations.name and it must not be able
             to arrive as markup;
           · no scope from the server, no claim: the item stays "Branches". Picking list[0] was the mistake the
             top-bar chip already made once (see the store-name note above), and the sidebar is a worse place
             to repeat it because the title reads as a fact about the account, not about the moment;
           · the whole name always goes in the title attribute, so clipping never costs information. */
      MF._branchScopeName = (sc.known === true && sc.id !== null && sc.id !== undefined && sc.name)
        ? String(sc.name) : '';
      MF.navBranchLabel = function () {
        const sb = document.getElementById('mf-sidebar');
        if (!sb) { return false; }
        const link = sb.querySelector('a[data-mf-page="branch"]');
        if (!link) { return false; }
        const nm = String(MF._branchScopeName || '');
        const want = nm ? ('Branch \u00b7 ' + clipTxt(nm, 15)) : 'Branches';
        const tn = link.lastChild;
        if (tn && tn.nodeType === 3) {
          if (tn.nodeValue !== want) { tn.nodeValue = want; }
        } else if (link.textContent !== want) {
          /* an icon-only or wrapped label from a future render: textContent keeps it text */
          link.textContent = want;
        }
        link.title = nm
          ? ('You are viewing ' + nm + '. The numbers on that screen follow this branch.')
          : 'Every branch together. The numbers follow the whole store.';
        return true;
      };
      MF.navBranchLabel();
      const stats = {};
      list.forEach((b2) => { stats[String(b2.id)] = b2; });
      const bm = document.getElementById('mfBranchMenu');
      if (bm) {
        const moveLine = (st) => st
          ? `${MF.num(st.sent || 0)} out · ${MF.num(st.received || 0)} in${st.lastMove ? ' · last ' + MF.esc(String(st.lastMove).slice(0, 10)) : ''}`
          : 'No transfers recorded yet';
        const rows = canSwitch
          ? sc.options.map((o) => {
              const id = Number(o.id) || 0;
              const st = stats[String(id)] || null;
              const on = o.current === true || (id === 0 && (sc.id === null || sc.id === undefined));
              return `<button type="button" class="mf-branch mf-switch${on ? ' is-on' : ''}" data-loc="${id}"
                  data-name="${MF.esc(o.name)}">
                <div class="mf-branch-ico"><i class="bi bi-${id === 0 ? 'collection' : (o.isMain ? 'house-door-fill' : 'geo-alt-fill')}"></i></div>
                <div class="flex-grow-1 min-w-0">
                  <div class="fw-semibold mf-branch-nm" style="font-size:.8rem" title="${MF.esc(o.name)}">${MF.esc(clipTxt(o.name, 24))}`
                + (id !== 0 && o.code ? `<span class="mf-code-tag">${MF.esc(o.code)}</span>` : '')
                + (on ? `<span class="mf-main-tag">Viewing</span>` : '')
                + `</div>
                  <div class="small-xs text-2">${id === 0 ? 'Every branch combined' : moveLine(st)}</div>
                </div>
                <i class="bi ${on ? 'bi-check2 mf-switch-tick' : 'd-none'}"></i>
              </button>`;
            }).join('')
          : (list.length ? list.map((b2) => `<div class="mf-branch">
                <div class="mf-branch-ico"><i class="bi bi-${b2.isMain ? 'house-door-fill' : 'geo-alt-fill'}"></i></div>
                <div class="flex-grow-1 min-w-0">
                  <div class="fw-semibold mf-branch-nm" style="font-size:.8rem" title="${MF.esc(b2.name)}">${MF.esc(clipTxt(b2.name, 24))}`
                    + (b2.isMain ? `<span class="mf-main-tag">Main</span>` : '')
                    + (b2.code ? `<span class="mf-code-tag">${MF.esc(b2.code)}</span>` : '')
                    + `</div>
                  <div class="small-xs text-2">${moveLine(b2)}</div>
                </div>
              </div>`).join('')
            : `<div class="px-3 py-2 small-xs text-2">${MF.esc(br.note || 'This store runs as a single location.')}</div>`);
        bm.innerHTML = `<h6 class="dropdown-header small-xs text-uppercase">${canSwitch ? 'View this store for' : 'Locations'}</h6>` + rows
          + `<div class="px-3 pb-1 small-xs" id="mfSwitchMsg"></div>`
          + `<div class="dropdown-divider"></div>
           <div class="px-3 py-2 small-xs text-2"><i class="bi bi-info-circle me-1"></i>${MF.esc(
               (sc.installed && sc.note) ? sc.note
               : `Stock, bills and dues are recorded for the ${list.length > 1 ? 'store as a whole' : 'store'}. ${br.note || ''}`.trim())}</div>
           <a class="dropdown-item mf-qa" href="stock-transfer.php"><span class="mf-qa-ico" style="--c:#0E7490;--b:#E0F2FE"><i class="bi bi-arrow-left-right"></i></span>Move stock between locations</a>`;
        /* One request at a time, and never a reload the server has not earned. A row already marked
           is-on is a deliberate no-op: clicking the branch you are viewing must not look like a bug.
           On success the rows stay disabled on purpose — the page is reloading, and a second write
           racing that reload would change the scope out from under the numbers being drawn. */
        if (canSwitch) {
          const msg = bm.querySelector('#mfSwitchMsg');
          const btns = Array.prototype.slice.call(bm.querySelectorAll('button.mf-switch'));
          btns.forEach((btn) => {
            btn.addEventListener('click', async () => {
              if (btn.disabled || btn.classList.contains('is-on')) return;
              const id = parseInt(btn.getAttribute('data-loc'), 10);
              if (!Number.isFinite(id) || id < 0) return;
              btns.forEach((b3) => { b3.disabled = true; });
              if (msg) { msg.textContent = 'Switching…'; msg.className = 'px-3 pb-1 small-xs text-2'; }
              try {
                /* MF.Api, not fetch: it carries this app's envelope check (json.ok), the 401 redirect to
                   login.php, and MF.isOffline() — an offline till must refuse a scope change loudly
                   instead of queueing one the counter can neither see nor undo. */
                await MF.Api.post('scope.php', { location_id: id === 0 ? 'all' : id });
                if (msg) { msg.textContent = 'Now viewing ' + (id === 0 ? 'all branches' : (btn.getAttribute('data-name') || 'that branch')) + '. Reloading…'; }
                location.reload();
              } catch (e) {
                if (msg) {
                  msg.textContent = 'Not switched: ' + String((e && e.message) || 'the server did not answer').replace(/[.\s]+$/, '') + '.';
                  msg.className = 'px-3 pb-1 small-xs mf-switch-bad';
                }
                btns.forEach((b3) => { b3.disabled = false; });
              }
            });
          });
        }
      }
      /* A role with these unticked in Settings > Roles & Permissions loses the menu entry AND the
         page (core/MenuGate.php has the rows). The chrome follows the same answer instead of
         offering a link that throws a block page. */
      const gate = (sel, label) => {
        const n = document.querySelector(sel);
        if (!n) return;
        const on = !MF.menuAllowed || MF.menuAllowed(label);
        n.classList.toggle('is-gated', !on);
        if (on) { n.removeAttribute('title'); } else { n.title = 'Your role cannot open ' + label; n.removeAttribute('href'); }
      };
      gate('#mfNotifAll', 'Notifications');
      gate('#mfHelpBtn', 'Help & Support');
      paintBell();
      paintNotifList();
    }

    /* ---- the profile modal: identity, access, and the doors that need it ---- */
    function openProfileModal() {
      const me = MF._me || {};
      let host = document.getElementById('mf-profile-root');
      if (!host) {
        host = document.createElement('div');
        host.id = 'mf-profile-root';
        document.body.appendChild(host);
        host.innerHTML = `
          <div class="modal fade" id="mfProfileModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered mf-pmodal-dialog">
              <div class="modal-content mf-pmodal">
                <div class="mf-pmodal-head">
                  <span class="mf-avatar mf-avatar-lg" id="mfPmIni">··</span>
                  <div class="flex-grow-1 min-w-0">
                    <div class="mf-pmodal-name text-truncate" id="mfPmName"></div>
                    <div class="mt-1"><span class="mf-rolechip" id="mfPmRole"></span></div>
                  </div>
                  <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="mf-pmodal-meta" id="mfPmMeta"></div>
                <div class="mf-pmodal-body">
                  <div class="small-xs text-uppercase text-2 mb-2">Your access</div>
                  <div class="mf-ptiles" id="mfPmTiles"></div>
                </div>
                <div class="modal-footer">
                  <button type="button" class="btn btn-light-mf" data-bs-dismiss="modal">Close</button>
                  <button type="button" class="btn btn-mf-outline" id="mfPmHelp"><i class="bi bi-question-circle me-1"></i>Help &amp; support</button>
                  <button type="button" class="btn btn-danger" id="mfLogout"><i class="bi bi-box-arrow-right me-1"></i>Sign out</button>
                </div>
              </div>
            </div>
          </div>`;
        host.querySelector('#mfPmHelp').addEventListener('click', () => { location.href = 'help-support.php'; });
        host.querySelector('#mfLogout').addEventListener('click', (e) => {
          e.preventDefault();
          const bs = bootstrap.Modal.getInstance(host.querySelector('#mfProfileModal'));
          if (bs) { bs.hide(); }
          doSignOut();
        });
      }
      const nm = String(me.name || document.getElementById('mfUserName')?.textContent || '').trim();
      const role = String(me.role || document.getElementById('mfUserRole')?.textContent || '').trim();
      /* R123: the modal used to copy the TEXT of the top-bar badge, which after an avatar photo is an
         empty string — a big blank circle where the user's face should be. Copy the node instead. */
      const pmIni = host.querySelector('#mfPmIni');
      const topIni = document.getElementById('mfUserIni');
      if (pmIni) {
        pmIni.textContent = '';
        const live = topIni && topIni.querySelector('img');
        if (live) {
          const cp = document.createElement('img');
          cp.src = live.src; cp.alt = live.alt;
          cp.addEventListener('error', function () { pmIni.textContent = MF.setAvatar(MF._me || {}); });
          pmIni.appendChild(cp);
        } else {
          pmIni.textContent = (topIni && topIni.textContent) || '\u00b7\u00b7';
        }
      }
      host.querySelector('#mfPmName').textContent = nm || 'Signed in';
      const rc = host.querySelector('#mfPmRole');
      rc.textContent = role ? roleLabel(role) : 'Role unknown';
      rc.className = 'mf-rolechip ' + (/owner|admin/i.test(role) ? 'is-admin' : /pharmacist/i.test(role) ? 'is-rx' : 'is-staff');
      const c = MF._chrome || {};
      const st = c.store || {};
      const br = c.branch || {};
      const fy = c.fy || {};
      const tiles = [
        /* the store name gets the whole row: in a two-column grid a long name wrapped to two lines and
           this card grew taller than the ones beside it */
        st.name ? { k: 'Store', v: st.name, i: 'shop', c: '#176B5B', b: '#E6F1EE', wide: true } : null,
        st.code ? { k: 'Store code', v: st.code, i: 'hash', c: '#0E7490', b: '#E0F2FE' } : null,
        st.state ? { k: 'State', v: st.state, i: 'map', c: '#5B21B6', b: '#F1EDFD' } : null,
        st.type ? { k: 'Billing mode', v: st.type, i: 'toggle-on', c: '#B45309', b: '#FEF3E2' } : null,
        fy.label ? { k: 'Financial year', v: 'FY ' + fy.label, i: 'calendar3', c: '#C2417A', b: '#FDEDF4' } : null,
        (br.count ? { k: 'Locations', v: br.count + (br.count > 1 ? ' branches' : ' branch'), i: 'diagram-3', c: '#1D4ED8', b: '#E8EEFD' } : null),
      ].filter(Boolean);
      host.querySelector('#mfPmMeta').innerHTML = tiles.map((t) => `<div class="mf-pmeta${t.wide ? ' mf-pmeta-wide' : ''}">
            <i class="bi bi-${t.i}" style="color:${t.c};background:${t.b}"></i>
            <div class="min-w-0" style="flex:1 1 auto;overflow:hidden"><div class="small-xs text-2 text-truncate">${MF.esc(t.k)}</div><div class="mf-pmeta-v text-truncate" title="${MF.esc(String(t.v))}">${MF.esc(String(t.v))}</div></div>
          </div>`).join('') || '';
      const links = [
        { l: 'My profile & users', h: 'settings.php?tab=users', i: 'person-badge', g: 'Users' },
        { l: 'Store settings', h: 'settings.php?tab=store', i: 'shop', g: 'Store Settings' },
        { l: 'Audit logs', h: 'settings.php?tab=audit', i: 'journal-check', g: 'Audit Logs' },
        { l: 'Activity centre', h: 'notifications.php', i: 'bell', g: 'Notifications' },
        { l: 'My subscription', h: 'subscription.php', i: 'credit-card-2-front', g: 'My Subscription' },
        { l: 'Help & support', h: 'help-support.php', i: 'life-preserver', g: 'Help & Support' },
      ];
      const openCount = links.filter((x) => MF.menuAllowed(x.g)).length;
      host.querySelector('#mfPmTiles').innerHTML = links.map((x) => {
        const on = MF.menuAllowed(x.g);
        return `<a class="mf-ptile ${on ? '' : 'is-off'}" href="${on ? x.h : '#'}" ${on ? '' : 'aria-disabled="true" title="Your role cannot open this screen"'}>
            <i class="bi bi-${x.i}"></i><span>${x.l}</span>${on ? '' : '<i class="bi bi-lock-fill ms-auto small"></i>'}
          </a>`;
      }).join('') + `<div class="mf-paccess small-xs text-2 mt-2"><i class="bi bi-shield-check me-1"></i>${openCount} of ${links.length} screens on this account are open to your role.</div>`;
      new bootstrap.Modal(host.querySelector('#mfProfileModal')).show();
    }

    function roleLabel(r) {
      return { 'owner / admin': 'Owner / Admin', owner: 'Owner', admin: 'Admin', pharmacist: 'Pharmacist',
        billing_clerk: 'Billing Clerk', 'billing clerk': 'Billing Clerk', purchase_manager: 'Purchase Manager',
        'purchase manager': 'Purchase Manager', staff: 'Staff', cashier: 'Cashier' }[String(r).toLowerCase()]
        || String(r).charAt(0).toUpperCase() + String(r).slice(1);
    }

    /* ---- one round trip, after paint; late is fine, blocking boot is not ---- */
    async function loadChrome() {
      if (!MF.Api.live) { MF._chrome = MF._chrome || {}; MF._feed = MF._feed || null; paintChrome(); return; }
      try {
        const r = await MF.Api.get('topbar.php');
        const d = (r && r.data) || {};
        MF._chrome = { fy: d.fy, store: d.store, branch: d.branch, scope: d.scope };
        MF._chromeSources = d.sources || {};
        MF._feed = d.notifications || { items: [], counts: {}, total: 0 };
      } catch (e) {
        /* A missing topbar.php (not uploaded yet, or an old tenant DB) must not look like
           "no notifications": say so, and leave the bell alone. */
        MF._chromeError = String((e && e.message) || e);
      }
      paintChrome();
      /* Activity centre / help page follow the same answer instead of asking twice. */
      document.dispatchEvent(new CustomEvent('mf:chrome', { detail: MF._chrome || {} }));
    }
    MF.refreshChrome = loadChrome;

    /* One sign-out path, two doors: the modal footer and the account menu. */
    async function doSignOut() {
      const ok = await MF.confirm({ title: 'Sign out of Optms Rx?', message: 'Any unsaved bills will be lost.', confirmText: 'Sign out', tone: 'danger' });
      if (!ok) return;
      if (MF.Api.live) {
        try { await MF.Api.post('auth/logout.php'); } catch (_) { /* session already gone */ }
        MF.snapClear();
        navCacheClear();
        location.replace('login.php');
      } else {
        MF.toast('Signed out (demo). Session management ships with the PHP backend.', 'info', 'Demo mode');
      }
    }
    MF.signOut = doSignOut;

    el.querySelector('#mfProfileBtn').addEventListener('click', openProfileModal);
    el.querySelector('#mfProfileFromMenu').addEventListener('click', (e) => {
      e.preventDefault();
      const dd = el.querySelector('#mfUserMenuBtn');
      const inst = dd && window.bootstrap && bootstrap.Dropdown.getInstance(dd);
      if (inst) { inst.hide(); }
      openProfileModal();
    });
    el.querySelector('#mfLogoutMenu').addEventListener('click', (e) => { e.preventDefault(); doSignOut(); });
    el.querySelectorAll('#mfNotifRefresh').forEach((b) => b.addEventListener('click', (e) => {
      e.preventDefault(); e.stopPropagation(); loadChrome();
    }));
    el.querySelector('#mfNotifRead').addEventListener('click', (e) => {
      e.preventDefault(); e.stopPropagation();
      markRead(feedItems().map((i) => i.key));
      MF.toast('Marked as read on this device', 'info', 'Notifications');
      paintBell(); paintNotifList();
    });
    paintChrome();
    if (MF.Api.live && !(window.MF_STORE_IDENTITY && window.MF_STORE_IDENTITY.name) && !MF._identityRequest) {
      MF._identityRequest = MF.Api.get('topbar.php?identity=1').then((r) => {
        const identity = r && r.data && r.data.store;
        if (identity) { window.MF_STORE_IDENTITY = identity; paintPageId(); }
      }).catch(() => {}).finally(() => { MF._identityRequest = null; });
    }
    loadChrome();
    if (!window.__mfChromeTimer) {
      window.__mfChromeTimer = setInterval(() => { if (!document.hidden) { loadChrome(); } }, 90000);
      document.addEventListener('visibilitychange', () => { if (!document.hidden) { loadChrome(); } });
    }
    chromeCss();

    hydrateUserChip();

    /* Chrome styling lives here, not in style.css: the top bar is built by this file, so the
       rules ship with the markup they describe, and one upload covers both. Same pattern the
       Rx chips already use (#mfRxChipCss). */
    function chromeCss() {
      if (document.getElementById('mfChromeCss')) return;
      const st = document.createElement('style');
      st.id = 'mfChromeCss';
      st.textContent = `
      .mf-chip { display:inline-flex; align-items:center; gap:.45rem; height:36px; padding:0 .7rem;
        border:1px solid var(--mf-border); border-radius:10px; background:#fff; color:var(--mf-text-2);
        font-size:.76rem; font-weight:650; line-height:1; transition:background .15s,border-color .15s,box-shadow .15s; }
      .mf-chip:hover { background:#F4F8F7; border-color:#BFD8D1; box-shadow:0 1px 2px rgba(16,32,64,.06); }
      .mf-chip-ico { font-size:.95rem; color:var(--c,#6B7280); background:var(--b,#F1F3F5);
        width:22px; height:22px; border-radius:7px; display:inline-flex; align-items:center; justify-content:center; }
      .mf-chip-txt { display:flex; align-items:baseline; gap:.28rem; white-space:nowrap; }
      /* two-line identity: the name carries the weight, the branch caption sits under it in small caps.
         Both lines are capped so a long shop name clips instead of widening the chip and pushing the
         bell / profile group off a 1366px screen — which is what the earlier single-line version did. */
      .mf-chip-col { display:flex; flex-direction:column; align-items:flex-start; gap:0; min-width:0; }
      .mf-chip-col b { max-width:126px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
      .mf-chip-sub { font-size:.6rem; font-weight:700; letter-spacing:.07em; text-transform:uppercase;
        color:var(--mf-text-2); line-height:1.25; max-width:126px; overflow:hidden; text-overflow:ellipsis;
        white-space:nowrap; }
      .mf-chip-sub.is-multi { color:#0E7490; }
      .mf-branch-nm { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
      .mf-main-tag { display:inline-block; margin-left:.35rem; font-size:.58rem; font-weight:800;
        letter-spacing:.06em; text-transform:uppercase; color:#0F4C41; background:#E6F1EE;
        border:1px solid #BFD8D1; border-radius:999px; padding:0 5px; vertical-align:1px; }
      .mf-code-tag { display:inline-block; margin-left:.3rem; font-size:.6rem; font-weight:700;
        color:var(--mf-text-2); background:#F1F3F5; border-radius:5px; padding:0 4px; vertical-align:1px; }
      .mf-chip-k { color:var(--mf-text-2); font-weight:600; font-size:.66rem; letter-spacing:.06em; text-transform:uppercase; }
      .mf-chip b { color:var(--mf-text); font-weight:750; }
      .mf-icon-btn { position:relative; }
      .mf-badge { position:absolute; top:-4px; right:-5px; min-width:17px; height:17px; padding:0 4px;
        border-radius:9px; background:var(--mf-danger); color:#fff; font-size:.62rem; font-weight:800;
        line-height:17px; text-align:center; border:2px solid #fff; box-shadow:0 1px 3px rgba(220,53,69,.4); }
      .mf-icon-btn.has-unread i { color:var(--mf-primary); }
      .mf-qa-btn i { color:#B45309; }
      .mf-user-group { display:inline-flex; align-items:stretch; flex:0 0 auto; }
      .mf-user-btn { display:inline-flex; align-items:center; gap:.45rem; white-space:nowrap; flex:0 0 auto;
        border:1px solid var(--mf-border); background:#fff; border-radius:11px 0 0 11px;
        padding:.22rem .5rem .22rem .22rem; transition:background .15s,border-color .15s; }
      .mf-user-btn:hover { background:#F4F8F7; border-color:#BFD8D1; }
      .mf-user-caret { border-radius:0 11px 11px 0; border-left:0; padding:.22rem .48rem; color:var(--mf-text-2); }
      .mf-user-name { line-height:1.15; max-width:132px; overflow:hidden; }
      .mf-user-name > span { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-size:.78rem; }
      .mf-menu-head { padding:.45rem .6rem .2rem; font-size:.8rem; color:var(--mf-text); }
      .mf-drop { border:1px solid var(--mf-border); border-radius:14px; padding:.35rem; }
      .mf-drop .dropdown-item { border-radius:9px; padding:.45rem .55rem; font-size:.82rem; font-weight:600;
        transition:background .14s; }
      .mf-drop .dropdown-item:hover { background:#F3F7F6; }
      .mf-qa { display:flex; align-items:center; gap:.6rem; }
      .mf-qa-ico { width:26px; height:26px; flex:0 0 26px; border-radius:8px; display:inline-flex;
        align-items:center; justify-content:center; font-size:.82rem; background:var(--b); color:var(--c); }
      .mf-qa:hover .mf-qa-ico { transform:scale(1.06); }
      .mf-link-xs { font-size:.7rem; color:var(--mf-accent); }
      .mf-ic-primary { color:var(--mf-primary); }
      .mf-nfilters { display:flex; flex-wrap:wrap; gap:.3rem; }
      .mf-nf { border:1px solid var(--mf-border); background:#fff; color:var(--mf-text-2); border-radius:999px;
        font-size:.68rem; font-weight:700; padding:.16rem .5rem; line-height:1.5; }
      .mf-nf span { opacity:.7; margin-left:.15rem; }
      .mf-nf:hover { background:var(--b,#F4F8F7); border-color:#BFD8D1; }
      .mf-nf.is-on { background:var(--mf-primary-soft); border-color:#BFD8D1; color:var(--mf-primary-dark); }
      .mf-notif { position:relative; text-decoration:none; border-bottom:1px solid #F1F4F8; }
      .mf-notif:hover { background:#F6FAF9; }
      .mf-notif.is-unread { background:#FCFDFE; }
      .mf-notif.is-unread::before { content:''; position:absolute; left:0; top:8px; bottom:8px; width:3px;
        border-radius:3px; background:var(--mf-accent); }
      .mf-nun { width:7px; height:7px; border-radius:50%; background:var(--mf-danger); margin-top:6px; flex:0 0 7px; }
      .mf-ntag { font-size:.6rem; font-weight:800; letter-spacing:.05em; text-transform:uppercase;
        padding:.1rem .4rem; border-radius:999px; }
      .mf-nempty { text-align:center; padding:1.7rem 1rem 1.5rem; }
      .mf-link-xs.is-gated, a.is-gated { opacity:.5; cursor:not-allowed; }
      .mf-nempty-ico { width:42px; height:42px; margin:0 auto .55rem; border-radius:50%; background:#E7F5EE;
        color:#198754; display:flex; align-items:center; justify-content:center; font-size:1.2rem; }
      .mf-fy-head { display:flex; align-items:flex-start; gap:.6rem; padding:.75rem .9rem .35rem; }
      .mf-fy-big { font-size:1.15rem; font-weight:800; letter-spacing:-.02em; color:var(--mf-text); }
      .mf-fy-q { margin-left:auto; font-size:.72rem; font-weight:800; color:#B45309; background:#FEF3E2;
        border-radius:8px; padding:.2rem .5rem; }
      .mf-fy-bar { height:5px; border-radius:999px; background:#F1F4F8; overflow:hidden; }
      .mf-fy-bar i { display:block; height:100%; background:linear-gradient(90deg,#2E8B78,#176B5B); border-radius:999px; }
      .mf-branch { display:flex; align-items:center; gap:.6rem; padding:.45rem .6rem; border-radius:10px; }
      .mf-branch:hover { background:#F6FAF9; }
      /* R117: the same rows, when they are clickable. They inherit width/height from .mf-branch so the
         list does not shift between read-only and switcher mode; :focus-visible because a till keyboard
         operator has to see where they are, and is-on keeps the hover colour so a ticked row cannot be
         mistaken for an unpressed one. */
      button.mf-switch { width:100%; text-align:left; border:0; background:transparent; color:inherit;
        cursor:pointer; font:inherit; }
      button.mf-switch:disabled { cursor:default; opacity:.55; }
      button.mf-switch:focus-visible { outline:2px solid #176B5B; outline-offset:-2px; border-radius:10px; }
      .mf-branch.is-on { background:#E6F1EE; box-shadow:inset 0 0 0 1px #BFD8D1; }
      .mf-branch.is-on:hover { background:#E6F1EE; }
      .mf-switch-tick { color:#0F4D42; font-size:.95rem; }
      .mf-switch-bad { color:#B42318; }
      .mf-branch-ico { width:28px; height:28px; border-radius:9px; background:#E0F2FE; color:#0E7490;
        display:inline-flex; align-items:center; justify-content:center; }
      .mf-pmodal-dialog { max-width:420px; }
      .mf-pmodal { border:0; border-radius:18px; overflow:hidden; box-shadow:0 24px 64px rgba(16,32,64,.24); }
      .mf-pmodal-head { display:flex; align-items:center; gap:.85rem; padding:1.1rem 1.15rem .9rem;
        background:linear-gradient(180deg,#F2F8F6,#fff); border-bottom:1px solid #ECF1F4; }
      .mf-avatar-lg { width:46px; height:46px; font-size:1rem; }
      .mf-pmodal-name { font-size:1.02rem; font-weight:800; letter-spacing:-.01em; color:var(--mf-text); }
      .mf-rolechip { display:inline-block; font-size:.66rem; font-weight:800; letter-spacing:.05em;
        text-transform:uppercase; padding:.16rem .5rem; border-radius:999px; background:#F1F4F8; color:#6B7280; }
      .mf-rolechip.is-admin { background:#E6F1EE; color:#0F4D42; }
      .mf-rolechip.is-rx { background:#F1EDFD; color:#5B21B6; }
      .mf-rolechip.is-staff { background:#FEF3E2; color:#B45309; }
      .mf-pmodal-meta { display:grid; grid-template-columns:1fr 1fr; gap:.5rem .75rem; padding:.9rem 1.15rem;
        border-bottom:1px solid #F1F4F8; }
      .mf-pmeta { display:flex; align-items:center; gap:.5rem; min-width:0; overflow:hidden; }
      .mf-pmeta-wide { grid-column:1 / -1; }
      .mf-pmeta-v { white-space:nowrap; }
      .mf-pmeta i { width:26px; height:26px; flex:0 0 26px; border-radius:8px; display:inline-flex;
        align-items:center; justify-content:center; font-size:.8rem; font-style:normal; }
      .mf-pmeta-v { font-size:.8rem; font-weight:700; color:var(--mf-text); }
      .mf-pmodal-body { padding:.9rem 1.15rem 1.1rem; }
      .mf-ptiles { display:grid; grid-template-columns:1fr 1fr; gap:.45rem; }
      .mf-ptile { display:flex; align-items:center; gap:.5rem; padding:.55rem .65rem; border-radius:11px;
        border:1px solid #ECF1F4; background:#fff; font-size:.79rem; font-weight:650; color:var(--mf-text);
        text-decoration:none; transition:background .14s,border-color .14s; }
      .mf-ptile > i:first-child { color:var(--mf-primary); }
      .mf-ptile:hover { background:#F4F8F7; border-color:#BFD8D1; }
      .mf-ptile.is-off { opacity:.55; background:#FAFBFC; cursor:not-allowed; }
      .mf-ptile.is-off .bi-lock-fill { color:#9AA8B8; }
      .mf-paccess { padding-top:.35rem; }
      /* ---- R123 · account menu: the icons keep their colour and lose the tile behind them.
         is-flat is applied ONLY to the account dropdown (see chrome-markup.js); Quick actions and
         the FY menu keep their tinted squares, because there the colour is a locator and the user
         asked about the menu under their own name. */
      .mf-qa-ico.is-flat { background:transparent; box-shadow:none; }
      .mf-qa:hover .mf-qa-ico.is-flat { transform:none; }
      /* Sign out is the one thing here that leaves the screen, so it is the one item in red. */
      a.mf-danger { color:var(--mf-danger); font-weight:650; }
      a.mf-danger > span, a.mf-danger .mf-qa-ico i { color:var(--mf-danger); }
      a.mf-danger:hover { background:#FEF2F2; color:#B42318; }
      /* A profile photo, when Settings has one. object-fit means a 400x400 phone upload cannot push
         the 34px circle open; the initials are still the fallback in markup and on error. */
      .mf-avatar { overflow:hidden; }
      .mf-avatar img { display:block; width:100%; height:100%; object-fit:cover; border-radius:50%; }
      /* No branch to show -> no chip, at any viewport width. */
      #mfBranchWrap.is-hidden { display:none !important; }
      /* Top bar left: which page, in which store. Two lines, both clipped, never wrapping — the bar is
         56px and a wrapping store name would push the command bar out of place. */
      .mf-page-id { display:flex; flex-direction:column; justify-content:center; min-width:0;
        max-width:min(44vw,290px); line-height:1.16; margin-right:.1rem; }
      .mf-page-id b { font-size:.95rem; font-weight:750; color:var(--mf-text);
        white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
      .mf-page-id span { font-size:.7rem; font-weight:550; color:var(--mf-text-2);
        white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
      /* On a phone the page title is already the huge heading under the bar; showing it twice there
         costs the command bar its width, so the block only appears from sm up. */
      @media (max-width:575.98px) { .mf-page-id { display:none; } }
      /* Sidebar brand is the PRODUCT now, not the shop: a square Rx tile plus the wordmark. The shop's
         name moved to the top bar, next to the numbers it owns. */
      .mf-brand-tile { width:34px; height:34px; flex:0 0 34px; border-radius:10px; display:inline-flex;
        align-items:center; justify-content:center; background:linear-gradient(160deg,#1F9B7F,#12634F);
        color:#F2FBF8; font-weight:800; font-size:.8rem; letter-spacing:.01em;
        box-shadow:inset 0 1px 0 rgba(255,255,255,.18), 0 2px 6px rgba(18,99,79,.3); }
      @media (max-width:575.98px) { .mf-chip { display:none; } }
      `;
      document.head.appendChild(st);
    }
  }

  /* Top-right identity — real signed-in user from the session (whoami.php), never hardcoded. */
  function hydrateUserChip() {
    try {
      if (!MF.Api.live) return;
      const paint = (u) => {
        const nm = String((u && u.name) || '').trim();
        const role = String((u && u.role) || '').trim();
        if (!nm) return;   // session silent → leave placeholders
        const ini = MF.setAvatar ? MF.setAvatar(u)
          : nm.split(/\s+/).map((x) => x[0] || '').join('').slice(0, 2).toUpperCase();
        const i = document.getElementById('mfUserIni');
        /* do not wipe the photo setAvatar just inserted -- textContent on that node would remove it */
        if (i && !i.querySelector('img')) { i.textContent = ini; }
        const n = document.getElementById('mfUserName'); if (n) n.textContent = nm;
        const rl = document.getElementById('mfUserRole'); if (rl && role) rl.textContent = role.charAt(0).toUpperCase() + role.slice(1);
        const ns = document.getElementById('mfUserNameSm'); if (ns) ns.textContent = nm;
      };
      /* boot() already asked whoami, and the nav cache usually carries the answer
         from the previous page — so in the normal case this costs nothing. */
      if (MF._me && MF._me.name) { paint(MF._me); return; }
      MF.Api.get('whoami.php').then((r) => {
        const u = (r && r.data) || {};
        if (u.name) MF._me = u;
        paint(u);
      }).catch(() => {});
    } catch (e) { }
  }

  /* ---------------- Global search ---------------- */
  function openSearch() {
    let host = document.getElementById('mf-search-root');
    if (!host) {
      host = document.createElement('div'); host.id = 'mf-search-root'; document.body.appendChild(host);
      host.innerHTML = `
        <div class="modal fade" id="mfSearchModal" tabindex="-1">
          <div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered">
            <div class="modal-content overflow-hidden">
              <div class="mf-search-head">
                <i class="bi bi-search text-2"></i>
                <input type="text" class="form-control" id="mfSearchInput" placeholder="Search medicine, batch, invoice, customer..." autocomplete="off">
                <kbd class="text-2 small-xs">Esc</kbd>
              </div>
              <div id="mfSearchResults" style="max-height:60vh;overflow:auto;padding:.85rem 1rem 1rem"></div>
            </div>
          </div>
        </div>`;
      host.querySelector('.modal').addEventListener('shown.bs.modal', () => host.querySelector('#mfSearchInput').focus());
      host.querySelector('#mfSearchInput').addEventListener('input', (e) => renderSearchResults(e.target.value));
    }
    host.querySelector('#mfSearchInput').value = '';
    renderSearchResults('');
    new bootstrap.Modal(host.querySelector('#mfSearchModal')).show();
  }

  function renderSearchResults(qRaw) {
    const q = qRaw.trim().toLowerCase();
    const box = document.getElementById('mfSearchResults');
    const thumb = (icon, tone) => `<div class="sr-thumb kpi-icon tone-${tone}" style="width:34px;height:34px;flex-basis:34px"><i class="bi bi-${icon}"></i></div>`;

    if (!q) {
      box.innerHTML = `
        <div class="sr-group-label">Try searching</div>
        <div class="d-flex flex-wrap gap-2">
          ${['Paracetamol', 'AZI25', 'INV-26-0124', 'MediMart', 'Cipla'].map((s) =>
        `<button class="btn btn-light-mf btn-sm mf-srch-suggest">${s}</button>`).join('')}
        </div>
        <div class="empty-state pb-0 pt-4"><i class="bi bi-search"></i>Search across medicines, batches, invoices, customers and suppliers.</div>`;
      box.querySelectorAll('.mf-srch-suggest').forEach((b) => b.addEventListener('click', () => {
        const inp = document.getElementById('mfSearchInput'); inp.value = b.textContent; renderSearchResults(b.textContent);
      }));
      return;
    }

    const meds = D.medicines.filter((m) =>
      (m.name + ' ' + m.generic + ' ' + m.composition + ' ' + m.brandRef).toLowerCase().includes(q)).slice(0, 5);
    const bats = D.batches.filter((b) => b.batchNo.toLowerCase().includes(q)).slice(0, 5);
    const invs = D.salesInvoices.filter((i) => i.no.toLowerCase().includes(q) || i.customer.toLowerCase().includes(q)).slice(0, 4);
    const custs = D.customers.filter((c) => c.id !== 'C01' && c.name.toLowerCase().includes(q)).slice(0, 4);
    const sups = D.suppliers.filter((s) => s.name.toLowerCase().includes(q)).slice(0, 4);
    const labelOf = (x) => typeof x === 'string' ? x : (x && x.name) || '';
    const mfgs = [...new Set([...(D.manufacturers || []).map(labelOf), ...(D.medicines || []).map((m) => m.manufacturer)])]
      .filter((n) => n && n.toLowerCase().includes(q)).slice(0, 4);
    const cats = [...new Set([...(D.categories || []).map(labelOf), ...(D.medicines || []).map((m) => m.category)])]
      .filter((n) => n && n.toLowerCase().includes(q)).slice(0, 4);

    let html = '';
    if (meds.length) {
      html += `<div class="sr-group-label">Medicines</div>` + meds.map((m) => `
        <div class="sr-item" data-go="medicine-master.php">
          ${thumb('capsule', 'primary')}
          <div class="flex-grow-1">
            <div class="fw-semibold" style="font-size:.8rem">${MF.esc(m.name)} <span class="text-2 small-xs">· ${MF.esc(m.manufacturer)}</span></div>
            <div class="text-2 small-xs">Stock: ${MF.num(MF.stockOf(m.id))} ${m.unit} · MRP: ${MF.fmt(m.mrp, 2)} · GST ${m.gst}%</div>
          </div>
          ${MF.stockBadge(m)}
        </div>`).join('');
    }
    if (bats.length) {
      html += `<div class="sr-group-label">Batches</div>` + bats.map((b) => {
        const m = MF.med(b.medId); const st = MF.batchStatus(b);
        return `<div class="sr-item" data-go="batch-management.php">
          ${thumb('collection', 'info')}
          <div class="flex-grow-1">
            <div class="fw-semibold" style="font-size:.8rem">${MF.esc(m.name)} <span class="text-2">·</span> <span class="num">${MF.esc(b.batchNo)}</span></div>
            <div class="text-2 small-xs">Expiry ${MF.fmtMonthYear(b.expiry)} · Qty ${b.qty} · MRP ${MF.fmt(b.mrp, 2)}</div>
          </div>
          ${MF.statusBadge(st)}
        </div>`;
      }).join('');
    }
    if (invs.length) {
      html += `<div class="sr-group-label">Invoices</div>` + invs.map((i) => `
        <div class="sr-item" data-go="sales-invoices.php?invoice=${encodeURIComponent(i.no)}">
          ${thumb('file-earmark-text', 'success')}
          <div class="flex-grow-1">
            <div class="fw-semibold" style="font-size:.8rem">${i.no} <span class="text-2 small-xs">· ${MF.esc(i.customer)}</span></div>
            <div class="text-2 small-xs">${MF.fmtDate(i.date)} · ${i.type} · ${MF.fmt(i.amount)}</div>
          </div>
          ${MF.statusBadge(i.status)}
        </div>`).join('');
    }
    if (custs.length) {
      html += `<div class="sr-group-label">Customers</div>` + custs.map((c) => `
        <div class="sr-item" data-go="customers.php">
          ${thumb('person', 'warning')}
          <div class="flex-grow-1">
            <div class="fw-semibold" style="font-size:.8rem">${MF.esc(c.name)}</div>
            <div class="text-2 small-xs">${c.type || ''} · ${c.phone || c.mobile || ''} · Due ${MF.fmt(Number(c.due) || 0)}</div>
          </div>
          <i class="bi bi-chevron-right text-2"></i>
        </div>`).join('');
    }
    if (sups.length) {
      html += `<div class="sr-group-label">Suppliers</div>` + sups.map((s) => `
        <div class="sr-item" data-go="suppliers.php">
          ${thumb('truck', 'danger')}
          <div class="flex-grow-1">
            <div class="fw-semibold" style="font-size:.8rem">${MF.esc(s.name)}</div>
            <div class="text-2 small-xs">GSTIN ${s.gstin} · Due ${MF.fmt(s.due)}</div>
          </div>
          <i class="bi bi-chevron-right text-2"></i>
        </div>`).join('');
    }
    if (mfgs.length) {
      html += `<div class="sr-group-label">Manufacturers</div>` + mfgs.map((name) => `
        <div class="sr-item" data-go="manufacturers.php">
          ${thumb('buildings', 'info')}
          <div class="flex-grow-1">
            <div class="fw-semibold" style="font-size:.8rem">${MF.esc(name)}</div>
            <div class="text-2 small-xs">${(D.medicines || []).filter((m) => m.manufacturer === name).length} medicine(s)</div>
          </div>
          <i class="bi bi-chevron-right text-2"></i>
        </div>`).join('');
    }
    if (cats.length) {
      html += `<div class="sr-group-label">Categories</div>` + cats.map((name) => `
        <div class="sr-item" data-go="categories.php">
          ${thumb('tags', 'primary')}
          <div class="flex-grow-1">
            <div class="fw-semibold" style="font-size:.8rem">${MF.esc(name)}</div>
            <div class="text-2 small-xs">${(D.medicines || []).filter((m) => m.category === name).length} medicine(s)</div>
          </div>
          <i class="bi bi-chevron-right text-2"></i>
        </div>`).join('');
    }
    if (!html) html = `<div class="empty-state"><i class="bi bi-emoji-neutral"></i>No results for “${MF.esc(qRaw)}”.<br><span class="small">Try a medicine name, batch no, invoice no or party name.</span></div>`;
    box.innerHTML = html;
    box.querySelectorAll('.sr-item').forEach((it) => it.addEventListener('click', () => {
      window.location.href = it.dataset.go;
    }));
  }

  /* ---------------- Keyboard & backdrop ---------------- */
  document.addEventListener('keydown', (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); openSearch(); }
  });

  /* ---------------- Rx notification chips (top bar, before Quick actions) ----------------
   Two always-on chips: Scan & Send photo inbox + Rx-capture queue. On the POS page
   the REAL pill buttons (with their full engines) are relocated into this slot —
   one source of truth, zero duplication. Everywhere else a lightweight poller
   (30 s, paused on hidden tabs) keeps counts honest and glows on increase. */
  function wireRxChips(pollNow) {
    const slot = document.getElementById('mfRxChips');
    if (!slot) return;
    /* Idempotent by design. It now runs after every swap (navRewireChips), and without this
       the 30 s poller below would be installed once per visit and stack up. The POS branch is
       guarded separately by #posScanRx, so an adopted pill never counts as "already wired". */
    if (document.getElementById('glbScanRx') || document.getElementById('glbRxPend')) return;
    const paintBellDot = () => {
      const dot = document.querySelector('#mf-topbar .mf-dot');
      if (!dot) return;
      const read = (id) => { const el = document.getElementById(id); return el ? (+el.textContent || 0) : 0; };
      const scan = read('posScanRxTxt') || read('glbScanRxTxt');
      const pend = read('posRxPendTxt') || read('glbRxPendTxt');
      dot.style.display = (scan + pend) > 0 ? '' : 'none';
    };
    document.querySelector('#mf-topbar .mf-dot')?.style.setProperty('display', 'none');

    if (document.getElementById('posScanRx')) {
      // POS page: adopt the native pills — engines untouched, single source of truth.
      ['posRxPend', 'posScanRx'].forEach((pid) => {
        const el = document.getElementById(pid);
        if (!el) return;
        navAdoptedPills.push({ el: el, parent: el.parentNode, next: el.nextSibling });
        slot.appendChild(el);
      });
      setInterval(paintBellDot, 3000);
      paintBellDot();
      return;
    }

    // ---- Non-POS pages: standalone lightweight chips ----
    const styleId = 'mfRxChipCss';
    if (!document.getElementById(styleId)) {
      const st = document.createElement('style'); st.id = styleId;
      st.textContent = `
        .mf-rxchip { width:38px; height:38px; display:inline-flex; align-items:center; justify-content:center; position:relative;
          border:1px solid #e3ebf4; background:#fff; border-radius:var(--mf-radius-sm, 10px); font-size:1.05rem; cursor:pointer;
          transition:background .15s, border-color .15s, opacity .15s; }
        .mf-rxchip.is-idle { opacity:.5; }
        .mf-rxchip.is-idle .chip-badge { display:none; }
        .mf-rxchip.is-notify { animation:mfChipPulse .8s ease-in-out 3; border-color:var(--glowc); }
        .mf-rxchip.scan { border-color:#c9d8f5; color:#23408e; --glowc:#23408e; --glowc-soft:rgba(35,64,142,.5); --glowc-fade:rgba(35,64,142,0); }
        .mf-rxchip.scan:hover { background:#eaeffb; border-color:#b9cdf3; }
        .mf-rxchip.pend { border-color:#f2ddc2; color:#92600a; --glowc:#B45309; --glowc-soft:rgba(180,83,9,.5); --glowc-fade:rgba(180,83,9,0); }
        .mf-rxchip.pend:hover { background:#fdf3e6; border-color:#eccfa6; }
        .chip-badge { position:absolute; top:-6px; right:-6px; min-width:16px; height:16px; padding:0 4px; border-radius:999px;
          background:var(--glowc); color:#fff; font-size:.62rem; font-weight:800; line-height:1; font-variant-numeric:tabular-nums;
          display:inline-flex; align-items:center; justify-content:center; border:2px solid #fff; }
        @keyframes mfChipPulse {
          0% { box-shadow:0 0 0 0 var(--glowc-soft); transform:scale(1); }
          45% { box-shadow:0 0 0 7px var(--glowc-fade); transform:scale(1.06); }
          100% { box-shadow:0 0 0 0 var(--glowc-fade); transform:scale(1); }
        }`;
      document.head.appendChild(st);
    }
    slot.innerHTML = `
      <button type="button" class="mf-rxchip scan is-idle" id="glbScanRx" title="Scan & Send Rx — photos customers sent from the in-store QR"><i class="bi bi-qr-code"></i><span class="chip-badge" id="glbScanRxTxt">0</span></button>
      <button type="button" class="mf-rxchip pend is-idle" id="glbRxPend" title="Rx capture queue — prescription details still to record"><i class="bi bi-file-medical"></i><span class="chip-badge" id="glbRxPendTxt">0</span></button>`;
    document.getElementById('glbScanRx').addEventListener('click', () => { location.href = 'retail-pos.php#scanrx'; });
    document.getElementById('glbRxPend').addEventListener('click', () => { location.href = 'retail-pos.php#rxpend'; });

    let prevScan, prevPend;
    const glow = (el) => { if (!el) return; el.classList.remove('is-notify'); void el.offsetWidth; el.classList.add('is-notify'); setTimeout(() => el.classList.remove('is-notify'), 2600); };
    async function pollChips() {
      if (!(MF.Api && MF.Api.live)) return;
      try {
        const a = await MF.Api.get('rx-inbox.php?action=pending');
        const n = ((a.data && a.data.inbox) || []).length;
        const t = document.getElementById('glbScanRxTxt'); if (t) t.textContent = n;
        const c = document.getElementById('glbScanRx');
        if (c) { c.classList.toggle('is-idle', n === 0); if (prevScan !== undefined && n > prevScan) glow(c); prevScan = n; }
      } catch (e) { /* network blip — next poll */ }
      try {
        const b = await MF.Api.get('sale-audit.php?event=PENDING_RX');
        const n2 = ((b.data && b.data.pending) || []).length;
        const t2 = document.getElementById('glbRxPendTxt'); if (t2) t2.textContent = n2;
        const c2 = document.getElementById('glbRxPend');
        if (c2) { c2.classList.toggle('is-idle', n2 === 0); if (prevPend !== undefined && n2 > prevPend) glow(c2); prevPend = n2; }
      } catch (e) { /* network blip — next poll */ }
      paintBellDot();
    }
    /* pollNow=false on the post-swap rewire: two requests per click would break the
       "a swap re-runs no API call" invariant (measured by intercept.cjs section 1). The
       30 s tick below still fills the counts, and they start at 0 like a fresh boot does. */
    if (pollNow !== false) pollChips();
    setInterval(() => { if (!document.hidden) pollChips(); }, 30000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) pollChips(); });
  }

  /* ---------------- Init ---------------- */
  /* ── payment button feedback ────────────────────────────────────────────────
     Payment buttons are the only clicks in this app that move money, so they get
     a deliberate press: the button compresses, a sheen crosses it, and while the
     request that press started is still in flight it stays locked with a working
     bar — which also stops a second click posting the same payment twice.
     Delegated on purpose: page scripts keep owning their click handlers, this
     only decorates them, and every page is covered at once. Opt a single button
     out with data-pay-fx="off". */
  const PAY_TEXT = /(make payment|record payment|receive payment|post payment|save payment|add payment|pay now|pay bill|pay due|collect|settle)/i;
  function isPayButton(el) {
    if (!el || !el.classList || !el.classList.contains('btn')) return false;
    if (el.dataset && el.dataset.payFx === 'off') return false;
    if (el.disabled) return false;
    if (/(pay|due|settle|collect|receipt)/i.test(el.id || '')) return true;
    const text = (el.textContent || '').replace(/\s+/g, ' ').trim();
    return text.length <= 30 && PAY_TEXT.test(text);
  }
  let lastPayPress = null;
  function payFX() {
    if (!document.getElementById('mf-pay-fx')) {
      const st = document.createElement('style');
      st.id = 'mf-pay-fx';
      st.textContent = [
        '@keyframes mfPayPress{0%{transform:scale(1)}28%{transform:scale(.93)}62%{transform:scale(1.05)}100%{transform:scale(1)}}',
        '@keyframes mfPaySheen{from{transform:translateX(-130%)}to{transform:translateX(330%)}}',
        '.btn{transition:transform .12s ease,box-shadow .16s ease,filter .16s ease}',
        '.mf-press{animation:mfPayPress .44s cubic-bezier(.2,.9,.3,1.2);overflow:hidden;position:relative}',
        '.mf-press>i,.mf-press>span{position:relative;z-index:2}',
        '.mf-press::after{content:"";position:absolute;top:0;bottom:0;left:0;width:40%;z-index:1;background:linear-gradient(90deg,rgba(255,255,255,0),rgba(255,255,255,.6),rgba(255,255,255,0));animation:mfPaySheen .55s ease-out}',
        '.mf-busy{cursor:progress;overflow:hidden;position:relative;filter:saturate(.8)}',
        '.mf-busy::after{content:"";position:absolute;left:0;bottom:0;height:2px;width:35%;background:rgba(255,255,255,.92);animation:mfPaySheen .9s linear infinite;z-index:3}',
      ].join('');
      document.head.appendChild(st);
    }
    document.addEventListener('pointerdown', (e) => {
      const el = e.target && e.target.closest ? e.target.closest('button') : null;
      if (!isPayButton(el)) return;
      el.classList.remove('mf-press');
      void el.offsetWidth; /* force a reflow so a repeat press replays the animation */
      el.classList.add('mf-press');
      lastPayPress = el;
    }, true);
    document.addEventListener('animationend', (e) => {
      if (e.target && e.target.classList && e.target.classList.contains('mf-press')) e.target.classList.remove('mf-press');
    });
    /* Wrap the one request choke point so the lock follows the actual request,
       not a guessed duration. Only money writes hold a button. */
    const rawRequest = MF.Api.request.bind(MF.Api);
    MF.Api.request = function (path, method = 'GET', payload = null) {
      const btn = method !== 'GET' ? lastPayPress : null;
      lastPayPress = null;
      if (!btn || !/payments|due|collect|receipt|settle/i.test(String(path || ''))) {
        return rawRequest(path, method, payload);
      }
      const wasDisabled = btn.disabled;
      btn.classList.add('mf-busy');
      btn.disabled = true;
      return rawRequest(path, method, payload).finally(() => {
        btn.classList.remove('mf-busy', 'mf-press');
        if (!wasDisabled) btn.disabled = false;
      });
    };
  }

  document.addEventListener('DOMContentLoaded', async () => {
    payFX();
    navSpeed();
    navIntercept();
    /* Navigation first, network second: paint the menu and topbar from the last
       known permission state so nothing ever blanks, then let boot() correct
       them in place (a repaint is skipped when the markup has not changed). */
    /* Restore the cache FIRST: renderTopbar hydrates the user chip from MF._me,
       and painting it before the restore costs an extra whoami round trip.
       The topbar holds no permission-dependent content, so it always goes up
       immediately. The sidebar only goes up early when a cache exists: on the
       very first load after sign-in there is nothing to guess from, and painting
       the ungated menu would flash items this role must not see. */
    const warm = navCacheRestore();
    renderTopbar();
    if (warm) renderSidebar();
    try { await MF.boot(); } catch (_) { /* 401 → login redirect already issued */ }
    renderSidebar();
    renderTopbar();
    wireRxChips();
    const layout = document.querySelector('.mf-layout');
    if (layout) {
      const bd = document.createElement('div');
      bd.className = 'mf-backdrop';
      bd.addEventListener('click', () => layout.classList.remove('sidebar-open'));
      layout.appendChild(bd);
    }
  });
})();
