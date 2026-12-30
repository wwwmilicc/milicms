// The rich text editor (TinyMCE) of 图文 fields and of labels of the type 编辑器: the page of an entry and 标签 load it
// before admin.js (editor-head.twig), whose T(), ask() and shrink() it uses. What it may produce is also what the server
// keeps (purify_details, editor.php). Its pictures and attachments are uploaded at once (editor.image, editor.file) and
// stay the site's own: a picture of another site is not taken over. A video is stored as the <iframe> of its player, which
// the server writes; here a plate stands for it, as the admin loads nothing from other sites.
'use strict';

const RICH = {
  plugins: 'lists advlist link autolink table charmap searchreplace fullscreen autoresize',
  toolbar_mode: 'wrap',
  toolbar: 'undo redo painter removeformat | blocks fontfamily fontsize | bold italic underline strikethrough superscript subscript forecolor backcolor | '
    + 'alignleft aligncenter alignright alignjustify | bullist numlist outdent indent firstline lineheight | link photo video attach table more | tidy searchreplace html fullscreen',
  valid_elements: 'p/div[style],br,strong/b,em/i,u,s/strike/del,sub,sup,span[style|class|contenteditable|data-video],h2/h1[style],h3[style],h4/h5/h6[style],ul[style],ol[style],li[style],a[href|title|target],'
    + 'table[style],thead,tbody/tfoot,tr,th[colspan|rowspan|style],td[colspan|rowspan|style],pre,code,blockquote,hr,img[src|alt|width|height|style],iframe[src|title]',
  valid_styles: { '*': 'text-align,text-indent,line-height,color,background-color,font-family,font-size,padding-left,vertical-align,list-style-type', table: 'width', td: 'width', th: 'width', img: 'float' },
  formats: {
    ...Object.fromEntries(['left', 'center', 'right', 'justify'].map((side) => [`align${side}`, { selector: 'p,h2,h3,h4,li,td,th', styles: { textAlign: side } }])),
    underline: { inline: 'u', exact: true },
    strikethrough: { inline: 's', exact: true },
    firstline: { selector: 'p', styles: { textIndent: '2em' } },
  },
  font_size_formats: '12px 14px 15px 16px 18px 20px 24px 28px 32px 40px 48px',
  line_height_formats: '1 1.25 1.5 1.75 2 2.5 3',
  advlist_number_styles: 'default,lower-alpha,upper-alpha,lower-roman,upper-roman',
  // Dark, clear and pale: for headings, for words that stand out, and for behind a text.
  color_cols: 8,
  color_map: ['1F2937', '991B1B', '9A3412', '854D0E', '166534', '115E59', '1E40AF', '6B21A8', '6B7280', 'DC2626', 'EA580C', 'CA8A04', '16A34A', '0D9488', '2563EB', '9333EA',
    'D1D5DB', 'FCA5A5', 'FDBA74', 'FDE047', '86EFAC', '5EEAD4', '93C5FD', 'D8B4FE', 'FFFFFF', 'FEE2E2', 'FFEDD5', 'FEF9C3', 'DCFCE7', 'CCFBF1', 'DBEAFE', 'F3E8FF'].flatMap((c) => [c, `#${c}`]),
  table_toolbar: 'tableinsertrowbefore tableinsertrowafter tabledeleterow | tableinsertcolbefore tableinsertcolafter tabledeletecol | tablemergecells tablesplitcells | tablerowheader tablecellbackgroundcolor | tabledelete',
  table_sizing_mode: 'relative', table_use_colgroups: false, table_header_type: 'sectionCells', table_appearance_options: false, table_advtab: false, table_row_advtab: false, table_cell_advtab: false,
  table_default_attributes: {}, table_default_styles: { width: '100%' },
  visual: false, menubar: false, statusbar: true, elementpath: true, resize: false, help_accessibility: false, promotion: false, branding: false, license_key: 'gpl',
  entity_encoding: 'raw', convert_urls: false, contextmenu: 'link table', link_default_protocol: 'https', link_title: false,
  object_resizing: 'img,table', paste_data_images: true, automatic_uploads: true,
  min_height: 380, autoresize_bottom_margin: 32, toolbar_sticky: true,
  charmap_append: Array.from('😀😄😊😉😍😘🤗🤔😎😅😂😭😡😴👍👎👏🙏💪👌✌🤝👋☝👉👈👇👆❤💖💔⭐🌟✨🔥🎉🎁🎂🎈🏆🥇🎯✅❌⭕❗❓⚠🚫🔔📢📣💡🔍🔒🔑🔗📌📎✏📝📅⏰📞📱📧💻📷🎬🎵📦🚚🚗✈🏠🏢🏭🛒💰💳📈📉📊☀🌙☁🌈🌧❄🌲🌸🌹🍀🍎☕🍵🍚🍰🐶🐱🐼', (c) => [c.codePointAt(0), 'emoji']),
  content_style: `body { font: 16px/1.75 -apple-system, "Segoe UI", "Microsoft YaHei", Roboto, "Helvetica Neue", sans-serif; margin: 20px 24px; } h2 { font-size: 1.5em; } h3 { font-size: 1.25em; } h4 { font-size: 1.05em; } p { margin: 0 0 1em; }
    img { max-width: 100%; height: auto; border-radius: 4px; } img[style*="float"] { max-width: 50%; } img[style*="left"] { margin: 6px 24px 12px 0; } img[style*="right"] { margin: 6px 0 12px 24px; }
    table { border-collapse: collapse; } th, td { border: 1px solid #ccc; padding: 6px 10px; } th { background: #f3f4f6; }
    blockquote { margin: 1em 0; padding: 2px 18px; border-left: 3px solid #c6ccd7; color: #555; } hr { border: 0; border-top: 1px solid #ccc; } pre { padding: 12px 16px; border-radius: 6px; background: #f3f4f6; white-space: pre-wrap; }
    body.painting, body.painting * { cursor: copy; } body.full { max-width: 880px; margin-inline: auto; padding-inline: 24px; }
    .video { display: flex; align-items: center; justify-content: center; max-width: 640px; aspect-ratio: 16 / 9; border-radius: 8px; background: #1b2438; color: #fff; font-size: 15px; } .video::before { content: "▶"; margin-right: .6em; font-size: 1.5em; }`,
};
const ICONS = {
  firstline: '<path d="M4 5h16v2H4zm7 4h9v2h-9zm0 4h9v2h-9zm-7 4h16v2H4zm0-8.2 3.6 3.2L4 15.2z"/>',
  tidy: '<path d="m4.6 21.1-1.7-1.7L13.2 9.1l1.7 1.7zM14.3 8l1.1-1.1 1.7 1.7L16 9.7zM19 11l.9 2.1 2.1.9-2.1.9L19 17l-.9-2.1L16 14l2.1-.9zM8 2l1.2 2.8L12 6 9.2 7.2 8 10 6.8 7.2 4 6l2.8-1.2zM18.5 2l.7 1.8 1.8.7-1.8.7-.7 1.8-.7-1.8-1.8-.7 1.8-.7z"/>',
  wrapleft: '<path d="M4 6h8v7H4zm10 0h6v2h-6zm0 5h6v2h-6zM4 16h16v2H4z"/>',
  wrapright: '<path d="M12 6h8v7h-8zM4 6h6v2H4zm0 5h6v2H4zm0 5h16v2H4z"/>',
};
// In a narrow box, as on a phone: one row with the most used ones, the others behind its last button.
const NARROW = 'fullscreen bold italic | link photo | undo redo painter removeformat | blocks fontfamily fontsize | underline strikethrough superscript subscript forecolor backcolor | '
  + 'alignleft aligncenter alignright alignjustify | bullist numlist outdent indent firstline lineheight | video attach table more | tidy searchreplace html';
