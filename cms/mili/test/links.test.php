<?php
// The link check, with the cases of mili/test/build.test.js.

test('check_links finds missing files and anchors, decodes encoded names', function () {
    $d = scratch('links');
    write_file("$d/ok/index.html", '<p>ok</p>');
    write_file("$d/images/a b.webp", 'x');
    write_file("$d/index.html",
        '<a href="/ok/"></a><a href="/#here"></a><a href="/#nothere"></a><link href="/missing.css">'
        . '<img src="/images/a%20b.webp"><a href="https://x.com/"></a><a href="mailto:a@b.c"></a><a href="/?product=fans#here"></a><p id="here"></p>'
        . '<a href="#here"></a><a href="#gone"></a><a href="#"></a>');
    $found = check_links($d);
    sort($found);
    same(['/index.html：断链 #', '/index.html：断链 #gone', '/index.html：断链 /#nothere', '/index.html：断链 /missing.css'], $found);
});

test('check_links: a file beside html/ is there; an address in a text is no link; a style sheet of the theme names its files from itself', function () {
    $d = scratch('links-beside');
    write_file("$d/index.html", '<link href="/template/t/assets/css/a.css"><img alt=\'a > b\' src="/upload/media/x.webp"><img src="/upload/media/y.webp"><pre>&lt;img src="/gone.webp"&gt;</pre><IMG
        SRC="/no" src="/gone.png">');
    same(['/index.html：断链 /upload/media/y.webp', '/index.html：断链 /gone.png'], check_links($d, ['template/t/assets/css/a.css' => true, 'upload/media/x.webp' => true]));
    same(['../img/x.png', 'x.png', 'b/x.png', '../../x.png', '../c/x.png'], [relative_url('css/site.css', 'img/x.png'), relative_url('site.css', 'x.png'), relative_url('site.css', 'b/x.png'), relative_url('a/b/site.css', 'x.png'), relative_url('a/b/site.css', 'a/c/x.png')]);
    write_file("$d/css/site.css", '@import "/assets/css/x.css"; a{background:url( "/assets/img/a.png?v=1" )} b{background:url(../img/b.png)} /* /assets/ holds them */ c{background:url(https://x.com/assets/c.png)}');
    write_file("$d/js/site.js", 'const a = "/assets/img/a.png";');
    same(['模板的 assets/css/site.css：断链 /assets/css/x.css，样式文件里要写相对地址：x.css', '模板的 assets/css/site.css：断链 /assets/img/a.png，样式文件里要写相对地址：../img/a.png'], check_styles($d));
});

test('check_links treats a path whose case differs from the file on disk as broken', function () {
    // Windows and macOS find "/images/04.WEBP" anyway; most static hosts do not.
    $d = scratch('links-case');
    write_file("$d/images/Keychains/1.jpg", 'x');
    write_file("$d/images/04.webp", 'x');
    write_file("$d/index.html", '<img src="/images/04.WEBP"><img src="/images/keychains/1.jpg"><img src="/images/Keychains/1.jpg"><img src="/images/04.webp">');
    $found = check_links($d);
    sort($found);
    same(['/index.html：断链 /images/04.WEBP', '/index.html：断链 /images/keychains/1.jpg'], $found);
});

test('check_links decodes entities, and reports malformed escapes, folder links without a slash and paths above the site', function () {
    $d = scratch('links-2');
    write_file("$d/ok/index.html", '<p id="a&amp;b"></p>');
    write_file("$d/index.html", '<a href="/ok/?x=1&amp;y=2#a&amp;b"></a><a href="/ok"></a><img src="/ok/%zz.webp"><a href="/../ok/"></a><a href="/ok/../ok/"></a>');
    $found = check_links($d);
    sort($found);
    same(['/index.html：断链 /../ok/', '/index.html：断链 /ok', '/index.html：断链 /ok/%zz.webp'], $found);
});
