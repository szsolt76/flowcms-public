// Beúszó animációk: az elem akkor animál, amikor láthatóvá válik – betöltéskor a már
// látható elemek azonnal, a többi görgetéskor. Csökkentett mozgás beállításnál nincs animáció.
(() => {
  const html = document.documentElement;
  if (!html.classList.contains('fx-on')) return;
  html.classList.add('fx-ready');
  const items = document.querySelectorAll('.fx');
  const io = new IntersectionObserver((entries) => {
    for (const e of entries) if (e.isIntersecting) { e.target.classList.add('fx-in'); io.unobserve(e.target); }
  }, { threshold: 0.1, rootMargin: '0px 0px -5% 0px' });
  // Két képkocka várakozás: a böngésző előbb kirajzolja a kiinduló (rejtett) állapotot,
  // különben a betöltéskor látható elemeknél nem futna le az átmenet.
  requestAnimationFrame(() => requestAnimationFrame(() => items.forEach((el) => io.observe(el))));
})();

// Menük mobilgombja (JS nélkül a menü egyszerűen kinyitva látszik).
(() => {
  const btns = document.querySelectorAll('.fm-toggle');
  if (!btns.length) return;
  document.documentElement.classList.add('fm-js');
  const close = (nav) => { nav.classList.remove('is-open'); nav.querySelector('.fm-toggle').setAttribute('aria-expanded', 'false'); };
  btns.forEach((btn) => btn.addEventListener('click', () => {
    const nav = btn.closest('.fm');
    const open = !nav.classList.contains('is-open');
    nav.classList.toggle('is-open', open);
    btn.setAttribute('aria-expanded', String(open));
  }));
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    document.querySelectorAll('.fm.is-open').forEach((nav) => { close(nav); nav.querySelector('.fm-toggle').focus(); });
  });
  document.addEventListener('click', (e) => { document.querySelectorAll('.fm.is-open').forEach((nav) => { if (!nav.contains(e.target)) close(nav); }); });
})();

// Mega menü: a teljes szélességű panel a fejléc (vagy a lap) szélességéhez igazodik; érintőképernyőn az első
// koppintás kinyitja, a második követi a hivatkozást; Escape bezárja. JS nélkül a menü szélességében nyílik.
(() => {
  const items = document.querySelectorAll('.fm--h .fm-has-mega');
  if (!items.length) return;
  const place = () => {
    for (const li of items) {
      const panel = li.querySelector(':scope > .fm-mega');
      if (li.classList.contains('fm-mega-w-auto')) {
        // a kisebb doboz ne lógjon ki a képernyőből
        if (!panel) continue;
        const left = li.getBoundingClientRect().left, vw = document.documentElement.clientWidth;
        panel.style.setProperty('--mega-x', `${Math.round(Math.min(0, vw - 12 - (left + panel.offsetWidth)))}px`);
        continue;
      }
      const host = panel?.offsetParent;
      if (!host) continue;
      const frame = (li.closest('.site-part') || document.documentElement).getBoundingClientRect();
      const box = host.getBoundingClientRect();
      const width = li.closest('.site-part') ? frame.width : document.documentElement.clientWidth;
      panel.style.setProperty('--mega-x', `${Math.round(frame.left - box.left)}px`);
      panel.style.setProperty('--mega-w', `${Math.round(width)}px`);
    }
  };
  let queued = false;
  const later = () => { if (!queued) { queued = true; requestAnimationFrame(() => { queued = false; place(); }); } };
  window.addEventListener('resize', later, { passive: true });
  for (const li of items) li.addEventListener('pointerenter', place);
  place();
  const closeAll = (except) => items.forEach((li) => { if (li !== except) li.classList.remove('fm-state-open'); });
  for (const li of items) {
    const link = li.querySelector(':scope > .fm-link');
    link.setAttribute('aria-haspopup', 'true');
    link.setAttribute('aria-expanded', 'false');
    const sync = () => link.setAttribute('aria-expanded', String(li.matches(':hover, :focus-within, .fm-state-open')));
    li.addEventListener('pointerenter', () => { li.classList.remove('is-closed'); sync(); });
    li.addEventListener('pointerleave', () => { li.classList.remove('fm-state-open'); sync(); });
    li.addEventListener('focusin', sync);
    li.addEventListener('focusout', () => setTimeout(sync));
    link.addEventListener('click', (e) => {
      if (e.pointerType === 'mouse' || li.closest('.fm.is-open')) return; // egérrel / mobil menüben a link működik
      if (!li.classList.contains('fm-state-open') && matchMedia('(hover: none)').matches) {
        e.preventDefault(); place(); closeAll(li); li.classList.add('fm-state-open'); sync();
      }
    });
  }
  document.addEventListener('click', (e) => { if (!e.target.closest('.fm-has-mega')) closeAll(); });
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    const li = document.activeElement?.closest('.fm-has-mega') || [...items].find((x) => x.matches(':hover, .fm-state-open'));
    if (!li) return;
    li.classList.remove('fm-state-open');
    li.classList.add('is-closed'); // a :hover / :focus-within ellenére is bezárul, amíg az egér el nem hagyja
    li.querySelector(':scope > .fm-link').focus();
    li.addEventListener('pointerleave', () => li.classList.remove('is-closed'), { once: true });
    li.addEventListener('focusout', () => setTimeout(() => { if (!li.matches(':focus-within')) li.classList.remove('is-closed'); }), { once: true });
  });
})();

// Ragadós fejléc: görgetéskor .is-scrolled (összemegy, másik háttér, „csak görgetve” blokkok).
// Hiszterézis (40 px felett be, 8 px alatt ki), hogy a fejléc méretváltozása ne okozzon villogást.
(() => {
  const header = document.querySelector('.site-header.part-sticky:not(.flow-part-edit)');
  if (!header) return;
  let on = false, queued = false;
  const update = () => {
    queued = false;
    const y = window.scrollY;
    const next = on ? y > 8 : y > 40;
    if (next === on) return;
    on = next;
    header.classList.toggle('is-scrolled', on);
    if (on) header.classList.add('was-scrolled');
  };
  window.addEventListener('scroll', () => { if (!queued) { queued = true; requestAnimationFrame(update); } }, { passive: true });
  update();
})();

// Csúszka (Lista blokk): lapozó gombok; görgetéssel / húzással is lapozható (scroll-snap).
window.FlowSliders = (root = document) => {
  for (const s of root.querySelectorAll('[data-cl-slider]')) {
    if (s.dataset.ready) continue;
    s.dataset.ready = '1';
    const track = s.querySelector('.cl-track'), prev = s.querySelector('.cl-prev'), next = s.querySelector('.cl-next');
    const step = () => { const it = track.querySelector('.cl-item'); return it ? it.getBoundingClientRect().width + parseFloat(getComputedStyle(track).columnGap || '0') : track.clientWidth; };
    const sync = () => {
      prev.disabled = track.scrollLeft <= 8;
      next.disabled = track.scrollLeft + track.clientWidth >= track.scrollWidth - 8;
    };
    prev.addEventListener('click', () => track.scrollBy({ left: -step(), behavior: 'smooth' }));
    next.addEventListener('click', () => track.scrollBy({ left: step(), behavior: 'smooth' }));
    track.addEventListener('scroll', () => requestAnimationFrame(sync), { passive: true });
    window.addEventListener('resize', sync);
    sync();
  }
};
window.FlowSliders();

// Forduló doboz: kattintásra / érintésre (és Enter / szóköz billentyűre) megfordul.
// Egérrel „rámutatásra” típusnál a CSS :hover fordít; érintőképernyőn ott is a koppintás.
(() => {
  const canHover = window.matchMedia('(hover: hover)').matches;
  const toggle = (box) => box.classList.toggle('is-flipped');
  document.addEventListener('click', (ev) => {
    const box = ev.target.closest?.('.b-flip');
    if (!box || box.closest('.flow-block') || ev.target.closest('a')) return;
    if (box.classList.contains('b-flip--click') || !canHover) toggle(box);
  });
  document.addEventListener('keydown', (ev) => {
    const box = ev.target.classList?.contains('b-flip') ? ev.target : null;
    if (box && !box.closest('.flow-block') && (ev.key === 'Enter' || ev.key === ' ')) { ev.preventDefault(); toggle(box); }
  });
})();

// Látogatásmérés (süti nélkül) és a Látogatószámláló elemek kitöltése.
// Beágyazott keretben (pl. az admin előnézetében) nem számolunk, csak lekérdezünk.
window.FlowCounters = {
  format: (n) => Number(n || 0).toLocaleString('hu-HU'),
  fill(box, values) {
    const anim = box.dataset.anim === '1' && !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const digits = +box.dataset.digits || 6;
    box.querySelectorAll('[data-metric]').forEach((item) => {
      const num = item.querySelector('.b-counter-num');
      const target = Number(values[item.dataset.metric] || 0);
      const draw = (v) => {
        if (box.classList.contains('b-counter--digits')) {
          const s = String(Math.round(v)).padStart(digits, '0');
          num.replaceChildren(...[...s].map((ch) => Object.assign(document.createElement('span'), { className: 'b-digit', textContent: ch })));
          num.setAttribute('aria-label', String(Math.round(v)));
        } else num.textContent = window.FlowCounters.format(Math.round(v));
      };
      if (!anim || target < 2) { draw(target); return; }
      const t0 = performance.now(), dur = 1200;
      const step = (t) => { const k = Math.min(1, (t - t0) / dur); draw(target * (1 - Math.pow(1 - k, 3))); if (k < 1) requestAnimationFrame(step); };
      requestAnimationFrame(step);
    });
  },
};
(() => {
  if (document.querySelector('.flow-block') || !window.fetch) return; // szerkesztő-vászon
  const boxes = document.querySelectorAll('[data-counter]');
  const inFrame = window.top !== window.self;
  if (inFrame && !boxes.length) return;
  // ha a süti-kezelés úgy van beállítva, a mérés csak „Statisztika” hozzájárulással fut
  let needConsent = false;
  try { needConsent = !!JSON.parse(document.getElementById('flow-consent')?.textContent || '{}').statsNeedConsent; } catch { /* nincs */ }
  const allowed = () => !needConsent || !!window.FlowConsent?.has('statistics');
  const send = (count) => fetch('/_stat', {
    method: 'POST', keepalive: true, credentials: 'omit', headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ p: location.pathname, r: document.referrer, c: boxes.length ? 1 : 0, n: inFrame || !count ? 1 : 0 }),
  }).then((r) => r.json()).then((v) => { if (v && v.ok) boxes.forEach((b) => window.FlowCounters.fill(b, v)); }).catch(() => {});
  const start = () => {
    if (allowed()) { send(true); return; }
    if (boxes.length) send(false);
    document.addEventListener('flowconsent', (ev) => { if (ev.detail.categories.includes('statistics')) send(true); }, { once: true });
  };
  // előtöltött (még nem látott) oldalnál csak megjelenéskor számolunk
  if (document.visibilityState === 'prerender' || document.prerendering) {
    document.addEventListener('prerenderingchange', start, { once: true });
  } else start();
})();

// Számláló elem: felpörgő számok (láthatóvá váláskor) és visszaszámláló.
window.FlowNumbers = {
  fmt(v, dec, group) {
    return Number(v).toLocaleString('hu-HU', { minimumFractionDigits: dec, maximumFractionDigits: dec, useGrouping: group });
  },
  init(box, opts = {}) {
    if (box.dataset.numberReady) return;
    box.dataset.numberReady = '1';
    if (box.dataset.number === 'countdown') { this.countdown(box, opts); return; }
    const dec = +box.dataset.dec || 0, group = box.dataset.group === '1', dur = +box.dataset.dur || 2000;
    const items = [...box.querySelectorAll('[data-to]')];
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const draw = (k) => items.forEach((it) => { it.querySelector('.b-num-n').textContent = this.fmt(+it.dataset.to * k, dec, group); });
    if (opts.instant || reduce || !('IntersectionObserver' in window)) { draw(1); return; }
    draw(0);
    const run = () => {
      const t0 = performance.now();
      const step = (t) => { const k = Math.min(1, (t - t0) / dur); draw(1 - Math.pow(1 - k, 3)); if (k < 1) requestAnimationFrame(step); };
      requestAnimationFrame(step);
    };
    const io = new IntersectionObserver((es) => { if (es.some((e) => e.isIntersecting)) { io.disconnect(); run(); } }, { threshold: 0.3 });
    io.observe(box);
  },
  countdown(box) {
    const target = (+box.dataset.target || 0) * 1000;
    const units = [...box.querySelectorAll('[data-unit]')];
    const done = box.querySelector('.b-num-done');
    const order = ['days', 'hours', 'mins', 'secs'];
    const size = { days: 86400, hours: 3600, mins: 60, secs: 1 };
    let timer = 0;
    const tick = () => {
      let left = Math.max(0, Math.floor((target - Date.now()) / 1000));
      const finished = left === 0;
      // a legnagyobb megjelenített egység a kimaradó nagyobbakat is tartalmazza (pl. csak órák: 50 óra)
      order.forEach((u) => {
        const el = units.find((x) => x.dataset.unit === u);
        if (!el) return;
        const v = Math.floor(left / size[u]);
        left -= v * size[u];
        el.querySelector('.b-num-n').textContent = String(v).padStart(2, '0');
      });
      if (finished) {
        clearInterval(timer);
        if (box.dataset.done === 'hide') box.hidden = true;
        else if (box.dataset.done === 'text' && done && done.textContent.trim()) {
          units.forEach((u) => { u.hidden = true; });
          done.hidden = false;
        }
      }
    };
    tick();
    if (target > Date.now()) timer = setInterval(tick, 1000);
  },
};
(() => {
  if (document.querySelector('.flow-block')) return; // a szerkesztő maga hívja
  document.querySelectorAll('[data-number]').forEach((b) => window.FlowNumbers.init(b));
})();

// Animált szöveg: váltakozó szavak gépeléssel vagy átúszással. Csökkentett mozgásnál az első szó marad.
window.FlowFancy = {
  init(box) {
    if (box._fancy) box._fancy.stop();
    let words = [];
    try { words = JSON.parse(box.dataset.words || '[]'); } catch { words = []; }
    const w = box.querySelector('.b-fancy-w');
    if (!w || words.length < 1) return;
    const effect = box.dataset.fancy, pause = +box.dataset.pause || 2200, speed = +box.dataset.speed || 70, loop = box.dataset.loop !== '0';
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let i = 0, timer = 0, stopped = false;
    const later = (fn, ms) => { timer = setTimeout(() => { if (!stopped && box.isConnected) fn(); }, ms); };
    box._fancy = { stop() { stopped = true; clearTimeout(timer); } };
    w.textContent = words[0];
    if (reduce || words.length < 2 && effect !== 'typing') return;
    const next = () => {
      if (i + 1 >= words.length && !loop) return false;
      i = (i + 1) % words.length;
      return true;
    };
    if (effect === 'typing') {
      const type = (txt, n) => {
        w.textContent = txt.slice(0, n);
        if (n < txt.length) later(() => type(txt, n + 1), speed);
        else if (words.length > 1 && (loop || i + 1 < words.length)) later(() => erase(txt, txt.length), pause);
      };
      const erase = (txt, n) => {
        w.textContent = txt.slice(0, n);
        if (n > 0) later(() => erase(txt, n - 1), Math.max(15, speed / 2));
        else { next(); later(() => type(words[i], 1), speed * 3); }
      };
      w.textContent = '';
      later(() => type(words[0], 1), 400);
      return;
    }
    const swap = () => {
      if (!next()) return;
      w.classList.add('is-out');
      later(() => {
        w.classList.add('no-anim');
        w.classList.remove('is-out');
        w.classList.add('is-in');
        w.textContent = words[i];
        void w.offsetWidth; // újrarajzolás, hogy a belépő animáció induljon
        w.classList.remove('no-anim', 'is-in');
        later(swap, pause);
      }, 450);
    };
    later(swap, pause);
  },
};
(() => {
  if (document.querySelector('.flow-block')) return; // a szerkesztő maga hívja
  document.querySelectorAll('[data-fancy]').forEach((b) => window.FlowFancy.init(b));
})();

