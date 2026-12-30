/*
 * FlowCMS menüszerkesztő – függőség nélkül.
 *
 * A menü szerkesztés közben lapos lista: minden pontnak van mélysége (0 = főmenü,
 * 1 = almenü, 2 = al-almenü). Húzáskor a függőleges hely adja a sorrendet, a vízszintes
 * elmozdulás a mélységet (jobbra = az előző pont almenüje). Egy pont az almenüjével együtt mozog.
 * Mentéskor fává alakítjuk; a szerver újra ellenőriz mindent (MenuManager::sanitize).
 */
(() => {
  'use strict';
  const cfg = JSON.parse(document.getElementById('menu-config').textContent);
  const MAX = cfg.maxDepth - 1;        // legnagyobb mélység (0-tól)
  const STEP = 32;                     // ennyi képpont jobbra húzás = egy szinttel mélyebb
  const content = new Map(cfg.content.map((c) => [c.id, c]));
  const tree = document.getElementById('menu-tree');
  const form = document.getElementById('menu-form');
  const dirtyNote = document.getElementById('menu-dirty');
  const add = document.getElementById('menu-add');
  let dirty = false;
  let open = null;   // kinyitott (szerkesztett) menüpont
  let drag = null;   // { start, count, startX, startDepth, target: {index, depth} }

  const el = (tag, props = {}, children = []) => {
    const n = Object.assign(document.createElement(tag), props);
    for (const c of [].concat(children)) if (c != null) n.append(c);
    return n;
  };

  // fa -> lapos lista
  let items = [];
  (function flatten(list, depth) {
    for (const it of list) {
      items.push({ label: it.label || '', type: it.type, id: it.id, url: it.url || '', newTab: !!it.newTab, depth,
        icon: it.icon || '', desc: it.desc || '', badge: it.badge || '', mega: it.mega || '', megaWidth: it.megaWidth || 'full', megaCols: it.megaCols || 4, megaPart: it.megaPart || 0 });
      flatten(it.children || [], depth + 1);
    }
  })(cfg.items, 0);

  function toTree() {
    const root = [], stack = [{ children: root }];
    for (const it of items) {
      const node = { label: it.label, type: it.type, newTab: it.newTab, children: [] };
      if (it.type === 'custom') node.url = it.url; else node.id = it.id;
      if (it.icon) node.icon = it.icon;
      if (it.desc) node.desc = it.desc;
      if (it.badge) node.badge = it.badge;
      if (it.depth === 0 && it.mega) Object.assign(node, { mega: it.mega, megaWidth: it.megaWidth, megaCols: Number(it.megaCols), megaPart: Number(it.megaPart) });
      stack.length = Math.min(stack.length, it.depth + 1);
      stack[stack.length - 1].children.push(node);
      stack.push(node);
    }
    return root;
  }

  // Mélységek rendbetétele: az első pont főmenü, egyik sem lehet 1-nél mélyebb az előzőnél.
  function fixDepths() {
    items.forEach((it, i) => { it.depth = Math.max(0, Math.min(it.depth, i === 0 ? 0 : items[i - 1].depth + 1, MAX)); });
  }
  const subtreeSize = (i) => { let n = 1; while (items[i + n] && items[i + n].depth > items[i].depth) n++; return n; };

  function markDirty() { dirty = true; dirtyNote.hidden = false; preview(); }
  // az admin.js ezután töltődik be
  addEventListener('DOMContentLoaded', () => window.FlowLeaveGuard?.(() => dirty));
  form.addEventListener('submit', () => {
    dirty = false;
    document.getElementById('menu-items').value = JSON.stringify(toTree());
    document.getElementById('menu-style').value = JSON.stringify(style);
  });
  for (const f of form.querySelectorAll('input[name=name], select[name=location]')) f.addEventListener('input', () => { dirty = true; dirtyNote.hidden = false; preview(); });

  function info(it) {
    if (it.type === 'custom') return { title: it.label, kind: 'Egyedi hivatkozás', url: it.url, warn: '' };
    const c = content.get(it.id);
    if (!c) return { title: it.label || '(törölt tartalom)', kind: it.type === 'post' ? 'Bejegyzés' : 'Oldal', url: '', warn: 'A tartalom törölve lett – nem jelenik meg.' };
    return { title: it.label || c.title, kind: c.type === 'post' ? 'Bejegyzés' : 'Oldal', url: c.url, warn: c.published ? '' : 'Piszkozat – amíg nincs közzétéve, nem jelenik meg a menüben.' };
  }

  // ---------------------------------------------------------------- lista rajzolása
  function render() {
    tree.replaceChildren();
    if (!items.length) {
      tree.append(el('li', { className: 'menu-empty muted', textContent: 'A menü még üres. Adj hozzá oldalakat, bejegyzéseket vagy egyedi hivatkozásokat a bal oldali panelről.' }));
      return;
    }
    items.forEach((it, i) => tree.append(row(it, i)));
  }

  function row(it, i) {
    const inf = info(it);
    const btn = (text, title, fn, disabled = false) => {
      const b = el('button', { type: 'button', className: 'icon-btn', textContent: text, title, disabled });
      b.setAttribute('aria-label', title);
      b.addEventListener('click', fn);
      return b;
    };
    const canIn = i > 0 && it.depth < Math.min(MAX, items[i - 1].depth + 1);
    const head = el('div', { className: 'menu-item-head' }, [
      el('span', { className: 'menu-handle', textContent: '⠿', title: 'Húzd az áthelyezéshez' }),
      el('span', { className: 'menu-item-title' }, [el('b', { textContent: inf.title }), inf.warn ? el('span', { className: 'menu-warn', textContent: ' ⚠', title: inf.warn }) : null]),
      it.depth === 0 ? megaBtn(it) : null,
      el('span', { className: 'menu-kind muted small', textContent: inf.kind }),
      btn('←', 'Kijjebb (feljebb egy szinttel)', () => shift(i, -1), it.depth === 0),
      btn('→', 'Beljebb (az előző pont almenüje)', () => shift(i, 1), !canIn),
      btn(open === it ? '▴' : '▾', 'Beállítások', () => { open = open === it ? null : it; render(); }),
      btn('✕', 'Eltávolítás a menüből', () => remove(i)),
    ]);
    const li = el('li', { className: `menu-item depth-${it.depth}${open === it ? ' is-open' : ''}` }, [head]);
    // csak a fejlécsorral húzható (a beállítások mezőiben így kijelölhető a szöveg)
    head.addEventListener('mousedown', (e) => { li.draggable = !e.target.closest('button'); });
    li.addEventListener('mouseup', () => { li.draggable = false; });
    li.dataset.index = i;
    if (open === it) li.append(details(it, inf));
    li.addEventListener('dragstart', (e) => {
      if (e.target !== li) return;
      drag = { start: i, count: subtreeSize(i), startX: e.clientX, startDepth: it.depth, target: null };
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', inf.title);
      requestAnimationFrame(() => { for (let k = i; k < i + drag.count; k++) tree.children[k].classList.add('is-dragging'); });
    });
    li.addEventListener('dragend', endDrag);
    return li;
  }

  function details(it, inf) {
    const label = el('input', { value: it.label, placeholder: it.type === 'custom' ? '' : inf.title, maxLength: 100 });
    label.addEventListener('input', () => { it.label = label.value; markDirty(); li().querySelector('.menu-item-title b').textContent = info(it).title; });
    const box = el('div', { className: 'menu-item-body' }, [el('label', {}, [it.type === 'custom' ? 'Felirat' : 'Felirat (üresen hagyva a tartalom címe)', label])]);
    if (it.type === 'custom') {
      const url = el('input', { value: it.url, placeholder: 'https://… vagy /oldal', maxLength: 2000 });
      url.addEventListener('input', () => { it.url = url.value.trim(); url.setCustomValidity(validUrl(it.url) ? '' : 'Érvénytelen cím'); markDirty(); });
      box.append(el('label', {}, ['Hivatkozás', url]));
    } else if (inf.url) {
      box.append(el('p', { className: 'muted small' }, ['Cím: ', el('a', { href: inf.url, target: '_blank', rel: 'noopener', textContent: inf.url })]));
    }
    if (inf.warn) box.append(el('p', { className: 'menu-warn small', textContent: '⚠ ' + inf.warn }));
    const nt = el('input', { type: 'checkbox', checked: it.newTab });
    nt.addEventListener('change', () => { it.newTab = nt.checked; markDirty(); });
    box.append(el('label', { className: 'radio' }, [nt, ' Megnyitás új lapon']));
    // ikon, rövid leírás, címke
    const icon = el('select', {}, [el('option', { value: '', textContent: '– nincs –' }), ...cfg.icons.map(([v, l]) => el('option', { value: v, textContent: l, selected: v === it.icon }))]);
    icon.addEventListener('change', () => { it.icon = icon.value; markDirty(); });
    const desc = el('input', { value: it.desc, maxLength: 160, placeholder: 'pl. Gyors, biztonságos weboldalak' });
    desc.addEventListener('input', () => { it.desc = desc.value; markDirty(); });
    const badge = el('input', { value: it.badge, maxLength: 20, placeholder: 'pl. Új' });
    badge.addEventListener('input', () => { it.badge = badge.value; markDirty(); });
    box.append(el('div', { className: 'menu-extra' }, [el('label', {}, ['Ikon', icon]), el('label', {}, ['Címke', badge])]),
      el('label', {}, ['Rövid leírás (almenüben és mega panelen látszik)', desc]));
    if (it.depth === 0) box.append(megaBox(it));
    const li = () => tree.children[items.indexOf(it)];
    return box;
  }

  // főmenüponton jól látható „Mega menü” gomb: kinyitja a beállításokat a mega résznél
  function megaBtn(it) {
    const b = el('button', { type: 'button', className: 'menu-mega-btn' + (it.mega ? ' is-on' : ''), textContent: it.mega ? '▦ Mega menü: be' : '▦ Mega menü',
      title: 'Széles, többoszlopos legördülő panel ehhez a menüponthoz' });
    b.addEventListener('click', () => {
      open = it; render();
      const fs = tree.children[items.indexOf(it)]?.querySelector('.menu-mega');
      if (fs) { fs.scrollIntoView({ behavior: 'smooth', block: 'center' }); fs.querySelector('select')?.focus(); }
    });
    return b;
  }

  // mega menü beállításai (csak főmenüponton)
  function megaBox(it) {
    const fs = el('fieldset', { className: 'plain menu-mega' }, [el('legend', { textContent: 'Mega menü' })]);
    const mode = el('select', {}, [['', 'Nem – szokásos legördülő almenü'], ['cols', 'Igen – oszlopok az almenüből'], ['part', 'Igen – saját, blokkokból épített panel']]
      .map(([v, l]) => el('option', { value: v, textContent: l, selected: v === it.mega })));
    const width = el('select', {}, [['full', 'A fejléc teljes szélességében'], ['content', 'A tartalom szélességében'], ['auto', 'A menüpont alatt, kisebb dobozban']]
      .map(([v, l]) => el('option', { value: v, textContent: l, selected: v === it.megaWidth })));
    const cols = el('select', {}, [2, 3, 4, 5, 6].map((n) => el('option', { value: String(n), textContent: n + ' oszlop', selected: n === Number(it.megaCols) })));
    const part = el('select', {}, [el('option', { value: '0', textContent: cfg.megaParts.length ? '– válassz panelt –' : '– még nincs panel –' }),
      ...cfg.megaParts.map(([id, name]) => el('option', { value: String(id), textContent: name, selected: id === Number(it.megaPart) }))]);
    const help = el('p', { className: 'muted small' });
    const rows = { width: el('label', {}, ['Szélesség', width]), cols: el('label', {}, ['Oszlopok', cols]), part: el('label', {}, ['Panel', part]) };
    const sync = () => {
      rows.width.hidden = !it.mega; rows.cols.hidden = it.mega !== 'cols'; rows.part.hidden = it.mega !== 'part';
      help.replaceChildren();
      if (it.mega === 'cols') help.append('Az almenü pontjai lesznek az oszlopok fejlécei, az ő almenüjük pedig az oszlopok hivatkozásai. A „#” hivatkozású oszlopfej csak felirat.');
      if (it.mega === 'part') help.append('A panelt a Megjelenés oldalon építed meg, mint egy oldalt (képek, gombok, oszlopok, akár egy függőleges menü). ',
        el('a', { href: cfg.partsUrl, target: '_blank', textContent: 'Új panel létrehozása ↗' }));
    };
    mode.addEventListener('change', () => { it.mega = mode.value; sync(); markDirty(); render(); });
    width.addEventListener('change', () => { it.megaWidth = width.value; markDirty(); });
    cols.addEventListener('change', () => { it.megaCols = Number(cols.value); markDirty(); });
    part.addEventListener('change', () => { it.megaPart = Number(part.value); markDirty(); });
    fs.append(el('label', {}, ['Legördülő', mode]), rows.width, rows.cols, rows.part, help);
    sync();
    return fs;
  }

  const validUrl = (u) => /^(https?:\/\/\S+|\/(?!\/)\S*|#[\w-]*|mailto:\S+|tel:[0-9+ ()-]+)$/i.test(u);

  function shift(i, d) {
    const n = subtreeSize(i);
    for (let k = i; k < i + n; k++) items[k].depth += d;
    fixDepths(); markDirty(); render();
  }
  function remove(i) {
    const n = subtreeSize(i);
    // az almenü pontjai nem vesznek el: egy szinttel feljebb lépnek
    for (let k = i + 1; k < i + n; k++) items[k].depth--;
    if (open === items[i]) open = null;
    items.splice(i, 1);
    fixDepths(); markDirty(); render();
  }

  // ---------------------------------------------------------------- húzás
  const marker = el('li', { className: 'menu-marker', ariaHidden: 'true' });
  tree.addEventListener('dragover', (e) => {
    if (!drag) return;
    e.preventDefault();
    e.dataTransfer.dropEffect = 'move';
    const rows = [...tree.children].filter((r) => r.classList.contains('menu-item'));
    // beszúrási hely: az első (nem húzott) sor, amelynek a közepe alatt van az egér
    let index = items.length;
    for (const r of rows) {
      const k = Number(r.dataset.index);
      if (k >= drag.start && k < drag.start + drag.count) continue;
      const b = r.getBoundingClientRect();
      if (e.clientY < b.top + b.height / 2) { index = k; break; }
    }
    // az előző (nem húzott) pont határozza meg, milyen mélyre kerülhet
    let prev = index - 1;
    while (prev >= drag.start && prev < drag.start + drag.count) prev--;
    const maxDepth = prev < 0 ? 0 : Math.min(MAX, items[prev].depth + 1);
    const depth = Math.max(0, Math.min(maxDepth, drag.startDepth + Math.round((e.clientX - drag.startX) / STEP)));
    drag.target = { index, depth };
    marker.className = `menu-marker depth-${depth}`;
    const before = rows.find((r) => Number(r.dataset.index) === index);
    if (before) tree.insertBefore(marker, before); else tree.append(marker);
  });
  tree.addEventListener('drop', (e) => {
    if (!drag || !drag.target) return;
    e.preventDefault();
    const { start, count, startDepth, target } = drag;
    const moved = items.splice(start, count);
    const at = target.index > start ? target.index - count : target.index;
    const delta = target.depth - startDepth;
    for (const it of moved) it.depth += delta;
    items.splice(at, 0, ...moved);
    fixDepths(); markDirty(); endDrag(); render();
  });
  function endDrag() { drag = null; marker.remove(); for (const r of tree.children) r.classList.remove('is-dragging'); }

  // ---------------------------------------------------------------- hozzáadás panel
  function pushItem(it) {
    if (items.length >= cfg.maxItems) { alertBox(`Legfeljebb ${cfg.maxItems} menüpont lehet.`); return false; }
    items.push(Object.assign({ label: '', url: '', newTab: false, depth: 0 }, it));
    markDirty();
    return true;
  }
  const note = el('p', { className: 'menu-note small', role: 'status' });
  function alertBox(msg) { note.textContent = msg; }

  function contentSection(type, title) {
    const list = cfg.content.filter((c) => c.type === type);
    const det = el('details', { className: 'card menu-add-box', open: type === 'page' }, [el('summary', { textContent: `${title} (${list.length})` })]);
    if (!list.length) { det.append(el('p', { className: 'muted small', textContent: type === 'page' ? 'Még nincs oldal.' : 'Még nincs bejegyzés.' })); return det; }
    const search = el('input', { type: 'search', placeholder: 'Keresés…', className: 'menu-add-search' });
    const boxes = el('div', { className: 'menu-add-list' });
    for (const c of list) {
      const cb = el('input', { type: 'checkbox', value: String(c.id) });
      const lbl = el('label', { className: 'radio' }, [cb, ' ' + c.title, c.published ? null : el('span', { className: 'muted small', textContent: ' (piszkozat)' })]);
      lbl.dataset.title = c.title.toLowerCase();
      boxes.append(lbl);
    }
    search.addEventListener('input', () => { const q = search.value.trim().toLowerCase(); for (const l of boxes.children) l.hidden = q !== '' && !l.dataset.title.includes(q); });
    const btn = el('button', { type: 'button', className: 'secondary', textContent: 'Hozzáadás a menühöz' });
    btn.addEventListener('click', () => {
      const checked = [...boxes.querySelectorAll('input:checked')];
      if (!checked.length) { alertBox('Jelölj ki legalább egy elemet.'); return; }
      for (const cb of checked) { if (!pushItem({ type, id: Number(cb.value) })) break; cb.checked = false; }
      alertBox(`${checked.length} menüpont hozzáadva.`);
      render();
    });
    if (list.length > 8) det.append(search);
    det.append(boxes, btn);
    return det;
  }

  const cLabel = el('input', { placeholder: 'pl. Facebook', maxLength: 100 });
  const cUrl = el('input', { placeholder: 'https://… vagy /oldal', maxLength: 2000 });
  const cBtn = el('button', { type: 'button', className: 'secondary', textContent: 'Hozzáadás a menühöz' });
  cBtn.addEventListener('click', () => {
    const label = cLabel.value.trim(), url = cUrl.value.trim();
    if (!label) { alertBox('Adj meg feliratot.'); cLabel.focus(); return; }
    if (!validUrl(url)) { alertBox('A hivatkozás legyen https://…, http://…, /oldal, #horgony, mailto: vagy tel: formájú.'); cUrl.focus(); return; }
    if (pushItem({ type: 'custom', label, url })) { cLabel.value = ''; cUrl.value = ''; alertBox('Menüpont hozzáadva.'); render(); }
  });
  for (const inp of [cLabel, cUrl]) inp.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); cBtn.click(); } });

  add.append(
    contentSection('page', 'Oldalak'),
    contentSection('post', 'Bejegyzések'),
    el('details', { className: 'card menu-add-box' }, [el('summary', { textContent: 'Egyedi hivatkozás' }),
      el('label', {}, ['Felirat', cLabel]), el('label', {}, ['Hivatkozás', cUrl]), cBtn]),
    note,
  );

  // ---------------------------------------------------------------- stílus panel
  const style = Object.assign({}, cfg.style);
  const stylesBox = document.getElementById('menu-styles');
  const STYLE_FIELDS = [
    ['layout', 'Elrendezés', [['h', 'Vízszintes'], ['v', 'Függőleges (pl. oldalsávba)']]],
    ['align', 'Igazítás', [['start', 'Balra'], ['center', 'Középre'], ['end', 'Jobbra'], ['between', 'Széthúzva (teljes szélesség)']]],
    ['font', 'Betűtípus', cfg.fonts],
    ['size', 'Betűméret', [['s', 'Kicsi'], ['m', 'Normál'], ['l', 'Nagy'], ['xl', 'Nagyon nagy']]],
    ['weight', 'Vastagság', [['400', 'Normál'], ['500', 'Közepes'], ['600', 'Félkövér'], ['700', 'Kövér']]],
    ['spacing', 'Térköz', [['s', 'Szűk'], ['m', 'Normál'], ['l', 'Tágas']]],
    ['effect', 'Effekt (egér fölötte / aktív oldal)', [['underline-slide', 'Becsúszó aláhúzás'], ['underline-center', 'Középről nyíló aláhúzás'], ['underline', 'Aláhúzás'],
      ['overline', 'Felülvonás'], ['pill', 'Kapszula háttér'], ['outline', 'Körvonal'], ['lift', 'Emelkedés'], ['dim', 'A többi halványul'], ['none', 'Csak színváltás']]],
    ['dropdown', 'Almenü megjelenése', [['fade', 'Áttűnés'], ['slide', 'Lecsúszás'], ['scale', 'Kinagyítás'], ['none', 'Azonnal']]],
    ['mobile', 'Mobilon', [['toggle', 'Menügomb (☰)'], ['wrap', 'Sortöréssel, mindig látszik']]],
    ['search', 'Kereső a menü végén', [['none', 'Nincs'], ['icon', 'Nagyító ikon (kattintásra lenyílik)'], ['field', 'Keresőmező']]],
    ['searchIn', 'A kereső ebben keres', [['any', 'Mindenben (oldalak, bejegyzések, súgócikkek)'], ['post', 'Csak bejegyzések (cikkek)'], ['page', 'Csak oldalak'], ['doc', 'Csak a tudásbázisban (súgócikkek)']]],
    ['searchCat', 'A kereső kategóriája', cfg.categories || [['0', 'Minden kategória']]],
  ];
  const COLOR_GROUPS = [
    ['Normál', [['color', 'Szöveg']]],
    ['Egér fölötte (hover)', [['colorHover', 'Szöveg'], ['bgHover', 'Háttér']]],
    ['Aktív (az aktuális oldal)', [['colorActive', 'Szöveg'], ['bgActive', 'Háttér']]],
    ['Kiemelés', [['accent', 'Vonal / körvonal']]],
    ['Almenü', [['subBg', 'Háttér'], ['subColor', 'Szöveg'], ['subColorHover', 'Szöveg (hover)']]],
  ];
  // a témát követő menünél ezek a beállítások a témából jönnek (MenuManager::THEMED)
  const THEMED = ['size', 'weight', 'case', 'spacing', 'effect', 'dropdown'];
  const followsTheme = () => style.theme === '1';
  const eff = (k) => (followsTheme() && THEMED.includes(k) && cfg.themeStyle && cfg.themeStyle[k] !== undefined ? cfg.themeStyle[k] : style[k]);
  function buildStyles() {
    stylesBox.replaceChildren();
    const box = el('div', { className: 'card menu-style-box' });
    const th = el('input', { type: 'checkbox', checked: followsTheme() });
    const thLink = el('a', { href: cfg.themesUrl || '#', textContent: 'Témák' });
    box.append(el('div', { className: 'menu-theme-follow' }, [el('label', { className: 'radio' }, [th, ' A téma menüstílusa szerint']),
      el('p', { className: 'muted small' }, ['Betűméret, vastagság, térköz, effekt, almenü és nagybetű a weboldal témájából (Megjelenés → ', thLink, '). Kapcsold ki, ha ennek a menünek saját stílus kell.'])]));
    th.addEventListener('change', () => { style.theme = th.checked ? '1' : '0'; markDirty(); buildStyles(); });
    for (const [k, label, opts] of STYLE_FIELDS) {
      const sel = el('select', {}, opts.map(([v, l]) => el('option', { value: String(v), textContent: l, selected: String(v) === String(eff(k)) })));
      sel.addEventListener('change', () => { style[k] = sel.value; markDirty(); });
      if (followsTheme() && THEMED.includes(k)) { sel.disabled = true; sel.title = 'A témából'; }
      box.append(el('label', {}, [label, sel]));
    }
    const up = el('input', { type: 'checkbox', checked: eff('case') === 'upper', disabled: followsTheme() });
    up.addEventListener('change', () => { style.case = up.checked ? 'upper' : 'none'; markDirty(); });
    box.append(el('label', { className: 'radio' }, [up, ' Csupa nagybetű']));
    const colors = el('fieldset', { className: 'plain menu-colors' }, [el('legend', { textContent: 'Színek' }),
      el('p', { className: 'muted small', textContent: 'Üresen hagyva a téma színe érvényes. A változás azonnal látszik az előnézetben.' })]);
    for (const [group, fields] of COLOR_GROUPS) {
      colors.append(el('h4', { textContent: group }));
      for (const [k, label] of fields) colors.append(colorRow(k, label));
    }
    box.append(colors);
    const reset = el('button', { type: 'button', className: 'secondary small-btn', textContent: 'Alapértelmezett stílus' });
    reset.addEventListener('click', () => {
      for (const [k, , opts] of STYLE_FIELDS) style[k] = String(opts[0][0]);
      style.font = ''; style.case = 'none'; style.theme = '1';
      for (const k of Object.keys(cfg.vars)) style[k] = '';
      markDirty(); buildStyles();
    });
    box.append(reset);
    stylesBox.append(box);
  }
  function colorRow(k, label) {
    const clear = el('button', { type: 'button', className: 'icon-btn', textContent: '✕', title: 'Téma színe' });
    const pick = window.FlowColor.control({ value: style[k] || '', fallback: '#2f6fed', label,
      onInput: (v) => { style[k] = v; row.classList.remove('is-default'); markDirty(); } });
    const row = el('div', { className: 'color-row' + (style[k] ? '' : ' is-default') }, [el('span', { textContent: label }), pick.el, clear]);
    clear.addEventListener('click', (e) => { e.preventDefault(); style[k] = ''; pick.set(''); row.classList.add('is-default'); markDirty(); });
    return row;
  }

  // ---------------------------------------------------------------- élő előnézet (ugyanaz a jelölés, mint a kész oldalon: MenuManager::render)
  const pv = document.getElementById('menu-preview');
  let pvState = '';
  function classes() {
    const s = {};
    for (const k of Object.keys(style)) s[k] = eff(k);
    const c = ['fm', `fm--${s.layout}`, `fm-al-${s.align}`, `fm-size-${s.size}`, `fm-w-${s.weight}`, `fm-sp-${s.spacing}`, `fm-fx-${s.effect}`, `fm-dd-${s.dropdown}`, `fm-mob-${s.mobile}`];
    if (s.case === 'upper') c.push('fm-upper');
    if (followsTheme()) c.push('fm-th');
    if (s.font) c.push(`ff-${s.font}`);
    return c.join(' ');
  }
  function previewList(start, end, depth) {
    const ul = el('ul', { className: depth === 0 ? 'fm-menu' : 'fm-sub' });
    for (let i = start; i < end; i++) {
      const it = items[i];
      if (it.depth !== depth) continue;
      const n = subtreeSize(i);
      const inf = info(it);
      const li = el('li', { className: 'fm-item' }, [el('a', { className: 'fm-link', href: inf.url || '#' }, [el('span', { className: 'fm-label', textContent: inf.title })])]);
      if (inf.warn) li.classList.add('pv-hidden');
      if (it.badge) li.querySelector('.fm-label').append(el('span', { className: 'fm-badge', textContent: it.badge }));
      if (depth === 0 && it.mega === 'part') {
        const name = (cfg.megaParts.find(([id]) => id === Number(it.megaPart)) || [0, ''])[1];
        li.classList.add('fm-has-sub', 'fm-has-mega', 'fm-mega-w-' + it.megaWidth);
        li.append(el('div', { className: 'fm-mega' }, [el('div', { className: 'fm-mega-inner pv-mega-part' }, [name ? `Mega panel: ${name}` : 'Válassz panelt a menüpont beállításainál.'])]));
      } else if (depth === 0 && it.mega === 'cols' && n > 1) {
        li.classList.add('fm-has-sub', 'fm-has-mega', 'fm-mega-w-' + it.megaWidth);
        const grid = el('ul', { className: 'fm-mega-grid fm-mega-c-' + it.megaCols });
        for (let k = i + 1; k < i + n; k++) {
          if (items[k].depth !== 1) continue;
          const col = el('li', { className: 'fm-mega-col' }, [el('span', { className: 'fm-mega-head', textContent: info(items[k]).title })]);
          const list = el('ul', { className: 'fm-mega-list' });
          for (let m = k + 1; m < k + subtreeSize(k); m++) {
            const c = items[m], ci = info(c);
            list.append(el('li', { className: 'fm-item' }, [el('a', { className: 'fm-link', href: '#' }, [el('span', { className: 'fm-text' }, [el('span', { className: 'fm-label', textContent: ci.title }), c.desc ? el('span', { className: 'fm-desc', textContent: c.desc }) : null])])]));
          }
          if (list.children.length) col.append(list);
          grid.append(col);
        }
        li.append(el('div', { className: 'fm-mega' }, [el('div', { className: 'fm-mega-inner' }, [grid])]));
      } else if (n > 1) { li.classList.add('fm-has-sub'); li.append(previewList(i + 1, i + n, depth + 1)); }
      ul.append(li);
      i += n - 1;
    }
    return ul;
  }
  function preview() {
    const nav = el('nav', { className: classes() });
    for (const [k, v] of Object.entries(cfg.vars)) if (style[k]) v.split(' ').forEach(n => nav.style.setProperty(n, style[k]));
    if (!items.length) nav.append(el('p', { className: 'muted small', textContent: 'A menü üres – adj hozzá menüpontokat.' }));
    else nav.append(previewList(0, items.length, 0));
    if (style.search && style.search !== 'none' && nav.querySelector('.fm-menu')) {
      const ic = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
      ic.setAttribute('viewBox', '0 0 24 24'); ic.setAttribute('class', 'b-search-ic');
      ic.innerHTML = '<circle cx="10.5" cy="10.5" r="6.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M15.5 15.5 21 21" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>';
      const inner = style.search === 'icon' ? el('span', { className: 'b-search-open' }, [ic]) : el('span', { className: 'b-search-field' }, [ic, el('input', { type: 'search', placeholder: 'Keresés…', disabled: true })]);
      nav.querySelector('.fm-menu').append(el('li', { className: `fm-item fm-search fm-search--${style.search}` }, [el('div', { className: `b-search b-search--${style.search === 'icon' ? 'icon' : 'minimal'}` }, [inner])]));
    }
    nav.addEventListener('click', (e) => { if (e.target.closest('a')) e.preventDefault(); });
    const tops = [...nav.querySelectorAll('.fm-menu > .fm-item')];
    if (pvState === 'hover' && tops[0]) tops[0].classList.add('fm-state-hover');
    if (pvState === 'active' && tops[Math.min(1, tops.length - 1)]) tops[Math.min(1, tops.length - 1)].classList.add('fm-state-active');
    if (pvState === 'open') { const sub = nav.querySelector('.fm-has-sub'); if (sub) sub.classList.add('fm-state-open', 'fm-state-hover'); }
    const loc = form.querySelector('select[name=location]').value;
    const brand = el('a', { className: 'pv-brand', href: '#', textContent: pv.dataset.site });
    const frame = loc === 'header' ? el('div', { className: 'pv-header' }, [brand, nav])
      : loc === 'footer' ? el('div', { className: 'pv-footer' }, [nav, el('p', { className: 'pv-foot-text', textContent: '© ' + new Date().getFullYear() + ' ' + pv.dataset.site })])
      : el('div', { className: 'pv-block' }, [nav]);
    pv.replaceChildren(frame);
  }
  document.querySelector('.menu-preview-bar').addEventListener('click', (e) => {
    const b = e.target.closest('button');
    if (!b) return;
    for (const x of b.parentElement.children) x.classList.toggle('on', x === b);
    if (b.dataset.bg) pv.classList.toggle('is-dark', b.dataset.bg === 'dark');
    if (b.dataset.state !== undefined) { pvState = b.dataset.state; preview(); }
  });

  // fülek: menüpontok / stílus
  document.querySelector('.menu-side .tabs').addEventListener('click', (e) => {
    const b = e.target.closest('button[data-tab]');
    if (!b) return;
    for (const x of b.parentElement.children) x.classList.toggle('on', x === b);
    for (const p of document.querySelectorAll('.menu-side [data-pane]')) p.hidden = p.dataset.pane !== b.dataset.tab;
  });

  buildStyles();
  render();
  preview();
})();
