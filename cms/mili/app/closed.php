<?php
// The two pages of the system itself, no part of any theme: the one every address shows while the site is closed (站点 ›
// 站点信息 › 网站状态) and the one for an address there is no page at (404). Each is a single file with its styles and its
// moving picture inside (app/site/system.css, closed.svg, 404.svg; Mili in them is the drawing of doc/millie), so it
// shows on any host, whatever else the server refuses. Its words are in every language of the site: a script of a few
// lines shows those of the address (/fr/…), without it they are those of the default language.
//
// Closing: every page in html/ is covered with a few lines that lead to the closed page, and the search index is emptied;
// the real files wait in mili/data/offline/ until the site opens again. So it is closed on every host, even one that
// reads no rules. Where the rules are read (.htaccess, web.config, nginx.conf, router.php), html/closed.html is the sign
// that makes every address answer 503 with that page (mili/public/closed.php). A build meanwhile renews what waits.
// Whether it is closed is the state site_closed, which no backup carries: a restored one neither closes nor opens the site.
declare(strict_types=1);

const CLOSED_PAGE = 'closed.html';
const LOST_PAGE = '404.html';
const COVER_MARK = '<!-- milicms:closed -->';
const SEARCH_COVER = "/* milicms:closed */\n";

// The print of a paw, around the point 0 0.
const PAW = 'M0 9q-9 0-9-6q0-4 4-7q5-5 10 0q4 3 4 7q0 6-9 6ZM-11-3a3.4 4.4 0 1 1 .1 0ZM11-3a3.4 4.4 0 1 1 .1 0ZM-4.6-10a3.4 4.6 0 1 1 .1 0ZM4.6-10a3.4 4.6 0 1 1 .1 0Z';

// The words of the system in the languages it has them in (code …: the page that asks for the 验证码 of a form,
// form_code_page()); any other language of the site shows the English ones.
const SYSTEM_WORDS = [
    'zh' => ['closed' => '网站暂时关闭', 'say' => '我们正在调整网站，很快就回来。谢谢你的耐心等候。', 'sign' => '休息中', 'ask' => '有事请联系：',
        'lost' => '这一页不见了', 'why' => '网址可能写错了，也可能这一页已经移走。米莉找了一圈，也没有找到。', 'home' => '回到首页', 'back' => '返回上一页', 'play' => '播放动画', 'stop' => '暂停动画',
        'code' => '请填写图片里的数字，再发送。', 'code_wrong' => '数字不对或已过期，请看新图片再填一次。', 'send' => '发送'],
    'en' => ['closed' => 'We are closed for now', 'say' => 'We are working on the site and will be back soon. Thank you for your patience.', 'sign' => 'Closed', 'ask' => 'Need us meanwhile? ',
        'lost' => 'This page is nowhere to be found', 'why' => 'The address may be mistyped, or the page has moved. Mili has looked everywhere.', 'home' => 'Go to the home page', 'back' => 'Go back', 'play' => 'Play the animation', 'stop' => 'Pause the animation',
        'code' => 'Type the digits in the picture, then send.', 'code_wrong' => 'The digits were wrong or too old. Please type those of the new picture.', 'send' => 'Send'],
    'fr' => ['closed' => 'Le site est fermé pour le moment', 'say' => 'Nous travaillons sur le site et serons bientôt de retour. Merci de votre patience.', 'sign' => 'Fermé', 'ask' => 'Pour nous joindre : ',
        'lost' => 'Cette page est introuvable', 'why' => 'L’adresse est peut-être mal écrite, ou la page a été déplacée. Mili a cherché partout.', 'home' => 'Aller à l’accueil', 'back' => 'Revenir en arrière', 'play' => 'Lancer l’animation', 'stop' => 'Mettre l’animation en pause',
        'code' => 'Recopiez les chiffres de l’image, puis envoyez.', 'code_wrong' => 'Les chiffres sont faux ou ont expiré. Recopiez ceux de la nouvelle image.', 'send' => 'Envoyer'],
    'es' => ['closed' => 'El sitio está cerrado por ahora', 'say' => 'Estamos trabajando en el sitio y volveremos pronto. Gracias por su paciencia.', 'sign' => 'Cerrado', 'ask' => 'Para contactarnos: ',
        'lost' => 'No encontramos esta página', 'why' => 'Puede que la dirección esté mal escrita o que la página se haya movido. Mili ha buscado por todas partes.', 'home' => 'Ir al inicio', 'back' => 'Volver atrás', 'play' => 'Reproducir la animación', 'stop' => 'Pausar la animación',
        'code' => 'Escriba los números de la imagen y envíe.', 'code_wrong' => 'Los números no son correctos o han caducado. Escriba los de la nueva imagen.', 'send' => 'Enviar'],
];