const PHOTO = '?r=media&file='; // the address of a picture in the admin
const MEDIA = '/upload/media/'; // …and on the site, as HTML 源码 shows it
const WIDTHS = [240, 360, 480, 640, 800];
const ATTACHMENTS = '.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.zip';

/** Turns the rich text boxes that can be seen into editors; one in a language's closed tab waits until the tab opens. */
function richEditors() {
  if (!window.tinymce) return;
  for (const area of document.querySelectorAll('textarea.rich:not([id])')) {
    if (!area.offsetParent) continue;
    area.id = tinymce.DOM.uniqueId('rich-');
    const dark = document.documentElement.dataset.theme === 'dark' || (document.documentElement.dataset.theme === 'auto' && matchMedia('(prefers-color-scheme: dark)').matches);
    const lang = area.closest('[data-lang]')?.dataset.lang ?? '';
    const narrow = area.parentElement.clientWidth < 520;
    tinymce.init({
      ...RICH,
      target: area,
      base_url: new URL('assets/tinymce', document.baseURI).href,
      suffix: '.min',
      skin: dark ? 'oxide-dark' : 'oxide',
      language: document.documentElement.lang === 'en' ? 'en' : 'zh-CN', // en is built in; zh-CN is langs/zh-CN.js
      block_formats: T('block_formats'),
      font_family_formats: T('fonts'),
      ...(narrow && { toolbar: NARROW, toolbar_mode: 'sliding' }),
      toolbar_sticky_offset: document.querySelector('.top')?.offsetHeight ?? 0,
      link_list: (show) => ask(`?r=editor.links&lang=${encodeURIComponent(lang)}`).then((r) => show(r.links), () => show([])),
      images_upload_handler: async (blob) => {
        try {
          return (await uploadPhoto(area.form, new File([blob.blob()], blob.filename() || 'image.png', { type: blob.blob().type }))).src;
        } catch (e) {
          throw { message: e.message, remove: true }; // the form of TinyMCE's refusals: the picture goes, the message shows
        }
      },
      setup: (ed) => {
        ed.on('init', () => tinymce.addI18n(ed.options.get('language'), { 'Link list': T('site_pages'), 'User Defined': T('emoji') }));
        ed.on('FullscreenStateChanged', ({ state }) => ed.getBody().classList.toggle('full', state));
        for (const part of [photos, attachments, videos, painter, tidying, moreMenu, counter, sourceView]) part(ed, lang);
      },
    });
  }
}

