/*
 * Megjelenés → Weboldal: élő előnézet. Ugyanazokat az osztályokat és CSS-változókat teszi az előnézet
 * <body> elemére, mint a szerver (SiteStyle::classes / css), CSSOM-mal (a CSP nem enged inline stílust).
 */
(() => {
  'use strict';
  const form = document.getElementById('site-form');
  const frame = document.getElementById('site-preview');
  const dirtyNote = document.getElementById('site-dirty');
  const el = (tag, props = {}, kids = []) => { const n = Object.assign(document.createElement(tag), props); n.append(...kids); return n; };
  let dirty = false;
  const markDirty = () => { dirty = true; dirtyNote.hidden = false; };
  window.FlowLeaveGuard?.(() => dirty);
  form.addEventListener('submit', () => { dirty = false; });

  const val = (k) => {
    const f = form.elements[`site[${k}]`];
    if (!f) return '';
    if (f instanceof RadioNodeList) return f.value;
    return f.type === 'checkbox' ? f.checked : f.value;
  };
  const state = () => Object.fromEntries(['layout', 'width', 'bgType', 'bgColor', 'gradFrom', 'gradTo', 'gradKind', 'gradAngle', 'bgImage',
    'bgSize', 'bgPos', 'bgFixed', 'bgOpacity', 'bgBlur', 'bgMask', 'ovColor', 'ovOpacity', 'pattern', 'patColor', 'boxBg', 'shadow', 'radius', 'margin'].map((k) => [k, val(k)]));

  function apply() {
    const s = state();
    // a panel: csak a releváns mezők
    for (const n of form.querySelectorAll('[data-boxed-only]')) n.hidden = s.layout !== 'boxed';
    for (const n of form.querySelectorAll('[data-bg]')) n.hidden = !n.dataset.bg.split(' ').includes(s.bgType);
    for (const n of form.querySelectorAll('output[data-for]')) n.textContent = `${val(n.dataset.for)}${n.dataset.unit || ''}`;
    const body = frame.contentDocument && frame.contentDocument.body;
    if (!body) return;
    const c = [`site-${s.layout}`];
    if (s.layout === 'boxed') c.push(`site-sh-${s.shadow}`, `site-r-${s.radius}`, `site-m-${s.margin}`);
    body.className = c.join(' ');
    window.FlowSiteBg.apply(body, s);
    const set = (k, v) => (v === null ? body.style.removeProperty(k) : body.style.setProperty(k, v));
    set('--site-w', `${s.width}px`);
    set('--max', s.layout === 'boxed' ? 'calc(var(--site-w) - 2.5rem)' : `${s.width}px`);
    set('--site-box', s.boxBg || null);
  }

  // színek átlátszósággal
  const picks = {};
  for (const row of form.querySelectorAll('[data-site-color]')) {
    const hidden = row.querySelector('input[type=hidden]');
    const pick = window.FlowColor.control({ value: hidden.value, fallback: row.dataset.fallback || '#ffffff', label: row.querySelector('span').textContent,
      onInput: (v) => { hidden.value = v; row.classList.remove('is-default'); apply(); markDirty(); } });
    row.querySelector('span').after(pick.el);
    picks[row.dataset.siteColor] = { row, hidden, pick };
    row.querySelector('[data-clear]').addEventListener('click', () => { hidden.value = ''; pick.set(''); row.classList.add('is-default'); apply(); markDirty(); });
  }
  // alapértékek visszaállítása (részenként vagy mind): csak az űrlapot és az előnézetet állítja, a Mentés teszi véglegessé
  const DEFAULTS = JSON.parse(document.getElementById('site-defaults')?.textContent || '{}');
  function reset(keys) {
    for (const k of keys) {
      if (!(k in DEFAULTS)) continue;
      const v = DEFAULTS[k];
      if (picks[k]) { picks[k].hidden.value = v; picks[k].pick.set(v); picks[k].row.classList.toggle('is-default', v === ''); continue; }
      const f = form.elements[`site[${k}]`];
      if (!f) continue;
      if (f instanceof RadioNodeList) { for (const r of f) r.checked = r.value === String(v); }
      else if (f.type === 'checkbox') f.checked = !!v;
      else f.value = String(v);
    }
    apply(); markDirty();
    const note = document.getElementById('site-reset-note');
    if (note) note.hidden = false;
  }
  for (const btn of form.querySelectorAll('[data-reset]')) {
    btn.addEventListener('click', () => reset(btn.dataset.reset === 'all' ? Object.keys(DEFAULTS) : btn.dataset.reset.split(' ')));
  }
  form.addEventListener('input', () => { apply(); markDirty(); });
  form.addEventListener('change', () => { apply(); markDirty(); });
  frame.addEventListener('load', apply);
  apply();

  // háttérkép a médiatárból
  const mediaCfg = JSON.parse(document.getElementById('media-config').textContent);
  form.querySelector('[data-pick]')?.addEventListener('click', () => {
    if (!window.FlowMedia) return;
    const body = el('div', { className: 'picker-body' });
    const close = el('button', { type: 'button', className: 'secondary', textContent: '✕ Bezárás' });
    const modal = el('div', { className: 'picker-modal', role: 'dialog', ariaLabel: 'Háttérkép kiválasztása' }, [
      el('div', { className: 'picker-box' }, [el('div', { className: 'picker-head' }, [el('h2', { textContent: 'Háttérkép kiválasztása – tölts fel újat, vagy válassz a médiatárból' }), close]), body]),
    ]);
    const done = () => { modal.remove(); document.removeEventListener('keydown', esc, true); };
    const esc = (e) => { if (e.key === 'Escape') { e.stopPropagation(); done(); } };
    close.addEventListener('click', done);
    modal.addEventListener('click', (e) => { if (e.target === modal) done(); });
    document.addEventListener('keydown', esc, true);
    document.body.append(modal);
    FlowMedia.mount(body, mediaCfg, { picker: true, accept: 'image', onPick: (file) => {
      done();
      form.elements['site[bgImage]'].value = file.url;
      apply(); markDirty();
    } });
  });

  // eszköznézet
  const stage = document.querySelector('.site-frame');
  for (const b of document.querySelectorAll('.site-devices button')) {
    b.addEventListener('click', () => {
      stage.dataset.device = b.dataset.device;
      for (const x of document.querySelectorAll('.site-devices button')) x.classList.toggle('on', x === b);
    });
  }
})();