/** The words of the system in the language $code (its first part: zh-tw is zh). */
function system_words(string $code): array
{
    return SYSTEM_WORDS[strtolower(explode('-', $code)[0])] ?? SYSTEM_WORDS['en'];
}

/** The closed page ($kind 'closed') or the page of an address without one ('404') of the site load_site() gives, as HTML. */
function system_page(string $kind, array $site): string
{
    $s = $site['settings'];
    $default = $site['default_lang'];
    $closed = $kind === 'closed';
    $dir = __DIR__ . '/site';
    $langs = $sections = $titles = $css = $signs = [];
    $motion = ['play' => '', 'stop' => ''];
    foreach ($site['languages'] as $l) {
        $code = $l['code'];
        $w = system_words($code);
        $name = trim((string) ($s["company.name.$code"] ?? '')) ?: (string) $s['siteName'];
        $title = $closed ? $w['closed'] : $w['lost'];
        $titles[$code] = [(string) $l['html_lang'], "$title - $name"];
        $css[] = "[data-l=\"$code\"] [data-l=\"$code\"]";
        $html = '<section data-l="' . esc($code) . '" lang="' . esc((string) $l['html_lang']) . "\">\n<p class=\"site\">" . esc($name) . "</p>\n<h1>" . esc($title) . "</h1>\n";
        if ($closed) {
            $say = trim((string) ($s["closed.$code"] ?? ''));
            foreach (preg_split('/\n\s*\n/', $say === '' ? $w['say'] : $say) as $p) $html .= '<p class="say">' . nl2br(esc(trim($p)), false) . "</p>\n";
            $ways = [];
            if (($mail = trim((string) ($s['email'] ?? ''))) !== '') $ways[] = '<a href="mailto:' . esc($mail) . '">' . esc($mail) . '</a>';
            if (($phone = trim((string) ($s['company.phone'] ?? ''))) !== '') $ways[] = '<a href="tel:' . esc((string) preg_replace('/[^\d+]/', '', $phone)) . '">' . esc($phone) . '</a>';
            if ($ways) $html .= '<p class="ask">' . esc($w['ask']) . implode(' · ', $ways) . "</p>\n";
            $signs[] = '<tspan data-l="' . esc($code) . '">' . esc($w['sign']) . '</tspan>';
        } else {
            $html .= '<p class="say">' . esc($w['why']) . "</p>\n<p class=\"go\"><a href=\"" . esc(page_url($code, '', $default)) . '">' . esc($w['home']) . '</a><button type="button" hidden>' . esc($w['back']) . "</button></p>\n";
        }
        $sections[] = "$html</section>";
        $langs[] = $code;
        foreach ($motion as $k => $_) $motion[$k] .= '<span data-l="' . esc($code) . '">' . esc($w[$k]) . '</span>';
    }
    // The name on the shop's sign: as large as its width allows (a Chinese character is as wide as it is high).
    $name = trim((string) ($s["company.name.$default"] ?? ''));
    if ($name === '' || mb_strwidth($name) > 26) $name = (string) $s['siteName'];
    $size = (int) min(38, max(12, 780 / max(1, mb_strwidth($name))));
    $svg = strtr(preg_replace('/^<!--.*?-->\s*/s', '', (string) file_get_contents("$dir/$kind.svg")), ['{{name}}' => esc($name), '{{name_size}}' => (string) $size, '{{name_y}}' => (string) (285 + (int) round($size * .36)), '{{sign}}' => implode('', $signs)]);
    $json = json_encode($titles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR);
    $script = "(function(){var d=document,h=d.documentElement,t=$json,p=location.pathname,l=(p==='/closed.html'?location.hash.slice(1):p).split('/')[1];"
        . "if(Object.prototype.hasOwnProperty.call(t,l)){h.setAttribute('data-l',l);h.lang=t[l][0];d.title=t[l][1]}})()";
    $back = $closed ? '' : "<script>(function(){if(history.length<2)return;document.querySelectorAll('.go button').forEach(function(b){b.hidden=false;b.onclick=function(){history.back()}})})()</script>\n";
    // Everything moves, unless the visitor's system asks for less: then only the small things do (system.css). The button
    // stops and starts all of it, as whatever moves for longer than a few seconds has to have one.
    $button = "<button type=\"button\" class=\"motion\" hidden><span class=\"to-play\">{$motion['play']}</span><span class=\"to-stop\">{$motion['stop']}</span></button>";
    $move = "<script>(function(){var d=document,h=d.documentElement,s=d.querySelector('.scene'),b=d.querySelector('.motion'),c=h.classList,on=!(window.matchMedia&&matchMedia('(prefers-reduced-motion:reduce)').matches);"
        . "function put(){c.toggle('play',on);if(s.pauseAnimations)on?s.unpauseAnimations():s.pauseAnimations()}put();b.hidden=false;b.onclick=function(){on=!on;c.toggle('still',!on);put()};"
        // Mili's eyes follow the pointer on the page that is not there
        . "var m=d.querySelector('.wait');if(m)addEventListener('pointermove',function(e){if(!on)return;var r=m.getBoundingClientRect(),x=e.clientX-r.left-r.width*.55,y=e.clientY-r.top-r.height*.35,n=Math.max(60,Math.sqrt(x*x+y*y));m.style.setProperty('--ex',9*x/n+'px');m.style.setProperty('--ey',6*y/n+'px')})})()</script>\n";
    $paws = $closed ? '<p class="paws" aria-hidden="true">' . implode('', array_map(fn ($i) => "<svg viewBox=\"-16 -16 32 32\" style=\"animation-delay:" . $i * .34 . 's"><path d="' . PAW . '" transform="rotate(' . ($i % 2 ? 14 : -10) . ')"/></svg>', range(0, 6))) . "</p>\n" : '';
    return "<!doctype html>\n<html lang=\"" . esc($titles[$default][0]) . '" data-l="' . esc($default) . "\">\n<head>\n<meta charset=\"utf-8\">\n<meta name=\"viewport\" content=\"width=device-width,initial-scale=1\">\n"
        . ($closed ? '' : "<meta name=\"robots\" content=\"noindex\">\n") . '<title>' . esc($titles[$default][1]) . "</title>\n<link rel=\"icon\" href=\"data:,\">\n<style>\n" . trim((string) file_get_contents("$dir/system.css"))
        . "\n[data-l] [data-l]{display:none}" . implode(',', $css) . "{display:inline}section[data-l]{text-align:center}" . implode(',', array_map(fn ($c) => "[data-l=\"$c\"] section[data-l=\"$c\"]", $langs)) . "{display:block}\n</style>\n<script>$script</script>\n</head>\n"
        . '<body class="' . ($closed ? 'closed' : 'lost') . "\">\n<div class=\"top\">\n" . trim($svg) . "\n$button\n</div>\n<main>\n" . implode("\n", $sections) . "\n$paws</main>\n$move$back</body>\n</html>\n";
}