// Űrlapok: beküldés JSON-ként (oldalújratöltés nélkül), hibák a mezők alatt, siker üzenet vagy átirányítás.
(() => {
  if (document.querySelector('.flow-block')) return; // a szerkesztőben nem küldünk
  const forms = document.querySelectorAll('form[data-flow-form]');
  if (!forms.length) return;
  const started = Date.now();
  forms.forEach((form) => {
    const msg = form.querySelector('.b-form-msg');
    const btn = form.querySelector('.b-form-submit');
    const show = (text, ok) => { msg.hidden = false; msg.textContent = text; msg.classList.toggle('is-ok', ok); msg.classList.toggle('is-error', !ok); };
    const clear = () => {
      form.querySelectorAll('.b-ff.has-error').forEach((f) => f.classList.remove('has-error'));
      form.querySelectorAll('.b-ff-err').forEach((e) => { e.textContent = ''; });
      form.querySelectorAll('[aria-invalid]').forEach((i) => i.removeAttribute('aria-invalid'));
    };
    form.addEventListener('submit', async (ev) => {
      ev.preventDefault();
      if (form.classList.contains('is-sending')) return;
      clear(); msg.hidden = true;
      const data = {};
      for (const el of form.elements) {
        if (!el.name || el.name === '_hp' || el.disabled) continue;
        if (el.type === 'checkbox' && form.querySelectorAll(`input[type=checkbox][name="${CSS.escape(el.name)}"]`).length > 1) {
          (data[el.name] ||= []); if (el.checked) data[el.name].push(el.value);
        } else if (el.type === 'checkbox' || el.type === 'radio') {
          if (el.checked) data[el.name] = el.value; else if (!(el.name in data)) data[el.name] = '';
        } else data[el.name] = el.value;
      }
      form.classList.add('is-sending'); btn.disabled = true;
      try {
        const res = await fetch(form.action, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: JSON.stringify({ data, hp: form.elements._hp?.value || '', t: Date.now() - started, page: location.pathname }) });
        const j = await res.json().catch(() => ({ ok: false, error: 'Váratlan hiba történt. Próbáld újra később.' }));
        if (j.ok) {
          if (j.redirect) { location.href = j.redirect; return; }
          form.reset();
          form.classList.add('is-sent');
          show(j.message, true);
          msg.focus?.();
        } else {
          let first = null;
          for (const [k, text] of Object.entries(j.errors || {})) {
            const f = form.querySelector(`.b-ff[data-field="${CSS.escape(k)}"]`);
            if (!f) continue;
            f.classList.add('has-error');
            f.querySelector('.b-ff-err').textContent = text;
            const input = f.querySelector('input, select, textarea');
            input?.setAttribute('aria-invalid', 'true');
            first ||= input;
          }
          show(j.error || 'Nem sikerült elküldeni.', false);
          first?.focus();
        }
      } catch {
        show('Nincs kapcsolat a szerverrel. Próbáld újra.', false);
      } finally {
        form.classList.remove('is-sending'); btn.disabled = false;
      }
    });
  });
})();

// Fiók: Belépés / Regisztráció / Elfelejtett jelszó / Új jelszó elemek, és a belépett állapot (/_account/me).
(() => {
  if (document.querySelector('.flow-block')) return; // a szerkesztőben nem
  const boxes = document.querySelectorAll('[data-flow-login]');
  const forms = document.querySelectorAll('form[data-flow-account]');
  if (!boxes.length && !forms.length) return;
  const started = Date.now();
  const post = async (url, body) => {
    const res = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(body) });
    return res.json().catch(() => ({ ok: false, error: 'Váratlan hiba történt. Próbáld újra később.' }));
  };
  const loggedIn = (box, user) => {
    box.querySelectorAll('form[data-flow-account]').forEach((f) => { f.hidden = true; });
    const panel = box.querySelector('.b-acc-in');
    if (!panel) return;
    panel.hidden = false;
    panel.querySelector('[data-acc-name]').textContent = user.name;
    const adm = panel.querySelector('[data-acc-admin]');
    if (adm && user.admin) { adm.href = user.admin; adm.hidden = false; }
  };
  const loggedOut = (box) => {
    box.querySelectorAll('.b-acc-in').forEach((p) => { p.hidden = true; });
    box.querySelectorAll('form[data-flow-account]').forEach((f) => { f.hidden = f.dataset.flowAccount === 'forgot'; });
  };

  if (boxes.length) {
    fetch('/_account/me', { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' })
      .then((r) => r.json()).then((j) => { if (j.user) boxes.forEach((b) => loggedIn(b, j.user)); }).catch(() => {});
  }
  document.addEventListener('click', async (ev) => {
    const sw = ev.target.closest('[data-acc-show]');
    if (sw) {
      ev.preventDefault();
      const box = sw.closest('[data-flow-login]');
      box.querySelectorAll('form[data-flow-account]').forEach((f) => { f.hidden = f.dataset.flowAccount !== sw.dataset.accShow; });
      box.querySelector(`form[data-flow-account="${sw.dataset.accShow}"] input:not([type=hidden])`)?.focus();
      return;
    }
    const out = ev.target.closest('[data-acc-logout]');
    if (out) {
      out.disabled = true;
      await post('/_account/logout', {}).catch(() => {});
      out.disabled = false;
      boxes.forEach(loggedOut);
    }
  });

  forms.forEach((form) => {
    const kind = form.dataset.flowAccount;
    const msg = form.querySelector('.b-form-msg');
    const btn = form.querySelector('.b-form-submit');
    const show = (text, ok) => { msg.hidden = false; msg.textContent = text; msg.classList.toggle('is-ok', ok); msg.classList.toggle('is-error', !ok); };
    form.addEventListener('submit', async (ev) => {
      ev.preventDefault();
      if (form.classList.contains('is-sending')) return;
      form.querySelectorAll('.b-ff.has-error').forEach((f) => f.classList.remove('has-error'));
      form.querySelectorAll('.b-ff-err').forEach((e) => { e.textContent = ''; });
      form.querySelectorAll('[aria-invalid]').forEach((i) => i.removeAttribute('aria-invalid'));
      msg.hidden = true;
      const data = { t: Date.now() - started };
      for (const el of form.elements) {
        if (!el.name || el.disabled) continue;
        data[el.name] = el.type === 'checkbox' ? el.checked : el.value;
      }
      const box = form.closest('[data-flow-login]');
      if (kind === 'login' && box?.dataset.redirect) data.redirect = box.dataset.redirect;
      form.classList.add('is-sending'); btn.disabled = true;
      try {
        const j = await post(form.action, data);
        if (j.ok) {
          if (kind === 'login') {
            show(j.message, true);
            if (j.redirect && j.redirect !== location.pathname) { location.href = j.redirect; return; }
            boxes.forEach((b) => loggedIn(b, j.user));
            return;
          }
          form.reset();
          show(j.message, true);
          if (kind === 'register' || kind === 'reset') {
            form.classList.add('is-sent');
            form.querySelectorAll('.b-form-grid, .b-form-actions').forEach((n) => { n.hidden = true; });
            if (kind === 'reset') msg.insertAdjacentHTML('afterend', '<p class="b-acc-alt"><a class="b-button b-button--primary" href="/">Tovább</a></p>');
          }
        } else {
          let first = null;
          for (const [k, text] of Object.entries(j.errors || {})) {
            const f = form.querySelector(`.b-ff[data-field="${CSS.escape(k)}"]`);
            if (!f) continue;
            f.classList.add('has-error');
            f.querySelector('.b-ff-err').textContent = text;
            const input = f.querySelector('input, select, textarea');
            input?.setAttribute('aria-invalid', 'true');
            first ||= input;
          }
          show(j.error || 'Nem sikerült.', false);
          first?.focus();
        }
      } catch {
        show('Nincs kapcsolat a szerverrel. Próbáld újra.', false);
      } finally {
        form.classList.remove('is-sending'); btn.disabled = false;
      }
    });
  });
})();

// Fülek (billentyűzettel is: ←/→, Home/End) és a folyamatjelzők animációja, amikor láthatóvá válnak.
window.FlowTabs = (root = document) => {
  root.querySelectorAll('[data-tabs]').forEach((box) => {
    if (box.dataset.tabsReady) return;
    box.dataset.tabsReady = '1';
    const tabs = [...box.querySelectorAll(':scope > .b-tab-list > .b-tab')];
    const select = (t, focus) => {
      tabs.forEach((x) => {
        const on = x === t;
        x.classList.toggle('is-active', on);
        x.setAttribute('aria-selected', on ? 'true' : 'false');
        x.tabIndex = on ? 0 : -1;
        const p = box.querySelector('#' + CSS.escape(x.getAttribute('aria-controls')));
        if (p) p.hidden = !on;
      });
      if (focus) t.focus();
    };
    tabs.forEach((t, i) => {
      t.addEventListener('click', () => select(t, false));
      t.addEventListener('keydown', (ev) => {
        const vertical = box.classList.contains('b-tabs--vertical');
        const next = { ArrowRight: 1, ArrowLeft: -1, ArrowDown: vertical ? 1 : 0, ArrowUp: vertical ? -1 : 0 }[ev.key];
        if (next) { ev.preventDefault(); select(tabs[(i + next + tabs.length) % tabs.length], true); }
        else if (ev.key === 'Home') { ev.preventDefault(); select(tabs[0], true); }
        else if (ev.key === 'End') { ev.preventDefault(); select(tabs[tabs.length - 1], true); }
      });
    });
  });
  const bars = root.querySelectorAll('[data-progress].is-animated:not(.is-in)');
  if (!bars.length) return;
  if (!('IntersectionObserver' in window) || matchMedia('(prefers-reduced-motion: reduce)').matches) { bars.forEach((b) => b.classList.add('is-in')); return; }
  const io = new IntersectionObserver((es) => es.forEach((e) => { if (e.isIntersecting) { e.target.classList.add('is-in'); io.unobserve(e.target); } }), { threshold: 0.3 });
  bars.forEach((b) => io.observe(b));
};
window.FlowTabs();

// Vélemény-csúszka (előre/hátra gombok) és interaktív kör (rámutatás/kattintás, billentyűzet, magától lépkedés).
window.FlowShowcase = (root = document) => {
  root.querySelectorAll('[data-testi]').forEach((box) => {
    if (box.dataset.testiReady) return;
    box.dataset.testiReady = '1';
    const track = box.querySelector('.b-testi-track');
    const prev = box.querySelector('.b-testi-prev');
    const next = box.querySelector('.b-testi-next');
    if (!track || !prev || !next) return;
    const step = () => (track.firstElementChild?.getBoundingClientRect().width || track.clientWidth) + 24;
    const sync = () => {
      prev.disabled = track.scrollLeft <= 8;
      next.disabled = track.scrollLeft + track.clientWidth >= track.scrollWidth - 8;
    };
    prev.addEventListener('click', () => track.scrollBy({ left: -step() }));
    next.addEventListener('click', () => track.scrollBy({ left: step() }));
    track.addEventListener('scroll', sync, { passive: true });
    addEventListener('resize', sync);
    sync();
  });
  root.querySelectorAll('[data-circle]').forEach((box) => {
    if (box.dataset.circleReady) return;
    box.dataset.circleReady = '1';
    const btns = [...box.querySelectorAll('.b-circle-btn')];
    let cur = Math.max(0, btns.findIndex((b) => b.classList.contains('is-active')));
    const select = (i) => {
      cur = i;
      btns.forEach((b, j) => {
        const on = j === i;
        b.classList.toggle('is-active', on);
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
        const p = box.querySelector('#' + CSS.escape(b.getAttribute('aria-controls')));
        if (p) p.hidden = !on;
      });
    };
    let timer = 0;
    const stop = () => { clearInterval(timer); timer = 0; };
    btns.forEach((b, i) => {
      b.addEventListener('click', () => { stop(); select(i); });
      b.addEventListener('focus', () => { stop(); select(i); });
      if (box.dataset.circle === 'hover') b.addEventListener('mouseenter', () => { stop(); select(i); });
      b.addEventListener('keydown', (ev) => {
        const d = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[ev.key];
        if (d) { ev.preventDefault(); btns[(i + d + btns.length) % btns.length].focus(); }
      });
    });
    if ('autoplay' in box.dataset && btns.length > 1 && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
      timer = setInterval(() => { if (!box.isConnected) return stop(); if (!box.matches(':hover')) select((cur + 1) % btns.length); }, 3500);
    }
  });
};
window.FlowShowcase();

