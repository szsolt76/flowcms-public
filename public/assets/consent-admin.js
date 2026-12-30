// Süti-kezelés admin: élő előnézet a valódi consent.js renderelőjével.
(() => {
  'use strict';
  const form = document.getElementById('consent-form');
  const stage = document.getElementById('consent-stage');
  if (!form || !window.FlowConsent) return;
  let mode = 'banner';

  for (const row of form.querySelectorAll('[data-consent-color]')) {
    const hidden = row.querySelector('input[type=hidden]');
    const pick = window.FlowColor.control({ value: hidden.value, fallback: row.dataset.fallback, label: row.querySelector('span').textContent,
      onInput: (v) => { hidden.value = v; draw(); } });
    row.querySelector('span').after(pick.el);
  }

  function config() {
    const fd = new FormData(form);
    const c = { cats: {}, scripts: [] };
    for (const [k, v] of fd.entries()) {
      const m = k.match(/^consent\[([a-zA-Z]+)\](?:\[([a-z]+)\]\[([a-z]+)\])?$/);
      if (!m) continue;
      if (m[1] === 'cats') { (c.cats[m[2]] ||= {})[m[3]] = v; continue; }
      c[m[1]] = v;
    }
    for (const k of Object.keys(c.cats)) if (!c.cats[k].on) delete c.cats[k];
    for (const k of ['radius', 'btnRadius', 'width', 'animDur', 'policyPage']) c[k] = +c[k];
    c.equalButtons = fd.has('consent[equalButtons]');
    c.animOut = fd.has('consent[animOut]');
    c.animDelay = 0; // az előnézetben nincs késleltetés
    if (c.policyPage > 0) c.policyUrl = '#'; // a kiválasztott oldal címét a weboldal adja (nyelv szerint)
    return c;
  }

  function draw() {
    for (const r of form.querySelectorAll('input[type=range]')) {
      const out = form.querySelector(`[data-val-for="${r.name.slice(8, -1)}"]`);
      if (out) out.textContent = r.value + (r.dataset.unit || '');
    }
    window.FlowConsent.render(config(), { preview: true, mount: stage, prefs: mode === 'prefs' });
  }

  document.querySelectorAll('[data-pv]').forEach((a) => a.addEventListener('click', (ev) => {
    ev.preventDefault(); mode = a.dataset.pv;
    document.querySelectorAll('[data-pv]').forEach((x) => x.toggleAttribute('aria-current', x === a));
    if (mode !== 'banner') document.querySelector('[data-pv]').removeAttribute('aria-current');
    draw();
  }));
  const pageSel = document.getElementById('policy-page');
  const urlRow = form.querySelector('.policy-url');
  pageSel?.addEventListener('change', () => { if (urlRow) urlRow.hidden = pageSel.value !== '0'; });
  document.getElementById('consent-replay')?.addEventListener('click', draw);
  // a mintához tartozó mezők nem befolyásolják az előnézetet
  form.addEventListener('input', (ev) => { if (!ev.target.form || ev.target.form === form) draw(); });
  form.addEventListener('change', draw);
  draw();
})();
