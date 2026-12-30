<?php
// The rich text of the admin: the fields of the type 图文 and the labels of the type 编辑器, written in TinyMCE
// (admin.js, richEditors). What the editor may produce is what purify_details() keeps. A picture is uploaded into the
// media folder like any photo and stored as <img src="/upload/media/<file>">, the address it has on the site; the form
// shows it by the route media (editor_html()). A video is a player of one of VIDEO_SITES, stored as an <iframe> this file
// writes itself, whatever was pasted. An attachment is uploaded below files/ and stored as a link to it.
declare(strict_types=1);

const TEXT_PHOTO = 'text'; // what the names of the files uploaded in the editor start with: text-1a2b3c4d.webp, files/text-price-list-1a2b3c4d.pdf
const PICKER_PAGE = 30;    // pictures a page of 选择已上传的图片
const LINKS_MAX = 500;     // entries the dialog 链接 offers, the newest

/**
 * The video sites a player can be put in for: the name, what an address of a video or a player there looks like (tried in
 * order; its first group is the video's code), and the address of the player, {id} being that code.
 */
const VIDEO_SITES = [
    'bilibili' => ['Bilibili', ['~^(?:www\.|m\.)?bilibili\.com/(?:video/|s/video/)(BV[0-9A-Za-z]{10}|av\d{1,20})~i', '~^player\.bilibili\.com/player\.html\?(?:.*&)?bvid=(BV[0-9A-Za-z]{10})~i',
        '~^player\.bilibili\.com/player\.html\?(?:.*&)?aid=(\d{1,20})~i'], 'https://player.bilibili.com/player.html?isOutside=true&{id}&autoplay=0'],
    'youtube' => ['YouTube', ['~^(?:www\.|m\.|music\.)?youtube\.com/watch\?(?:.*&)?v=([\w-]{11})(?![\w-])~i', '~^youtu\.be/([\w-]{11})(?![\w-])~i',
        '~^(?:www\.|m\.)?youtube(?:-nocookie)?\.com/(?:embed|shorts|live)/([\w-]{11})(?![\w-])~i'], 'https://www.youtube-nocookie.com/embed/{id}?rel=0'],
    'qq' => ['Tencent Video', ['~^(?:m\.)?v\.qq\.com/(?:x/(?:page|cover/[\w-]+)|page/\w/\w/\w)/(\w{11})(?:\.html|[/?#]|$)~i', '~^v\.qq\.com/(?:txp/)?iframe/(?:player|preview)\.html\?(?:.*&)?vid=(\w{11})(?!\w)~i',
        '~^m\.v\.qq\.com/(?:x/)?(?:m/)?play(?:\.html)?\?(?:.*&)?vid=(\w{11})(?!\w)~i'], 'https://v.qq.com/txp/iframe/player.html?vid={id}'],
    'youku' => ['Youku', ['~^(?:v|m)\.youku\.com/(?:v_show|video)/id_([\w=]{10,24})~i', '~^player\.youku\.com/embed/([\w=]{10,24})~i'], 'https://player.youku.com/embed/{id}'],
    'vimeo' => ['Vimeo', ['~^(?:www\.)?vimeo\.com/(?:channels/[\w-]+/|video/)?(\d{5,12})~i', '~^player\.vimeo\.com/video/(\d{5,12})~i'], 'https://player.vimeo.com/video/{id}'],
];

/**
 * The player for the address $url of a video on one of VIDEO_SITES, of its page or of its player: [site, name, address,
 * code], or null. A part (p=2) of a Bilibili video and the start of a YouTube one (t=90, t=1m30s) are kept.
 */