const say = (ed, text) => ed.notificationManager.open({ text: ed.dom.encode(text), type: 'warning', timeout: 9000 });

/** Sends a picture to the media folder; returns its address in the admin and its size, or throws with what is wrong. */
async function uploadPhoto(form, file) {
  return ask('?r=editor.image', { method: 'POST', body: upload(form, 'image[]', await shrink(file)) }, file.name);
}

function upload(form, name, value) {
  const body = new FormData();
  body.append('csrf', form.elements.csrf.value);
  body.append(name, value);
  return body;
}

/** The files chosen on the computer, each given to send(); what is wrong with one is said, and the rest go on. */
function chooseFiles(ed, accept, send, then) {
  const input = Object.assign(document.createElement('input'), { type: 'file', accept, multiple: true });
  input.addEventListener('change', async () => {
    const done = [];
    ed.setProgressState(true);
    for (const file of input.files) {
      try {
        done.push(await send(file));
      } catch (e) {
        say(ed, e.message);
      }
    }
    ed.setProgressState(false);
    ed.focus();
    if (done.length) then(done);
  });
  input.click();
}

// ---- Pictures: uploaded from the computer, several at once; chosen from those uploaded before; described, sized, beside the text ----

function photos(ed) {
  const form = ed.getElement().form;
  const ui = ed.ui.registry;
  const chosen = () => (ed.selection.getNode().nodeName === 'IMG' ? ed.selection.getNode() : null);
  const picture = (p) => ed.dom.createHTML('img', { src: p.src, width: p.width, height: p.height, alt: '' });
  const insert = (list) => ed.insertContent(list.length === 1 ? picture(list[0]) : list.map((p) => `<p>${picture(p)}</p>`).join(''));
  const size = (img, width) => {
    const ratio = img.naturalWidth ? img.naturalHeight / img.naturalWidth : 0;
    ed.dom.setAttribs(img, { width: width || img.naturalWidth || null, height: ratio ? Math.round((width || img.naturalWidth) * ratio) : null });
  };
  const describe = () => {
    const img = chosen();
    if (img) ed.windowManager.open({
      title: T('photo_edit'),
      body: { type: 'panel', items: [{ type: 'input', name: 'alt', label: T('photo_alt') }, { type: 'input', name: 'width', label: T('photo_width'), inputMode: 'numeric' }] },
      initialData: { alt: img.alt, width: img.getAttribute('width') ?? '' },
      buttons: [{ type: 'cancel', text: 'Cancel' }, { type: 'submit', text: 'Save', buttonType: 'primary' }],
      onSubmit(api) {
        const { alt, width } = api.getData();
        ed.undoManager.transact(() => {
          ed.dom.setAttrib(img, 'alt', alt);
          size(img, Math.min(3000, parseInt(width, 10) || 0));
        });
        api.close();
      },
    });
  };
  ui.addMenuButton('photo', {
    icon: 'image',
    tooltip: T('photo'),
    fetch: (show) => show([
      { type: 'menuitem', icon: 'upload', text: T('photo_upload'), onAction: () => chooseFiles(ed, 'image/jpeg,image/png,image/webp', (file) => uploadPhoto(form, file), insert) },
      { type: 'menuitem', icon: 'gallery', text: T('photo_pick'), onAction: () => photoPicker(ed, insert) },
    ]),
  });

  // The buttons at a picture: where it stands, how large it is, what it shows.
  const beside = (side) => ({
    icon: `wrap${side}`,
    tooltip: T(`photo_${side}`),
    onAction: () => ed.undoManager.transact(() => {
      const img = chosen();
      if (!img) return;
      const on = img.style.float !== side;
      ed.dom.setStyle(img, 'float', on ? side : '');
      if (on && !(img.getAttribute('width') <= 480 && img.hasAttribute('width'))) size(img, 360);
      ed.nodeChanged();
    }),
    onSetup: (api) => {
      const show = () => api.setActive(chosen()?.style.float === side);
      ed.on('NodeChange', show);
      show();
      return () => ed.off('NodeChange', show);
    },
  });
  const alone = (side) => ({
    icon: `align-${side}`,
    tooltip: T(`photo_line_${side}`),
    onAction: () => ed.undoManager.transact(() => {
      ed.dom.setStyle(chosen(), 'float', '');
      ed.execCommand(`Justify${side[0].toUpperCase()}${side.slice(1)}`);
      ed.nodeChanged();
    }),
  });
  for (const side of ['left', 'right']) {
    ui.addIcon(`wrap${side}`, `<svg width="24" height="24">${ICONS[`wrap${side}`]}</svg>`);
    ui.addToggleButton(`photowrap${side}`, beside(side));
  }
  for (const side of ['left', 'center', 'right']) ui.addButton(`photo${side}`, alone(side));
  ui.addMenuButton('photosize', {
    text: T('photo_size'),
    fetch: (show) => {
      const img = chosen();
      const full = img?.naturalWidth || Infinity;
      const item = (text, width) => ({ type: 'menuitem', text, onAction: () => ed.undoManager.transact(() => size(img, width)) });
      show(img ? [...WIDTHS.filter((w) => w < full).map((w) => item(`${w} px`, w)), item(T('photo_full'), 0)] : []);
    },
  });
  ui.addButton('photoedit', { icon: 'edit-image', tooltip: T('photo_edit'), onAction: describe });
  ui.addButton('photodrop', { icon: 'remove', tooltip: 'Remove', onAction: () => ed.execCommand('Delete') });
  ui.addContextToolbar('photo', { predicate: (node) => node.nodeName === 'IMG', items: 'photoleft photocenter photoright | photowrapleft photowrapright | photosize photoedit | photodrop', position: 'node', scope: 'node' });

  ed.on('PastePostProcess', ({ node }) => ownPhotos(ed, node));
}

