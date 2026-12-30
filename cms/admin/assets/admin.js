// The admin's main script: confirmations, language tabs, the specification mode, the rich text editor, photos
// shrunk in the browser before upload, and the menu. Every page also works without it. (admin-early.js only sets
// the menu's saved width, folding and order before the first frame.)
'use strict';

const MAX_EDGE = 2000; // the server shrinks photos to 1600 px; this only keeps uploads small

// The words this script shows, in the admin's language: layout.twig writes them, translated with the templates.
const I18N = (() => {
  try {
    return Object.assign({}, ...[...document.querySelectorAll('#i18n, #i18n-editor')].map((el) => JSON.parse(el.textContent)));
  } catch {
    return {};
  }
})();
/** One of those texts, each {name} in it replaced by vars.name. */
const T = (key, vars = {}) => (I18N[key] ?? key).replace(/\{(\w+)\}/g, (m, k) => (k in vars ? String(vars[k]) : m));

// Buttons that delete ask first (the form's question, or the button's in a form with several); a long build shows
// that it is running; a select can submit its own form.
document.addEventListener('submit', async (e) => {
  const form = e.target;
  if (e.submitter?.formMethod === 'dialog') return; // 取消 in a dialog only closes it
  const question = e.submitter?.dataset.confirm || form.dataset.confirm;
  if (question && !confirm(question)) {
    e.preventDefault();
    return;
  }
  const files = [...form.querySelectorAll('input[type=file]')].filter((input) => input.files.length);
  if (form.hasAttribute('data-one-by-one') && files.length) {
    e.preventDefault();
    uploadOneByOne(form, files[0]);
  } else if (files[0]?.files[0].size > Number(form.dataset.parts || Infinity)) {
    e.preventDefault();
    uploadInParts(form, files[0]);
  } else if (files.length && window.DataTransfer) {
    e.preventDefault();
    lock(form, form.dataset.busy || T('busy'));
    for (const input of files) {
      const dt = new DataTransfer();
      for (const file of input.files) dt.items.add(await shrink(file));
      input.files = dt.files;
    }
    if (window.tinymce) tinymce.triggerSave();
    if (e.submitter?.hasAttribute('formaction')) form.action = e.submitter.formAction; // such as a row's 删除
    form.submit();
  } else if (form.dataset.busy) {
    setTimeout(() => lock(form, form.dataset.busy)); // after the browser has collected the form
  }
});

document.addEventListener('change', (e) => {
  if (e.target.matches('select[data-autosubmit]')) e.target.form.submit();
  // 角色: a group of the menu ticks or clears its pages; a page cleared clears its group, which would still allow it.
  if (e.target.matches('input[data-group]')) {
    for (const box of e.target.form.querySelectorAll(`input[data-in="${e.target.dataset.group}"]`)) box.checked = e.target.checked;
  }
  if (e.target.matches('input[data-in]') && !e.target.checked) {
    const group = e.target.form.querySelector(`input[data-group="${e.target.dataset.in}"]`);
    if (group) group.checked = false;
  }
  // The box in a table's head ticks or clears the box of every row that belongs to that form.
  if (e.target.matches('input[data-check-all]')) {
    for (const box of document.querySelectorAll(`input[name="ids[]"][form="${e.target.dataset.checkAll}"]`)) box.checked = e.target.checked;
  }
});

/**
 * What the content of a page (<main>) needs of this script. It runs for the page as it came, and again for each one that
 * takes its place without a new document (Pages in place, below): signal ends what the last one listened to outside it.
 */
function setUp(main, signal) {
  for (const box of main.querySelectorAll('input[data-check-all]')) box.hidden = false; // it only works with this script
  for (const form of main.querySelectorAll('form.batch[id]')) batch(form, signal);
  for (const group of main.querySelectorAll('[data-tabs]')) languageTabs(group);
  for (const link of main.querySelectorAll('a[data-dialog]')) dialogLink(link);
  for (const form of main.querySelectorAll('form[data-guard]')) {
    const dirty = guard(form, signal);
    if (form.dataset.autosave) autosave(form, dirty, signal);
  }
  for (const tabs of main.querySelectorAll('.page-tabs')) pageTabs(tabs, signal);
  for (const select of main.querySelectorAll('select[data-spec-mode]')) specMode(select);
  const columns = main.querySelector('table.list.columns');
  if (columns) columnTree(columns, signal);
  const job = main.querySelector('.ftp-job');
  if (job) ftpUpload(job, signal);
}

// 备份 › FTP 上传: the server packs the site, then sends it to the host, one bit per request (app/admin/ftp.php). Where a
// connection breaks it goes on by itself, three times in a row; after that, or once the page was left, with 继续上传.
function ftpUpload(box, signal) {
  const text = box.querySelector('[role=status]');
  const bar = box.querySelector('progress');
  const [go, stop] = ['go', 'stop'].map((name) => box.querySelector(`[data-${name}]`));
  const starts = [...box.parentElement.querySelectorAll('button[data-ftp]')];
  const kinds = JSON.parse(box.dataset.kinds);
  let running = null;
  let stopped = false;
  let kind = kinds[box.dataset.kind];
  const mb = (n) => (n / 1048576).toFixed(1);
  const say = (words, wrong = false) => {
    text.textContent = words;
    text.className = wrong ? 'flash error' : '';
  };

  const run = async (first) => {
    box.hidden = bar.hidden = false;
    go.hidden = true;
    stop.hidden = Boolean(first);
    for (const b of starts) b.disabled = true;
    let next = first;
    let left = 3;
    if (first) {
      box.parentElement.querySelector(':scope > .flash')?.remove(); // about something before
      say(T('ftp_packing'));
      bar.removeAttribute('value');
    }
    while (!stopped && !signal.aborted) {
      const r = await post('?r=backup.send', next ?? { do: 'send' }).catch(() => ({ error: T('ftp_lost'), again: !next }));
      if (r.done) {
        location.reload();
        return;
      }
      if (r.error && (!r.again || !left--)) {
        say(r.error, true);
        go.hidden = stop.hidden = bar.hidden = Boolean(next);
        for (const b of starts) b.disabled = false;
        return;
      }
      if (r.error) {
        say(T('ftp_again'));
        await new Promise((done) => { setTimeout(done, 3000); });
        continue;
      }
      next = null;
      left = 3;
      stop.hidden = false;
      bar.max = r.size;
      bar.value = r.at;
      say(T('ftp_sending', { kind, at: mb(r.at), size: mb(r.size) }));
    }
  };

  for (const b of starts) {
    b.addEventListener('click', () => {
      kind = kinds[b.dataset.kind];
      running = run({ do: 'start', id: b.dataset.ftp, kind: b.dataset.kind });
    });
  }
  go.addEventListener('click', () => { running = run(null); });
  stop.addEventListener('click', async () => {
    stopped = stop.disabled = true;
    say(T('ftp_stopping'));
    await running; // the bit on its way
    await post('?r=backup.send', { do: 'stop' }).catch(() => {});
    location.reload();
  });
}

// 内容, 表单留言: how many rows are ticked. The batch buttons wait for a tick, and the box in the table's head shows
// all or some (a dash). The back button may bring ticks back, so it also runs on pageshow.
function batch(form, signal) {
  const boxes = [...document.querySelectorAll(`input[name="ids[]"][form="${form.id}"]`)];
  const all = document.querySelector(`input[data-check-all="${form.id}"]`);
  const label = form.querySelector('.batch-label');
  const idle = label?.textContent;
  const sync = () => {
    const n = boxes.filter((b) => b.checked).length;
    if (all) {
      all.checked = n > 0 && n === boxes.length;
      all.indeterminate = n > 0 && n < boxes.length;
    }
    for (const b of form.querySelectorAll('button')) b.disabled = n === 0;
    if (label) label.textContent = n ? T('ticked', { n }) : idle;
  };
  document.addEventListener('change', (e) => { if (e.target === all || boxes.includes(e.target)) sync(); }, { signal });
  addEventListener('pageshow', sync, { signal });
  sync();
}

// Only submit buttons say what is happening; the language tabs in the same form keep their names.
function lock(form, text) {
  for (const b of form.querySelectorAll('button')) {
    b.disabled = true;
    if (text && b.type === 'submit' && b.formMethod !== 'dialog') {
      if (b.classList.contains('tool')) { // an icon (生成全站): the spinner takes its place
        b.title = text;
        b.setAttribute('aria-label', text);
      } else {
        b.textContent = text;
      }
      b.classList.add('busy');
    }
  }
}

