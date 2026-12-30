<?php
// cms tags: the short tags of the 开发手册 that a theme is written in, such as
// {list news num=5}<a href="[link]">[title]</a>{/list}, {if [i]=1}…{/if}, {set title={label:x}},
// {include header} and {page:title}; Twig may be written besides them. An element whose values are empty is left out
// (run()): <p>传真：{site:fax}</p> needs no {if}. cms_tags() turns them into Twig before Twig
// reads a template (TagLoader in render.php); their values come from cms_list(), cms_item(), cms_page(), cms_lazy() and
// the filter cms_fmt of the class Pages. Twig's own {{ }}, {% %} and {# #} pass unchanged, and every line stays on its
// line, so an error names the line the author wrote.
// A value in braces has a colon: {site:email} of the page. One in square brackets is of an item of a list: [title] of
// the innermost list around it, [nav:name] of the list it names (one further out, or the one a partial is put into).
// A tag without a colon is one of the words below; other braces and brackets stay text, but a slip of a tag word stops
// the build ({lsit} → {list}, [titel] → [title]). Inside <script> and <style> only the values with a colon are tags, so
// the braces and brackets of scripts and styles stay as they are.
// Every short form has a long one, which works as well: {list scode=news page=1}, [list:title], {if([list:i]==1)}.
declare(strict_types=1);

use Twig\Error\SyntaxError;

// The list tags {KIND …}…{/KIND} and the parameters each takes, besides start=, num=, sep= (what stands between two
// items) and as= (another name for its items), which every list takes.
const CMS_LISTS = [
    'nav' => ['parent'],
    'sort' => ['scode', 'parent'],
    'list' => ['scode', 'model', 'order', 'featured', 'page'],
    'content' => ['id', 'scode'],
    'pics' => ['id', 'field'],
    'field' => ['gid', 'type', 'filled'],
    'slide' => ['gid'],
    'link' => ['gid'],
    'lang' => [],
    'position' => ['home'],
    'form' => ['code', 'required'],
];
// The parameter that a name right after the tag is: {list news}, {nav [scode]}, {slide home}, {field specs}. In a value,
// {sort:link products} is scode= too.
const CMS_NAMED = ['nav' => 'parent', 'sort' => 'scode', 'list' => 'scode', 'content' => 'scode', 'pics' => 'field', 'field' => 'gid',
    'slide' => 'gid', 'link' => 'gid', 'form' => 'code'];
// Parameters that are on or off: written alone they are on, {list num=12 page} is {list num=12 page=1}.
const CMS_SWITCHES = ['page', 'featured', 'filled', 'required', 'drophtml'];
// The other tag words: {if …}…{elseif …}…{else}…{/if}, {set …}, {include …}, {first}…{/first} and {last}…{/last}
// (inside a list: what only its first or its last item shows), and {lazy} (when an image loads).
const CMS_WORDS = ['if', 'elseif', 'else', 'set', 'include', 'first', 'last', 'lazy'];
// Words in braces that are no tag but look like one: a value without its name ({page}) or a tag of another CMS
// ({breadcrumb}). Like a slip of a tag word they stop the build, with what to write instead.
const CMS_HINTS = [
    'site' => '要写成 {site:名字}', 'label' => '要写成 {label:名字}', 'visit' => '要写成 {visit:code}',
    'milicms' => '要写成 {milicms:version} 或 {milicms:changelog}',
    'page' => '要写成 {page:名字}，分页条是 {page:bar}', 'search' => '要写成 {search:link} 这样',
    'crumb' => '面包屑用 {page:position}', 'breadcrumb' => '面包屑用 {page:position}', 'breadcrumbs' => '面包屑用 {page:position}',
    'end' => '结束标签要写成 {/if}、{/list} 这样', 'endif' => '要写成 {/if}', 'for' => '一项一项地列出用 {list}',
    'pagebar' => '分页条用 {page:bar}', 'pagination' => '分页条用 {page:bar}', 'pager' => '分页条用 {page:bar}', 'pages' => '分页条用 {page:bar}',
];
// What {/…} closes besides the lists.
const CMS_BLOCKS = ['if', 'set', 'first', 'last'];
// The tags of the page being built: {site:KEY}, {label:KEY}, {sort:FIELD}, {content:FIELD}, {lang:FIELD}, {search:FIELD}
// (the search page: link, index, script), {visit:code} (访客统计), {milicms:version} and {milicms:changelog} (the program's
// version and 更新日志), and {page:NAME} for title, description and what {set} names.
const CMS_PAGE_TAGS = ['site', 'label', 'sort', 'content', 'lang', 'search', 'visit', 'milicms', 'page'];
// {page:NAME} of the page bar (分页条) of the list a column page splits into pages ({list num=10 page}): these names
// are the bar's, not variables. current: the number of this page; count: how many pages; rows: how many items in all;
// index, last, pre, next: the address of the first, last, previous and next page ('' when there is none); numbar: the
// links to the pages by number; bar: the whole bar ('' when there is one page). And position: the whole breadcrumb
// ({page:position sep=" / " home=首页}); schema: what the page is, for search engines (JSON-LD in the <head>).
const CMS_PAGING = ['current', 'count', 'rows', 'index', 'last', 'pre', 'next', 'numbar', 'bar', 'position', 'schema'];
// {page:NAME} that every page has without {set}: name is what the page is called (its entry, else its column, else the
// site); title and description, which search engines and share cards read, are made from the entry or the column.
// {set} gives a page others, and the SEO filled in for the column or the entry wins over both; keywords not filled in
// come from the columns above or the site, image is the whole address of the share image (Pages::cmsSeo()).
const CMS_SEO = ['name', 'title', 'description', 'keywords', 'image'];
// What changes how a value is shown: [date style=Y-m-d], [title len=20 more=…], {content:details drophtml}.
const CMS_FORMAT = ['style', 'len', 'more', 'drophtml'];
// What the items of each list have; every item also has i (1, 2, 3…) and n (0, 1, 2…). A content item has the fields
// of its model as well, which win over a built-in name they share.
const CMS_SECTION_FIELDS = ['id', 'scode', 'name', 'intro', 'link', 'cover', 'model', 'pcode', 'parentname', 'parentlink',
    'tcode', 'topname', 'toplink', 'rows', 'soncount', 'active'];
const CMS_ENTRY_FIELDS = ['id', 'title', 'link', 'slug', 'date', 'scode', 'sortname', 'sortlink', 'cover', 'piccount', 'summary', 'pinned', 'featured',
    'prelink', 'pretitle', 'nextlink', 'nexttitle'];
// The addresses of columns among them: in the href of an <a> they open as the column's 跳转链接 is set to (opens()).
const CMS_SECTION_LINKS = ['nav' => ['link', 'parentlink', 'toplink'], 'sort' => ['link', 'parentlink', 'toplink'], 'list' => ['link', 'sortlink'],
    'content' => ['link', 'sortlink'], 'position' => ['link']];
// What an <a> gets whose address opens a new page; noopener: that page does not get hold of this one.
const LINK_NEW = ' target="_blank" rel="noopener"';
const CMS_LANG_FIELDS = ['code', 'name', 'short', 'html_lang', 'hreflang', 'og_locale', 'link', 'url', 'home', 'active', 'default'];
const CMS_ITEM_FIELDS = [
    'nav' => CMS_SECTION_FIELDS,
    'sort' => CMS_SECTION_FIELDS,
    'list' => CMS_ENTRY_FIELDS,
    'content' => CMS_ENTRY_FIELDS,
    'pics' => ['src'],
    'field' => ['key', 'label', 'type', 'value'],
    'slide' => ['src', 'link', 'title', 'subtitle'],
    'link' => ['name', 'link', 'logo', 'external'],
    'lang' => CMS_LANG_FIELDS,
    'position' => ['name', 'link', 'active'],
    'form' => ['key', 'type', 'label', 'required', 'formname'],
];