/** What comes from elsewhere: pictures of this site keep their place, by their address in the admin; those of others are left out. */
function ownPhotos(ed, node) {
  let left = 0;
  for (const img of node.querySelectorAll('img')) {
    const src = img.getAttribute('src') ?? '';
    const own = /\/upload\/media\/([^?#]+)$/.exec(src)?.[1] ?? /\?r=media&file=([^&#]+)$/.exec(src)?.[1];
    if (own) img.setAttribute('src', PHOTO + encodeURIComponent(decodeURIComponent(own)));
    else if (!/^(data|blob):/.test(src)) {
      img.remove();
      left++;
    }
  }
  if (left) say(ed, T('photo_foreign', { n: left }));
}

/** 选择已上传的图片: the pictures there are, the newest first, a page at a time; a click puts one into the text. */
function photoPicker(ed, insert) {
  const make = (tag, props = {}, ...kids) => {
    const el = Object.assign(document.createElement(tag), props);
    el.append(...kids);
    return el;
  };
  const list = make('ul', { className: 'picker' });
  const more = make('button', { type: 'button', textContent: T('picker_more') });
  const close = make('button', { type: 'button', textContent: T('picker_close') });
  const dialog = make('dialog', { className: 'modal wide' }, make('h2', { textContent: T('photo_pick') }), list, make('p', { className: 'buttons' }, more, close));
  let page = 0;
  const load = async () => {
    more.disabled = true;
    try {
      const data = await ask(`?r=editor.images&page=${++page}`);
      for (const p of data.images) {
        const pick = make('button', { type: 'button', title: `${p.name}  ${p.width}×${p.height}` }, make('img', { src: p.src, alt: p.name, loading: 'lazy' }));
        pick.addEventListener('click', () => {
          dialog.close();
          ed.focus();
          insert([p]);
        });
        list.append(make('li', {}, pick));
      }
      more.hidden = !data.more;
      if (!list.children.length) list.replaceWith(make('p', { className: 'empty-note', textContent: T('picker_none') }));
    } catch (e) {
      list.append(make('li', { className: 'hint', textContent: e.message }));
    }
    more.disabled = false;
  };
  more.addEventListener('click', load);
  close.addEventListener('click', () => dialog.close());
  dialog.addEventListener('close', () => dialog.remove());
  document.body.append(dialog);
  dialog.showModal();
  load();
}

// ---- Attachments: a link to the file, with its size; words that are selected become the link ----

function attachments(ed) {
  const form = ed.getElement().form;
  const weigh = (bytes) => (bytes < 1048576 ? `${Math.ceil(bytes / 1024)} KB` : `${(bytes / 1048576).toFixed(1)} MB`);
  const link = (f, text) => ed.dom.createHTML('a', { href: f.href, target: '_blank' }, ed.dom.encode(text));
  ed.ui.registry.addButton('attach', {
    icon: 'attachment',
    tooltip: T('attach'),
    onAction: () => chooseFiles(ed, ATTACHMENTS, (file) => ask('?r=editor.file', { method: 'POST', body: upload(form, 'file', file) }, file.name), (list) => {
      if (list.length === 1 && !ed.selection.isCollapsed() && ed.selection.getContent({ format: 'text' }).trim()) ed.execCommand('mceInsertLink', false, { href: list[0].href, target: '_blank' });
      else ed.insertContent(list.map((f) => `${link(f, f.name)} (${weigh(f.size)})`).join('<br>') + (list.length > 1 ? '<br>' : ''));
    }),
  });
}

// ---- Videos ----

function videos(ed) {
  const form = ed.getElement().form;
  const open = () => ed.windowManager.open({
    title: T('video'),
    body: { type: 'panel', items: [{ type: 'textarea', name: 'url', label: T('video_url'), placeholder: 'https://www.bilibili.com/video/BV…' }, { type: 'htmlpanel', html: `<p class="editor-hint">${T('video_help')}</p>` }] },
    buttons: [{ type: 'cancel', text: 'Cancel' }, { type: 'submit', text: T('video'), buttonType: 'primary' }],
    async onSubmit(api) {
      const body = upload(form, 'url', api.getData().url);
      api.block(T('busy_short'));
      try {
        const { src, name } = await ask('?r=editor.video', { method: 'POST', body });
        api.close();
        ed.insertContent(ed.dom.createHTML('p', {}, ed.dom.createHTML('iframe', { src, title: name }, '')) + '<p></p>');
      } catch (e) {
        api.unblock();
        ed.windowManager.alert(e.message);
      }
    },
  });
  ed.ui.registry.addButton('video', { icon: 'embed', tooltip: T('video'), onAction: open });
  ed.on('PreInit', () => {
    const { Node } = tinymce.html;
    ed.parser.addNodeFilter('iframe', (nodes) => {
      for (const node of nodes) {
        const plate = Node.create('span', { class: 'video', contenteditable: 'false', 'data-video': node.attr('src') ?? '' });
        const text = new Node('#text', 3);
        text.value = node.attr('title') || T('video');
        plate.append(text);
        node.replace(plate);
      }
    });
    ed.serializer.addAttributeFilter('data-video', (nodes) => {
      for (const node of nodes) node.replace(Node.create('iframe', { src: node.attr('data-video'), title: node.firstChild?.value ?? '' }));
    });
  });
}

// ---- 格式刷: how the text at the cursor looks, put on what is selected next; a double click keeps the brush until Esc ----

function painter(ed) {
  const MARKS = ['bold', 'italic', 'underline', 'strikethrough', 'superscript', 'subscript'];
  const LOOKS = { color: 'forecolor', 'background-color': 'hilitecolor', 'font-size': 'fontsize', 'font-family': 'fontname' };
  const LINES = ['text-align', 'text-indent', 'line-height'];
  let held = null;
  let button = null;
  const hold = (look) => {
    held = look;
    button?.setActive(Boolean(look));
    ed.getBody().classList.toggle('painting', Boolean(look));
  };
  const take = () => {
    // Of selected words it is the first one that counts; the selection itself may begin at the end of what stands before it.
    const range = ed.selection.getRng();
    const words = ed.selection.isCollapsed() ? null : ed.selection.getNode().ownerDocument.createTreeWalker(range.commonAncestorContainer, NodeFilter.SHOW_TEXT);
    let first = words && (words.root.nodeType === Node.TEXT_NODE ? words.root : words.nextNode());
    while (first && !(range.intersectsNode(first) && first.data.slice(first === range.startContainer ? range.startOffset : 0).trim())) first = words.nextNode();
    const at = first?.parentNode ?? ed.selection.getStart();
    const block = ed.dom.getParent(at, 'p,h2,h3,h4');
    const looks = {};
    for (let n = at; n && n !== ed.getBody() && !ed.dom.isBlock(n); n = n.parentNode) {
      for (const k of Object.keys(LOOKS)) looks[k] ||= n.style?.getPropertyValue(k) ?? '';
    }
    return { block: block?.nodeName.toLowerCase(), lines: LINES.map((k) => block?.style.getPropertyValue(k) ?? ''), marks: MARKS.filter((k) => ed.formatter.match(k, {}, at)), looks, keep: false, at: Date.now() };
  };
  const paint = () => ed.undoManager.transact(() => {
    if (!ed.selection.isCollapsed()) {
      ed.execCommand('RemoveFormat');
      for (const k of held.marks) ed.formatter.apply(k);
      for (const [k, value] of Object.entries(held.looks)) if (value) ed.formatter.apply(LOOKS[k], { value });
    }
    for (const b of ed.selection.getSelectedBlocks()) {
      if (!held.block || !/^(P|H[234])$/.test(b.nodeName)) continue;
      const to = b.nodeName.toLowerCase() === held.block ? b : ed.dom.rename(b, held.block);
      LINES.forEach((k, i) => ed.dom.setStyle(to, k, held.lines[i]));
    }
    ed.nodeChanged();
  });
  ed.ui.registry.addToggleButton('painter', {
    icon: 'format-painter',
    tooltip: T('painter'),
    onSetup: (api) => {
      button = api;
      return () => { button = null; };
    },
    onAction: () => {
      if (held && Date.now() - held.at < 450) held.keep = true;
      else hold(held ? null : take());
      ed.focus();
    },
  });
  ed.on('mouseup', () => {
    if (held) setTimeout(() => { // once the browser has the selection
      if (!held) return;
      paint();
      if (!held.keep) hold(null);
    });
  });
  ed.on('keydown', (e) => { if (e.key === 'Escape' && held) hold(null); });
}

// ---- 一键排版: what most articles need after they were pasted; what was ticked is remembered in this browser ----

function tidying(ed) {
  const KEY = 'editor-tidy';
  const bare = (s) => s.replace(/[\s\u00a0\u3000\ufeff]+/g, '');
  const holds = (el) => bare(el.textContent) !== '' || el.querySelector('img, .video, table, hr');
  const texts = (root) => {
    const walk = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    const list = [];
    while (walk.nextNode()) if (!walk.currentNode.parentElement.closest('pre, code, .video')) list.push(walk.currentNode);
    return list;
  };
  const WORK = {
    plain(body) {
      for (const el of body.querySelectorAll('[style]')) for (const k of ['color', 'background-color', 'font-family', 'font-size', 'line-height']) ed.dom.setStyle(el, k, '');
      for (const el of [...body.querySelectorAll('span:not([data-video])')]) if (!el.getAttribute('style')) ed.dom.remove(el, true);
    },
    empty(body) {
      for (const p of [...body.querySelectorAll('p')]) if (!holds(p) && p.parentElement.children.length > 1) p.remove();
    },
    half(body) {
      for (const n of texts(body)) {
        const s = n.data.replace(/[０-９Ａ-Ｚａ-ｚ]/g, (c) => String.fromCharCode(c.charCodeAt(0) - 0xfee0));
        if (s !== n.data) n.data = s;
      }
    },
    center(body) {
      for (const p of body.querySelectorAll('p')) if (bare(p.textContent) === '' && p.querySelector('img')) ed.dom.setStyles(p, { textAlign: 'center', textIndent: '' });
    },
    indent(body) {
      for (const p of body.querySelectorAll('p')) {
        if (p.closest('li, td, th') || bare(p.textContent) === '' || p.querySelector('.video') || /center|right/.test(p.style.textAlign)) continue;
        for (const n of texts(p)) { // the blanks that stood for the indent
          n.data = n.data.replace(/^[\s\u00a0\u3000]+/, '');
          if (n.data) break;
        }
        ed.dom.setStyle(p, 'textIndent', '2em');
      }
    },
  };
  let last = { plain: true, empty: true, half: false, center: true, indent: true };
  try {
    last = { ...last, ...JSON.parse(localStorage.getItem(KEY) ?? '{}') };
  } catch { /* storage switched off: the usual ones */ }
  ed.ui.registry.addIcon('tidy', `<svg width="24" height="24">${ICONS.tidy}</svg>`);
  ed.ui.registry.addButton('tidy', {
    icon: 'tidy',
    tooltip: T('tidy'),
    onAction: () => ed.windowManager.open({
      title: T('tidy'),
      body: { type: 'panel', items: [...Object.keys(WORK).map((name) => ({ type: 'checkbox', name, label: T(`tidy_${name}`) })), { type: 'htmlpanel', html: `<p class="editor-hint">${T('tidy_help')}</p>` }] },
      initialData: last,
      buttons: [{ type: 'cancel', text: 'Cancel' }, { type: 'submit', text: T('tidy_do'), buttonType: 'primary' }],
      onSubmit(api) {
        last = api.getData();
        try {
          localStorage.setItem(KEY, JSON.stringify(last));
        } catch { /* as above */ }
        ed.undoManager.transact(() => {
          for (const [name, work] of Object.entries(WORK)) if (last[name]) work(ed.getBody());
          if (!ed.getBody().firstChild) ed.setContent('');
        });
        ed.nodeChanged();
        api.close();
      },
    }),
  });
  ed.ui.registry.addIcon('firstline', `<svg width="24" height="24">${ICONS.firstline}</svg>`);
  ed.ui.registry.addToggleButton('firstline', {
    icon: 'firstline',
    tooltip: T('firstline'),
    onAction: () => ed.execCommand('mceToggleFormat', false, 'firstline'),
    onSetup: (api) => ed.formatter.formatChanged('firstline', api.setActive).unbind,
  });
}

// ---- 插入更多, and how much there is ----

function moreMenu(ed, lang) {
  const block = (name) => ed.execCommand('mceToggleFormat', false, name);
  const date = () => new Date().toLocaleDateString(lang || document.documentElement.lang, { dateStyle: 'long' });
  ed.ui.registry.addMenuButton('more', {
    icon: 'plus',
    tooltip: T('more'),
    fetch: (show) => show([
      { type: 'menuitem', icon: 'quote', text: T('more_quote'), onAction: () => block('blockquote') },
      { type: 'menuitem', icon: 'code-sample', text: T('more_code'), onAction: () => block('pre') },
      { type: 'menuitem', icon: 'horizontal-rule', text: T('more_line'), onAction: () => ed.execCommand('InsertHorizontalRule') },
      { type: 'separator' },
      { type: 'menuitem', icon: 'insert-character', text: T('more_signs'), onAction: () => ed.execCommand('mceShowCharmap') },
      { type: 'menuitem', icon: 'insert-time', text: T('more_date', { date: date() }), onAction: () => ed.insertContent(ed.dom.encode(date())) },
      { type: 'separator' },
      { type: 'togglemenuitem', icon: 'paste-text', text: T('more_plain'), active: ed.queryCommandState('mceTogglePlainTextPaste'), onAction: () => ed.execCommand('mceTogglePlainTextPaste') },
    ]),
  });
}

/** At the right of the line below the text: how many characters (a Latin word counts as one, as in Word), pictures and attachments. */
function counter(ed) {
  ed.on('init', () => {
    const out = Object.assign(document.createElement('span'), { className: 'editor-count' });
    ed.getContainer().querySelector('.tox-statusbar')?.append(out);
    let wait;
    const count = () => {
      const body = ed.getBody();
      if (!body) return;
      const text = [...body.childNodes].map((n) => n.innerText ?? n.textContent).join('\n');
      const n = (text.match(/[\p{Script=Han}\p{Script=Hiragana}\p{Script=Katakana}\p{Script=Hangul}]|[\p{L}\p{N}]+(?:['’.,-][\p{L}\p{N}]+)*/gu) ?? []).length;
      const pictures = body.querySelectorAll('img:not([data-mce-bogus])').length;
      out.textContent = T('count', { n: n.toLocaleString('en') }) + (pictures ? ` · ${T('count_photos', { n: pictures })}` : '');
    };
    ed.on('input change undo redo SetContent keyup', () => {
      clearTimeout(wait);
      wait = setTimeout(count, 250);
    });
    count();
  });
}

// ---- HTML 源码: the text as HTML, in colours, in the place of the editor ----
// Whatever leaves it (完成, saving, another tab) puts the HTML into the text, filtered as the editor does; only 取消 does not.

const sources = new WeakMap(); // an editor => what gives the HTML being written, while its 源码 is open

/** The text of the editor as it would be saved now. */
const writtenIn = (ed) => sources.get(ed)?.() ?? ed.getContent();

function sourceView(ed) {
  const outside = (html) => html.replaceAll(PHOTO, MEDIA).replaceAll(PHOTO.replace('&', '&amp;'), MEDIA);
  const inside = (html) => html.replace(/(<img\b[^>]*?\ssrc=["'])\/upload\/media\/([^"'?#]+)/gi, (m, start, file) => start + PHOTO.replace('&', '&amp;') + file);
  let area = null;
  let before = '';
  let drop = false;
  const leave = () => ed.execCommand('ToggleView', false, 'html');
  const draw = () => { area.previousElementSibling.innerHTML = coloured(area.value); };
  const write = (html) => {
    area.value = html;
    draw();
  };
  const take = () => {
    if (drop || area.value === before) return;
    const doc = new DOMParser().parseFromString(inside(area.value), 'text/html');
    ownPhotos(ed, doc.body);
    const was = parts(doc.body);
    ed.undoManager.transact(() => ed.setContent(doc.body.innerHTML));
    const left = [...was].filter((x) => !parts(new DOMParser().parseFromString(ed.getContent(), 'text/html').body).has(x));
    if (left.length) say(ed, T('source_left', { what: left.slice(0, 12).join(', ') }));
  };
  ed.ui.registry.addView('html', {
    buttons: [
      { type: 'button', text: T('source_lines'), onAction: () => write(laidOut(area.value)) },
      { type: 'button', text: 'Cancel', onAction: () => { drop = true; leave(); } },
      { type: 'button', text: T('source_done'), buttonType: 'primary', onAction: leave },
    ],
    onShow(api) {
      const pane = api.getContainer();
      if (!area) {
        pane.innerHTML = '<div class="source"><pre aria-hidden="true"></pre><textarea spellcheck="false" autocapitalize="off" autocomplete="off" wrap="soft"></textarea></div>';
        area = pane.querySelector('textarea');
        area.setAttribute('aria-label', T('source'));
        area.addEventListener('input', () => {
          draw();
          ed.setDirty(true);
        });
      }
      drop = false;
      const box = ed.getContainer();
      if (!ed.plugins.fullscreen?.isFullscreen()) box.style.height = `${Math.max(420, Math.min(box.offsetHeight, Math.round(innerHeight * 0.72)))}px`;
      write(before = laidOut(outside(ed.getContent())));
      sources.set(ed, () => inside(area.value));
      area.parentElement.scrollTop = 0;
      area.setSelectionRange(0, 0);
      area.focus({ preventScroll: true });
      if (box.getBoundingClientRect().top < 0) box.scrollIntoView({ block: 'start' });
    },
    onHide() {
      if (!sources.has(ed)) return;
      sources.delete(ed);
      take();
      setTimeout(() => ed.execCommand('mceAutoResize'));
    },
  });
  ed.ui.registry.addButton('html', { text: 'HTML', tooltip: T('source'), onAction: leave });
}

/** The names of the tags and attributes below $root, as they are written: <script>, onclick. */
function parts(root) {
  const same = { B: 'STRONG', I: 'EM', STRIKE: 'S', DEL: 'S', H1: 'H2', H5: 'H4', H6: 'H4', DIV: 'P', TFOOT: 'TBODY' };
  const found = new Set();
  for (const el of root.querySelectorAll('*')) {
    found.add(`<${(same[el.nodeName] ?? el.nodeName).toLowerCase()}>`);
    for (const { name } of el.attributes) if (!(el.nodeName === 'IFRAME' || (el.nodeName === 'IMG' && name === 'loading') || (el.nodeName === 'A' && name === 'rel'))) found.add(name);
  }
  return found;
}

/** The HTML with each block on a line of its own, those inside others further in; <pre> stays as it is. */
function laidOut(html) {
  const BLOCK = /^(p|h[1-6]|ul|ol|li|table|thead|tbody|tfoot|tr|th|td|blockquote|hr|pre|div)$/;
  let out = '';
  let depth = 0;
  let last = ''; // what stands before: '' or the start, the end of a block, or a text
  const line = () => { out += `${out ? '\n' : ''}${'  '.repeat(Math.max(0, depth))}`; };
  for (const [token, tag, name] of html.matchAll(/<pre\b[\s\S]*?<\/pre>|<!--[\s\S]*?-->|<(\/?)([a-z][a-z0-9]*)\b(?:[^>"']|"[^"]*"|'[^']*')*>|[^<]+|</gi)) {
    const whole = /^<pre/i.test(token);
    if (whole || (name && BLOCK.test(name.toLowerCase()))) {
      if (tag !== '/') {
        line();
        out += token;
        last = whole || /^hr$/i.test(name) ? 'end' : 'start';
        if (last === 'start') depth++;
      } else {
        depth--;
        if (last === 'end') line();
        out += token;
        last = 'end';
      }
    } else if (token.trim() === '' ? last === 'text' : true) {
      if (last === 'end') line();
      out += last === 'text' ? token.replace(/\s*\n\s*/g, ' ') : token.replace(/^\s+/, '').replace(/\s*\n\s*/g, ' ');
      last = 'text';
    }
  }
  return out.replace(/[ \t]+$/gm, '');
}

/** HTML as HTML that shows it in colours, a line at a time (admin.css, .source). */
function coloured(html) {
  const esc = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;');
  const marked = esc(html).replace(/&lt;!--[\s\S]*?(?:-->|$)|&lt;(\/?)([a-z][a-z0-9]*)((?:[^>"']|"[^"]*"|'[^']*')*)(>?)|&amp;(?:#\w+|\w+);/gi, (m, slash, name, rest, end) => {
    if (!name) return `<i class="${m.startsWith('&lt;') ? 'note' : 'sign'}">${m}</i>`;
    return `<i class="tag">&lt;${slash}${name}</i>${rest.replace(/([\w:-]+)(\s*=\s*)?("[^"]*"|'[^']*')?/g, (x, key, is = '', value = '') => `<i class="key">${key}</i>${is}${value && `<i class="value">${value}</i>`}`)}<i class="tag">${end}</i>`;
  });
  // A mark that runs over the end of a line is closed there and opened again on the next.
  let open = '';
  return marked.split('\n').map((l) => {
    const start = open;
    for (const [m] of l.matchAll(/<i class="\w+">|<\/i>/g)) open = m === '</i>' ? '' : m;
    return `<div>${start}${l || '\u200b'}${open && '</i>'}</div>`;
  }).join('');
}

// A form is sent once its texts have what is written in their 源码, and the pictures pasted into them are uploaded; one
// that could not be is said and taken out, and the form waits for another click.
document.addEventListener('submit', async (e) => {
  const form = e.target;
  const mine = (window.tinymce?.get() ?? []).filter((ed) => form.contains(ed.getElement()));
  for (const ed of mine) if (sources.has(ed)) ed.execCommand('ToggleView', false, 'html');
  const waiting = mine.filter((ed) => ed.getBody()?.querySelector('img[src^="blob:"], img[src^="data:"]'));
  if (!waiting.length) return;
  e.preventDefault();
  e.stopImmediatePropagation();
  const { submitter } = e;
  const done = (await Promise.all(waiting.map((ed) => ed.uploadImages()))).flat();
  if (done.every((r) => r.status)) form.requestSubmit(submitter);
}, true);
