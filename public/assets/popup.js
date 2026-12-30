/* FlowCMS – felugró ablakok (Popups). Csak akkor töltődik be, ha az oldalon van felugró ablak.
 * A szerver már kiszűrte a kikapcsolt, lejárt és más oldalra szánt ablakokat; itt dől el
 * a kezdő időpont, a hét napja, a napi idősáv (a webhely időzónájában), az eszköz, a kiváltó esemény
 * és a gyakoriság. A számláló a böngészőben marad (localStorage / sessionStorage), sütit nem használ. */
(() => {
  const KEY = 'flowPopups';
  const load = () => { try { return JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch { return {}; } };
  const save = (o) => { try { localStorage.setItem(KEY, JSON.stringify(o)); } catch { /* privát mód */ } };
  const seenSession = (id) => { try { return sessionStorage.getItem(KEY + ':' + id) === '1'; } catch { return false; } };
  const markSession = (id) => { try { sessionStorage.setItem(KEY + ':' + id, '1'); } catch { /* privát mód */ } };
  const DAYS = { Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6, Sun: 7 };

  /** A hét napja (1 = hétfő) és az óra:perc a webhely időzónájában. */
  const zoned = (tz) => {
    let parts;
    try {
      parts = new Intl.DateTimeFormat('en-GB', { timeZone: tz, weekday: 'short', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(new Date());
    } catch {
      parts = new Intl.DateTimeFormat('en-GB', { weekday: 'short', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(new Date());
    }
    const get = (t) => parts.find((p) => p.type === t)?.value || '';
    return { day: DAYS[get('weekday')] || 0, hm: get('hour').padStart(2, '0') + ':' + get('minute') };
  };

  const scheduled = (c) => {
    const now = Date.now();
    if (c.from && now < c.from) return false;
    if (c.to && now >= c.to) return false;
    if (!c.days.length && !c.tFrom && !c.tTo) return true;
    const z = zoned(c.tz);
    if (c.days.length && !c.days.includes(z.day)) return false;
    if (c.tFrom || c.tTo) {
      const a = c.tFrom || '00:00', b = c.tTo || '24:00';
      if (a <= b ? !(z.hm >= a && z.hm < b) : !(z.hm >= a || z.hm < b)) return false; // éjfélen átnyúló sáv is
    }
    return true;
  };
  const mobile = () => window.matchMedia('(max-width: 767px)').matches;
  const deviceOk = (c) => c.device === 'all' || (c.device === 'mobile') === mobile();
  const freqOk = (c) => {
    const rec = load()[c.id];
    switch (c.freq) {
      case 'always': return true;
      case 'once': return !rec;
      case 'days': return !rec || Date.now() - rec.last >= c.freqDays * 86400000;
      default: return !seenSession(c.id);
    }
  };
  const remember = (c) => {
    const all = load();
    all[c.id] = { n: (all[c.id]?.n || 0) + 1, last: Date.now() };
    save(all);
    markSession(c.id);
  };

  // modális ablak (elsötétített háttérrel) egyszerre egy lehet; a háttér nélküli (sarok, sáv) mellette is megnyílhat
  let current = null, lastFocus = null;
  const open_ = new Set(), queue = [], timers = new WeakMap();
  const modal = (el) => !el.classList.contains('fp-bd-none');
  const focusables = (el) => [...el.querySelectorAll('a[href],button:not([disabled]),input:not([disabled]):not([type=hidden]),select,textarea,[tabindex]:not([tabindex="-1"])')]
    .filter((n) => n.offsetParent !== null);

  function open(el, c, auto) {
    if (open_.has(el)) return;
    if (current && (auto || modal(el))) {
      if (auto) { if (!queue.includes(el)) queue.push(el); return; } // a nyitott ablak bezárása után következik
      close(current);
    }
    open_.add(el);
    el.hidden = false;
    void el.offsetWidth; // az animáció a rejtett állapotból induljon
    el.classList.add('is-open');
    const box = el.querySelector('.fp-box');
    if (modal(el)) {
      current = el;
      lastFocus = document.activeElement;
      document.documentElement.classList.add('fp-lock');
      setTimeout(() => box.focus({ preventScroll: true }), 60); // a Tab innen az első gombra lép
    }
    window.dispatchEvent(new Event('resize')); // a rejtve indult elemek (csúszka, térkép) méretezzék újra magukat
    if (auto) remember(c);
    if (c.autoClose > 0) timers.set(el, setTimeout(() => close(el), c.autoClose * 1000));
  }

  function close(el) {
    if (!el || !open_.has(el)) return;
    open_.delete(el);
    el.classList.remove('is-open');
    clearTimeout(timers.get(el));
    const done = () => { if (!el.classList.contains('is-open')) el.hidden = true; };
    if (el.classList.contains('fp-anim-none') || window.matchMedia('(prefers-reduced-motion: reduce)').matches) done(); else setTimeout(done, 380);
    // a beágyazott videó ne szóljon tovább
    for (const f of el.querySelectorAll('iframe')) { const s = f.src; f.src = 'about:blank'; f.src = s; }
    for (const m of el.querySelectorAll('video,audio')) m.pause();
    if (current === el) {
      current = null;
      document.documentElement.classList.remove('fp-lock');
      if (lastFocus && document.contains(lastFocus)) lastFocus.focus?.({ preventScroll: true });
      const next = queue.shift();
      if (next) setTimeout(() => { const p = popups.get(next.id.slice(6)); if (p && freqOk(p[1])) open(p[0], p[1], true); }, 700);
    }
  }

  function arm(el, c) {
    const fire = () => { if (scheduled(c) && deviceOk(c) && freqOk(c)) open(el, c, true); };
    switch (c.trigger) {
      case 'load': fire(); break;
      case 'delay': setTimeout(fire, c.delay * 1000); break;
      case 'scroll': {
        const on = () => {
          const max = document.documentElement.scrollHeight - innerHeight;
          if (max <= 0 || (scrollY / max) * 100 >= c.scroll) { removeEventListener('scroll', on); fire(); }
        };
        addEventListener('scroll', on, { passive: true });
        on();
        break;
      }
      case 'exit': {
        const start = Date.now();
        let fired = false;
        const go = () => { if (!fired && Date.now() - start > 2500) { fired = true; fire(); } };
        document.addEventListener('mouseout', (e) => { if (!e.relatedTarget && e.clientY <= 0) go(); });
        // érintőképernyőn: gyors visszagörgetés az oldal tetejére
        let lastY = scrollY, lastT = Date.now(), maxY = 0;
        addEventListener('scroll', () => {
          const y = scrollY, t = Date.now();
          maxY = Math.max(maxY, y);
          if (mobile() && maxY > 400 && lastY - y > 120 && t - lastT < 250) go();
          lastY = y; lastT = t;
        }, { passive: true });
        break;
      }
      case 'idle': {
        let t = 0;
        const reset = () => { clearTimeout(t); t = setTimeout(() => { for (const ev of evs) removeEventListener(ev, reset); fire(); }, c.idle * 1000); };
        const evs = ['mousemove', 'keydown', 'scroll', 'touchstart', 'click'];
        for (const ev of evs) addEventListener(ev, reset, { passive: true });
        reset();
        break;
      }
      default: break; // 'click': csak linkről
    }
  }

  const popups = new Map();
  for (const el of document.querySelectorAll('.flow-popup[data-popup]')) {
    let c;
    try { c = JSON.parse(el.dataset.popup); } catch { continue; }
    popups.set(String(c.id), [el, c]);
    el.querySelector('[data-popup-backdrop]')?.addEventListener('click', () => { if (c.closeOverlay) close(el); });
    // a pozicionáló réteg is a háttérhez tartozik (sarok- és sávelrendezésnél ide esik a kattintás)
    el.addEventListener('click', (e) => { if (e.target === el && c.closeOverlay) close(el); });
    arm(el, c);
  }

  // #popup-12 link: megnyitja (a gyakoriságtól és az időzítéstől függetlenül); #bezar: bezárja
  document.addEventListener('click', (e) => {
    const closer = e.target.closest('[data-popup-close], .flow-popup a[href="#bezar"], .flow-popup a[href="#close"]');
    if (closer) { e.preventDefault(); close(closer.closest('.flow-popup')); return; }
    const a = e.target.closest('a[href*="#popup-"]');
    if (!a) return;
    const m = a.getAttribute('href').match(/#popup-(\d+)$/);
    if (!m || !popups.has(m[1])) return;
    e.preventDefault();
    const [el, c] = popups.get(m[1]);
    open(el, c, false);
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && open_.size) { close(current || [...open_].pop()); return; }
    if (!current) return;
    if (e.key === 'Tab') {
      const f = focusables(current.querySelector('.fp-box'));
      if (!f.length) { e.preventDefault(); return; }
      if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
      else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
    }
  });
  const hash = location.hash.match(/^#popup-(\d+)$/);
  if (hash && popups.has(hash[1])) { const [el, c] = popups.get(hash[1]); open(el, c, false); }

  window.FlowPopup = {
    open: (id) => { const p = popups.get(String(id)); if (p) open(p[0], p[1], false); },
    close: (id) => close(id ? popups.get(String(id))?.[0] : (current || [...open_].pop())),
  };
})();