/**
 * The template with its cms tags turned into Twig, line for line; a wrong tag throws a SyntaxError with its line.
 * $fields: the codes of the fields of the site's models, which [price] in a {list} may name besides CMS_ENTRY_FIELDS.
 */
function cms_tags(string $source, array $fields = []): string
{
    return TagCompiler::compile($source, $fields);
}

/** The codes of the fields of the models of load_site(), for cms_tags(). */
function cms_fields(array $models): array
{
    return array_values(array_unique(array_merge([], ...array_map(fn ($m) => array_map('strval', array_keys($m['fields'] ?? [])), array_values($models)))));
}

final class TagCompiler
{
    /** The tags open where the compiler is: [kind (a list tag, if, set, first or last), the name of its items, line]. */
    private array $open = [];
    /** script or style while the compiler is inside that element, where only the values are tags. */
    private ?string $raw = null;
    /** Where the start tag of that element ends: a value after it is in the element's code. */
    private int $rawFrom = 0;
    /** Where the HTML comment the compiler is in ends: a <script> in a comment is no script. */
    private int $commentEnd = -1;
    /** Where the start tag the compiler is in starts and ends (<img alt="…">): a value before the end is in an attribute. */
    private int $tagStart = -1;
    private int $tagEnd = -1;
    /** The Twig of the value the last token was; '' for a label or a value in a script's code; null for another tag. */
    private ?string $valueExpr = null;
    /** Each tag: [where it starts, where it ends, the list [title] in it would be of (an entry of $open) or null]. */
    private array $tokens = [];

    private function __construct(private readonly string $src, private readonly array $fields = []) {}

    public static function compile(string $src, array $fields = []): string
    {
        return (new self($src, $fields))->run();
    }

    /** The tags of a template as $tokens has them, for a program that writes them anew (tools/short-tags.php). */
    public static function tokens(string $src, array $fields = []): array
    {
        $c = new self($src, $fields);
        $c->run();
        return $c->tokens;
    }

    private function run(): string
    {
        $s = $this->src;
        $n = strlen($s);
        $out = '';
        $copies = []; // [where in $s, where in $out, length] of each piece of text copied as it is
        for ($i = 0, $line = 1, $at = 0; $i < $n;) {
            $j = $i + strcspn($s, '{[<', $i);
            $this->text($i, $j);
            $copies[] = [$i, strlen($out), $j - $i];
            $out .= substr($s, $i, $j - $i);
            if ($j >= $n) break;
            $this->closeVoid($j);
            $depth = count($this->open);
            $raw = $this->raw;
            $comment = $j <= $this->commentEnd;
            $list = $raw === null ? $this->innermost() : null;
            [$code, $end] = $this->token($j);
            if ($code === null) { // not a tag: the character as it is
                if ($s[$j] === '<') $this->markup($j, $raw, $comment);
                else $this->text($j, $j + 1);
                $copies[] = [$j, strlen($out), 1];
                $out .= $s[$j];
                $i = $j + 1;
                continue;
            }
            $this->tokens[] = [$j, $end, $list];
            $this->tagIn($code, $depth, $j);
            $line += substr_count($s, "\n", $at, $j - $at);
            $at = $j;
            // A tag over several lines leaves its line breaks inside the Twig it becomes.
            $missing = substr_count($s, "\n", $j, $end - $j) - substr_count($code, "\n");
            $out .= $missing > 0 ? substr($code, 0, -2) . str_repeat("\n", $missing) . substr($code, -2) : $code;
            $i = $end;
        }
        $this->closeVoid($n);
        if ($this->open) {
            [$kind, , $line] = end($this->open);
            throw new SyntaxError(self::opener($kind) . ' 没有对应的 ' . self::closer($kind) . ($kind === 'position' ? '；整条面包屑一个标签就是 {page:position}' : ''), $line);
        }
        // An element whose values are all empty is left out: <p>传真：{site:fax}</p> needs no {if({site:fax})}.
        $at = function (int $p) use ($copies): ?int { // where the character at $p of the source is in $out
            for ($lo = 0, $hi = count($copies) - 1; $lo <= $hi;) {
                $mid = ($lo + $hi) >> 1;
                [$from, $to, $len] = $copies[$mid];
                if ($p < $from) $hi = $mid - 1;
                elseif ($p >= $from + $len) $lo = $mid + 1;
                else return $to + $p - $from;
            }
            return null;
        };
        $put = [];
        foreach ($this->opens as [$p, $after, $twig]) if (($p = $at($p)) !== null) $put[] = [$p + $after, 0, $twig];
        foreach ($this->hide as [$start, $stop, $exprs]) {
            if (($a = $at($start)) === null || ($b = $at($stop - 1)) === null) continue;
            // Twig drops a newline right after {% endif %}: the line break after the element goes inside, so a shown
            // element keeps it and a left-out one leaves no empty line.
            $nl = $stop + (substr($this->src, $stop, 2) === "\r\n" ? 1 : 0);
            if (($this->src[$nl] ?? '') === "\n" && ($c = $at($nl)) !== null) $b = $c;
            $put[] = [$b + 1, 0, '{% endif %}'];
            $put[] = [$a, 1, '{% if cms_filled(' . implode(', ', $exprs) . ') %}'];
        }
        usort($put, fn ($x, $y) => [$y[0], $y[1]] <=> [$x[0], $x[1]]); // from the end; where one ends and the next starts, its end first
        foreach ($put as [$p, , $twig]) $out = substr_replace($out, $twig, $p, 0);
        return $out;
    }

    // ---- Elements left out when their values are empty ----
    // An element whose values are all empty is left out, with its text and its pictures: <p>传真：{site:fax}</p>,
    // <a href="https://beian.miit.gov.cn/">{site:icp}</a>, <img src="[list:cover]" alt="">, <ul>{link gid=x}…{/link}</ul>
    // (a list counts as its items). A value is {site:…}, [list:…] and the like; {label:…} is the theme's own text and
    // counts as text. The values in an element decide, those of its own attributes only when it has none inside:
    // <nav aria-label="{sort:name}"><ul>{sort}…{/sort}</ul></nav> goes without columns, <a href="{site:facebook}"><svg …></a>
    // without the address; a picture goes when its src is empty. An element of one line may have text and pictures of its own; one over several lines is only left
    // out when it holds nothing but tags and elements without text. An element with {if}, {set}, {include}, {first},
    // {last} or Twig of its own in it is the theme's to show (it may show something then), and so is a kind of KEEP.

    /** Elements kept although their values are empty: cells and rows of a table, what a form sends, what a page must have. */
    private const KEEP = ['td', 'th', 'tr', 'thead', 'tbody', 'tfoot', 'caption', 'colgroup', 'col', 'form', 'input', 'textarea', 'select',
        'option', 'optgroup', 'button', 'label', 'title', 'html', 'head', 'body', 'script', 'style', 'template', 'slot'];
    /** Elements without an end tag. */
    private const VOID = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'];
    /** What shows without text: an element of these kinds without values is a picture of its own in the element around it. */
    private const MEDIA = ['img', 'svg', 'video', 'audio', 'iframe', 'canvas', 'object', 'embed', 'picture', 'input', 'select', 'textarea',
        'button', 'script', 'style', 'hr', 'math'];

