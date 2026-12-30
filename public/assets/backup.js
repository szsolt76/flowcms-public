// Admin → Biztonsági mentés: ütemezés mezői, WebDAV mappatallózó, darabolt feltöltés a visszaállításhoz.
(() => {
  const $ = (id) => document.getElementById(id);
  const form = $('backup-form');
  if (!form) return;
  const csrf = () => form.querySelector('input[name=_csrf]').value;
  const el = (tag, props = {}, ...kids) => { const n = Object.assign(document.createElement(tag), props); n.append(...kids); return n; };
  const post = async (url, data) => {
    const fd = data instanceof FormData ? data : new FormData();
    if (!(data instanceof FormData)) for (const [k, v] of Object.entries(data || {})) fd.append(k, v);
    fd.set('_csrf', csrf());
    const res = await fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!res.ok) throw new Error('A szerver hibát adott (' + res.status + ').');
    return res.json();
  };

  // ---- ütemezés: csak a releváns mezők látszanak ----
  const freq = $('bk-freq');
  const syncFreq = () => document.querySelectorAll('.bk-when').forEach((n) => { n.hidden = !n.dataset.for.split(' ').includes(freq.value); });
  freq.addEventListener('change', syncFreq);
  syncFreq();

  // ---- http figyelmeztetés ----
  const addr = $('dav-address');
  addr.addEventListener('input', () => { $('dav-http').hidden = !/^http:\/\//i.test(addr.value.trim()); });

  // ---- WebDAV mappatallózó ----
  const dlg = $('dav-dialog');
  const dirs = $('dav-dirs');
  const crumbs = $('dav-crumbs');
  const msg = $('dav-msg');
  let current = '';
  const davFields = () => ({ dav_address: addr.value, dav_port: $('dav-port').value, dav_user: $('dav-user').value, dav_pass: $('dav-pass').value });
  const setMsg = (text, bad) => { msg.textContent = text; msg.classList.toggle('danger-text', !!bad); };

  const load = async (path, extra = {}) => {
    setMsg('Betöltés…');
    dirs.replaceChildren();
    try {
      const r = await post(form.dataset.browse, { ...davFields(), path, ...extra });
      if (!r.ok) { setMsg(r.error, true); return false; }
      current = r.path;
      renderCrumbs();
      if (!r.dirs.length) dirs.append(el('li', { className: 'muted small', textContent: 'Nincs almappa.' }));
      for (const d of r.dirs) {
        const b = el('button', { type: 'button', className: 'dav-dir', textContent: '📁 ' + d.name });
        b.addEventListener('click', () => load(d.path));
        dirs.append(el('li', {}, b));
      }
      setMsg(r.secure ? '' : '⚠ Titkosítatlan (http) kapcsolat.', !r.secure);
      return true;
    } catch (e) {
      setMsg(e.message, true);
      return false;
    }
  };
  const renderCrumbs = () => {
    const parts = current.split('/').filter(Boolean);
    const root = el('button', { type: 'button', textContent: '⌂ gyökér' });
    root.addEventListener('click', () => load(''));
    crumbs.replaceChildren(root);
    parts.forEach((p, i) => {
      const b = el('button', { type: 'button', textContent: p });
      const path = '/' + parts.slice(0, i + 1).join('/');
      b.addEventListener('click', () => load(path));
      crumbs.append(el('span', { textContent: ' / ' }), b);
    });
  };
  $('dav-browse').addEventListener('click', () => {
    if (!addr.value.trim()) { $('dav-status').textContent = 'Előbb add meg a szerver címét.'; addr.focus(); return; }
    dlg.showModal();
    const start = $('dav-folder').value.trim();
    load(start === '/' ? '' : start).then((ok) => { if (!ok && start) load(''); });
  });
  $('dav-mkdir').addEventListener('click', async () => {
    const name = $('dav-newname').value.trim();
    if (!name) { $('dav-newname').focus(); return; }
    if (await load(current, { mkdir: name })) {
      $('dav-newname').value = '';
      setMsg('Mappa létrehozva: ' + name);
    }
  });
  $('dav-newname').addEventListener('keydown', (ev) => { if (ev.key === 'Enter') { ev.preventDefault(); $('dav-mkdir').click(); } });
  const close = () => dlg.close();
  $('dav-close').addEventListener('click', close);
  $('dav-cancel').addEventListener('click', close);
  $('dav-pick').addEventListener('click', () => {
    $('dav-folder').value = current || '/';
    $('dav-status').textContent = '✓ Kapcsolat rendben, mappa kiválasztva: ' + (current || '/') + ' – ne felejtsd el menteni a beállításokat.';
    close();
  });

  // ---- visszaállítás: darabolt feltöltés ----
  const box = $('restore');
  if (!box) return;
  const up = $('restore-upload');
  const bar = $('restore-progress');
  up.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const file = $('restore-file').files[0];
    if (!file) return;
    const btn = up.querySelector('button');
    const size = parseInt(box.dataset.chunk, 10);
    const total = Math.max(1, Math.ceil(file.size / size));
    const id = Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('');
    btn.disabled = true;
    bar.hidden = false;
    const fill = bar.querySelector('span');
    try {
      for (let i = 0; i < total; i++) {
        const fd = new FormData();
        fd.append('id', id);
        fd.append('index', String(i));
        fd.append('total', String(total));
        fd.append('chunk', file.slice(i * size, (i + 1) * size), 'chunk');
        const r = await post(box.dataset.upload, fd);
        if (!r.ok) throw new Error(r.error);
        fill.style.setProperty('width', Math.round(((i + 1) / total) * 100) + '%');
        btn.textContent = 'Feltöltés… ' + Math.round(((i + 1) / total) * 100) + '%';
        if (r.done) { location.href = r.next; return; }
      }
    } catch (e) {
      btn.disabled = false;
      btn.textContent = '⇪ Feltöltés';
      bar.hidden = true;
      window.FlowConfirm(e.message, { title: 'A feltöltés nem sikerült', ok: 'Rendben' });
    }
  });

  // ---- visszaállítás: mentések a WebDAV szerverről ----
  const davBtn = $('restore-dav');
  if (davBtn) davBtn.addEventListener('click', async () => {
    const list = $('restore-dav-list');
    const f = $('restore-dav-form');
    davBtn.disabled = true;
    davBtn.textContent = 'Betöltés…';
    try {
      const r = await post(box.dataset.davFiles, {});
      if (!r.ok) throw new Error(r.error);
      list.replaceChildren();
      if (!r.files.length) list.append(el('li', { className: 'muted', textContent: 'Nincs mentés ebben a mappában: ' + r.folder }));
      for (const file of r.files) {
        const b = el('button', { type: 'submit', name: 'name', value: file.name, className: 'secondary small-btn', textContent: '⤓ Letöltés és visszaállítás…' });
        list.append(el('li', {}, el('div', {}, el('b', { textContent: file.name }), el('span', { className: 'muted small', textContent: (file.size / 1048576).toFixed(1).replace('.', ',') + ' MB' })), b));
      }
      f.hidden = false;
    } catch (e) {
      window.FlowConfirm(e.message, { title: 'WebDAV', ok: 'Rendben' });
    } finally {
      davBtn.disabled = false;
      davBtn.textContent = '☁ Mentések listázása';
    }
  });
})();
