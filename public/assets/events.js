/* FlowCMS – Események (admin): időpont-mezők, ismétlődés, szín, képválasztó, külső naptárak sorai. */
(() => {
  'use strict';
  const el = (tag, props = {}, children = []) => {
    const n = Object.assign(document.createElement(tag), props);
    for (const c of [].concat(children)) if (c != null) n.append(c);
    return n;
  };
  // színpöttyök a listában (CSP: nincs inline stílus, CSSOM-mal állítjuk)
  for (const d of document.querySelectorAll('[data-c]')) d.style.setProperty('--ev', d.dataset.c);

  const form = document.querySelector('[data-event-form]');
  if (form) {
    const allDay = form.querySelector('[data-all-day]');
    const repeat = form.querySelector('[data-repeat]');
    const sync = () => {
      for (const l of form.querySelectorAll('[data-time]')) l.hidden = allDay.checked;
      for (const l of form.querySelectorAll('[data-rep]')) l.hidden = repeat.value === '';
    };
    allDay.addEventListener('change', sync);
    repeat.addEventListener('change', sync);
    sync();
    // a befejezés napja kövesse a kezdését, ha előtte lenne
    const sd = form.elements.startDate, ed = form.elements.endDate;
    sd.addEventListener('change', () => { if (!ed.value || ed.value < sd.value) ed.value = sd.value; });
    const color = form.querySelector('[data-color]'), def = form.querySelector('[data-color-default]');
    def.addEventListener('change', () => { color.disabled = def.checked; });
    let dirty = false;
    form.addEventListener('input', () => { dirty = true; });
    form.addEventListener('submit', () => { dirty = false; });
    addEventListener('DOMContentLoaded', () => window.FlowLeaveGuard?.(() => dirty));
    form.querySelector('[data-pick]')?.addEventListener('click', () => {
      if (!window.FlowMedia) return;
      const cfg = JSON.parse(document.getElementById('media-config').textContent);
      const body = el('div', { className: 'picker-body' });
      const close = el('button', { type: 'button', className: 'secondary', textContent: '✕ Bezárás' });
      const modal = el('div', { className: 'picker-modal', role: 'dialog', ariaLabel: 'Kép kiválasztása' }, [
        el('div', { className: 'picker-box' }, [el('div', { className: 'picker-head' }, [el('h2', { textContent: 'Kép kiválasztása' }), close]), body])]);
      const done = () => { modal.remove(); document.removeEventListener('keydown', esc, true); };
      const esc = (e) => { if (e.key === 'Escape') { e.stopPropagation(); done(); } };
      close.addEventListener('click', done);
      modal.addEventListener('click', (e) => { if (e.target === modal) done(); });
      document.addEventListener('keydown', esc, true);
      document.body.append(modal);
      window.FlowMedia.mount(body, cfg, { picker: true, accept: 'image', onPick: (file) => { done(); form.elements.image.value = file.url; dirty = true; } });
    });
  }

  // külső naptárak: sor eltávolítása (az üres sor a következő mentésnél kimarad)
  for (const b of document.querySelectorAll('[data-feed-remove]')) {
    b.addEventListener('click', () => {
      const row = b.closest('.ev-feed-row');
      row.querySelector('input[name$="[url]"]').value = '';
      row.hidden = true;
      b.closest('form').querySelector('button[type=submit]').textContent = 'Mentés (az eltávolított naptár eseményei törlődnek)';
    });
  }
})();