function video_player(string $url): ?array
{
    $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $url = preg_replace('~^(?:https?:)?//~i', '', $url);
    foreach (VIDEO_SITES as $site => [$name, $forms, $player]) foreach ($forms as $form) {
        if (!preg_match($form, $url, $m)) continue;
        $id = $m[1];
        parse_str((string) strstr(explode('#', $url)[0], '?'), $_q);
        $query = [];
        foreach ($_q as $k => $v) if (is_string($v)) $query[ltrim((string) $k, '?')] = $v;
        if ($site === 'bilibili') {
            $id = stripos($id, 'BV') === 0 ? 'bvid=BV' . substr($id, 2) : 'aid=' . preg_replace('/\D/', '', $id);
            $part = (int) ($query['p'] ?? $query['page'] ?? 1);
            if ($part > 1 && $part < 10000) $id .= "&p=$part";
        }
        $src = str_replace('{id}', $id, $player);
        if ($site === 'youtube' && preg_match('/^(?:(\d{1,2})h)?(?:(\d{1,3})m)?(?:(\d{1,5})s?)?\z/', $query['start'] ?? $query['t'] ?? '', $t)) {
            $start = (int) ($t[1] ?? 0) * 3600 + (int) ($t[2] ?? 0) * 60 + (int) ($t[3] ?? 0);
            if ($start > 0) $src .= "&start=$start";
        }
        return [$site, $name, $src, preg_replace('/^(?:bvid|aid)=|&.*$/', '', $id)];
    }
    return null;
}

/** The <iframe> of a video: as wide as the text, 16:9, loaded when it comes near the screen. */
function video_html(array $player): string
{
    // YouTube plays only where it learns the site's name, whatever the referrer policy of the page is.
    return '<iframe src="' . esc($player[2]) . '" title="' . esc("{$player[1]} {$player[3]}") . '" loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"'
        . ' style="display:block;width:100%;aspect-ratio:16/9;border:0"></iframe>';
}

/** The media file of the address of a picture in a rich text: as the site has it, or as the admin shows it; '' for any other. */
function text_photo(string $src): string
{
    if (preg_match('~^' . MEDIA_URL . '([^?#]+)\z~', $src, $m) || preg_match('~^\?r=media&file=([^&#]+)\z~', $src, $m)) {
        $file = rawurldecode($m[1]);
        if (preg_match(MEDIA_FILE, $file) && preg_match('/\.(?:webp|jpe?g|png)\z/i', $file)) return $file;
    }
    return '';
}

/** The media file a link in a rich text leads to, by its address on the site: an attachment, or a picture shown whole; '' for any other. */
function text_file(string $href): string
{
    $file = str_starts_with($href, MEDIA_URL) ? rawurldecode((string) strtok(substr($href, strlen(MEDIA_URL)), '?#')) : '';
    return preg_match(MEDIA_FILE, $file) ? $file : '';
}