// Szűrhető galéria (+ saját nagyító), képharmonika, hírszalag.
window.FlowGallery = (root = document) => {
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
  root.querySelectorAll('[data-gallery]').forEach((box) => {
    if (box.dataset.galReady) return;
    box.dataset.galReady = '1';
    const items = [...box.querySelectorAll('.b-gal-item')];
    const bar = box.querySelector('.b-gal-filters');
    const empty = box.querySelector('.b-gal-empty');
    if (bar) {
      bar.hidden = false;
      bar.addEventListener('click', (ev) => {
        const btn = ev.target.closest('.b-gal-f');
        if (!btn) return;
        const f = btn.dataset.filter;
        bar.querySelectorAll('.b-gal-f').forEach((b) => { const on = b === btn; b.classList.toggle('is-active', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); });
        let shown = 0;
        items.forEach((it) => {
          const ok = f === '*' || (it.dataset.tags || '').split(' ').includes(f);
          it.hidden = !ok;
          if (ok) { shown++; if (!reduce) { it.classList.remove('is-in'); void it.offsetWidth; it.classList.add('is-in'); } }
        });
        if (empty) empty.hidden = shown > 0;
      });
    }
    if (!('galLightbox' in box.dataset)) return;
    let lb = null, cur = 0, last = null;
    const visible = () => items.filter((it) => !it.hidden).map((it) => it.querySelector('[data-gal-open]')).filter(Boolean);
    const show = (i) => {
      const list = visible();
      if (!list.length) return;
      cur = (i + list.length) % list.length;
      const a = list[cur];
      const img = lb.querySelector('.b-lb-img');
      img.src = a.getAttribute('href');
      img.alt = a.querySelector('img')?.alt || '';
      const cap = a.querySelector('.b-gal-cap');
      lb.querySelector('.b-lb-cap').textContent = cap ? [...cap.children].map((c) => c.textContent).join(' – ') : '';
      lb.querySelector('.b-lb-count').textContent = `${cur + 1} / ${list.length}`;
    };
    const close = () => { lb.hidden = true; document.documentElement.classList.remove('b-lb-lock'); last?.focus(); };
    const build = () => {
      const D = box.ownerDocument;
      lb = D.createElement('div');
      lb.className = 'b-lightbox';
      lb.setAttribute('role', 'dialog'); lb.setAttribute('aria-modal', 'true'); lb.setAttribute('aria-label', 'Képnézegető');
      lb.innerHTML = '<button type="button" class="b-lb-close" aria-label="Bezárás">×</button><button type="button" class="b-lb-prev" aria-label="Előző kép">‹</button>'
        + '<figure class="b-lb-fig"><img class="b-lb-img" alt=""><figcaption><span class="b-lb-cap"></span><span class="b-lb-count"></span></figcaption></figure>'
        + '<button type="button" class="b-lb-next" aria-label="Következő kép">›</button>';
      lb.hidden = true;
      D.body.append(lb);
      lb.querySelector('.b-lb-close').addEventListener('click', close);
      lb.querySelector('.b-lb-prev').addEventListener('click', () => show(cur - 1));
      lb.querySelector('.b-lb-next').addEventListener('click', () => show(cur + 1));
      lb.addEventListener('click', (ev) => { if (ev.target === lb) close(); });
      lb.addEventListener('keydown', (ev) => {
        if (ev.key === 'Escape') close();
        else if (ev.key === 'ArrowLeft') show(cur - 1);
        else if (ev.key === 'ArrowRight') show(cur + 1);
        else if (ev.key === 'Tab') { // a fókusz a nézegetőben marad
          const f = [...lb.querySelectorAll('button')]; const i = f.indexOf(document.activeElement);
          ev.preventDefault(); f[(i + (ev.shiftKey ? -1 : 1) + f.length) % f.length].focus();
        }
      });
      let x0 = null;
      lb.addEventListener('touchstart', (ev) => { x0 = ev.touches[0].clientX; }, { passive: true });
      lb.addEventListener('touchend', (ev) => { if (x0 === null) return; const dx = ev.changedTouches[0].clientX - x0; if (Math.abs(dx) > 50) show(cur + (dx < 0 ? 1 : -1)); x0 = null; });
    };
    box.addEventListener('click', (ev) => {
      const a = ev.target.closest('[data-gal-open]');
      if (!a || ev.ctrlKey || ev.metaKey || ev.shiftKey) return;
      ev.preventDefault();
      if (!lb) build();
      last = a;
      lb.hidden = false;
      document.documentElement.classList.add('b-lb-lock');
      show(visible().indexOf(a));
      lb.querySelector('.b-lb-close').focus();
    });
  });

  root.querySelectorAll('[data-imgacc]').forEach((box) => {
    if (box.dataset.iaReady) return;
    box.dataset.iaReady = '1';
    const panels = [...box.querySelectorAll('.b-ia-panel')];
    const open = (p) => panels.forEach((x) => { const on = x === p; x.classList.toggle('is-active', on); x.setAttribute('aria-expanded', on ? 'true' : 'false'); });
    panels.forEach((p) => {
      if (box.dataset.imgacc === 'hover') p.addEventListener('mouseenter', () => open(p));
      p.addEventListener('focus', () => open(p));
      p.addEventListener('click', () => open(p));
      p.addEventListener('keydown', (ev) => { if (ev.target === p && (ev.key === 'Enter' || ev.key === ' ')) { ev.preventDefault(); open(p); } });
    });
  });

  root.querySelectorAll('[data-ticker]').forEach((box) => {
    if (box.dataset.tkReady) return;
    box.dataset.tkReady = '1';
    if (box.dataset.ticker === 'scroll') {
      const move = box.querySelector('.b-tk-move');
      const list = box.querySelector('.b-tk-list');
      if (!move || !list) return;
      const pps = box.classList.contains('b-tk-s-slow') ? 40 : box.classList.contains('b-tk-s-fast') ? 120 : 70; // képpont / mp
      const fit = () => move.style.setProperty('--tk-dur', `${Math.max(6, list.scrollWidth / pps).toFixed(1)}s`);
      fit();
      addEventListener('resize', fit);
      return;
    }
    const items = [...box.querySelectorAll('.b-tk-item')];
    if (!items.length) return;
    let cur = 0, timer = 0;
    const show = (i) => {
      cur = (i + items.length) % items.length;
      items.forEach((it, j) => it.classList.toggle('is-on', j === cur));
    };
    const ms = box.classList.contains('b-tk-s-slow') ? 6000 : box.classList.contains('b-tk-s-fast') ? 2500 : 4000;
    const start = () => { clearInterval(timer); if (!reduce && items.length > 1) timer = setInterval(() => { if (!box.isConnected) return clearInterval(timer); show(cur + 1); }, ms); };
    box.querySelector('.b-tk-prev')?.addEventListener('click', () => { show(cur - 1); start(); });
    box.querySelector('.b-tk-next')?.addEventListener('click', () => { show(cur + 1); start(); });
    box.addEventListener('mouseenter', () => clearInterval(timer));
    box.addEventListener('mouseleave', start);
    box.addEventListener('focusin', () => clearInterval(timer));
    box.classList.add('is-js');
    show(0);
    start();
  });
};
window.FlowGallery();

// Eseménynaptár: hónapok lapozása (/_events), esemény részletei felugró ablakban, mobilon napi lista.
window.FlowCalendar = (root = document) => {
  const hu = (document.documentElement.lang || 'hu').startsWith('hu');
  const T = hu ? { close: 'Bezárás', more: 'Részletek', ics: 'Naptárba (.ics)', gcal: 'Google Naptár', none: 'Erre a napra nincs esemény.', err: 'Nem sikerült betölteni.' }
    : { close: 'Close', more: 'Details', ics: 'Add to calendar (.ics)', gcal: 'Google Calendar', none: 'No events on this day.', err: 'Could not load.' };
  const el = (tag, props = {}, kids = []) => { const n = Object.assign(document.createElement(tag), props); for (const k of [].concat(kids)) if (k != null && k !== '') n.append(k); return n; };
  const pad = (n) => String(n).padStart(2, '0');
  const today = new Date();
  const todayKey = `${today.getFullYear()}-${pad(today.getMonth() + 1)}-${pad(today.getDate())}`;
  for (const cal of root.querySelectorAll('[data-cal]')) {
    if (cal.dataset.ready) continue;
    cal.dataset.ready = '1';
    const cfg = JSON.parse(cal.dataset.cal || '{}');
    let data = [];
    const paint = () => {
      data = JSON.parse(cal.querySelector('.b-cal-data')?.textContent || '[]');
      for (const n of cal.querySelectorAll('[data-c]')) n.style.setProperty('--ev', n.dataset.c);
      for (const d of cal.querySelectorAll('.b-cal-day')) d.classList.toggle('is-today', d.dataset.date === todayKey);
      cal.querySelector('.b-cal-prev').addEventListener('click', () => go(-1));
      cal.querySelector('.b-cal-next').addEventListener('click', () => go(1));
      cal.querySelector('.b-cal-today').addEventListener('click', () => load(todayKey.slice(0, 7)));
    };
    const month = () => cal.querySelector('.b-cal-grid').dataset.month;
    const go = (d) => { const [y, m] = month().split('-').map(Number); const t = new Date(y, m - 1 + d, 1); load(`${t.getFullYear()}-${pad(t.getMonth() + 1)}`); };
    const load = async (ym) => {
      if (ym === month()) return;
      cal.classList.add('is-loading');
      try {
        const q = new URLSearchParams({ m: ym, cat: cfg.cat || '', ws: cfg.ws || 'mon', lang: cfg.lang || '', add: cfg.add ? '1' : '' });
        const res = await fetch('/_events?' + q, { headers: { Accept: 'application/json' } });
        const j = await res.json();
        if (!res.ok || !j.html) throw new Error();
        const doc = new DOMParser().parseFromString(`<div>${j.html}</div>`, 'text/html'); // nem futtat scriptet
        cal.replaceChildren(...[...doc.body.firstChild.childNodes].map((n) => document.importNode(n, true)));
        paint();
      } catch {
        cal.querySelector('.b-cal-label').textContent = T.err;
      } finally { cal.classList.remove('is-loading'); }
    };
    // részletek
    let pop = null;
    const closePop = () => { if (!pop) return; const back = pop.back; pop.remove(); pop = null; back?.focus(); };
    const open = (i, btn) => {
      const ev = data[i];
      if (!ev) return;
      closePop();
      const desc = el('div', { className: 'b-cal-pop-desc' });
      if (ev.desc) desc.append(...[...new DOMParser().parseFromString(`<div>${ev.desc}</div>`, 'text/html').body.firstChild.childNodes].map((n) => document.importNode(n, true)));
      const links = el('p', { className: 'b-cal-add' });
      if (ev.url) links.append(el('a', { href: ev.url, className: 'b-cal-more', textContent: T.more + ' →' }));
      if (ev.ics) links.append(el('a', { href: ev.ics, textContent: T.ics, download: '' }));
      if (ev.google) links.append(el('a', { href: ev.google, target: '_blank', rel: 'noopener', textContent: T.gcal + ' ↗' }));
      const x = el('button', { type: 'button', className: 'b-cal-x', textContent: '✕', ariaLabel: T.close });
      pop = el('div', { className: 'b-cal-pop', role: 'dialog', ariaModal: 'true', ariaLabel: ev.title }, [el('div', { className: 'b-cal-pop-box' }, [x,
        ev.image ? el('img', { className: 'b-cal-pop-img', src: ev.image, alt: '' }) : null,
        ev.category ? el('p', { className: 'b-cal-cat', textContent: ev.category }) : null,
        el('h3', { textContent: ev.title }), el('p', { className: 'b-cal-when', textContent: ev.when }),
        cfg.loc !== false && ev.location ? el('p', { className: 'b-cal-loc', textContent: '📍 ' + ev.location }) : null,
        ev.desc ? desc : null, links.children.length ? links : null])]);
      if (ev.color) pop.style.setProperty('--ev', ev.color);
      pop.back = btn;
      x.addEventListener('click', closePop);
      pop.addEventListener('click', (e) => { if (e.target === pop) closePop(); });
      pop.addEventListener('keydown', (e) => { if (e.key === 'Escape') closePop(); });
      cal.append(pop);
      x.focus();
    };
    cal.addEventListener('click', (e) => {
      const b = e.target.closest('.b-cal-ev');
      if (b) { open(Number(b.dataset.ev), b); return; }
      // keskeny képernyőn a nap kiválasztása alatta mutatja az aznapi eseményeket
      const day = e.target.closest('.b-cal-day');
      if (!day || !matchMedia('(max-width: 640px)').matches) return;
      for (const d of cal.querySelectorAll('.b-cal-day.is-sel')) d.classList.remove('is-sel');
      day.classList.add('is-sel');
      const view = cal.querySelector('.b-cal-dayview');
      const evs = [...day.querySelectorAll('.b-cal-ev')];
      view.replaceChildren(evs.length ? el('ul', {}, evs.map((b) => { const c = b.cloneNode(true); c.classList.add('is-full'); return el('li', {}, c); })) : el('p', { className: 'b-cal-empty', textContent: T.none }));
      view.hidden = false;
    });
    paint();
    // a statikus gyorsítótárból jött oldal hónapja elavult lehet
    if (month() !== todayKey.slice(0, 7) && !root.querySelector('.flow-part-edit')) load(todayKey.slice(0, 7));
  }
  for (const n of root.querySelectorAll('.b-cal [data-c]')) n.style.setProperty('--ev', n.dataset.c);
};
window.FlowCalendar();

// Kulcs nélküli Facebook feed: a Facebook oldal-beépülője csak hozzájárulás (marketing sütik) vagy kattintás után töltődik be.
// Ha a webhelyen nincs sütikezelés bekapcsolva, azonnal betöltődik.
window.FlowFbEmbed = (root = document) => {
  const load = (box) => {
    if (box.dataset.fbeOn) return;
    box.dataset.fbeOn = '1';
    const max = Number(box.dataset.fbeW) || 500;
    const w = Math.max(180, Math.min(max, Math.floor(box.clientWidth || max)));
    const u = new URL(box.dataset.fbe);
    if (u.origin !== 'https://www.facebook.com') return;
    u.searchParams.set('width', String(w));
    const f = document.createElement('iframe');
    f.src = u.toString();
    f.width = String(w);
    f.height = u.searchParams.get('height') || '600';
    f.title = 'Facebook';
    f.loading = 'lazy';
    f.setAttribute('scrolling', 'no');
    f.setAttribute('allow', 'encrypted-media; clipboard-write; picture-in-picture; web-share');
    f.setAttribute('allowfullscreen', '');
    box.replaceChildren(f);
    box.classList.add('is-on');
  };
  const boxes = [...root.querySelectorAll('.b-fbe[data-fbe]')];
  if (root.matches?.('.b-fbe[data-fbe]')) boxes.push(root);
  // A szerkesztő vásznán (iframe) nem töltődik be magától, hogy az elem kijelölhető maradjon
  const allowed = () => window.self === window.top && (!document.getElementById('flow-consent') || !!window.FlowConsent?.has('marketing'));
  for (const box of boxes) {
    if (box.dataset.fbeInit) continue;
    box.dataset.fbeInit = '1';
    box.querySelector('.b-fbe-load')?.addEventListener('click', () => load(box));
  }
  const auto = () => { if (allowed()) document.querySelectorAll('.b-fbe[data-fbe]').forEach(load); };
  auto();
  if (!window.FlowFbEmbed.bound) {
    window.FlowFbEmbed.bound = true;
    document.addEventListener('DOMContentLoaded', auto);
    document.addEventListener('flowconsent', auto);
  }
};
window.FlowFbEmbed();

// Beágyazás elem (YouTube, Vimeo, Spotify, Google Térkép): hozzájárulás (marketing) után magától, különben kattintásra.
// „Csak kattintásra” beállításnál és a szerkesztő vásznán mindig kattintásra.
window.FlowEmbed = (root = document) => {
  const OK = ['https://www.youtube-nocookie.com', 'https://player.vimeo.com', 'https://www.google.com', 'https://open.spotify.com'];
  const load = (box, play) => {
    if (box.dataset.embedOn) return;
    let u;
    try { u = new URL(box.dataset.embed); } catch { return; }
    if (!OK.includes(u.origin)) return;
    box.dataset.embedOn = '1';
    if (play && u.origin === 'https://www.youtube-nocookie.com') u.searchParams.set('autoplay', '1');
    if (play && u.origin === 'https://player.vimeo.com') u.searchParams.set('autoplay', '1');
    const f = document.createElement('iframe');
    f.src = u.toString();
    f.title = box.dataset.embedTitle || 'Beágyazott tartalom';
    f.loading = 'lazy';
    f.setAttribute('allow', 'autoplay; encrypted-media; fullscreen; picture-in-picture; clipboard-write');
    f.setAttribute('allowfullscreen', '');
    f.referrerPolicy = 'strict-origin-when-cross-origin';
    box.replaceChildren(f);
    box.classList.add('is-on');
  };
  const boxes = [...root.querySelectorAll('.b-embed-box[data-embed]')];
  if (root.matches?.('.b-embed-box[data-embed]')) boxes.push(root);
  for (const box of boxes) {
    if (box.dataset.embedInit) continue;
    box.dataset.embedInit = '1';
    box.querySelector('.b-embed-play')?.addEventListener('click', () => load(box, true));
  }
  const allowed = () => window.self === window.top && (!document.getElementById('flow-consent') || !!window.FlowConsent?.has('marketing'));
  const auto = () => { if (allowed()) document.querySelectorAll('.b-embed-box[data-embed]:not([data-embed-lite])').forEach((b) => load(b, false)); };
  auto();
  if (!window.FlowEmbed.bound) {
    window.FlowEmbed.bound = true;
    document.addEventListener('DOMContentLoaded', auto);
    document.addEventListener('flowconsent', auto);
  }
};
window.FlowEmbed();

