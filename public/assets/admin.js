// Megerősítő ablak az oldalon belül (a böngésző saját confirm() ablaka helyett), CSP-barát.
// Használat: FlowConfirm('Kérdés?', { ok: 'Törlés', danger: true }).then((igen) => …)
// Űrlapon: <form class="js-confirm" data-confirm="…" data-confirm-ok="Frissítés" data-confirm-title="…">
(() => {
  if (window.FlowConfirm) return;
  let open = null;
  window.FlowConfirm = (message, opts = {}) => new Promise((resolve) => {
    if (open) open(false);
    const prev = document.activeElement;
    const el = (tag, props = {}, ...kids) => { const n = Object.assign(document.createElement(tag), props); n.append(...kids); return n; };
    const ok = el('button', { type: 'button', className: opts.danger ? 'fc-ok is-danger' : 'fc-ok', textContent: opts.ok || 'Rendben' });
    const cancel = el('button', { type: 'button', className: 'secondary', textContent: opts.cancel || 'Mégse' });
    const title = el('h2', { id: 'fc-title', textContent: opts.title || 'Megerősítés' });
    // opts.value: kijelölt, csak olvasható mező (pl. másolandó webcím); opts.alert: csak egy gomb
    const field = opts.value !== undefined ? el('input', { className: 'fc-value', readOnly: true, value: String(opts.value) }) : null;
    const actions = el('div', { className: 'fconfirm-actions' }, ...(opts.alert ? [ok] : [cancel, ok]));
    const box = el('div', { className: 'fconfirm-box', role: 'alertdialog' },
      title, el('p', { id: 'fc-msg', textContent: message }), ...(field ? [field] : []), actions);
    box.setAttribute('aria-modal', 'true');
    box.setAttribute('aria-labelledby', 'fc-title');
    box.setAttribute('aria-describedby', 'fc-msg');
    const wrap = el('div', { className: 'fconfirm' }, box);
    const close = (val) => {
      open = null;
      document.removeEventListener('keydown', onKey, true);
      wrap.classList.add('is-closing');
      setTimeout(() => wrap.remove(), 120);
      prev?.focus?.();
      resolve(val);
    };
    const onKey = (ev) => {
      if (ev.key === 'Escape') { ev.preventDefault(); close(false); }
      if (ev.key === 'Tab') { // fókusz az ablakon belül
        const f = [field, opts.alert ? null : cancel, ok].filter(Boolean);
        const i = f.indexOf(document.activeElement);
        ev.preventDefault();
        f[(i + (ev.shiftKey ? f.length - 1 : 1)) % f.length].focus();
      }
    };
    ok.addEventListener('click', () => close(true));
    cancel.addEventListener('click', () => close(false));
    wrap.addEventListener('click', (ev) => { if (ev.target === wrap) close(false); });
    document.addEventListener('keydown', onKey, true);
    document.body.append(wrap);
    open = close;
    if (field) { field.focus(); field.select(); } else (opts.danger ? cancel : ok).focus();
  });

  // Tájékoztató üzenet ugyanabban a stílusban (a böngésző alert() ablaka helyett).
  window.FlowAlert = (message, opts = {}) => window.FlowConfirm(message, { title: 'Tájékoztatás', ok: 'Rendben', ...opts, alert: true });

  // Mentetlen változtatások: az oldalon belüli linkekre kattintva a saját ablakunk kérdez rá.
  // (Lap bezárásakor / újratöltéskor a böngésző nem enged saját ablakot, ott marad a beépített kérdése.)
  window.FlowLeaveGuard = (isDirty) => {
    let leaving = false;
    window.addEventListener('beforeunload', (ev) => { if (!leaving && isDirty()) { ev.preventDefault(); ev.returnValue = ''; } });
    document.addEventListener('submit', () => { leaving = true; setTimeout(() => { leaving = false; }, 1500); });
    document.addEventListener('click', (ev) => {
      const a = ev.target.closest('a[href]');
      if (!a || ev.defaultPrevented || ev.button !== 0 || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey) return;
      if (a.target && a.target !== '_self') return;
      const url = new URL(a.href, location.href);
      if (url.origin !== location.origin || (url.pathname === location.pathname && url.search === location.search && url.hash)) return;
      if (a.hasAttribute('download') || !isDirty()) return;
      ev.preventDefault();
      window.FlowConfirm('Vannak mentetlen változtatásaid. Ha most továbblépsz, elvesznek.', {
        title: 'Mentetlen változtatások', ok: 'Továbblépés mentés nélkül', cancel: 'Maradok', danger: true,
      }).then((yes) => { if (yes) { leaving = true; location.href = url.href; } });
    });
  };

  // Megerősítést kérő űrlapok (törlés, visszaállítás, frissítés)
  document.addEventListener('submit', (ev) => {
    const form = ev.target.closest('form.js-confirm');
    if (!form || form.dataset.confirmed === '1') return;
    ev.preventDefault();
    ev.stopImmediatePropagation();
    const submitter = ev.submitter;
    const msg = form.dataset.confirm || 'Biztos vagy benne?';
    const danger = form.dataset.confirmDanger === '1' || /törl/i.test(msg);
    window.FlowConfirm(msg, { ok: form.dataset.confirmOk || (danger ? 'Törlés' : 'Igen'), title: form.dataset.confirmTitle, danger }).then((yes) => {
      if (!yes) return;
      form.dataset.confirmed = '1';
      form.requestSubmit(submitter && form.contains(submitter) ? submitter : undefined);
      delete form.dataset.confirmed;
    });
  }, true);

  // Bezárható, megjegyzett figyelmeztetések: <p data-dismiss="kulcs">… <button class="js-dismiss">✕</button></p>
  const dismissed = (k) => { try { return localStorage.getItem('flowDismiss:' + k) === '1'; } catch { return false; } };
  document.querySelectorAll('[data-dismiss]').forEach((n) => { if (dismissed(n.dataset.dismiss)) n.hidden = true; });
  document.addEventListener('click', (ev) => {
    const btn = ev.target.closest('.js-dismiss');
    const box = btn?.closest('[data-dismiss]');
    if (!box) return;
    box.hidden = true;
    try { localStorage.setItem('flowDismiss:' + box.dataset.dismiss, '1'); } catch { /* privát mód */ }
  });

  // Lenyíló sor-menük (<details class="row-menu">): kattintásra máshol / Esc bezárja.
  document.addEventListener('click', (ev) => {
    for (const d of document.querySelectorAll('details.row-menu[open]')) if (!d.contains(ev.target)) d.open = false;
  });
  document.addEventListener('keydown', (ev) => {
    if (ev.key === 'Escape') for (const d of document.querySelectorAll('details.row-menu[open]')) { d.open = false; d.querySelector('summary')?.focus(); }
  });

  // Hosszabb műveletek: a gomb jelzi, hogy dolgozunk, és nem küldhető el kétszer.
  document.addEventListener('submit', (ev) => {
    const form = ev.target.closest('form[data-busy]');
    if (!form || ev.defaultPrevented) return;
    const btn = form.querySelector('button[type=submit], button:not([type])');
    if (btn) setTimeout(() => { btn.disabled = true; btn.textContent = form.dataset.busy; }, 0);
  });
})();

// Veszélyes művelet: a gomb csak akkor aktív, ha a megerősítő szót pontosan begépelték (<input data-phrase="…"> + <button data-phrase-btn>)
(() => {
  document.querySelectorAll('input[data-phrase]').forEach((inp) => {
    const btn = inp.form?.querySelector('[data-phrase-btn]');
    if (!btn) return;
    const check = () => { btn.disabled = inp.value.trim().toLocaleUpperCase('hu') !== inp.dataset.phrase; };
    inp.addEventListener('input', check);
    check();
  });
})();
