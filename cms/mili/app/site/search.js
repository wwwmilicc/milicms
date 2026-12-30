// 站内搜索 of a static site (plan §21): the build writes /search/search.js (this file) and, for each language, the
// published pages as /search/LANG.js (window.cmsSearch = [{t: title, u: address, s: summary, c: section, d: date,
// x: more text}]). The search page of the theme loads both ({search:index}, {search:script}) and has
//   <form data-search action="{search:link}"><input name="q"> …</form>
//   <p data-search-count data-none="nothing found" data-some="{n} pages"></p>
//   <ul data-search-results></ul>
// The words of ?q= must all be in a page, in any case; the results are made with textContent, never as HTML.
(function () {
  var list = document.querySelector('[data-search-results]');
  var pages = window.cmsSearch;
  if (!list || !Array.isArray(pages)) return;
  var q = (new URLSearchParams(location.search).get('q') || '').trim();
  var input = document.querySelector('[data-search] [name="q"]');
  if (input) input.value = q;
  if (!q) return;
  var words = q.toLowerCase().split(/\s+/).filter(Boolean);
  var hits = pages.filter(function (p) {
    var text = [p.t, p.s, p.c, p.x].join(' ').toLowerCase();
    return words.every(function (w) { return text.indexOf(w) !== -1; });
  });
  var count = document.querySelector('[data-search-count]');
  if (count) count.textContent = (hits.length ? count.dataset.some || '{n}' : count.dataset.none || '').replace('{n}', hits.length);
  hits.forEach(function (p) {
    var li = document.createElement('li');
    var a = document.createElement('a');
    a.href = p.u;
    a.textContent = p.t;
    li.appendChild(a);
    if (p.c || p.d) {
      var meta = document.createElement('small');
      meta.textContent = [p.c, p.d].filter(Boolean).join(' · ');
      li.appendChild(meta);
    }
    if (p.s) {
      var s = document.createElement('p');
      s.textContent = p.s.length > 160 ? p.s.slice(0, 160) + '…' : p.s;
      li.appendChild(s);
    }
    list.appendChild(li);
  });
})();
