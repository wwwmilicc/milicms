// Runs in <head> before the page is drawn, so the menu has its saved width, folded state and order from the first
// frame. Everything it reads is optional: without storage the menu keeps its defaults. admin.js does the rest.
'use strict';
(() => {
  const html = document.documentElement;
  html.classList.add('js');
  // Made ready before its click (admin.js, ahead()): shown as it is, unless it waited over a minute or the menu
  // was changed meanwhile. Then the page is asked for again.
  if (document.prerendering) {
    const kept = () => {
      try {
        return JSON.stringify({ ...localStorage });
      } catch {
        return '';
      }
    };
    const before = kept();
    document.addEventListener('prerenderingchange', () => { if (performance.now() > 60000 || kept() !== before) location.reload(); }, { once: true });
  }
  let s = {};
  try {
    s = JSON.parse(localStorage.getItem('maisom-admin-nav')) || {};
  } catch {
    // storage blocked: defaults
  }
  if (s.collapsed === true) html.dataset.nav = 'collapsed';
  // The width the menu was dragged to. One kept under "width" is from before 3.5, when the menu was far wider and a mere
  // click on its edge kept that: it no longer counts.
  if (Number.isFinite(s.side)) html.style.setProperty('--side', `${Math.min(320, Math.max(120, Math.round(s.side)))}px`);
  // The saved order as CSS order; admin.js then moves the items for real, so Tab follows it too.
  let css = '';
  for (const keys of Object.values(s.order || {})) {
    if (Array.isArray(keys)) keys.forEach((key, i) => { if (/^[\w.-]+$/.test(key)) css += `.nav-item[data-key="${key}"]{order:${i - 1000}}`; });
  }
  // Arriving from a click in the menu, whose marker set off for this page's item at once and may still be on its way: the
  // first frame shows it where it has got to by now (the spring of admin.js, which takes it from there).
  try {
    const { t, at, to } = JSON.parse(sessionStorage.getItem('maisom-admin-nav-move'));
    const s = (Date.now() - t) / 1000;
    if (at && to && s >= 0 && s < 0.4 && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
      const left = (1 + 22 * s) * Math.exp(-22 * s);
      const [x, y, w, h] = ['x', 'y', 'w', 'h'].map((k) => Number(to[k]) + (at[k] - to[k]) * left);
      if ([x, y, w, h].every(Number.isFinite)) {
        html.classList.add('nav-arriving');
        css += `.nav-arriving .nav-indicator{opacity:1;transition:none;transform:translate(${x}px,${y}px);width:${w}px;height:${h}px}`;
      }
    }
  } catch {
    // storage blocked, or no such click: no glide
  }
  if (css) {
    const style = document.createElement('style');
    style.id = 'nav-order';
    style.textContent = css;
    document.head.append(style);
  }
})();
