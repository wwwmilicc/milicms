<?php
// 自动生成模板 (doc/CMS建设方案.md §23): what the pages are, as columns and entries, and their parts as cms tags.
// columns() makes the menu the columns of the site (its submenus and the menus beside the text of inner pages their
// children) and finds what each page is: the page of a column with a list of entries, a single page, the page of an
// entry, a further page of a list. The conversions register replacements (MkSplice) on each page: the menu becomes
// {nav}, a list of entries {list}, the text of an entry {content:…}, the page bar {page:…}, the trail {position}.
declare(strict_types=1);

// What sites call their columns, and the address each gets when the file name of its page says nothing.
const MK_COLUMN_WORDS = [
    'about' => '关于|简介|介绍|概况|走进|认识|about', 'culture' => '文化|理念|culture', 'honor' => '荣誉|资质|证书|专利|honou?r|certificat|qualification',
    'history' => '历程|大事记|history|milestone', 'products' => '产品|商品|product', 'company-news' => '公司新闻|企业新闻|company news',
    'industry-news' => '行业|industry', 'news' => '新闻|资讯|动态|公告|通知|news|blog|article|press', 'cases' => '案例|业绩|项目|case|project|portfolio',
    'contact' => '联系|contact', 'message' => '留言|反馈|咨询|message|feedback|inquiry|enquiry', 'jobs' => '招聘|人才|招贤|job|career|recruit',
    'service' => '服务|售后|service', 'solutions' => '方案|solution', 'download' => '下载|download', 'video' => '视频|video',
    'support' => '支持|support', 'faq' => '问题|问答|faq|question', 'partners' => '合作|伙伴|客户|partner|client',
    'equipment' => '设备|实力|工厂|车间|equipment|factory', 'gallery' => '风采|相册|图库|图片|gallery|photo|album',
    'applications' => '应用|领域|application|industr', 'team' => '团队|team', 'technology' => '技术|工艺|研发|technolog|research',
    'brand' => '品牌|brand', 'advantage' => '优势|advantage', 'join' => '加盟|代理|招商|join|franchise|agent', 'sitemap' => '地图|sitemap',
];
// File names that say nothing about the column: list_2.html, show.html, index.html …
const MK_GENERIC_FILE = '/^(index|default|home|list|lists|show|shows|view|detail|details|content|contents|article|articles|page|pages|single|item|items|node|post|posts|category|categories|cat|cate|art|main|channel|column|lm|nr|sort|class|type|info|data|html?|[a-z])([-_]?[a-z]?\d+)*$/';
// Addresses a column cannot have: folders of the site, the search page, common language codes.
const MK_NOT_SLUGS = ['assets', 'images', 'files', 'media', 'search', 'admin', 'mili', 'okmi', 'html', 'template', 'upload', 'data', 'page',
    'en', 'zh', 'fr', 'es', 'de', 'ja', 'ko', 'ru', 'pt', 'it', 'ar', 'tw', 'cn', 'hk'];
// The words of a page bar.
const MK_BAR_FIRST = '/^(首页|第一页|首 页|first|«|<<|\|<)$/iu';
const MK_BAR_PREV = '/^(上一页|上页|前一页|上一頁|prev|previous|‹|<|←|«\s*prev)$/iu';
const MK_BAR_NEXT = '/^(下一页|下页|后一页|下一頁|next|›|>|→|next\s*»)$/iu';
const MK_BAR_LAST = '/^(尾页|末页|最后一页|尾 页|last|»|>>|>\|)$/iu';
// A date as pages write it: 2023-08-15, 2023/8/15, 2023.08.15, 2023年8月15日.
const MK_DATE = '/((?:19|20)\d{2})\s*([-\/.年])\s*(\d{1,2})\s*[-\/.月]\s*(\d{1,2})(\s*日)?/u';
// The months in English, for dates such as March 12, 2024 or 12 Mar 2024.
const MK_MONTHS = '(jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?|sep(?:t(?:ember)?)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?)';
// Who wrote an entry, in the line of its date: By Anna Berg, Author: Anna Berg, 作者：张三.
const MK_AUTHOR = '/(?<!\p{L})(?:(?:(?:written |posted )?by|author)(?:\s*[:：]\s*|\s+)|(?:作者|撰稿|发布人|发布者)\s*[:：]?\s*)(\p{L}[\p{L}\p{M}.\'’ -]{0,30}?)(?=\s*(?:$|[·|,，、\/()（）]|&middot;|&nbsp;|\s\s|来源|时间|日期|发布|浏览|点击|阅读))/iu';
// A line of a text that is a label and its value: 型号：HM-A60, Power: 9W.
const MK_SPEC = '/^([^\s：:]{1,12}|[A-Za-z][A-Za-z .\/]{0,20})\s*[：:]\s*(\S.{0,80})$/u';
// Keys of the fields made for such values, by their label.
const MK_SPEC_KEYS = ['型号' => 'model_no', '规格' => 'spec', '品牌' => 'brand', '功率' => 'power', '电压' => 'voltage', '材质' => 'material',
    '材料' => 'material', '尺寸' => 'size', '颜色' => 'color', '重量' => 'weight', '产地' => 'origin', '价格' => 'price', '光通量' => 'lumen',
    '色温' => 'cct', '显色指数' => 'cri', '寿命' => 'lifespan', '保修' => 'warranty', '包装' => 'package', '认证' => 'certificate',
    '用途' => 'usage', '型号规格' => 'spec', '产品型号' => 'model_no', '产品名称' => 'product_name', '编号' => 'code'];

/**
 * The first date in $s, in numbers (2023-08-15, 2023年8月15日) or in English (March 12, 2024; 12th Mar 2024): [value
 * (Y-m-d), the style that writes it again with date(), byte offset, byte length]; null when there is none.
 */
