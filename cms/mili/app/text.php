<?php
// Text helpers that behave exactly like the Node generator's (mili/lib/site.js), so both write the same bytes.
declare(strict_types=1);

/** HTML escaping as esc() in site.js: ' becomes &#39; (htmlspecialchars would write &#039;). */
function esc(mixed $value): string
{
    return strtr((string) ($value ?? ''), ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;', '"' => '&quot;', "'" => '&#39;']);
}

/** JavaScript's encodeURIComponent: rawurlencode also encodes ! * ' ( ), encodeURIComponent does not. */
function encode_uri_component(string $s): string
{
    return strtr(rawurlencode($s), ['%21' => '!', '%2A' => '*', '%27' => "'", '%28' => '(', '%29' => ')']);
}

/**
 * JavaScript's trim(): also removes Unicode spaces such as the no-break space and the ideographic space U+3000. Bytes
 * that are no UTF-8 (only a broken client sends them) become ?, so the text can still be kept and shown.
 */
function js_trim(string $s): string
{
    return preg_replace('/^[\s\p{Z}\x{FEFF}]+|[\s\p{Z}\x{FEFF}]+$/u', '', mb_scrub($s, 'UTF-8'));
}

/** Fills {name} placeholders; an unknown one stays as it is. */
function fmt(string $template, array $vars): string
{
    return preg_replace_callback('/\{(\w+)\}/', fn ($m) => array_key_exists($m[1], $vars) ? (string) $vars[$m[1]] : $m[0], $template);
}

/** The default language is at the site root; every other one in a folder named after its code. */
function page_url(string $lang, string $route, string $default): string
{
    return ($lang === $default ? '/' : "/$lang/") . $route;
}
