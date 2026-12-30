<?php
// 自动生成模板 (doc/CMS建设方案.md §23): the HTML of a static page as a tree that knows where each tag, attribute and
// text is in the page's text. A page becomes a template by replacing parts of its own text (MkSplice); everything
// else stays byte for byte as its author wrote it. The parser follows the browser where static sites need it: tags
// without an end tag (li, p, td …), void elements, script and style, end tags that close nothing.
declare(strict_types=1);

const MK_VOID = ['area' => 1, 'base' => 1, 'br' => 1, 'col' => 1, 'embed' => 1, 'hr' => 1, 'img' => 1, 'input' => 1, 'link' => 1,
    'meta' => 1, 'param' => 1, 'source' => 1, 'track' => 1, 'wbr' => 1, 'basefont' => 1, 'bgsound' => 1, 'frame' => 1, 'keygen' => 1];
// Elements whose text holds no tags; in script and style a template may only hold values (TagCompiler).
const MK_RAW = ['script' => 1, 'style' => 1, 'xmp' => 1, 'iframe' => 1, 'noembed' => 1, 'noframes' => 1, 'textarea' => 1, 'title' => 1];
// The start tags that close an open <p>.
const MK_CLOSES_P = ['address' => 1, 'article' => 1, 'aside' => 1, 'blockquote' => 1, 'center' => 1, 'details' => 1, 'dialog' => 1,
    'dir' => 1, 'div' => 1, 'dl' => 1, 'fieldset' => 1, 'figcaption' => 1, 'figure' => 1, 'footer' => 1, 'form' => 1, 'h1' => 1,
    'h2' => 1, 'h3' => 1, 'h4' => 1, 'h5' => 1, 'h6' => 1, 'header' => 1, 'hgroup' => 1, 'hr' => 1, 'main' => 1, 'menu' => 1,
    'nav' => 1, 'ol' => 1, 'p' => 1, 'pre' => 1, 'section' => 1, 'summary' => 1, 'table' => 1, 'ul' => 1, 'li' => 1, 'dd' => 1, 'dt' => 1];
// Where an end tag stops looking for its element: </div> inside a table cell does not close a div around the table.
const MK_SCOPE = ['applet' => 1, 'caption' => 1, 'html' => 1, 'table' => 1, 'td' => 1, 'th' => 1, 'marquee' => 1, 'object' => 1, 'template' => 1];
const MK_TABLE_TAGS = ['table' => 1, 'tbody' => 1, 'thead' => 1, 'tfoot' => 1, 'tr' => 1, 'td' => 1, 'th' => 1, 'caption' => 1, 'colgroup' => 1];
// The browser's "special" elements: an end tag of an inline element (</span>) does not reach past one of them.
const MK_SPECIAL = ['address' => 1, 'article' => 1, 'aside' => 1, 'blockquote' => 1, 'body' => 1, 'button' => 1, 'center' => 1,
    'dd' => 1, 'details' => 1, 'dir' => 1, 'div' => 1, 'dl' => 1, 'dt' => 1, 'fieldset' => 1, 'figcaption' => 1, 'figure' => 1,
    'footer' => 1, 'form' => 1, 'h1' => 1, 'h2' => 1, 'h3' => 1, 'h4' => 1, 'h5' => 1, 'h6' => 1, 'head' => 1, 'header' => 1,
    'hgroup' => 1, 'html' => 1, 'li' => 1, 'main' => 1, 'menu' => 1, 'nav' => 1, 'ol' => 1, 'p' => 1, 'pre' => 1, 'section' => 1,
    'select' => 1, 'summary' => 1, 'table' => 1, 'tbody' => 1, 'td' => 1, 'tfoot' => 1, 'th' => 1, 'thead' => 1, 'tr' => 1, 'ul' => 1];