// Kereső elem: nagyító ikonos változat lenyitása, élő javaslatok gépelés közben (GET /_search).
window.FlowSearch = (root = document) => {
  const boxes = [...root.querySelectorAll('.b-search')];
  if (root.matches?.('.b-search')) boxes.push(root);
  for (const box of boxes) {
    if (box.dataset.searchInit) continue;
    box.dataset.searchInit = '1';
    const toggle = box.querySelector('.b-search-open');
    const pop = box.querySelector('.b-search-pop');
    if (toggle && pop) {
      const close = () => { pop.hidden = true; toggle.setAttribute('aria-expanded', 'false'); };
      toggle.addEventListener('click', () => {
        const open = pop.hidden;
        pop.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
        if (open) pop.querySelector('input[type=search]')?.focus();
      });
      document.addEventListener('click', (ev) => { if (!box.contains(ev.target)) close(); });
      box.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') { close(); toggle.focus(); } });
    }
    const form = box.querySelector('form[data-live]');
    const sug = box.querySelector('.b-search-sug');
    if (!form || !sug) continue;
    const input = form.querySelector('input[type=search]');
    let timer = 0, ctl = null, idx = -1;
    const hide = () => { sug.hidden = true; sug.replaceChildren(); idx = -1; };
    const show = (data, q) => {
      sug.replaceChildren();
      if (!data.items.length) { sug.append(Object.assign(document.createElement('p'), { className: 'b-search-none', textContent: 'Nincs találat.' })); sug.hidden = false; return; }
      for (const it of data.items) {
        const a = document.createElement('a');
        a.href = it.url; a.className = 'b-search-hit'; a.setAttribute('role', 'option');
        const t = document.createElement('b'); t.textContent = it.title;
        const m = document.createElement('small'); m.textContent = it.type;
        a.append(t, m);
        // tudásbázis: a találat kivonata is (a szerver HTML-biztosan adja, csak <mark> kiemeléssel)
        if (it.snippet && box.closest('[data-kb-search]') && /^(?:[^<>]|<\/?mark>)*$/.test(it.snippet)) {
          const sn = document.createElement('span'); sn.className = 'b-search-snip'; sn.innerHTML = it.snippet; a.append(sn);
        }
        sug.append(a);
      }
      if (data.total > data.items.length) {
        const all = document.createElement('a');
        const u = new URL(form.action, location.href);
        new FormData(form).forEach((v, k) => u.searchParams.set(k, v));
        all.href = u.pathname + u.search; all.className = 'b-search-all'; all.textContent = `Mind a(z) ${data.total} találat →`;
        sug.append(all);
      }
      sug.hidden = false;
    };
    input.addEventListener('input', () => {
      clearTimeout(timer);
      const q = input.value.trim();
      if (q.length < 2) { hide(); return; }
      timer = setTimeout(() => {
        ctl?.abort(); ctl = new AbortController();
        const u = new URL(form.dataset.live, location.href);
        new FormData(form).forEach((v, k) => u.searchParams.set(k, v));
        if (form.dataset.lang) u.searchParams.set('l', form.dataset.lang);
        fetch(u, { signal: ctl.signal, headers: { Accept: 'application/json' } }).then((r) => r.json()).then((d) => show(d, q)).catch(() => {});
      }, 220);
    });
    input.addEventListener('keydown', (ev) => {
      const links = [...sug.querySelectorAll('a')];
      if (sug.hidden || !links.length) return;
      if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') {
        ev.preventDefault();
        idx = (idx + (ev.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length;
        links.forEach((l, i) => l.classList.toggle('is-on', i === idx));
      } else if (ev.key === 'Enter' && idx >= 0) { ev.preventDefault(); location.href = links[idx].href; }
      else if (ev.key === 'Escape') hide();
    });
    document.addEventListener('click', (ev) => { if (!form.contains(ev.target)) hide(); });
  }
};
window.FlowSearch();

// Látványelemek (0.45): billenő kártya, kép-összehasonlító, diavetítő, tartalomkörhinta, blog-fülek.
// Minden mozgás a CSS-változókon át (CSSOM setProperty – CSP-barát); „kevesebb mozgás” esetén nincs billenés és automatikus lapozás.
window.FlowVisual = (root = document) => {
  const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const inEditor = window.self !== window.top;
  const once = (n, k) => { if (n.dataset[k]) return false; n.dataset[k] = '1'; return true; };

  // ---- billenő kártya
  const fine = matchMedia('(hover: hover) and (pointer: fine)').matches;
  for (const box of root.querySelectorAll('[data-tilt]')) {
    if (!once(box, 'tiltReady') || calm || !fine) continue;
    const card = box.querySelector('.b-tb-card');
    const max = Number(box.dataset.tilt) || 12, axis = box.dataset.tiltAxis || 'both';
    const scale = (Number(box.dataset.tiltScale) || 100) / 100, dir = box.hasAttribute('data-tilt-reverse') ? -1 : 1;
    const glare = box.hasAttribute('data-tilt-glare') ? Number(box.dataset.tiltGlare) / 100 : 0;
    let raf = 0, last = null;
    const apply = () => {
      raf = 0;
      if (!last) return;
      const { x, y, on } = last; // x, y: -1…1
      const rx = axis === 'x' ? 0 : -y * max * dir, ry = axis === 'y' ? 0 : x * max * dir;
      card.style.setProperty('--tb-rx', rx.toFixed(2) + 'deg');
      card.style.setProperty('--tb-ry', ry.toFixed(2) + 'deg');
      card.style.setProperty('--tb-s', on ? String(scale) : '1');
      if (glare) {
        card.style.setProperty('--tb-gx', ((x + 1) * 50).toFixed(1) + '%');
        card.style.setProperty('--tb-gy', ((y + 1) * 50).toFixed(1) + '%');
        card.style.setProperty('--tb-go', on ? String(glare * (0.45 + 0.55 * Math.min(1, Math.hypot(x, y)))) : '0');
      }
    };
    const track = (ev, rect) => {
      last = { x: Math.max(-1, Math.min(1, ((ev.clientX - rect.left) / rect.width) * 2 - 1)), y: Math.max(-1, Math.min(1, ((ev.clientY - rect.top) / rect.height) * 2 - 1)), on: true };
      raf ||= requestAnimationFrame(apply);
    };
    const reset = () => { last = { x: 0, y: 0, on: false }; box.classList.remove('is-tilting'); raf ||= requestAnimationFrame(apply); };
    if (box.hasAttribute('data-tilt-page')) {
      box.classList.add('is-tilting');
      document.addEventListener('pointermove', (ev) => track(ev, { left: 0, top: 0, width: innerWidth, height: innerHeight }), { passive: true });
      document.addEventListener('pointerleave', reset);
    } else {
      box.addEventListener('pointerenter', () => box.classList.add('is-tilting'));
      box.addEventListener('pointermove', (ev) => track(ev, box.getBoundingClientRect()), { passive: true });
      box.addEventListener('pointerleave', reset);
    }
  }

  // ---- kép-összehasonlító (a csúszka egy valódi range input: billentyűzettel is működik)
  for (const fig of root.querySelectorAll('[data-compare]')) {
    if (!once(fig, 'cmpReady')) continue;
    const range = fig.querySelector('.b-ic-range'), box = fig.querySelector('.b-ic-box');
    const vertical = fig.classList.contains('b-ic--vertical');
    const set = (v) => { fig.style.setProperty('--ic-pos', Math.max(0, Math.min(100, v)) + '%'); };
    const fromPointer = (ev) => {
      const r = box.getBoundingClientRect();
      const v = vertical ? ((ev.clientY - r.top) / r.height) * 100 : ((ev.clientX - r.left) / r.width) * 100;
      range.value = String(Math.round(v * 2) / 2);
      set(Number(range.value));
    };
    range.addEventListener('input', () => set(Number(range.value)));
    if (fig.dataset.compare === 'hover') {
      box.addEventListener('pointermove', fromPointer);
    } else {
      let drag = false;
      box.addEventListener('pointerdown', (ev) => { drag = true; box.setPointerCapture?.(ev.pointerId); fromPointer(ev); fig.classList.add('is-dragging'); ev.preventDefault(); range.focus({ preventScroll: true }); });
      box.addEventListener('pointermove', (ev) => { if (drag) fromPointer(ev); });
      const stop = () => { drag = false; fig.classList.remove('is-dragging'); };
      box.addEventListener('pointerup', stop);
      box.addEventListener('pointercancel', stop);
    }
    fig.classList.add('is-ready');
  }

  // ---- diavetítő
  for (const sl of root.querySelectorAll('[data-slider]')) {
    if (!once(sl, 'slReady')) continue;
    const slides = [...sl.querySelectorAll('.b-sl-slide')], dots = [...sl.querySelectorAll('.b-sl-dot')];
    const n = slides.length, loop = sl.hasAttribute('data-loop');
    const prev = sl.querySelector('.b-sl-prev'), next = sl.querySelector('.b-sl-next'), pauseBtn = sl.querySelector('.b-sl-pause');
    let cur = 0, timer = 0, paused = false, hover = false;
    sl.classList.add('is-js');
    const go = (i, user) => {
      if (n < 2) return;
      i = loop ? (i + n) % n : Math.max(0, Math.min(n - 1, i));
      cur = i;
      sl.style.setProperty('--sl-i', String(i));
      slides.forEach((s, k) => { s.classList.toggle('is-active', k === i); s.toggleAttribute('inert', k !== i); s.setAttribute('aria-hidden', k === i ? 'false' : 'true'); });
      dots.forEach((d, k) => { d.classList.toggle('is-active', k === i); if (k === i) d.setAttribute('aria-current', 'true'); else d.removeAttribute('aria-current'); });
      if (prev) prev.disabled = !loop && i === 0;
      if (next) next.disabled = !loop && i === n - 1;
      if (user) restart();
    };
    const auto = Number(sl.dataset.auto || 0) * 1000;
    const restart = () => {
      clearTimeout(timer);
      sl.classList.remove('is-ticking'); void sl.offsetWidth; // a lapjelző vonal animációja újraindul
      if (!auto || paused || hover || calm || inEditor || document.hidden) return;
      sl.classList.add('is-ticking');
      sl.style.setProperty('--sl-dur', auto + 'ms');
      timer = setTimeout(() => { if (!loop && cur === n - 1) return; go(cur + 1); restart(); }, auto);
    };
    prev?.addEventListener('click', () => go(cur - 1, true));
    next?.addEventListener('click', () => go(cur + 1, true));
    dots.forEach((d, k) => d.addEventListener('click', () => go(k, true)));
    sl.addEventListener('keydown', (ev) => {
      if (ev.target.closest('input,textarea')) return;
      if (ev.key === 'ArrowLeft') { ev.preventDefault(); go(cur - 1, true); }
      if (ev.key === 'ArrowRight') { ev.preventDefault(); go(cur + 1, true); }
    });
    // húzás / pöccintés
    let sx = null, sy = 0;
    sl.addEventListener('pointerdown', (ev) => { if (ev.target.closest('a,button')) return; sx = ev.clientX; sy = ev.clientY; });
    sl.addEventListener('pointerup', (ev) => {
      if (sx === null) return;
      const dx = ev.clientX - sx, dy = ev.clientY - sy; sx = null;
      if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy)) go(cur + (dx < 0 ? 1 : -1), true);
    });
    sl.addEventListener('pointerenter', () => { hover = true; restart(); });
    sl.addEventListener('pointerleave', () => { hover = false; restart(); });
    sl.addEventListener('focusin', () => { hover = true; restart(); });
    sl.addEventListener('focusout', () => { hover = false; restart(); });
    pauseBtn?.addEventListener('click', () => {
      paused = !paused;
      pauseBtn.classList.toggle('is-paused', paused);
      pauseBtn.setAttribute('aria-label', paused ? 'Automatikus lapozás indítása' : 'Automatikus lapozás megállítása');
      restart();
    });
    if (pauseBtn && (calm || inEditor)) pauseBtn.hidden = true;
    document.addEventListener('visibilitychange', restart);
    go(0); restart();
  }

  // ---- tartalomkörhinta (görgetősáv + scroll-snap; nyilak, pöttyök, automatikus lapozás)
  for (const cc of root.querySelectorAll('[data-carousel]')) {
    if (!once(cc, 'ccReady')) continue;
    const track = cc.querySelector('.b-cc-track'), prev = cc.querySelector('.b-cc-prev'), next = cc.querySelector('.b-cc-next'), dotsBox = cc.querySelector('.b-cc-dots');
    const loop = cc.hasAttribute('data-loop');
    const items = [...track.querySelectorAll('.b-cc-item')];
    const step = () => (items[0] ? items[0].getBoundingClientRect().width + parseFloat(getComputedStyle(track).columnGap || '0') : track.clientWidth);
    const perView = () => Math.max(1, Math.round(track.clientWidth / step()));
    const pages = () => Math.max(1, Math.ceil((items.length - perView()) / perView()) + 1);
    const page = () => Math.round(track.scrollLeft / (step() * perView()));
    const atEnd = () => track.scrollLeft + track.clientWidth >= track.scrollWidth - 8;
    const to = (p) => track.scrollTo({ left: p * step() * perView(), behavior: calm ? 'auto' : 'smooth' });
    const move = (d) => {
      if (d > 0 && atEnd()) { if (loop) to(0); return; }
      if (d < 0 && track.scrollLeft <= 8) { if (loop) track.scrollTo({ left: track.scrollWidth, behavior: calm ? 'auto' : 'smooth' }); return; }
      track.scrollBy({ left: d * step() * perView(), behavior: calm ? 'auto' : 'smooth' });
    };
    let dots = [];
    const buildDots = () => {
      if (!dotsBox) return;
      const n = pages();
      dotsBox.hidden = n < 2;
      if (dots.length === n) return;
      dots = Array.from({ length: n }, (_, k) => {
        const b = document.createElement('button');
        b.type = 'button'; b.className = 'b-cc-dot'; b.setAttribute('aria-label', `${k + 1}. oldal`);
        b.addEventListener('click', () => { to(k); restart(); });
        return b;
      });
      dotsBox.replaceChildren(...dots);
    };
    const sync = () => {
      if (prev) prev.disabled = !loop && track.scrollLeft <= 8;
      if (next) next.disabled = !loop && atEnd();
      const p = atEnd() ? dots.length - 1 : page();
      dots.forEach((d, k) => { d.classList.toggle('is-active', k === p); if (k === p) d.setAttribute('aria-current', 'true'); else d.removeAttribute('aria-current'); });
      cc.classList.toggle('is-static', track.scrollWidth <= track.clientWidth + 8);
    };
    prev?.addEventListener('click', () => { move(-1); restart(); });
    next?.addEventListener('click', () => { move(1); restart(); });
    track.addEventListener('keydown', (ev) => {
      if (ev.key === 'ArrowLeft') { ev.preventDefault(); move(-1); }
      if (ev.key === 'ArrowRight') { ev.preventDefault(); move(1); }
    });
    track.addEventListener('scroll', () => requestAnimationFrame(sync), { passive: true });
    addEventListener('resize', () => { buildDots(); sync(); });
    const auto = Number(cc.dataset.auto || 0) * 1000;
    let timer = 0, hold = false;
    const restart = () => {
      clearInterval(timer);
      if (!auto || hold || calm || inEditor) return;
      timer = setInterval(() => { if (!document.hidden) move(1); }, auto);
    };
    for (const [ev, v] of [['pointerenter', true], ['pointerleave', false], ['focusin', true], ['focusout', false]]) cc.addEventListener(ev, () => { hold = v; restart(); });
    buildDots(); sync(); restart();
  }

  // ---- blog: kategória-fülek
  for (const bl of root.querySelectorAll('[data-blog]')) {
    if (!once(bl, 'blReady')) continue;
    const bar = bl.querySelector('.b-bl-tabs');
    if (!bar) continue;
    bar.hidden = false;
    bar.addEventListener('click', (ev) => {
      const btn = ev.target.closest('.b-bl-tab');
      if (!btn) return;
      const cat = btn.dataset.cat;
      bar.querySelectorAll('.b-bl-tab').forEach((b) => { b.classList.toggle('is-active', b === btn); b.setAttribute('aria-pressed', b === btn ? 'true' : 'false'); });
      bl.querySelectorAll('.b-bl-item').forEach((it) => { it.hidden = cat !== '*' && !(it.dataset.cats || '').split(' ').includes(cat); });
    });
  }
};
window.FlowVisual();