// A photo larger than MAX_EDGE is drawn smaller; a JPEG is always redrawn, so the browser turns a phone photo
// upright (the server may not be able to read the camera's rotation flag). Anything unusual is sent as it is.
async function shrink(file) {
  if (!/^image\/(jpeg|png|webp)$/.test(file.type) || !window.createImageBitmap) return file;
  let bitmap;
  try {
    bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
  } catch {
    return file; // the server explains what is wrong with it
  }
  const scale = Math.min(1, MAX_EDGE / Math.max(bitmap.width, bitmap.height));
  if (scale === 1 && file.type !== 'image/jpeg') {
    bitmap.close();
    return file;
  }
  const canvas = document.createElement('canvas');
  canvas.width = Math.round(bitmap.width * scale);
  canvas.height = Math.round(bitmap.height * scale);
  canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
  bitmap.close();
  // Keep transparency: WebP where the browser can write it, else PNG.
  const type = file.type === 'image/jpeg' ? 'image/jpeg' : canvas.toDataURL('image/webp').startsWith('data:image/webp') ? 'image/webp' : 'image/png';
  const blob = await new Promise((resolve) => canvas.toBlob(resolve, type, 0.9));
  if (!blob) return file;
  return new File([blob], file.name.replace(/\.\w+$/, '') + { 'image/jpeg': '.jpg', 'image/webp': '.webp', 'image/png': '.png' }[type], { type });
}

// One request per photo, so a dozen phone photos never exceed the server's post_max_size. The server's messages
// wait in the session and show when the page reloads.
async function uploadOneByOne(form, input) {
  const files = [...input.files];
  const status = form.querySelector('.upload-status');
  lock(form);
  for (const [i, file] of files.entries()) {
    status.textContent = T('uploading', { n: i + 1, total: files.length, name: file.name });
    const body = new FormData();
    body.append('csrf', form.elements.csrf.value);
    if (i < files.length - 1) body.append('defer_build', '1'); // the site is built once, after the last photo
    body.append(input.name, await shrink(file));
    try {
      const res = await fetch(form.action, { method: 'POST', body, redirect: 'manual', credentials: 'same-origin' });
      if (res.type !== 'opaqueredirect' && !res.ok) {
        alert(T('upload_failed', { name: file.name, status: res.status }));
        break;
      }
    } catch {
      alert(T('upload_offline', { name: file.name }));
      break;
    }
  }
  location.reload();
}

// 导入 of a zip bigger than the host takes in one request: it goes there in pieces, one after another, and the form then
// says that it is there (uploaded) and what it was called, instead of bringing it.
async function uploadInParts(form, input) {
  const file = input.files[0];
  const size = Number(form.dataset.parts);
  const main = form.querySelector('button.primary');
  const label = main.textContent;
  lock(form, T('upload_part', { n: 0 }));
  try {
    for (let at = 0; at < file.size; at += size) {
      const body = new FormData();
      body.append('csrf', form.elements.csrf.value);
      body.append('at', at);
      body.append('part[]', file.slice(at, at + size), 'part');
      await ask(form.dataset.partsTo, { method: 'POST', body }, file.name);
      main.textContent = T('upload_part', { n: Math.min(100, Math.floor((at + size) / file.size * 100)) });
    }
  } catch (e) {
    alert(e.message);
    for (const b of form.querySelectorAll('button')) b.disabled = false;
    main.classList.remove('busy');
    main.textContent = label;
    return;
  }
  main.textContent = form.dataset.busy;
  input.disabled = true; // not sent again
  for (const [name, value] of [['uploaded', '1'], ['file_name', file.name]]) form.append(Object.assign(document.createElement('input'), { type: 'hidden', name, value }));
  form.submit();
}

// 添加水印: the text of a text mark is drawn here, in the computer's own fonts, and sent as a PNG: the server has no
// fonts for Chinese. It is drawn large and with a soft shadow, so it stays sharp and readable on light photos.
document.addEventListener('submit', (e) => {
  const form = e.target;
  if (!form.matches('[data-text-mark]')) return;
  const text = form.elements.text.value.trim();
  form.elements.text_mark.value = text ? textMark(text, form.elements.color.value) : '';
});

function textMark(text, color) {
  const size = 160;
  const font = `600 ${size}px "Microsoft YaHei", "PingFang SC", "Noto Sans CJK SC", system-ui, sans-serif`;
  const canvas = document.createElement('canvas');
  const ctx = canvas.getContext('2d');
  ctx.font = font;
  const pad = size / 5;
  canvas.width = Math.ceil(ctx.measureText(text).width + pad * 2);
  canvas.height = Math.ceil(size * 1.3 + pad * 2);
  ctx.font = font; // a new size clears the canvas and its settings
  ctx.fillStyle = color;
  ctx.textBaseline = 'middle';
  ctx.shadowColor = 'rgba(0, 0, 0, 0.35)';
  ctx.shadowBlur = size / 16;
  ctx.fillText(text, pad, canvas.height / 2);
  return canvas.toDataURL('image/png');
}

// Language tabs: every language's fieldset becomes a tab.
function languageTabs(group) {
  const panels = [...group.querySelectorAll(':scope > fieldset')];
  if (panels.length < 2) return;
  const bar = document.createElement('div');
  bar.className = 'tabbar';
  bar.setAttribute('role', 'tablist');
  const show = (n) => {
    panels.forEach((panel, i) => {
      panel.hidden = i !== n;
      bar.children[i].setAttribute('aria-selected', String(i === n));
    });
    window.richEditors?.(); // editor.js, on the pages with such a text
  };
  panels.forEach((panel, i) => {
    const b = document.createElement('button');
    b.type = 'button';
    b.setAttribute('role', 'tab');
    b.textContent = panel.querySelector('legend').textContent;
    if (panel.querySelector('.field-error')) {
      b.classList.add('has-error'); // marked, so a mistake in another language's tab is not missed
      b.setAttribute('aria-label', T('has_error', { label: b.textContent }));
    }
    b.addEventListener('click', () => show(i));
    bar.append(b);
  });
  group.prepend(bar);
  group.classList.add('ready');
  show(Math.max(0, panels.findIndex((p) => p.querySelector('.field-error')))); // open on the first mistake
}

// The small menus at the top right: your account (修改密码), your look and your language. A click opens one, and so
// does a right click, as the owner asked for the account. A click elsewhere or Esc closes it.
for (const menu of document.querySelectorAll('details[data-menu]')) {
  const summary = menu.querySelector('summary');
  summary.addEventListener('contextmenu', (e) => {
    e.preventDefault();
    menu.open = true;
  });
  document.addEventListener('click', (e) => {
    if (menu.open && !menu.contains(e.target)) menu.open = false;
  });
  menu.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape' || !menu.open) return;
    menu.open = false;
    summary.focus();
  });
}