    /**
     * The elements open where the compiler is, the innermost last: name, start (of its <), end (just after the > of its
     * start tag), depth (how many tags were open at its start), the values (Twig) inside it, in its attributes and in its
     * src, whether it has text or pictures of its own (static), and whether the theme decides on it (theirs).
     */
    private array $html = [];
    /** The elements to leave out when their values are empty: [start, end (just after its >), values, depth]. */
    private array $hide = [];
    /** What opens() found: [where in the source, 1 when just after that character, Twig]. */
    private array $opens = [];
    /** Where the end tag, comment or <!DOCTYPE> the compiler is in ends. */
    private int $markupEnd = 0;

    /** The text from $i to $j as it is: outside tags it is text of the elements open at this depth. */
    private function text(int $i, int $j): void
    {
        $i = max($i, $this->tagEnd + 1, $this->markupEnd, $this->commentEnd < 0 ? 0 : $this->commentEnd + 3);
        if ($this->raw !== null || $i >= $j || trim(substr($this->src, $i, $j - $i)) === '') return;
        $this->mark('static', count($this->open));
    }

    /** Sets $flag on the elements open at $depth (or deeper with $deeper). */
    private function mark(string $flag, int $depth, bool $deeper = false): void
    {
        foreach ($this->html as $k => $e) if ($e['depth'] === $depth || $deeper && $e['depth'] > $depth) $this->html[$k][$flag] = true;
    }

    /** A < that token() found no tag in: the start or the end of an element, or other markup. */
    private function markup(int $j, ?string $raw, bool $comment): void
    {
        $s = $this->src;
        if ($comment) return;
        if ($raw === null && ctype_alpha($s[$j + 1] ?? '')) { // <name …>: token() found where it ends
            preg_match('/\G<([A-Za-z][A-Za-z0-9-]*)/', $s, $m, 0, $j);
            $name = strtolower($m[1]);
            $void = in_array($name, self::VOID, true) || ($s[$this->tagEnd - 1] ?? '') === '/'; // <path … /> of an svg too
            $this->html[] = ['name' => $name, 'start' => $j, 'end' => $this->tagEnd + 1, 'void' => $void,
                'depth' => count($this->open), 'values' => [], 'attr' => [], 'src' => [], 'static' => false, 'theirs' => false];
        } elseif ($this->raw === null && preg_match('~\G</([A-Za-z][A-Za-z0-9-]*)\s*>~', $s, $m, 0, $j)) { // also the end of a script or a style
            $this->markupEnd = $j + strlen($m[0]);
            $name = strtolower($m[1]);
            for ($k = count($this->html) - 1; $k >= 0 && $this->html[$k]['name'] !== $name; $k--);
            if ($k < 0) return; // an end tag of nothing open: text of a sort
            while (count($this->html) > $k + 1) $this->done(array_pop($this->html), null); // left open: <li> without </li>
            $this->done(array_pop($this->html), $j + strlen($m[0]));
        } elseif ($raw === null && preg_match('/\G<[!?]/', $s, $m, 0, $j)) {
            $this->markupEnd = ($e = strpos($s, '>', $j)) === false ? strlen($s) : $e + 1;
        } elseif ($raw === null) {
            $this->text($j, $j + 1); // a < that is text: 1 < 2
        }
    }

    /** Ends the void elements whose start tag ended before $j: <img …> is over at its >. */
    private function closeVoid(int $j): void
    {
        while (($e = end($this->html)) && $e['void'] && $e['end'] <= $j) $this->done(array_pop($this->html), $e['end']);
    }

    /** An element that ended at $end (just after its >), or was left open (null). */
    private function done(array $e, ?int $end): void
    {
        $exprs = $e['src'] ?: $e['values'] ?: $e['attr']; // a picture is there when its src is
        if (!$exprs && in_array($e['name'], self::MEDIA, true)) $this->mark('static', $e['depth']);
        if ($end === null || !$exprs || $e['theirs'] || in_array($e['name'], self::KEEP, true)) return;
        if ($e['static'] && substr_count($this->src, "\n", $e['start'], $end - $e['start'])) return; // over several lines, with text
        $exprs = array_values(array_unique($exprs));
        sort($exprs);
        // <li><a href="[nav:link]">[nav:name]</a></li>: the <a> goes with the <li>, it needs no test of its own
        // (at the same depth: in a list between them the same words are of another item, as in a menu of three levels)
        foreach ($this->hide as $k => [$start, , $x, $depth]) if ($start > $e['start'] && $x === $exprs && $depth === $e['depth']) unset($this->hide[$k]);
        $this->hide[] = [$e['start'], $end, $exprs, $e['depth']];
    }

    /** A tag at $j that became $code; $depth tags were open before it. */
    private function tagIn(string $code, int $depth, int $j): void
    {
        $now = count($this->open);
        if ($this->valueExpr !== null) { // a value: of the elements open at its depth, and of the src of the start tag it is in
            if ($this->valueExpr === '') return; // {label:…}: text
            foreach ($this->html as $k => $e) {
                if ($e['depth'] !== $now) continue;
                $this->html[$k][$j < $e['end'] ? 'attr' : 'values'][] = $this->valueExpr; // only the start tag of its own ends after $j
                if ($j < $e['end'] && preg_match('/\s(src|srcset)\s*=\s*(?:"[^"]*|\'[^\']*|[^\s"\'>]*)\z/i', substr($this->src, $e['start'], $j - $e['start']))) {
                    $this->html[$k]['src'][] = $this->valueExpr;
                }
            }
        } elseif ($code === '{{ cms_lazy() }}' || str_starts_with($code, '{#')) {
            return; // neither shows nor hides anything
        } elseif ($now > $depth && isset(CMS_LISTS[$this->open[$now - 1][0]])) { // a list in an element: its items
            foreach ($this->html as $k => $e) if ($e['depth'] === $depth) $this->html[$k][$j < $e['end'] ? 'attr' : 'values'][] = $this->open[$now - 1][4];
        } elseif ($now === $depth && preg_match('/^\{% else(if)? /', $code)) {
            $this->mark('theirs', $now - 1, true); // {else} of a list or an {if} in the element, or of one around it
        } else { // {if}, {first}, {/…}, {set}, {include}, Twig: in the elements open at its depth, or across them
            $this->mark('theirs', $depth, true);
        }
    }

    private static function opener(string $kind): string
    {
        return $kind === 'set' ? '{set 名字}' : '{' . $kind . '}';
    }

    private static function closer(string $kind): string
    {
        return '{/' . $kind . '}';
    }