// Görgetéses és mozgó elemek (0.46): képforgó, egymásra csúszó kártyák, kiszíneződő szöveg, vízszintes görgetés,
// futószalag, vizuális fülek, középen rögzülő elemek. Egyetlen, rAF-fel ritkított görgetésfigyelő hajtja őket.
window.FlowScrollFx = (root = document) => {
  const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const inEditor = window.self !== window.top;
  const once = (n, k) => { if (n.dataset[k]) return false; n.dataset[k] = '1'; return true; };
  const clamp = (v, a = 0, b = 1) => Math.max(a, Math.min(b, v));
  const W = window.FlowScrollFx;
  W.tasks ||= new Set();
  if (!W.bound) {
    W.bound = true;
    let queued = false;
    const run = () => { queued = false; for (const t of W.tasks) { if (!t.el.isConnected) { W.tasks.delete(t); continue; } t.fn(); } };
    W.kick = () => { if (!queued) { queued = true; requestAnimationFrame(run); } };
    addEventListener('scroll', W.kick, { passive: true });
    addEventListener('resize', () => { for (const t of W.tasks) t.resize?.(); W.kick(); });
  }
  const task = (el, fn, resize) => { W.tasks.add({ el, fn, resize }); resize?.(); fn(); };
  const seen = (el, cb, threshold = 0.25) => {
    if (!('IntersectionObserver' in window)) { cb(); return; }
    const io = new IntersectionObserver((es) => { for (const e of es) if (e.isIntersecting) { cb(); io.disconnect(); } }, { threshold });
    io.observe(el);
  };

  // ---- képforgó: a képek körbe rendezve (szög CSS-változóban), belépő animáció, forgás
  for (const cy of root.querySelectorAll('[data-cycle]')) {
    if (!once(cy, 'cyReady')) continue;
    const items = [...cy.querySelectorAll('.b-cy-item')], n = items.length;
    items.forEach((it, i) => {
      const a = (i / n) * Math.PI * 2 - Math.PI / 2;
      it.style.setProperty('--x', (Math.cos(a) * 50).toFixed(3) + '%');
      it.style.setProperty('--y', (Math.sin(a) * 50).toFixed(3) + '%');
      it.style.setProperty('--side', i % 2 ? '1' : '-1');
      it.style.setProperty('--d', (i * 70) + 'ms');
    });
    cy.classList.add('is-js');
    if (calm || inEditor || cy.classList.contains('b-cy-e-none')) cy.classList.add('is-in');
    else seen(cy, () => cy.classList.add('is-in'));
  }

  // ---- egymásra csúszó kártyák: az alsók összemennek, ahogy a következő rájuk csúszik
  for (const st of root.querySelectorAll('[data-stack]')) {
    if (!once(st, 'skReady')) continue;
    const cards = [...st.querySelectorAll('.b-sk-item')];
    if (calm || !st.classList.contains('b-sk-shrink')) continue;
    task(st, () => {
      cards.forEach((c, i) => {
        const next = cards[i + 1];
        if (!next) return;
        const r = c.getBoundingClientRect(), rn = next.getBoundingClientRect();
        // 0: a következő még lent van, 1: teljesen rácsúszott
        const p = clamp(1 - (rn.top - r.top) / Math.max(1, r.height));
        c.style.setProperty('--sk-p', p.toFixed(3));
      });
    });
  }

  // ---- görgetésre kiszíneződő szöveg
  for (const ts of root.querySelectorAll('[data-tscroll]')) {
    if (!once(ts, 'tsReady')) continue;
    const text = ts.textContent;
    const parts = ts.dataset.tscroll === 'char' ? [...text] : text.split(/(\s+)/);
    ts.setAttribute('aria-label', text);
    const frag = document.createDocumentFragment();
    const units = [];
    for (const p of parts) {
      if (/^\s+$/.test(p)) { frag.append(p); continue; }
      const s = document.createElement('span');
      s.className = 'b-ts-u'; s.textContent = p; s.setAttribute('aria-hidden', 'true');
      frag.append(s); units.push(s);
    }
    ts.replaceChildren(frag);
    ts.classList.add('is-js');
    if (calm || inEditor) { units.forEach((u) => u.classList.add('is-on')); continue; }
    let last = -1;
    task(ts, () => {
      const r = ts.getBoundingClientRect(), vh = innerHeight;
      // a szöveg teteje az ablak 85%-ánál kezd, az alja az ablak 45%-ánál végez
      const p = clamp((vh * 0.85 - r.top) / Math.max(1, r.height + vh * 0.4));
      const k = Math.round(p * units.length);
      if (k === last) return;
      last = k;
      units.forEach((u, i) => u.classList.toggle('is-on', i < k));
    });
  }

  // ---- vízszintes görgetés: a szakasz rögzül, a panelek a görgetéssel oldalra úsznak
  for (const hs of root.querySelectorAll('[data-hscroll]')) {
    if (hs.classList.contains('is-editor') || !once(hs, 'hsReady')) continue;
    const track = hs.querySelector('.b-hs-track'), bar = hs.querySelector('.b-hs-bar span');
    const right = hs.dataset.hscroll === 'right';
    const factor = { fast: 0.7, normal: 1, slow: 1.5 }[hs.dataset.hsSpeed] || 1;
    const mobile = matchMedia('(max-width: 768px)');
    let dist = 0;
    const active = () => !mobile.matches && !calm;
    const resize = () => {
      if (!active()) { hs.classList.remove('is-js'); hs.style.removeProperty('--hs-len'); track.style.removeProperty('transform'); dist = 0; return; }
      hs.classList.add('is-js');
      dist = Math.max(0, track.scrollWidth - hs.querySelector('.b-hs-sticky').clientWidth);
      hs.style.setProperty('--hs-len', Math.round(dist * factor + innerHeight) + 'px');
    };
    task(hs, () => {
      if (!dist) return;
      const r = hs.getBoundingClientRect();
      const p = clamp(-r.top / Math.max(1, r.height - innerHeight));
      const x = right ? -(1 - p) * dist : -p * dist;
      track.style.transform = `translate3d(${x.toFixed(1)}px,0,0)`;
      if (bar) bar.style.transform = `scaleX(${p.toFixed(4)})`;
    }, resize);
    mobile.addEventListener?.('change', () => { resize(); W.kick(); });
    addEventListener('load', () => { resize(); W.kick(); }, { once: true });
  }

  // ---- futószalag: annyiszor ismétli a tartalmat, hogy kitöltse a sort; a sebesség px/mp-ben
  for (const mq of root.querySelectorAll('[data-marquee]')) {
    if (!once(mq, 'mqReady')) continue;
    const speed = Number(mq.dataset.speed) || 60;
    const vertical = mq.classList.contains('b-mq-v');
    const fit = () => {
      for (const row of mq.querySelectorAll('.b-mq-row')) {
        const groups = row.querySelectorAll('.b-mq-group');
        const [a, b] = groups;
        if (!a._orig) a._orig = a.innerHTML;
        a.innerHTML = a._orig;
        const box = vertical ? row.clientHeight : row.clientWidth;
        const size = () => (vertical ? a.scrollHeight : a.scrollWidth);
        let guard = 0;
        while (size() > 0 && size() < box && guard++ < 20) a.insertAdjacentHTML('beforeend', a._orig);
        b.innerHTML = a.innerHTML;
        row.style.setProperty('--mq-dur', (size() / speed).toFixed(2) + 's');
      }
      mq.classList.add('is-js');
    };
    fit();
    if (calm) mq.classList.add('is-calm');
    let t = 0;
    addEventListener('resize', () => { clearTimeout(t); t = setTimeout(fit, 200); });
    addEventListener('load', fit, { once: true });
    // a képek betöltése után a szélesség változhat
    mq.querySelectorAll('img').forEach((im) => { if (!im.complete) im.addEventListener('load', () => { clearTimeout(t); t = setTimeout(fit, 120); }, { once: true }); });
  }

  // ---- vizuális fülek
  for (const vt of root.querySelectorAll('[data-vtabs]')) {
    if (!once(vt, 'vtReady')) continue;
    const items = [...vt.querySelectorAll('.b-vt-item')], figs = [...vt.querySelectorAll('.b-vt-fig')];
    const mode = vt.dataset.vtabs;
    const set = (i) => {
      items.forEach((it, k) => { it.classList.toggle('is-active', k === i); it.querySelector('.b-vt-head').setAttribute('aria-expanded', k === i ? 'true' : 'false'); });
      figs.forEach((f, k) => f.classList.toggle('is-active', k === i));
    };
    vt.classList.add('is-js');
    items.forEach((it, i) => {
      const head = it.querySelector('.b-vt-head');
      head.addEventListener('click', () => set(i));
      head.addEventListener('focus', () => { if (mode !== 'click') set(i); });
      if (mode === 'hover') it.addEventListener('pointerenter', (ev) => { if (ev.pointerType === 'mouse') set(i); });
    });
    if (mode === 'scroll' && !inEditor) {
      task(vt, () => {
        const mid = innerHeight * 0.5;
        let best = -1, bestD = Infinity;
        items.forEach((it, i) => { const r = it.getBoundingClientRect(); const d = Math.abs(r.top + r.height / 2 - mid); if (d < bestD) { bestD = d; best = i; } });
        if (best >= 0 && !items[best].classList.contains('is-active')) set(best);
      });
    }
  }

  // ---- középen rögzülő elemek: a felső távolság az elem magasságából
  for (const pin of root.querySelectorAll('[data-pin]')) {
    if (!once(pin, 'pinReady')) continue;
    const fit = () => pin.style.setProperty('--pin-h', pin.offsetHeight + 'px');
    fit();
    if ('ResizeObserver' in window) new ResizeObserver(fit).observe(pin);
  }
  W.kick?.();
};
window.FlowScrollFx();

