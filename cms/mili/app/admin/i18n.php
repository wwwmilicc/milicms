<?php
// The admin in English. The admin is written in Chinese; lang/en/*.php map its Chinese text to English. The templates
// are translated while Twig compiles them: each run of text between tags and quotes, and each string constant, that
// holds Chinese is looked up whole. What the PHP code says (messages, errors, the log) is translated where a template
// shows it, with the filter tr: looked up whole, or else piece by piece, the pieces being the code's string literals.
// Text without an English entry stays Chinese; the test "every Chinese text of the admin has English" lists it, and
// mili/tools/i18n-missing.php prints the missing ones by file.
declare(strict_types=1);

use Twig\Environment;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Node;
use Twig\Node\TextNode;
use Twig\NodeVisitor\NodeVisitorInterface;
use Twig\Source;

const ADMIN_LANGS = ['zh' => '简体中文', 'en' => 'English']; // each in its own language
// A Chinese character. \p{Han} alone also takes the punctuation Chinese shares with Japanese (、。「」《》).
const I18N_HAN = '[^\P{Han}\p{P}]';
// Not translated: the texts of 开发手册 are written in both languages (help.php, manual.php) and those of 更新日志 in
// four (changelog.php), the pages in heredocs are shown before anyone has signed in (Admin::closed), the tags of
// MILICMS调试器.exe are Chinese only like the exe (snippets.php).
const I18N_SKIP_FILES = ['closed.php', 'help.php', 'manual.php', 'snippets.php', 'changelog.php'];

/** How a text is looked up: runs of white space become one space, none at either end. */
function i18n_key(string $s): string
{
    return trim((string) preg_replace('/\s+/u', ' ', $s));
}

// The full-width punctuation a template keeps outside its Chinese texts, such as the brackets around a value, in English.
const I18N_PUNCTUATION = ['（' => ' (', '）' => ')', '，' => ', ', '：' => ': ', '；' => '; ', '？' => '?', '！' => '!', '、' => ', ', '。' => '. ', '“' => '"', '”' => '"', '「' => '"', '」' => '"'];

final class Translator
{
    public readonly array $messages;
    private array $pieces; // the entries strtr() may find inside a longer message: two Chinese characters or more

    /**
     * $dict: i18n_key() of the Chinese => English. Empty for Chinese: nothing changes. $messages: the entries a PHP
     * message may be put together from (default all); the pieces a template is cut into between its values are not.
     */
    public function __construct(public readonly array $dict = [], ?array $messages = null)
    {
        $this->messages = $messages ?? $dict;
        $this->pieces = array_filter($this->messages, fn ($k) => preg_match_all('/' . I18N_HAN . '/u', (string) $k) >= 2, ARRAY_FILTER_USE_KEY);
    }

    /** The dictionary of a language: every file in lang/<lang>/; those named views*.php hold the templates' texts. */
    public static function for(string $lang): self
    {
        $dict = $messages = [];
        foreach (glob(__DIR__ . "/lang/$lang/*.php") ?: [] as $file) {
            $part = require $file;
            $dict = $part + $dict;
            if (!str_starts_with(basename($file), 'views')) $messages = $part + $messages;
        }
        return new self($dict, $messages);
    }

    /**
     * Template text: each run between $stops that holds Chinese is replaced by its English, the white space around
     * it kept. An English text may start or end with a space where the Chinese meets a value without one. The
     * full-width punctuation left between values then becomes its English kind.
     */
    public function markup(string $text, string $stops = '<>"'): string
    {
        if (!$this->dict) return $text;
        $not = '[^' . preg_quote($stops, '/') . ']';
        $done = (string) preg_replace_callback("/$not*" . I18N_HAN . "$not*/u", function (array $m): string {
            $en = $this->dict[i18n_key($m[0])] ?? null;
            if ($en === null) return $m[0];
            preg_match('/^(\s*).*?(\s*)$/us', $m[0], $ws);
            return $ws[1] . ($ws[2] === '' ? $en : rtrim($en) . $ws[2]); // "删除 " is "Delete ", not "Delete  "
        }, $text);
        return preg_match('/' . I18N_HAN . '/u', $done) ? $done : strtr($done, I18N_PUNCTUATION); // untranslated Chinese keeps its own
    }

    /**
     * A message from the PHP code: its English whole, or else each piece it was put together from. A piece of one
     * Chinese character only where it stands alone ("30 秒"), never inside a name the message quotes. Its full-width
     * punctuation becomes the English kind once no Chinese is left.
     */
    public function message(?string $s): string
    {
        $s = (string) $s;
        if (!$this->dict || !preg_match('/' . I18N_HAN . '/u', $s)) return $s;
        $done = $this->dict[i18n_key($s)]
            ?? (string) preg_replace_callback('/(?<!' . I18N_HAN . ')' . I18N_HAN . '(?!' . I18N_HAN . ')/u', fn ($m) => $this->messages[$m[0]] ?? $m[0], strtr($s, $this->pieces));
        return preg_match('/' . I18N_HAN . '/u', $done) ? $done : trim(strtr($done, I18N_PUNCTUATION));
    }