    /** [Twig, end] of what starts at $j, or [null, null] when it is plain text. */
    private function token(int $j): array
    {
        $s = $this->src;
        $this->valueExpr = null;
        if ($s[$j] === '<') {
            if ($this->raw === null && $j > $this->commentEnd && ctype_alpha($s[$j + 1] ?? '')) [$this->tagStart, $this->tagEnd] = [$j, $this->startTagEnd($j)];
            // Only its own end tag ends a script or a style: '<style>' in a script is code.
            if (preg_match('~\G<(/?)(script|style)(?=[\s/>])~i', $s, $m, 0, $j)) {
                $tag = strtolower($m[2]);
                if ($m[1] === '' && $this->raw === null && $j > $this->commentEnd) [$this->raw, $this->rawFrom] = [$tag, (int) strpos($s, '>', $j)];
                elseif ($m[1] === '/' && $tag === $this->raw) $this->raw = null;
            } elseif ($this->raw === null && substr_compare($s, '<!--', $j, 4) === 0) {
                $this->commentEnd = ($e = strpos($s, '-->', $j + 4)) === false ? strlen($s) : $e;
            }
            return [null, null];
        }
        if (preg_match('/\G\{[{%#]/', $s, $m, 0, $j)) {
            $end = $this->twigEnd($j);
            return [substr($s, $j, $end - $j), $end];
        }
        $line = substr_count($s, "\n", 0, $j) + 1;
        if ($tag = $this->value($s, $j, $line, $this->raw === null || $j < $this->rawFrom)) { // in a script [i] is its own
            // In the code of a script or a style a value is escaped for that language: there HTML escaping does not
            // stop a quote, a backslash or a } from ending the string the value is in. The start tag stays HTML. In
            // a start tag (an attribute) rich text is only its text: its HTML there could end the attribute.
            $code = $this->raw !== null && $j > $this->rawFrom ? ($this->raw === 'script' ? "|e('js')" : "|e('css')") : ($j < $this->tagEnd ? $this->attrFilter($j, $tag[1]) : '');
            // what an element is left out by when it is empty (run()): not the code of a script, nor a label, its text
            $this->valueExpr = $code === "|e('js')" || $code === "|e('css')" || substr_compare($s, '{label:', $j, 7) === 0 ? '' : $tag[2];
            if ($tag[3] !== '' && $this->raw === null && $j < $this->tagEnd) $this->opens($j, $tag[1], $tag[3]);
            return ['{{ ' . $tag[0] . $code . ' }}', $tag[1]];
        }
        // the tags of before, {cms:list …}…{/cms:list}, scripts too
        if (preg_match('~\G\{(/?)cms:([a-z]*)~', $s, $m, 0, $j)) throw new SyntaxError("{{$m[1]}cms:{$m[2]}} 要改成 {{$m[1]}{$m[2]}}，标签前面不再写 cms:", $line);
        if ($this->raw !== null) {
            // {/if} in a script: the {if} around it has to stand outside
            if (preg_match('~\G\{/([a-z]+)\}~', $s, $m, 0, $j) && self::closes($m[1])) {
                throw new SyntaxError("<script> 和 <style> 里面只认 {site:…} 这样的值，{{$m[1]}}…{/{$m[1]}} 要写在它们外面", $line);
            }
            return [null, null];
        }
        if ($s[$j] === '[') {
            // [lsit:title]: a slip of the name of a list; [note:x] stays text
            if (preg_match('~\G\[([A-Za-z]\w*):[A-Za-z]~', $s, $m, 0, $j) && ($near = self::near($m[1], [...array_column($this->open, 1), ...array_keys(CMS_LISTS)]))) {
                throw new SyntaxError("没有 [{$m[1]}:…] 这个标签，是不是 [$near:…]？", $line);
            }
            return [null, null];
        }
        // {/list } or {/ list}: as text it would only be missed at its {list}, with an error that names no space
        if (preg_match('~\G\{/(\s*)([a-z]+)(\s*)\}~', $s, $m, 0, $j) && $m[1] . $m[3] !== '' && self::closes($m[2])) {
            throw new SyntaxError("要写成 {/{$m[2]}}，里面不要有空格", $line);
        }
        return preg_match('~\G\{(/?)([A-Za-z]+)~', $s, $m, 0, $j) ? $this->word($j, $m[1] === '/', $m[2], $line) : [null, null];
    }

    /** The tag of the word in braces at $j, such as {list …}, {/list}, {if(…)} or {set …}; another word is text. */
    private function word(int $j, bool $close, string $word, int $line): array
    {
        $s = $this->src;
        $k = $j + strlen($word) + ($close ? 2 : 1); // just after the word
        $after = $s[$k] ?? '';
        $spaced = trim($after, "} \t\r\n") === ''; // the tag ends, or its parameters follow
        $end = fn () => $this->bracketEnd($s, $j, $line);
        $inside = fn (int $end) => substr($s, $k, $end - $k - 1); // between the word and the }
        if ($after === ':') { // a name and a colon that is no value: {stie:email} is a slip of {site:email}
            if (!$close && ($word === 'if' || $word === 'elseif')) throw new SyntaxError("要写成 {{$word} 条件}，后面是空格，不是冒号", $line);
            if (!$close && ctype_alpha($s[$k + 1] ?? '') && ($near = self::near($word, CMS_PAGE_TAGS))) throw new SyntaxError("没有 {{$word}:…} 这个标签，是不是 {{$near}:…}？", $line);
            return [null, null];
        }
        if ($close) {
            if ($after !== '}') return [null, null];
            if (self::closes($word)) return [$this->close($word, $line), $k + 1];
            $near = self::near($word, [...array_keys(CMS_LISTS), ...CMS_BLOCKS]);
            throw new SyntaxError("没有 {/$word} 这个标签" . ($near ? "，是不是 {/$near}？" : ''), $line);
        }
        if ($word === 'else') {
            if ($after !== '}') throw new SyntaxError('要写成 {else} 或 {elseif 条件}', $line);
            if ((end($this->open)[0] ?? 'set') === 'set') throw new SyntaxError('{else} 要写在 {if} 或列表标签里面', $line);
            $top = array_key_last($this->open);
            if (isset(CMS_LISTS[$this->open[$top][0]])) $this->open[$top][3] = true; // after it the list has no item (value())
            return ['{% else %}', $k + 1];
        }
        if ($word === 'if' || $word === 'elseif') {
            $e = $end();
            $text = ltrim($inside($e));
            // {if [i]=1}; brackets around the whole of it may stand, {if([i]=1)}, and are part of it in {if ([i]=1) || [active]}
            $paren = str_starts_with($text, '(') ? $this->bracketEnd($text, 0, $line) : 0; // just after the ) of (condition)
            $rest = trim(substr($text, $paren));
            if (!$spaced && !str_contains('([{!', $after) || $paren && $rest !== '' && !preg_match('/^(?:[&|=!<>%*\/+~?-]|(?:and|or|in|is|not|starts|ends|matches)\b)/', $rest)) {
                throw new SyntaxError("要写成 {{$word} 条件}", $line);
            }
            $cond = $this->twig($paren && $rest === '' ? substr($text, 1, $paren - 2) : $text, $line, true);
            if ($cond === '') throw new SyntaxError("{{$word}} 里没有条件，要写成 {{$word} 条件}", $line);
            if ($word === 'elseif') {
                if ((end($this->open)[0] ?? '') !== 'if') throw new SyntaxError('{elseif …} 要写在 {if} 里面', $line);
                return ["{% elseif $cond %}", $e];
            }
            $this->open[] = ['if', '', $line];
            return ["{% if $cond %}", $e];
        }
        if ($word === 'set' && $spaced) {
            $e = $end();
            $text = $inside($e);
            if (preg_match('/^\s+([a-z][a-z0-9_]*)\s*$/', $text, $n)) { // {set name}…{/set}: what is between, as it shows
                if (in_array($n[1], CMS_PAGING, true)) throw new SyntaxError("{set {$n[1]}}：{page:{$n[1]}} 是分页条的标签，换个名字", $line);
                $this->open[] = ['set', '', $line];
                return ["{% set {$n[1]} %}", $e];
            }
            $sets = '';
            foreach ($this->params($text, $line) as $name => $raw) {
                if (in_array($name, CMS_PAGING, true)) throw new SyntaxError("{set $name=…}：{page:$name} 是分页条的标签，换个名字", $line);
                $sets .= "{% set $name = " . $this->expr($raw, $line) . ' %}';
            }
            if ($sets === '') throw new SyntaxError('要写成 {set 名字=值} 或 {set 名字}…{/set}', $line);
            return [$sets, $e];
        }
        if ($word === 'include' && $spaced) {
            $e = $end();
            $text = $inside($e);
            // {include custom-form code=x}: partials/custom-form.twig (or a path from the theme folder), which sees
            // {page:code}; {include file=…} is the long form
            $file = preg_match('~^\s+([\w.-]+(?:/[\w.-]+)*)(?=\s|$)~', $text, $f) ? $f[1] : null;
            $params = $this->params($file === null ? $text : substr($text, strlen($f[0])), $line);
            if ($file === null) {
                $file = trim($params['file'] ?? '', '\'"');
                unset($params['file']);
            }
            if (!str_contains($file, '/')) $file = "partials/$file";
            if (!preg_match('#^[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)*(\.[a-z]+)?$#', $file)) throw new SyntaxError('要写成 {include 名字}，名字是 partials 里的文件，后面可以再写 名字=值 传给它', $line);
            $with = array_map(fn ($name, $raw) => "$name: " . $this->expr($raw, $line), array_keys($params), $params);
            // Inside a list the piece reads its item by the name of its kind, also when as= names it otherwise:
            // [list:title] in the piece for {list as=item}. The innermost list of a kind wins.
            $kinds = [];
            foreach ($this->open as $o) if (isset(CMS_LISTS[$o[0]]) && empty($o[3])) $kinds[$o[0]] = $o[1];
            foreach ($kinds as $kind => $as) if ($kind !== $as) $with[] = "_cms_$kind: _cms_$as";
            return ['{% include ' . twig_str(str_contains(basename($file), '.') ? $file : "$file.twig") . ($with ? ' with {' . implode(', ', $with) . '}' : '') . ' %}', $e];
        }
        if (in_array($word, ['first', 'last', 'lazy'], true) && $after === '}') {
            if ($word === 'lazy') return ['{{ cms_lazy() }}', $k + 1];
            if (!array_filter($this->open, fn ($o) => isset(CMS_LISTS[$o[0]]))) throw new SyntaxError("{{$word}} 要写在列表标签里面", $line);
            $this->open[] = [$word, '', $line]; // of the innermost list
            return ["{% if loop.$word %}", $k + 1];
        }
        if (isset(CMS_LISTS[$word]) && $spaced) {
            $e = $end();
            return [$this->list($word, $inside($e), $line), $e];
        }
        if (in_array($word, [...array_keys(CMS_LISTS), ...CMS_WORDS], true)) return [null, null]; // {first-name}
        if ($word === 'end' && preg_match('~\G\s+([a-z]+)\s*\}~', $s, $m, 0, $k) && self::closes($m[1])) throw new SyntaxError("{end $m[1]} 要写成 {/$m[1]}", $line);
        // A slip of a tag word ({lsit}, {Lang}, {lsit news}, {elsif [i]=1}), a word of CMS_HINTS ({page}, {breadcrumb}),
        // or a word written as a list tag ({foo num=5}), is wrong; another word is text.
        $near = self::near($word, [...array_keys(CMS_LISTS), ...CMS_WORDS]);
        $hint = CMS_HINTS[strtolower($word)] ?? null;
        if (($near ?? $hint) !== null && ($after === '}' || $after === '(') || $near !== null && preg_match('~\G\s+[^\s}]~', $s, $m, 0, $k) || preg_match('~\G\s+[a-z]\w*=~', $s, $m, 0, $k)) {
            throw new SyntaxError("没有 {{$word}} 这个标签" . ($hint ? "，$hint" : ($near ? "，是不是 {{$near}}？" : '，列表标签有 ' . implode('、', array_keys(CMS_LISTS)))), $line);
        }
        return [null, null];
    }