// ==== 0.47: galéria sorkizárt elrendezése, naptárszűrő, tartalomváltó, nagyító ====
window.FlowInteract = (root = document) => {
  const once = (n, k) => (n.dataset[k] ? false : (n.dataset[k] = '1'));
  const all = (sel) => { const l = [...root.querySelectorAll(sel)]; if (root.matches?.(sel)) l.push(root); return l; };
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;

  // ---- galéria, sorkizárt: minden kép a saját képarányával tölti ki a sort
  for (const g of all('.b-gal--justified')) {
    if (!once(g, 'jfReady')) continue;
    for (const it of g.querySelectorAll('.b-gal-item')) {
      const img = it.querySelector('img');
      const set = () => { if (img.naturalWidth) it.style.setProperty('--ar', (img.naturalWidth / img.naturalHeight).toFixed(3)); };
      if (img.complete) set(); else img.addEventListener('load', set, { once: true });
    }
  }

  // ---- eseménynaptár: szűrés kategóriára (lista, kártyák, napirend)
  for (const cal of all('[data-cal-filter]')) {
    if (!once(cal, 'cfReady')) continue;
    const bar = cal.querySelector('.b-cal-filters');
    if (!bar) continue;
    bar.hidden = false;
    bar.addEventListener('click', (ev) => {
      const btn = ev.target.closest('.b-cal-f');
      if (!btn) return;
      const f = btn.dataset.filter;
      bar.querySelectorAll('.b-cal-f').forEach((b) => { const on = b === btn; b.classList.toggle('is-active', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); });
      cal.querySelectorAll('.b-cal-item').forEach((it) => { it.hidden = f !== '*' && it.dataset.cat !== f; });
      cal.querySelectorAll('.b-cal-mhead').forEach((h) => { const l = h.nextElementSibling; h.hidden = !!l && ![...l.children].some((c) => !c.hidden); });
    });
  }

  // ---- tartalomváltó
  for (const sw of all('[data-switcher]')) {
    if (!once(sw, 'swReady')) continue;
    const opts = [...sw.querySelectorAll(':scope > .b-sw-bar .b-sw-opt')];
    const panels = [...sw.querySelectorAll(':scope > .b-sw-panels > .b-sw-panel')];
    const knob = sw.querySelector(':scope > .b-sw-bar .b-sw-knob');
    let cur = Math.max(0, opts.findIndex((o) => o.classList.contains('is-active')));
    const set = (i) => {
      if (i === cur || !panels[i]) return;
      const back = i < cur;
      cur = i;
      opts.forEach((o, k) => { o.classList.toggle('is-active', k === i); o.setAttribute('aria-pressed', k === i ? 'true' : 'false'); });
      knob?.setAttribute('aria-checked', i === 1 ? 'true' : 'false');
      panels.forEach((p, k) => {
        p.hidden = k !== i;
        if (k === i && !reduce) { p.classList.remove('is-in', 'is-back'); void p.offsetWidth; p.classList.add('is-in'); p.classList.toggle('is-back', back); }
      });
      window.FlowScrollFx?.(panels[i]); window.FlowSliders?.(panels[i]); // a rejtett panelben lévő elemek most kapnak méretet
      dispatchEvent(new Event('resize'));
    };
    opts.forEach((o, k) => o.addEventListener('click', () => set(Number(o.dataset.i ?? k))));
    knob?.addEventListener('click', () => set(cur === 0 ? 1 : 0));
  }

  // ---- nagyító: kép(ek), videó vagy szöveg felugró ablakban
  const doc = root.ownerDocument || document;
  const lbxs = all('[data-lbx]');
  if (!lbxs.length) return;
  const svg = (d) => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${d}"/></svg>`;
  const EMBED_OK = ['https://www.youtube-nocookie.com', 'https://player.vimeo.com'];
  let modal = doc.querySelector('.b-lbx-modal');
  const state = { box: null, data: null, i: 0, x0: null };
  const close = () => {
    if (!modal || modal.hidden) return;
    modal.hidden = true;
    modal.querySelector('.b-lbx-box').replaceChildren(); // a videó leáll
    doc.documentElement.classList.remove('b-lb-lock');
    state.box?.querySelector('.b-lbx-trigger')?.focus();
  };
  const showImage = (i) => {
    const list = state.data.items;
    state.i = (i + list.length) % list.length;
    const it = list[state.i];
    const img = Object.assign(doc.createElement('img'), { className: 'b-lbx-img', src: it.src, alt: it.cap || '' });
    const cap = doc.createElement('div');
    cap.className = 'b-lbx-cap';
    cap.append(Object.assign(doc.createElement('span'), { textContent: it.cap || '' }), Object.assign(doc.createElement('span'), { textContent: list.length > 1 ? `${state.i + 1} / ${list.length}` : '' }));
    modal.querySelector('.b-lbx-box').replaceChildren(img, cap);
  };
  const build = () => {
    modal = doc.createElement('div');
    modal.className = 'b-lbx-modal';
    modal.hidden = true;
    modal.setAttribute('role', 'dialog');
    modal.setAttribute('aria-modal', 'true');
    modal.innerHTML = `<button type="button" class="b-lbx-x" aria-label="Bezárás">${svg('M6 6l12 12M18 6L6 18')}</button>`
      + `<button type="button" class="b-lbx-nav is-prev" aria-label="Előző">${svg('M15 5l-7 7 7 7')}</button><div class="b-lbx-box"></div>`
      + `<button type="button" class="b-lbx-nav is-next" aria-label="Következő">${svg('M9 5l7 7-7 7')}</button>`;
    doc.body.append(modal);
    modal.querySelector('.b-lbx-x').addEventListener('click', close);
    modal.querySelector('.is-prev').addEventListener('click', () => showImage(state.i - 1));
    modal.querySelector('.is-next').addEventListener('click', () => showImage(state.i + 1));
    modal.addEventListener('click', (ev) => { if (ev.target === modal || ev.target.classList.contains('b-lbx-box')) close(); });
    modal.addEventListener('keydown', (ev) => {
      const multi = state.data?.type === 'image' && state.data.items.length > 1;
      if (ev.key === 'Escape') close();
      else if (multi && ev.key === 'ArrowLeft') showImage(state.i - 1);
      else if (multi && ev.key === 'ArrowRight') showImage(state.i + 1);
      else if (ev.key === 'Tab') { // a fókusz az ablakban marad
        const f = [...modal.querySelectorAll('button:not([hidden]),a[href],iframe,video,[tabindex]:not([tabindex="-1"])')].filter((n) => n.offsetParent !== null);
        if (!f.length) return;
        const i = f.indexOf(doc.activeElement);
        if (ev.shiftKey && i <= 0) { ev.preventDefault(); f[f.length - 1].focus(); } else if (!ev.shiftKey && i === f.length - 1) { ev.preventDefault(); f[0].focus(); }
      }
    });
    modal.addEventListener('touchstart', (ev) => { state.x0 = ev.touches[0].clientX; }, { passive: true });
    modal.addEventListener('touchend', (ev) => {
      if (state.x0 === null || state.data?.type !== 'image' || state.data.items.length < 2) return;
      const dx = ev.changedTouches[0].clientX - state.x0; state.x0 = null;
      if (Math.abs(dx) > 50) showImage(state.i + (dx < 0 ? 1 : -1));
    });
  };
  const open = (box) => {
    let data;
    try { data = JSON.parse(box.dataset.lbx); } catch { return; }
    if (!modal) build();
    state.box = box; state.data = data;
    const cs = getComputedStyle(box);
    for (const v of ['--lbx-ov', '--lbx-fg', '--lbx-ac']) modal.style.setProperty(v, cs.getPropertyValue(v));
    modal.dataset.w = box.dataset.lbxW || 'm';
    modal.dataset.anim = box.dataset.lbxAnim || 'zoom';
    const multi = data.type === 'image' && data.items.length > 1;
    modal.querySelectorAll('.b-lbx-nav').forEach((n) => { n.hidden = !multi; });
    const inner = modal.querySelector('.b-lbx-box');
    modal.setAttribute('aria-label', box.querySelector('.b-lbx-trigger')?.getAttribute('aria-label') || box.querySelector('.b-lbx-trigger')?.textContent.trim() || 'Felugró ablak');
    if (data.type === 'image') showImage(0);
    else if (data.type === 'embed') {
      let u; try { u = new URL(data.src); } catch { return; }
      if (!EMBED_OK.includes(u.origin)) return;
      const f = Object.assign(doc.createElement('iframe'), { src: u.toString(), title: 'Videó' });
      f.setAttribute('allow', 'autoplay; encrypted-media; fullscreen; picture-in-picture');
      f.setAttribute('allowfullscreen', '');
      f.referrerPolicy = 'strict-origin-when-cross-origin';
      const m = doc.createElement('div'); m.className = 'b-lbx-media' + (data.short ? ' is-short' : ''); m.append(f);
      inner.replaceChildren(m);
    } else if (data.type === 'file') {
      if (!/^\/uploads\/[\w/.-]+\.(mp4|webm|m4v)$/i.test(data.src)) return;
      const v = Object.assign(doc.createElement('video'), { src: data.src, controls: true, autoplay: true, playsInline: true });
      const m = doc.createElement('div'); m.className = 'b-lbx-media'; m.append(v);
      inner.replaceChildren(m);
    } else {
      const card = doc.createElement('div'); card.className = 'b-lbx-card';
      const tpl = box.querySelector('template.b-lbx-tpl');
      if (tpl) card.append(tpl.content.cloneNode(true));
      inner.replaceChildren(card);
    }
    modal.hidden = false;
    doc.documentElement.classList.add('b-lb-lock');
    modal.querySelector('.b-lbx-x').focus();
  };
  for (const box of lbxs) {
    if (!once(box, 'lbxReady')) continue;
    box.querySelector('.b-lbx-trigger')?.addEventListener('click', (ev) => {
      if (box.closest('.flow-block') && window.self !== window.top) return; // a szerkesztőben a kattintás kijelöl
      ev.preventDefault();
      open(box);
    });
  }
};
window.FlowInteract();

// ==== 0.47: PDF-megtekintő (pdf.js; csak akkor töltődik be, ha az oldalon van PDF) ====
(() => {
  const base = new URL('vendor/pdfjs/', document.currentScript?.src || location.origin + '/assets/theme.js');
  let lib = null;
  const pdfjs = () => (lib ??= import(new URL('pdf.min.mjs', base).href).then((m) => { m.GlobalWorkerOptions.workerSrc = new URL('pdf.worker.min.mjs', base).href; return m; }));
  const hu = (document.documentElement.lang || 'hu').startsWith('hu');

  // egy oldal kirajzolása adott CSS-szélességre (a gyorsítótár szélességenként)
  const renderPage = async (doc, n, cssW, cache) => {
    const key = `${n}@${Math.round(cssW)}`;
    if (!cache.has(key)) {
      cache.set(key, (async () => {
        const page = await doc.getPage(n);
        const v1 = page.getViewport({ scale: 1 });
        const dpr = Math.min(window.devicePixelRatio || 1, 2);
        const vp = page.getViewport({ scale: (cssW / v1.width) * dpr });
        const c = document.createElement('canvas');
        c.width = Math.floor(vp.width); c.height = Math.floor(vp.height);
        await page.render({ canvasContext: c.getContext('2d'), viewport: vp }).promise;
        return c;
      })());
      if (cache.size > 40) cache.delete(cache.keys().next().value);
    }
    return cache.get(key);
  };
  const paint = async (host, doc, n, cssW, cache) => {
    host.replaceChildren();
    host.classList.toggle('is-blank', !n);
    if (!n) return;
    const src = await renderPage(doc, n, cssW, cache);
    const c = document.createElement('canvas');
    c.width = src.width; c.height = src.height;
    c.getContext('2d').drawImage(src, 0, 0);
    host.replaceChildren(c);
  };

  const simple = (box, doc, ratio, start) => {
    const stage = box.querySelector('.b-pdf-stage');
    const list = document.createElement('div'); list.className = 'b-pdf-pagelist';
    stage.append(list);
    const pages = [];
    const cache = new Map();
    let zoom = 1;
    const fitW = () => Math.max(200, Math.min(stage.clientWidth - 32, 900));
    const io = new IntersectionObserver((ents) => {
      for (const e of ents) if (e.isIntersecting && !e.target.dataset.drawn) {
        e.target.dataset.drawn = '1';
        paint(e.target, doc, Number(e.target.dataset.n), e.target.offsetWidth, cache);
      }
    }, { root: stage, rootMargin: '600px 0px' });
    for (let n = 1; n <= doc.numPages; n++) {
      const p = document.createElement('div'); p.className = 'b-pdf-page'; p.dataset.n = n;
      p.setAttribute('role', 'img'); p.setAttribute('aria-label', `${n}. ${hu ? 'oldal' : 'page'}`);
      pages.push(p); list.append(p);
    }
    const layout = () => {
      const w = fitW() * zoom;
      for (const p of pages) { p.style.width = w + 'px'; p.style.height = (w / ratio) + 'px'; delete p.dataset.drawn; io.unobserve(p); io.observe(p); }
    };
    const current = () => { const t = stage.scrollTop + 40; let c = 1; for (const p of pages) if (p.offsetTop <= t) c = Number(p.dataset.n); return c; };
    const go = (n) => { const p = pages[Math.max(0, Math.min(pages.length - 1, n - 1))]; stage.scrollTo({ top: p.offsetTop - 16, behavior: 'smooth' }); };
    const label = box.querySelector('.b-pdf-pages');
    const sync = () => { const c = current(); label.textContent = `${c} / ${doc.numPages}`; box.querySelector('.b-pdf-prev').disabled = c <= 1; box.querySelector('.b-pdf-next').disabled = c >= doc.numPages; };
    stage.addEventListener('scroll', () => requestAnimationFrame(sync), { passive: true });
    box.querySelector('.b-pdf-prev').addEventListener('click', () => go(current() - 1));
    box.querySelector('.b-pdf-next').addEventListener('click', () => go(current() + 1));
    const zl = [0.5, 0.75, 1, 1.25, 1.5, 2, 3];
    const zoomTo = (z) => { const n = current(); zoom = z; cache.clear(); layout(); go(n); box.querySelector('.b-pdf-out').disabled = z <= zl[0]; box.querySelector('.b-pdf-in').disabled = z >= zl[zl.length - 1]; };
    box.querySelector('.b-pdf-in')?.addEventListener('click', () => zoomTo(zl.find((z) => z > zoom) ?? zoom));
    box.querySelector('.b-pdf-out')?.addEventListener('click', () => zoomTo([...zl].reverse().find((z) => z < zoom) ?? zoom));
    let lastW = 0;
    new ResizeObserver(() => { if (Math.abs(stage.clientWidth - lastW) > 30) { lastW = stage.clientWidth; cache.clear(); layout(); } }).observe(stage);
    layout();
    if (start > 1) requestAnimationFrame(() => { const p = pages[Math.min(start, pages.length) - 1]; stage.scrollTop = p.offsetTop - 16; });
    sync();
    return { prev: () => go(current() - 1), next: () => go(current() + 1) };
  };

  const flip = (box, doc, ratio, start) => {
    const stage = box.querySelector('.b-pdf-stage');
    const N = doc.numPages;
    const cover = box.hasAttribute('data-pdf-cover');
    const book = document.createElement('div'); book.className = 'b-pdf-book';
    const L = document.createElement('div'); L.className = 'b-pdf-side is-l';
    const R = document.createElement('div'); R.className = 'b-pdf-side is-r';
    const hitP = Object.assign(document.createElement('button'), { type: 'button', className: 'b-pdf-hit is-prev', ariaLabel: hu ? 'Előző oldal' : 'Previous page' });
    const hitN = Object.assign(document.createElement('button'), { type: 'button', className: 'b-pdf-hit is-next', ariaLabel: hu ? 'Következő oldal' : 'Next page' });
    book.append(L, R, hitP, hitN);
    stage.append(book);
    const cache = new Map();
    let single = false, pageW = 300, spreads = [], cur = 0, busy = false;
    const build = () => {
      spreads = [];
      if (single) for (let n = 1; n <= N; n++) spreads.push([n]);
      else {
        let n = 1;
        if (cover) { spreads.push([0, 1]); n = 2; }
        for (; n <= N; n += 2) spreads.push([n, n + 1 <= N ? n + 1 : 0]);
      }
    };
    const spreadOf = (page) => Math.max(0, spreads.findIndex((s) => s.includes(page)));
    const label = box.querySelector('.b-pdf-pages');
    const show = async () => {
      const s = spreads[cur];
      book.classList.toggle('is-cover-front', !single && s[0] === 0);
      book.classList.toggle('is-cover-back', !single && s[1] === 0 && s[0] !== 0);
      if (single) { await paint(L, doc, s[0], pageW, cache); }
      else { await Promise.all([paint(L, doc, s[0], pageW, cache), paint(R, doc, s[1], pageW, cache)]); }
      const nums = s.filter(Boolean);
      label.textContent = `${nums.join('–')} / ${N}`;
      const atStart = cur === 0, atEnd = cur === spreads.length - 1;
      box.querySelector('.b-pdf-prev').disabled = hitP.disabled = atStart;
      box.querySelector('.b-pdf-next').disabled = hitN.disabled = atEnd;
      // a következő lapok előre
      for (const k of [cur + 1, cur - 1]) for (const n of spreads[k] || []) if (n) renderPage(doc, n, pageW, cache);
    };
    const layout = () => {
      const availW = stage.clientWidth - 40, availH = stage.clientHeight - 40;
      single = availW < 640;
      pageW = Math.max(120, Math.floor(Math.min(single ? availW : availW / 2, availH * ratio)));
      const first = spreads.length ? (spreads[cur] || []).find(Boolean) || 1 : start;
      build();
      cur = spreadOf(first);
      book.classList.toggle('is-single', single);
      R.hidden = single;
      book.style.setProperty('--bw', (single ? pageW : pageW * 2) + 'px');
      book.style.setProperty('--bh', Math.floor(pageW / ratio) + 'px');
      cache.clear();
      show();
    };
    const turn = async (dir) => {
      const to = cur + dir;
      if (busy || to < 0 || to >= spreads.length) return;
      if (matchMedia('(prefers-reduced-motion: reduce)').matches) { cur = to; show(); return; }
      busy = true;
      const from = spreads[cur], next = spreads[to];
      const leaf = document.createElement('div');
      const fa = document.createElement('div'); fa.className = 'b-pdf-face is-a';
      const fb = document.createElement('div'); fb.className = 'b-pdf-face is-b';
      leaf.append(fa, fb);
      if (single) {
        leaf.className = 'b-pdf-leaf is-fwd';
        leaf.style.left = '0'; leaf.style.width = '100%';
        if (dir > 0) { await paint(fa, doc, from[0], pageW, cache); await paint(L, doc, next[0], pageW, cache); }
        else { leaf.classList.add('is-go'); await paint(fa, doc, next[0], pageW, cache); }
      } else if (dir > 0) {
        leaf.className = 'b-pdf-leaf is-fwd';
        await Promise.all([paint(fa, doc, from[1], pageW, cache), paint(fb, doc, next[0], pageW, cache), paint(R, doc, next[1], pageW, cache)]);
      } else {
        leaf.className = 'b-pdf-leaf is-back';
        await Promise.all([paint(fa, doc, from[0], pageW, cache), paint(fb, doc, next[1], pageW, cache), paint(L, doc, next[0], pageW, cache)]);
      }
      book.append(leaf);
      void leaf.offsetWidth;
      // a borító felé / felől lapozva a könyv középre csúszik
      book.classList.toggle('is-cover-front', !single && next[0] === 0);
      book.classList.toggle('is-cover-back', !single && next[1] === 0 && next[0] !== 0);
      requestAnimationFrame(() => leaf.classList.toggle('is-go', !(single && dir < 0)));
      const done = () => { cur = to; show().then(() => { leaf.remove(); busy = false; }); };
      let fired = false;
      leaf.addEventListener('transitionend', () => { if (!fired) { fired = true; done(); } }, { once: true });
      setTimeout(() => { if (!fired) { fired = true; done(); } }, 1100);
    };
    hitP.addEventListener('click', () => turn(-1));
    hitN.addEventListener('click', () => turn(1));
    box.querySelector('.b-pdf-prev').addEventListener('click', () => turn(-1));
    box.querySelector('.b-pdf-next').addEventListener('click', () => turn(1));
    let x0 = null;
    stage.addEventListener('touchstart', (ev) => { x0 = ev.touches[0].clientX; }, { passive: true });
    stage.addEventListener('touchend', (ev) => { if (x0 === null) return; const dx = ev.changedTouches[0].clientX - x0; x0 = null; if (Math.abs(dx) > 50) turn(dx < 0 ? 1 : -1); });
    let lastW = 0, lastH = 0, t = 0;
    new ResizeObserver(() => {
      if (Math.abs(stage.clientWidth - lastW) < 20 && Math.abs(stage.clientHeight - lastH) < 20) return;
      lastW = stage.clientWidth; lastH = stage.clientHeight;
      clearTimeout(t); t = setTimeout(layout, 120);
    }).observe(stage);
    return { prev: () => turn(-1), next: () => turn(1) };
  };

  const init = async (box) => {
    box.classList.add('is-loading');
    try {
      const m = await pdfjs();
      const doc = await m.getDocument({ url: box.dataset.pdf, isEvalSupported: false, enableXfa: false,
        standardFontDataUrl: new URL('standard_fonts/', base).href, wasmUrl: new URL('wasm/', base).href }).promise;
      const p1 = await doc.getPage(1);
      const v = p1.getViewport({ scale: 1 });
      const ratio = v.width / v.height;
      const start = Math.max(1, Math.min(doc.numPages, Number(box.dataset.pdfPage) || 1));
      box.classList.add('is-ready');
      box.querySelectorAll('.b-pdf-b[hidden], .b-pdf-pages').forEach((b) => { b.hidden = false; });
      const ctl = box.classList.contains('b-pdf--flip') ? flip(box, doc, ratio, start) : simple(box, doc, ratio, start);
      box.querySelector('.b-pdf-stage').addEventListener('keydown', (ev) => {
        if (ev.key === 'ArrowRight' || ev.key === 'PageDown') { ev.preventDefault(); ctl.next(); }
        else if (ev.key === 'ArrowLeft' || ev.key === 'PageUp') { ev.preventDefault(); ctl.prev(); }
      });
      const full = box.querySelector('.b-pdf-full');
      if (full && document.fullscreenEnabled) full.addEventListener('click', () => (document.fullscreenElement ? document.exitFullscreen() : box.requestFullscreen()));
      else if (full) full.hidden = true;
    } catch (e) {
      console.warn('PDF', e);
      box.classList.add('is-failed');
    } finally {
      box.classList.remove('is-loading');
    }
  };

  window.FlowPdf = (root = document) => {
    const boxes = [...root.querySelectorAll('[data-pdf]')];
    if (root.matches?.('[data-pdf]')) boxes.push(root);
    if (!boxes.length) return;
    const io = 'IntersectionObserver' in window ? new IntersectionObserver((ents) => {
      for (const e of ents) if (e.isIntersecting) { io.unobserve(e.target); init(e.target); }
    }, { rootMargin: '400px 0px' }) : null;
    for (const box of boxes) {
      if (box.dataset.pdfReady) continue;
      box.dataset.pdfReady = '1';
      if (io) io.observe(box); else init(box);
    }
  };
  window.FlowPdf();
})();

