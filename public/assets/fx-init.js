// A <head>-ben, blokkolóan fut (nagyon kicsi): még az első kirajzolás előtt jelzi, hogy
// az animációk aktívak, így a beúszó elemek nem villannak fel animáció előtt.
(() => {
  if (!('IntersectionObserver' in window) || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  const html = document.documentElement;
  html.classList.add('fx-on');
  // Biztonsági háló: ha a theme.js valamiért nem fut le, ne maradjon rejtve a tartalom.
  addEventListener('load', () => setTimeout(() => { if (!html.classList.contains('fx-ready')) html.classList.remove('fx-on'); }, 1500));
})();