    private static function closes(string $word): bool
    {
        return isset(CMS_LISTS[$word]) || in_array($word, CMS_BLOCKS, true);
    }

    /** The tag word that $word is a slip of: the same in capitals, one letter off, or its letters in another order. */
    public static function near(string $word, array $words): ?string
    {
        $word = strtolower($word);
        foreach ($words as $w) {
            if ($word === $w || strlen($w) >= 3 && (levenshtein($word, $w) === 1 || count_chars($word, 1) === count_chars($w, 1))) return $w;
        }
        return null;
    }

    /** {KIND params}: the start of a Twig for over cms_list(). */
    private function list(string $kind, string $params, int $line): string
    {
        $allowed = [...CMS_LISTS[$kind], 'start', 'num'];
        $p = $this->params($params, $line, array_intersect(CMS_SWITCHES, $allowed), CMS_NAMED[$kind] ?? null, [...$allowed, 'sep', 'as']);
        $as = trim($p['as'] ?? $kind, '\'"');
        // sep=" | ": what stands between two items, as it is written ({nav sep=" | "}<a …>[nav:name]</a>{/nav})
        $sep = isset($p['sep']) ? (preg_match('/^([\'"])(.*)\1$/s', $p['sep'], $q) ? $q[2] : $p['sep']) : '';
        if (strpbrk($sep, '{}') !== false) throw new SyntaxError("{{$kind} sep=…}：sep= 是两项之间的文字，里面不能有 { 和 }", $line);
        unset($p['as'], $p['sep']);
        if (!preg_match('/^[a-z][a-z0-9_]*$/', $as)) throw new SyntaxError("as={$as}：名字只能用小写字母、数字和下划线，以字母开头", $line);
        $map = [];
        foreach ($p as $name => $raw) {
            // grp= was {field}'s name for what {slide} and {link} call gid=
            if ($name === 'grp' && in_array('gid', $allowed, true)) throw new SyntaxError("{{$kind} grp={$raw}} 要改成 {{$kind} gid={$raw}}，分组统一写 gid=", $line);
            if (!in_array($name, $allowed, true)) throw new SyntaxError("{{$kind}} 没有参数 {$name}，可以用 " . implode('、', [...$allowed, 'sep', 'as']), $line);
            $map[] = "$name: " . $this->expr($raw, $line); // before the new items exist: parent=[nav:scode] is the item outside
        }
        // {sort scode= parent=}, {list scode= model=}: one of them would be left out
        if (isset($p['scode']) && ($other = isset($p['parent']) ? 'parent' : (isset($p['model']) ? 'model' : null))) {
            throw new SyntaxError("{{$kind}} 的 scode= 和 $other= 只能写一个", $line);
        }
        $list = "cms_list('$kind', {" . implode(', ', $map) . '})';
        $this->open[] = [$kind, $as, $line, false, $list]; // its items, for an element around it (tagIn())
        return "{% for _cms_$as in $list %}" . ($sep === '' ? '' : "{% if not loop.first %}$sep{% endif %}");
    }

    private function close(string $kind, int $line): string
    {
        [$open, , $at] = end($this->open) ?: throw new SyntaxError(self::closer($kind) . ' 前面没有 ' . self::opener($kind), $line);
        if ($open !== $kind) throw new SyntaxError(self::closer($kind) . " 关不上第 $at 行的 " . self::opener($open), $line);
        array_pop($this->open);
        return match ($kind) { 'set' => '{% endset %}', 'if', 'first', 'last' => '{% endif %}', default => '{% endfor %}' };
    }

