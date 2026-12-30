<?php
// Uploaded photos: checked, decoded and encoded again with GD, so only pixels are kept (no EXIF location, nothing
// hidden in the file), resized for the web and saved under a name the system chooses.
declare(strict_types=1);

const UPLOAD_MAX_BYTES = 20 * 1024 * 1024;
const UPLOAD_MAX_PIXELS = 40_000_000; // a bigger image needs too much memory to decode
const PHOTO_MAX_EDGE = 1600;          // the longest side of a product photo on the site
// A file's path below upload/media: folders and a photo, or an attachment (ATTACHMENT_TYPES). No "..", no dot or
// space at either end of a part, nothing Windows forbids, no extension a server may run inside a name (x.php.jpg,
// SCRIPT_EXT); names from the old site may have spaces, % or Chinese.
const MEDIA_FILE = '#^(?!.*\.(?i:' . SCRIPT_EXT . ')\.)((?![.\s])[^\x00-\x1f\x7f\\\\/:*?"<>|]+(?<![.\s])/)*(?![.\s])[^\x00-\x1f\x7f\\\\/:*?"<>|]*\.(?i:webp|jpe?g|png|pdf|docx?|xlsx?|pptx?|zip)\z#u';
// The files a label of the type 附件 may hold, by extension, and how each begins: PDF, the old Office files (one
// container format), the new ones and ZIP (both ZIP archives). Kept as uploaded below files/.
const ATTACHMENT_TYPES = ['pdf' => '%PDF-', 'doc' => "\xD0\xCF\x11\xE0", 'xls' => "\xD0\xCF\x11\xE0", 'ppt' => "\xD0\xCF\x11\xE0",
    'docx' => "PK\x03\x04", 'xlsx' => "PK\x03\x04", 'pptx' => "PK\x03\x04", 'zip' => "PK\x03\x04"];
const ATTACHMENT_FILE = '#^files/[a-z0-9-]+\.(pdf|docx?|xlsx?|pptx?|zip)\z#'; // the names save_file() gives
// The address of the media folder on the site: the server sends these files from where the uploads are saved (PUBLIC_FILE).
const MEDIA_URL = '/upload/media/';
const IMAGE_TYPES = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp'];

/**
 * Saves an upload ($_FILES entry) as "<prefix>-<random>.webp" in $dir (.jpg where GD cannot write WebP).
 * $size [width, height]: cropped from the middle to exactly this size; otherwise at most PHOTO_MAX_EDGE on the long side.
 * Returns ['file', 'width', 'height', 'size', 'sha256']; throws UserError with the reason it was refused.
 */
function save_image(array $upload, string $dir, string $prefix, ?array $size = null, ?array $watermark = null): array
{
    check_upload($upload);
    $tmp = (string) $upload['tmp_name'];
    if (!preg_match('/\.(jpe?g|png|webp)$/i', (string) $upload['name'])) throw new UserError('只能上传 JPG、PNG 或 WebP 图片。');
    if (filesize($tmp) > UPLOAD_MAX_BYTES) throw new UserError('图片不能超过 20 MB。');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $info = @getimagesize($tmp);
    if (!in_array($mime, IMAGE_TYPES, true) || !$info || (IMAGE_TYPES[$info[2]] ?? null) !== $mime) {
        throw new UserError('文件内容不是 JPG、PNG 或 WebP 图片。');
    }
    [$w, $h] = $info;
    if ($w < 1 || $h < 1 || $w * $h > UPLOAD_MAX_PIXELS) throw new UserError("图片是 {$w}×{$h} 像素，太大了，请先缩小到 6000 像素以内。");
    // Decoding takes about 5 bytes a pixel. A host's higher limit, or none (-1), stays.
    $limit = ini_parse_quantity((string) ini_get('memory_limit'));
    if ($w * $h > 8_000_000 && $limit !== -1 && $limit < 512 << 20) @ini_set('memory_limit', '512M');

    $src = @match ($info[2]) {
        IMAGETYPE_JPEG => imagecreatefromjpeg($tmp),
        IMAGETYPE_PNG => imagecreatefrompng($tmp),
        IMAGETYPE_WEBP => imagecreatefromwebp($tmp),
    };
    if (!$src) throw new UserError('图片已经损坏，无法读取。');
    if ($info[2] === IMAGETYPE_JPEG) $src = upright($src, $tmp);
    [$w, $h] = [imagesx($src), imagesy($src)];

    // What part of the photo to keep, and the size to save it at.
    [$sx, $sy, $sw, $sh] = [0, 0, $w, $h];
    if ($size) {
        [$dw, $dh] = $size;
        if ($w * $dh > $h * $dw) $sw = (int) round($h * $dw / $dh);
        else $sh = (int) round($w * $dh / $dw);
        [$sx, $sy] = [intdiv($w - $sw, 2), intdiv($h - $sh, 2)];
    } else {
        $scale = min(1, PHOTO_MAX_EDGE / max($w, $h));
        [$dw, $dh] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
    }
    $webp = function_exists('imagewebp') && (imagetypes() & IMG_WEBP);
    $out = imagecreatetruecolor($dw, $dh);
    if ($webp) {
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
    } else {
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255)); // JPEG has no transparency
    }
    imagecopyresampled($out, $src, 0, 0, $sx, $sy, $dw, $dh, $sw, $sh);
    imagedestroy($src);
    if ($watermark) add_watermark($out, $watermark);

    if (!is_dir($dir)) mkdir($dir, 0777, true);
    $prefix = trim(preg_replace('/[^a-z0-9-]+/', '-', strtolower($prefix)), '-') ?: 'image';
    do {
        $name = "$prefix-" . bin2hex(random_bytes(4)) . ($webp ? '.webp' : '.jpg');
    } while (file_exists("$dir/$name"));
    $saved = $webp ? imagewebp($out, "$dir/$name", 82) : imagejpeg($out, "$dir/$name", 85);
    imagedestroy($out);
    if (!$saved) {
        @unlink("$dir/$name");
        throw new RuntimeException("Cannot write $dir/$name");
    }
    clearstatcache();
    return ['file' => $name, 'width' => $dw, 'height' => $dh, 'size' => filesize("$dir/$name"), 'sha256' => hash_file('sha256', "$dir/$name")];
}

