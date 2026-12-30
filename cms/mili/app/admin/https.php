<?php
// HTTPS (站点信息). The panel of the host issues the certificate; here the site finds out that it works and goes over by
// itself: 正式网址 becomes https://, and once the pages are built with it html/https.txt (HTTPS_MARK) has the rules of the
// server send http there (public/moved.php; the admin does so itself, front.php). Two ways to find out:
//   the server opens the site with https and checks the certificate: then it goes over at once;
//   where it cannot reach itself, the browser of whoever is in the admin does: it may have been told to accept a bad
//   certificate, so 站点信息 asks for a click.
// Both ask visit.php?tls=…, whose answer only this site can give, and which says whether PHP is told of https at all: where
// it is not, a redirect would go round in circles, and there is none.
declare(strict_types=1);

const HTTPS_EVERY = 3600;     // seconds between two looks while there is no certificate, or it no longer works
const HTTPS_WATCH = 86400;    // and while all is well
const HTTPS_FAILS = 3;        // looks in a row that fail before http is no longer sent on to https

/** What visit.php answers to ?tls=NONCE. */
function https_answer(Admin $a, Request $req, string $nonce): string
{
    return json_encode(['https' => $req->https, 'proof' => https_proof($a, $nonce, $req->https)]) . "\n";
}

function https_proof(Admin $a, string $nonce, bool $https): string
{
    return hash_hmac('sha256', "https $nonce " . (int) $https, (string) ($a->config['install_key'] ?? ''));
}

/** Whether PHP was told of https, by the answer to $nonce; null when it is not of this site. */
function https_proven(Admin $a, string $nonce, string $answer): ?bool
{
    $is = json_decode($answer, true);
    if (!is_array($is) || !is_bool($is['https'] ?? null) || !is_string($is['proof'] ?? null) || (string) ($a->config['install_key'] ?? '') === '') return null;
    return hash_equals(https_proof($a, $nonce, $is['https']), $is['proof']) ? $is['https'] : null;
}

/**
 * Where the site goes over to, or is: https://www.example.com. '' when it never can or shall: 关闭 in 站点信息, an address with a port or
 * without a name, or this is not the site at that address but a copy of it, such as the one on the owner's computer.
 */
function https_address(Admin $a): string
{
    $set = array_column($a->all("SELECT key, value FROM settings WHERE key IN ('https', 'siteUrl')"), 'value', 'key');
    $url = rtrim($set['siteUrl'] ?? '', '/');
    if (($set['https'] ?? '') === 'off' || $a->local || preg_match(PLACEHOLDER_SITE, $url) || !preg_match('~^https?://((?:[a-z0-9-]+\.)+[a-z][a-z0-9-]+)\z~i', $url, $m)) return '';
    $bare = fn (string $host) => preg_replace('~^www\.|:\d+\z~', '', strtolower($host));
    return $bare($a->req->host) === $bare($m[1]) ? 'https://' . strtolower($m[1]) : '';
}

/**
 * What is known of the address 正式网址 has now (at): on (https works), seen (PHP is told of it), server (found by the server itself),
 * checked, fails, browser (found by one, waiting for a click).
 */
function https_state(Admin $a): array
{
    $at = strtolower((string) preg_replace('~^http:~i', 'https:', rtrim((string) $a->value("SELECT value FROM settings WHERE key = 'siteUrl'"), '/')));
    $is = json_decode($a->state('https'), true) ?: [];
    return (($is['at'] ?? '') === $at ? $is : []) + ['at' => $at, 'on' => false, 'seen' => false, 'server' => false, 'checked' => 0, 'fails' => 0, 'browser' => false];
}

function https_keep(Admin $a, array $is): void
{
    $a->setState('https', json_encode($is));
}

/** The server opens the site with https itself, once: true when it goes on there now, or did already. */
function https_look(Admin $a, string $address): bool
{
    $is = https_state($a);
    https_keep($a, ['checked' => $a->now()] + $is); // first, so that visits at the same moment do not look too
    $nonce = bin2hex(random_bytes(16));
    $answer = ($a->fetch ?? http_peek(...))("$address/visit.php?tls=$nonce", (string) ($_SERVER['SERVER_ADDR'] ?? $_SERVER['LOCAL_ADDR'] ?? ''));
    $seen = $answer === null || $answer[0] >= 300 ? null : https_proven($a, $nonce, $answer[1]); // 206 too: http_peek() asks for the start
    if ($seen !== null) {
        https_on($a, $address, $seen, true);
        return true;
    }
    if (!$is['on'] || !$is['server']) return false; // never reached from here: that says nothing
    $fails = $is['fails'] + 1;
    https_keep($a, ['checked' => $a->now(), 'fails' => $fails, 'on' => $fails < HTTPS_FAILS] + $is);
    if ($fails === HTTPS_FAILS) {
        https_mark($a->db, $a->paths['out']);
        $a->log('build', 'HTTPS 打不开了，已经暂停从 http 跳转到 https');
        notify($a, 'on_https', '网站的 HTTPS 打不开了', "连续 $fails 次用 $address 打不开网站，多半是证书过期了。\n已经暂停从 http 跳转到 https，用 http 还能打开网站。\n请到主机面板续期或重新申请证书，证书好了以后会自动恢复。\n时间：" . date('Y-m-d H:i:s', $a->now()));
    }
    return false;
}

