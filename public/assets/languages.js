// Admin → Nyelvek: sor hozzáadása / eltávolítása.
(() => {
  const rows = document.getElementById('lang-rows');
  const preset = document.getElementById('lang-preset');
  const tpl = document.getElementById('lang-row');
  if (!rows || !preset || !tpl) return;
  const syncRadio = (tr) => {
    const code = tr.querySelector('.lang-code');
    const radio = tr.querySelector('input[type=radio]');
    const upd = () => { radio.value = code.value.trim().toLowerCase(); };
    code.addEventListener('input', upd);
    upd();
  };
  rows.querySelectorAll('tr').forEach(syncRadio);
  preset.addEventListener('change', () => {
    const v = preset.value;
    if (!v) return;
    const tr = tpl.content.firstElementChild.cloneNode(true);
    const code = tr.querySelector('.lang-code');
    const name = tr.querySelector('input[name="name[]"]');
    if (v !== '*') {
      code.value = v;
      name.value = preset.selectedOptions[0].dataset.name || '';
      preset.selectedOptions[0].disabled = true;
    }
    rows.append(tr);
    syncRadio(tr);
    preset.value = '';
    (v === '*' ? code : name).focus();
  });
  rows.addEventListener('click', (ev) => {
    const btn = ev.target.closest('.js-lang-remove');
    if (!btn) return;
    const tr = btn.closest('tr');
    const code = tr.querySelector('.lang-code').value;
    const opt = [...preset.options].find((o) => o.value === code);
    if (opt) opt.disabled = false;
    tr.remove();
  });
})();
