// The menu button of small screens opens and closes the menu; Esc closes it. Without this script the menu stays open.
document.documentElement.classList.add('js');
const toggle = document.querySelector('.menu-toggle');
const menu = document.getElementById('site-nav');
if (toggle && menu) {
  const set = (open) => {
    toggle.setAttribute('aria-expanded', String(open));
    menu.classList.toggle('open', open);
  };
  toggle.addEventListener('click', () => set(toggle.getAttribute('aria-expanded') !== 'true'));
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && menu.classList.contains('open')) {
      set(false);
      toggle.focus();
    }
  });
}

// A section with sections below it (软件产品): in the collapsed menu its arrow opens the list in place. On a wide
// screen its panel opens on hover or focus (site.css); Esc closes it until the pointer or the focus leaves it.
for (const li of document.querySelectorAll('.menu > .has-sub')) {
  const arrow = li.querySelector('.sub-toggle');
  if (arrow) {
    arrow.addEventListener('click', () => {
      const open = !li.classList.contains('open');
      li.classList.toggle('open', open);
      arrow.setAttribute('aria-expanded', String(open));
    });
  }
  li.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape' || getComputedStyle(li.querySelector('.submenu')).position !== 'absolute') return;
    li.classList.add('shut');
    li.querySelector('a').focus();
    e.stopPropagation();
  });
  const reopen = () => li.classList.remove('shut');
  li.addEventListener('mouseleave', reopen);
  li.addEventListener('focusout', (e) => { if (!li.contains(e.relatedTarget)) reopen(); });
}

// A strip of slides (data-slider, the banner of the home page) scrolls by hand or finger and snaps by itself (home.css).
// This adds the buttons: the arrows, a dot for each slide, and every seven seconds the next one, but not while the
// pointer or the focus is on it, the page is hidden, it was paused, or less motion is asked for.
for (const box of document.querySelectorAll('[data-slider]')) {
  const strip = box.querySelector('.slides');
  const slides = [...strip.children];
  const dots = [...box.querySelectorAll('.slider-dots button')];
  if (slides.length < 2) continue;
  const still = matchMedia('(prefers-reduced-motion: reduce)');
  const pause = box.querySelector('.slider-pause');
  let at = 0;
  const go = (k) => {
    at = (k + slides.length) % slides.length;
    strip.scrollTo({ left: slides[at].offsetLeft - slides[0].offsetLeft, behavior: still.matches ? 'auto' : 'smooth' });
  };
  // whichever way it moved, the slide most of which is seen is the one shown
  const eye = new IntersectionObserver((seen) => {
    for (const s of seen) if (s.isIntersecting) at = slides.indexOf(s.target);
    dots.forEach((d, i) => (i === at ? d.setAttribute('aria-current', 'true') : d.removeAttribute('aria-current')));
    slides.forEach((s, i) => (s.inert = i !== at)); // the links of the others are out of sight
  }, { root: strip, threshold: 0.6 });
  slides.forEach((s) => eye.observe(s));
  dots.forEach((d, i) => d.addEventListener('click', () => go(i)));
  box.querySelector('.slider-prev').addEventListener('click', () => go(at - 1));
  box.querySelector('.slider-next').addEventListener('click', () => go(at + 1));
  const paused = () => pause.getAttribute('aria-pressed') === 'true';
  pause.addEventListener('click', () => pause.setAttribute('aria-pressed', String(!paused())));
  if (still.matches) pause.setAttribute('aria-pressed', 'true');
  setInterval(() => {
    if (!paused() && !document.hidden && !box.matches(':hover, :focus-within')) go(at + 1);
  }, 7000);
}

