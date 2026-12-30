// FlowCMS süti-hozzájárulás (GDPR): sáv / doboz / ablak, kategóriák, naplózás, szkriptek betöltése csak hozzájárulás után.
// A döntés a böngésző localStorage-ében van (nem süti). Bárhol megnyitható: <a href="#suti-beallitasok"> vagy [data-consent-open].
(() => {
  'use strict';
  const KEY = 'flowConsent';
  const CATS = ['preferences', 'statistics', 'marketing'];
  const el = (tag, props = {}, kids = []) => { const n = Object.assign(document.createElement(tag), props); for (const k of [].concat(kids)) if (k != null) n.append(k); return n; };
  const rnd = () => [...crypto.getRandomValues(new Uint8Array(16))].map((b) => b.toString(16).padStart(2, '0')).join('');
  const ANIMS = ['soft', 'fade', 'slide', 'side', 'zoom', 'pop', 'flip', 'blur', 'none'];
  const isColor = (c) => /^#[0-9a-f]{6}(?:[0-9a-f]{2})?$/i.test(c || '');
  let cfg = null;
  let root = null;
  const loaded = new Set();

  function stored() {
    try {
      const s = JSON.parse(localStorage.getItem(KEY) || 'null');
      if (!s || s.v !== cfg.version || Date.now() - s.ts > cfg.expiryDays * 86400000) return null;
      return s;
    } catch { return null; }
  }

  // ---- külső szkriptek (Google Consent Mode v2-vel) ----
  const usesGoogle = () => (cfg.scripts || []).some((s) => s.type === 'ga4' || s.type === 'gtm');
  function gtagInit() {
    window.dataLayer = window.dataLayer || [];
    window.gtag = window.gtag || function () { window.dataLayer.push(arguments); };
    window.gtag('consent', 'default', { ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'denied', functionality_storage: 'granted', security_storage: 'granted', wait_for_update: 500 });
  }
  function addScript(src) {
    if (loaded.has(src)) return;
    loaded.add(src);
    document.head.append(el('script', { src, async: true }));
  }
  function loadScripts(cats) {
    if (usesGoogle()) {
      const st = (c) => (cats.includes(c) ? 'granted' : 'denied');
      window.gtag('consent', 'update', { analytics_storage: st('statistics'), ad_storage: st('marketing'), ad_user_data: st('marketing'), ad_personalization: st('marketing') });
    }
    for (const s of cfg.scripts || []) {
      if (!cats.includes(s.cat) || loaded.has(s.type + s.id)) continue;
      loaded.add(s.type + s.id);
      if (s.type === 'ga4') { addScript(`https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(s.id)}`); window.gtag('js', new Date()); window.gtag('config', s.id); }
      else if (s.type === 'gtm') { window.dataLayer.push({ 'gtm.start': Date.now(), event: 'gtm.js' }); addScript(`https://www.googletagmanager.com/gtm.js?id=${encodeURIComponent(s.id)}`); }
      else if (s.type === 'fbpixel') {
        if (!window.fbq) {
          const f = window.fbq = function () { f.callMethod ? f.callMethod.apply(f, arguments) : f.queue.push(arguments); };
          window._fbq = f; f.push = f; f.loaded = true; f.version = '2.0'; f.queue = [];
        }
        addScript('https://connect.facebook.net/en_US/fbevents.js');
        window.fbq('init', s.id); window.fbq('track', 'PageView');
      } else if (s.type === 'src') addScript(s.id);
    }
  }
  function dropCookies(cats) {
    // visszavont hozzájárulásnál a jól ismert követő sütik törlése
    const patterns = [];
    if (!cats.includes('statistics')) patterns.push(/^_ga/, /^_gid$/, /^_gat/);
    if (!cats.includes('marketing')) patterns.push(/^_fbp$/, /^_fbc$/, /^_gcl/);
    for (const c of document.cookie.split(';')) {
      const name = c.split('=')[0].trim();
      if (!patterns.some((p) => p.test(name))) continue;
      for (const domain of ['', location.hostname, '.' + location.hostname.replace(/^www\./, '')]) {
        document.cookie = `${name}=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/${domain ? '; domain=' + domain : ''}`;
      }
    }
  }

  function apply(cats) {
    loadScripts(cats);
    document.dispatchEvent(new CustomEvent('flowconsent', { detail: { categories: cats } }));
  }

  function decide(action, cats) {
    const prev = stored();
    const s = { id: prev?.id || rnd(), v: cfg.version, ts: Date.now(), cats };
    try { localStorage.setItem(KEY, JSON.stringify(s)); } catch { /* privát mód: csak erre a látogatásra */ }
    fetch('/_consent', { method: 'POST', keepalive: true, credentials: 'omit', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id: s.id, v: s.v, a: action, c: cats, p: location.pathname }) }).catch(() => {});
    close();
    const revoked = prev && prev.cats.some((c) => !cats.includes(c));
    dropCookies(cats);
    if (revoked && loaded.size) { location.reload(); return; } // a már betöltött szkriptek csak újratöltéssel tűnnek el
    apply(cats);
  }

  function close() {
    const r = root;
    root = null;
    document.documentElement.classList.remove('fc-lock');
    if (r) {
      // eltűnés animációval (ha be van kapcsolva és a látogató nem kért mozgáscsökkentést)
      const ms = parseInt(r.style.getPropertyValue('--fc-ad'), 10) || 400;
      if (r.dataset.out === '1' && !r.classList.contains('fc-anim-none') && !reduced()) {
        r.classList.add('fc-out');
        r.setAttribute('aria-hidden', 'true');
        setTimeout(() => r.remove(), Math.min(ms, 600));
      } else r.remove();
    }
    reopenBtn();
  }
  const reduced = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
  function onPolicyPage(c) {
    if (!c.policyUrl) return false;
    try { return new URL(c.policyUrl, location.href).pathname.replace(/\/$/, '') === location.pathname.replace(/\/$/, ''); } catch { return false; }
  }

  // ---- megjelenítés ----
  function render(c, opts = {}) {
    const preview = !!opts.preview;
    const cur = preview ? null : stored();
    const cats = Object.keys(c.cats || {}).filter((k) => CATS.includes(k));
    // az adatkezelési oldalon az ablak nem takarhatja el a tájékoztatót: ott dobozként jelenik meg
    if (!preview && c.layout === 'modal' && onPolicyPage(c)) c = { ...c, layout: 'box-right' };
    const anim = ANIMS.includes(c.anim) ? c.anim : 'soft';
    const box = el('div', { className: 'fc-box' + (c.font ? ` ff-${c.font}` : '') });
    const r = el('div', { className: `fc-root fc-${c.layout} fc-btn-${c.btnStyle} fc-shadow-${c.shadow} fc-anim-${anim}` + (preview ? ' fc-preview' : '') }, [
      c.layout === 'modal' ? el('div', { className: 'fc-overlay' }) : null, box]);
    r.style.setProperty('--fc-ad', `${Math.max(150, Math.min(1500, +c.animDur || 400))}ms`);
    r.dataset.out = c.animOut === false || c.animOut === '' ? '0' : '1';
    const vars = { '--fc-bg': c.bg, '--fc-fg': c.fg, '--fc-ac': c.accent, '--fc-acfg': c.accentFg, '--fc-b2': c.btn2Bg, '--fc-b2fg': c.btn2Fg, '--fc-ov': c.overlay };
    for (const [k, v] of Object.entries(vars)) if (isColor(v)) r.style.setProperty(k, v);
    r.style.setProperty('--fc-r', `${+c.radius}px`); r.style.setProperty('--fc-br', `${+c.btnRadius}px`); r.style.setProperty('--fc-w', `${+c.width}px`);
    r.setAttribute('role', 'dialog');
    r.setAttribute('aria-label', c.title || 'Sütibeállítások');
    if (c.layout === 'modal') r.setAttribute('aria-modal', 'true');

    const msg = el('p', { className: 'fc-msg', textContent: c.message + ' ' });
    if (c.policyUrl) {
      const a = el('a', { href: c.policyUrl, className: 'fc-policy', textContent: c.policyLabel });
      if (c.policyNewTab) { a.target = '_blank'; a.rel = 'noopener'; }
      msg.append(a);
    }
    const prefs = el('div', { className: 'fc-prefs', hidden: !opts.prefs });
    const row = (key, label, desc, checked, locked) => {
      const input = el('input', { type: 'checkbox', checked, disabled: locked });
      input.dataset.cat = key;
      return el('label', { className: 'fc-cat' + (locked ? ' is-locked' : '') }, [
        el('span', { className: 'fc-cat-text' }, [el('b', { textContent: label }), el('small', { textContent: desc })]),
        el('span', { className: 'fc-switch' }, [input, el('span', { className: 'fc-slider', ariaHidden: 'true' })]),
      ]);
    };
    prefs.append(row('necessary', c.necessaryLabel, c.necessaryDesc, true, true));
    for (const k of cats) prefs.append(row(k, c.cats[k].label, c.cats[k].desc, cur ? cur.cats.includes(k) : false, false));

    const btn = (label, kind, fn) => {
      const b = el('button', { type: 'button', className: `fc-btn fc-btn--${kind}`, textContent: label });
      b.addEventListener('click', fn);
      return b;
    };
    const chosen = () => [...prefs.querySelectorAll('input[data-cat]:checked')].map((i) => i.dataset.cat).filter((k) => k !== 'necessary');
    const act = (fn) => () => { if (!preview) fn(); };
    const actions = el('div', { className: 'fc-actions' });
    const draw = () => {
      const open = !prefs.hidden;
      actions.replaceChildren(
        open ? btn(c.btnSave, 'secondary', act(() => decide('custom', chosen()))) : btn(c.btnSettings, 'link', () => { prefs.hidden = false; draw(); prefs.querySelector('input:not([disabled])')?.focus(); }),
        btn(c.btnReject, c.equalButtons ? 'primary' : 'secondary', act(() => decide('none', []))),
        btn(c.btnAccept, 'primary', act(() => decide('all', cats))),
      );
    };
    draw();
    box.append(el('p', { className: 'fc-title', textContent: c.title }), msg, prefs, actions);
    if (preview) { opts.mount.replaceChildren(r); return r; }
    root?.remove(); root = null;
    document.getElementById('fc-reopen')?.remove();
    root = r;
    document.body.append(r);
    if (c.layout === 'modal') document.documentElement.classList.add('fc-lock');
    // ablaknál (és újranyitáskor) a fókusz a dobozba kerül, hogy billentyűzettel is kezelhető legyen
    if (c.layout === 'modal' || opts.prefs) requestAnimationFrame(() => box.querySelector('input:not([disabled]), .fc-btn')?.focus({ preventScroll: true }));
    return r;
  }

  function reopenBtn() {
    if (!cfg || cfg.reopen === 'none' || document.getElementById('fc-reopen') || root) return;
    const b = el('button', { type: 'button', id: 'fc-reopen', className: `fc-reopen fc-reopen--${cfg.reopen}`, title: cfg.reopenLabel, ariaLabel: cfg.reopenLabel });
    b.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20.5 12.6A8.6 8.6 0 1111.4 3.5a3 3 0 003.6 3.6 3 3 0 003.9 3.9 2.6 2.6 0 001.6 1.6z"/><path d="M8.5 9.5h.01M15 15h.01M10 15.5h.01M12 12h.01"/></svg>';
    const c = cfg;
    if (isColor(c.accent)) b.style.setProperty('--fc-ac', c.accent);
    if (isColor(c.accentFg)) b.style.setProperty('--fc-acfg', c.accentFg);
    b.addEventListener('click', () => open());
    document.body.append(b);
  }

  let timer = 0;
  function open() { clearTimeout(timer); render(cfg, { prefs: true }); }

  window.FlowConsent = {
    render,
    open: () => cfg && open(),
    has: (cat) => cat === 'necessary' || !!stored()?.cats.includes(cat),
    categories: () => stored()?.cats || null,
  };

  const cfgEl = document.getElementById('flow-consent');
  if (!cfgEl) return;
  try { cfg = JSON.parse(cfgEl.textContent); } catch { return; }
  if (usesGoogle()) gtagInit();
  document.addEventListener('click', (ev) => {
    const a = ev.target.closest?.('a[href$="#suti-beallitasok"], [data-consent-open]');
    if (a) { ev.preventDefault(); open(); }
  });
  const s = stored();
  if (s) { apply(s.cats); reopenBtn(); }
  else if (+cfg.animDelay > 0) timer = setTimeout(() => { if (!root) render(cfg); }, Math.min(10, +cfg.animDelay) * 1000);
  else render(cfg);
})();