// A link marked data-dialog opens that dialog over the page (用户管理: 新增账号); without script it opens a page that
// shows the dialog in place. A dialog the page sent open, with something to correct, is shown the same way.
// 更新日志 is not in the page: the first click fetches it from the page the link leads to.
function dialogLink(link) {
  let dialog = document.getElementById(link.dataset.dialog);
  if (!window.HTMLDialogElement) return;
  link.addEventListener('click', async (e) => {
    if (e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    if (!dialog?.isConnected) { // not fetched yet, or gone with the page it was put into
      try {
        const page = new DOMParser().parseFromString(await (await fetch(link.href, { credentials: 'same-origin' })).text(), 'text/html');
        dialog = document.getElementById(link.dataset.dialog) ?? document.adoptNode(page.getElementById(link.dataset.dialog));
        dialog.open = false;
        document.querySelector('main').append(dialog);
      } catch {
        location.href = link.href; // signed out meanwhile, or no connection: the page itself says so
        return;
      }
    }
    if (!dialog.open) dialog.showModal();
  });
  if (dialog?.open) {
    dialog.close();
    dialog.showModal();
  }
}
for (const link of document.querySelectorAll('.side a[data-dialog]')) dialogLink(link);

// A form marked data-guard (站点, 栏目, 内容) keeps its changes: leaving the page before saving them asks first, also
// for a photo uploaded meanwhile. A form shown again with its errors holds what is not saved yet; a rich-text editor
// knows its own changes (and writes its text, put another way, into the box behind it as the page is left).
const guards = new Set(); // of the page: whether each such form has something to lose
const unsaved = () => [...guards].some((dirty) => dirty());
function guard(form, signal) {
  const state = () => [...new FormData(form)].map(([k, v]) => [k, typeof v === 'string' ? v : v.name]);
  const saved = form.querySelector('.field-error') ? null : state();
  let saving = false;
  const dirty = () => {
    if (saving || !saved) return !saving;
    const editors = (window.tinymce?.get() ?? []).filter((ed) => form.contains(ed.getElement()));
    if (editors.some((ed) => ed.isDirty())) return true;
    const own = new Set(editors.map((ed) => ed.getElement().name));
    const rest = (list) => JSON.stringify(list.filter(([k]) => !own.has(k)));
    return rest(state()) !== rest(saved);
  };
  guards.add(dirty);
  signal.addEventListener('abort', () => guards.delete(dirty));
  form.addEventListener('submit', (e) => { if (!('preview' in (e.submitter?.dataset ?? {}))) saving = true; });
  addEventListener('beforeunload', (e) => {
    if (!dirty()) return;
    e.preventDefault();
    e.returnValue = ''; // older browsers
  }, { signal });
  return dirty;
}

// 自动保存: every few seconds the form of an entry goes to the server while it has changes that are not saved. They wait
// there, apart from the entry, and its page offers them the next time it opens.
function autosave(form, dirty, signal) {
  const say = (text) => { for (const el of form.querySelectorAll('.autosaved')) el.textContent = text; };
  let sent = '';
  let busy = false;
  const save = async (leaving = false) => {
    if (busy || !dirty()) return;
    const data = new FormData(form);
    for (const ed of window.tinymce?.get() ?? []) if (form.contains(ed.getElement())) data.set(ed.getElement().name, writtenIn(ed));
    const text = new URLSearchParams(data).toString();
    if (text === sent || text.includes('blob%3A')) return; // a picture on its way comes with the next one
    sent = text;
    busy = true;
    try {
      const res = await fetch(form.dataset.autosave, { method: 'POST', body: new URLSearchParams(text), credentials: 'same-origin', redirect: 'manual', keepalive: leaving && text.length < 60000 });
      if (!res.ok) throw new Error(String(res.status));
      say(T('autosaved', { time: (await res.json()).saved }));
    } catch {
      sent = '';
      if (!leaving) say(T('autosave_failed'));
    }
    busy = false;
  };
  const timer = setInterval(save, 5000);
  signal.addEventListener('abort', () => clearInterval(timer));
  document.addEventListener('visibilitychange', () => { if (document.hidden) save(true); }, { signal });
}

// 预览 shows the language whose tab is open.
document.addEventListener('click', (e) => {
  const button = e.target.closest?.('button[data-preview]');
  const open = button?.form.querySelector('fieldset.lang:not([hidden])');
  if (open) button.value = open.dataset.lang;
});

// A tab that is a page of its own (.page-tabs) is lit at the click, not when its page comes.
function pageTabs(tabs, signal) {
  const now = tabs.querySelector('[aria-current]');
  const light = (a) => {
    tabs.querySelector('[aria-current]')?.removeAttribute('aria-current');
    a?.setAttribute('aria-current', 'page');
  };
  tabs.addEventListener('click', (e) => {
    const a = e.target.closest('a[href]');
    if (a && !e.defaultPrevented && !e.button && !e.metaKey && !e.ctrlKey && !e.shiftKey && !e.altKey) light(a);
  });
  addEventListener('beforeunload', () => { if (unsaved()) light(now); }, { signal });
  addEventListener('pageshow', (e) => { if (e.persisted) light(now); }, { signal });
}

// The form of an entry has the editor and always comes as a document of its own. In a browser that knows how (speculation
// rules) it comes before the click: once the mouse rests on a link to one for a moment, it is made ready out of sight, and
// the click only shows it; a quick click has it fetched from the press on. The server checks each such request as any
// other (Request::$ahead); admin-early.js asks again for a page that waited too long. The other pages: Pages in place.
if (window.HTMLScriptElement?.supports?.('speculationrules')) {
  const page = (e) => {
    const a = e.target.closest?.('a[href]');
    return a && !a.target && a.origin === location.origin && a.pathname === location.pathname && /^\?r=entry(&|$)/.test(a.search) && a.href !== location.href ? a.href : null;
  };
  let rules, coming, over, rest;
  const ahead = (how, url) => {
    rules?.remove(); // one at a time: the browser drops the page that was not wanted
    rules = Object.assign(document.createElement('script'), { type: 'speculationrules', textContent: JSON.stringify({ [how]: [{ urls: [url], eagerness: 'immediate' }] }) });
    document.head.append(rules);
    coming = url;
  };
  document.addEventListener('pointerover', (e) => {
    const url = page(e);
    if (url === over) return;
    clearTimeout(rest);
    over = url;
    if (url && url !== coming && e.pointerType === 'mouse') rest = setTimeout(ahead, 65, 'prerender', url);
  });
  document.addEventListener('pointerdown', (e) => {
    const url = page(e);
    if (!url || e.button) return;
    clearTimeout(rest);
    if (url !== coming) ahead('prefetch', url);
  });
}

// Leaving for another page: a thin line along the top (admin.css, .leaving) until the next page comes, unless it
// comes within a moment. Not when a form with unsaved changes asks first;
// and gone again when the page stays after all: back from the cache, or the next click or key.
let leaving;
const stay = () => {
  clearTimeout(leaving);
  document.documentElement.classList.remove('leaving');
};
addEventListener('beforeunload', () => {
  if (unsaved()) return;
  clearTimeout(leaving);
  leaving = setTimeout(() => document.documentElement.classList.add('leaving'), 120);
});
for (const type of ['pageshow', 'pointerdown', 'keydown']) addEventListener(type, stay);

// A specification row shows one input for every language, or one per language.
function specMode(select) {
  const row = select.closest('tr');
  const sync = () => {
    row.querySelector('.spec-same').hidden = select.value !== 'same';
    row.querySelector('.spec-lang').hidden = select.value !== 'lang';
  };
  select.addEventListener('change', sync);
  sync();
}

// 栏目: the arrow of a top-level column folds away the columns below it, and opens them again. Which are folded is
// kept in localStorage, for this browser; at first all are open, and without this script there are no arrows.
function columnTree(columnTable, signal) {
  const KEY = 'maisom-admin-columns-folded';
  const rows = [...columnTable.tBodies[0].rows];
  let folded = [];
  try {
    const saved = JSON.parse(localStorage.getItem(KEY));
    if (Array.isArray(saved)) folded = saved.map(String);
  } catch {
    // storage blocked or spoiled: all open
  }
  const fold = (id, shut) => {
    const button = columnTable.querySelector(`[data-fold="${CSS.escape(id)}"]`);
    if (!button) return;
    button.setAttribute('aria-expanded', String(!shut));
    for (const tr of rows) if (tr.dataset.top === id && tr.id !== `c${id}`) tr.hidden = shut;
  };
  columnTable.classList.add('foldable');
  for (const button of columnTable.querySelectorAll('[data-fold]')) button.hidden = false;
  // A tree with something to correct, or with the row the address points at, shows open.
  const keep = new Set(rows.filter((tr) => tr.querySelector('.field-error') || `#${tr.id}` === location.hash).map((tr) => tr.dataset.top));
  for (const id of folded) if (!keep.has(id)) fold(id, true);
  columnTable.addEventListener('click', (e) => {
    const button = e.target.closest('[data-fold]');
    if (!button) return;
    const id = button.dataset.fold;
    const shut = button.getAttribute('aria-expanded') === 'true';
    fold(id, shut);
    folded = shut ? [...new Set([...folded, id])] : folded.filter((f) => f !== id);
    try {
      localStorage.setItem(KEY, JSON.stringify(folded));
    } catch {
      // storage blocked: not kept
    }
  });
  // 保存全部 with a wrong value in a folded row: open its tree, so the browser can show what is wrong.
  document.addEventListener('invalid', (e) => {
    const tr = e.target.closest?.('tr[data-top]');
    if (tr?.hidden) fold(tr.dataset.top, false);
  }, { capture: true, signal });
}

// 开发手册: the search box hides every entry that lacks one of the words typed, and every part left without entries;
// "/" goes to it. Without this script the box stays hidden and everything shows.
const helpSearch = document.querySelector('[data-help-search]');
if (helpSearch) {
  const input = helpSearch.querySelector('input');
  const items = [...document.querySelectorAll('.help-item')];
  const parts = [...document.querySelectorAll('.help-section, .help-model, .help-table, .help-list')];
  const filter = () => {
    const words = input.value.toLowerCase().split(/\s+/).filter(Boolean);
    let found = 0;
    for (const item of items) {
      item.hidden = !words.every((w) => item.dataset.search.includes(w));
      if (!item.hidden) found++;
    }
    for (const part of parts) part.hidden = !part.querySelector('.help-item:not([hidden])') && words.length > 0;
    for (const a of document.querySelectorAll('.help-toc a')) a.parentElement.hidden = document.getElementById(a.hash.slice(1))?.hidden ?? false;
    for (const ul of document.querySelectorAll('.help-toc ul')) ul.hidden = ul.previousElementSibling.hidden = ![...ul.children].some((li) => !li.hidden);
    document.querySelector('.help-hero').hidden = words.length > 0;
    document.querySelector('.help-empty').hidden = !words.length || found > 0;
    helpSearch.querySelector('output').value = words.length ? (found ? T('found', { n: found }) : T('none')) : '';
  };
  helpSearch.hidden = false;
  input.addEventListener('input', filter);
  document.addEventListener('keydown', (e) => {
    if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey || e.target.closest('input, textarea, select, [contenteditable]')) return;
    e.preventDefault();
    input.focus();
    input.select();
  });
  if (input.value) filter(); // the browser kept what was typed (back button)
}