function mk_date(string $s): ?array
{
    $found = [];
    if (preg_match(MK_DATE, $s, $m, PREG_OFFSET_CAPTURE)) {
        [$y, $sep, $mo, $d] = [$m[1][0], $m[2][0], $m[3][0], $m[4][0]];
        if ((int) $mo >= 1 && (int) $mo <= 12 && (int) $d >= 1 && (int) $d <= 31) {
            // Two figures each (08-15, 12-15) unless written with one (8-15) or a Chinese date without a 0 (12月15日).
            $pad = $mo[0] === '0' || $d[0] === '0' || ($sep !== '年' && strlen($mo) === 2 && strlen($d) === 2);
            [$mf, $df] = $pad ? ['m', 'd'] : ['n', 'j'];
            // The spaces between the parts (2023 - 08 - 15) are not kept.
            $style = $sep === '年' ? "Y年{$mf}月{$df}" . (isset($m[5]) && $m[5][0] !== '' ? '日' : '') : "Y{$sep}{$mf}{$sep}{$df}";
            $found[] = [sprintf('%04d-%02d-%02d', $y, $mo, $d), $style, $m[0][1], strlen($m[0][0])];
        }
    }
    $mon = MK_MONTHS;
    // [month, text after it, day, suffix (12th), text after it, year] or the day first; the texts between are spaces, commas and dots.
    foreach (['md' => "/\b$mon(\.?\s+)(\d{1,2})(st|nd|rd|th)?(,?\s+)((?:19|20)\d{2})\b/i", 'dm' => "/\b(\d{1,2})(st|nd|rd|th)?(\s+)$mon(\.?,?\s+)((?:19|20)\d{2})\b/i"] as $order => $re) {
        if (!preg_match($re, $s, $m, PREG_OFFSET_CAPTURE)) continue;
        [$mo, $d, $suffix, $y] = $order === 'md' ? [$m[1][0], $m[3][0], $m[4][0], $m[6][0]] : [$m[4][0], $m[1][0], $m[2][0], $m[6][0]];
        if ((int) $d < 1 || (int) $d > 31) continue;
        $mf = in_array(strtolower($mo), ['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'], true) && strlen($mo) > 3 ? 'F' : 'M';
        $df = ($d[0] === '0' ? 'd' : 'j') . ($suffix !== '' ? 'S' : '');
        $style = $order === 'md' ? $mf . $m[2][0] . $df . $m[5][0] . 'Y' : $df . $m[3][0] . $mf . $m[5][0] . 'Y';
        $month = array_search(strtolower(substr($mo, 0, 3)), ['', 'jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'], true);
        $found[] = [sprintf('%04d-%02d-%02d', $y, $month, $d), $style, $m[0][1], strlen($m[0][0])];
    }
    usort($found, fn ($a, $b) => $a[2] <=> $b[2]);
    return $found[0] ?? null;
}

trait MkConvert
{
    /** rel of a page => the column it is the page of */
    public array $colOf = [];
    /** the entries of the starter, see entry() */
    public array $entries = [];
    /** what was turned into what on each page, for the report: rel => list of lines */
    public array $done = [];
    /** model key => [label => field key] of the values found as "label：value" lines */
    public array $specs = [];
    private array $used = [];

    // ---- the columns ---------------------------------------------------------------------------------------------

    private function columns(): void
    {
        foreach ($this->nav['items'] as $i => $it) {
            // The home page, and links out of the site (a shop, a chat) that are no column.
            if ($it['home'] || ($it['target'] === null && in_array($it['type'], ['external', 'special'], true) && !$it['subs'])) continue;
            $slug = $this->addColumn($it['name'], $it['target'], null, true);
            if ($it['intro'] !== '') $this->columns[$slug]['intro'] = $it['intro'];
            $this->nav['items'][$i]['slug'] = $slug;
            foreach ($it['subs'] as $j => $s) {
                if ($s['target'] === null && $s['type'] === 'external') continue;
                $this->nav['items'][$i]['subs'][$j]['slug'] = $this->addColumn($s['name'], $s['target'], $slug, true);
            }
        }
        // Each column's page tells what it is; the menu beside its text adds children, which are looked at in turn.
        for ($k = 0; $k < count($this->columns); $k++) $this->analyse(array_keys($this->columns)[$k]);

        // The pages that are still nothing: alike an entry's page or a further page of a list, or a page of its own.
        foreach ($this->pages as $rel => $p) {
            if ($p->kind !== 'other') continue;
            [$kind, $col] = $this->alike($p);
            if ($kind !== null) {
                $p->kind = $kind;
                $p->col = $col;
                $this->columns[$col][$kind === 'item' ? 'items' : 'more'][] = $rel;
                continue;
            }
            // A piece of a page (included by a script, a frame) is no page of its own.
            if (!$p->doc->root->first('body') && count($p->blocks) < 3 && mb_strlen($p->doc->body()->text()) < 50) {
                $this->note('note', "$rel 像是网页的一个片段，跳过了");
                continue;
            }
            $name = $this->pageName($p);
            $slug = $this->addColumn($name, $rel, null, false);
            $this->analyse($slug);
            $this->note('note', "$rel 不在导航里，做成了不显示在导航里的栏目「{$name}」" . ($p->headerCount <= 0 || $p->footerCount <= 0 ? '（它的页头页脚和别的网页不一样，模板是整个网页）' : ''));
        }
        foreach ($this->columns as $slug => $c) {
            if ($c['page'] !== null || $c['parent'] === null) continue;
            // A child without a page of its own looks like its parent.
            $parent = $this->columns[$c['parent']];
            $this->columns[$slug]['kind'] = $parent['kind'];
            $this->columns[$slug]['model'] = $parent['model'];
        }
        $this->takeProducts();
        $this->collectEntries();
    }

    /**
     * Every site has the column products (the CMS makes it), which an import must name: the list of products takes
     * its address, the one named like products first. A site without one gets it hidden (starter()).
     */
    private function takeProducts(): void
    {
        if (isset($this->columns['products'])) return;
        $best = null;
        foreach ($this->columns as $slug => $c) {
            if ($c['parent'] !== null || $c['model'] !== 'product' || $c['kind'] !== 'list') continue;
            if (preg_match('/' . MK_COLUMN_WORDS['products'] . '/iu', $c['name'])) {
                $best = $slug;
                break;
            }
            $best ??= $slug;
        }
        if ($best === null) return;
        $cols = [];
        foreach ($this->columns as $slug => $c) {
            if ($slug === $best) $c['slug'] = 'products';
            if ($c['parent'] === $best) $c['parent'] = 'products';
            $cols[$slug === $best ? 'products' : $slug] = $c;
        }
        $this->columns = $cols;
        foreach ($this->colOf as $rel => $slug) if ($slug === $best) $this->colOf[$rel] = 'products';
        foreach ($this->pages as $p) if ($p->col === $best) $p->col = 'products';
        foreach ($this->nav['items'] as $i => $it) if (($it['slug'] ?? null) === $best) $this->nav['items'][$i]['slug'] = 'products';
        unset($this->used[$best]);
        $this->used['products'] = 'products';
    }

    /** A column named $name with the page $target (when it is a page no other column has); returns its slug. */
    private function addColumn(string $name, ?string $target, ?string $parent, bool $inNav): string
    {
        $name = mk_clean($name);
        if ($name === '') $name = '栏目';
        if (mb_strlen($name) > 30) $name = mb_substr($name, 0, 30);
        $page = $target !== null && isset($this->pages[$target]) && !isset($this->colOf[$target]) && $target !== $this->home
            && !in_array($this->pages[$target]->kind, ['item', 'more'], true) ? $target : null;
        $slug = $this->newSlug($name, $page, $parent);
        $this->columns[$slug] = ['slug' => $slug, 'name' => $name, 'parent' => $parent, 'page' => $page, 'kind' => 'single', 'model' => 'page',
            'in_nav' => $inNav, 'intro' => '', 'cover' => null, 'children' => [], 'items' => [], 'more' => [], 'list' => null, 'side' => null, 'list_template' => '', 'item_template' => ''];
        if ($parent !== null) $this->columns[$parent]['children'][] = $slug;
        if ($page !== null) {
            $this->colOf[$page] = $slug;
            $this->pages[$page]->col = $slug;
            $this->pages[$page]->kind = 'single';
        }
        return $slug;
    }

