// MAISOM site script: header state, menus, product photo thumbnails and full-screen view, product preselect from ?product=,
// AJAX inquiry form.
(() => {
  const root = document.documentElement;
  root.classList.add('js'); // CSS hands menu control from :focus-within/:hover to the toggles below

  const header = document.querySelector('[data-header]');
  if (header) {
    const onScroll = () => header.classList.toggle('is-scrolled', window.scrollY > 8);
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
  }

  // Disclosure buttons: the mobile menu panel, the product mega menu, the language list.
  const menuBtn = document.querySelector('[data-menu-toggle]');
  const megaBtn = document.querySelector('[data-mega-toggle]');
  const langBtn = document.querySelector('[data-lang-toggle]');
  const isOpen = (btn) => !!btn && btn.getAttribute('aria-expanded') === 'true';
  const setOpen = (btn, open) => {
    if (!btn) return;
    btn.setAttribute('aria-expanded', String(open));
    if (btn !== menuBtn) return;
    root.classList.toggle('menu-open', open);
    // The open panel covers the page: inert keeps Tab and screen readers out of what lies behind it.
    for (const el of document.body.children) if (el !== header) el.inert = open;
  };
  // Closing the panel also closes what is inside it, so nothing stays open across the 1180px switch.
  const closeAll = () => [menuBtn, megaBtn, langBtn].forEach((btn) => setOpen(btn, false));

  menuBtn?.addEventListener('click', () => (isOpen(menuBtn) ? closeAll() : setOpen(menuBtn, true)));
  megaBtn?.addEventListener('click', () => setOpen(megaBtn, !isOpen(megaBtn)));
  langBtn?.addEventListener('click', () => setOpen(langBtn, !isOpen(langBtn)));

  document.addEventListener('click', (event) => {
    const target = event.target;
    if (target.closest('a')) return closeAll(); // synchronous, so the page can scroll to the link's section
    if (!target.closest('.has-mega')) setOpen(megaBtn, false);
    if (!target.closest('[data-lang]')) setOpen(langBtn, false);
  });

  // Keyboard users who tab out of an open dropdown leave it behind; close it like an outside click.
  [megaBtn, langBtn].forEach((btn) => btn?.parentElement.addEventListener('focusout', (event) => {
    if (event.relatedTarget && !btn.parentElement.contains(event.relatedTarget)) setOpen(btn, false);
  }));

  // Hover opens the products panel too (CSS). Esc shuts it until the pointer leaves or comes back (WCAG 1.4.13).
  const megaItem = megaBtn?.parentElement;
  ['mouseenter', 'mouseleave'].forEach((type) => megaItem?.addEventListener(type, () => megaItem.classList.remove('hover-off')));

  document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    const active = document.activeElement;
    // Return focus to the toggle whose panel is about to hide the focused element.
    const back = isOpen(menuBtn) ? menuBtn : [megaBtn, langBtn].find((btn) => isOpen(btn) && btn.parentElement.contains(active));
    closeAll();
    megaItem?.classList.add('hover-off');
    back?.focus();
  });

  window.matchMedia('(min-width: 1180px)').addEventListener('change', closeAll);

  // ?product=<sub slug> preselects the inquiry dropdown; compared as data, never built into a selector.
  const select = document.getElementById('f-product');
  const wanted = new URLSearchParams(window.location.search).get('product');
  if (select && wanted) {
    const option = Array.from(select.options).find((o) => o.dataset.slug === wanted);
    if (option) option.selected = true;
  }

  // Product photos: a thumbnail brings its photo into the strip, without the page jump its #link would make;
  // swiping or scrolling the strip moves the marker to the thumbnail of the photo in view.
  for (const gallery of document.querySelectorAll('[data-gallery]')) {
    const track = gallery.querySelector('.gallery-track');
    const thumbs = Array.from(gallery.querySelectorAll('.gallery-thumbs a'));
    thumbs.forEach((thumb, i) => thumb.addEventListener('click', (event) => {
      event.preventDefault();
      track.scrollTo({ left: i * track.clientWidth }); // smooth unless the visitor asked for reduced motion (CSS)
    }));
    track.addEventListener('scroll', () => {
      const current = Math.round(track.scrollLeft / track.clientWidth);
      thumbs.forEach((thumb, i) => (i === current ? thumb.setAttribute('aria-current', 'true') : thumb.removeAttribute('aria-current')));
    }, { passive: true });
  }

  // Full screen: a click on the photo in view, or the enlarge button, opens it in the dialog. There the arrows, the arrow
  // keys or a swipe move between photos; a click anywhere else, Esc or the close button closes it, and the strip on the
  // page then shows the photo last seen.
  const lightbox = document.querySelector('.lightbox');
  const stage = document.querySelector('.gallery-track');
  if (lightbox && stage && lightbox.showModal) {
    const track = lightbox.querySelector('.lightbox-track');
    const count = lightbox.querySelector('.lightbox-count');
    const prev = lightbox.querySelector('.lightbox-prev');
    const next = lightbox.querySelector('.lightbox-next');
    const total = track.children.length;
    const at = (strip) => Math.round(strip.scrollLeft / strip.clientWidth);
    const jump = (strip, i) => { // at once, even where the CSS asks for smooth scrolling
      strip.style.scrollBehavior = 'auto';
      strip.scrollLeft = i * strip.clientWidth;
      strip.style.scrollBehavior = '';
    };
    let current = 0;
    const show = () => {
      if (!lightbox.open) return; // a closed dialog has no width to measure
      current = at(track);
      const text = `${current + 1} / ${total}`;
      if (count && count.textContent !== text) count.textContent = text; // a live region: write only what changed
      prev?.setAttribute('aria-disabled', String(current === 0));
      next?.setAttribute('aria-disabled', String(current === total - 1));
    };
    const go = (step) => {
      jump(track, Math.min(Math.max(current + step, 0), total - 1));
      show();
    };
    const open = () => {
      const i = at(stage); // read before the page loses its scrollbar behind the dialog and the strip widens
      lightbox.showModal();
      jump(track, i);
      show();
    };
    stage.addEventListener('click', open);
    document.querySelector('.gallery-zoom')?.addEventListener('click', open);
    track.addEventListener('scroll', show, { passive: true });
    lightbox.addEventListener('click', (event) => {
      if (event.target.closest('.lightbox-prev')) go(-1);
      else if (event.target.closest('.lightbox-next')) go(1);
      else lightbox.close();
    });
    lightbox.addEventListener('keydown', (event) => {
      if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
      event.preventDefault();
      go(event.key === 'ArrowLeft' ? -1 : 1);
    });
    lightbox.addEventListener('close', () => jump(stage, current));
  }

  // The home page slides (扩展 › 轮播图片): the next one every 6 seconds, unless the visitor asks for less motion. The
  // button pauses and restarts them (WCAG 2.2.2); without script the first one stays.
  const slides = document.querySelectorAll('.arch .slide');
  const slidesToggle = document.querySelector('.slides-toggle');
  if (slides.length > 1 && slidesToggle && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    let current = 0;
    let timer = 0;
    const play = () => {
      timer = setInterval(() => {
        slides[current].classList.remove('is-current');
        current = (current + 1) % slides.length;
        slides[current].classList.add('is-current');
      }, 6000);
    };
    slidesToggle.hidden = false;
    slidesToggle.addEventListener('click', () => {
      const paused = !timer;
      if (paused) play();
      else {
        clearInterval(timer);
        timer = 0;
      }
      slidesToggle.classList.toggle('is-paused', !paused);
      slidesToggle.setAttribute('aria-label', paused ? slidesToggle.dataset.labelPause : slidesToggle.dataset.labelPlay);
    });
    play();
  }

  // Forms sent through FormSubmit: the inquiry form, and any 自定义表单 (partials/custom-form.twig).
  for (const form of document.querySelectorAll('form[data-endpoint]')) {
    const status = form.querySelector('[data-status]');
    const button = form.querySelector('[type="submit"]');
    if (!status || !button || !window.fetch) continue; // without fetch the form posts normally

    const label = button.textContent;
    status.hidden = false; // a live region must be rendered (empty, zero height) before a message lands in it
    const show = (state, text, withMailto) => {
      status.dataset.state = state;
      status.textContent = text;
      if (withMailto) {
        const link = document.createElement('a');
        link.href = form.dataset.mailto;
        link.textContent = form.dataset.mailto.replace(/^mailto:/, '');
        status.append(' ', link);
      }
    };

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (button.getAttribute('aria-disabled') === 'true') return; // the first request is still out
      status.textContent = '';
      delete status.dataset.state;
      if (form.elements._honey?.value) { // a bot filled the hidden field: pretend it worked, send nothing
        form.reset();
        show('success', form.dataset.msgSuccess);
        return;
      }
      button.setAttribute('aria-disabled', 'true'); // not disabled: that would throw keyboard focus off the button
      button.textContent = button.dataset.sending;
      let sent = false;
      try {
        const res = await fetch(form.dataset.endpoint, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: JSON.stringify(Object.fromEntries(new FormData(form))),
          signal: AbortSignal.timeout?.(20000), // a stalled request still ends in the error and the email link
        });
        const json = await res.json();
        sent = res.ok && (json.success === true || json.success === 'true');
      } catch {
        // network failure, timeout, or a reply that is not JSON: handled as not sent below
      }
      button.removeAttribute('aria-disabled');
      button.textContent = label;
      if (sent) {
        form.reset();
        show('success', form.dataset.msgSuccess);
      } else {
        show('error', form.dataset.msgError, true);
      }
    });
  }
})();