/** Whether the site is closed (站点信息 › 网站状态). */
function site_is_closed(PDO $db): bool
{
    return $db->query("SELECT value FROM state WHERE key = 'site_closed'")->fetchColumn() === '1';
}

/** What stands in html/ for the file $rel while the site is closed; '' for a file that stays as it is: styles, photos, the server's rules. */
function closed_cover(string $rel): string
{
    if (preg_match('#^search/(?!search\.js)[\w-]+\.js\z#', $rel)) return SEARCH_COVER;
    if (!str_ends_with($rel, '.html') || $rel === CLOSED_PAGE || $rel === LOST_PAGE) return '';
    return "<!doctype html>\n" . COVER_MARK . "\n<meta charset=\"utf-8\">\n<title>503</title>\n<script>location.replace('/" . CLOSED_PAGE . "#'+location.pathname)</script>\n"
        . '<noscript><meta http-equiv="refresh" content="0;url=/' . CLOSED_PAGE . "\"></noscript>\n<a href=\"/" . CLOSED_PAGE . "\">503</a>\n";
}

/**
 * For a build while the site is closed: the pages of the staging folder $stage go to $offline, in place of those there,
 * and what covers them stands in $stage, with the closed page.
 */
function cover_stage(string $stage, string $offline, array $site): void
{
    $new = "$offline-new";
    remove_tree($new);
    foreach (list_files($stage) as $rel) {
        $cover = closed_cover($rel);
        if ($cover === '' || file_get_contents("$stage/$rel") === BLANK_PAGE) continue; // the page of a folder without one
        copy_file("$stage/$rel", "$new/$rel");
        write_file("$stage/$rel", $cover);
    }
    remove_tree($offline);
    if (!rename($new, $offline)) throw new RuntimeException("Cannot write $offline");
    write_file("$stage/" . CLOSED_PAGE, system_page('closed', $site));
}

