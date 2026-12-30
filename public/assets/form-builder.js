/* FlowCMS – vizuális űrlapszerkesztő (Admin → Űrlapok → szerkesztés) */
(() => {
  'use strict';
  const cfgEl = document.getElementById('fb-config');
  const form = document.getElementById('form-edit');
  if (!cfgEl || !form) return;
  const cfg = JSON.parse(cfgEl.textContent);
  const TYPES = cfg.types, ICONS = cfg.icons;
  const list = document.getElementById('fb-list');
  const empty = document.getElementById('fb-empty');
  const hidden = document.getElementById('fb-fields');
  const replySel = document.getElementById('fb-replyto');
  const MAX = 40;
  const OPT_TYPES = ['select', 'radio', 'checkboxes'];
  const NO_PH = ['select', 'radio', 'checkboxes', 'checkbox', 'heading', 'date'];
  const NO_HALF = ['heading', 'textarea'];
  const DEFAULT_LABEL = {
    text: 'Szöveg', email: 'E-mail cím', tel: 'Telefonszám', url: 'Weboldal', number: 'Szám', date: 'Dátum', textarea: 'Üzenet',
    select: 'Válassz', radio: 'Válassz egyet', checkboxes: 'Jelöld be, ami illik', checkbox: 'Elfogadom az adatkezelési tájékoztatót', heading: 'Címsor',
  };

  let fields = (cfg.fields || []).map((f) => ({ ...f, _key: Math.random().toString(36).slice(2) }));
  let openKey = null;
  let dirty = false;
  const initial = JSON.stringify(cfg.fields || []);

  const slug = (s) => String(s).toLowerCase()
    .replace(/[áä]/g, 'a').replace(/é/g, 'e').replace(/í/g, 'i').replace(/[óöő]/g, 'o').replace(/[úüű]/g, 'u')
    .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 40);
  const uniqueId = (base, self) => {
    base = base || 'mezo';
    let id = base, n = 2;
    while (fields.some((f) => f !== self && f.id === id)) id = base + '-' + n++;
    return id;
  };
  const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; };
  const svg = (d, cls) => {
    const ns = 'http://www.w3.org/2000/svg';
    const s = document.createElementNS(ns, 'svg'); s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('class', cls || 'fb-ic'); s.setAttribute('aria-hidden', 'true');
    const p = document.createElementNS(ns, 'path'); p.setAttribute('d', d); s.appendChild(p); return s;
  };
  const clean = () => fields.map(({ _key, _auto, ...f }) => f);
  const touch = () => { dirty = JSON.stringify(clean()) !== initial; sync(); };

  function sync() {
    hidden.value = JSON.stringify(clean());
    // válaszcím-választó: csak e-mail mezők
    const cur = replySel.dataset.value || replySel.value;
    replySel.querySelectorAll('option:not([value=""])').forEach((o) => o.remove());
    fields.filter((f) => f.type === 'email').forEach((f) => {
      const o = el('option', null, f.label || f.id); o.value = f.id; if (f.id === cur) o.selected = true; replySel.appendChild(o);
    });
    replySel.dataset.value = replySel.value;
    empty.hidden = fields.length > 0;
    document.querySelectorAll('.fb-add-btn').forEach((b) => { b.disabled = fields.length >= MAX; });
  }

  // ---- előnézet egy mezőhöz (a nyilvános űrlap egyszerűsített mása)
  function preview(f) {
    const box = el('div', 'fb-prev');
    if (f.type === 'heading') {
      box.appendChild(el('strong', 'fb-prev-h', f.label));
      if (f.help) box.appendChild(el('p', 'fb-prev-help', f.help));
      return box;
    }
    if (f.type === 'checkbox') {
      const l = el('span', 'fb-prev-check'); l.appendChild(el('i', 'fb-mock-box')); l.appendChild(el('span', null, f.label + (f.required ? ' *' : '')));
      box.appendChild(l);
    } else {
      box.appendChild(el('span', 'fb-prev-label', f.label + (f.required ? ' *' : '')));
      if (OPT_TYPES.includes(f.type) && f.type !== 'select') {
        const opts = el('span', 'fb-prev-opts');
        (f.options || []).slice(0, 6).forEach((o) => {
          const r = el('span', 'fb-prev-check'); r.appendChild(el('i', f.type === 'radio' ? 'fb-mock-radio' : 'fb-mock-box')); r.appendChild(el('span', null, o)); opts.appendChild(r);
        });
        box.appendChild(opts);
      } else {
        const m = el('span', 'fb-mock fb-mock--' + f.type, f.type === 'select' ? ((f.options || [])[0] || '') : (f.ph || ''));
        if (f.type === 'select') m.appendChild(svg('M7 10l5 5 5-5', 'fb-mock-chev'));
        if (f.type === 'date') m.textContent = 'éééé. hh. nn.';
        box.appendChild(m);
      }
    }
    if (f.help) box.appendChild(el('span', 'fb-prev-help', f.help));
    return box;
  }

  // ---- beállító panel
  function editor(f) {
    const p = el('div', 'fb-edit');
    const row = (label, input, cls) => { const l = el('label', cls || null, label); l.appendChild(input); p.appendChild(l); return l; };
    const inp = (val, max, on) => { const i = document.createElement('input'); i.value = val || ''; i.maxLength = max; i.addEventListener('input', () => on(i.value)); return i; };

    const type = document.createElement('select');
    Object.entries(TYPES).forEach(([k, v]) => { const o = el('option', null, v); o.value = k; if (k === f.type) o.selected = true; type.appendChild(o); });
    type.addEventListener('change', () => {
      f.type = type.value;
      if (OPT_TYPES.includes(f.type) && !(f.options || []).length) f.options = ['Első lehetőség', 'Második lehetőség'];
      if (NO_HALF.includes(f.type)) f.width = 'full';
      if (f.type === 'heading') f.required = false;
      render(); touch();
    });
    row('Típus', type);

    row(f.type === 'heading' ? 'Címsor szövege' : 'Felirat', inp(f.label, 300, (v) => {
      f.label = v;
      if (f._auto) f.id = uniqueId(slug(v), f);
      refresh(f); touch();
    }));
    if (!NO_PH.includes(f.type)) row('Helyőrző szöveg (a mezőben, halványan)', inp(f.ph, 120, (v) => { f.ph = v; refresh(f); touch(); }));
    if (OPT_TYPES.includes(f.type)) {
      const ta = document.createElement('textarea'); ta.rows = 4; ta.value = (f.options || []).join('\n');
      ta.addEventListener('input', () => { f.options = ta.value.split('\n').map((s) => s.trim()).filter(Boolean).slice(0, 50); refresh(f); touch(); });
      row('Lehetőségek (soronként egy)', ta);
    }
    row(f.type === 'heading' ? 'Magyarázó szöveg' : 'Segítő szöveg a mező alatt', inp(f.help, 500, (v) => { f.help = v; refresh(f); touch(); }));

    const opts = el('div', 'fb-edit-row');
    if (f.type !== 'heading') {
      const req = el('label', 'radio'); const cb = document.createElement('input'); cb.type = 'checkbox'; cb.checked = !!f.required;
      cb.addEventListener('change', () => { f.required = cb.checked; refresh(f); touch(); });
      req.append(cb, el('span', null, 'Kötelező kitölteni')); opts.appendChild(req);
    }
    if (!NO_HALF.includes(f.type)) {
      const half = el('label', 'radio'); const cb = document.createElement('input'); cb.type = 'checkbox'; cb.checked = f.width === 'half';
      cb.addEventListener('change', () => { f.width = cb.checked ? 'half' : 'full'; refresh(f); touch(); });
      half.append(cb, el('span', null, 'Fél szélesség (kettő fér egy sorba)')); opts.appendChild(half);
    }
    p.appendChild(opts);

    if (f.type !== 'heading') {
      const idRow = el('p', 'small muted fb-id');
      idRow.append('Azonosító (a CSV oszlopa, e-mail változó): ');
      const idIn = inp(f.id, 40, (v) => { f._auto = false; f.id = uniqueId(slug(v), f); touch(); });
      idIn.className = 'fb-id-input';
      idIn.addEventListener('change', () => { idIn.value = f.id; sync(); });
      idRow.appendChild(idIn);
      p.appendChild(idRow);
    }
    return p;
  }

  function card(f, i) {
    const li = el('li', 'fb-item' + (f.width === 'half' ? ' is-half' : '') + (openKey === f._key ? ' is-open' : ''));
    li.dataset.key = f._key;
    const head = el('div', 'fb-item-head');
    const handle = el('span', 'fb-handle'); handle.title = 'Húzd a sorrendhez'; handle.appendChild(svg('M9 6h.01M15 6h.01M9 12h.01M15 12h.01M9 18h.01M15 18h.01', 'fb-ic fb-dots'));
    head.appendChild(handle);
    const sel = el('button', 'fb-item-main'); sel.type = 'button'; sel.setAttribute('aria-expanded', String(openKey === f._key));
    sel.appendChild(svg(ICONS[f.type] || 'M4 12h16')); sel.title = (TYPES[f.type] || f.type) + ' – kattints a beállításokhoz';
    sel.appendChild(el('span', 'fb-item-type', (TYPES[f.type] || f.type).replace(/\s*\(.*$/, '')));
    if (f.required) sel.appendChild(el('span', 'fb-req', 'kötelező'));
    if (f.width === 'half') sel.appendChild(el('span', 'fb-req fb-req--half', 'fél'));
    sel.addEventListener('click', () => { openKey = openKey === f._key ? null : f._key; render(); });
    head.appendChild(sel);
    const tools = el('span', 'fb-tools');
    const tool = (label, d, fn, disabled, cls) => {
      const b = el('button', 'fb-tool' + (cls ? ' ' + cls : '')); b.type = 'button'; b.title = label; b.setAttribute('aria-label', label); b.disabled = !!disabled;
      b.appendChild(svg(d)); b.addEventListener('click', fn); tools.appendChild(b);
    };
    tool('Feljebb', 'M12 19V5M6 11l6-6 6 6', () => move(i, -1), i === 0);
    tool('Lejjebb', 'M12 5v14M6 13l6 6 6-6', () => move(i, 1), i === fields.length - 1);
    tool('Másolat', 'M8 8h12v12H8zM4 16V4h12', () => {
      if (fields.length >= MAX) return;
      const c = { ...f, options: f.options ? [...f.options] : undefined, _key: Math.random().toString(36).slice(2), _auto: false };
      c.id = uniqueId(f.id, c); fields.splice(i + 1, 0, c); openKey = c._key; render(); touch();
    }, fields.length >= MAX);
    tool('Törlés', 'M5 7h14M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3', () => {
      window.FlowConfirm('Törlöd a(z) „' + (f.label || f.id) + '” mezőt? A már beérkezett kitöltésekben megmarad az adata.', { title: 'Mező törlése', ok: 'Törlés', danger: true })
        .then((yes) => { if (!yes) return; fields.splice(fields.indexOf(f), 1); render(); touch(); });
    }, false, 'fb-tool--danger');
    head.appendChild(tools);
    li.appendChild(head);
    const prev = preview(f); prev.dataset.prev = '1'; li.appendChild(prev);
    if (openKey === f._key) li.appendChild(editor(f));

    // húzás: a fogantyú húzható (így a mezők szövegében a kijelölés zavartalan)
    handle.draggable = true;
    handle.addEventListener('dragstart', (ev) => {
      ev.dataTransfer.effectAllowed = 'move'; ev.dataTransfer.setData('text/plain', f._key);
      try { ev.dataTransfer.setDragImage(li, 20, 20); } catch (_) { /* régi böngésző */ }
      li.classList.add('is-drag');
    });
    handle.addEventListener('dragend', () => { li.classList.remove('is-drag'); list.querySelectorAll('.is-over').forEach((n) => n.classList.remove('is-over')); });
    li.addEventListener('dragover', (ev) => { ev.preventDefault(); li.classList.add('is-over'); });
    li.addEventListener('dragleave', () => li.classList.remove('is-over'));
    li.addEventListener('drop', (ev) => {
      ev.preventDefault();
      const from = fields.findIndex((x) => x._key === ev.dataTransfer.getData('text/plain'));
      const to = fields.indexOf(f);
      if (from < 0 || from === to) return;
      const [m] = fields.splice(from, 1); fields.splice(to, 0, m); render(); touch();
    });
    return li;
  }

  // csak az előnézet és a fejléc frissül gépelés közben (a fókusz megmarad)
  function refresh(f) {
    const li = list.querySelector('[data-key="' + f._key + '"]');
    if (!li) return;
    li.classList.toggle('is-half', f.width === 'half');
    const pv = preview(f); pv.dataset.prev = '1';
    li.querySelector('[data-prev]').replaceWith(pv);
    const main = li.querySelector('.fb-item-main');
    main.querySelectorAll('.fb-req').forEach((n) => n.remove());
    if (f.required) main.appendChild(el('span', 'fb-req', 'kötelező'));
    if (f.width === 'half') main.appendChild(el('span', 'fb-req fb-req--half', 'fél'));
  }

  function move(i, d) {
    const j = i + d;
    if (j < 0 || j >= fields.length) return;
    [fields[i], fields[j]] = [fields[j], fields[i]]; render(); touch();
  }

  function render() {
    list.replaceChildren(...fields.map(card));
    sync();
  }

  document.querySelectorAll('.fb-add-btn').forEach((b) => b.addEventListener('click', () => {
    if (fields.length >= MAX) return;
    const type = b.dataset.add;
    const f = { type, label: DEFAULT_LABEL[type] || TYPES[type], ph: '', help: '', required: false, width: 'full', _key: Math.random().toString(36).slice(2), _auto: true };
    if (OPT_TYPES.includes(type)) f.options = ['Első lehetőség', 'Második lehetőség'];
    if (type === 'checkbox') f.required = true;
    f.id = uniqueId(slug(f.label), f);
    fields.push(f); openKey = f._key; render(); touch();
    const li = list.querySelector('[data-key="' + f._key + '"]');
    if (li) { li.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); const first = li.querySelector('.fb-edit input'); if (first) first.focus({ preventScroll: true }); }
  }));

  form.addEventListener('input', (ev) => { if (!list.contains(ev.target)) dirty = true; });
  form.addEventListener('submit', () => { sync(); dirty = false; });
  const guard = () => { if (window.FlowLeaveGuard) window.FlowLeaveGuard(() => dirty); };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', guard); else guard();
  render();
})();
