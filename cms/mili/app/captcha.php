<?php
// 验证码 of the forms (扩展 › 表单留言): a picture of a few digits the visitor types in, so that a program cannot send one
// message after another. The picture is drawn here with GD alone: no font, no library, no service of another company.
//
// A form of the site may be on another host than form.php, so no cookie carries the answer: the page gets a token and the
// picture, and sends the token back with what was typed. The digits follow from the token and a key only this site has
// (mili/data/inbox), so the token tells nobody what they are and nothing is kept until it is used. It is good for one
// try, right or wrong, within CAPTCHA_SECONDS.
declare(strict_types=1);

const CAPTCHA_DIGITS = 5;
const CAPTCHA_SECONDS = 3600; // from the picture to the message: time enough to write one
const CAPTCHA_WRONG = 10; // wrong ones of one sender in 10 minutes; then it is told to try again later
const CAPTCHA_WRONG_ALL = 2000; // the same behind a CDN, where many visitors are one sender (behind_cdn()): of all of them

/** A new one: ['token' => …, 'image' => the picture as a data: address]. */
function captcha_new(Admin $a): array
{
    $id = ($a->now() + CAPTCHA_SECONDS) . '-' . bin2hex(random_bytes(9));
    return ['token' => "$id." . captcha_sign($a, "token $id"), 'image' => 'data:image/png;base64,' . base64_encode(captcha_image(captcha_digits($a, $id)))];
}

/** '' when $typed are the digits of $token's picture, which is then used up; else code (wrong, used or too old), or busy (too many wrong ones). */
function captcha_check(Admin $a, string $token, string $typed, string $ip): string
{
    $db = inbox($a);
    $now = $a->now();
    $net = visitor_ip($ip);
    $shared = behind_cdn($a);
    $wrong = inbox_query($db, 'SELECT count(*) FROM codes WHERE wrong = 1 AND used > ?' . ($shared ? '' : ' AND ip = ?'), $shared ? [$now - 600] : [$now - 600, $net])->fetchColumn();
    if ($wrong >= ($shared ? CAPTCHA_WRONG_ALL : CAPTCHA_WRONG)) return 'busy';
    $typed = (string) preg_replace('/\s+/u', '', mb_convert_kana($typed, 'as')); // full-width digits of a Chinese keyboard too
    if ($typed === '' || !preg_match('/^((\d{1,12})-[0-9a-f]{18})\.([0-9a-f]{64})\z/', $token, $m)) return 'code';
    if (!hash_equals(captcha_sign($a, "token $m[1]"), $m[3]) || (int) $m[2] <= $now) return 'code';
    $right = hash_equals(captcha_digits($a, $m[1]), $typed);
    inbox_query($db, 'DELETE FROM codes WHERE used < ?', [$now - CAPTCHA_SECONDS]); // too old by themselves by now
    $first = inbox_query($db, 'INSERT OR IGNORE INTO codes (id, ip, wrong, used) VALUES (?, ?, ?, ?)', [$m[1], $net, $right ? 0 : 1, $now])->rowCount();
    return $right && $first ? '' : 'code';
}

function captcha_sign(Admin $a, string $what): string
{
    return hash_hmac('sha256', $what, inbox_meta(inbox($a), 'captcha_key'));
}

/** The digits of a picture: 2 to 9, as 0 and 1 look like letters. */
function captcha_digits(Admin $a, string $id): string
{
    return implode('', array_map(fn ($h) => (string) (2 + hexdec($h) % 8), array_slice(str_split(captcha_sign($a, "digits $id"), 2), 0, CAPTCHA_DIGITS)));
}

/**
 * The picture (PNG, 300 × 100, to be shown at half that size): each digit drawn as a pen would, in its own size, slant
 * and place, on a wavy line, close to the next one, with two strokes through all of them.
 */