// ==== 0.48: nyitvatartás, forráskód másolása, lenyíló tartalom, térkép ====
window.FlowUtil = (root = document) => {
  const once = (n, k) => (n.dataset[k] ? false : (n.dataset[k] = '1'));
  const all = (sel) => { const l = [...root.querySelectorAll(sel)]; if (root.matches?.(sel)) l.push(root); return l; };

  // ---- nyitvatartás: a mai nap és a „most nyitva / zárva” a weboldal időzónája szerint
  for (const box of all('[data-hours]')) {
    if (!once(box, 'hrReady')) continue;
    let cfg; try { cfg = JSON.parse(box.dataset.hours); } catch { continue; }
    const now = () => {
      let wd, mins;
      try {
        const parts = Object.fromEntries(new Intl.DateTimeFormat('en-US', { timeZone: cfg.tz, weekday: 'short', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })
          .formatToParts(new Date()).map((p) => [p.type, p.value]));
        wd = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].indexOf(parts.weekday);
        mins = Number(parts.hour) * 60 + Number(parts.minute);
      } catch { const d = new Date(); wd = (d.getDay() + 6) % 7; mins = d.getHours() * 60 + d.getMinutes(); }
      return { wd, mins };
    };
    const m = (t) => { const [h, mm] = t.split(':').map(Number); return h * 60 + mm; };
    const paint = () => {
      const { wd, mins } = now();
      box.querySelectorAll('.b-hr-row').forEach((r) => r.classList.toggle('is-today', r.dataset.days.split(',').map(Number).includes(wd)));
      const st = box.querySelector('.b-hr-status');
      if (!st) return;
      const today = cfg.d[wd] || [], yest = cfg.d[(wd + 6) % 7] || [];
      let open = null;
      for (const [a, b] of today) { const A = m(a), B = m(b); if ((B > A && mins >= A && mins < B) || (B <= A && mins >= A)) open = b; }
      for (const [a, b] of yest) { const A = m(a), B = m(b); if (B <= A && mins < B) open = b; } // éjfélen átnyúló tegnapi nyitvatartás
      const known = cfg.d.some((x) => x.length);
      st.hidden = !known;
      st.classList.toggle('is-open', !!open);
      st.textContent = open ? `${cfg.open} · ${cfg.hu ? 'zár' : 'until'} ${open.replace(/^0/, '')}` : cfg.shut;
    };
    paint();
    setInterval(paint, 60000);
  }

  // ---- forráskód: másolás gomb
  for (const box of all('[data-code]')) {
    if (!once(box, 'codeReady')) continue;
    const btn = box.querySelector('.b-code-copy');
    if (!btn || !navigator.clipboard) continue;
    btn.hidden = false;
    const label = btn.querySelector('span');
    const orig = label.textContent;
    btn.addEventListener('click', async () => {
      const text = [...box.querySelectorAll('.b-code-ln')].map((l) => l.textContent.replace(/​/g, '')).join('\n');
      try { await navigator.clipboard.writeText(text); label.textContent = btn.dataset.done; btn.classList.add('is-done'); }
      catch { label.textContent = '✕'; }
      setTimeout(() => { label.textContent = orig; btn.classList.remove('is-done'); }, 1800);
    });
  }

  // ---- lenyíló tartalom
  for (const box of all('[data-unfold]')) {
    if (!once(box, 'ufReady')) continue;
    if (box.closest('.flow-block') && window.self !== window.top) continue; // a szerkesztőben a teljes tartalom látszik
    const body = box.querySelector('.b-uf-body');
    const btn = box.querySelector('.b-uf-btn');
    const limit = () => parseFloat(getComputedStyle(box).getPropertyValue('--uf-h')) || 220;
    const fits = () => body.scrollHeight <= limit() + 24;
    const set = (open) => {
      box.classList.toggle('is-open', open);
      body.style.maxHeight = open ? body.scrollHeight + 'px' : '';
      if (btn) { btn.setAttribute('aria-expanded', String(open)); btn.querySelector('span').textContent = open ? btn.dataset.less : btn.dataset.more; }
    };
    const check = () => {
      const short = fits();
      box.classList.toggle('is-short', short);
      if (btn) btn.hidden = short;
      if (box.classList.contains('is-open')) body.style.maxHeight = body.scrollHeight + 'px';
    };
    box.classList.add('is-js');
    check();
    if ('ResizeObserver' in window) new ResizeObserver(check).observe(body);
    if (box.dataset.unfold === 'hover' && matchMedia('(hover: hover)').matches) {
      box.addEventListener('mouseenter', () => set(true));
      box.addEventListener('mouseleave', () => set(false));
    }
    btn?.addEventListener('click', () => {
      const open = !box.classList.contains('is-open');
      set(open);
      if (!open) { const r = box.getBoundingClientRect(); if (r.top < 0) box.scrollIntoView({ block: 'start', behavior: 'smooth' }); }
    });
  }

  // ---- térkép (OpenStreetMap + Leaflet, helyben kiszolgálva; csak hozzájárulás vagy kattintás után)
  const maps = all('[data-map]');
  if (!maps.length) return;
  const base = window.FlowUtil.base;
  const leaflet = () => (window.FlowUtil.lf ??= new Promise((ok, fail) => {
    if (window.L) return ok(window.L);
    const css = document.createElement('link'); css.rel = 'stylesheet'; css.href = new URL('vendor/leaflet/leaflet.css', base).href; document.head.append(css);
    const s = document.createElement('script'); s.src = new URL('vendor/leaflet/leaflet.js', base).href;
    s.onload = () => ok(window.L); s.onerror = fail; document.head.append(s);
  }));
  const pin = '<svg viewBox="0 0 32 42" aria-hidden="true"><path d="M16 41s14-15.2 14-25A14 14 0 0 0 2 16c0 9.8 14 25 14 25z"/><circle cx="16" cy="16" r="5.5" fill="#fff"/></svg>';
  const draw = async (box) => {
    if (box.dataset.mapOn) return;
    box.dataset.mapOn = '1';
    let cfg; try { cfg = JSON.parse(box.dataset.map); } catch { return; }
    let L; try { L = await leaflet(); } catch { box.dataset.mapOn = ''; return; }
    box.classList.add('is-on');
    const el = box.querySelector('.b-map-canvas');
    const map = L.map(el, { scrollWheelZoom: !!cfg.wheel, attributionControl: true, zoomControl: true }).setView(cfg.c, cfg.z);
    map.attributionControl.setPrefix('<a href="https://leafletjs.com" target="_blank" rel="noopener">Leaflet</a>');
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>' }).addTo(map);
    const pts = [];
    for (const m of cfg.m || []) {
      const icon = L.divIcon({ className: 'b-map-pin', html: pin, iconSize: [32, 42], iconAnchor: [16, 41], popupAnchor: [0, -36] });
      const mk = L.marker([m.lat, m.lng], { icon, title: m.t || '', alt: m.t || '', keyboard: true }).addTo(map);
      const c = m.c || cfg.ac;
      if (c) mk.getElement()?.style.setProperty('--pin', c);
      if (m.t || m.x) {
        const pop = document.createElement('div'); pop.className = 'b-map-pop';
        if (m.t) pop.append(Object.assign(document.createElement('strong'), { textContent: m.t }));
        if (m.x) pop.append(Object.assign(document.createElement('p'), { textContent: m.x }));
        mk.bindPopup(pop);
        if (m.o) mk.openPopup();
      }
      pts.push([m.lat, m.lng]);
    }
    if (cfg.fit && pts.length > 1) map.fitBounds(pts, { padding: [40, 40], maxZoom: cfg.z });
    if ('ResizeObserver' in window) new ResizeObserver(() => map.invalidateSize()).observe(el);
  };
  const allowed = () => !document.getElementById('flow-consent') || !!window.FlowConsent?.has('marketing');
  for (const box of maps) {
    if (!once(box, 'mapReady')) continue;
    box.querySelector('.b-map-load')?.addEventListener('click', () => draw(box));
    if (allowed() || window.self !== window.top) {
      const io = new IntersectionObserver((ents) => { if (ents[0].isIntersecting) { io.disconnect(); draw(box); } }, { rootMargin: '300px 0px' });
      io.observe(box);
    }
  }
  if (!window.FlowUtil.bound) {
    window.FlowUtil.bound = true;
    document.addEventListener('flowconsent', () => { if (allowed()) document.querySelectorAll('[data-map]').forEach((b) => draw(b)); });
  }
};
window.FlowUtil.base = new URL('.', document.currentScript?.src || location.origin + '/assets/theme.js');
window.FlowUtil();

/* Időpontfoglalás: a booking.js csak akkor töltődik be, ha az oldalon foglaló blokk vagy foglaláskezelő van. */
(() => {
  const src = document.currentScript?.dataset.lazyBooking || new URL('pro/booking.js', document.currentScript?.src || location.origin + '/assets/theme.js').href;
  let loading = null;
  const stub = (root = document) => {
    if (!root.matches?.('[data-booking],[data-booking-manage]') && !root.querySelector('[data-booking],[data-booking-manage]')) return;
    if (window.FlowBooking !== stub) { window.FlowBooking(root); return; }
    loading ??= new Promise((ok) => {
      const s = document.createElement('script');
      s.src = src; s.async = true; s.onload = ok;
      document.head.append(s);
    });
    loading.then(() => { if (window.FlowBooking !== stub) window.FlowBooking(root); });
  };
  window.FlowBooking = stub;
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => stub());
  else stub();
})();

/* Tudásbázis: a kb.js csak a tudásbázis oldalain és elemeinél töltődik be. */
(() => {
  const src = document.currentScript?.dataset.lazyKb || new URL('pro/kb.js', document.currentScript?.src || location.origin + '/assets/theme.js').href;
  let loading = null;
  const run = () => {
    if (!document.querySelector('.kb')) return;
    loading ??= new Promise((ok) => {
      const s = document.createElement('script');
      s.src = src; s.async = true; s.onload = ok;
      document.head.append(s);
    });
    loading.then(() => window.FlowKb?.());
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run);
  else run();
})();

/* A lustán betöltött szkriptek (booking/kb/shop) címét a page.php adja verzióval (?v=…): a .js fájlok
   egy évig gyorsítótárazhatók, verzió nélkül frissítés után is a régi maradna a böngészőben. */
/* Webáruház: a shop.js csak termékkártyák / termékoldal esetén töltődik be (élő ár és készlet, változatválasztó). */
(() => {
  const src = document.currentScript?.dataset.lazyShop || new URL('pro/shop.js', document.currentScript?.src || location.origin + '/assets/theme.js').href;
  let loading = null;
  const run = () => {
    if (document.documentElement.classList.contains('flow-editing') || !document.querySelector('[data-sh-pid],[data-sh-product],[data-sh-autosubmit],[data-sh-cart],[data-sh-cart-page],[data-sh-checkout-page],[data-sh-withdraw],[data-sh-pay-retry]')) return;
    loading ??= new Promise((ok) => {
      const s = document.createElement('script');
      s.src = src; s.async = true; s.onload = ok;
      document.head.append(s);
    });
    loading.then(() => window.FlowShop?.());
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run);
  else run();
})();