    /**
     * A value tag at $k of $s: {site:KEY}, {label:KEY}, {sort:F}, {content:F}, {lang:F}, {page:NAME}, or [NAME:F] of a
     * list open here (or, in a file of its own, of a list tag's own name), or [F] of the innermost one ($short: may one
     * stand here). Returns [Twig expression, end, bare value, new], or null when the text at $k is not one. The bare value,
     * without formats and filters, tells whether it is filled; new, for the address of a column (CMS_SECTION_LINKS), is what
     * tells whether it opens a new page, else ''.
     */
    private function value(string $s, int $k, int $line, bool $short = true): ?array
    {
        if (preg_match('/\G([{\[])([a-z][a-z0-9_]*):(?=[A-Za-z])/', $s, $m, 0, $k)) [$all, $bracket, $name] = $m;
        elseif ($short && $s[$k] === '[' && ($name = $this->short($s, $k, $line)) !== null) $all = $bracket = '[';
        else return null;
        if ($bracket === '{') {
            if (!in_array($name, CMS_PAGE_TAGS, true)) return null;
            $call = fn (string $f, string $args) => match ($name) {
                'label' => 't(' . twig_str($f) . "$args)",
                // the page bar; what every page has, with what {set} gave; else a variable of the page, what {set} named
                'page' => match (true) {
                    in_array($f, CMS_PAGING, true) => "cms_paging('$f'$args)",
                    $f === 'title' => "cms_seo('title', title ?? null, name ?? null)", // {set name=…} makes a title as well
                    in_array($f, CMS_SEO, true) => "cms_seo('$f', $f ?? null)",
                    default => $f,
                },
                default => "cms_page('$name', " . twig_str($f) . "$args)",
            };
        } else {
            $kind = null;
            $else = false;
            foreach (array_reverse($this->open) as $o) {
                if (!isset(CMS_LISTS[$o[0]]) || $o[1] !== $name) continue;
                if (!empty($o[3])) { // after its {else}: the list had no item
                    $else = true;
                    continue;
                }
                [$kind, $var] = [$o[0], "_cms_$name"];
                break;
            }
            if ($kind === null) {
                if ($else) throw new SyntaxError("[$name:…] 不能写在列表的 {else} 后面：那里列表一项也没有", $line);
                if (!isset(CMS_LISTS[$name])) return null; // [note:…] that is no tag stays text
                [$kind, $var] = [$name, "_cms_$name ?? null"]; // a partial included inside {NAME}
            }
            $call = fn (string $f, string $args) => "cms_item('$kind', $var, " . twig_str($f) . "$args)";
        }
        $end = $this->bracketEnd($s, $k, $line);
        $body = substr($s, $k + strlen($all), $end - $k - strlen($all) - 1);
        if (!preg_match('/^([A-Za-z][A-Za-z0-9_-]*(?:\.[A-Za-z0-9_-]+)*)(.*)$/s', $body, $b)) throw new SyntaxError("看不懂标签 $bracket$name:$body", $line);
        if ($name === 'page' && !preg_match('/^[a-z][a-z0-9_]*$/', $b[1])) throw new SyntaxError("{page:{$b[1]}}：名字只能用小写字母、数字和下划线，以字母开头", $line);
        // The items of a list but list and content (which have the fields of their model) have fixed names: a slip
        // stops the build even while the list is empty.
        if ($bracket === '[' && !in_array($kind, ['list', 'content'], true) && !in_array($b[1], $fields = ['i', 'n', ...CMS_ITEM_FIELDS[$kind]], true)) {
            throw new SyntaxError("[$name:{$b[1]}]：没有 {$b[1]} 这一项，可以用 " . implode('、', $fields), $line);
        }
        // {label:download.[list:slug]}: a name that ends in a value, a label for each item of a list
        $key = null;
        if ($bracket . $name === '{label' && preg_match('/^\.[\[{]/', $b[2])) {
            $tag = $this->value($b[2], 1, $line) ?? throw new SyntaxError("{label:{$b[1]}.…}：点后面要写一个标签，例如 {label:{$b[1]}.[list:slug]}", $line);
            $key = '(' . twig_str("{$b[1]}.") . " ~ $tag[0])";
            $b[2] = substr($b[2], $tag[1]);
        }
        // name, then style= len= more= drophtml= default= (and lang=, scode= of {sort:…}, or a label's {name}s), then
        // |filters as in Twig
        $rest = $b[2];
        $pipe = $this->pipe($rest);
        $label = $bracket . $name === '{label';
        $sort = $bracket . $name === '{sort';
        $crumb = $bracket . $name === '{page' && $b[1] === 'position';
        $format = $vars = [];
        $args = $default = '';
        // {sort:link products}: of that column
        foreach ($this->params(substr($rest, 0, $pipe), $line, ['drophtml'], $sort ? 'scode' : null, [...CMS_FORMAT, 'default', 'lang', 'scode']) as $p => $raw) {
            $v = $this->expr($raw, $line);
            if (in_array($p, CMS_FORMAT, true)) $format[] = "$p: $v";
            elseif ($label && ($p === 'lang' || $p === 'default')) $args .= ", $p: $v"; // t(): in that language; default= also for a label that is not there
            elseif ($p === 'default') $default = "|default($v)"; // {site:hero default=/assets/img/hero.webp}: when empty
            elseif ($label) { // {label:category.inquire name=[sort:name]}: {name} in the text
                if ($near = self::near($p, [...CMS_FORMAT, 'default', 'lang'])) throw new SyntaxError("{label:{$b[1]}} 的参数 $p= 是不是 $near=？", $line);
                $vars[] = "$p: $v";
            }
            elseif ($p === 'lang' && $name !== 'page' || $p === 'scode' && $sort) $args .= ", $p: $v"; // [sort:name lang=default]: in that language; {sort:link products} is scode=
            elseif ($crumb && ($p === 'sep' || $p === 'home')) $args .= ", $p: $v"; // {page:position sep=" / " home=首页}
            else throw new SyntaxError("$bracket$name:{$b[1]}" . ($bracket === '[' ? ']' : '}') . " 没有参数 {$p}，可以用 " . implode('、', [...($crumb ? ['sep', 'home'] : []), ...CMS_FORMAT, 'default', ...($name === 'page' ? [] : ['lang']), ...($sort ? ['scode'] : [])]), $line);
        }
        $expr = $key === null ? $call($b[1], $args) : "t($key$args)";
        if ($vars) $expr = "fmt($expr, {" . implode(', ', $vars) . '})';
        $expr .= $default;
        // whether it is filled is of the value itself, before its filters: {site:phone|tel_link} is 'tel:' when empty
        $fill = $default !== '' ? "($expr)" : $expr;
        if ($format) $expr .= '|cms_fmt({' . implode(', ', $format) . '})';
        if ($pipe < strlen($rest)) $expr .= $this->twig(substr($rest, $pipe), $line); // |default({sort:name})
        $new = in_array($b[1], CMS_SECTION_LINKS[$bracket === '[' ? $kind : $name] ?? [], true) ? $call("$b[1]!", $args) : '';
        return [$default !== '' || $format || $pipe < strlen($rest) ? "($expr)" : $expr, $end, $fill, $new];
    }

    /** The innermost list that has an item here (not one after its {else}), as in $open; null outside lists. */
    private function innermost(): ?array
    {
        foreach (array_reverse($this->open) as $o) if (isset(CMS_LISTS[$o[0]]) && empty($o[3])) return $o;
        return null;
    }

    /** The first list tag whose items have $field: list for title, nav for active; null when none has. */
    private static function kindOf(string $field): ?string
    {
        foreach (['list' => CMS_ENTRY_FIELDS] + CMS_ITEM_FIELDS as $kind => $fields) if (in_array($field, ['i', 'n', ...$fields], true)) return $kind;
        return null;
    }

