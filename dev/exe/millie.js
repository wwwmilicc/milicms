// Makes assets/millie.png, the frames of 米莉 (cms/admin/assets/millie.svg) side by side for ui.rs, and
// prints how long each frame shows (MILLIE_MS of ui.rs): the window draws with GDI+, which has no SVG.
// Run from dev/exe: node millie.js <the folder of playwright-core>. Run again only when millie.svg changes.
const { chromium } = require(process.argv[2] || 'playwright-core');
const fs = require('fs');
const SIZE = 192;
(async () => {
  const svg = fs.readFileSync('../../cms/admin/assets/millie.svg', 'utf8');
  const total = +svg.match(/dur="(\d+)ms"/)[1];
  // Each frame's <animate>: values none;inline;none at keyTimes 0;start;end (the first inline;none, the last none;inline).
  const frames = [...svg.matchAll(/values="([^"]+)" keyTimes="([^"]+)"/g)].map(([, v, k]) => {
    const values = v.split(';'), times = k.split(';').map(Number), at = values.indexOf('inline');
    return [times[at], times[at + 1] ?? 1];
  });
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: SIZE * frames.length, height: SIZE } });
  const one = svg.replace('<svg ', `<svg width="${SIZE}" height="${SIZE}" `);
  await page.setContent(`<body style="margin:0;display:flex">${one.repeat(frames.length)}</body>`);
  await page.evaluate(frames => document.querySelectorAll('svg').forEach((s, i) => {
    s.pauseAnimations();
    s.setCurrentTime((frames[i][0] + frames[i][1]) / 2); // the middle of frame i, in seconds
  }), frames.map(([a, b]) => [a * total / 1000, b * total / 1000]));
  await page.screenshot({ path: 'assets/millie.png', omitBackground: true });
  await browser.close();
  console.log(JSON.stringify(frames.map(([a, b]) => Math.round((b - a) * total))));
})();