// A copy button (data-copy) copies the code next to it. The admin runs on plain HTTP, where navigator.clipboard is
// missing, so a hidden textarea and execCommand('copy') stand in; when both fail, the code is selected instead.
document.addEventListener('click', async (e) => {
  const button = e.target.closest('button[data-copy]');
  if (!button) return;
  const code = button.parentElement.querySelector('code');
  let ok = false;
  try {
    await navigator.clipboard.writeText(code.textContent);
    ok = true;
  } catch {
    const area = Object.assign(document.createElement('textarea'), { value: code.textContent, readOnly: true });
    area.style.cssText = 'position: fixed; top: 0; left: 0; opacity: 0;';
    document.body.append(area);
    area.select();
    try {
      ok = document.execCommand('copy');
    } catch {
      ok = false;
    }
    area.remove();
    button.focus();
  }
  if (!ok) getSelection().selectAllChildren(code);
  const label = button.querySelector('span');
  button.dataset.label ??= label.textContent;
  label.textContent = ok ? T('copied') : T('copy_failed');
  button.classList.toggle('done', ok);
  button.classList.toggle('failed', !ok);
  clearTimeout(button.reset);
  button.reset = setTimeout(() => {
    label.textContent = button.dataset.label;
    button.classList.remove('done', 'failed');
  }, ok ? 1600 : 5000);
});

/** The JSON answer of a route for a script; throws with its error, or with why there is none. */
async function ask(url, options = {}, name = '') {
  let res;
  try {
    res = await fetch(url, { credentials: 'same-origin', redirect: 'manual', ...options });
  } catch {
    throw new Error(T('upload_offline', { name }));
  }
  const data = res.ok && res.headers.get('Content-Type')?.startsWith('application/json') ? await res.json() : null;
  if (!data) throw new Error(T('upload_failed', { name, status: res.status || T('signed_out') }));
  if (data.error) throw new Error(name ? `${name}：${data.error}` : data.error);
  return data;
}

// ---- Pages in place ----
// A click in the menu, on a tab or on another link to a page of the admin does not open a new document: the page is
// fetched and only its content (<main>) takes the place of the old one, which is several times faster to draw. The pages
// of the menu are fetched ahead, one after another once this one rests, and kept in this document's memory only; one that
// waited is shown at once and compared with the server's right after. Whatever is out of the ordinary (signed out, an
// error, a message waiting, another menu, language or version, the editor) opens the usual way, as without this script.
const IN_PLACE = /^\?r=(home|pages|entries|trash|columns|column|models|model|field|texts|slides|slide|links|link|forms|form|messages|stats|languages|themes|theme\.options|settings|company|backup|account|users|roles|role|logs|server|about|config(\.(mail|security|watermark))?)(&|$)/;
const KEEP = 5 * 60000; // a page fetched longer ago is asked for again before it shows
let content = new AbortController(); // ends what setUp() added for the content that is shown
let arrived = 0; // counts the pages, so an answer that comes too late is dropped

/** What surrounds the content: another document only takes the place of this one's when it is the same. */
const frame = (doc) => JSON.stringify([
  ...['lang', 'data-theme', 'data-accent'].map((k) => doc.documentElement.getAttribute(k)), doc.body.className,
  [...doc.head.querySelectorAll('script[src], link[rel=stylesheet]')].map((el) => el.getAttribute('src') ?? el.getAttribute('href')),
  doc.querySelector('.side .brand')?.textContent.trim(), doc.querySelector('.who .name')?.textContent,
  [...doc.querySelectorAll('.side .nav-link')].map((a) => `${a.getAttribute('href')} ${a.textContent.trim()}`).sort(),
]);

const inPlace = document.querySelector('.side') && window.DOMParser && window.AbortSignal ? pagesInPlace() : null;

