// Vezérlőpult testreszabása: elemek sorrendje (húzással vagy nyilakkal), szélessége,
// elrejtése, új elem felvétele, jegyzet / hivatkozás szerkesztése. Felhasználónként mentődik.
(() => {
  'use strict';
  const cfgEl = document.getElementById('dash-config');
  if (!cfgEl) return;
  const cfg = JSON.parse(cfgEl.textContent);
  const grid = document.getElementById('dash-grid');
  const editBtn = document.getElementById('dash-edit');
  const addBox = document.getElementById('dash-add');
  const addList = document.getElementById('dash-add-list');
  const byId = Object.fromEntries(cfg.layout.map((w) => [w.id, w]));
  let layout = cfg.layout.slice();
  let timer = null;

  const el = (tag, props = {}, ...kids) => { const n = Object.assign(document.createElement(tag), props); n.append(...kids); return n; };

  function save(reload = false, extra = {}) {
    clearTimeout(timer);
    const fd = new FormData();
    fd.append('_csrf', cfg.csrf);
    fd.append('layout', JSON.stringify(layout));
    Object.entries(extra).forEach(([k, v]) => fd.append(k, v));
    return fetch(cfg.url, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then((r) => r.json())
      .then((res) => { if (!res.ok) throw new Error(res.error || 'Hiba'); if (reload) { if (reload === 'edit') location.hash = 'testreszabas'; else history.replaceState(null, '', location.pathname); location.reload(); } })
      .catch((e) => alertBox('A mentés nem sikerült: ' + e.message));
  }
  const saveSoon = () => { clearTimeout(timer); timer = setTimeout(save, 600); };
  function alertBox(msg) {
    const n = el('div', { className: 'flash flash--error', role: 'alert', textContent: msg });
    grid.before(n);
    setTimeout(() => n.remove(), 5000);
  }

  const cards = () => [...grid.querySelectorAll('.dw')];
  const syncOrder = () => { layout = cards().map((c) => byId[c.dataset.id]).filter(Boolean); };

  function setEditing(on) {
    document.body.classList.toggle('is-customizing', on);
    editBtn.setAttribute('aria-pressed', String(on));
    editBtn.querySelector('span').textContent = on ? 'Kész' : 'Testreszabás';
    cards().forEach((c) => { c.draggable = on; });
    if (!on) {
      addBox.hidden = true;
      if (dirtyText) { dirtyText = false; save(true); }
    }
  }
  editBtn.addEventListener('click', () => setEditing(!document.body.classList.contains('is-customizing')));

  // ---- eszközök az elemek fejlécében ----
  grid.addEventListener('click', (ev) => {
    const card = ev.target.closest('.dw');
    if (!card || !document.body.classList.contains('is-customizing')) return;
    const w = byId[card.dataset.id];
    const sizeBtn = ev.target.closest('[data-size]');
    const moveBtn = ev.target.closest('[data-move]');
    if (sizeBtn) {
      w.size = +sizeBtn.dataset.size;
      card.className = card.className.replace(/dw--s\d/, 'dw--s' + w.size);
      card.querySelectorAll('[data-size]').forEach((b) => b.classList.toggle('on', b === sizeBtn));
      saveSoon();
    } else if (moveBtn) {
      const dir = +moveBtn.dataset.move;
      const sib = dir < 0 ? card.previousElementSibling : card.nextElementSibling;
      if (sib?.classList.contains('dw')) {
        dir < 0 ? sib.before(card) : sib.after(card);
        moveBtn.focus();
        syncOrder(); saveSoon();
      }
    } else if (ev.target.closest('[data-remove]')) {
      card.remove();
      syncOrder(); save();
      renderAdd();
    }
  });

  // ---- jegyzet / hivatkozások szerkesztése ----
  let dirtyText = false;
  grid.addEventListener('input', (ev) => {
    const f = ev.target.dataset.f;
    const card = ev.target.closest('.dw');
    if (!f || !card) return;
    const w = byId[card.dataset.id];
    if (f === 'links') {
      w.links = ev.target.value.split('\n').map((line) => {
        const i = line.lastIndexOf('|');
        const label = i >= 0 ? line.slice(0, i).trim() : '';
        const url = (i >= 0 ? line.slice(i + 1) : line).trim();
        return url ? { label, url } : null;
      }).filter(Boolean);
    } else {
      w[f] = ev.target.value;
    }
    dirtyText = true;
    saveSoon();
  });

  // ---- húzás ----
  let dragging = null;
  grid.addEventListener('dragstart', (ev) => {
    const card = ev.target.closest?.('.dw');
    // csak a fogantyúval indulhat (a mezőkben a szöveg kijelölhető maradjon)
    if (!card || !card.dataset.grab) { ev.preventDefault(); return; }
    dragging = card;
    card.classList.add('is-dragging');
    ev.dataTransfer.effectAllowed = 'move';
    ev.dataTransfer.setData('text/plain', card.dataset.id);
  });
  grid.addEventListener('pointerdown', (ev) => {
    const card = ev.target.closest('.dw');
    if (card) card.dataset.grab = ev.target.closest('.dw-handle') ? '1' : '';
  });
  grid.addEventListener('dragover', (ev) => {
    if (!dragging) return;
    ev.preventDefault();
    const over = ev.target.closest('.dw');
    if (!over || over === dragging) return;
    const r = over.getBoundingClientRect();
    const after = (ev.clientY - r.top) / r.height > 0.5 || ((ev.clientX - r.left) / r.width > 0.6 && ev.clientY - r.top > r.height * 0.25);
    after ? over.after(dragging) : over.before(dragging);
  });
  grid.addEventListener('dragend', () => {
    if (!dragging) return;
    dragging.classList.remove('is-dragging');
    dragging = null;
    syncOrder(); save();
  });

  // ---- új elem ----
  function renderAdd() {
    const present = new Set(layout.map((w) => w.type));
    addList.replaceChildren();
    cfg.available.forEach((a) => {
      const used = !a.multi && present.has(a.type);
      const b = el('button', { type: 'button', className: 'dash-add-item', disabled: used },
        el('b', { textContent: a.label }), el('span', { textContent: used ? 'Már a vezérlőpulton van' : a.desc }));
      b.addEventListener('click', () => {
        layout.push({ id: a.type + '-' + Math.random().toString(36).slice(2, 8), type: a.type, size: a.size });
        b.disabled = true;
        save('edit');
      });
      addList.append(b);
    });
  }
  document.getElementById('dash-add-btn').addEventListener('click', () => {
    renderAdd();
    addBox.hidden = !addBox.hidden;
    if (!addBox.hidden) addList.querySelector('button:not(:disabled)')?.focus();
  });
  document.getElementById('dash-reset').addEventListener('click', () => {
    window.FlowConfirm('Visszaállítod a vezérlőpult alapértelmezett elrendezését? A saját elemeid (jegyzetek, hivatkozások) törlődnek.', { title: 'Alaphelyzet', ok: 'Visszaállítás', danger: true })
      .then((yes) => { if (yes) save('edit', { reset: '1' }); });
  });
  if (location.hash === '#testreszabas') setEditing(true);
})();
