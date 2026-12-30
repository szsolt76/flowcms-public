/*
 * A weboldal / egy oldal hátterének osztályai és CSS-változói – ugyanaz, mint a szerveren (SiteStyle::classes / css).
 * A Megjelenés → Weboldal és az oldalszerkesztő élő előnézete használja (CSSOM, a CSP nem enged inline stílust).
 */
(() => {
  'use strict';
  const URL_RE = /^(\/uploads\/[A-Za-z0-9/._-]+|https:\/\/[A-Za-z0-9.-]+(\/[A-Za-z0-9/._~%+=&-]*)?)$/;
  const num = (v, d) => (v === '' || v === undefined || v === null || Number.isNaN(Number(v)) ? d : Number(v));
  function background(s) {
    if (s.bgType === 'color' && s.bgColor) return [s.bgColor, 'none'];
    if (s.bgType === 'gradient' && (s.gradFrom || s.gradTo)) {
      const a = s.gradFrom || '#ffffff', b = s.gradTo || '#ffffff';
      return ['transparent', s.gradKind === 'radial' ? `radial-gradient(circle at center, ${a}, ${b})` : `linear-gradient(${s.gradAngle || 180}deg, ${a}, ${b})`];
    }
    if (s.bgType === 'image' && URL_RE.test(s.bgImage || '')) return [s.bgColor || 'transparent', `url("${s.bgImage}")`];
    return null;
  }
  // csak a háttérhez tartozó osztályok
  function classes(s) {
    const bg = background(s);
    if (!bg) return [];
    const c = ['site-has-bg'];
    if (bg[1] !== 'none') {
      c.push('site-bg-layer');
      if (s.bgType === 'gradient') c.push('site-bg-grad');
      else { c.push(`site-bg-${s.bgSize || 'cover'}`, `site-bgp-${s.bgPos || 'center'}`); if (s.bgFixed) c.push('site-bg-fixed'); }
      if (s.bgMask && s.bgMask !== 'none') c.push(`site-bgm-${s.bgMask}`);
      if (num(s.bgBlur, 0) > 0) c.push('site-bg-blur');
    }
    if (num(s.ovOpacity, 0) > 0 || (s.pattern && s.pattern !== 'none')) c.push('site-bg-ov');
    if (s.pattern && s.pattern !== 'none') c.push(`site-pat-${s.pattern}`);
    return c;
  }
  function vars(s) {
    const bg = background(s);
    const o = num(s.bgOpacity, 100), bl = num(s.bgBlur, 0), ov = num(s.ovOpacity, 0);
    return {
      '--site-bg-c': bg ? bg[0] : null,
      '--site-bg-i': bg ? bg[1] : null,
      '--site-bg-o': bg && o < 100 ? String(o / 100) : null,
      '--site-bg-f': bg && bl > 0 ? `blur(${bl}px)` : null,
      '--site-ov': bg && ov > 0 ? `color-mix(in srgb, ${s.ovColor || '#000000'} ${ov}%, transparent)` : null,
      '--site-pat-c': bg && s.pattern && s.pattern !== 'none' && s.patColor ? s.patColor : null,
    };
  }
  const BG_CLASS = /^site-(has-bg|bg-|bgp-|bgm-|pat-)/;
  // a háttér alkalmazása egy <body> elemre (a többi osztály marad)
  function apply(body, s) {
    if (!body) return;
    for (const c of [...body.classList]) if (BG_CLASS.test(c)) body.classList.remove(c);
    body.classList.add(...classes(s));
    for (const [k, v] of Object.entries(vars(s))) (v === null ? body.style.removeProperty(k) : body.style.setProperty(k, v));
  }
  window.FlowSiteBg = { URL_RE, background, classes, vars, apply };
})();