/** A rich text for the editor: its pictures by the route media, as the site they are on may not be this one. */
function editor_html(string $html): string
{
    return (string) preg_replace_callback('~(<img src=")(' . MEDIA_URL . '[^"]+)~', function (array $m) {
        $file = text_photo(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        return $file === '' ? $m[0] : $m[1] . esc('?r=media&file=' . rawurlencode($file));
    }, $html);
}

/**
 * Rich text from the editor, filtered: paragraphs, headings, lists, quotes, links, tables, code, bold and the like, text
 * colours, fonts, sizes, line heights, indents and alignment, the site's own pictures (beside the text or on their own) and
 * the players of VIDEO_SITES; no scripts, other styles, event handlers, or pictures and frames of other sites. With $db, a
 * picture it does not have is left out too, and a link to an attachment it does not have leads nowhere, as the site could
 * not be built with it: a database, whose media table is asked, or the files there are, file => [width, height]. '' when
 * no text, picture or video is left, so the page shows its "coming soon" text.
 */
function purify_details(string $html, PDO|array|null $db = null): string
{
    static $purifier = null;
    if ($purifier === null) {
        $config = HTMLPurifier_Config::createDefault();
        $config->set('Cache.DefinitionImpl', null); // nothing written to disk
        $config->set('HTML.Doctype', 'HTML 4.01 Transitional'); // <br>, as in the site's HTML
        $config->set('Output.Newline', "\n"); // not PHP_EOL, which is \r\n on Windows
        $config->set('HTML.Allowed', '*[style],p,br,strong,em,b,i,u,s,sub,sup,span,h2,h3,h4,ul,ol,li,a[href|title|target],table,thead,tbody,tr,th[colspan|rowspan],td[colspan|rowspan],'
            . 'pre,code,blockquote,hr,img[src|alt|width|height],iframe[src]');
        $config->set('CSS.AllowedProperties', ['text-align' => true, 'color' => true, 'background-color' => true, 'font-size' => true, 'font-family' => true, 'line-height' => true, 'text-indent' => true, 'float' => true, 'padding-left' => true, 'width' => true, 'vertical-align' => true, 'list-style-type' => true]);
        $config->set('Attr.DefaultImageAlt', '');
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);
        $config->set('HTML.SafeIframe', true);
        $config->set('URI.SafeIframeRegexp', '~^(?:https?:)?//~i'); // which ones stay is decided below
        $config->set('AutoFormat.RemoveEmpty', true);
        $purifier = new HTMLPurifier($config);
    }
    // The purifier writes every tag the same way, so its pictures, frames and links can be read back by pattern.
    $gone = false;
    $known = fn (string $file): ?array => is_array($db) ? $db[$file] ?? null : text_photo_row($db, $file);
    $attr = fn (string $tag, string $name): string => preg_match("~ $name=\"([^\"]*)\"~", $tag, $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
    $clean = preg_replace_callback('~<img\b[^>]*>|<iframe\b[^>]*></iframe>|<a\b[^>]*>~', function (array $m) use ($attr, $db, $known, &$gone) {
        if (str_starts_with($m[0], '<a')) {
            $file = $db === null ? '' : text_file($attr($m[0], 'href'));
            return $file === '' || $known($file) ? $m[0] : '<a>';
        }
        if (str_starts_with($m[0], '<iframe')) {
            $player = video_player($attr($m[0], 'src'));
            if ($player) return video_html($player);
        } else {
            $file = text_photo($attr($m[0], 'src'));
            $row = $file === '' || $db === null ? null : $known($file);
            if ($file !== '' && ($db === null || $row)) {
                // Its size keeps the page from jumping when it comes; one pasted without gets that of the file.
                $wh = array_map(fn ($k) => ctype_digit($attr($m[0], $k)) ? (int) $attr($m[0], $k) : 0, ['width' => 'width', 'height' => 'height']);
                if ($row && !array_filter($wh)) $wh = ['width' => (int) $row['width'], 'height' => (int) $row['height']];
                $size = implode('', array_map(fn ($k, $v) => $v > 0 ? " $k=\"$v\"" : '', array_keys($wh), $wh));
                // Beside the text: at most half as wide, so there is room for the text on a phone too.
                $style = preg_match('~\bfloat:(left|right)~', $attr($m[0], 'style'), $side)
                    ? "float:$side[1];max-width:50%;height:auto;margin:" . ($side[1] === 'left' ? '6px 24px 12px 0' : '6px 0 12px 24px') : 'max-width:100%;height:auto';
                return '<img src="' . esc(media_url($file)) . '" alt="' . esc($attr($m[0], 'alt')) . "\"$size loading=\"lazy\" style=\"$style\">";
            }
        }
        $gone = true;
        return '';
    }, $purifier->purify($html));
    if ($gone) return purify_details($clean, $db); // what held only that is empty now
    $clean = trim($clean);
    $text = js_trim(html_entity_decode(strip_tags($clean, ['img', 'iframe']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    return $text === '' ? '' : $clean;
}

/** The size of $file in the media table of $db, or null when it is not there. */
function text_photo_row(PDO $db, string $file): ?array
{
    $q = $db->prepare('SELECT width, height FROM media WHERE file = ?');
    $q->execute([$file]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Whether a rich text of an entry or of a label shows the media file $file, or one typed and not saved yet (自动保存). */
function text_photo_used(Admin $a, string $file): bool
{
    $src = media_url($file);
    return (bool) $a->value('SELECT 1 FROM entry_values WHERE instr(value, ?) UNION ALL SELECT 1 FROM ui_strings WHERE instr(value, ?)
        UNION ALL SELECT 1 FROM drafts WHERE instr(data, ?) LIMIT 1', [$src, $src, $src]);
}

/** Whether the account signed in writes any rich text: 内容, 单页 or 标签. */
function may_write_text(Admin $a): bool
{
    return $a->may('entries') || $a->may('pages') || $a->may('texts');
}

/** Why a request of the editor was refused, for admin.js to show, in the language of the admin. */
function editor_refused(Admin $a, string $why): Response
{
    return Response::json(['error' => Translator::for($a->uiLang())->message($why)]);
}

/**
 * POST editor.image (admin.js): one picture for the text being written, kept like a photo of an entry. Answers in JSON
 * with its address in the admin and its size, or with what is wrong with it. Pictures uploaded here that no text has
 * shown for two days are deleted meanwhile: the text was not saved, or no longer has them.
 */
function do_editor_image(Admin $a, Request $req): Response
{
    if (!may_write_text($a)) return editor_refused($a, '你的账号不能上传图片。');
    $upload = $req->files['image'][0] ?? null;
    if (!$upload) return editor_refused($a, '没有选择图片。');
    try {
        $img = save_image($upload, $a->paths['media'], TEXT_PHOTO, null, watermark_options($a));
    } catch (UserError $e) {
        return editor_refused($a, $e->getMessage());
    }
    keep_text_file($a, $img, "上传图片 {$img['file']}");
    return Response::json(['src' => '?r=media&file=' . rawurlencode($img['file']), 'width' => $img['width'], 'height' => $img['height']]);
}

/**
 * POST editor.file (admin.js, 插入附件): one PDF, Word, Excel, PowerPoint or ZIP file for a link in the text being written,
 * kept as it is. Answers in JSON with its address on the site, the name it had and its size, or with what is wrong with it.
 */
function do_editor_file(Admin $a, Request $req): Response
{
    if (!may_write_text($a)) return editor_refused($a, '你的账号不能上传附件。');
    $upload = $req->files['file'][0] ?? null;
    if (!$upload) return editor_refused($a, '没有选择文件。');
    $name = (string) preg_replace('~^.*[/\\\\]|[\x00-\x1f\x7f]~s', '', mb_scrub((string) $upload['name'], 'UTF-8'));
    try {
        // The Latin letters and digits of its name stay in the address: files/text-price-list-2026-1a2b3c4d.pdf
        $file = save_file($upload, $a->paths['media'], TEXT_PHOTO . '-' . substr(pathinfo($name, PATHINFO_FILENAME), 0, 40));
    } catch (UserError $e) {
        return editor_refused($a, $e->getMessage());
    }
    keep_text_file($a, $file, "上传附件 {$file['file']}");
    return Response::json(['href' => media_url($file['file']), 'name' => mb_substr($name, 0, 120), 'size' => $file['size']]);
}

/** Notes the file $file, just uploaded for a text, in the media table, and deletes those no text has shown for two days. */
function keep_text_file(Admin $a, array $file, string $log): void
{
    try {
        // Not change(): the site is as it was until the text that shows it is saved.
        $a->db->beginTransaction();
        $a->addMedia($file);
        $a->log('change', $log);
        $old = $a->all('SELECT id FROM media WHERE (file LIKE ? OR file LIKE ?) AND created_at < ?', [TEXT_PHOTO . '-%', 'files/' . TEXT_PHOTO . '-%', $a->time(-2 * 86400)]);
        $files = $a->releaseMedia(array_column($old, 'id'));
        $a->db->commit();
    } catch (Throwable $e) {
        if ($a->db->inTransaction()) $a->db->rollBack();
        $a->deleteFiles([$file['file']]);
        throw $e;
    }
    $a->deleteFiles($files);
}

/**
 * GET editor.links (admin.js, 链接): the pages of the site a link can lead to, in the language lang, as the dialog of
 * TinyMCE lists them: each column with a page, and below it the entries that are published, the newest first.
 */
function get_editor_links(Admin $a, Request $req): Response
{
    if (!may_write_text($a)) return editor_refused($a, '你的账号没有写内容的权限。');
    $default = $a->defaultLang();
    $lang = in_array($req->get('lang'), array_column($a->languages(), 'code'), true) ? $req->get('lang') : $default;
    $names = array_column($a->all("SELECT column_id, name FROM column_i18n WHERE lang = ? AND name <> ''", [$lang]), 'name', 'column_id');
    $entries = [];
    foreach ($a->all("SELECT e.id, e.column_id, e.slug, coalesce(
            (SELECT v.value FROM entry_values v WHERE v.entry_id = e.id AND v.field_id = f.id AND v.lang IN (?, '') AND v.value <> '' LIMIT 1),
            (SELECT v.value FROM entry_values v WHERE v.entry_id = e.id AND v.field_id = f.id AND v.value <> '' LIMIT 1), e.slug) AS title
        FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id LEFT JOIN model_fields f ON f.model_id = m.id AND f.key = 'title'
        WHERE m.kind = 'list' AND e.status = 'published' ORDER BY e.id DESC LIMIT " . LINKS_MAX, [$lang]) as $e) $entries[$e['column_id']][] = $e;
    $links = [['title' => Translator::for($a->uiLang())->message('首页'), 'value' => page_url($lang, '', $default)]];
    foreach (column_tree($a) as $c) {
        $name = str_repeat('　', $c['depth']) . ($names[$c['id']] ?? $c['name']);
        $page = $c['route'] === null ? [] : [['title' => $name, 'value' => page_url($lang, $c['route'], $default)]];
        $below = array_map(fn ($e) => ['title' => mb_strimwidth($e['title'], 0, 80, '…'), 'value' => page_url($lang, "{$c['base']}{$e['slug']}/", $default)], $entries[$c['id']] ?? []);
        if ($below) $links[] = ['title' => $name, 'menu' => [...$page, ...$below]];
        else array_push($links, ...$page);
    }
    return Response::json(['links' => $links]);
}

/** GET editor.images (admin.js, 选择已上传的图片): a page of the pictures there are, the newest first. */
function get_editor_images(Admin $a, Request $req): Response
{
    if (!may_write_text($a)) return editor_refused($a, '你的账号不能打开图片。');
    $page = max(1, $req->int('page'));
    $rows = $a->all("SELECT file, width, height FROM media WHERE width > 0 AND file NOT LIKE 'files/%' ORDER BY id DESC LIMIT " . (PICKER_PAGE + 1) . ' OFFSET ' . ($page - 1) * PICKER_PAGE);
    $images = array_map(fn ($m) => ['src' => '?r=media&file=' . rawurlencode($m['file']), 'width' => (int) $m['width'], 'height' => (int) $m['height'], 'name' => basename($m['file'])], $rows);
    return Response::json(['images' => array_slice($images, 0, PICKER_PAGE), 'more' => count($images) > PICKER_PAGE]);
}

/** POST editor.video (admin.js): the player for the address or the share code pasted into 插入视频. */
function do_editor_video(Admin $a, Request $req): Response
{
    $text = trim($req->input('url'));
    if (preg_match('~<iframe\b[^>]*?\ssrc\s*=\s*["\']?([^"\'\s>]+)~i', $text, $m)) $text = $m[1];
    elseif (preg_match('~(?:https?:)?//[^\s"\'<>]+~i', $text, $m)) $text = $m[0]; // 【标题】 https://…, as the app of Bilibili shares it
    if (preg_match('~^(?:https?:)?//b23\.tv/~i', $text)) return editor_refused($a, 'b23.tv 是短网址，看不出是哪个视频。请先在浏览器里打开它，再复制地址栏里的网址。');
    $player = video_player($text);
    if (!$player) return editor_refused($a, '认不出这个视频网址。支持哔哩哔哩、YouTube、腾讯视频、优酷和 Vimeo：粘贴视频页面的网址，或者“分享”里的嵌入代码。');
    return Response::json(['src' => $player[2], 'name' => "{$player[1]} {$player[3]}"]);
}