    /**
     * [title], [title len=20] or [title|upper] at $k of $s: the name of the items of the innermost list, when they have a
     * title. Another word stays text, as outside lists ([more], a[0]); a slip of a name of theirs stops the build, and so
     * does a name only the items of a list further out have, which is written with the name of that list.
     */
    private function short(string $s, int $k, int $line): ?string
    {
        if (!preg_match('/\G\[([A-Za-z][A-Za-z0-9_]*)(?=\s*[\]|]|\s+(?:[a-z][a-z0-9_]*=|drophtml\b))/', $s, $m, 0, $k)) return null;
        $names = fn (array $o) => ['i', 'n', ...CMS_ITEM_FIELDS[$o[0]], ...(in_array($o[0], ['list', 'content'], true) ? $this->fields : [])];
        $first = true;
        foreach (array_reverse($this->open) as $o) {
            if (!isset(CMS_LISTS[$o[0]])) continue;
            if (in_array($m[1], $names($o), true)) {
                if (!empty($o[3])) throw new SyntaxError("[{$m[1]}] 不能写在列表的 {else} 后面：那里列表一项也没有", $line);
                if ($first) return $o[1];
                throw new SyntaxError("[{$m[1]}]：最里面的列表没有 {$m[1]} 这一项，外面那层的要写成 [{$o[1]}:{$m[1]}]", $line);
            }
            if (empty($o[3])) $first = false;
        }
        if (strlen($m[1]) > 2 && ($o = $this->innermost()) && ($near = self::near($m[1], $names($o)))) throw new SyntaxError("没有 [{$m[1]}] 这个标签，是不是 [$near]？", $line);
        return null;
    }

    /** Where the first | outside quotes and tags is in $s, or its length. */
    private function pipe(string $s): int
    {
        for ($k = 0, $n = strlen($s); $k < $n; $k++) {
            $ch = $s[$k];
            if ($ch === '"' || $ch === "'") $k = $this->quoteEnd($s, $k);
            elseif ($ch === '{' || $ch === '[') $k = $this->bracketEnd($s, $k, 0) - 1;
            elseif ($ch === '|') return $k;
        }
        return strlen($s);
    }

    /**
     * name=value pairs; a value is 'quoted', "quoted", or runs to the next space, a tag in it counting as one piece. One
     * of $switches written alone is name=1; another word alone is the parameter $named ({list news}), if there is one.
     * $known: the names of the parameters, one of which alone lacks its value.
     */
    private function params(string $text, int $line, array $switches = [], ?string $named = null, array $known = []): array
    {
        $out = [];
        $alone = null;
        $n = strlen($text);
        for ($k = strspn($text, " \t\r\n"); $k < $n; $k += strspn($text, " \t\r\n", $k)) {
            $from = $k;
            $name = null;
            if (preg_match('/\G([a-z][a-z0-9_]*)=/', $text, $m, 0, $k)) {
                $name = $m[1];
                $k += strlen($m[0]);
            }
            $start = $k;
            if (in_array($text[$k] ?? '', ['"', "'"], true)) {
                $k = $this->quoteEnd($text, $k) + 1;
            } else {
                while ($k < $n && !ctype_space($text[$k])) $k = in_array($text[$k], ['{', '['], true) ? $this->bracketEnd($text, $k, $line) : $k + 1;
            }
            $value = substr($text, $start, $k - $start);
            if ($name === null) {
                if (in_array($value, $switches, true)) {
                    [$name, $value] = [$value, '1'];
                } elseif ($named === null || !preg_match('/^(?:[A-Za-z0-9_-]+(?:,[A-Za-z0-9_-]+)*$|[\'"{\[])/', $value)) {
                    throw new SyntaxError('看不懂「' . trim(substr($text, $from)) . '」：参数要写成 名字=值', $line);
                } elseif (in_array($value, $known, true)) {
                    throw new SyntaxError("「{$value}」后面要写 = 和它的值；$named 就叫 $value 时，写成 $named=$value", $line);
                } elseif ($near = self::near($value, $switches)) {
                    throw new SyntaxError("「{$value}」是不是 {$near}？$named 就叫 $value 时，写成 $named=$value", $line);
                } elseif ($alone !== null) {
                    throw new SyntaxError("「{$alone}」和「{$value}」：标签后面只能写一个名字" . (in_array($named, ['scode', 'parent'], true) ? '，几个栏目用逗号隔开，中间不要空格' : ''), $line);
                } else {
                    [$name, $alone] = [$named, $value];
                }
            }
            if (isset($out[$name])) throw new SyntaxError("参数 {$name} 写了两次", $line);
            $out[$name] = $value;
        }
        return $out;
    }

    /** A parameter's value as a Twig expression: its text, with the tags in it as their values. */
    private function expr(string $raw, int $line): string
    {
        $quote = strlen($raw) >= 2 && in_array($raw[0], ['"', "'"], true) && $raw[-1] === $raw[0] ? $raw[0] : '';
        if ($quote !== '') $raw = substr($raw, 1, -1);
        $parts = [];
        $text = '';
        for ($k = 0, $n = strlen($raw); $k < $n;) {
            if ($quote !== '' && $raw[$k] === '\\' && in_array($raw[$k + 1] ?? '', [$quote, '\\'], true)) { // 'It\'s' is It's
                $text .= $raw[$k + 1];
                $k += 2;
                continue;
            }
            $tag = in_array($raw[$k], ['{', '['], true) ? $this->value($raw, $k, $line) : null;
            if ($tag === null) {
                $text .= $raw[$k++];
                continue;
            }
            if ($text !== '') $parts[] = twig_str($text);
            $parts[] = $tag[0];
            $text = '';
            $k = $tag[1];
        }
        if ($text !== '' || !$parts) $parts[] = twig_str($text);
        return count($parts) === 1 ? $parts[0] : '(' . implode(' ~ ', $parts) . ')';
    }

    /**
     * Twig written with tags in it, the condition of {if …} or the |filters after a value: tags become their values
     * (in quotes too: '[list:author]' is the value), && || and ! become and, or and not, and in a condition ($cond) = is
     * ==; the rest is Twig as it is: == != < > <= >= % ( ), numbers and |filters.
     */
    private function twig(string $c, int $line, bool $cond = false): string
    {
        $out = '';
        $calls = []; // for each open bracket, whether it is of a function or a filter: date(format='Y') keeps its =
        for ($k = 0, $n = strlen($c); $k < $n;) {
            $ch = $c[$k];
            if ($ch === '"' || $ch === "'") {
                $q = $this->quoteEnd($c, $k);
                $out .= $this->expr(substr($c, $k, $q - $k + 1), $line);
                $k = $q + 1;
            } elseif (($ch === '{' || $ch === '[') && ($tag = $this->value($c, $k, $line, !preg_match('/[\w\])]\z/', $out)))) { // x[i] is Twig's
                $out .= $tag[0];
                $k = $tag[1];
            } elseif ($cond && $ch === '[' && !preg_match('/(?:[\w\])]|\bin\s*)\z/', $out) && preg_match('/\G\[([a-z]+)\s*[\]|]/', $c, $m, 0, $k) && ($kind = self::kindOf($m[1]))) {
                // {if [active]} where no list has one: in the page [active] is text, in a condition it can only be a slip
                throw new SyntaxError("[{$m[1]}] 要写在列表标签里面，例如 {{$kind}}…{/$kind}；partials 里的文件要写全：[$kind:{$m[1]}]", $line);
            } elseif ($cond && $ch === '=' && !end($calls)) {
                $len = strspn($c, '=>', $k); // =, == or =>
                $out .= $len === 1 && !str_contains('!<>', substr($out, -1) ?: ' ') ? '==' : substr($c, $k, $len);
                $k += $len;
            } elseif ($ch === '&' && ($c[$k + 1] ?? '') === '&' || $ch === '|' && ($c[$k + 1] ?? '') === '|' || $ch === '!' && ($c[$k + 1] ?? '') !== '=') {
                $word = ['&' => 'and', '|' => 'or', '!' => 'not'][$ch];
                $k += $ch === '!' ? 1 : 2;
                // spaced as Twig wants a word: a&&!b is a and not b
                $out .= (in_array(substr($out, -1), ['', ' ', '('], true) ? '' : ' ') . $word . (ctype_space($c[$k] ?? ' ') ? '' : ' ');
            } else {
                if ($ch === '(') $calls[] = preg_match('/\w\z/', $out) && !preg_match('/\b(?:and|or|not|in|is|with)\z/', $out);
                elseif ($ch === ')') array_pop($calls);
                $out .= $ch;
                $k++;
            }
        }
        return trim($out);
    }