function pagesInPlace() {
  const mine = frame(document);
  const kept = new Map(); // the address (?r=…) => { doc, at }
  const asked = new Map(); // the address => the request on its way
  let shown = location.search || '?r=home';
  let touched = false; // the owner has begun something on the page: it is no longer replaced by a fresher one
  let warming = 0;

  /** The address of a link whose page can come in place; '' for any other. */
  const address = (a) => (a && !a.target && !a.hasAttribute('download') && a.origin === location.origin && a.pathname === location.pathname
    && !a.hash && IN_PLACE.test(a.search) && !/[?&]changelog=/.test(a.search) ? a.search : '');

  /** The page at this address, or null for one that has to be opened the usual way. */
  const ask = (url) => {
    if (asked.has(url)) return asked.get(url);
    const at = Date.now();
    const job = (async () => {
      const res = await fetch(url, { headers: { 'X-Ahead': '1' }, credentials: 'same-origin', cache: 'no-store' });
      if (res.status !== 200 || res.redirected || !res.headers.get('Content-Type')?.startsWith('text/html')) return null;
      const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
      if (!doc.querySelector('main') || frame(doc) !== mine) return null;
      if (job.old) return ask(url); // something was saved meanwhile
      const page = { doc, at };
      kept.set(url, page);
      return page;
    })().catch(() => null).finally(() => { if (asked.get(url) === job) asked.delete(url); });
    asked.set(url, job);
    return job;
  };

  const show = (url, page) => {
    const { doc } = page;
    const old = document.querySelector('main');
    const main = document.importNode(doc.querySelector('main'), true);
    for (const el of main.querySelectorAll('noscript')) el.textContent = el.innerHTML; // text here, as in any page with scripts; the parser made its buttons real
    content.abort();
    content = new AbortController();
    page.main ??= doc.querySelector('main').innerHTML; // to compare a fresher one with
    old.replaceWith(main);
    document.title = doc.title;
    siteState(doc.getElementById('site-state'), page.at);
    const back = doc.querySelector('.tools input[name=back]')?.value;
    for (const input of document.querySelectorAll('.tools input[name=back]')) input.value = back;
    shown = url;
    touched = false;
    setUp(main, content.signal);
    menuArrived?.(doc.querySelector('.side .nav-link[aria-current]')?.getAttribute('href') ?? '', doc.title);
  };

  /** Compares the page shown from memory with the server's, and shows that one if it is another. */
  const refresh = async (url, page) => {
    const turn = arrived;
    asked.delete(url);
    const now = await ask(url);
    if (turn !== arrived || shown !== url) return;
    if (!now) { // signed out meanwhile, or a message waits
      if (!touched) location.reload();
      return;
    }
    siteState(now.doc.getElementById('site-state'), now.at);
    now.main = now.doc.querySelector('main').innerHTML;
    if (now.main === page.main || touched) return;
    const [x, y] = [scrollX, scrollY];
    show(url, now);
    scrollTo({ left: x, top: y, behavior: 'instant' });
  };

  const fresh = async (url) => {
    const turn = arrived;
    const page = await ask(url);
    if (page && turn === arrived && shown === url) show(url, page);
  };

  const open = async (url, href) => {
    const turn = ++arrived;
    let page = kept.get(url);
    const waited = page && Date.now() - page.at < KEEP;
    if (!waited) {
      clearTimeout(leaving);
      leaving = setTimeout(() => document.documentElement.classList.add('leaving'), 120);
      page = await ask(url);
      if (turn !== arrived) return; // another click meanwhile
      stay();
    }
    if (!page) {
      location.href = href;
      return;
    }
    if (url !== shown) history.pushState(null, '', url);
    show(url, page);
    scrollTo({ top: 0, behavior: 'instant' });
    if (waited && Date.now() - page.at > 1000) refresh(url, page);
    warm();
  };

  document.addEventListener('click', (e) => {
    if (e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    const a = e.target.closest?.('a[href]');
    const url = address(a);
    if (!url || unsaved()) return; // the browser asks before changes are lost
    e.preventDefault();
    open(url, a.href);
  });

  // Back and forward. Changes not saved yet are asked about here: the browser only does it for another document.
  addEventListener('popstate', () => {
    const url = location.search || '?r=home';
    if (url === shown) return; // a place within the page
    if (unsaved() && !confirm(T('unsaved'))) {
      history.pushState(null, '', shown);
      return;
    }
    const page = kept.get(url);
    if (!page || !IN_PLACE.test(url)) {
      content.abort(); // the changes were given up: no second question
      guards.clear();
      location.reload();
      return;
    }
    arrived++;
    show(url, page);
    refresh(url, page);
  });

  for (const type of ['pointerdown', 'keydown', 'input']) {
    document.addEventListener(type, (e) => { if (e.target.closest?.('main')) touched = true; }, { capture: true, passive: true });
  }

  // The page of a link the mouse comes to, or that is pressed, is fetched then: usually it is there before the click.
  const want = (e) => {
    const url = address(e.target.closest?.('a[href]'));
    const page = kept.get(url);
    if (url && url !== shown && !(page && Date.now() - page.at < KEEP)) ask(url);
  };
  document.addEventListener('pointerover', (e) => { if (e.pointerType === 'mouse') want(e); }, { passive: true });
  document.addEventListener('pointerdown', want, { passive: true });

  // The pages of the menu, then the tabs beside this one, one at a time, so a click never waits for more than one.
  const warm = () => {
    clearTimeout(warming);
    warming = setTimeout(async () => {
      if (document.hidden || document.prerendering || navigator.connection?.saveData) return;
      const next = [...document.querySelectorAll('.side .nav-link[href], main .page-tabs a[href]')].map(address)
        .find((url) => url && url !== shown && !kept.has(url) && !failed.has(url));
      if (!next) return;
      if (!await ask(next)) failed.add(next); // not again: it opens the usual way
      if (failed.size < 4) warm();
    }, kept.size ? 40 : 500);
  };
  const failed = new Set();
  if (document.readyState === 'complete') warm();
  else addEventListener('load', warm, { once: true });
  document.addEventListener('visibilitychange', () => { if (!document.hidden) warm(); });

  return {
    /** Something was saved without a new document: what was fetched before may be out of date. */
    forget() {
      for (const job of asked.values()) job.old = true;
      asked.clear();
      kept.clear();
      clearTimeout(warming);
    },
    /** The site was built: the dashboard shows the report of the last one. */
    async built() {
      this.forget();
      if (shown.startsWith('?r=home') && !touched) await fresh(shown);
      warm();
    },
    warm,
  };
}

// ---- 状态, 置顶, 推荐 in the lists ----
// A switch turns at the click. It is saved behind the page, and the site is updated once no other switch follows for a
// moment; nothing is said unless something went wrong, and then the switch goes back.
const post = async (url, fields, keepalive = false) => {
  const csrf = document.querySelector('input[name=csrf]').value;
  const res = await fetch(url, { method: 'POST', body: new URLSearchParams({ csrf, ...fields }), credentials: 'same-origin', redirect: 'manual', keepalive });
  if (!res.ok || !res.headers.get('Content-Type')?.startsWith('application/json')) throw new Error(String(res.status));
  return res.json();
};

/** A line above the content, as the messages of a new page: only for what went wrong. site: with the site, so until it is up to date. */
function complain(text, site = false) {
  document.querySelector('main > .flash.from-script')?.remove();
  const p = Object.assign(document.createElement('p'), { className: `flash error from-script${site ? ' about-site' : ''}`, textContent: text });
  p.setAttribute('role', 'alert');
  document.querySelector('main > .page-head').after(p);
}

/** The state of the site in the bar: by name, or as another page, asked for at that time, shows it. */
let stateAt = 0;
function siteState(to, at = Date.now()) {
  const el = document.getElementById('site-state');
  if (!el || !to || at < stateAt) return; // what is known here is newer
  stateAt = at;
  if (typeof to === 'string') {
    const kind = { done: 'ok', building: 'building' }[to] ?? 'pending';
    el.className = `status ${kind}`;
    el.lastElementChild.textContent = T(`site_${kind}`);
  } else {
    el.className = to.className;
    el.lastElementChild.textContent = to.lastElementChild.textContent;
  }
  if (el.classList.contains('building')) watch();
}

let publishing = 0; // the timer until what the switches saved is published, where that goes by itself (基础配置)
let watching = 0;
let asked = null; // the build this page asked for: its fields, and the time of the one before
const publish = async (fields = {}, last = false) => {
  clearTimeout(publishing);
  publishing = 0;
  if (fields.all) siteState('building');
  try {
    const now = await post('?r=publish', fields, last);
    asked = { fields, built: now.built };
    after(now);
  } catch {
    siteState('waiting');
    if (fields.all) complain(T('not_built'), true);
  }
};
const after = ({ state, error }) => {
  if (state === 'building') {
    watch();
  } else if (!publishing) {
    siteState(state);
    if (state === 'done') document.querySelector('main > .flash.about-site')?.remove();
    if (error && asked) complain(error, true);
    if (asked?.fields.all) inPlace?.built();
    asked = null;
  }
};
// 生成全站: the site is built behind the page, and the bar says when it is done.
document.addEventListener('submit', (e) => {
  if (e.target.getAttribute('action') !== '?r=build' || !inPlace) return;
  e.preventDefault();
  e.stopImmediatePropagation();
  document.querySelector('main > .flash.from-script')?.remove();
  if (!asked) publish({ all: '1' });
}, true);
/** Asks now and then how far the site is, until it is up to date. */
function watch(tries = 0) {
  clearTimeout(watching);
  watching = setTimeout(async () => {
    try {
      const res = await fetch('?r=publish', { headers: { 'X-Ahead': '1' }, credentials: 'same-origin', cache: 'no-store', redirect: 'manual' });
      if (!res.ok) return;
      const now = await res.json();
      if (now.state === 'building' && tries < 200) watch(tries + 1);
      else if (asked && !asked.fields.here && now.built === asked.built) publish({ ...asked.fields, here: '1' }); // nothing came to it
      else after(now);
    } catch {
      // no connection: the next page says how far the site is
    }
  }, tries < 5 ? 700 : 2000);
}
addEventListener('pagehide', () => { if (publishing) publish({}, true); });

document.addEventListener('submit', async (e) => {
  const form = e.target;
  const button = form.querySelector('button.switch');
  if (!button || !window.URLSearchParams) return;
  e.preventDefault();
  const on = button.getAttribute('aria-checked') !== 'true';
  const turn = (to) => {
    button.setAttribute('aria-checked', String(to));
    for (const el of form.closest('tr').querySelectorAll(`[data-on="${set}"]`)) el.hidden = !to;
    for (const el of form.closest('tr').querySelectorAll(`[data-off="${set}"]`)) el.remove(); // 定时: over with either
  };
  const url = new URL(form.getAttribute('action'), location.href);
  const set = url.searchParams.get('set');
  turn(on);
  button.want = on;
  if (button.saving) return; // a second click while the first is on its way: sent after it
  button.saving = true;
  let saved = !on;
  try {
    while (saved !== button.want) {
      const to = button.want;
      url.searchParams.set('on', to ? '1' : '0');
      clearTimeout(publishing);
      const answer = await post(url.search, { defer_build: '1' });
      saved = to;
      inPlace?.forget();
      if (answer.auto) publishing = setTimeout(publish, 600);
      else siteState(answer.state);
    }
    url.searchParams.set('on', saved ? '0' : '1'); // the next one, also without this script
    form.setAttribute('action', url.search);
  } catch {
    turn(saved);
    complain(T('not_saved'));
  }
  button.saving = false;
  inPlace?.warm();
});
siteState(document.getElementById('site-state')); // the last page may have left the site at work

setUp(document.querySelector('main') ?? document.body, content.signal);
window.richEditors?.();

// The menu. Without this script it is plain links (the current page's group open) and, on a narrow screen, a drawer
// opened by the checkbox #menu-open. With it:
// - a marker sets off for an item the moment it is clicked and arrives on the next page, so a slow host still answers at once;
// - a group folds open and shut, one at a time;
// - on a wide screen the menu folds to icons (the button in the bar, or Ctrl/⌘+B), with a tooltip on each icon and a
//   group's pages in a pop-out; and its edge can be dragged to change its width;
// - items can be dragged into another order within their group (on touch after a 350 ms press without moving, so a
//   swipe still scrolls), or moved with Alt+↑/↓.
// Width, folding and order are kept in localStorage; the glide and the menu's scroll position in sessionStorage.
const menuNav = document.querySelector('.side .nav'); // not #nav: the manual has a section of that name
const menuArrived = menuNav ? menu(menuNav) : null; // tells the menu that another page took the place of this one

function menu(nav) {
  const html = document.documentElement;
  const side = nav.closest('.side');
  const drawer = document.getElementById('menu-open');
  const toggle = document.querySelector('.nav-toggle');
  const grip = side.querySelector('.nav-resizer');
  const marker = nav.querySelector('.nav-indicator');
  let current = nav.querySelector('[aria-current="page"]');
  let target = current; // the item the marker sits on or goes to: another than current from a click until the next page
  const wide = matchMedia('(min-width: 1025px)');
  const still = matchMedia('(prefers-reduced-motion: reduce)');
  const STATE = 'maisom-admin-nav';
  const MOVE = 'maisom-admin-nav-move';
  const MIN = 120;
  const MAX = 320;
  const EASE = 'cubic-bezier(.2, .7, .2, 1)';
  const mini = () => wide.matches && html.dataset.nav === 'collapsed';
  const read = (store, key) => {
    try {
      const value = JSON.parse(store.getItem(key));
      return value && typeof value === 'object' ? value : {};
    } catch {
      return {};
    }
  };
  const write = (store, key, value) => {
    try {
      store.setItem(key, JSON.stringify(value));
    } catch {
      // storage blocked: not kept
    }
  };
  const remember = (patch) => write(localStorage, STATE, { ...read(localStorage, STATE), ...patch });
  const live = document.createElement('p');
  live.className = 'sr-only';
  live.setAttribute('aria-live', 'polite');
  side.append(live);

  // Put the items in their saved order for real (admin-early.js only showed it with CSS order), so Tab follows it. An
  // item that was not in the group when the order was saved (a new model, a page moved here) goes after the one it
  // follows by default, and is saved there, so admin-early.js knows it the next time.
  const saved = read(localStorage, STATE).order ?? {};
  for (const list of nav.querySelectorAll('.nav-list')) {
    const keys = saved[list.dataset.list];
    if (!Array.isArray(keys)) continue;
    const items = [...list.children];
    const order = [...keys];
    items.forEach((li, i) => {
      if (!order.includes(li.dataset.key)) order.splice(i ? order.indexOf(items[i - 1].dataset.key) + 1 : 0, 0, li.dataset.key);
    });
    list.append(...items.sort((a, b) => order.indexOf(a.dataset.key) - order.indexOf(b.dataset.key)));
    if (order.length > keys.length) remember({ order: { ...read(localStorage, STATE).order, [list.dataset.list]: order } });
  }
  document.getElementById('nav-order')?.remove();

  // The marker sits on the current page's link, or on its group's row while the group is shut or the menu is icons.
  // It follows layout changes exactly (folding, resizing, reordering) and springs only when it changes rows.
  const shown = (link) => {
    const parent = link.closest('.nav-sub')?.closest('.nav-parent');
    return parent && (mini() || !parent.open || parent.classList.contains('is-shut')) ? parent.querySelector('summary') : link;
  };
  const box = (el) => {
    const n = nav.getBoundingClientRect();
    const r = el.getBoundingClientRect();
    return { x: r.left - n.left, y: r.top - n.top + nav.scrollTop, w: r.width, h: r.height };
  };
  const SIDES = ['x', 'y', 'w', 'h'];
  const STIFF = 22; // a critically damped spring: settles in about 0.3 s, no overshoot
  let at = null;
  let speed = { x: 0, y: 0, w: 0, h: 0 };
  let aim = null; // the row the marker went for in the last frame, and where that row was
  let frame = 0;
  let until = 0;
  let then = 0;
  const paint = () => {
    marker.style.transform = `translate(${at.x}px, ${at.y}px)`;
    marker.style.width = `${at.w}px`;
    marker.style.height = `${at.h}px`;
  };
  const tick = (now) => {
    frame = 0;
    const el = shown(target);
    const goal = box(el);
    if (aim?.el === el) for (const k of SIDES) at[k] += goal[k] - aim.box[k];
    aim = { el, box: goal };
    const dt = Math.max(0, Math.min(0.05, (now - then) / 1000));
    then = now;
    let moving = false;
    for (const k of SIDES) {
      const d = at[k] - goal[k];
      const c = speed[k] + STIFF * d;
      const e = Math.exp(-STIFF * dt);
      at[k] = goal[k] + (d + c * dt) * e;
      speed[k] = (speed[k] - STIFF * c * dt) * e;
      if (still.matches || (Math.abs(at[k] - goal[k]) < 0.25 && Math.abs(speed[k]) < 1)) {
        at[k] = goal[k];
        speed[k] = 0;
      } else {
        moving = true;
      }
    }
    paint();
    if (moving || now < until) frame = requestAnimationFrame(tick);
  };
  // Keep the marker on its row for the next ms milliseconds (while something animates), and until it has settled.
  const follow = (ms = 0) => {
    if (!target) return;
    until = Math.max(until, performance.now() + ms);
    if (!frame) {
      then = performance.now();
      frame = requestAnimationFrame(tick);
    }
  };
  const snap = () => {
    if (!target) return;
    const el = shown(target);
    at = box(el);
    aim = { el, box: { ...at } };
    speed = { x: 0, y: 0, w: 0, h: 0 };
    paint();
  };

  // Groups fold one at a time. A group being shut stays drawn until its rows have slid away.
  const setOpen = (d, open) => {
    if (open) {
      for (const other of nav.querySelectorAll('.nav-parent[open]')) if (other !== d) setOpen(other, false);
      if (!d.open) {
        d.classList.add('is-shut');
        d.open = true;
        void d.offsetHeight; // draw it shut first, so it opens
      }
      d.classList.remove('is-shut');
    } else if (d.open && !d.classList.contains('is-shut')) {
      d.classList.add('is-shut');
      setTimeout(() => {
        if (!d.classList.contains('is-shut')) return; // opened again meanwhile
        d.open = false;
        d.classList.remove('is-shut');
      }, still.matches ? 0 : 280);
    }
    follow(320);
  };

  // Icons only: every icon has a tooltip; a group's pages pop out beside its icon (on hover, click, Enter or →).
  const tip = document.createElement('div');
  tip.className = 'nav-tip';
  tip.setAttribute('aria-hidden', 'true');
  side.append(tip);
  let fly = null; // { d, el, hover }: the open pop-out, and whether only hovering keeps it open
  let flyTimer = 0;
  let drag = null; // see Reordering below
  const hideTip = () => tip.classList.remove('is-on');
  const closeFly = (refocus = false) => {
    clearTimeout(flyTimer);
    if (!fly) return;
    const summary = fly.d.querySelector('summary');
    fly.el.remove();
    summary.setAttribute('aria-expanded', 'false');
    summary.removeAttribute('aria-controls');
    fly = null;
    if (refocus) summary.focus();
  };
  const showTip = (link) => {
    if (!mini() || drag?.live) return;
    if (fly?.hover) closeFly();
    if (fly) return;
    tip.textContent = link.textContent.trim();
    const r = link.getBoundingClientRect();
    tip.style.left = `${r.right + 12}px`;
    tip.style.top = `${r.top + r.height / 2}px`;
    tip.classList.add('is-on');
  };
  const leaveFly = (e) => {
    if (e.pointerType === 'mouse' && fly?.hover) flyTimer = setTimeout(closeFly, 240);
  };
  const openFly = (d, focus, hover) => {
    clearTimeout(flyTimer);
    hideTip();
    if (fly?.d !== d) {
      closeFly();
      const summary = d.querySelector('summary');
      const el = document.createElement('div');
      el.className = 'nav-fly';
      el.id = `nav-fly-${d.parentElement.dataset.key}`;
      const title = document.createElement('p');
      title.className = 'nav-fly-title';
      title.setAttribute('aria-hidden', 'true');
      title.textContent = summary.textContent.trim();
      const list = document.createElement('ul');
      for (const a of d.querySelectorAll('.nav-sub a')) {
        const item = document.createElement('li');
        const link = document.createElement('a');
        link.className = 'nav-fly-link';
        link.href = a.href;
        link.textContent = a.textContent.trim();
        if (a.hasAttribute('aria-current')) link.setAttribute('aria-current', 'page');
        item.append(link);
        list.append(item);
      }
      el.append(title, list);
      d.after(el); // inside the menu, so Tab goes from the icon into its pages
      const r = summary.getBoundingClientRect();
      el.style.left = `${r.right + 12}px`;
      el.style.top = `${Math.max(8, Math.min(r.top - 7, innerHeight - el.offsetHeight - 8))}px`;
      el.addEventListener('pointerenter', () => clearTimeout(flyTimer));
      el.addEventListener('pointerleave', leaveFly);
      el.addEventListener('mousedown', (e) => {
        if (!e.target.closest('a')) e.preventDefault(); // a click on the title keeps the focus where it is
      });
      el.addEventListener('keydown', (e) => {
        const links = [...el.querySelectorAll('a')];
        const i = links.indexOf(document.activeElement);
        if (e.key === 'Escape') {
          e.stopPropagation();
          closeFly(true);
        } else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
          e.preventDefault();
          const next = e.key === 'ArrowDown' ? i + 1 : i < 0 ? -1 : i - 1;
          links[(next + links.length) % links.length].focus();
        }
      });
      summary.setAttribute('aria-controls', el.id);
      summary.setAttribute('aria-expanded', 'true');
      requestAnimationFrame(() => el.classList.add('is-on'));
      fly = { d, el, hover };
    } else if (!hover) {
      fly.hover = false; // a click keeps a pop-out opened by hovering
    }
    if (focus) fly.el.querySelector('a')?.focus();
  };

  for (const d of nav.querySelectorAll('.nav-parent')) {
    const summary = d.querySelector('summary');
    summary.addEventListener('click', (e) => {
      e.preventDefault();
      if (!mini()) setOpen(d, !d.open || d.classList.contains('is-shut'));
      else if (fly?.d === d && !fly.hover) closeFly(e.detail === 0);
      else openFly(d, e.detail === 0, false); // detail 0: Enter or Space, so the focus goes into the pop-out
    });
    summary.addEventListener('keydown', (e) => {
      if (mini() && !e.altKey && (e.key === 'ArrowRight' || e.key === 'ArrowDown')) {
        e.preventDefault();
        openFly(d, true, false);
      }
    });
    summary.addEventListener('pointerenter', (e) => {
      if (e.pointerType === 'mouse' && mini() && !drag) openFly(d, false, true);
    });
    summary.addEventListener('pointerleave', leaveFly);
    d.parentElement.addEventListener('focusout', (e) => {
      if (fly?.d === d && !d.parentElement.contains(e.relatedTarget)) closeFly();
    });
  }
  document.addEventListener('pointerdown', (e) => {
    if (fly && !fly.d.parentElement.contains(e.target)) closeFly();
  });
  nav.addEventListener('pointerover', (e) => {
    const link = e.target.closest('a.nav-link');
    if (e.pointerType === 'mouse' && link && !link.closest('.nav-sub')) showTip(link);
  });
  nav.addEventListener('pointerout', (e) => {
    const link = e.target.closest('a.nav-link');
    if (link && !link.contains(e.relatedTarget)) hideTip();
  });
  nav.addEventListener('focusin', (e) => {
    if (e.target.matches('.nav-link:focus-visible') && !e.target.closest('.nav-sub')) showTip(e.target);
  });
  nav.addEventListener('focusout', hideTip);
  nav.addEventListener('scroll', () => {
    hideTip();
    closeFly();
  }, { passive: true });

  // Folding to icons: the button in the bar, or Ctrl/⌘+B. Only on a wide screen; the drawer is always full width.
  const shortcut = /Mac|iPhone|iPad/.test(navigator.platform) ? '⌘B' : 'Ctrl+B';
  const syncToggle = () => {
    const folded = html.dataset.nav === 'collapsed';
    const label = folded ? T('expand') : T('collapse');
    toggle.setAttribute('aria-expanded', String(!folded));
    toggle.setAttribute('aria-label', label);
    toggle.title = `${label}（${shortcut}）`;
    for (const summary of nav.querySelectorAll('.nav-parent > summary')) {
      if (mini()) summary.setAttribute('aria-expanded', String(fly?.d === summary.parentElement));
      else summary.removeAttribute('aria-expanded');
    }
  };
  const fold = (on) => {
    if (on) html.dataset.nav = 'collapsed';
    else delete html.dataset.nav;
    closeFly();
    hideTip();
    syncToggle();
    remember({ collapsed: on });
    follow(400);
  };
  toggle.addEventListener('click', () => fold(html.dataset.nav !== 'collapsed'));
  wide.addEventListener('change', () => {
    closeFly();
    hideTip();
    syncToggle();
    snap();
  });

  // The width: drag the menu's edge, or focus it and use ←/→ (Shift for bigger steps), Home/End; double-click resets it
  // to the usual one (layout.twig, admin.css).
  const usual = grip.getAttribute('aria-valuenow');
  const setWidth = (px) => {
    const w = Math.round(Math.min(MAX, Math.max(MIN, px)));
    html.style.setProperty('--side', `${w}px`);
    grip.setAttribute('aria-valuenow', w);
    snap();
    return w;
  };
  const kept = parseFloat(html.style.getPropertyValue('--side')); // set by admin-early.js
  if (kept) grip.setAttribute('aria-valuenow', kept);
  grip.addEventListener('pointerdown', (e) => {
    if (e.button || mini() || !wide.matches) return;
    e.preventDefault();
    grip.setPointerCapture(e.pointerId);
    const x0 = e.clientX;
    const w0 = side.getBoundingClientRect().width;
    let w = null; // a click on the edge that drags nothing keeps nothing
    html.classList.add('nav-resizing');
    const resize = (ev) => { if (w !== null || ev.clientX !== x0) w = setWidth(w0 + ev.clientX - x0); };
    const done = () => {
      html.classList.remove('nav-resizing');
      grip.removeEventListener('pointermove', resize);
      grip.removeEventListener('pointerup', done);
      grip.removeEventListener('pointercancel', done);
      if (w !== null) remember({ side: w });
    };
    grip.addEventListener('pointermove', resize);
    grip.addEventListener('pointerup', done);
    grip.addEventListener('pointercancel', done);
  });
  grip.addEventListener('dblclick', () => {
    html.style.removeProperty('--side');
    grip.setAttribute('aria-valuenow', usual);
    remember({ side: undefined });
    follow(400);
  });
  grip.addEventListener('keydown', (e) => {
    const now = Number(grip.getAttribute('aria-valuenow'));
    const step = e.shiftKey ? 40 : 10;
    const next = { ArrowLeft: now - step, ArrowRight: now + step, Home: MIN, End: MAX }[e.key];
    if (next === undefined) return;
    e.preventDefault();
    remember({ side: setWidth(next) });
  });

  // Reordering. A mouse drag starts after 4 px; a touch drag after a 350 ms press that has not moved. The neighbours
  // slide out of the way (FLIP); on drop the order of that list is saved under the pages' route names.
  let mute = 0; // the click that ends a drag is not a click
  const keysOf = (list) => [...list.children].map((li) => li.dataset.key);
  const slide = (items, change) => {
    const before = items.map((el) => el.getBoundingClientRect().top);
    for (const el of items) for (const a of el.getAnimations()) if (a.id === 'slide') a.cancel();
    change();
    items.forEach((el, i) => {
      const dy = before[i] - el.getBoundingClientRect().top;
      if (dy && !still.matches) el.animate([{ transform: `translateY(${dy}px)` }, { transform: 'none' }], { duration: 200, easing: EASE, id: 'slide' });
    });
    follow(220);
  };
  const saveOrder = (list, li) => {
    const order = keysOf(list);
    remember({ order: { ...read(localStorage, STATE).order, [list.dataset.list]: order } });
    live.textContent = T('moved', { name: li.querySelector('.nav-text').textContent, n: order.indexOf(li.dataset.key) + 1 });
  };
  const lift = () => {
    const d = drag;
    d.live = true;
    clearTimeout(d.timer);
    try {
      d.handle.setPointerCapture(d.id);
    } catch {
      // the pointer is already gone; pointerup tidies up
    }
    d.order = keysOf(d.list).join();
    d.next = d.li.nextElementSibling;
    d.top = d.li.offsetTop;
    d.min = d.list.firstElementChild.offsetTop;
    d.max = d.list.lastElementChild.offsetTop + d.list.lastElementChild.offsetHeight - d.li.offsetHeight;
    d.li.classList.add('is-dragging');
    nav.classList.add('is-sorting');
    closeFly();
    hideTip();
  };
  const settle = (d, keep) => {
    const y = d.li.getBoundingClientRect().top;
    if (!keep) slide([...d.list.children].filter((el) => el !== d.li), () => d.list.insertBefore(d.li, d.next));
    d.li.style.transform = '';
    const dy = y - d.li.getBoundingClientRect().top;
    const done = () => {
      d.li.classList.remove('is-dragging');
      nav.classList.remove('is-sorting');
    };
    if (dy && !still.matches) d.li.animate([{ transform: `translateY(${dy}px)` }, { transform: 'none' }], { duration: 180, easing: EASE }).finished.then(done, done);
    else done();
    follow(220);
    if (keep && keysOf(d.list).join() !== d.order) saveOrder(d.list, d.li);
  };
  nav.addEventListener('pointerdown', (e) => {
    const handle = e.target.closest('.nav-link');
    if (drag?.live || e.button || !e.isPrimary || !handle) return;
    clearTimeout(drag?.timer);
    const li = handle.closest('.nav-item');
    drag = li.parentElement.children.length < 2 ? null
      : { li, list: li.parentElement, handle, id: e.pointerId, x0: e.clientX, y0: e.clientY, touch: e.pointerType === 'touch', live: false };
    if (drag?.touch) drag.timer = setTimeout(lift, 350);
  });
  addEventListener('pointermove', (e) => {
    const d = drag;
    if (!d || e.pointerId !== d.id || d.cancelled) return;
    if (!d.live) {
      const far = Math.hypot(e.clientX - d.x0, e.clientY - d.y0);
      if (d.touch && far > 8) {
        clearTimeout(d.timer); // moved before the press counted: a scroll
        drag = null;
      } else if (!d.touch && far > 4) {
        lift();
      }
      if (!d.live) return;
    }
    const want = Math.min(d.max, Math.max(d.min, d.top + e.clientY - d.y0));
    // It takes a neighbour's place once its leading edge passes the neighbour's middle, so it reaches either end
    // of the list, whatever the rows' heights.
    const mid = (el) => el.offsetTop + el.offsetHeight / 2;
    const others = [...d.list.children].filter((el) => el !== d.li);
    const before = others.find((el) => (el.offsetTop < d.li.offsetTop ? want < mid(el) : want + d.li.offsetHeight <= mid(el))) ?? null;
    if (d.li.nextElementSibling !== before) slide(others, () => d.list.insertBefore(d.li, before));
    d.li.style.transform = `translateY(${want - d.li.offsetTop}px)`;
    follow();
  });
  const drop = (e) => {
    const d = drag;
    if (!d || e.pointerId !== d.id) return;
    drag = null;
    clearTimeout(d.timer);
    if (!d.live) return;
    mute = performance.now() + 400;
    if (!d.cancelled) settle(d, e.type === 'pointerup'); // a cancelled pointer puts the item back
  };
  addEventListener('pointerup', drop);
  addEventListener('pointercancel', drop);
  nav.addEventListener('touchmove', (e) => {
    if (drag?.live) e.preventDefault(); // the finger drags the item, not the page
  }, { passive: false });
  nav.addEventListener('contextmenu', (e) => {
    if (drag) e.preventDefault(); // a long press starts a drag, not the link's menu
  });
  nav.addEventListener('click', (e) => {
    if (performance.now() > mute) return;
    mute = 0;
    e.preventDefault();
    e.stopImmediatePropagation();
  }, true);
  nav.addEventListener('keydown', (e) => {
    const handle = e.target.closest('.nav-link');
    if (!handle || !e.altKey || e.ctrlKey || e.metaKey || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) return;
    e.preventDefault();
    const li = handle.closest('.nav-item');
    const list = li.parentElement;
    const other = e.key === 'ArrowUp' ? li.previousElementSibling : li.nextElementSibling;
    if (!other) return;
    slide([...list.children], () => list.insertBefore(li, e.key === 'ArrowUp' ? other : other.nextElementSibling));
    handle.focus();
    saveOrder(list, li);
  });

  document.addEventListener('keydown', (e) => {
    if ((e.ctrlKey || e.metaKey) && !e.altKey && !e.shiftKey && (e.key === 'b' || e.key === 'B') && wide.matches) {
      e.preventDefault();
      fold(html.dataset.nav !== 'collapsed');
    } else if (e.key === 'Escape') {
      if (drag?.live && !drag.cancelled) {
        drag.cancelled = true;
        settle(drag, false);
      } else if (fly) {
        closeFly(fly.el.contains(document.activeElement));
      } else if (drawer?.checked) {
        drawer.checked = false;
        drawer.focus();
      }
    }
  });

  // A click lights the item and sends the marker there without waiting for the page, and notes when and from where: the
  // next page goes on with the glide (admin-early.js draws its first frame, below the rest).
  const light = (link) => {
    for (const a of nav.querySelectorAll('[aria-current]')) a.removeAttribute('aria-current');
    link?.setAttribute('aria-current', 'page');
    target = link;
  };
  nav.addEventListener('click', (e) => {
    const link = e.target.closest('a[href]');
    if (!link || e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    const from = at && { ...at };
    light(link);
    write(sessionStorage, MOVE, { scroll: nav.scrollTop, t: Date.now(), at: from, to: box(shown(link)) });
    if (from) follow();
  });
  addEventListener('beforeunload', () => {
    if (!unsaved() || target === current) return; // else the browser asks about the changes: the page may stay
    light(current);
    write(sessionStorage, MOVE, { scroll: nav.scrollTop });
    follow();
  });
  addEventListener('pagehide', () => write(sessionStorage, MOVE, { ...read(sessionStorage, MOVE), scroll: nav.scrollTop }));
  addEventListener('pageshow', (e) => {
    if (!e.persisted) return; // back from the browser's page cache: as it was left, minus anything popped open
    if (drawer) drawer.checked = false;
    closeFly();
    hideTip();
    light(current);
    snap();
  });

  const arrive = (gliding) => {
    const move = read(sessionStorage, MOVE);
    if (Number.isFinite(move.scroll)) nav.scrollTop = move.scroll;
    if (current) {
      const el = shown(current);
      const r = el.getBoundingClientRect();
      const n = nav.getBoundingClientRect();
      if (r.top < n.top || r.bottom > n.bottom) nav.scrollTop += r.top - n.top - (n.height - r.height) / 2; // keep it in view
      snap();
      // Still on its way from the last page: on from where it is by now, as fast as it goes there.
      const s = (Date.now() - move.t) / 1000;
      if (gliding(s) && move.at && move.to) {
        const e = Math.exp(-STIFF * s);
        for (const k of SIDES) {
          const d = move.at[k] - move.to[k];
          at[k] = move.to[k] + d * (1 + STIFF * s) * e;
          speed[k] = -d * STIFF * STIFF * s * e;
        }
        paint();
        follow();
      }
      marker.classList.add('is-on');
      nav.classList.add('nav-live');
    }
    html.classList.remove('nav-arriving');
    write(sessionStorage, MOVE, { scroll: nav.scrollTop });
  };
  arrive(() => html.classList.contains('nav-arriving'));
  // Made ready before its click: what the click noted can only be read once the page shows.
  if (document.prerendering) document.addEventListener('prerenderingchange', () => arrive((s) => s >= 0 && s < 0.4 && !still.matches), { once: true });
  syncToggle();

  // Another page took the place of this one (Pages in place): href is that of its item. The drawer of a phone closes.
  return (href, title) => {
    const link = [...nav.querySelectorAll('.nav-link[href]')].find((a) => a.getAttribute('href') === href) ?? null;
    const moved = link !== target;
    current = link;
    light(link);
    marker.classList.toggle('is-on', Boolean(link));
    nav.classList.toggle('nav-live', Boolean(link));
    if (link && at && moved) follow(); // by the back button: it was not clicked
    else if (link && !at) snap();
    write(sessionStorage, MOVE, { scroll: nav.scrollTop });
    hideTip();
    closeFly();
    if (drawer) drawer.checked = false;
    live.textContent = title;
  };
}

// ---- HTTPS ----
// Whether the site opens with https from here too (https.php): where the server cannot find out itself, this tells it.
if (document.body.dataset.https) {
  fetch(document.body.dataset.https, { cache: 'no-store', credentials: 'omit' })
    .then((res) => (res.ok ? res.text() : ''))
    .then((answer) => answer && post('?r=prefs.https', { answer }))
    .catch(() => {}); // no certificate yet
}