    private function newSlug(string $name, ?string $page, ?string $parent): string
    {
        $tries = [];
        if ($page !== null) {
            $file = strtolower(pathinfo($page, PATHINFO_FILENAME));
            if (preg_match('/^(index|default)$/', $file) && str_contains($page, '/')) $file = strtolower(basename(dirname($page))); // news/index.html
            $s = trim(preg_replace('/[^a-z0-9]+/', '-', $file), '-');
            if (preg_match('/^[a-z][a-z0-9-]{1,40}$/', $s) && !preg_match(MK_GENERIC_FILE, $s)) $tries[] = $s;
        }
        if (!preg_match('/[^\x20-\x7e]/', $name)) {
            $s = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
            if (preg_match('/^[a-z][a-z0-9-]{1,40}$/', $s)) $tries[] = $s;
        }
        foreach (MK_COLUMN_WORDS as $slug => $re) {
            if (preg_match("/$re/iu", $name)) {
                $tries[] = $slug;
                break;
            }
        }
        foreach ($tries as $t) if ($this->freeSlug($t)) return $this->used[$t] = $t;
        $base = $parent ?? 'column';
        for ($n = $parent !== null ? count($this->columns[$parent]['children']) + 1 : 1; ; $n++) if ($this->freeSlug("$base-$n")) return $this->used["$base-$n"] = "$base-$n";
    }

    private function freeSlug(string $s): bool
    {
        return !isset($this->used[$s]) && !in_array($s, MK_NOT_SLUGS, true) && strlen($s) <= 60;
    }