    /**
     * What the menu calls the entries of a model: its name, 产品. The models a new site has are in the dictionary
     * (menu:产品 => Products, not the word 产品 of other texts); a name the owner gave stays as it is.
     */
    public function contentLabel(string $name): string
    {
        return $this->dict["menu:$name"] ?? $name;
    }
}

/** Translates the admin's templates as Twig compiles them: their text, and the string constants of their code. */
final class TranslateTemplates implements NodeVisitorInterface
{
    public function __construct(private Translator $t) {}

    public function enterNode(Node $node, Environment $env): Node
    {
        if ($node instanceof TextNode) {
            $node->setAttribute('data', $this->t->markup($node->getAttribute('data')));
        } elseif ($node instanceof ConstantExpression && is_string($node->getAttribute('value'))) {
            $node->setAttribute('value', $this->t->markup($node->getAttribute('value'), '<>'));
        }
        return $node;
    }

    public function leaveNode(Node $node, Environment $env): ?Node
    {
        return $node;
    }

    public function getPriority(): int
    {
        return 0;
    }
}

/** Every Chinese text of the admin's templates that is translated, by i18n_key() => [template, ...]. */
function i18n_template_texts(Environment $twig, string $dir): array
{
    $out = [];
    $add = function (string $text, string $stops, string $tpl) use (&$out): void {
        $not = '[^' . preg_quote($stops, '/') . ']';
        preg_match_all("/$not*" . I18N_HAN . "$not*/u", $text, $m);
        foreach ($m[0] as $run) $out[i18n_key($run)][$tpl] = true;
    };
    $walk = function (Node $n, string $tpl) use (&$walk, $add): void {
        if ($n instanceof TextNode) $add($n->getAttribute('data'), '<>"', $tpl);
        elseif ($n instanceof ConstantExpression && is_string($n->getAttribute('value'))) $add($n->getAttribute('value'), '<>', $tpl);
        foreach ($n as $child) $walk($child, $tpl);
    };
    foreach (glob("$dir/*.twig") as $file) {
        $name = basename($file);
        $walk($twig->parse($twig->tokenize(new Source((string) file_get_contents($file), $name))), $name);
    }
    return array_map('array_keys', $out);
}

/**
 * Every Chinese string literal of the PHP code in $dirs, by i18n_key() => [file, ...]: the pieces the messages are put
 * together from. A literal of SQL gives the Chinese texts quoted inside it; heredocs are skipped (whole pages).
 */
function i18n_php_texts(array $dirs): array
{
    $out = [];
    foreach ($dirs as $dir) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
            // The template maker (app/maker) is not the admin: its Chinese is the words it looks for in pages, and its report.
            $path = $f->getPathname();
            if ($f->getExtension() !== 'php' || in_array($f->getFilename(), I18N_SKIP_FILES, true)
                || str_contains($path, DIRECTORY_SEPARATOR . 'lang' . DIRECTORY_SEPARATOR) || str_contains($path, DIRECTORY_SEPARATOR . 'maker' . DIRECTORY_SEPARATOR)) continue;
            $heredoc = false;
            foreach (token_get_all((string) file_get_contents($f->getPathname())) as $t) {
                if (!is_array($t)) continue;
                if ($t[0] === T_START_HEREDOC || $t[0] === T_END_HEREDOC) $heredoc = $t[0] === T_START_HEREDOC;
                if ($heredoc || !in_array($t[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true) || !preg_match('/' . I18N_HAN . '/u', $t[1])) continue;
                $s = $t[0] === T_ENCAPSED_AND_WHITESPACE ? stripcslashes($t[1])
                    : ($t[1][0] === "'" ? strtr(substr($t[1], 1, -1), ["\\'" => "'", '\\\\' => '\\']) : stripcslashes(substr($t[1], 1, -1)));
                $texts = preg_match_all("/'([^']*" . I18N_HAN . "[^']*)'/u", $s, $m) ? $m[1] : [$s];
                foreach ($texts as $text) foreach (explode("\n", $text) as $line) { // a line is a piece: message() keeps the line breaks
                    if (preg_match('/' . I18N_HAN . '/u', $line)) $out[i18n_key($line)][$f->getFilename()] = true;
                }
            }
        }
    }
    return array_map('array_keys', $out);
}