// ==== 0.63: interaktív kártyák, egyoldalas navigáció, jelölőpontok, grafikon, 3D körhinta, rajzolódó SVG ====
window.FlowExtra = (root = document) => {
  const once = (n, k) => (n.dataset[k] ? false : (n.dataset[k] = '1'));
  const all = (sel) => { const l = [...root.querySelectorAll(sel)]; if (root.matches?.(sel)) l.push(root); return l; };
  const doc = root.ownerDocument || document;
  const win = doc.defaultView || window;
  const reduce = win.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const editing = doc.documentElement.classList.contains('flow-editing');
  const seen = (el, fn, opts = { threshold: 0.25 }) => {
    if (!('IntersectionObserver' in win)) { fn(); return; }
    const io = new win.IntersectionObserver((es) => { if (es.some((e) => e.isIntersecting)) { io.disconnect(); fn(); } }, opts);
    io.observe(el);
  };

  // ---- interaktív kártyák: egyszerre egy kártya nyitva; Esc és a bezárás gomb visszacsukja
  for (const box of all('[data-icards]')) {
    if (!once(box, 'icReady')) continue;
    const expand = box.classList.contains('b-ic--expand');
    const close = (it, focus) => {
      if (!it) return;
      it.classList.remove('is-open');
      const det = box.querySelector('#' + CSS.escape(it.querySelector('.b-ic-card').getAttribute('aria-controls')));
      det.hidden = true;
      if (det.parentElement !== it) { const row = det.parentElement; it.append(det); row.remove(); }
      const card = it.querySelector('.b-ic-card');
      card.setAttribute('aria-expanded', 'false');
      if (focus) card.focus();
    };
    box.addEventListener('click', (ev) => {
      const card = ev.target.closest('.b-ic-card');
      const x = ev.target.closest('.b-ic-close');
      if (x) { close(x.closest('.b-ic-item'), true); return; }
      if (!card) return;
      const it = card.closest('.b-ic-item');
      const was = it.classList.contains('is-open');
      close(box.querySelector('.b-ic-item.is-open'), false);
      if (was) return;
      it.classList.add('is-open');
      const det = it.querySelector('.b-ic-detail');
      if (expand) {
        // a részletek a kártya sora alá, teljes szélességben kerülnek (a többi kártya a helyén marad)
        const items = [...box.querySelectorAll(':scope .b-ic-grid > .b-ic-item')];
        let last = it;
        for (const o of items.slice(items.indexOf(it) + 1)) { if (Math.abs(o.offsetTop - it.offsetTop) < 4) last = o; else break; }
        const row = Object.assign(doc.createElement('li'), { className: 'b-ic-row' });
        row.append(det);
        last.after(row);
      }
      det.hidden = false;
      card.setAttribute('aria-expanded', 'true');
      det.querySelector('.b-ic-close').focus({ preventScroll: true });
      if (expand) {
        const r = det.getBoundingClientRect();
        if (r.top < 0 || r.bottom > win.innerHeight) det.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'nearest' });
      }
    });
    box.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') close(box.querySelector('.b-ic-item.is-open'), true); });
  }

  // ---- egyoldalas navigáció: pontok a horgonyokhoz, görgetéskövetés, eltolással görgetés
  for (const nav of all('[data-onepage]')) {
    if (!once(nav, 'opReady')) continue;
    const list = nav.querySelector('.b-op-list');
    const off = Number(nav.dataset.offset) || 0;
    doc.documentElement.style.setProperty('--anc-off', off + 'px');
    if (nav.hasAttribute('data-auto')) {
      const style = [...nav.classList].find((c) => c.startsWith('b-op--'))?.slice(6) || 'dots';
      const ancs = [...doc.querySelectorAll('.b-anc[id]')];
      ancs.forEach((a, i) => {
        const hd = a.querySelector('h1,h2,h3,.b-pr-title,.b-ic-title');
        const label = (a.dataset.label || hd?.textContent || a.id.replace(/[-_]+/g, ' ')).trim().slice(0, 60);
        const li = doc.createElement('li');
        const link = Object.assign(doc.createElement('a'), { className: 'b-op-link', href: '#' + a.id });
        const mark = Object.assign(doc.createElement('span'), { className: 'b-op-mark' });
        mark.setAttribute('aria-hidden', 'true');
        mark.append(style === 'numbers' ? Object.assign(doc.createElement('span'), { className: 'b-op-num', textContent: String(i + 1).padStart(2, '0') })
          : Object.assign(doc.createElement('span'), { className: 'b-op-dot' }));
        link.append(mark, Object.assign(doc.createElement('span'), { className: 'b-op-label', textContent: label }));
        li.append(link);
        list.append(li);
      });
      if (!ancs.length && editing) list.append(Object.assign(doc.createElement('li'), { className: 'b-op-empty', textContent: 'Itt jelennek meg az oldal horgonyai (Beállítások → Horgony bármelyik elemnél). A kész oldalon az oldal szélén lebeg.' }));
    }
    const links = [...nav.querySelectorAll('.b-op-link')];
    const targets = links.map((l) => doc.getElementById(decodeURIComponent(l.hash.slice(1))));
    if (editing) { links[0]?.classList.add('is-active'); continue; }
    links.forEach((l, i) => l.addEventListener('click', (ev) => {
      const t = targets[i];
      if (!t) return;
      ev.preventDefault();
      win.scrollTo({ top: t.getBoundingClientRect().top + win.scrollY - off, behavior: reduce ? 'auto' : 'smooth' });
      history.replaceState(null, '', '#' + t.id);
    }));
    let queued = false;
    const spy = () => {
      queued = false;
      const line = off + win.innerHeight * 0.3;
      let cur = -1;
      targets.forEach((t, i) => { if (t && t.getBoundingClientRect().top <= line) cur = i; });
      if (cur < 0 && targets[0]) cur = 0;
      links.forEach((l, i) => { const on = i === cur; l.classList.toggle('is-active', on); if (on) l.setAttribute('aria-current', 'true'); else l.removeAttribute('aria-current'); });
    };
    win.addEventListener('scroll', () => { if (!queued) { queued = true; win.requestAnimationFrame(spy); } }, { passive: true });
    win.addEventListener('resize', spy, { passive: true });
    spy();
  }

  // ---- jelölőpontok: kattintásra nyíló buborék (érintőképernyőn rámutatásnál is); kívül kattintva bezárul
  for (const box of all('[data-hots]')) {
    if (!once(box, 'hotReady')) continue;
    const mode = box.classList.contains('b-hot-tr-click') ? 'click' : (box.classList.contains('b-hot-tr-hover') ? 'hover' : 'always');
    if (mode === 'always' || editing) continue;
    const touch = win.matchMedia('(hover: none)').matches;
    if (mode === 'hover' && !touch) continue;
    const set = (spot, on) => { spot.classList.toggle('is-open', on); spot.querySelector('.b-hot-pin')?.setAttribute('aria-expanded', on ? 'true' : 'false'); };
    box.addEventListener('click', (ev) => {
      const pin = ev.target.closest('.b-hot-pin');
      if (!pin) return;
      const spot = pin.closest('.b-hot-spot');
      const on = !spot.classList.contains('is-open');
      box.querySelectorAll('.b-hot-spot.is-open').forEach((s) => set(s, false));
      set(spot, on);
    });
    doc.addEventListener('click', (ev) => { if (!box.contains(ev.target)) box.querySelectorAll('.b-hot-spot.is-open').forEach((s) => set(s, false)); });
    box.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') box.querySelectorAll('.b-hot-spot.is-open').forEach((s) => { set(s, false); s.querySelector('.b-hot-pin').focus(); }); });
  }

  // ---- grafikon: felépülés, amikor láthatóvá válik; buborék az értékkel
  for (const ch of all('[data-chart]')) {
    if (!once(ch, 'chReady')) continue;
    if (ch.classList.contains('b-ch-anim') && !reduce && !editing) {
      ch.classList.add('is-armed');
      seen(ch, () => win.requestAnimationFrame(() => ch.classList.add('is-in')));
    }
    const plot = ch.querySelector('.b-ch-plot');
    const tip = ch.querySelector('.b-ch-tip');
    // keskeny helyen (pl. oszlopban) a feliratok ne zsugorodjanak olvashatatlanná
    const svgEl = ch.querySelector('.b-ch-svg');
    if (svgEl && 'ResizeObserver' in win) {
      const vbw = svgEl.viewBox.baseVal?.width || 640;
      new win.ResizeObserver(() => { const w = svgEl.clientWidth; if (w) svgEl.style.setProperty('--ch-k', Math.max(1, Math.min(1.6, vbw / w)).toFixed(2)); }).observe(svgEl);
    }
    if (!plot || !tip) continue;
    const show = (m) => {
      const pr = plot.getBoundingClientRect(), r = m.getBoundingClientRect();
      tip.textContent = m.dataset.tip;
      tip.hidden = false;
      tip.style.left = (r.left + r.width / 2 - pr.left) + 'px';
      tip.style.top = (r.top - pr.top) + 'px';
    };
    plot.addEventListener('pointerover', (ev) => { const m = ev.target.closest('.b-ch-mark'); if (m) show(m); });
    plot.addEventListener('pointerout', (ev) => { if (ev.target.closest('.b-ch-mark')) tip.hidden = true; });
    plot.addEventListener('focusin', (ev) => { const m = ev.target.closest('.b-ch-mark'); if (m) show(m); });
    plot.addEventListener('focusout', () => { tip.hidden = true; });
    // a <title> buborék ne jelenjen meg a saját mellett
    plot.querySelectorAll('.b-ch-mark > title').forEach((t) => t.remove());
  }

  // ---- 3D körhinta: a középső kép elöl; nyilak, pöttyök, billentyűk, húzás, automatikus lapozás
  for (const fc of all('[data-flipc]')) {
    if (!once(fc, 'fcReady')) continue;
    const stage = fc.querySelector('.b-fc-stage');
    const items = [...fc.querySelectorAll('.b-fc-item')];
    const n = items.length;
    const loop = fc.hasAttribute('data-loop') && n > 2;
    const prev = fc.querySelector('.b-fc-prev'), next = fc.querySelector('.b-fc-next');
    const dotsBox = fc.querySelector('.b-fc-dots');
    let cur = Math.min(n - 1, Number(fc.dataset.start) || 0);
    const dots = [];
    if (dotsBox && n > 1) {
      dotsBox.hidden = false;
      items.forEach((_, i) => {
        const d = Object.assign(doc.createElement('button'), { type: 'button', className: 'b-fc-dot' });
        d.setAttribute('aria-label', `${i + 1}. kép`);
        d.addEventListener('click', () => go(i));
        dotsBox.append(d); dots.push(d);
      });
    }
    const go = (i) => {
      cur = loop ? (i + n) % n : Math.max(0, Math.min(n - 1, i));
      items.forEach((it, k) => {
        let o = k - cur;
        if (loop) { if (o > n / 2) o -= n; if (o < -n / 2) o += n; }
        const a = Math.min(Math.abs(o), 4);
        it.style.setProperty('--o', String(Math.max(-4, Math.min(4, o))));
        it.style.setProperty('--a', String(a));
        it.style.setProperty('--s', String(Math.sign(o)));
        it.classList.toggle('is-active', o === 0);
        it.classList.toggle('is-far', Math.abs(o) > 3);
        it.setAttribute('aria-hidden', o === 0 ? 'false' : 'true');
        it.querySelectorAll('a').forEach((x) => { x.tabIndex = o === 0 ? 0 : -1; });
      });
      dots.forEach((d, k) => { d.classList.toggle('is-active', k === cur); d.setAttribute('aria-current', k === cur ? 'true' : 'false'); });
      if (prev) prev.disabled = !loop && cur === 0;
      if (next) next.disabled = !loop && cur === n - 1;
    };
    fc.classList.add('is-ready');
    if (prev && n > 1) { prev.hidden = false; prev.addEventListener('click', () => go(cur - 1)); }
    if (next && n > 1) { next.hidden = false; next.addEventListener('click', () => go(cur + 1)); }
    go(cur);
    // nem középső képre kattintva oda lapoz (a link csak a középsőn nyílik meg)
    stage.addEventListener('click', (ev) => {
      const it = ev.target.closest('.b-fc-item');
      if (!it || it.classList.contains('is-active') || moved) { if (moved) ev.preventDefault(); return; }
      ev.preventDefault();
      go(Number(it.dataset.i));
    });
    stage.addEventListener('keydown', (ev) => {
      if (ev.key === 'ArrowLeft') { ev.preventDefault(); go(cur - 1); }
      if (ev.key === 'ArrowRight') { ev.preventDefault(); go(cur + 1); }
    });
    let x0 = null, moved = false;
    stage.addEventListener('pointerdown', (ev) => { if (ev.button !== 0) return; x0 = ev.clientX; moved = false; });
    stage.addEventListener('pointermove', (ev) => {
      if (x0 === null) return;
      const dx = ev.clientX - x0;
      if (Math.abs(dx) > 8) { moved = true; stage.classList.add('is-drag'); }
      if (Math.abs(dx) > 60) { go(cur + (dx < 0 ? 1 : -1)); x0 = ev.clientX; }
    });
    const end = () => { x0 = null; stage.classList.remove('is-drag'); setTimeout(() => { moved = false; }, 0); };
    stage.addEventListener('pointerup', end); stage.addEventListener('pointercancel', end); stage.addEventListener('pointerleave', end);
    stage.addEventListener('dragstart', (ev) => ev.preventDefault());
    const sec = Number(fc.dataset.auto) || 0;
    if (sec && !reduce && !editing && n > 1) {
      let paused = false;
      fc.addEventListener('pointerenter', () => { paused = true; }); fc.addEventListener('pointerleave', () => { paused = false; });
      fc.addEventListener('focusin', () => { paused = true; }); fc.addEventListener('focusout', () => { paused = false; });
      win.setInterval(() => { if (!paused && !doc.hidden) go(loop || cur < n - 1 ? cur + 1 : 0); }, sec * 1000);
    }
  }

  // ---- rajzolódó SVG
  for (const sd of all('[data-svgd]')) {
    if (!once(sd, 'sdReady')) continue;
    if (reduce) continue;
    const parts = [...sd.querySelectorAll('.b-sd-svg > *')];
    if (sd.classList.contains('b-sd-stagger') && parts.length > 1) {
      const t = parseFloat(win.getComputedStyle(sd).getPropertyValue('--sd-t')) || 3;
      const each = t / parts.length;
      parts.forEach((p, i) => {
        p.style.transitionDuration = `${Math.max(0.3, each * 1.6).toFixed(2)}s, .8s, .8s`;
        p.style.transitionDelay = `${(i * each).toFixed(2)}s, ${(t * 0.85).toFixed(2)}s, 0s`;
        if (sd.classList.contains('b-sd--loop')) p.style.animationDelay = `${(i * each * 0.5).toFixed(2)}s`;
      });
    }
    sd.classList.add('is-armed');
    if (sd.classList.contains('b-sd--view')) {
      if (editing) win.setTimeout(() => sd.classList.add('is-in'), 300);
      else seen(sd, () => win.requestAnimationFrame(() => sd.classList.add('is-in')), { threshold: 0.35 });
    } else if (sd.classList.contains('b-sd--scroll')) {
      let q = false;
      const upd = () => {
        q = false;
        const r = sd.getBoundingClientRect(), vh = win.innerHeight;
        const p = Math.max(0, Math.min(1, (vh - r.top) / (vh * 0.6 + r.height * 0.4)));
        sd.style.setProperty('--sd-p', p.toFixed(3));
        if (p >= 0.999) sd.classList.add('is-in'); else sd.classList.remove('is-in');
      };
      win.addEventListener('scroll', () => { if (!q) { q = true; win.requestAnimationFrame(upd); } }, { passive: true });
      upd();
    }
  }
};
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => window.FlowExtra());
else window.FlowExtra();
