/*
 * FlowCMS színválasztó átlátszósággal. A böngésző saját színválasztója nem kezel átlátszóságot,
 * ezért mellé egy csúszka kerül. Érték: #rrggbb (teljesen fedő) vagy #rrggbbaa.
 *
 *   const c = FlowColor.control({ value: '#2f6fed80', fallback: '#2f6fed', label: 'Háttér', onInput: (v) => … });
 *   parent.append(c.el); c.set('#ffffff');
 */
(() => {
  'use strict';
  const RE = /^#([0-9a-f]{6})([0-9a-f]{2})?$/i;
  const valid = (v) => RE.test(v || '');
  function split(v, fallback = '#000000') {
    const m = RE.exec(v || '') || RE.exec(fallback) || ['', '000000'];
    return { rgb: '#' + m[1].toLowerCase(), a: m[2] ? Math.round(parseInt(m[2], 16) / 2.55) : 100 };
  }
  function join(rgb, a) {
    a = Math.max(0, Math.min(100, Math.round(a)));
    return a >= 100 ? rgb.toLowerCase() : rgb.toLowerCase() + Math.round(a * 2.55).toString(16).padStart(2, '0');
  }
  function control({ value = '', fallback = '#000000', label = 'Szín', onInput = () => {} } = {}) {
    const doc = document;
    const mk = (tag, props) => Object.assign(doc.createElement(tag), props);
    const pick = mk('input', { type: 'color', title: label });
    const range = mk('input', { type: 'range', min: 0, max: 100, step: 1, className: 'fc-alpha', title: 'Átlátszóság (fedettség %)' });
    const pct = mk('span', { className: 'fc-pct' });
    const swatch = mk('span', { className: 'fc-swatch', title: 'Előnézet' });
    const chip = mk('span', { className: 'fc-chip' });
    swatch.append(chip);
    const el = mk('span', { className: 'fc' });
    el.append(pick, swatch, range, pct);
    range.setAttribute('aria-label', `${label} – fedettség`);
    let current = '';
    const show = () => {
      const { rgb, a } = split(current, fallback);
      pick.value = rgb; range.value = String(a);
      pct.textContent = current ? `${a}%` : '–';
      chip.style.setProperty('background', current || fallback);
      range.style.setProperty('--fc-rgb', rgb);
      el.classList.toggle('is-default', !current);
    };
    const emit = () => { current = join(pick.value, Number(range.value)); show(); onInput(current); };
    pick.addEventListener('input', emit);
    range.addEventListener('input', emit);
    const set = (v) => { current = valid(v) ? v.toLowerCase() : ''; show(); };
    set(value);
    return { el, set, get: () => current };
  }
  window.FlowColor = { control, split, join, valid };
})();
