<?php
// What is done without anyone asking for it, once an answer has been sent: by the admin (front.php), by a visit that is
// reported (public/visit.php) and by a message or the host's hourly task (public/form.php). 定时发布 needs no task of the
// host this way: a draft that is due goes online at the next of these.
declare(strict_types=1);

/** The visitor has the answer: what follows may take a few seconds. */
function answer_sent(): void
{
    ignore_user_abort(true);
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } elseif (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
    } else {
        while (ob_get_level()) @ob_end_flush();
        flush();
    }
}

/** Runs what is due. Nothing while the host keeps the site read-only. */
function background_jobs(Admin $a, Request $req): void
{
    if (!is_writable($a->paths['db']) || (int) $a->value('PRAGMA user_version') < 22) return; // the admin upgrades the database when it is next opened
    $a->req = new Request(host: $req->host, https: $req->https, script: $req->script); // no visitor did this: the log names none
    $a->user = null;
    publish_due($a);
    https_watch($a);
    if ((int) $a->state('expired_at') < $a->now() - 86400) {
        $a->setState('expired_at', (string) $a->now());
        history_expire($a);
    }
}

/** 定时发布: puts the drafts online whose time has come, and has the site built. Returns how many. */
function publish_due(Admin $a): int
{
    $now = $a->time();
    $due = array_column($a->all("SELECT slug FROM entries WHERE publish_at <> '' AND publish_at <= ? ORDER BY publish_at, id", [$now]), 'slug');
    if (!$due) return 0;
    try {
        $a->change('定时发布：' . implode('、', array_slice($due, 0, 10)) . (count($due) > 10 ? ' 等 ' . count($due) . ' 条' : ''), function () use ($a, $now): void {
            $st = $a->db->prepare("UPDATE entries SET status = 'published', publish_at = '', updated_at = ? WHERE publish_at <> '' AND publish_at <= ?");
            $st->execute([$now, $now]);
            if ($st->rowCount() === 0) throw new UserError('done'); // by another visit at the same moment
        });
    } catch (UserError) {
        return 0;
    }
    build_behind($a);
    return count($due);
}

/** Builds what is not published yet: in a process of its own on this computer (publish_process()), else here. */
function build_behind(Admin $a): void
{
    $stamp = $a->now() . ':' . bin2hex(random_bytes(4));
    $a->setState('building', $stamp);
    if (!publish_process($a, $stamp, false)) publish_now($a, $stamp, false);
}
