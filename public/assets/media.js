/*
 * FlowCMS médiatár – önálló oldalon és a szerkesztő képválasztójában is.
 * Mappák (létrehozás, átnevezés, áthelyezés, törlés), feltöltés tallózással és
 * behúzással, előnézet, adatok szerkesztése, kézi átméretezés, automatikus
 * átméretezés beállítása. Függőség nélküli.
 *
 * Használat: FlowMedia.mount(elem, config, { picker: true, accept: 'image', onPick(file) {} })
 */
window.FlowMedia = (() => {
  'use strict';

  const ICONS = { image: '🖼', pdf: '📄', video: '🎬', audio: '🎵', text: '📝', file: '📦' };
  const fmtSize = (n) => n < 1024 ? `${n} B` : n < 1048576 ? `${(n / 1024).toFixed(0)} KB` : `${(n / 1048576).toFixed(1)} MB`;
  const fmtDate = (t) => new Date(t * 1000).toLocaleString('hu-HU', { year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit' });

  function el(tag, props = {}, children = []) {
    const n = Object.assign(document.createElement(tag), props);
    for (const c of [].concat(children)) if (c != null && c !== false) n.append(c);
    return n;
  }

  function mount(root, cfg, opts = {}) {
    const st = { folder: null, folders: [], files: [], selected: null, q: '', settings: cfg.settings || { autoResize: false, maxWidth: 1920 } };

    // ------------------------------------------------------------ API
    async function api(path, data, method = 'POST') {
      let res;
      if (method === 'GET') res = await fetch(`${cfg.api}/${path}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      else {
        const fd = data instanceof FormData ? data : new FormData();
        if (!(data instanceof FormData)) for (const [k, v] of Object.entries(data || {})) fd.append(k, v ?? '');
        fd.append('_csrf', cfg.csrf);
        res = await fetch(`${cfg.api}/${path}`, { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json' } });
      }
      let json = {};
      try { json = await res.json(); } catch { /* nem JSON */ }
      if (!res.ok || json.ok === false) throw new Error(json.error || (json.errors || []).join('\n') || `Hiba (${res.status})`);
      return json;
    }

    async function load() {
      const q = st.q ? `&q=${encodeURIComponent(st.q)}` : '';
      const data = await api(`list?folder=${st.folder ?? 'root'}${q}`, null, 'GET');
      st.folders = data.folders; st.files = data.files;
      if (st.selected) st.selected = st.files.find((f) => f.id === st.selected.id) || null;
      draw();
    }

    function toast(msg, bad = false) {
      const t = el('div', { className: `media-toast${bad ? ' bad' : ''}`, textContent: msg });
      toasts.append(t);
      setTimeout(() => t.remove(), bad ? 6000 : 2500);
    }
    async function run(fn, okMsg) {
      try { await fn(); if (okMsg) toast(okMsg); await load(); } catch (e) { toast(e.message, true); }
    }

    // ------------------------------------------------------------ váz
    root.classList.add('media');
    root.replaceChildren();
    const fileInput = el('input', { type: 'file', multiple: true, accept: ({ image: 'image/*', pdf: 'application/pdf,.pdf', video: 'video/mp4,video/webm' })[opts.accept] || cfg.accept, hidden: true });
    const ACCEPT_TXT = { image: 'Ide csak kép választható', pdf: 'Ide csak PDF választható', video: 'Ide csak videó választható' };
    const fits = (f) => !opts.accept || !(opts.accept in ACCEPT_TXT) || f.kind === opts.accept;
    const search = el('input', { type: 'search', placeholder: 'Keresés minden mappában…', className: 'media-search' });
    const btnUpload = el('button', { type: 'button', textContent: '⬆ Feltöltés' });
    const btnFolder = el('button', { type: 'button', className: 'secondary', textContent: '+ Új mappa' });
    const btnSettings = el('button', { type: 'button', className: 'secondary', textContent: '⚙', title: 'Médiatár beállítások' });
    const limitHint = `Legnagyobb feltölthető fájl: ${fmtSize(cfg.maxBytes)}`;
    const limit = el('span', { className: 'media-limit muted small', textContent: limitHint,
      title: cfg.limitBy === 'php' ? `A szerver PHP-beállítása korlátozza (upload_max_filesize = ${cfg.phpLimits.upload_max_filesize}, post_max_size = ${cfg.phpLimits.post_max_size}). Emelésük: README, „Feltöltési méretkorlát”.` : '' });
    if (cfg.limitBy === 'php') limit.textContent += ' (a szerver PHP-beállítása korlátozza – ⓘ)';
    const bar = el('div', { className: 'media-bar' }, [btnUpload, btnFolder, search, btnSettings, limit, fileInput]);
    const tree = el('nav', { className: 'media-tree', ariaLabel: 'Mappák' });
    const crumbs = el('div', { className: 'media-crumbs' });
    const grid = el('div', { className: 'media-grid' });
    const drop = el('div', { className: 'media-drop', hidden: true, textContent: 'Engedd el a fájlokat a feltöltéshez' });
    const main = el('section', { className: 'media-main' }, [crumbs, grid, drop]);
    const side = el('aside', { className: 'media-side' });
    const uploads = el('div', { className: 'media-uploads' });
    const toasts = el('div', { className: 'media-toasts', role: 'status' });
    root.append(bar, el('div', { className: 'media-body' }, [tree, main, side]), uploads, toasts);

    btnUpload.addEventListener('click', () => fileInput.click());
    fileInput.addEventListener('change', () => { upload([...fileInput.files]); fileInput.value = ''; });
    let searchTimer;
    search.addEventListener('input', () => { clearTimeout(searchTimer); searchTimer = setTimeout(() => { st.q = search.value.trim(); load(); }, 250); });
    btnFolder.addEventListener('click', () => promptInline(btnFolder, 'Mappa neve', '', (name) => run(() => api('folder-create', { name, parent: st.folder ?? '' }), 'Mappa létrehozva')));
    btnSettings.addEventListener('click', () => { st.selected = null; drawSettings(); });

    // Fájlok behúzása a számítógépről
    let dragDepth = 0;
    const hasFiles = (ev) => [...(ev.dataTransfer?.types || [])].includes('Files');
    main.addEventListener('dragenter', (ev) => { if (hasFiles(ev)) { dragDepth++; drop.hidden = false; } });
    main.addEventListener('dragleave', () => { if (--dragDepth <= 0) { dragDepth = 0; drop.hidden = true; } });
    main.addEventListener('dragover', (ev) => { if (hasFiles(ev)) ev.preventDefault(); });
    main.addEventListener('drop', (ev) => {
      if (!hasFiles(ev)) return;
      ev.preventDefault(); dragDepth = 0; drop.hidden = true;
      upload([...ev.dataTransfer.files]);
    });

    // ------------------------------------------------------------ feltöltés (folyamatjelzővel)
    function upload(list) {
      for (const file of list) {
        if (file.size > cfg.maxBytes) {
          toast(`„${file.name}” túl nagy (${fmtSize(file.size)}). Legfeljebb ${fmtSize(cfg.maxBytes)} tölthető fel.` +
            (cfg.limitBy === 'php' ? ` Ezt a szerver PHP-beállítása korlátozza (upload_max_filesize = ${cfg.phpLimits.upload_max_filesize}); a README „Feltöltési méretkorlát” része leírja, hogyan emelheted.` : ''), true);
          continue;
        }
        const bar = el('progress', { max: 100, value: 0 });
        const row = el('div', { className: 'media-upload' }, [el('span', { textContent: file.name }), bar]);
        uploads.append(row);
        const fd = new FormData();
        fd.append('files[]', file); fd.append('folder', st.folder ?? ''); fd.append('_csrf', cfg.csrf);
        const xhr = new XMLHttpRequest();
        xhr.open('POST', `${cfg.api}/upload`);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.upload.addEventListener('progress', (e) => { if (e.lengthComputable) bar.value = (e.loaded / e.total) * 100; });
        xhr.addEventListener('load', () => {
          row.remove();
          let j = {};
          try { j = JSON.parse(xhr.responseText); } catch { /* */ }
          if (xhr.status === 200) { toast(`Feltöltve: ${file.name}`); load(); }
          else toast((j.errors || (j.error ? [j.error] : [`${file.name}: a feltöltés nem sikerült (${xhr.status}).`])).join('\n'), true);
        });
        xhr.addEventListener('error', () => { row.remove(); toast(`${file.name}: hálózati hiba.`, true); });
        xhr.send(fd);
      }
    }

    // ------------------------------------------------------------ rajzolás
    const childrenOf = (id) => st.folders.filter((f) => f.parent_id === id);
    const folderById = (id) => st.folders.find((f) => f.id === id);
    function pathOf(id) { const p = []; for (let f = folderById(id); f; f = folderById(f.parent_id)) p.unshift(f); return p; }
    function open(id) { st.folder = id; st.selected = null; st.q = ''; search.value = ''; load(); }

    function draw() { drawTree(); drawCrumbs(); drawGrid(); drawSide(); }

    function folderDropTarget(node, folderId) {
      node.addEventListener('dragover', (ev) => { if (ev.dataTransfer.types.includes('application/x-flow-media')) { ev.preventDefault(); node.classList.add('drop-hover'); } });
      node.addEventListener('dragleave', () => node.classList.remove('drop-hover'));
      node.addEventListener('drop', (ev) => {
        const raw = ev.dataTransfer.getData('application/x-flow-media');
        node.classList.remove('drop-hover');
        if (!raw) return;
        ev.preventDefault();
        const [kind, id] = raw.split(':');
        if (kind === 'file') run(() => api(`file-update/${id}`, { folder: folderId ?? '' }), 'Áthelyezve');
        else if (Number(id) !== folderId) run(() => api(`folder-move/${id}`, { parent: folderId ?? '' }), 'Mappa áthelyezve');
      });
    }

    function drawTree() {
      const item = (f, depth) => {
        const btn = el('button', { type: 'button', className: `tree-item${st.folder === (f ? f.id : null) && !st.q ? ' on' : ''}`, textContent: `${f ? '📁' : '🗂'} ${f ? f.name : 'Médiatár'}` });
        btn.style.paddingLeft = `${0.5 + depth * 0.9}rem`;
        btn.addEventListener('click', () => open(f ? f.id : null));
        folderDropTarget(btn, f ? f.id : null);
        const out = [btn];
        for (const c of childrenOf(f ? f.id : null)) out.push(...item(c, depth + 1));
        return out;
      };
      tree.replaceChildren(...item(null, 0));
    }

    function drawCrumbs() {
      if (st.q) { crumbs.replaceChildren(el('span', { textContent: `Találatok: „${st.q}” (${st.files.length})` })); return; }
      const parts = [el('a', { href: '#', textContent: 'Médiatár', onclick: (e) => { e.preventDefault(); open(null); } })];
      for (const f of pathOf(st.folder)) {
        parts.push(' / ', el('a', { href: '#', textContent: f.name, onclick: (e) => { e.preventDefault(); open(f.id); } }));
      }
      if (st.folder !== null) {
        const f = folderById(st.folder);
        const ren = el('button', { type: 'button', className: 'link', textContent: 'Átnevezés' });
        ren.addEventListener('click', () => promptInline(ren, 'Új név', f.name, (name) => run(() => api(`folder-rename/${f.id}`, { name }), 'Átnevezve')));
        const del = el('button', { type: 'button', className: 'link danger', textContent: 'Mappa törlése' });
        del.addEventListener('click', () => {
          window.FlowConfirm(`Törlöd a(z) „${f.name}” mappát? A benne lévő fájlok és almappák a szülő mappába kerülnek, nem vesznek el.`, { title: 'Mappa törlése', ok: 'Törlés', danger: true })
            .then((yes) => { if (yes) run(async () => { await api(`folder-delete/${f.id}`); st.folder = f.parent_id; }, 'Mappa törölve'); });
        });
        parts.push(el('span', { className: 'crumb-actions' }, [ren, del]));
      }
      crumbs.replaceChildren(...parts);
    }

    function drawGrid() {
      const cards = [];
      if (!st.q) {
        for (const f of childrenOf(st.folder)) {
          const c = el('button', { type: 'button', className: 'media-card folder', draggable: true }, [el('span', { className: 'thumb', textContent: '📁' }), el('span', { className: 'name', textContent: f.name })]);
          c.addEventListener('click', () => open(f.id));
          c.addEventListener('dragstart', (ev) => ev.dataTransfer.setData('application/x-flow-media', `folder:${f.id}`));
          folderDropTarget(c, f.id);
          cards.push(c);
        }
      }
      for (const f of st.files) {
        const usable = !opts.picker || fits(f);
        const thumb = f.kind === 'image'
          ? el('img', { src: f.url, alt: '', loading: 'lazy', decoding: 'async' })
          : el('span', { textContent: ICONS[f.kind] || '📦' });
        const c = el('button', { type: 'button', className: `media-card${st.selected && st.selected.id === f.id ? ' on' : ''}${usable ? '' : ' dim'}`, draggable: true, title: f.name },
          [el('span', { className: 'thumb' }, [thumb, f.kind !== 'image' ? el('span', { className: 'ext', textContent: f.ext.toUpperCase() }) : null]),
           el('span', { className: 'name', textContent: f.name })]);
        c.addEventListener('click', () => { st.selected = f; drawGrid(); drawSide(); });
        c.addEventListener('dblclick', () => { if (opts.picker && usable) opts.onPick(f); });
        c.addEventListener('dragstart', (ev) => ev.dataTransfer.setData('application/x-flow-media', `file:${f.id}`));
        cards.push(c);
      }
      if (!cards.length) cards.push(el('div', { className: 'media-empty' }, [
        el('p', { textContent: st.q ? 'Nincs találat.' : 'Ez a mappa üres.' }),
        st.q ? null : el('p', { className: 'muted small', textContent: 'Húzz ide fájlokat a számítógépedről, vagy használd a „Feltöltés” gombot.' }),
      ]));
      grid.replaceChildren(...cards);
    }

    // ------------------------------------------------------------ részletek / betekintő
    function preview(f) {
      if (f.kind === 'image') return el('img', { src: f.url, alt: f.alt || '' });
      if (f.kind === 'pdf' || f.kind === 'text') return el('iframe', { src: f.url, title: f.name });
      if (f.kind === 'video') return el('video', { src: f.url, controls: true, preload: 'metadata' });
      if (f.kind === 'audio') return el('audio', { src: f.url, controls: true, preload: 'metadata' });
      return el('div', { className: 'big-icon', textContent: ICONS.file });
    }

    function drawSide() {
      const f = st.selected;
      if (!f) { side.replaceChildren(el('p', { className: 'muted', textContent: 'Kattints egy fájlra a betekintéshez és az adataihoz.' })); return; }
      const name = el('input', { type: 'text', value: f.name });
      const alt = el('input', { type: 'text', value: f.alt, placeholder: 'Mit ábrázol a kép?' });
      const folderSel = el('select', {}, [el('option', { value: '', textContent: 'Médiatár (gyökér)' }),
        ...st.folders.map((x) => el('option', { value: x.id, textContent: pathOf(x.id).map((p) => p.name).join(' / '), selected: x.id === f.folder_id }))]);
      const save = el('button', { type: 'button', textContent: 'Mentés' });
      save.addEventListener('click', () => run(() => api(`file-update/${f.id}`, { name: name.value, alt: alt.value, folder: folderSel.value }), 'Mentve'));
      const url = location.origin + f.url;
      const copy = el('button', { type: 'button', className: 'secondary', textContent: 'Webcím másolása' });
      copy.addEventListener('click', async () => { try { await navigator.clipboard.writeText(url); toast('Webcím a vágólapon'); } catch { window.FlowAlert ? window.FlowAlert('Másold ki a webcímet (Ctrl+C):', { title: 'Webcím', value: url }) : toast(url); } });
      const del = el('button', { type: 'button', className: 'danger-btn', textContent: 'Törlés' });
      del.addEventListener('click', () => {
        window.FlowConfirm(`Véglegesen törlöd: ${f.name}? Ha egy oldalon használod, ott nem fog megjelenni.`, { title: 'Fájl törlése', ok: 'Törlés', danger: true })
          .then((yes) => { if (yes) run(async () => { await api(`file-delete/${f.id}`); st.selected = null; }, 'Törölve'); });
      });

      const info = [`${f.ext.toUpperCase()} · ${fmtSize(f.size)}`, f.width ? `${f.width} × ${f.height} px` : null, fmtDate(f.created_at)].filter(Boolean).join(' · ');
      const parts = [
        el('div', { className: 'media-preview' }, [preview(f)]),
        el('a', { href: f.url, target: '_blank', rel: 'noopener', className: 'small', textContent: 'Megnyitás új lapon ↗' }),
        el('p', { className: 'muted small', textContent: info }),
      ];
      if (opts.picker) {
        const usable = fits(f);
        const pick = el('button', { type: 'button', className: 'btn-full', textContent: usable ? 'Kiválasztás' : ACCEPT_TXT[opts.accept], disabled: !usable });
        pick.addEventListener('click', () => opts.onPick(f));
        parts.push(pick);
      }
      parts.push(el('label', {}, ['Név', name]));
      if (f.kind === 'image') parts.push(el('label', {}, ['Helyettesítő szöveg (alt)', alt]));
      parts.push(el('label', {}, ['Mappa', folderSel]), el('div', { className: 'side-actions' }, [save, copy]));
      if (f.kind === 'image' && f.width && ['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(f.ext)) parts.push(resizeBox(f));
      parts.push(el('div', { className: 'side-actions' }, [del]));
      side.replaceChildren(...parts);
    }

    function resizeBox(f) {
      const box = el('details', { className: 'resize' }, [el('summary', { textContent: '↘ Átméretezés' })]);
      if (!cfg.resizeFormats.length) {
        box.append(el('p', { className: 'muted small', textContent: 'Az átméretezéshez a PHP GD kiterjesztése kell a szerveren (pl. sudo apt install php-gd).' }));
        return box;
      }
      const presets = [3840, 2560, 1920, 1280, 800, 400].filter((w) => w < f.width);
      const width = el('input', { type: 'number', min: 16, max: f.width, value: presets[2] || presets[0] || f.width, step: 1 });
      const height = el('span', { className: 'muted small' });
      const upd = () => { height.textContent = `→ ${width.value} × ${Math.round(f.height * width.value / f.width)} px`; };
      width.addEventListener('input', upd); upd();
      const chips = el('div', { className: 'chips' }, presets.map((w) => {
        const c = el('button', { type: 'button', className: 'chip', textContent: `${w}` });
        c.addEventListener('click', () => { width.value = w; upd(); });
        return c;
      }));
      const fmt = el('select', {}, [el('option', { value: 'original', textContent: 'Eredeti formátum' }),
        ...cfg.resizeFormats.map((x) => el('option', { value: x, textContent: x.toUpperCase() + (x === 'webp' ? ' (ajánlott, kisebb)' : '') }))]);
      const q = el('input', { type: 'range', min: 40, max: 100, value: 82 });
      const qv = el('span', { className: 'muted small', textContent: '82%' });
      q.addEventListener('input', () => { qv.textContent = `${q.value}%`; });
      const go = el('button', { type: 'button', textContent: 'Új változat készítése' });
      go.addEventListener('click', () => run(async () => {
        const r = await api(`file-resize/${f.id}`, { width: width.value, format: fmt.value, quality: q.value });
        st.selected = r.result;
      }, 'Elkészült az átméretezett változat (az eredeti megmaradt).'));
      box.append(el('p', { className: 'muted small', textContent: 'Az eredeti kép megmarad; az átméretezett változat új fájlként kerül ebbe a mappába.' }),
        chips, el('label', {}, ['Szélesség (px)', width]), height, el('label', {}, ['Formátum', fmt]),
        el('label', {}, ['Minőség ', qv, q]), go);
      return box;
    }

    function drawSettings() {
      const auto = el('input', { type: 'checkbox', checked: st.settings.autoResize });
      const max = el('input', { type: 'number', min: 320, max: 8000, value: st.settings.maxWidth });
      const save = el('button', { type: 'button', textContent: 'Beállítások mentése' });
      save.addEventListener('click', () => run(async () => {
        const r = await api('settings', { autoResize: auto.checked ? '1' : '0', maxWidth: max.value });
        st.settings = r.settings;
      }, 'Beállítások mentve'));
      side.replaceChildren(
        el('h3', { textContent: '⚙ Médiatár beállítások' }),
        el('label', { className: 'radio' }, [auto, ' Képek automatikus kicsinyítése feltöltéskor']),
        el('p', { className: 'muted small', textContent: 'Alapból kikapcsolva: a feltöltött képek eredeti méretben maradnak. Bekapcsolva a megadott szélességnél nagyobb JPG/PNG/WebP képek feltöltéskor erre a szélességre kicsinyítődnek (az eredeti nem marad meg).' }),
        el('label', {}, ['Legnagyobb szélesség (px)', max]),
        cfg.resizeFormats.length ? null : el('p', { className: 'muted small', textContent: 'Figyelem: a szerveren nincs PHP GD kiterjesztés, ezért az átméretezés nem érhető el.' }),
        save,
      );
    }

    // Kis beviteli mező a gomb mellett (prompt() helyett).
    function promptInline(anchor, label, value, onOk) {
      const inp = el('input', { type: 'text', value, placeholder: label, className: 'inline-prompt' });
      const box = el('span', { className: 'inline-prompt-box' }, [inp]);
      anchor.after(box);
      inp.focus(); inp.select();
      let finished = false; // Enter után a blur is lefutna – csak egyszer zárjuk
      const done = (ok) => { if (finished) return; finished = true; box.remove(); if (ok && inp.value.trim()) onOk(inp.value.trim()); };
      inp.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); done(true); } if (e.key === 'Escape') done(false); });
      inp.addEventListener('blur', () => done(true));
    }

    load().catch((e) => toast(e.message, true));
    return { reload: load };
  }

  return { mount };
})();