/** Runs $fn, which changes files of html/ and gives back the list of the build's files (path => sha256) it gets, between two builds. */
function change_site_files(array $p, Closure $fn): void
{
    $lock = fopen($p['lock'], 'c');
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException("Cannot lock {$p['lock']}");
    try {
        $files = is_file($p['manifest']) ? json_decode((string) file_get_contents($p['manifest']), true) : [];
        write_manifest($p['manifest'], $fn(is_array($files) && !array_is_list($files) ? $files : []));
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** Covers the site as it is in html/. Done again it renews the closed page, and covers what is not covered yet. */
function close_site(PDO $db, array $p): void
{
    $page = system_page('closed', load_site($db));
    change_site_files($p, function (array $files) use ($p, $page): array {
        replace_file("{$p['out']}/" . CLOSED_PAGE, $page); // first: where the rules are read the site is closed from here on
        $files[CLOSED_PAGE] = hash('sha256', $page);
        foreach (array_keys($files) as $rel) {
            $file = "{$p['out']}/$rel";
            $cover = closed_cover((string) $rel);
            if ($cover === '' || !is_file($file) || in_array((string) file_get_contents($file), [$cover, BLANK_PAGE], true)) continue;
            copy_file($file, "{$p['offline']}/$rel.tmp");
            if (!rename("{$p['offline']}/$rel.tmp", "{$p['offline']}/$rel")) throw new RuntimeException("Cannot write {$p['offline']}/$rel");
            replace_file($file, $cover);
            $files[$rel] = hash('sha256', $cover);
        }
        return $files;
    });
}

/** Puts the pages that wait back into html/. Returns how many are still covered because none waits for them: they need a build. */
function open_site(array $p): int
{
    $left = 0;
    change_site_files($p, function (array $files) use ($p, &$left): array {
        foreach (list_files($p['offline']) as $rel) {
            if (closed_cover($rel) === '' || !publishable($rel) || is_link("{$p['offline']}/$rel")) continue;
            $text = (string) file_get_contents("{$p['offline']}/$rel");
            replace_file("{$p['out']}/$rel", $text);
            $files[$rel] = hash('sha256', $text);
        }
        foreach ($files as $rel => $hash) if (closed_cover((string) $rel) !== '' && $hash === hash('sha256', closed_cover((string) $rel))) $left++;
        if (is_file("{$p['out']}/" . CLOSED_PAGE)) unlink("{$p['out']}/" . CLOSED_PAGE); // last: the site is open again
        unset($files[CLOSED_PAGE]);
        return $files;
    });
    remove_tree($p['offline']);
    return $left;
}

/** 网站状态: closes or opens the site at once. When its files cannot be written it stays as it was. Returns open_site()'s number. */
function set_site_closed(Admin $a, bool $closed): int
{
    @set_time_limit(300); // hundreds of files on a slow disk
    $was = $a->state('site_closed');
    $a->setState('site_closed', $closed ? '1' : '');
    try {
        if (!$closed) return open_site($a->paths);
        close_site($a->db, $a->paths);
        return 0;
    } catch (Throwable $e) {
        $a->setState('site_closed', $was);
        if ($closed && $was !== '1') try { open_site($a->paths); } catch (Throwable) { }
        throw $e;
    }
}