// Tabs (data-tabs): each button with role=tab shows the panel it names in aria-controls; the arrow keys, Home and End
// move between them. Without this script all panels are there, one under another.
for (const box of document.querySelectorAll('[data-tabs]')) {
  const tabs = [...box.querySelectorAll('[role=tab]')];
  const show = (tab, focus) => {
    for (const t of tabs) {
      t.setAttribute('aria-selected', String(t === tab));
      t.tabIndex = t === tab ? 0 : -1;
      document.getElementById(t.getAttribute('aria-controls')).hidden = t !== tab;
    }
    if (focus) tab.focus();
  };
  show(tabs.find((t) => t.getAttribute('aria-selected') === 'true') ?? tabs[0]);
  tabs.forEach((tab, i) => {
    tab.addEventListener('click', () => show(tab));
    tab.addEventListener('keydown', (e) => {
      const to = { ArrowRight: i + 1, ArrowDown: i + 1, ArrowLeft: i - 1, ArrowUp: i - 1, Home: 0, End: tabs.length - 1 }[e.key];
      if (to === undefined) return;
      e.preventDefault();
      show(tabs[(to + tabs.length) % tabs.length], true);
    });
  });
}

// A form of the site (partials/message-form.twig) is sent without leaving the page, which then says how it went; the
// address to write to stands beside an error. Without this script the browser sends the form and shows the answer.
for (const form of document.querySelectorAll('form[data-endpoint]')) {
  const status = form.querySelector('.form-status');
  const button = form.querySelector('button[data-sending]');
  const label = button.textContent;
  status.hidden = false; // empty it takes no room, and a reader is told only of what lands in a region that is there
  // 验证码: its picture is fetched when the form is about to be seen, and anew after each try, as it is good for one.
  const code = form.querySelector('.form-code');
  const renew = async () => {
    const [token, digits, picture] = code.querySelectorAll('input, button');
    try {
      const answer = await fetch(`${form.dataset.endpoint}?code=1`, { cache: 'no-store', signal: AbortSignal.timeout?.(20000) });
      const fresh = await answer.json();
      token.value = fresh.token ?? '';
      digits.value = '';
      digits.required = Boolean(fresh.token); // none is asked for: 扩展 › 表单留言
      code.hidden = !fresh.token;
      if (fresh.token) picture.replaceChildren(Object.assign(new Image(150, 50), { src: fresh.image, alt: picture.dataset.alt, title: picture.dataset.alt }));
    } catch {
      // without a picture the message is refused, and the next try fetches one
    }
  };
  if (code) {
    code.querySelector('button').addEventListener('click', () => renew().then(() => code.querySelector('[name=_code]').focus()));
    new IntersectionObserver((seen, eye) => {
      if (!seen.some((s) => s.isIntersecting)) return;
      eye.disconnect();
      renew();
    }, { rootMargin: '400px' }).observe(form);
  }
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (button.getAttribute('aria-disabled') === 'true') return; // the first one is still on its way
    button.setAttribute('aria-disabled', 'true'); // disabled, it would lose the focus
    button.textContent = button.dataset.sending;
    status.textContent = '';
    let sent = false;
    let why = '';
    try {
      const answer = await fetch(form.dataset.endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(Object.fromEntries(new FormData(form))),
        signal: AbortSignal.timeout?.(20000),
      });
      const said = await answer.json();
      sent = answer.ok && String(said.success) === 'true';
      why = said.message;
    } catch {
      // no answer in time, or none of the program: not sent
    }
    status.className = `form-status ${sent ? 'ok' : 'failed'}`;
    status.textContent = sent ? form.dataset.success : why === 'code' ? form.dataset.codeError : form.dataset.error;
    if (sent) {
      form.reset();
    } else if (why !== 'code' && form.dataset.mail) {
      const mail = Object.assign(document.createElement('a'), { href: `mailto:${form.dataset.mail}`, textContent: form.dataset.mail });
      status.append(' ', mail);
    }
    if (code) await renew(); // the button waits for it: the old one is used up
    button.removeAttribute('aria-disabled');
    button.textContent = label;
    if (why === 'code') code?.querySelector('[name=_code]').focus();
  });
}