/** The site works at $address: it goes over to it. The site is built when nothing else waits for 生成全站; else that does it. */
function https_on(Admin $a, string $address, bool $seen, bool $server): void
{
    $is = https_state($a);
    https_keep($a, ['on' => true, 'seen' => $seen, 'server' => $server || $is['server'], 'checked' => $a->now(), 'fails' => 0, 'browser' => false] + $is);
    $waits = $a->unpublished();
    $old = 'http' . substr($address, 5);
    $set = array_column($a->all("SELECT key, value FROM settings WHERE key IN ('siteUrl', 'formUrl', 'statsUrl')"), 'value', 'key');
    $moved = array_filter($set, fn ($url) => preg_match('~^' . preg_quote($old, '~') . '(?=/|\z)~i', $url));
    if (isset($moved['siteUrl'])) {
        $a->change("发现 HTTPS 证书已经生效，正式网址改成了 $address", function () use ($a, $moved, $old, $address): void {
            foreach ($moved as $key => $url) $a->run('UPDATE settings SET value = ? WHERE key = ?', [$address . substr($url, strlen($old)), $key]);
        });
        if (!$waits) build_behind($a);
    } elseif (!$waits) {
        https_mark($a->db, $a->paths['out']); // built with https already
    }
}

/** Looks when it is time to (background_jobs()). */
function https_watch(Admin $a): void
{
    $is = https_state($a);
    if ($a->now() - $is['checked'] < ($is['on'] && !$is['fails'] ? HTTPS_WATCH : HTTPS_EVERY)) return;
    $address = https_address($a);
    if ($address !== '') https_look($a, $address);
}

/** The address the browser of whoever is signed in tries on this page, or '': at most every ten minutes, until one finds it. */
function https_probe(Admin $a): string
{
    $is = https_state($a);
    if ($is['on'] || $is['browser'] || $a->local || $a->now() - ($a->session['tls_at'] ?? 0) < 600) return '';
    $address = https_address($a);
    if ($address === '') return '';
    $a->session['tls'] = bin2hex(random_bytes(16));
    $a->session['tls_at'] = $a->now();
    return "$address/visit.php?tls={$a->session['tls']}";
}

/** What that browser got (admin.js). It counts as a hint: 站点信息 then has the button. */
function do_https_found(Admin $a, Request $req): Response
{
    $nonce = $a->session['tls'] ?? '';
    unset($a->session['tls']);
    $seen = is_string($nonce) && $nonce !== '' && https_address($a) !== '' ? https_proven($a, $nonce, $req->input('answer')) : null;
    if ($seen !== null) {
        https_keep($a, ['browser' => true, 'seen' => $seen] + https_state($a));
        if ($a->may('settings')) $a->flash('ok', '发现这个网站可以用 HTTPS 打开了：到「站点 › 站点信息」的 HTTPS 那里切换。');
    }
    return Response::json(['found' => $seen !== null]);
}

/** 现在检查, and 切换到 HTTPS (do=on) after a browser found it. */
function do_https(Admin $a, Request $req): Response
{
    $is = https_state($a);
    $address = https_address($a);
    $was = $a->value("SELECT value FROM settings WHERE key = 'siteUrl'");
    if ($address === '') {
        $a->flash('error', '现在不能检查 HTTPS：先填写正式网址，再用这个网址打开主机上的后台。');
    } elseif (https_look($a, $address)) {
        $a->flash('ok', $was === $a->value("SELECT value FROM settings WHERE key = 'siteUrl'") ? '检查完了：HTTPS 正常。' : 'HTTPS 已经生效，网站已经切换过去。以后用 https:// 打开后台，要重新登录一次。');
    } elseif ($req->input('do') === 'on' && $is['browser']) {
        https_on($a, $address, $is['seen'], false);
        $a->flash('ok', 'HTTPS 已经生效，网站已经切换过去。以后用 https:// 打开后台，要重新登录一次。');
    } else {
        unset($a->session['tls_at']); // the browser tries again too
        $a->flash('error', $is['on'] && !$is['server'] ? '服务器连不上自己，检查不了。请在浏览器里打开 ' . $address . ' 看一看。' : "还不能用 $address 打开网站。请在主机面板申请证书；刚申请的话，等几分钟再检查。");
    }
    return Response::redirect('?r=settings#https');
}

/** The part HTTPS of 站点信息. */
function https_view(Admin $a): array
{
    $is = https_state($a);
    $url = rtrim((string) $a->value("SELECT value FROM settings WHERE key = 'siteUrl'"), '/');
    return ['is' => match (true) {
        $a->local => 'local',
        $a->value("SELECT value FROM settings WHERE key = 'https'") === 'off' => 'off',
        https_address($a) === '' => 'nowhere',
        $is['fails'] >= HTTPS_FAILS => 'lost',
        $is['on'] && !str_starts_with(strtolower($url), 'https:') => 'none', // changed back by hand
        $is['on'] && !$is['seen'] => 'unseen',
        $is['on'] && https_base($a->db) !== '' && !is_file($a->paths['out'] . '/' . HTTPS_MARK) => 'unbuilt',
        $is['on'] => 'on',
        $is['browser'] => 'browser',
        default => 'none',
    }, 'url' => 'https' . substr($url, (int) strpos($url, '://')), 'checked' => $is['checked'] ? date('Y-m-d H:i', $is['checked']) : ''];
}
