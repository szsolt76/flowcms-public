// Szerepkör szerkesztő: jogosultságok + admin menü (teljes / egyedi / nincs) élő előnézettel.
(() => {
  'use strict';
  const form = document.getElementById('role-form');
  if (!form) return;
  const hidden = document.getElementById('role-menu');
  const cfg = JSON.parse(document.getElementById('menu-catalog').textContent);
  const CAT = Object.fromEntries(cfg.items.map((c) => [c.key, c]));
  const AUTO = cfg.auto;
  let menu;
  try { menu = JSON.parse(hidden.value); } catch { menu = { mode: 'auto', home: 'dashboard', items: [] }; }
  menu.items = Array.isArray(menu.items) ? menu.items : [];

  const list = document.getElementById('menu-items');
  const builder = document.getElementById('menu-builder');
  const preview = document.getElementById('menu-preview');
  const homeSel = document.getElementById('menu-home');

  const el = (tag, props = {}, ...kids) => {
    const n = Object.assign(document.createElement(tag), props);
    kids.forEach((k) => n.append(k));
    return n;
  };
  const perms = () => new Set([...form.querySelectorAll('[data-perm]:checked')].map((c) => c.value));
  const allowed = (key) => {
    if (CAT[key]?.off) return false; // a Pro kiegészítő nincs telepítve
    if (cfg.admin || key === 'link' || key === 'group') return true;
    const need = CAT[key]?.perms || [];
    if (!need.length) return true;
    const p = perms();
    return need.some((x) => p.has(x));
  };

  function sync() {
    menu.mode = form.querySelector('[name=menu_mode]:checked')?.value || 'auto';
    menu.home = homeSel.value;
    hidden.value = JSON.stringify(menu);
    builder.hidden = menu.mode !== 'custom';
    renderPreview();
  }

  function renderPreview() {
    preview.replaceChildren();
    const hasAccess = cfg.admin || perms().has('admin.access');
    if (!hasAccess) {
      preview.append(el('span', { className: 'muted', textContent: 'Nincs admin hozzáférés: belépés után a nyilvános oldalra kerül.' }));
      return;
    }
    if (menu.mode === 'none') {
      preview.append(el('span', { className: 'muted', textContent: 'Nincs menü: csak a név (→ Profilom) és a Kilépés látszik a felső sávban.' }));
      return;
    }
    const row = (label, cls) => preview.append(el('span', { className: 'role-preview-item ' + cls, textContent: label }));
    let n = 0;
    if (menu.mode !== 'custom') {
      AUTO.forEach((key) => {
        if (key[0] !== '@') { if (allowed(key)) { n++; row(CAT[key]?.label || key, ''); } return; }
        const g = cfg.groups[key.slice(1)];
        const kids = Object.entries(g.items).filter(([k]) => allowed(k));
        if (kids.length === 1) { n++; row(CAT[kids[0][0]].label, ''); return; }
        if (!kids.length) return;
        n++;
        row(g.label + ' ▾', 'role-preview-group');
        kids.forEach(([k, short]) => row(short || CAT[k]?.label || k, 'role-preview-sub'));
      });
    } else {
      // egyedi: az almenüpont az előző (látható) főmenüpont alá kerül; üres csoport nem látszik
      const tree = [];
      menu.items.forEach((it, i) => {
        if (!allowed(it.key)) return;
        const label = it.label || (it.key === 'link' ? '(hivatkozás)' : CAT[it.key]?.label || it.key);
        if (it.sub && i > 0 && tree.length && it.key !== 'group') tree[tree.length - 1].kids.push(label);
        else tree.push({ label, group: it.key === 'group', kids: [] });
      });
      tree.forEach((t) => {
        if (t.group && !t.kids.length) return;
        n++;
        row(t.label + (t.kids.length ? ' ▾' : ''), t.kids.length ? 'role-preview-group' : '');
        t.kids.forEach((k) => row(k, 'role-preview-sub'));
      });
    }
    if (!n) preview.append(el('span', { className: 'muted', textContent: 'Üres menü – adj hozzá elemeket, vagy jogosultságot.' }));
  }

  function renderList() {
    list.replaceChildren();
    menu.items.forEach((it, i) => {
      const name = it.key === 'link' ? 'Egyedi hivatkozás' : it.key === 'group' ? 'Csoport' : (CAT[it.key]?.label || it.key);
      const label = el('input', { value: it.label || '', placeholder: it.key === 'link' || it.key === 'group' ? 'Felirat (kötelező)' : name, maxLength: 60 });
      label.setAttribute('aria-label', 'Felirat');
      label.addEventListener('input', () => { it.label = label.value; sync(); });
      const row = el('li', { className: 'role-menu-item' + (allowed(it.key) ? '' : ' is-denied') + (it.sub ? ' is-sub' : '') + (it.key === 'group' ? ' is-group' : '') },
        el('span', { className: 'role-menu-name', textContent: name }), label);
      if (it.key === 'link') {
        const url = el('input', { value: it.url || '', placeholder: '/oldal vagy https://…', maxLength: 500 });
        url.setAttribute('aria-label', 'Cím');
        url.addEventListener('input', () => { it.url = url.value; sync(); });
        row.append(url);
      }
      const btn = (txt, title, fn, dis) => {
        const b = el('button', { type: 'button', className: 'secondary icon-btn', textContent: txt, title, disabled: !!dis });
        b.addEventListener('click', () => { fn(); renderList(); sync(); });
        return b;
      };
      if (it.key !== 'group') {
        row.append(btn(it.sub ? '⇤' : '⇥', it.sub ? 'Vissza főmenüpontnak' : 'Almenübe (az előző elem alá)', () => { it.sub = !it.sub; }, i === 0 && !it.sub));
      }
      row.append(
        btn('↑', 'Feljebb', () => menu.items.splice(i - 1, 0, menu.items.splice(i, 1)[0]), i === 0),
        btn('↓', 'Lejjebb', () => menu.items.splice(i + 1, 0, menu.items.splice(i, 1)[0]), i === menu.items.length - 1),
        btn('✕', 'Eltávolítás', () => menu.items.splice(i, 1)),
      );
      if (!allowed(it.key)) row.title = 'Ehhez nincs jogosultsága, ezért nem fog látszani';
      list.append(row);
    });
  }

  document.getElementById('menu-add').addEventListener('click', () => {
    const key = document.getElementById('menu-add-key').value;
    const prev = menu.items[menu.items.length - 1];
    // csoport után érkező elem alapból a csoport almenüjébe kerül
    const sub = key !== 'group' && !!prev && (prev.key === 'group' || !!prev.sub);
    menu.items.push(key === 'link' ? { key, label: '', url: '', sub } : { key, label: '', sub });
    renderList();
    sync();
    list.lastElementChild?.querySelector('input')?.focus();
  });
  form.addEventListener('change', (ev) => { if (!list.contains(ev.target)) renderList(); sync(); });
  form.addEventListener('submit', sync);
  renderList();
  sync();
})();