/**
 * Whether $file is a picture as save_image() writes one, so that nothing is gained by making it again: a WebP small
 * enough that holds the picture alone, no metadata and nothing behind it, and that can be decoded.
 */
function plain_webp(string $file): bool
{
    $info = @getimagesize($file);
    if (!$info || $info[2] !== IMAGETYPE_WEBP || min($info[0], $info[1]) < 1 || max($info[0], $info[1]) > PHOTO_MAX_EDGE) return false;
    $s = (string) file_get_contents($file);
    if (!str_starts_with($s, 'RIFF') || substr($s, 8, 4) !== 'WEBP' || unpack('V', $s, 4)[1] + 8 !== strlen($s)) return false;
    $parts = [];
    for ($at = 12; $at + 8 <= strlen($s); $at += 8 + $size + $size % 2) {
        $parts[] = substr($s, $at, 4);
        $size = unpack('V', $s, $at + 4)[1];
    }
    if ($at !== strlen($s) || !in_array(implode('+', $parts), ['VP8 ', 'VP8L', 'VP8X+VP8 ', 'VP8X+VP8L', 'VP8X+ALPH+VP8 '], true)) return false;
    if (!function_exists('imagecreatefromwebp')) return true; // the server cannot look inside; it only sends it
    $img = @imagecreatefromwebp($file);
    return $img && imagesx($img) === $info[0] && imagesy($img) === $info[1];
}

/** The address on the site of the file $file of the media folder. */
function media_url(string $file): string
{
    return MEDIA_URL . url_path($file);
}

