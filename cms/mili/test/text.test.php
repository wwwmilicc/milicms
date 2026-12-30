<?php
// The helpers that must give the same text as the Node generator's.

test('esc escapes like the Node generator: &#39; for an apostrophe', function () {
    same('&lt;a href=&quot;x&quot;&gt;Tom &amp; Jerry&#39;s&lt;/a&gt;', esc('<a href="x">Tom & Jerry\'s</a>'));
    same('', esc(null));
    same('2026', esc(2026));
});

test('encode_uri_component encodes like JavaScript', function () {
    // encodeURIComponent("照片 (1)!*'~#%.webp") in Node
    same("%E7%85%A7%E7%89%87%20(1)!*'~%23%25.webp", encode_uri_component("照片 (1)!*'~#%.webp"));
});

test('js_trim also removes no-break and ideographic spaces', function () {
    same('a b', js_trim("\u{3000} a b\u{00A0}\t\r\n"));
    same('', js_trim("\u{FEFF} "));
    same('a?b', js_trim(" a\xFFb ")); // no UTF-8: no error
});

test('fmt fills known placeholders and keeps unknown ones', function () {
    same('Photo 1 of 3 {x}', fmt('Photo {n} of {total} {x}', ['n' => 1, 'total' => 3]));
});

test('page_url puts every language but the default in its own folder', function () {
    same('/', page_url('en', '', 'en'));
    same('/zh/', page_url('zh', '', 'en'));
    same('/fr/products/home-decor/', page_url('fr', 'products/home-decor/', 'en'));
});

test('publishable: only site file types, never outside the folder or in .well-known', function () {
    foreach (['index.html', 'zh/products/index.html', 'sitemap.xml', 'robots.txt', '.htaccess', 'web.config', 'assets/fonts/a.woff2', 'assets/fonts/a.ttf', 'assets/fonts/a.EOT', 'assets/fonts/a.otf', 'images/products/a/b/01.WEBP'] as $ok) ok(publishable($ok), $ok);
    foreach (['x.php', 'assets/x.phtml', 'a.svg', '../index.html', 'a/../../b.html', '/etc/x.txt', '.well-known/acme/x.txt', 'C:/x.html', 'a\\b.html'] as $bad) ok(!publishable($bad), $bad);
    // Some servers run x.php.jpg as PHP.
    foreach (['images/products/a/x.php.jpg', 'assets/x.PHP5.css', 'a/b.phtml.html', 'x.asp.png'] as $bad) ok(!publishable($bad), $bad);
    foreach (['assets/js/swiper.min.js', 'images/products/a/x.photo.jpg', 'images/products/shop/a.webp'] as $ok) ok(publishable($ok), $ok);
});

test('a photo\'s name may not hide a program: some servers run x.php.jpg as PHP', function () {
    foreach (['a/b/01.webp', 'x.photo.jpg', 'files/a.pdf', '中文 名.png', 'shop/a.jpg'] as $ok) ok(preg_match(MEDIA_FILE, $ok) === 1, $ok);
    foreach (['x.php.jpg', 'a/x.PHP5.png', 'x.phtml.webp', 'x.asp.pdf'] as $bad) ok(!preg_match(MEDIA_FILE, $bad), $bad);
});