    /** The end of the Twig {{ }}, {% %} or {# #} at $j; a {% verbatim %} runs to its {% endverbatim %}. */
    private function twigEnd(int $j): int
    {
        $s = $this->src;
        $n = strlen($s);
        $close = ['{{' => '}', '{%' => '%', '{#' => '#'][substr($s, $j, 2)];
        for ($k = $j + 2; $k < $n; $k++) {
            $ch = $s[$k];
            if ($close !== '#' && ($ch === '"' || $ch === "'")) {
                $k = $this->quoteEnd($s, $k);
            } elseif ($ch === $close && ($s[$k + 1] ?? '') === '}') {
                $end = $k + 2;
                if ($close === '%' && preg_match('/^\{%[-~]?\s*verbatim\s*[-~]?%\}$/', substr($s, $j, $end - $j))) {
                    return preg_match('/\{%[-~]?\s*endverbatim\s*[-~]?%\}/', $s, $m, PREG_OFFSET_CAPTURE, $end) ? $m[0][1] + strlen($m[0][0]) : $n;
                }
                return $end;
            }
        }
        return $n; // not closed: Twig says so
    }

    /** The attributes where a value at the start is a link that is followed (javascript: there runs). */
    private const URL_ATTRS = ['href', 'src', 'action', 'formaction', 'data', 'xlink:href'];

    /**
     * cms_attr for the value at $j (up to $end) in a start tag, with what its attribute needs (Pages::attr): 'url' at
     * the start of href, src… (before a : / ? or # of the template), 'js' in onclick and the like; outside quotes
     * (bare 1) a space would end the value, and one alone (bare 2) that is empty is "", so what follows is no value.
     */
    private function attrFilter(int $j, int $end): string
    {
        $s = $this->src;
        // the start tag up to the value, each tag in it one \x01: the quotes in a tag are not the attribute's
        $head = preg_replace(['/\{(?:[^{}]++|(?R))*\}/', '/\[[A-Za-z]\w*(?:[:|\s][^\[\]]*)?\]/'], "\x01", substr($s, $this->tagStart, $j - $this->tagStart));
        if (!preg_match('/([^\s"\'>\/=\x01]+)\s*=\s*("[^"]*|\'[^\']*|(?![\'"])[^\s>]*)\z/', $head, $m)) return "|cms_attr('', 1)"; // a name
        $quoted = $m[2] !== '' && ($m[2][0] === '"' || $m[2][0] === "'");
        $before = str_replace("\x01", '', $quoted ? substr($m[2], 1) : $m[2]);
        $name = strtolower($m[1]);
        $kind = in_array($name, self::URL_ATTRS, true) && !preg_match('~[:/?#]~', $before) ? 'url' : (preg_match('/^on[a-z]+\z/', $name) ? 'js' : '');
        $bare = $quoted ? 0 : ($m[2] === '' && preg_match('~\G(?:\s|/?>|\z)~', $s, $_, 0, $end) ? 2 : 1);
        return '|cms_attr' . ($bare ? "('$kind', $bare)" : ($kind === '' ? '' : "('$kind')"));
    }

    /**
     * The address of a column in the start tag the compiler is in, from $j to $end; $new tells whether it opens a new page
     * (value()). When it is where an <a> leads, LINK_NEW goes behind that href="…". An <a> with a target of its own opens
     * as the theme says; one with a rel keeps it (of two the browser takes the first).
     */
    private function opens(int $j, int $end, string $new): void
    {
        $s = $this->src;
        $tag = substr($s, $this->tagStart, $this->tagEnd - $this->tagStart);
        if (!preg_match('/^<(?:a|area)\s/i', $tag) || preg_match('/(?<![\w-])target\s*=/i', $tag)) return;
        if (!preg_match('/\shref\s*=\s*(["\']?)\z/i', substr($s, $this->tagStart, $j - $this->tagStart), $m)) return;
        $at = $m[1] === '' ? $end + strcspn($s, " \t\r\n\f>", $end) : strpos($s, $m[1], $end);
        if ($at === false || $at > $this->tagEnd) return;
        $rel = preg_match('/(?<![\w-])rel\s*=/i', $tag) === 1;
        // a value, not {% if %}: behind that Twig drops a line break, which may stand between two attributes
        $this->opens[] = [$at, $m[1] === '' ? 0 : 1, "{{ ($new ? " . twig_str($rel ? ' target="_blank"' : LINK_NEW) . " : '')|raw }}"];
    }

    /** Where the > of the start tag at $j is: quoted values and the braces of a tag ({if(a>b)}) are skipped. */
    private function startTagEnd(int $j): int
    {
        $s = $this->src;
        for ($k = $j + 1, $n = strlen($s); $k < $n; $k++) {
            $ch = $s[$k];
            if ($ch === '>') return $k;
            if ($ch === '"' || $ch === "'") {
                $k = $this->quoteEnd($s, $k);
            } elseif ($ch === '{') {
                try {
                    $k = $this->bracketEnd($s, $k, 0) - 1;
                } catch (SyntaxError) {} // a brace that is text
            }
        }
        return $n;
    }

    /** The closing quote of the string starting at $k (a backslash escapes), or the last character. */
    private function quoteEnd(string $s, int $k): int
    {
        for ($q = $k + 1, $n = strlen($s); $q < $n; $q++) {
            if ($s[$q] === '\\') $q++;
            elseif ($s[$q] === $s[$k]) return $q;
        }
        return strlen($s) - 1;
    }

    /** Just after the bracket that closes the one at $start: { } [ ] ( ) nest, quotes are skipped. */
    private function bracketEnd(string $s, int $start, int $line): int
    {
        $want = [];
        for ($k = $start, $n = strlen($s); $k < $n; $k++) {
            $ch = $s[$k];
            if ($ch === '"' || $ch === "'") {
                $k = $this->quoteEnd($s, $k);
            } elseif ($ch === '{' || $ch === '[' || $ch === '(') {
                $want[] = ['{' => '}', '[' => ']', '(' => ')'][$ch];
            } elseif ($ch === '}' || $ch === ']' || $ch === ')') {
                if (array_pop($want) !== $ch) break;
                if (!$want) return $k + 1;
            }
        }
        $start = mb_strcut($s, $start, 40, 'UTF-8');
        throw new SyntaxError("标签没有结束：$start" . (strlen($start) >= 38 ? '…' : ''), $line);
    }
}

/** A Twig string that holds $s. */
function twig_str(string $s): string
{
    return "'" . strtr($s, ['\\' => '\\\\', "'" => "\\'"]) . "'";
}