function captcha_image(string $digits): string
{
    // The strokes of a digit in a box 10 wide and 14 high: a list of points, or an arc [x, y, width, height, from, to]
    // with the angles in degrees, clockwise, 0 at the right.
    $shapes = [
        '2' => [[[5, 3.9, 8.4, 7.8, 195, 385], [.6, 13.6], [9.6, 13.6]]],
        '3' => [[[4.8, 3.7, 7.6, 7.2, 200, 440]], [[4.8, 10.2, 9, 7.6, 270, 515]]],
        '4' => [[[6.6, .2], [.4, 9.4], [9.8, 9.4]], [[7, 5.2], [7, 14]]],
        '5' => [[[9, .3], [2, .3], [1.3, 6.4], [4.7, 9.3, 9.2, 9, 235, 510]]],
        '6' => [[[8, .2], [4.2, 3.4], [1.2, 8.2], [5, 9.6, 8.4, 8.4, 180, 540]]],
        '7' => [[[.4, .4], [9.6, .4], [3.6, 14]]],
        '8' => [[[5, 3.6, 7, 7, 0, 360]], [[5, 10.5, 9, 7, 0, 360]]],
        '9' => [[[5, 4.4, 8.4, 8.4, 360, 0], [8.9, 6.4], [7.6, 10], [3.6, 13.8]]],
    ];
    $w = 600; // drawn at twice the size, then made smaller: smooth edges
    $h = 200;
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, (int) imagecolorallocate($im, 255, 255, 255));
    $ink = (int) imagecolorallocate($im, 32, 44, 84);
    $any = fn (float $from, float $to): float => $from + ($to - $from) * mt_rand() / mt_getrandmax();
    // A line through points, as round dots close to each other: thick, with round ends, and the same with every GD.
    $line = function (array $points, float $width) use ($im, $ink): void {
        foreach ($points as $i => [$x, $y]) {
            [$px, $py] = $points[max(0, $i - 1)];
            $n = max(1, (int) ceil(hypot($x - $px, $y - $py) / 3));
            for ($k = 1; $k <= $n; $k++) imagefilledellipse($im, (int) round($px + ($x - $px) * $k / $n), (int) round($py + ($y - $py) * $k / $n), (int) $width, (int) $width, $ink);
        }
    };
    $phase = $any(0, 6.28);
    $wave = fn (float $x, float $y): array => [$x + 5 * sin($y / 26 + $phase), $y + 9 * sin($x / 62 + $phase)];
    $left = ($w - 106 * strlen($digits)) / 2 + $any(-14, 14);
    foreach (str_split($digits) as $i => $d) {
        $size = $any(7.2, 8.8);
        [$turn, $slant] = [$any(-.28, .28), $any(-.16, .16)];
        [$cx, $cy] = [$left + ($i + .5) * 106 + $any(-5, 5), $h / 2 + $any(-14, 14)]; // side by side: over each other nobody could read them
        foreach ($shapes[$d] as $stroke) {
            $points = [];
            foreach ($stroke as $s) {
                if (count($s) === 2) {
                    $points[] = $s;
                    continue;
                }
                [$x, $y, $sw, $sh, $from, $to] = $s;
                for ($k = 0; $k <= 24; $k++) {
                    $t = deg2rad($from + ($to - $from) * $k / 24);
                    $points[] = [$x + $sw / 2 * cos($t), $y + $sh / 2 * sin($t)];
                }
            }
            // Corners lie far apart: with points between them the wave bends the straight lines too.
            $fine = [$points[0]];
            foreach ($points as $k => [$x, $y]) {
                [$px, $py] = $points[max(0, $k - 1)];
                for ($j = 1; $j <= 6; $j++) $fine[] = [$px + ($x - $px) * $j / 6, $py + ($y - $py) * $j / 6];
            }
            $line(array_map(function (array $p) use ($size, $turn, $slant, $cx, $cy, $wave): array {
                [$x, $y] = [($p[0] - 5) * $size, ($p[1] - 7) * $size];
                $x -= $y * $slant;
                return $wave($cx + $x * cos($turn) - $y * sin($turn), $cy + $x * sin($turn) + $y * cos($turn));
            }, $fine), $any(11, 14));
        }
    }
    foreach ([$any(.25, .45), $any(.55, .75)] as $at) {
        [$bend, $start, $tilt] = [$any(55, 95), $any(0, 6.28), $any(-.12, .12)];
        $points = [];
        for ($x = 0; $x <= $w; $x += 10) $points[] = [$x, $h * $at + $tilt * ($x - $w / 2) + 20 * sin($x / $bend + $start)];
        $line($points, 5);
    }
    $out = imagecreatetruecolor($w / 2, $h / 2);
    imagecopyresampled($out, $im, 0, 0, 0, 0, $w / 2, $h / 2, $w, $h);
    imagetruecolortopalette($out, false, 16);
    ob_start();
    imagepng($out, null, 9);
    return (string) ob_get_clean();
}
