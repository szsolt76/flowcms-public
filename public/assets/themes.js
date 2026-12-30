/*
 * Megjelenés → Témák → szerkesztő: élő előnézet. Ugyanazokat a CSS-változókat teszi az előnézet <html> elemére,
 * mint a szerver (ThemeManager::vars), CSSOM-mal (a CSP nem enged inline stílust).
 */
(() => {
  'use strict';
  const form = document.getElementById('theme-form');
  if (!form) return;
  const frame = document.getElementById('site-preview');
  const cfg = JSON.parse(document.getElementById('theme-config').textContent);
  const dirtyNote = document.getElementById('site-dirty');
  let dirty = false;
  const markDirty = () => { dirty = true; dirtyNote.hidden = false; };
  window.FlowLeaveGuard?.(() => dirty);
  form.addEventListener('submit', () => { dirty = false; });

  const VARS = { accent: '--accent', accent2: '--accent2', bg: '--bg', surface: '--surface', fg: '--fg', heading: '--heading', muted: '--muted', line: '--line', link: '--link',
    hdBg: '--hd-bg', hdFg: '--hd-fg', ftBg: '--ft-bg', ftFg: '--ft-fg', font: '--font', fontHead: '--font-h', size: '--fs', lineH: '--lh',
    headW: '--h-w', headCase: '--h-tt', headSp: '--h-ls', btnR: '--btn-r', btnCase: '--btn-tt', btnW: '--btn-w',
    hdAcc: '--hd-acc', ftAcc: '--ft-acc', mColor: '--mn-c', mHover: '--mn-ch', mActive: '--mn-ca', mBgHover: '--mn-bh', mSubBg: '--mn-sb', mSubFg: '--mn-sc',
    hdImg: '--th-hd-img', hdOv: '--th-hd-ov', ftImg: '--th-ft-img', ftOv: '--th-ft-ov', bgImg: '--th-bg-img' };
  // a témát követő menük (.fm-th) osztályai: ThemeManager::menuStyle → MenuManager::classes
  const MENU = { mEffect: ['fm-fx-', 'effect'], mSize: ['fm-size-', 'size'], mWeight: ['fm-w-', 'weight'], mSpacing: ['fm-sp-', 'spacing'], mDrop: ['fm-dd-', 'dropdown'] };
  const URL_RE = /^\/(?:uploads|assets\/themes)\/(?!.*\.\.)[A-Za-z0-9._~\/-]{1,200}\.(?:svg|png|jpe?g|webp|gif|avif)$/;
  const val = (k) => form.elements[`t[${k}]`]?.value ?? '';
  const stack = (v) => cfg.stacks[v] || (v.startsWith('g:') && cfg.installed[v.slice(2)]) || cfg.stacks.system;
  const css = (k, v) => {
    switch (k) {
      case 'font': return stack(v);
      case 'fontHead': return v ? stack(v) : '';
      case 'size': return `${v}px`;
      case 'lineH': return String(Number(v) / 100);
      case 'headCase': case 'btnCase': return v === 'upper' ? 'uppercase' : 'none';
      case 'headSp': return Number(v) === 0 ? 'normal' : `${Number(v) / 100}em`;
      case 'btnR': return Number(v) >= 40 ? '999px' : `${v}px`;
      case 'hdImg': case 'ftImg': case 'bgImg': return URL_RE.test(v) ? `url("${v}")` : '';
      case 'hdOv': return val('hdImg') ? `${v}%` : '';
      case 'ftOv': return val('ftImg') ? `${v}%` : '';
      default: return v;
    }
  };
  const lum = (hex) => {
    const m = /^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})/i.exec(hex || '');
    if (!m) return 1;
    const c = m.slice(1).map((x) => { const s = parseInt(x, 16) / 255; return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4; });
    return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
  };
  const contrast = (a, b) => { const [x, y] = [lum(a), lum(b)].sort((p, q) => q - p); return (x + 0.05) / (y + 0.05); };
  const outputs = { hdOv: (v) => `${v}%`, ftOv: (v) => `${v}%`, size: (v) => `${v} px`, lineH: (v) => (Number(v) / 100).toFixed(2), headSp: (v) => (Number(v) === 0 ? 'normál' : `${Number(v) / 100} em`), btnR: (v) => (Number(v) >= 40 ? 'kapszula' : `${v} px`) };

  function apply() {
    for (const o of form.querySelectorAll('output[data-for]')) o.textContent = (outputs[o.dataset.for] || String)(val(o.dataset.for));
    // olvashatóság: a szöveg és a háttér kontrasztja (WCAG AA: legalább 4,5)
    const warn = document.getElementById('th-contrast');
    const r1 = contrast(val('fg'), val('bg')), r2 = contrast(val('fg'), val('surface'));
    const r = Math.min(r1, r2);
    warn.hidden = r >= 4.5;
    warn.textContent = `⚠ A szöveg nehezen olvasható a háttéren (kontraszt ${r.toFixed(1)} : 1; legalább 4,5 ajánlott).`;
    const doc = frame.contentDocument;
    if (!doc?.documentElement) return;
    const root = doc.documentElement;
    for (const [k, v] of Object.entries(VARS)) {
      const x = css(k, val(k));
      root.style.setProperty(v, x === '' ? 'initial' : x); // initial = nincs érték, a theme.css alapértéke érvényes
    }
    root.style.setProperty('color-scheme', lum(val('bg')) < 0.18 ? 'dark' : 'light');
    // fejléc-, lábléc- és háttérstílus: a <body> th-* osztályai (ThemeManager::bodyClasses)
    const body = doc.body;
    if (body) {
      for (const c of [...body.classList]) if (c.startsWith('th-')) body.classList.remove(c);
      if (val('hdStyle') && val('hdStyle') !== 'plain') body.classList.add(`th-hd-${val('hdStyle')}`);
      if (val('hdImg')) body.classList.add('th-hd-img');
      if (val('ftStyle') && val('ftStyle') !== 'plain') body.classList.add(`th-ft-${val('ftStyle')}`);
      if (val('ftImg')) body.classList.add('th-ft-img');
      if (val('bgImg')) body.classList.add('th-bg-img', `th-bg-${val('bgMode') || 'cover'}`);
      for (const nav of doc.querySelectorAll('.fm.fm-th')) {
        for (const [k, [pre]] of Object.entries(MENU)) {
          for (const c of [...nav.classList]) if (c.startsWith(pre)) nav.classList.remove(c);
          nav.classList.add(pre + val(k));
        }
        nav.classList.toggle('fm-upper', val('mCase') === 'upper');
      }
    }
  }

  // színek (az opcionálisak törölhetők = nincs)
  const pickers = {};
  for (const row of form.querySelectorAll('[data-theme-color]')) {
    const hidden = row.querySelector('input[type=hidden]');
    const label = row.querySelector('span').childNodes[0].textContent.trim();
    const pick = window.FlowColor.control({ value: hidden.value, fallback: row.dataset.fallback || '#ffffff', label,
      onInput: (v) => { hidden.value = v; row.classList.remove('is-default'); apply(); markDirty(); } });
    row.querySelector('span').after(pick.el);
    pickers[row.dataset.themeColor] = { pick, hidden, row };
    row.querySelector('[data-clear]')?.addEventListener('click', () => { hidden.value = ''; pick.set(''); row.classList.add('is-default'); apply(); markDirty(); });
  }
  // képek: médiatár, beépített témaképek, törlés
  const mediaCfg = JSON.parse(document.getElementById('media-config')?.textContent || 'null');
  const imgs = {};
  const setImg = (box, v) => {
    box.querySelector('input[type=hidden]').value = v;
    box.classList.toggle('is-empty', !v);
    const th = box.querySelector('.th-img-thumb');
    th.replaceChildren();
    if (v) { const im = document.createElement('img'); im.src = v; im.alt = ''; th.append(im); } else { const em = document.createElement('em'); em.textContent = 'nincs kép'; th.append(em); }
  };
  function pickMedia(onPick) {
    if (!window.FlowMedia || !mediaCfg) return;
    const mk = (tag, props, kids) => { const n = Object.assign(document.createElement(tag), props); if (kids) n.append(...kids); return n; };
    const body = mk('div', { className: 'picker-body' });
    const close = mk('button', { type: 'button', className: 'secondary', textContent: '✕ Bezárás' });
    const modal = mk('div', { className: 'picker-modal' }, [mk('div', { className: 'picker-box' }, [mk('div', { className: 'picker-head' }, [mk('h2', { textContent: 'Kép kiválasztása – tölts fel újat, vagy válassz a médiatárból' }), close]), body])]);
    modal.setAttribute('role', 'dialog');
    const done = () => { modal.remove(); document.removeEventListener('keydown', esc, true); };
    const esc = (e) => { if (e.key === 'Escape') { e.stopPropagation(); done(); } };
    close.addEventListener('click', done);
    modal.addEventListener('click', (e) => { if (e.target === modal) done(); });
    document.addEventListener('keydown', esc, true);
    document.body.append(modal);
    window.FlowMedia.mount(body, mediaCfg, { picker: true, accept: 'image', onPick: (file) => { done(); onPick(file.url); } });
  }
  for (const box of form.querySelectorAll('[data-theme-img]')) {
    imgs[box.dataset.themeImg] = box;
    const changed = (v) => { setImg(box, v); apply(); markDirty(); };
    box.querySelector('[data-img-pick]').addEventListener('click', () => pickMedia((url) => {
      if (URL_RE.test(url)) changed(url);
      else window.FlowAlert?.('Ez a kép nem használható a témában: a fájlnévben csak betű, szám, pont, kötőjel és aláhúzás lehet.');
    }));
    const bi = box.querySelector('[data-img-builtin]');
    bi.addEventListener('change', (ev) => { ev.stopPropagation(); if (bi.value) changed(bi.value); bi.value = ''; });
    box.querySelector('[data-img-clear]').addEventListener('click', () => changed(''));
  }

  form.addEventListener('input', (ev) => { if (ev.target.id !== 'th-preset' && !ev.target.matches('[data-img-builtin]')) { apply(); markDirty(); } });
  form.addEventListener('change', (ev) => { if (ev.target.id !== 'th-preset' && !ev.target.matches('[data-img-builtin]')) { apply(); markDirty(); } });
  frame.addEventListener('load', apply);
  apply();

  // kiindulás egy beépített témából: minden mező átíródik
  const preset = document.getElementById('th-preset');
  preset?.addEventListener('change', () => {
    const p = cfg.presets.find((x) => x[0] === preset.value);
    if (!p) return;
    for (const [k, v] of Object.entries(p[2])) {
      if (pickers[k]) { pickers[k].hidden.value = v; pickers[k].pick.set(v); pickers[k].row.classList.toggle('is-default', v === ''); continue; }
      if (imgs[k]) { setImg(imgs[k], String(v)); continue; }
      const f = form.elements[`t[${k}]`];
      if (f) f.value = String(v);
    }
    preset.value = '';
    apply(); markDirty();
  });

  // elrendezés és profil: a szerver rajzolja, ezért az előnézet újratöltődik a még nem mentett értékekkel
  for (const k of ['hdLayout', 'ftLayout', 'profile', 'hero', 'sidebar', 'sbStyle']) {
    form.elements[`t[${k}]`]?.addEventListener('change', () => {
      const url = new URL(frame.src, location.href);
      url.searchParams.set(k, form.elements[`t[${k}]`].value);
      frame.src = url.pathname + url.search;
    });
  }

  // előnézet oldala
  document.getElementById('th-page')?.addEventListener('change', (ev) => {
    const url = new URL(frame.src, location.href);
    const v = ev.target.value;
    url.searchParams.delete('page'); url.searchParams.delete('sample');
    if (v.startsWith('sample:')) url.searchParams.set('sample', v.slice(7)); else url.searchParams.set('page', v);
    frame.src = url.pathname + url.search;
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