/** The media files a rich text shows or links to, its pictures and attachments, as purify_details() writes them. */
function text_media(string $html): array
{
    if (!str_contains($html, MEDIA_URL)) return [];
    preg_match_all('~<(?:img src|a\b[^>]*? href)="' . MEDIA_URL . '([^"?#]+)~', $html, $m);
    return array_values(array_unique(array_map(fn ($s) => rawurldecode(html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8')), $m[1])));
}

/** Throws UserError when the upload ($_FILES entry) did not arrive whole. */
function check_upload(array $upload): void
{
    $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_OK) {
        if (!@is_file((string) $upload['tmp_name'])) throw new UserError('读不到上传的文件。请主机商检查 PHP 的上传临时文件夹（upload_tmp_dir 和 open_basedir）。');
        return;
    }
    throw new UserError(match ($error) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => '文件太大，超过了服务器允许的大小（upload_max_filesize = ' . ini_get('upload_max_filesize') . '）。',
        UPLOAD_ERR_NO_FILE => '没有选择文件。',
        UPLOAD_ERR_PARTIAL => '文件只上传了一部分，请重试。',
        default => "上传失败（错误代码 {$error}），请检查服务器的临时目录。",
    });
}

/** Whether $file begins as a file with the extension $ext should (ATTACHMENT_TYPES). */
function attachment_ok(string $file, string $ext): bool
{
    $magic = ATTACHMENT_TYPES[strtolower($ext)] ?? null;
    return $magic !== null && @file_get_contents($file, false, null, 0, strlen($magic)) === $magic;
}

/**
 * Saves an upload ($_FILES entry) unchanged as "files/<prefix>-<random>.<ext>" in $dir: a PDF, Word, Excel, PowerPoint
 * or ZIP file whose content begins as its extension says. Returns what save_image() returns, without a size in pixels.
 */
function save_file(array $upload, string $dir, string $prefix): array
{
    check_upload($upload);
    $tmp = (string) $upload['tmp_name'];
    $ext = strtolower(pathinfo((string) $upload['name'], PATHINFO_EXTENSION));
    if (!isset(ATTACHMENT_TYPES[$ext])) throw new UserError('附件只能是 PDF、Word、Excel、PowerPoint 或 ZIP 文件。');
    if (filesize($tmp) > UPLOAD_MAX_BYTES) throw new UserError('附件不能超过 20 MB。');
    if (!attachment_ok($tmp, $ext)) throw new UserError("文件内容不是 .$ext 文件。");
    if (!is_dir("$dir/files")) mkdir("$dir/files", 0777, true);
    $prefix = trim(preg_replace('/[^a-z0-9-]+/', '-', strtolower($prefix)), '-') ?: 'file';
    do {
        $name = "files/$prefix-" . bin2hex(random_bytes(4)) . ".$ext";
    } while (file_exists("$dir/$name"));
    if (!copy($tmp, "$dir/$name")) throw new RuntimeException("Cannot write $dir/$name");
    clearstatcache();
    return ['file' => $name, 'width' => null, 'height' => null, 'size' => filesize("$dir/$name"), 'sha256' => hash_file('sha256', "$dir/$name")];
}

/**
 * Turns a phone photo the way the camera held it, when PHP can read EXIF (most phones store the photo sideways
 * with a rotation flag). The admin's script already does this in the browser before uploading.
 */
function upright(GdImage $img, string $file): GdImage
{
    if (!function_exists('exif_read_data')) return $img;
    $orientation = (int) (@exif_read_data($file)['Orientation'] ?? 1);
    if (in_array($orientation, [2, 4, 5, 7], true)) imageflip($img, IMG_FLIP_HORIZONTAL);
    $angle = [3 => 180, 4 => 180, 5 => 90, 6 => 270, 7 => 270, 8 => 90][$orientation] ?? 0; // imagerotate turns counter-clockwise
    if ($angle === 0) return $img;
    $turned = imagerotate($img, $angle, 0);
    if (!$turned) return $img;
    imagedestroy($img);
    return $turned;
}

/**
 * Puts the mark of 图片水印 on a photo. $wm: file (the mark, any image GD reads, transparency kept), position (row t, m
 * or b, then column l, c or r), size (percent of the photo's width, at most 90% of its height) and opacity (percent).
 * A mark that cannot be read is left off: the photo matters more than its mark.
 */
function add_watermark(GdImage $img, array $wm): void
{
    $mark = @imagecreatefromstring((string) @file_get_contents($wm['file']));
    if (!$mark) return;
    [$pw, $ph, $mw, $mh] = [imagesx($img), imagesy($img), imagesx($mark), imagesy($mark)];
    $w = $pw * $wm['size'] / 100;
    $h = $w * $mh / $mw;
    if ($h > $ph * 0.9) [$h, $w] = [$ph * 0.9, $ph * 0.9 * $mw / $mh];
    [$w, $h] = [max(1, (int) round($w)), max(1, (int) round($h))];
    $scaled = imagecreatetruecolor($w, $h);
    imagealphablending($scaled, false);
    imagesavealpha($scaled, true);
    imagefill($scaled, 0, 0, imagecolorallocatealpha($scaled, 0, 0, 0, 127));
    imagecopyresampled($scaled, $mark, 0, 0, 0, 0, $w, $h, $mw, $mh);
    imagedestroy($mark);
    // GD's alpha runs from 0 (solid) to 127 (clear); each pixel keeps opacity% of how solid it was.
    $keep = $wm['opacity'] / 100;
    if ($keep < 1) {
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($scaled, $x, $y);
                imagesetpixel($scaled, $x, $y, ($c & 0xFFFFFF) | ((127 - (int) round((127 - (($c >> 24) & 0x7F)) * $keep)) << 24));
            }
        }
    }
    $margin = (int) round(min($pw, $ph) * 0.03);
    [$row, $col] = str_split($wm['position']);
    $x = match ($col) { 'l' => $margin, 'c' => intdiv($pw - $w, 2), default => $pw - $w - $margin };
    $y = match ($row) { 't' => $margin, 'm' => intdiv($ph - $h, 2), default => $ph - $h - $margin };
    imagealphablending($img, true);
    imagecopy($img, $scaled, $x, $y, 0, 0, $w, $h);
    imagedestroy($scaled);
}