    /** An address for an entry, not used by a column or another entry. */
    private function entrySlug(string $base): string
    {
        $base = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($base)), '-') ?: 'item';
        for ($n = 1; ; $n++) if ($this->freeSlug("$base-$n")) return $this->used["$base-$n"] = "$base-$n";
    }

    /** The name of a page from its title: what is before the site's name. */
    private function pageName(MkPage $p): string
    {
        $h1 = $p->doc->body()->first('h1');
        $parts = preg_split('/\s*[-_|–—·]\s*/u', $p->title) ?: [];
        $name = $parts[0] ?? '';
        if ($h1 && $h1->text() !== '' && mb_strlen($h1->text()) <= 30) $name = $h1->text();
        return $name !== '' ? $name : pathinfo($p->rel, PATHINFO_FILENAME);
    }

    /** What the page of column $slug is: a list of entries or a single page; its entries' pages, its further pages, the menu beside it. */
    private function analyse(string $slug): void
    {
        $c = $this->columns[$slug];
        if ($c['page'] === null) return;
        $p = $this->pages[$c['page']];
        $list = $this->mainList($p);
        $bar = $this->pagebar($p);
        $targets = $list ? $this->itemTargets($p, $list['items']) : [];
        $imgs = $list ? count(array_filter($list['items'], fn ($n) => $n->first('img') || preg_match('/url\(/i', $this->styleIn($n)))) : 0;
        $linked = $list ? count(array_filter($list['items'], fn ($n) => $n->tag === 'a' || $n->first('a'))) : 0;
        $isList = $list && (count($targets) >= 1 || $bar !== null || (count($list['items']) >= 3 && $imgs >= 3 && $linked === count($list['items'])));
        if ($isList) {
            $this->columns[$slug]['kind'] = 'list';
            // Cases by their name; else dated items are news, pictures with each make products; the rest are news too.
            $dated = count(array_filter($list['items'], fn ($n) => mk_date($n->text())));
            $this->columns[$slug]['model'] = preg_match('/^(cases?|portfolio)$/', $slug) || preg_match('/案例|\bcase(s| stud)|\bportfolio\b/iu', $c['name']) ? 'case'
                : ($dated * 2 < count($list['items']) && $imgs * 2 >= count($list['items']) ? 'product' : 'news');
            $this->columns[$slug]['list'] = $list;
            $p->kind = 'list';
            $p->main = $list['box'];
            foreach ($targets as $t) $this->claim($t, 'item', $slug);
            if ($bar !== null) {
                foreach ($bar->all('a') as $a) {
                    $l = $this->link($p, $a);
                    if ($l['t'] !== 'page' || $l['rel'] === $p->rel || isset($this->colOf[$l['rel']])) continue;
                    if ($this->claim($l['rel'], 'more', $slug)) {
                        $more = $this->pages[$l['rel']];
                        $ml = $this->mainList($more);
                        if ($ml) {
                            $more->main = $ml['box'];
                            foreach ($this->itemTargets($more, $ml['items']) as $t) $this->claim($t, 'item', $slug);
                        }
                    }
                }
            }
        } else {
            $p->kind = 'single';
        }
        $this->sideMenu($slug, $p, $list['box'] ?? null);
    }

    /** Makes the page $rel the $kind (item, more) of column $slug, unless it is something already. */
    private function claim(string $rel, string $kind, string $slug): bool
    {
        $p = $this->pages[$rel] ?? null;
        if ($p === null || $p->kind !== 'other' || isset($this->colOf[$rel]) || $rel === $this->home) return false;
        $p->kind = $kind;
        $p->col = $slug;
        $this->columns[$slug][$kind === 'item' ? 'items' : 'more'][] = $rel;
        return true;
    }

    /** The pages the items of a list link to that are no column's page: the pages of its entries. */
    private function itemTargets(MkPage $p, array $items): array
    {
        $out = [];
        foreach ($items as $it) {
            foreach ($it->tag === 'a' ? [$it] : $it->all('a') as $a) {
                $l = $this->link($p, $a);
                if ($l['t'] === 'page' && $l['rel'] !== $p->rel && $l['rel'] !== $this->home && !isset($this->colOf[$l['rel']])) {
                    $out[$l['rel']] = true;
                    break;
                }
            }
        }
        return array_keys($out);
    }

    private function styleIn(MkNode $n): string
    {
        $s = $n->attr('style') ?? '';
        foreach ($n->find(fn (MkNode $x) => isset($x->attrs['style'])) as $x) $s .= ' ' . $x->attr('style');
        return $s;
    }

    /** Whether $n is in the page's own part (between the shared header and footer), and not in the menu. */
    private function own(MkPage $p, MkNode $n): bool
    {
        [$a, $b] = $this->middle($p);
        return $n->start >= $a && $n->end <= $b && !($p->nav && ($p->nav->contains($n) || $n->contains($p->nav) || $n === $p->nav));
    }

    /** Whether the links of these items go to columns: a menu, not a list of entries. */
    private function menuLike(MkPage $p, array $items): bool
    {
        $cols = 0;
        $n = 0;
        foreach ($items as $it) {
            $a = $it->tag === 'a' ? $it : $it->first('a');
            if (!$a) continue;
            $n++;
            $l = $this->link($p, $a);
            $short = mb_strlen($a->text()) <= 16 && !$it->first('img');
            if (($l['t'] === 'page' && (isset($this->colOf[$l['rel']]) || $l['rel'] === $p->rel || $l['rel'] === $this->home)) && $short) $cols++;
            elseif (in_array($l['t'], ['hash', 'missing', 'empty', 'special'], true) && $short && !$it->first('img')) $cols++;
        }
        return $n > 0 && $cols * 2 > $n;
    }

    /** The list of entries of a page: the biggest repeated group in its own part that is no menu and no page bar. */
    public function mainList(MkPage $p): ?array
    {
        $best = null;
        $bestScore = 0;
        $bar = $this->pagebar($p);
        foreach ($this->groups($p->doc->body()) as $g) {
            $box = $g['box'];
            $items = $g['items'];
            if (!$this->own($p, $items[0]) || ($bar && ($bar === $box || $bar->contains($box) || $box->contains($bar) && count($items) < 3))) continue;
            if (in_array($items[0]->tag, ['option', 'br', 'img', 'source'], true)) continue;
            if ($this->menuLike($p, $items)) continue;
            $text = 0;
            $img = 0;
            foreach ($items as $it) {
                $text += min(200, mb_strlen($it->text()));
                if ($it->first('img') || $it->tag === 'img' || preg_match('/url\(/i', $this->styleIn($it))) $img++;
            }
            if ($text === 0 && $img === 0) continue;
            $links = count($this->itemTargets($p, $items));
            $score = count($items) * 2 + $img * 2 + $links * 4 + $text / 40;
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $g;
            }
        }
        if ($best === null) return null;
        // A list in a table: the rows; else the items as found.
        return $best;
    }

    /** The page bar of a page: an element of links whose words are numbers and 上一页, 下一页 … */
    private array $bars = [];

    public function pagebar(MkPage $p): ?MkNode
    {
        $cache = &$this->bars;
        $key = spl_object_id($p);
        if (array_key_exists($key, $cache)) return $cache[$key];
        $found = null;
        foreach ($p->doc->body()->find(fn (MkNode $n) => in_array($n->tag, ['div', 'ul', 'p', 'nav', 'span', 'td', 'section', 'ol'], true)) as $n) {
            if (!$this->own($p, $n)) continue;
            $words = 0;
            $nums = 0;
            $other = 0;
            foreach ($n->find(fn (MkNode $x) => in_array($x->tag, ['a', 'span', 'li', 'b', 'strong', 'em', 'font', 'em', 'i', 'select'], true) && !$x->find(fn (MkNode $y) => in_array($y->tag, ['a', 'span', 'li', 'b', 'strong'], true))) as $x) {
                $t = $x->text();
                if ($t === '') continue;
                if (preg_match('/^\d{1,4}$/', $t)) $nums++;
                elseif (preg_match(MK_BAR_FIRST, $t) || preg_match(MK_BAR_PREV, $t) || preg_match(MK_BAR_NEXT, $t) || preg_match(MK_BAR_LAST, $t)) $words++;
                elseif (!preg_match('/^(共|总|第|\d|当前|total|page|\.\.\.|…)/iu', $t)) $other++;
            }
            if ($words + $nums >= 3 && $words >= 1 && $other <= 2) {
                $found = $n; // the innermost: elements come in page order, an outer one first
            }
        }
        // The outermost element that is still only the bar: up while the parent holds nothing else.
        while ($found && $found->parent && count($found->parent->elements()) === 1 && mb_strlen($found->parent->text()) <= mb_strlen($found->text()) + 2 && !in_array($found->parent->tag, ['body', 'td'], true)) $found = $found->parent;
        return $cache[$key] = $found;
    }

    /** The menu beside the text of a column's page: its children, or those of its parent. */
    private function sideMenu(string $slug, MkPage $p, ?MkNode $list): void
    {
        $best = null;
        foreach ($this->groups($p->doc->body()) as $g) {
            $items = $g['items'];
            if (!$this->own($p, $items[0]) || ($list && ($list === $g['box'] || $list->contains($g['box']) || $g['box']->contains($list)))) continue;
            if ($this->pagebar($p) && ($this->pagebar($p)->contains($g['box']) || $this->pagebar($p) === $g['box'])) continue;
            if (!$this->menuLike($p, $items) || count($items) < 2) continue;
            if ($this->crumb($p) && ($this->crumb($p)->contains($g['box']) || $this->crumb($p) === $g['box'])) continue;
            $best ??= $g;
        }
        if ($best === null) return;
        $this->columns[$slug]['side'] = true;
        $c = $this->columns[$slug];
        $top = $c['parent'] ?? $slug;
        if ($this->columns[$top]['children']) return; // the children are known (from the menu): the side menu lists them
        foreach ($best['items'] as $it) {
            $a = $it->tag === 'a' ? $it : $it->first('a');
            $l = $this->link($p, $a);
            $target = $l['t'] === 'page' && $l['rel'] !== $p->rel ? $l['rel'] : null;
            if ($target !== null && isset($this->colOf[$target])) return; // a menu of other columns
            $this->addColumn($a->text(), $target, $top, false);
        }
    }

    /** A page linked from nowhere that is built like an entry's page or a further page of a list: [kind, column] or [null, null]. */
    private function alike(MkPage $p): array
    {
        $bag = $this->ownBag($p);
        $best = [null, null, 0.6];
        foreach ($this->pages as $q) {
            if (!in_array($q->kind, ['item', 'list', 'more'], true) || $q->col === null) continue;
            $sim = mk_alike($bag, $this->ownBag($q));
            if ($sim > $best[2]) $best = [$q->kind === 'item' ? 'item' : 'more', $q->col, $sim];
        }
        return [$best[0], $best[1]];
    }

    private function ownBag(MkPage $p): array
    {
        [$a, $b] = $this->middle($p);
        $bag = [];
        foreach ($p->blocks as $blk) {
            if ($blk->start < $a || $blk->end > $b) continue;
            foreach ($this->bag($blk) as $k => $v) $bag[$blk->shapeName() . $k] = ($bag[$blk->shapeName() . $k] ?? 0) + $v;
        }
        return $bag;
    }

    // ---- entries -------------------------------------------------------------------------------------------------

    /** The entries of the starter: the items of the lists of the columns' pages, with the text of their own pages. */
    private function collectEntries(): void
    {
        $taken = [];
        // An entry a column and one below it both list (产品 lists them all, 帐篷 its own) is the lower one's.
        $lowest = [];
        $depth = function (string $slug): int {
            for ($n = 0; ($slug = $this->columns[$slug]['parent']) !== null; $n++);
            return $n;
        };
        foreach ($this->columns as $slug => $c) {
            if ($c['kind'] !== 'list' || $c['page'] === null || !$c['list']) continue;
            foreach ($c['list']['items'] as $it) {
                $e = $this->itemValues($this->pages[$c['page']], $it);
                $key = mk_key($e['title']) . '|' . ($e['target'] ?? '');
                if (!isset($lowest[$key]) || $depth($slug) > $depth($lowest[$key])) $lowest[$key] = $slug;
            }
        }
        $below = function (string $low, string $slug): bool {
            while (($low = $this->columns[$low]['parent']) !== null) if ($low === $slug) return true;
            return false;
        };
        foreach ($this->columns as $slug => $c) {
            if ($c['kind'] === 'single') {
                $this->singleEntry($slug);
                continue;
            }
            if ($c['page'] === null) continue;
            $found = [];
            foreach ([$c['page'], ...$c['more']] as $rel) {
                $p = $this->pages[$rel];
                $list = $rel === $c['page'] ? $c['list'] : $this->mainList($p);
                if (!$list) continue;
                foreach ($list['items'] as $it) {
                    $e = $this->itemValues($p, $it);
                    if ($e['title'] === '') continue;
                    $key = mk_key($e['title']) . '|' . ($e['target'] ?? '');
                    if (isset($taken[$key])) continue;
                    $taken[$key] = true;
                    if (isset($lowest[$key]) && $below($lowest[$key], $slug)) $this->addEntry($lowest[$key], $e);
                    else $found[] = $e;
                }
            }
            // A child without a page of its own gets the entries with its name in their titles (LED球泡灯 A60); when
            // none has, each child a part of them, in order. A child with a page has its own list's.
            $kids = array_values(array_filter($c['children'], fn ($k) => $this->columns[$k]['page'] === null));
            $named = [];
            foreach ($found as $i => $e) {
                foreach ($kids as $k) if (mk_key($this->columns[$k]['name']) !== '' && str_contains(mk_key($e['title']), mk_key($this->columns[$k]['name']))) $named[$i] ??= $k;
            }
            $n = count($found);
            foreach ($found as $i => $e) {
                $col = $named[$i] ?? ($kids && !$named && count($kids) === count($c['children']) ? $kids[min(count($kids) - 1, intdiv($i * count($kids), max(1, $n)))] : $slug);
                $this->addEntry($col, $e);
            }
        }
        // The pages of entries no list links to by their title get an entry of their own.
        foreach ($this->pages as $rel => $p) {
            if ($p->kind !== 'item' || $p->record) continue;
            $owner = null;
            foreach ($this->entries as $k => $e) {
                if (($e['target'] ?? null) === $rel && empty($e['body'])) {
                    $owner = $k;
                    break;
                }
            }
            $d = $this->detailValues($p);
            if ($owner === null) {
                $owner = $this->addEntry($p->col, ['title' => $d['title'], 'target' => $rel, 'date' => $d['date'], 'summary' => '', 'cover' => null]);
            }
            $this->attach($owner, $p, $d);
        }
    }

    private function addEntry(string $col, array $e): int
    {
        $this->entries[] = ['column' => $col, 'slug' => $this->entrySlug($col), 'title' => $e['title'], 'date' => $e['date'] ?? '',
            'summary' => $e['summary'] ?? '', 'body' => '', 'images' => array_values(array_filter([$e['cover'] ?? null])), 'specs' => [], 'author' => '', 'target' => $e['target'] ?? null];
        return count($this->entries) - 1;
    }

    /** The text of an entry's page given to the entry: its body, its pictures, its "label：value" lines. */
    private function attach(int $k, MkPage $p, array $d): void
    {
        $e = &$this->entries[$k];
        $e['body'] = $d['body'];
        if ($e['date'] === '') $e['date'] = $d['date'];
        foreach ($d['images'] as $img) if (!in_array($img, $e['images'], true)) $e['images'][] = $img;
        $e['specs'] = $d['specs'];
        $e['author'] = $d['author']['value'] ?? '';
        if ($e['summary'] === '' && $d['body'] !== '') $e['summary'] = mb_substr(mk_clean(strip_tags($d['body'])), 0, 120);
        $p->record = ['entry' => $k];
    }

    /** The entry of a single page: the column's name and the text of the page. */
    private function singleEntry(string $slug): void
    {
        $c = $this->columns[$slug];
        $e = ['column' => $slug, 'slug' => '', 'title' => $c['name'], 'date' => '', 'summary' => '', 'body' => '', 'images' => [], 'specs' => [], 'target' => $c['page'], 'single' => true];
        if ($c['page'] === null && $c['parent'] !== null) {
            // A page of a side menu that links to its parent's page (公司简介, 企业文化 → about.html): the parent's text to begin with.
            foreach ($this->entries as $pe) {
                if ($pe['column'] === $c['parent'] && !empty($pe['single'])) {
                    $e = ['column' => $slug, 'title' => $c['name'], 'target' => null] + $pe;
                    break;
                }
            }
        }
        if ($c['page'] !== null) {
            $p = $this->pages[$c['page']];
            $body = $this->bodyBlock($p);
            if ($body) {
                $p->main = $body;
                $e['body'] = $this->richText($p, $body);
                $e['images'] = $this->images($p, $body);
            }
            $p->record = ['entry' => count($this->entries)];
        }
        $this->entries[] = $e;
    }

    // ---- what an item of a list shows ---------------------------------------------------------------------------

    /**
     * The values of an item of a list: title, date, summary, cover (an asset path), target (the page it links to) and
     * where each one is in the item, to put tags there: [title node or null, date [node, match], summary node, img].
     */
    public function itemValues(MkPage $p, MkNode $it): array
    {
        $links = $it->tag === 'a' ? [$it, ...$it->all('a')] : $it->all('a');
        $target = null;
        foreach ($links as $a) {
            $l = $this->link($p, $a);
            if ($l['t'] === 'page' && !isset($this->colOf[$l['rel']]) && $l['rel'] !== $this->home) {
                $target = $l['rel'];
                break;
            }
        }
        $date = $this->dateIn($it);
        $leaves = $this->leaves($it);
        // The title: a heading, an element called title or name, a link's text, else the shortest text; the alt of the picture.
        $title = null;
        foreach ($leaves as $n) {
            if ($date && $n === $date['node']) continue;
            if (preg_match('/^h[1-6]$/', $n->tag) || ($n->closest('h1', 'h2', 'h3', 'h4', 'h5', 'h6') && $it->contains($n->closest('h1', 'h2', 'h3', 'h4', 'h5', 'h6')))) {
                $title = $n;
                break;
            }
        }
        if ($title === null) {
            foreach ($leaves as $n) {
                if ($date && $n === $date['node']) continue;
                if (preg_match('/(^|[\s_-])(tit|title|name|bt|biaoti|tt|t)([\s_-]|$)/', $n->names()) && mb_strlen($n->text()) <= 80) {
                    $title = $n;
                    break;
                }
            }
        }
        if ($title === null) {
            foreach ($leaves as $n) {
                if ($date && $n === $date['node']) continue;
                if (($n->tag === 'a' || $n->closest('a')) && mb_strlen($n->text()) <= 80 && !preg_match('/^(more|查看|详情|了解|read|view|阅读|>>|»|\+)/iu', $n->text())) {
                    $title = $n;
                    break;
                }
            }
        }
        if ($title === null) {
            foreach ($leaves as $n) {
                if ($date && $n === $date['node']) continue;
                if (mb_strlen($n->text()) <= 60) {
                    $title = $n;
                    break;
                }
            }
        }
        $img = $it->tag === 'img' ? $it : $it->first('img');
        $text = $title ? $title->text() : '';
        $full = $text;
        // A cut title: the link's title attribute or the picture's alt has all of it.
        if (preg_match('/(\.{2,}|…)$/u', $text)) {
            foreach ([...$links, ...($img ? [$img] : [])] as $x) {
                foreach (['title', 'alt'] as $att) {
                    $v = mk_clean($x->attr($att) ?? '');
                    if (mb_strlen($v) > mb_strlen($text) - 3 && str_starts_with($v, rtrim($text, '.…'))) $full = $v;
                }
            }
        }
        if ($full === '' && $img) $full = mk_clean($img->attr('alt') ?? '');
        if ($full === '') foreach ($links as $a) if (($full = mk_clean($a->attr('title') ?? '')) !== '') break;
        // The summary: the longest other text.
        $summary = null;
        foreach ($leaves as $n) {
            if ($n === $title || ($date && $n === $date['node']) || mb_strlen($n->text()) < 12) continue;
            if ($title && ($n->contains($title) || $title->contains($n))) continue;
            if ($summary === null || mb_strlen($n->text()) > mb_strlen($summary->text())) $summary = $n;
        }
        $cover = null;
        if ($img) $cover = $this->assetOf($p, $img->attr('src') ?? '', $img);
        if ($cover === null && preg_match('/url\(\s*[\'"]?([^\'")]+)/i', $this->styleIn($it), $m)) $cover = $this->assetOf($p, $m[1], $it);
        return ['title' => $full, 'titleNode' => $title, 'date' => $date['value'] ?? '', 'dateAt' => $date, 'summary' => $summary ? $summary->text() : '',
            'summaryNode' => $summary, 'img' => $img, 'cover' => $cover, 'target' => $target];
    }

    /** The elements inside $n that hold text themselves (not only in elements inside them), in page order. */
    public function leaves(MkNode $n): array
    {
        $out = [];
        foreach ([$n, ...$n->find(fn () => true)] as $x) {
            if (!$x->isElement() || isset(MK_RAW[$x->tag]) && $x->tag !== 'title') continue;
            foreach ($x->children as $c) {
                if ($c->tag === '#text' && mk_clean($c->raw) !== '') {
                    $out[] = $x;
                    break;
                }
            }
        }
        return $out;
    }

    /** The first date inside $n: ['node' (the element whose own text has it), 'value' (Y-m-d), 'style', 'text' node, 'at' (offset of the date in it), 'len']. */
    public function dateIn(MkNode $n): ?array
    {
        foreach ($n->walk() as $t) {
            if ($t->tag !== '#text' || $t->parent === null || isset(MK_RAW[$t->parent->tag])) continue;
            if (!($m = mk_date($t->raw))) continue;
            return ['node' => $t->parent, 'text' => $t, 'value' => $m[0], 'style' => $m[1], 'at' => $m[2], 'len' => $m[3]];
        }
        // A date in two parts: the day in one element, the year and month in another (<span>15</span><p>2023-08</p>).
        foreach ($n->find(fn (MkNode $x) => true) as $box) {
            $parts = array_values(array_filter($box->elements(), fn ($c) => $c->text() !== ''));
            if (count($parts) < 2 || count($parts) > 3) continue;
            $day = $ym = null;
            foreach ($parts as $c) {
                if (preg_match('/^\d{1,2}$/', $c->text()) && !$c->elements()) $day = $c;
                elseif (preg_match('/^((?:19|20)\d{2})([-\/.])(\d{1,2})$/', $c->text(), $m2) && !$c->elements()) $ym = [$c, $m2];
            }
            if ($day && $ym && (int) $day->text() >= 1 && (int) $day->text() <= 31 && (int) $ym[1][3] >= 1 && (int) $ym[1][3] <= 12) {
                return ['node' => $box, 'value' => sprintf('%04d-%02d-%02d', $ym[1][1], $ym[1][3], $day->text()), 'split' => [$day, $ym[0], "Y{$ym[1][2]}" . (strlen($ym[1][3]) === 1 ? 'n' : 'm')],
                    'style' => strlen($day->text()) === 1 ? 'j' : 'd'];
            }
        }
        return null;
    }

    // ---- an entry's page ---------------------------------------------------------------------------------------

    /** What the page of an entry shows: title, date, body (rich text), images, specs, and the nodes of each. */
    public function detailValues(MkPage $p): array
    {
        $body = $this->bodyBlock($p);
        [$a, $b] = $this->middle($p);
        // The title: the heading that is the start of the page's title, else the first h1, else the biggest heading.
        $want = mk_key(preg_split('/\s*[-_|–—·]\s*/u', $p->title)[0] ?? '');
        $title = null;
        foreach ($p->doc->body()->find(fn (MkNode $n) => preg_match('/^h[1-6]$/', $n->tag) === 1) as $h) {
            if (!$this->own($p, $h) || ($body && $body->contains($h))) continue;
            if ($want !== '' && mk_key($h->text()) === $want) {
                $title = $h;
                break;
            }
            if ($title === null && $h->tag === 'h1') $title = $h;
        }
        if ($title === null) {
            foreach ($p->doc->body()->find(fn (MkNode $n) => preg_match('/^h[1-6]$/', $n->tag) === 1) as $h) {
                if ($this->own($p, $h) && !($body && $body->contains($h)) && $h->text() !== '' && !$this->sideOf($p, $h)) {
                    $title = $h;
                    break;
                }
            }
        }
        $text = $title ? $title->text() : ($want !== '' ? preg_split('/\s*[-_|–—·]\s*/u', $p->title)[0] : '');
        // The date near the title: in the elements after it, before the body.
        $date = null;
        if ($title) {
            $scope = $title->parent ?? $p->doc->body();
            for ($up = 0; $up < 3 && $date === null && $scope; $up++, $scope = $scope->parent) {
                foreach ($scope->elements() as $el) {
                    if ($el === $title || ($body && ($el === $body || $el->contains($body) || $body->contains($el))) || !$this->own($p, $el) || $this->sideOf($p, $el)) continue;
                    if ($el->start < $title->start && $up === 0) continue;
                    $d = $this->dateIn($el);
                    if ($d) {
                        $date = $d;
                        break;
                    }
                }
            }
        }
        $specs = $this->specLines($p, $title, $body);
        $images = [];
        $cover = $this->coverImage($p, $title, $body);
        if ($cover) {
            $src = $this->assetOf($p, $cover->attr('src') ?? '', $cover);
            if ($src) $images[] = $src;
        }
        if ($body) foreach ($this->images($p, $body) as $img) if (!in_array($img, $images, true)) $images[] = $img;
        // Who wrote it: in the line of the date.
        $author = null;
        if ($date) {
            $line = $date['node']->parent && mb_strlen($date['node']->parent->text()) <= 150 && $this->own($p, $date['node']->parent) ? $date['node']->parent : $date['node'];
            foreach ($this->textNodes($line) as $t) {
                if (preg_match(MK_AUTHOR, $t->raw, $m, PREG_OFFSET_CAPTURE)) {
                    $author = ['value' => mk_clean($m[1][0]), 'text' => $t, 'at' => $m[1][1], 'len' => strlen($m[1][0])];
                    break;
                }
            }
        }
        return ['title' => $text, 'titleNode' => $title, 'date' => $date['value'] ?? '', 'dateAt' => $date, 'body' => $body ? $this->richText($p, $body) : '',
            'bodyNode' => $body, 'images' => $images, 'cover' => $cover, 'specs' => array_column($specs, 1, 0), 'specRows' => $specs, 'author' => $author];
    }

    /** Whether $n is in the menu beside the text (the column's side menu, or a box of links). */
    private function sideOf(MkPage $p, MkNode $n): bool
    {
        for ($x = $n; $x !== null && $x->tag !== 'body'; $x = $x->parent) {
            if ($x->tag === 'aside') return true;
            $names = $x->names();
            if ($names === '' || preg_match('/content|main|right_con|rcon/', $names)) continue;
            if (preg_match('/(^|[\s_-])(side|sidebar|aside|lnav|subnav|sub-nav|leftnav|left_nav|leftmenu|left-menu|nyleft|n_left|ny_left)([\s_-]|$)/', $names)) return true;
            // left, right (and the floats fl, fr) say only where a column is: the side is the one with less text.
            if (in_array($x->tag, ['div', 'section', 'td'], true) && preg_match('/(^|[\s_-])(left|right|fl|fr)([\s_-]|$)/', $names) && $this->lesserColumn($x)) return true;
        }
        return false;
    }

    /** Whether an element beside $x holds much more running text than $x. */
    private function lesserColumn(MkNode $x): bool
    {
        if (!$x->parent) return false;
        $own = $this->textScore($x);
        foreach ($x->parent->elements() as $s) if ($s !== $x && ($t = $this->textScore($s)) > 50 && $t > $own * 1.5) return true;
        return false;
    }

    /**
     * The block with the text of a page: the element that holds its paragraphs (running text of 25 characters or more,
     * weighed by length and commas as readers of articles do; half of each counts for the element above too), the
     * best less its share of link text. A page without such paragraphs (lines of contact details): weightiest().
     */
    public function bodyBlock(MkPage $p): ?MkNode
    {
        $ok = fn (?MkNode $n) => $n && $n->tag !== 'body' && $this->own($p, $n) && !$this->sideOf($p, $n) && !$n->first('form') && !$n->first('input') && !$n->first('textarea');
        $credit = $nodes = [];
        $add = function (?MkNode $n, float $w) use (&$credit, &$nodes, $ok) {
            if (!$ok($n)) return;
            $k = spl_object_id($n);
            $credit[$k] = ($credit[$k] ?? 0) + $w;
            $nodes[$k] = $n;
        };
        foreach ($p->doc->body()->find(fn (MkNode $n) => in_array($n->tag, ['p', 'pre', 'blockquote', 'div', 'section', 'article', 'td', 'dd'], true)) as $q) {
            $para = in_array($q->tag, ['p', 'pre', 'blockquote'], true);
            $text = $para ? $q->text() : $this->looseText($q);
            $len = mb_strlen($text);
            if ($len < 25 || $this->linkText($q) * 2 > $len) continue;
            $w = 1 + preg_match_all('/[，,。；;、]/u', $text) + min($len / 100, 3);
            $holder = $para ? $q->parent : $q;
            while ($holder && isset(MK_INLINE[$holder->tag])) $holder = $holder->parent;
            $add($holder, $w);
            $add($holder?->parent, $w / 2);
        }
        $best = null;
        $bestScore = 0;
        foreach ($credit as $k => $c) {
            $len = mb_strlen($nodes[$k]->text());
            $score = $c * (1 - ($len ? min(1, $this->linkText($nodes[$k]) / $len) : 0));
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $nodes[$k];
            }
        }
        return $best ?? $this->weightiest($p);
    }

    /** The text of an element that is not in an element of its own block: its text and its inline elements'. */
    private function looseText(MkNode $n): string
    {
        $t = '';
        foreach ($n->children as $c) {
            if ($c->tag === '#text') $t .= mk_decode($c->raw);
            elseif (isset(MK_INLINE[$c->tag])) $t .= ' ' . $c->text();
        }
        return mk_clean($t);
    }

    private function linkText(MkNode $n): int
    {
        $len = 0;
        foreach ($n->all('a') as $a) $len += mb_strlen($a->text());
        return $len;
    }

    /** The element of the page's own part whose text weighs most, then down while one element inside holds nearly all of it. */
    private function weightiest(MkPage $p): ?MkNode
    {
        $best = null;
        $bestScore = 0;
        $bar = $this->pagebar($p);
        foreach ($p->doc->body()->find(fn (MkNode $n) => in_array($n->tag, ['div', 'article', 'section', 'td', 'main', 'dd', 'li'], true)) as $n) {
            if (!$this->own($p, $n) || $this->sideOf($p, $n)) continue;
            if ($n->first('form') || $n->first('input') || $n->first('textarea')) continue; // a form is the template's, not text of the CMS
            if ($bar && ($n->contains($bar) && !$this->hasParagraphs($n))) continue;
            $score = $this->textScore($n);
            if ($score > $bestScore * 1.0001) {
                $bestScore = $score;
                $best = $n;
            }
        }
        if ($best === null || $bestScore < 20) return null;
        // Down while one element inside holds nearly all the text beside the side columns, and no text is loose.
        for ($go = true; $go;) {
            $go = false;
            if (mb_strlen($this->looseText($best)) > 20) break;
            foreach ($best->elements() as $c) {
                if (!in_array($c->tag, ['div', 'article', 'section', 'td', 'main', 'table', 'tbody', 'tr'], true) || $this->sideOf($p, $c)) continue;
                $rest = 0;
                foreach ($best->elements() as $o) if ($o !== $c && !$this->sideOf($p, $o)) $rest += $this->textScore($o);
                if ($this->textScore($c) >= ($this->textScore($c) + $rest) * 0.85) {
                    $best = $c;
                    $go = true;
                    break;
                }
            }
        }
        return $best;
    }

    private function hasParagraphs(MkNode $n): bool
    {
        return count($n->all('p')) >= 2;
    }

    /** How much running text an element holds: the text of its paragraphs and loose text, less the text of links and lists of links. */
    private array $scores = [];

    private function textScore(MkNode $n): float
    {
        return $this->scores[spl_object_id($n)] ??= $this->scoreText($n);
    }

    private function scoreText(MkNode $n): float
    {
        $text = mb_strlen($n->text());
        if ($text === 0) return 0;
        $links = 0;
        foreach ($n->all('a') as $a) $links += mb_strlen($a->text());
        $paras = 0;
        foreach ($n->find(fn (MkNode $x) => in_array($x->tag, ['p', 'br', 'img', 'table'], true)) as $x) $paras++;
        $headings = count($n->find(fn (MkNode $x) => preg_match('/^h[1-6]$/', $x->tag) === 1));
        return max(0, $text - $links * 1.5) * (1 + min($paras, 10) / 10) - $headings * 5;
    }

    /** "label：value" lines of an entry's page beside its title, not in its body: [[label, value, node], …]. */
    private function specLines(MkPage $p, ?MkNode $title, ?MkNode $body): array
    {
        if ($title === null) return [];
        $box = $title->parent;
        for ($up = 0; $up < 3 && $box; $up++, $box = $box->parent) {
            $rows = [];
            foreach ($box->find(fn (MkNode $n) => in_array($n->tag, ['p', 'li', 'dd', 'tr', 'div', 'span'], true) && !$n->find(fn (MkNode $x) => in_array($x->tag, ['p', 'li', 'dd', 'tr', 'div'], true))) as $n) {
                if (($body && ($body === $n || $body->contains($n))) || $this->sideOf($p, $n) || $n->first('a') || !$this->own($p, $n)) continue;
                if ($this->dateIn($n)) continue;
                if ($row = $this->specLine($n)) $rows[] = $row;
            }
            if (count($rows) >= 2) {
                // Rows that are next to each other: the same parent.
                $parent = $rows[0][2]->parent;
                return array_values(array_filter($rows, fn ($r) => $r[2]->parent === $parent));
            }
            // Lines of text in one element, a <br> between them: 材质：SUS304<br>规格：1.5mm
            foreach ([$box, ...$box->find(fn () => true)] as $n) {
                if (($body && ($body === $n || $body->contains($n))) || !$this->own($p, $n) || $this->sideOf($p, $n)) continue;
                $run = [];
                foreach ($n->children as $c) {
                    if ($c->tag === 'br' || $c->tag === '#text' && trim(mk_decode($c->raw)) === '') continue;
                    $row = $c->tag === '#text' && !mk_date($c->text()) ? $this->specLine($c) : null;
                    if ($row) {
                        $run[] = $row;
                        continue;
                    }
                    if (count($run) >= 2) return $run;
                    $run = [];
                }
                if (count($run) >= 2) return $run;
            }
        }
        return [];
    }

    /** [label, value, $n] when the text of $n is a line like 型号：A-100 or a row of two cells (<th>重量</th><td>2kg</td>), else null. */
    private function specLine(MkNode $n): ?array
    {
        if ($n->tag === 'tr') {
            $cells = array_values(array_filter($n->elements(), fn ($c) => $c->tag === 'th' || $c->tag === 'td'));
            if (count($cells) !== 2 || $cells[0]->elements() || $cells[1]->first('img')) return null;
            $label = rtrim($cells[0]->text(), ' :：');
            return $label !== '' && $cells[1]->text() !== '' && mb_strlen($label) <= 20 && mb_strlen($cells[1]->text()) <= 80 ? [$label, $cells[1]->text(), $n] : null;
        }
        return preg_match(MK_SPEC, $n->text(), $m) && !preg_match('/^(上一|下一|发布|来源|作者|时间|日期|浏览|点击|阅读|当前|位置|您的|http)/u', $m[1]) ? [$m[1], $m[2], $n] : null;
    }

    /** The main picture of an entry's page: in its own part before the body, near the title, not in a list or the side menu. */
    private function coverImage(MkPage $p, ?MkNode $title, ?MkNode $body): ?MkNode
    {
        if ($title === null) return null;
        $box = $title->parent;
        for ($up = 0; $up < 3 && $box; $up++, $box = $box->parent) {
            foreach ($box->all('img') as $img) {
                if (($body && $body->contains($img)) || $this->sideOf($p, $img) || !$this->own($p, $img)) continue;
                return $img;
            }
        }
        return null;
    }

    /** The asset paths of the pictures in $n. */
    private function images(MkPage $p, MkNode $n): array
    {
        $out = [];
        foreach ($n->all('img') as $img) {
            $a = $this->assetOf($p, $img->attr('src') ?? '', $img);
            if ($a !== null && preg_match('/\.(jpe?g|png|webp|gif)$/i', $a) && !in_array($a, $out, true)) $out[] = $a;
        }
        return $out;
    }

    /** The HTML of $n as rich text for the editor: headings as h3, links to pages of the site as their addresses. */
    private function richText(MkPage $p, MkNode $n): string
    {
        $sp = new MkSplice($p->doc);
        foreach ($n->find(fn () => true) as $x) {
            if (preg_match('/^h[1-6]$/', $x->tag) && $x->tag !== 'h3') {
                $sp->put($x->start, $x->openEnd, '<h3>');
                if ($x->closeStart < $x->end) $sp->put($x->closeStart, $x->end, '</h3>');
            }
            if ($x->tag === 'a' && isset($x->attrs['href']) && $x->attrs['href'][1] >= 0) {
                $l = $this->link($p, $x);
                $to = match ($l['t']) {
                    'page' => $this->routeOf($l['rel']),
                    'file' => $this->assetUrl($l['rel']) ?? '',
                    'external', 'special' => null,
                    default => '',
                };
                if ($to !== null) $sp->put($x->attrs['href'][1], $x->attrs['href'][2], htmlspecialchars($to));
            }
        }
        // The text as it is (no tags are made here: the editor's text is not a template).
        $html = $this->plain($sp, $n->openEnd, $n->closeStart);
        $html = function_exists('purify_details') ? purify_details($html) : strip_tags($html, '<p><br><strong><em><b><i><h3><ul><ol><li><a><table><thead><tbody><tr><th><td><pre><code>');
        return $html;
    }

    /** The text from $a to $b with the replacements of $sp, without making it safe for the tag compiler. */
    private function plain(MkSplice $sp, int $a, int $b): string
    {
        $out = $sp->render($a, $b);
        // render() writes a { or [ that would start a tag as {{ '{' }}: rich text is no template.
        return str_replace(["{{ '{' }}", "{{ '[' }}"], ['{', '['], $out);
    }

    /** The address of a page of the site on the new site (default language): its column's, or the home page. */
    public function routeOf(string $rel): string
    {
        $p = $this->pages[$rel] ?? null;
        if ($p === null || $rel === $this->home || $p->col === null) return '/';
        return $this->columnRoute($p->col);
    }

    public function columnRoute(string $slug): string
    {
        $route = '';
        for ($c = $slug; $c !== null; $c = $this->columns[$c]['parent']) $route = "$c/$route";
        return "/$route";
    }
}
