// Téma előnézete (Admin → Megjelenés → Témák → Előnézet): téma- és oldalválasztó, eszköznézet. Bekapcsolás nélkül.
(() => {
  'use strict';
  const root = document.querySelector('.theme-view');
  if (!root) return;
  const frame = document.getElementById('tv-preview');
  const pageSel = document.getElementById('tv-page');
  const themeSel = document.getElementById('tv-theme');
  const query = () => {
    const v = pageSel.value;
    if (v.startsWith('sample:')) return `?sample=${encodeURIComponent(v.slice(7))}`;
    return `?page=${encodeURIComponent(v)}`;
  };
  const sync = () => {
    const q = query();
    for (const a of root.querySelectorAll('a[data-keep]')) a.href = a.pathname + q;
    history.replaceState(null, '', location.pathname + q);
  };
  const reload = () => {
    frame.src = root.dataset.previewBase + query();
    sync();
  };
  pageSel.addEventListener('change', reload);
  themeSel.addEventListener('change', () => { location.href = root.dataset.viewBase + encodeURIComponent(themeSel.value) + query(); });
  const stage = root.querySelector('.site-frame');
  for (const b of root.querySelectorAll('.site-devices button')) {
    b.addEventListener('click', () => {
      stage.dataset.device = b.dataset.device;
      for (const x of root.querySelectorAll('.site-devices button')) x.classList.toggle('on', x === b);
    });
  }
  // billentyűzet: Alt + ←/→ = előző/következő téma
  document.addEventListener('keydown', (ev) => {
    if (!ev.altKey || (ev.key !== 'ArrowLeft' && ev.key !== 'ArrowRight')) return;
    const links = root.querySelectorAll('.tv-theme a[data-keep]');
    const a = ev.key === 'ArrowLeft' ? links[0] : links[1];
    if (a) { ev.preventDefault(); location.href = a.href; }
  });
})();