// What may stand in <head>; another element there means the body has begun.
const MK_HEAD_TAGS = ['base' => 1, 'link' => 1, 'meta' => 1, 'title' => 1, 'style' => 1, 'script' => 1, 'noscript' => 1, 'template' => 1, 'object' => 1];
// Inline elements: their text runs on with the text around them.
const MK_INLINE = ['a' => 1, 'abbr' => 1, 'b' => 1, 'bdi' => 1, 'bdo' => 1, 'big' => 1, 'cite' => 1, 'code' => 1, 'data' => 1, 'del' => 1,
    'dfn' => 1, 'em' => 1, 'font' => 1, 'i' => 1, 'ins' => 1, 'kbd' => 1, 'label' => 1, 'mark' => 1, 'q' => 1, 's' => 1, 'samp' => 1,
    'small' => 1, 'span' => 1, 'strike' => 1, 'strong' => 1, 'sub' => 1, 'sup' => 1, 'time' => 1, 'tt' => 1, 'u' => 1, 'var' => 1, 'nobr' => 1];

/** Text of HTML with its entities as characters ("&amp;" → "&", "&nbsp;" → U+00A0). */
function mk_decode(string $raw): string
{
    return str_contains($raw, '&') ? html_entity_decode($raw, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8') : $raw;
}

/** Text as it reads: entities decoded, every run of spaces (also no-break and ideographic ones) one space, trimmed. */
function mk_clean(string $raw): string
{
    return trim(preg_replace('/[\s\x{00A0}\x{3000}\x{FEFF}]+/u', ' ', mk_decode($raw)) ?? '');
}

/** Text to compare: without spaces, in small letters. */
function mk_key(string $text): string
{
    return mb_strtolower(preg_replace('/[\s\x{00A0}\x{3000}\x{FEFF}]+/u', '', $text) ?? '');
}

final class MkNode
{
    /** name => [value with entities decoded, start, end of the raw value in the page]; -1, -1 for a name without a value */
    public array $attrs = [];
    public int $start = 0;       // '<' of the start tag (of the text, of the comment)
    public int $openEnd = 0;     // just after the start tag: where the content starts
    public int $closeStart = 0;  // where the content ends: its end tag, or where it was closed without one
    public int $end = 0;         // just after the end tag
    public ?MkNode $parent = null;
    /** @var MkNode[] */
    public array $children = [];
    public int $i = 0;           // its place among the children of its parent
    public string $raw = '';     // a text node's text as written
    private ?string $text = null;

    public function __construct(public readonly string $tag) {}

    public function isElement(): bool
    {
        return $this->tag[0] !== '#';
    }

    public function attr(string $name): ?string
    {
        return $this->attrs[$name][0] ?? null;
    }

    /** @return string[] */
    public function classes(): array
    {
        return preg_split('/\s+/', trim($this->attr('class') ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    public function hasClass(string $class): bool
    {
        return in_array($class, $this->classes(), true);
    }

    /** class and id in small letters, for words such as nav, banner, footer. */
    public function names(): string
    {
        return strtolower(trim(($this->attr('class') ?? '') . ' ' . ($this->attr('id') ?? '')));
    }

    /** @return MkNode[] the elements among its children */
    public function elements(): array
    {
        return array_values(array_filter($this->children, fn (MkNode $c) => $c->isElement()));
    }

    /** The text it shows: entities decoded, spaces collapsed; script, style and comments left out. */
    public function text(): string
    {
        if ($this->text !== null) return $this->text;
        if ($this->tag === '#text') return $this->text = mk_clean($this->raw);
        if (!$this->isElement() || isset(MK_RAW[$this->tag]) && $this->tag !== 'textarea' && $this->tag !== 'title') return $this->text = '';
        $parts = [];
        foreach ($this->children as $c) {
            if ($c->tag === 'br') {
                $parts[] = ' '; // 电话：…<br>手机：… are two lines
                continue;
            }
            $t = $c->text();
            if ($t === '') continue;
            // Blocks are apart; inline elements run on with the text around them.
            $glue = $c->tag === '#text' || isset(MK_INLINE[$c->tag]) ? '' : ' ';
            $parts[] = $glue . $t . $glue;
        }
        return $this->text = trim(preg_replace('/ {2,}/', ' ', implode('', $parts)) ?? '');
    }

    /** @return Generator<MkNode> its descendants in the order of the page */
    public function walk(): Generator
    {
        foreach ($this->children as $c) {
            yield $c;
            if ($c->children) yield from $c->walk();
        }
    }

    /** @return MkNode[] its descendant elements for which $test is true, in the order of the page */
    public function find(callable $test): array
    {
        $out = [];
        foreach ($this->walk() as $n) if ($n->isElement() && $test($n)) $out[] = $n;
        return $out;
    }

    /** @return MkNode[] its descendant elements named $tag */
    public function all(string ...$tags): array
    {
        return $this->find(fn (MkNode $n) => in_array($n->tag, $tags, true));
    }

    public function first(string $tag): ?MkNode
    {
        foreach ($this->walk() as $n) if ($n->tag === $tag) return $n;
        return null;
    }

    public function closest(string ...$tags): ?MkNode
    {
        for ($n = $this; $n !== null; $n = $n->parent) if (in_array($n->tag, $tags, true)) return $n;
        return null;
    }

    public function contains(MkNode $other): bool
    {
        return $other->start >= $this->start && $other->end <= $this->end && $other !== $this;
    }

    /** How deep it is: the root is 0. */
    public function depth(): int
    {
        $d = 0;
        for ($n = $this->parent; $n !== null; $n = $n->parent) $d++;
        return $d;
    }

    /** Its tag with its classes that do not mark a state, such as li.item. */
    public function shapeName(): string
    {
        if (!$this->isElement()) return $this->tag;
        $c = array_filter($this->classes(), fn ($x) => !mk_state_class($x) && !preg_match('/\d/', $x));
        sort($c);
        return $this->tag . ($c ? '.' . implode('.', $c) : '');
    }

    /** The tags and classes inside it, each with how often: what two items of a list share. */
    public function shapeBag(int $depth = 4): array
    {
        $bag = [];
        $go = function (MkNode $n, int $d, string $path) use (&$go, &$bag, $depth) {
            foreach ($n->children as $c) {
                if (!$c->isElement()) {
                    if ($c->tag === '#text' && trim($c->raw) !== '') $bag["$path/#t"] = ($bag["$path/#t"] ?? 0) + 1;
                    continue;
                }
                $p = $path . '/' . $c->shapeName();
                $bag[$p] = ($bag[$p] ?? 0) + 1;
                if ($d < $depth) $go($c, $d + 1, $p);
            }
        };
        $go($this, 1, '');
        return $bag;
    }
}

/** A class that marks the state of an item, such as the menu item of this page: active, on, cur, current … */
function mk_state_class(string $class): bool
{
    return (bool) preg_match('/^(active|on|cur|curr|current|hover|this|sel|selected|now|act|checked|focus|in|show|open|navon|aon|onn|is-active|is-current|nav-?active|menu-?active|item-?active|active-?item|current[-_]menu[-_]item|current[-_]page[-_]item|current[-_]menu[-_]ancestor|current[-_]menu[-_]parent)$/i', $class);
}

/** How alike two shape bags are, 0 to 1. */
function mk_alike(array $a, array $b): float
{
    if (!$a && !$b) return 1.0;
    $common = $all = 0;
    foreach ($a + $b as $k => $_) {
        $x = $a[$k] ?? 0;
        $y = $b[$k] ?? 0;
        $common += min($x, $y);
        $all += max($x, $y);
    }
    return $all ? $common / $all : 0.0;
}

final class MkDoc
{
    public MkNode $root;
    /** [start, end] of the text inside script and style elements, in order */
    public array $raw = [];
    /** @var MkNode[] */
    private array $stack = [];

    private function __construct(public readonly string $src) {}

    public static function parse(string $src): self
    {
        $d = new self($src);
        $d->root = new MkNode('#root');
        $d->root->end = $d->root->closeStart = strlen($src);
        $d->stack = [$d->root];
        $d->run();
        $d->stack = [];
        return $d;
    }

    /** <body>, else the whole page. */
    public function body(): MkNode
    {
        return $this->root->first('body') ?? $this->root;
    }

    public function head(): ?MkNode
    {
        foreach ($this->root->walk() as $n) {
            if ($n->tag === 'head') return $n;
            if ($n->tag === 'body') break;
        }
        return null;
    }

    /** Whether the page's text at $at is inside a script or a style. */
    public function inRaw(int $at): bool
    {
        $lo = 0;
        $hi = count($this->raw) - 1;
        while ($lo <= $hi) {
            $mid = ($lo + $hi) >> 1;
            [$a, $b] = $this->raw[$mid];
            if ($at < $a) $hi = $mid - 1;
            elseif ($at >= $b) $lo = $mid + 1;
            else return true;
        }
        return false;
    }

    /** The text of the page from $a to $b. */
    public function cut(int $a, int $b): string
    {
        return substr($this->src, $a, $b - $a);
    }

    public function outer(MkNode $n): string
    {
        return $this->cut($n->start, $n->end);
    }

    public function inner(MkNode $n): string
    {
        return $this->cut($n->openEnd, $n->closeStart);
    }

    private function run(): void
    {
        $s = $this->src;
        $n = strlen($s);
        $i = $text = 0;
        while (($lt = strpos($s, '<', $i)) !== false) {
            $c = $s[$lt + 1] ?? '';
            if ($c === '!' || $c === '?') {
                $this->addText($text, $lt);
                if (substr_compare($s, '<!--', $lt, 4) === 0) {
                    $e = strpos($s, '-->', $lt + 4);
                    $end = $e === false ? $n : $e + 3;
                    $tag = '#comment';
                } else {
                    $e = strpos($s, '>', $lt);
                    $end = $e === false ? $n : $e + 1;
                    $tag = strncasecmp(substr($s, $lt, 9), '<!doctype', 9) === 0 ? '#doctype' : '#comment';
                }
                $this->leaf($tag, $lt, $end);
                $i = $text = $end;
                continue;
            }
            if ($c === '/' && preg_match('/\G<\/([a-zA-Z][^\s\/>]*)[^>]*(?:>|\z)/', $s, $m, 0, $lt)) {
                $this->addText($text, $lt);
                $end = $lt + strlen($m[0]);
                $this->endTag(strtolower($m[1]), $lt, $end);
                $i = $text = $end;
                continue;
            }
            if (ctype_alpha($c)) {
                $this->addText($text, $lt);
                $i = $text = $this->startTag($lt);
                continue;
            }
            $i = $lt + 1; // a "<" that is text
        }
        $this->addText($text, $n);
        while (count($this->stack) > 1) $this->pop($n, $n);
    }

    private function top(): MkNode
    {
        return $this->stack[count($this->stack) - 1];
    }

    private function append(MkNode $node): void
    {
        $parent = $this->top();
        $node->parent = $parent;
        $node->i = count($parent->children);
        $parent->children[] = $node;
    }

    private function addText(int $a, int $b): void
    {
        if ($b <= $a) return;
        $t = new MkNode('#text');
        $t->start = $t->openEnd = $a;
        $t->end = $t->closeStart = $b;
        $t->raw = substr($this->src, $a, $b - $a);
        // Text in <head> that is not space: the body has begun (a page without <body>).
        if ($this->top()->tag === 'head' && trim($t->raw) !== '') $this->pop($a, $a);
        $this->append($t);
    }

    private function leaf(string $tag, int $a, int $b): void
    {
        $node = new MkNode($tag);
        $node->start = $node->openEnd = $a;
        $node->end = $node->closeStart = $b;
        $node->raw = substr($this->src, $a, $b - $a);
        $this->append($node);
    }

    private function pop(int $closeStart, int $end): void
    {
        $node = array_pop($this->stack);
        $node->closeStart = $closeStart;
        $node->end = $end;
    }

    /** Closes the open elements down to and with the one at $k of the stack. */
    private function popTo(int $k, int $at): void
    {
        while (count($this->stack) - 1 >= $k) $this->pop($at, $at);
    }

    /** The place in the stack of the nearest open $tags before an element of $stop, or -1. */
    private function openAt(array $tags, array $stop): int
    {
        for ($k = count($this->stack) - 1; $k > 0; $k--) {
            $t = $this->stack[$k]->tag;
            if (in_array($t, $tags, true)) return $k;
            if (isset($stop[$t])) return -1;
        }
        return -1;
    }

    private function inForeign(): bool
    {
        for ($k = count($this->stack) - 1; $k > 0; $k--) {
            $t = $this->stack[$k]->tag;
            if ($t === 'svg' || $t === 'math') return true;
            if ($t === 'foreignobject') return false;
        }
        return false;
    }

    /** Reads the start tag at $lt; returns where it ends (after the element's text, for script and style). */
    private function startTag(int $lt): int
    {
        $s = $this->src;
        $n = strlen($s);
        $len = strcspn($s, " \t\n\r\f/>", $lt + 1);
        $tag = strtolower(substr($s, $lt + 1, $len));
        $j = $lt + 1 + $len;
        $attrs = [];
        $selfClosing = false;
        while ($j < $n) {
            $j += strspn($s, " \t\n\r\f", $j);
            if ($j >= $n) break;
            $ch = $s[$j];
            if ($ch === '>') {
                $j++;
                break;
            }
            if ($ch === '/') {
                $j++;
                if (($s[$j] ?? '') === '>') {
                    $selfClosing = true;
                    $j++;
                    break;
                }
                continue;
            }
            $len = 1 + strcspn($s, " \t\n\r\f/>=", $j + 1); // a name may start with = or a quote
            $name = strtolower(substr($s, $j, $len));
            $j += $len;
            $k = $j + strspn($s, " \t\n\r\f", $j);
            if (($s[$k] ?? '') !== '=') {
                $attrs[$name] ??= ['', -1, -1];
                continue;
            }
            $k++;
            $k += strspn($s, " \t\n\r\f", $k);
            $q = $s[$k] ?? '';
            if ($q === '"' || $q === "'") {
                $e = strpos($s, $q, $k + 1);
                if ($e === false) $e = $n;
                [$vs, $ve, $j] = [$k + 1, $e, min($n, $e + 1)];
            } else {
                [$vs, $ve] = [$k, $k + strcspn($s, " \t\n\r\f>", $k)];
                $j = $ve;
            }
            $attrs[$name] ??= [mk_decode(substr($s, $vs, $ve - $vs)), $vs, $ve];
        }
        $end = min($j, $n);

        // A second <html> or <body> (a page pasted into a page), or <head> late: its attributes count for nothing.
        if (($tag === 'html' || $tag === 'body' || $tag === 'head') && $this->openAt([$tag, 'body'], []) !== -1) return $end;
        $foreign = $tag === 'svg' || $tag === 'math' || $this->inForeign();
        if (!$foreign) $this->implied($tag, $lt);
        $node = new MkNode($tag);
        $node->attrs = $attrs;
        $node->start = $lt;
        $node->openEnd = $end;
        $this->append($node);
        if (isset(MK_VOID[$tag]) || ($selfClosing && $foreign)) {
            $node->closeStart = $node->end = $end;
            return $end;
        }
        if (isset(MK_RAW[$tag]) && !$foreign) {
            $close = preg_match('/<\/' . $tag . '(?=[\s\/>]|\z)/i', $s, $m, PREG_OFFSET_CAPTURE, $end) ? $m[0][1] : $n;
            if ($close > $end) {
                $t = new MkNode('#text');
                $t->start = $t->openEnd = $end;
                $t->end = $t->closeStart = $close;
                $t->raw = substr($s, $end, $close - $end);
                $t->parent = $node;
                $node->children[] = $t;
                if ($tag === 'script' || $tag === 'style') $this->raw[] = [$end, $close];
            }
            $e = $close < $n ? strpos($s, '>', $close) : false;
            $node->closeStart = $close;
            $node->end = $e === false ? $n : $e + 1;
            return $node->end;
        }
        $this->stack[] = $node;
        return $end;
    }

    /** The end tags a start tag implies: <li> closes the open li, a block closes the open p, <td> the open cell … */
    private function implied(string $tag, int $at): void
    {
        $top = $this->top()->tag;
        if ($top === 'head' && !isset(MK_HEAD_TAGS[$tag])) $this->pop($at, $at);
        if ($tag === 'body') {
            $k = $this->openAt(['head'], []);
            if ($k !== -1) $this->popTo($k, $at);
        }
        if ($tag === 'li' || $tag === 'dd' || $tag === 'dt') {
            $same = $tag === 'li' ? ['li'] : ['dd', 'dt'];
            for ($k = count($this->stack) - 1; $k > 0; $k--) {
                $t = $this->stack[$k]->tag;
                if (in_array($t, $same, true)) {
                    $this->popTo($k, $at);
                    break;
                }
                if (isset(MK_SPECIAL[$t]) && !in_array($t, ['address', 'div', 'p'], true)) break;
            }
        }
        if (isset(MK_CLOSES_P[$tag])) {
            $k = $this->openAt(['p'], MK_SCOPE + ['button' => 1]);
            if ($k !== -1) $this->popTo($k, $at);
        }
        if (preg_match('/^h[1-6]$/', $tag) && preg_match('/^h[1-6]$/', $this->top()->tag)) $this->pop($at, $at);
        switch ($tag) {
            case 'a':
                $k = $this->openAt(['a'], MK_SCOPE);
                if ($k !== -1) $this->popTo($k, $at);
                break;
            case 'option':
                if ($this->top()->tag === 'option') $this->pop($at, $at);
                break;
            case 'optgroup':
                if ($this->top()->tag === 'option') $this->pop($at, $at);
                if ($this->top()->tag === 'optgroup') $this->pop($at, $at);
                break;
            case 'tr':
                $k = $this->openAt(['tr'], ['table' => 1, 'tbody' => 1, 'thead' => 1, 'tfoot' => 1]);
                if ($k !== -1) $this->popTo($k, $at);
                break;
            case 'td':
            case 'th':
                $k = $this->openAt(['td', 'th'], ['tr' => 1, 'table' => 1]);
                if ($k !== -1) $this->popTo($k, $at);
                break;
            case 'tbody':
            case 'thead':
            case 'tfoot':
                $k = $this->openAt(['tbody', 'thead', 'tfoot'], ['table' => 1]);
                if ($k !== -1) $this->popTo($k, $at);
                break;
            case 'button':
                $k = $this->openAt(['button'], MK_SCOPE);
                if ($k !== -1) $this->popTo($k, $at);
                break;
        }
    }

    private function endTag(string $tag, int $lt, int $end): void
    {
        $stop = match (true) {
            isset(MK_TABLE_TAGS[$tag]) => ['html' => 1, 'table' => 1, 'template' => 1],
            $tag === 'li' => MK_SCOPE + ['ol' => 1, 'ul' => 1],
            isset(MK_SPECIAL[$tag]) => MK_SCOPE,
            default => null, // an inline element: not past a block
        };
        for ($k = count($this->stack) - 1; $k > 0; $k--) {
            $t = $this->stack[$k]->tag;
            if ($t === $tag) {
                $this->popTo($k + 1, $lt);
                $this->pop($lt, $end);
                return;
            }
            if ($stop === null ? isset(MK_SPECIAL[$t]) : isset($stop[$t])) return; // an end tag that closes nothing
        }
    }
}

/**
 * The template of a page: its own text with parts replaced. put() replaces the text from $a to $b with a template text,
 * or with what a function returns, which may render() the parts inside that range with their own replacements (the
 * first item of a list, inside the list tag). A replacement inside another is only used by that one. Every text that
 * stays is made safe for the tag compiler: a { or [ that would start a tag is written so that it shows as itself.
 */
final class MkSplice
{
    /** @var array<int, array{int, int, int, string|Closure}> */
    private array $edits = [];
    private bool $sorted = true;

    public function __construct(public readonly MkDoc $doc) {}

    public function put(int $a, int $b, string|Closure $with): int
    {
        $id = count($this->edits);
        $this->edits[] = [$a, $b, $id, $with];
        $this->sorted = false;
        return $id;
    }

    /** Puts $before and $after around the text from $a to $b, with the replacements inside it. */
    public function wrap(int $a, int $b, string $before, string $after): void
    {
        $id = count($this->edits);
        $this->put($a, $b, fn (MkSplice $sp) => $before . $sp->render($a, $b, $id) . $after);
    }

    /** Whether a replacement by a text (not one that renders the parts inside it, as wrap()) overlaps $a…$b. */
    public function taken(int $a, int $b): bool
    {
        foreach ($this->edits as [$s, $t, , $with]) {
            if (is_string($with) && ($s === $t ? $s > $a && $s < $b : $s < $b && $t > $a)) return true;
        }
        return false;
    }

    /** The template text from $a to $b: the page's text with the replacements in it; $skip is the one rendering it. */
    public function render(int $a, int $b, int $skip = -1): string
    {
        if (!$this->sorted) {
            // By start; at the same place an insertion first, then the longer range.
            usort($this->edits, fn ($x, $y) => [$x[0], $x[1] > $x[0], $y[1], $x[2]] <=> [$y[0], $y[1] > $y[0], $x[1], $y[2]]);
            $this->sorted = true;
        }
        $out = '';
        $pos = $a;
        foreach ($this->edits as [$s, $t, $id, $with]) {
            if ($id === $skip || $s < $pos || $s < $a || $t > $b) continue; // itself, inside the one before, or outside

            $out .= $this->literal($pos, $s);
            $out .= is_string($with) ? $with : $with($this);
            $pos = $t;
        }
        return $out . $this->literal($pos, $b);
    }

    public function node(MkNode $n): string
    {
        return $this->render($n->start, $n->end);
    }

    public function inner(MkNode $n): string
    {
        return $this->render($n->openEnd, $n->closeStart);
    }

    /** The page's text from $a to $b as template text that shows as itself. */
    public function literal(int $a, int $b): string
    {
        $seg = substr($this->doc->src, $a, $b - $a);
        if ($b <= $a || strpbrk($seg, '{[') === false) return $seg;
        $out = '';
        $last = 0;
        $len = strlen($seg);
        for ($k = strcspn($seg, '{['); $k < $len; $k += 1 + strcspn($seg, '{[', $k + 1)) {
            if (!$this->opensTag($a + $k, $k === $len - 1)) continue;
            $out .= substr($seg, $last, $k - $last) . "{{ '" . $seg[$k] . "' }}";
            $last = $k + 1;
        }
        return $out . substr($seg, $last);
    }

    /** Whether the { or [ at $at of the page would start a tag for TagCompiler (or an error), as cms_tags() reads. */
    private function opensTag(int $at, bool $last): bool
    {
        $s = $this->doc->src;
        if ($s[$at] === '{') {
            if ($last) return true; // a tag follows it
            if (preg_match('/\G\{[{%#]/', $s, $m, 0, $at)) return true;
            if (preg_match('/\G\{([a-z][a-z0-9_]*):[A-Za-z]/', $s, $m, 0, $at) && in_array($m[1], CMS_PAGE_TAGS, true)) return true;
            if (!preg_match('/\G\{\/?\s*[A-Za-z]/', $s, $m, 0, $at)) return false;
            return !$this->doc->inRaw($at) || preg_match('/\G\{\/\s*[a-z]+\s*\}|\G\{\/?cms:/', $s, $m, 0, $at) === 1;
        }
        // [name] is a value inside a list, whatever its page meant by it
        if (preg_match('/\G\[[A-Za-z]\w*(?:\s*[\]|]|\s+(?:[a-z]\w*=|drophtml\b))/', $s, $m, 0, $at)) return !$this->doc->inRaw($at);
        if (!preg_match('/\G\[([A-Za-z]\w*):[A-Za-z]/', $s, $m, 0, $at)) return false;
        return !$this->doc->inRaw($at) || isset(CMS_LISTS[$m[1]]);
    }
}
