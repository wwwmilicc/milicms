<?php
// 自动生成模板 (doc/CMS建设方案.md §23): the parts of the theme. convertAll() learns the site's own words (its name,
// phone, address, how its titles are written, the class that marks the menu item of the page), then turns what the
// pages share (the head, the header with the menu, the footer) into the partials header and footer, and each kind of
// page into a page template: the home page, the page of each column, the page of an entry. Each conversion registers
// replacements (MkSplice) on the page it reads; the rest of the page stays as its author wrote it. The order matters:
// first the structure (menus, lists, page bars, trails, the parts of an entry), then the site's words, then addresses;
// a later pass leaves alone what an earlier one replaced.
declare(strict_types=1);

// The labels of contact details as pages write them (全国服务热线：400-888-6688), and the setting each value goes to.
const MK_SITE_LABELS = [
    'company.phone' => '全国服务热线|全国统一服务热线|服务热线|咨询热线|销售热线|免费热线|热线电话|联系电话|客服电话|服务电话|热线|电话|座机|Tel|Telephone|Phone|Hotline',
    'company.mobile' => '手机号码|手机|移动电话|Mobile|Cell|Mob',
    'whatsapp' => 'WhatsApp',
    'company.fax' => '传真|Fax',
    'email' => '电子邮箱|电子邮件|邮箱|E-?mail',
    'company.address' => '公司地址|联系地址|工厂地址|总部地址|地址|Address|Add',
    'company.person' => '联系人|Contact person|Contacts',
    'company.qq' => 'QQ',
    'company.postcode' => '邮编|邮政编码|Post ?code|Zip ?code',
];
// The page templates of a model that does not use the generic ones: [of its sections, of its entries], as the themes of the system call them.
const MK_MODEL_TEMPLATES = ['product' => ['products', 'product'], 'news' => ['newslist', 'news'], 'case' => ['cases', 'case']];
// What a company calls itself at the end of its name.
const MK_COMPANY = '/[\p{Han}（）()]{2,30}?(?:股份有限公司|有限责任公司|有限公司|集团公司|集团|公司|研究院|研究所|事务所|工作室|制造厂|厂)/u';
const MK_COMPANY_EN = '/\b([A-Z][\w&.\'-]*(?:\s+[A-Z&][\w&.\'-]*){0,6}\s*(?:Co\.,?\s*Ltd\.?|Co\.|Ltd\.?|Limited|Inc\.?|LLC|GmbH|Corp\.?|Corporation|Company|Group))/u';
// The record number of a site in China: the province's short name, ICP备 or ICP证, the number (粤ICP备12345678号-1).
const MK_ICP = '/[京津冀晋蒙辽吉黑沪苏浙皖闽赣鲁豫鄂湘粤桂琼渝川蜀贵黔云滇藏陕秦甘陇青宁新]ICP[备证]\s*\d{4,}号(?:-\d+)?/u';
// Words that open the line of the entry before or after this one.
const MK_PREV = '/^(上一篇|上一条|上一个|上一則|上一则|前一篇|上篇|previous|prev)\s*[:：]?/iu';
const MK_NEXT = '/^(下一篇|下一条|下一个|下一則|下一则|后一篇|下篇|next)\s*[:：]?/iu';
// A subtitle in Latin letters beside a name (产品中心 PRODUCTS).
const MK_LATIN = '/^[A-Za-z][A-Za-z0-9 &\'.,\/-]{1,40}$/';
// The class or id of a slideshow, of its frame or of its slides (swiper-slide, carousel-item, banner, focus …).
const MK_SLIDES = '/swiper|carousel|slide|banner|owl-|slick|focus|lunbo|flexslider|bxslider/i';
// Attributes that hold the address of a file or a page.
const MK_URL_ATTRS = ['href', 'src', 'data-src', 'data-original', 'data-lazy', 'data-lazy-src', 'data-bg', 'data-background', 'data-image',
    'data-img', 'data-url', 'poster', 'background', 'lay-src', 'data-echo', 'data-thumb', 'data-normal', 'data-href'];

trait MkParts
{
    /** setting key => value found on the pages: company.name, company.phone, email, icp … */
    public array $site = [];
    /** partials/NAME.twig, NAME => text */
    public array $partials = [];
    /** pages/NAME.twig, NAME => text */
    public array $templates = [];
    /** slug => [list_template, item_template] chosen for each column */
    public array $colTemplates = [];
    /** label key => text, for lang/<language>.json */
    public array $labels = [];
    public ?MkPage $refHead = null;
    public ?MkPage $refFoot = null;
    /** how the titles of the pages are written: sep, site (the site's part), prefix (the site's part first), same (all as the home page's) */
    public array $titleForm = ['sep' => '', 'site' => '', 'prefix' => false, 'same' => false];
    /** whether the intros of the columns are their subtitles (产品中心 PRODUCTS), no descriptions */
    public bool $introSubtitle = false;
    /** the slideshows made into {slide}: group => list of [image (rel), link (['page', rel], ['url', url] or null), title, subtitle] */
    public array $slides = [];
    /** the class that marks the menu item of the page: [on the item or on its link ('item', 'a'), class] */
    private array $navState = ['', ''];
    private bool $homeState = false;
    private array $headCommon = [];
    private array $tailCommon = [];
    private array $crumbs = [];
    private array $details = [];

    // ---- learning -------------------------------------------------------------------------------------------------

    private function convertAll(): void
    {
        $this->learnSite();
        $this->learnTitles();
        $this->learnIntros();
        $this->learnNavState();
        $this->chooseRefs();
        // The pages that become templates: the home page, the page of each column, the first page of an entry of each.
        $reps = [];
        foreach ($this->pages as $rel => $p) {
            if ($p->kind === 'home') $reps[$rel] = 'home';
            elseif (in_array($p->kind, ['list', 'single'], true) && $p->col !== null && $this->columns[$p->col]['page'] === $rel) $reps[$rel] = "{$p->kind}-{$p->col}";
        }
        // The middle one: the first and the last entry often lack the link to the one before or after.
        foreach ($this->columns as $slug => $c) if ($c['items']) $reps[$c['items'][intdiv(count($c['items']) - 1, 2)]] ??= "item-$slug";
        foreach ($reps as $rel => $name) {
            $this->pages[$rel]->template = $name;
            $this->convertPage($this->pages[$rel]);
        }
        $this->makePartials();
        $this->assemble($reps);
    }

    /** The texts of a page that are a line each: elements with nothing but text and inline elements inside. */
    private function lines(MkPage $p): array
    {
        $out = [];
        foreach ($p->doc->body()->find(fn (MkNode $n) => !isset(MK_RAW[$n->tag]) || $n->tag === 'textarea') as $n) {
            if ($n->tag === 'textarea') continue;
            $block = false;
            foreach ($n->children as $c) if ($c->isElement() && !isset(MK_INLINE[$c->tag]) && $c->tag !== 'br' && $c->tag !== 'img') $block = true;
            if ($block) continue;
            // An inline element inside a line is part of that line.
            if (isset(MK_INLINE[$n->tag]) && $n->parent && !$this->hasBlockChild($n->parent)) continue;
            $t = $n->text();
            if ($t !== '' && mb_strlen($t) <= 300) $out[] = [$n, $t];
        }
        return $out;
    }

    private function hasBlockChild(MkNode $n): bool
    {
        foreach ($n->children as $c) if ($c->isElement() && !isset(MK_INLINE[$c->tag]) && $c->tag !== 'br' && $c->tag !== 'img') return true;
        return false;
    }

    /** The values of "label：value" in a text: [setting key => value]. */
    private function labelled(string $text): array
    {
        $all = [];
        foreach (MK_SITE_LABELS as $key => $labels) {
            if (preg_match_all('/(?<![\p{L}\p{N}])(?:' . $labels . ')\s*[:：]\s*/iu', $text, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[0] as [$s, $at]) $all[] = [$at, $at + strlen($s), $key];
            }
        }
        usort($all, fn ($x, $y) => $x[0] <=> $y[0]);
        $out = [];
        foreach ($all as $k => [$from, $to, $key]) {
            if ($k > 0 && $from < $all[$k - 1][1]) continue; // 服务热线 inside 全国服务热线
            $end = $all[$k + 1][0] ?? strlen($text);
            $v = trim(preg_replace('/[\s|｜,，;；\/]+$/u', '', substr($text, $to, $end - $to)) ?? '');
            $v = trim($v, " \u{00A0}");
            if ($v !== '' && !isset($out[$key]) && ($v = $this->siteValue($key, $v)) !== null) $out[$key] = $v;
        }
        return $out;
    }

    /** A value as the setting $key takes it, or null when it is not one. */
    private function siteValue(string $key, string $v): ?string
    {
        $v = mk_clean($v);
        return match ($key) {
            'company.phone', 'company.mobile', 'company.fax', 'whatsapp' => preg_match('/^\+?[\d\s()-]{5,30}$/', $v) && preg_match_all('/\d/', $v) >= 5 ? $v : null,
            'email' => filter_var($v, FILTER_VALIDATE_EMAIL) ? $v : null,
            'company.qq' => preg_match('/^[1-9]\d{4,11}$/', $v) ? $v : null,
            'company.postcode' => preg_match('/^\d{4,10}$/', $v) ? $v : null,
            'company.person' => mb_strlen($v) <= 20 ? $v : null,
            'company.address' => mb_strlen($v) >= 4 && mb_strlen($v) <= 100 ? $v : null,
            default => null,
        };
    }

    /** The site's name, contact details and record number, from what most pages say. */
    private function learnSite(): void
    {
        $votes = [];
        $vote = function (string $key, string $value, int $n = 1) use (&$votes) {
            $votes[$key][$value] = ($votes[$key][$value] ?? 0) + $n;
        };
        foreach ($this->pages as $p) {
            $seen = [];
            foreach ($this->lines($p) as [$n, $t]) {
                foreach ($this->labelled($t) as $k => $v) $seen["$k\x1F$v"] = true;
                if (preg_match(MK_ICP, $t, $m)) $seen["icp\x1F" . preg_replace('/\s+/', '', $m[0])] = true;
                $copy = preg_match('/copyright|©|版权所有|版权/iu', $t);
                if (preg_match_all(MK_COMPANY, $t, $m)) foreach ($m[0] as $c) $vote('company.name', $this->companyName($c), $copy ? 3 : 1);
                if ($copy && preg_match(MK_COMPANY_EN, $t, $m)) $vote('company.name', trim($m[1]), 3);
            }
            foreach ($p->doc->body()->all('a') as $a) {
                if (preg_match('/^mailto:\s*([^?]+)/i', trim($a->attr('href') ?? ''), $m) && filter_var(trim($m[1]), FILTER_VALIDATE_EMAIL)) $seen["email\x1F" . trim($m[1])] = true;
            }
            foreach (array_keys($seen) as $kv) {
                [$k, $v] = explode("\x1F", $kv, 2);
                $vote($k, $v);
            }
        }
        foreach ($votes as $key => $values) {
            arsort($values);
            $this->site[$key] = (string) array_key_first($values);
        }
        // The company's name: the one written most, merged with the longer ones that end alike (华美照明 in 深圳市华美照明科技有限公司).
        if (isset($votes['company.name'])) {
            $names = $votes['company.name'];
            arsort($names);
            $best = (string) array_key_first($names);
            foreach ($names as $n => $c) if (mb_strlen($n) > mb_strlen($best) && str_ends_with($n, $best) && $c * 3 >= $names[$best]) $best = $n;
            $this->site['company.name'] = $best;
        }
    }

    /** A company's name without what comes before it in a sentence (欢迎访问深圳市华美照明科技有限公司 → 深圳市华美照明科技有限公司). */
    private function companyName(string $s): string
    {
        $s = preg_replace('/^.*?(欢迎(?:访问|光临|来到)?|访问|关于|来到|是|为|由|与|和|及)(?=[\p{Han}]{4,})/u', '', $s) ?? $s;
        return trim($s, '（）() ');
    }

    /** How titles are written: "name-site" or "site-name", or all pages with the home page's title. */
    private function learnTitles(): void
    {
        $home = $this->pages[$this->home]->title;
        $same = $n = 0;
        $votes = [];
        foreach ($this->pages as $p) {
            if ($p->kind === 'home' || $p->title === '' || $p->col === null) continue;
            $n++;
            if ($p->title === $home) {
                $same++;
                continue;
            }
            $name = $p->kind === 'item' ? $this->detail($p)['title'] : $this->columns[$p->col]['name'];
            $t = $p->title;
            if ($name === '' || $t === $name) continue;
            if (str_starts_with($t, $name) && preg_match('/^(\s*[-_|–—·:：,，\/]+\s*|\s+)(.+)$/u', substr($t, strlen($name)), $m)) $votes["s\x1F{$m[1]}\x1F{$m[2]}"] = ($votes["s\x1F{$m[1]}\x1F{$m[2]}"] ?? 0) + 1;
            elseif (str_ends_with($t, $name) && preg_match('/^(.+?)(\s*[-_|–—·:：,，\/]+\s*|\s+)$/u', substr($t, 0, -strlen($name)), $m)) $votes["p\x1F{$m[2]}\x1F{$m[1]}"] = ($votes["p\x1F{$m[2]}\x1F{$m[1]}"] ?? 0) + 1;
        }
        $this->titleForm['same'] = $n > 0 && $same * 2 > $n;
        if ($votes) {
            arsort($votes);
            [$pos, $sep, $site] = explode("\x1F", (string) array_key_first($votes), 3);
            $this->titleForm = ['sep' => $sep, 'site' => $site, 'prefix' => $pos === 'p', 'same' => $this->titleForm['same']];
        }
    }

    /** The subtitles of the columns (产品中心 PRODUCTS): the text beside a column's name, in Latin letters. */
    private function learnIntros(): void
    {
        $votes = [];
        foreach ($this->pages as $p) {
            if (!in_array($p->kind, ['home', 'list', 'single', 'item'], true)) continue;
            [$a, $b] = $this->ownRange($p);
            $meta = $p->doc->root->find(fn (MkNode $x) => $x->tag === 'meta' && strtolower($x->attr('name') ?? '') === 'description')[0] ?? null;
            $desc = $meta ? mk_clean($meta->attr('content') ?? '') : '';
            foreach ($this->leaves($p->doc->body()) as $n) {
                if ($n->start < $a || $n->end > $b || $n->closest('a')) continue;
                $slug = $this->columnNamed($n->text(), $p);
                if ($slug === null) continue;
                $sib = $this->nextElement($n);
                if (!$sib || $sib->elements() || ($text = $sib->text()) === '' || mb_strlen($text) > 300) continue;
                // The page's description below its name, or a sentence below the heading of an English page: a
                // description; else a subtitle in Latin letters (产品中心 PRODUCTS).
                $described = $text === $desc || $this->lang !== 'zh' && $sib->tag === 'p' && preg_match('/^h[1-3]$/', $n->tag);
                if ($described || preg_match(MK_LATIN, $text)) $votes[$slug][$text] = ($votes[$slug][$text] ?? 0) + 1;
                if (!$described && preg_match(MK_LATIN, $text)) $subtitles = true;
            }
        }
        foreach ($votes as $slug => $v) {
            arsort($v);
            $this->columns[$slug]['intro'] = (string) array_key_first($v);
        }
        $this->introSubtitle = $subtitles ?? false;
    }

    /** The column a text names, for page $p: its own, its top column, or on the home page any column with that name only. */
    private function columnNamed(string $text, MkPage $p): ?string
    {
        if ($text === '') return null;
        if ($p->col !== null) {
            foreach ([$p->col, $this->topOf($p->col)] as $s) if ($this->columns[$s]['name'] === $text) return $s;
            return null;
        }
        $hits = array_keys(array_filter($this->columns, fn ($c) => $c['name'] === $text));
        return count($hits) === 1 ? $hits[0] : null;
    }

    private function topOf(string $slug): string
    {
        while ($this->columns[$slug]['parent'] !== null) $slug = $this->columns[$slug]['parent'];
        return $slug;
    }

    private function nextElement(MkNode $n): ?MkNode
    {
        if (!$n->parent) return null;
        for ($k = $n->i + 1; $k < count($n->parent->children); $k++) {
            $c = $n->parent->children[$k];
            if ($c->isElement()) return $c;
            if ($c->tag === '#text' && trim($c->raw) !== '') return null;
        }
        return null;
    }

    /** The class that marks the menu item of the page, and whether the home item has it on the home page. */
    private function learnNavState(): void
    {
        $votes = [];
        foreach ($this->pages as $p) {
            if (!$p->nav || ($p->col === null && $p->kind !== 'home')) continue;
            $want = $p->kind === 'home' ? $this->home : $this->columns[$this->topOf($p->col)]['page'];
            foreach ($this->items($p, $p->nav) as $it) {
                $l = $it['link'];
                $hit = $p->kind === 'home' ? ($l['t'] === 'page' && $l['rel'] === $this->home || preg_match(MK_HOME_WORDS, $it['name']))
                    : ($want !== null && $l['t'] === 'page' && $l['rel'] === $want || $it['name'] === $this->columns[$this->topOf($p->col)]['name']);
                if (!$hit) continue;
                foreach (['item' => $it['node'], 'a' => $it['a']] as $on => $node) {
                    foreach ($node->classes() as $cl) if (mk_state_class($cl)) {
                        $votes["$on\x1F$cl"] = ($votes["$on\x1F$cl"] ?? 0) + 1;
                        if ($p->kind === 'home') $this->homeState = true;
                    }
                }
                break;
            }
        }
        if ($votes) {
            arsort($votes);
            $this->navState = explode("\x1F", (string) array_key_first($votes), 2);
        }
    }

    /** The items of the head that not every page has: [node, key] of the scripts, styles and links in <head>. */
    private function headItems(MkPage $p): array
    {
        $head = $p->doc->head();
        if (!$head) return [];
        $out = [];
        foreach ($head->elements() as $n) {
            if (in_array($n->tag, ['title', 'base'], true)) continue;
            if ($n->tag === 'meta') {
                $name = strtolower(($n->attr('name') ?? '') . ($n->attr('property') ?? '') . ($n->attr('http-equiv') ?? ''));
                if (isset($n->attrs['charset']) || preg_match('/^(description|keywords|viewport|content-type|x-ua-compatible|og:|twitter:|renderer|applicable-device|format-detection|author|robots|generator|copyright|mobile|apple)/', $name)) continue;
            }
            $out[] = [$n, md5($this->canonOf($p, $n))];
        }
        return $out;
    }

    /** The scripts after the footer. */
    private function tailItems(MkPage $p): array
    {
        return array_map(fn (MkNode $n) => [$n, md5($this->canonOf($p, $n))], $p->tail);
    }

    /** The pages the partials are made from: of those that share the header (footer), the one closest to all of them. */
    private function chooseRefs(): void
    {
        foreach (['head' => 'headerCount', 'tail' => 'footerCount'] as $part => $count) {
            $shared = array_filter($this->pages, fn ($p) => $p->$count > 0);
            if (!$shared) continue;
            $items = fn (MkPage $p) => $part === 'head' ? $this->headItems($p) : $this->tailItems($p);
            $n = [];
            foreach ($shared as $p) foreach (array_unique(array_column($items($p), 1)) as $k) $n[$k] = ($n[$k] ?? 0) + 1;
            $common = array_map(fn () => true, array_filter($n, fn ($c) => $c * 2 > count($shared)));
            $best = null;
            foreach ($shared as $p) {
                $keys = array_column($items($p), 1);
                $off = count(array_diff($keys, array_keys($common))) + count(array_diff(array_keys($common), $keys));
                $score = [$off, $p->kind === 'home' ? 1 : 0, $p->nav ? 0 : 1];
                if ($best === null || $score < $best[0]) $best = [$score, $p];
            }
            if ($part === 'head') {
                $this->headCommon = $common;
                $this->refHead = $best[1];
            } else {
                $this->tailCommon = $common;
                $this->refFoot = $best[1];
            }
        }
    }

    /** What a page's template holds of it: after the shared header, before the shared footer; all of it without them. */
    private function ownRange(MkPage $p): array
    {
        $a = $p->headerCount > 0 && $this->refHead ? $p->blocks[$p->headerCount - 1]->end : 0;
        $b = $p->footerCount > 0 && $this->refFoot ? $p->blocks[count($p->blocks) - $p->footerCount]->start : strlen($p->src());
        return [$a, max($a, $b)];
    }

    /** The values of an entry's page, worked out once. */
    private function detail(MkPage $p): array
    {
        return $this->details[spl_object_id($p)] ??= $this->detailValues($p);
    }

    // ---- a page --------------------------------------------------------------------------------------------------

    private function convertPage(MkPage $p): void
    {
        $sp = $p->sp;
        [$a, $b] = $this->ownRange($p);
        if ($a === 0) $this->headPass($p, $sp, false);
        if ($p->nav && $p->nav->start >= $a && $p->nav->end <= $b) $this->navPass($p, $sp);
        $this->crumbPass($p, $sp, $a, $b);
        match ($p->kind) {
            'list' => $this->listPass($p, $sp),
            'item' => $this->itemPass($p, $sp, $a, $b),
            'single' => $this->singlePass($p, $sp),
            'home' => $this->slidePass($p, $sp, $a, $b),
            default => null,
        };
        $this->entryLists($p, $sp, $a, $b);
        // After the lists, which link to other entries too.
        if ($p->kind === 'item' && !in_array('上一篇、下一篇 → {content:prelink}…', $this->done[$p->rel] ?? [], true)) $this->nearLinks($p, $sp, $a, $b);
        $this->menus($p, $sp, $a, $b);
        $this->namePass($p, $sp, $a, $b);
        $this->sitePass($p, $sp, $a, $b);
        $this->urlPass($p, $sp, $a, $b);
        if ($b === strlen($p->src())) $this->footPass($p, $sp, false);
        $p->body = $sp->render($a, $b);
    }

    private function makePartials(): void
    {
        if ($h = $this->refHead) {
            $end = $h->blocks[$h->headerCount - 1]->end;
            $this->headPass($h, $h->sp, true);
            if ($h->nav && $h->nav->end <= $end) $this->navPass($h, $h->sp);
            $this->menus($h, $h->sp, 0, $end);
            $this->namePass($h, $h->sp, 0, $end);
            $this->sitePass($h, $h->sp, 0, $end);
            $this->urlPass($h, $h->sp, 0, $end);
            $this->partials['header'] = $h->sp->render(0, $end);
        }
        if ($f = $this->refFoot) {
            $start = $f->blocks[count($f->blocks) - $f->footerCount]->start;
            $len = strlen($f->src());
            $this->footPass($f, $f->sp, true);
            $this->menus($f, $f->sp, $start, $len);
            $this->namePass($f, $f->sp, $start, $len);
            $this->sitePass($f, $f->sp, $start, $len);
            $this->urlPass($f, $f->sp, $start, $len);
            $this->partials['footer'] = $f->sp->render($start, $len);
        }
    }

    // ---- the head and the end of the page -----------------------------------------------------------------------------

    /**
     * The head of a page: <title> and the description are the page's ({set} in its template, else its SEO), the keywords
     * and the share image the page's ({page:keywords}, {page:image}), the codes of 搜索引擎验证 the site's
     * ({site:verify.google}…), then the structured data ({page:schema}),
     * <html lang> the language's. In the header partial ($partial), the items of the head only some pages have are
     * left out: each of those pages puts its own back with {set head}.
     */
    private function headPass(MkPage $p, MkSplice $sp, bool $partial): void
    {
        $doc = $p->doc;
        $src = $p->src();
        $html = $doc->root->first('html');
        if ($html) {
            if (isset($html->attrs['lang']) && $html->attrs['lang'][1] >= 0) $sp->put($html->attrs['lang'][1], $html->attrs['lang'][2], '{lang:html_lang}');
            elseif (!isset($html->attrs['lang'])) $sp->put($html->start + 5, $html->start + 5, ' lang="{lang:html_lang}"');
        }
        $head = $doc->head();
        $scope = $head ?? $doc->root;
        $body = $doc->root->first('body');
        $before = fn (MkNode $n) => $body === null || $n->start < $body->start;
        $title = null;
        foreach ($scope->all('title') as $t) {
            if (!$before($t)) continue;
            $sp->put($t->openEnd, $t->closeStart, '{page:title}');
            $title = $t;
            break;
        }
        $seen = [];
        $verify = array_combine(array_column(VERIFY, 1), array_keys(VERIFY)); // google-site-verification => verify.google
        foreach ($scope->all('meta', 'link', 'base') as $m) {
            if (!$before($m)) continue;
            if ($m->tag === 'base') {
                $this->cutLine($sp, $p, $m);
                continue;
            }
            $value = fn (string $attr, string $with) => isset($m->attrs[$attr]) && $m->attrs[$attr][1] >= 0 ? $sp->put($m->attrs[$attr][1], $m->attrs[$attr][2], $with) : null;
            if ($m->tag === 'link') {
                if (strtolower($m->attr('rel') ?? '') === 'canonical') $value('href', '{lang:url}');
                continue;
            }
            $name = strtolower(trim(($m->attr('name') ?? '') ?: ($m->attr('property') ?? '')));
            $seen[$name] = true;
            match ($name) {
                'description', 'og:description', 'twitter:description' => $value('content', '{page:description}'),
                'keywords' => $value('content', '{page:keywords}'),
                'og:title', 'twitter:title' => $value('content', '{page:title}'),
                'og:url' => $value('content', '{lang:url}'),
                'og:site_name' => $value('content', '{site:siteName}'),
                // the old site's code is not the new one's: 站点信息 › 搜索引擎验证
                default => isset($verify[$name]) ? $value('content', "{site:{$verify[$name]}}") : null,
            };
        }
        // The description, keywords, share image and search engine verification set in the admin, also on pages that
        // had none (a line left empty in the admin is left out); then what search engines read of the page.
        $end = preg_match('~<meta\b[^>]*/>~i', $src) ? ' />' : '>';
        $add = (isset($seen['description']) ? '' : "\n<meta name=\"description\" content=\"{page:description}\"$end")
            . (isset($seen['keywords']) ? '' : "\n<meta name=\"keywords\" content=\"{page:keywords}\"$end")
            . (isset($seen['og:image']) ? '' : "\n<meta property=\"og:image\" content=\"{page:image}\"$end");
        foreach ($verify as $meta => $key) if (!isset($seen[$meta])) $add .= "\n<meta name=\"$meta\" content=\"{site:$key}\"$end";
        $add .= "\n{page:schema}";
        if ($title) $sp->put($title->end, $title->end, $add);
        if (!$partial) return;
        $first = null;
        foreach ($this->headItems($p) as [$n, $key]) {
            if (isset($this->headCommon[$key])) $first ??= $n;
            else $this->cutLine($sp, $p, $n);
        }
        if ($first && $this->anyExtra('head', true)) $sp->put($first->start, $first->start, "{page:head_pre default=''}");
        $at = $head ? $head->closeStart : ($body ? $body->start : 0);
        $sp->put($at, $at, "{page:head default=''}");
        // The attributes of <body> when the pages do not all have the same.
        if ($body && $this->bodyAttrsVary()) $sp->put($body->start + 5, $body->openEnd - 1 - (str_ends_with(substr($src, 0, $body->openEnd), '/>') ? 1 : 0), "{page:body_attrs default=''}");
    }

    /** The end of a page: the scripts only some pages have are left out of the footer partial; {visit:code} before </body>. */
    private function footPass(MkPage $p, MkSplice $sp, bool $partial): void
    {
        $body = $p->doc->root->first('body');
        $at = $body && $body->closeStart < $body->end ? $body->closeStart : strlen($p->src());
        if ($partial) {
            $first = null;
            foreach ($this->tailItems($p) as [$n, $key]) {
                if (isset($this->tailCommon[$key])) $first ??= $n;
                else $this->cutLine($sp, $p, $n);
            }
            if ($first && $this->anyExtra('tail', true)) $sp->put($first->start, $first->start, "{page:foot_pre default=''}");
            $sp->put($at, $at, "{page:foot default=''}");
        }
        $sp->put($at, $at, '{visit:code}');
    }

    /** Whether some page has items of the head (tail) the partial leaves out, before ($pre) or after its first common one. */
    private function anyExtra(string $part, bool $pre): bool
    {
        foreach ($this->pages as $p) {
            if ($p->template === '') continue;
            [$before, $after] = $this->extras($p, $part);
            if ($pre ? $before : $after) return true;
        }
        return false;
    }

    /** A page's own items of the head (tail): [those before the first common one, those after]. */
    private function extras(MkPage $p, string $part): array
    {
        if ($part === 'head' ? $p->headerCount <= 0 || !$this->refHead : $p->footerCount <= 0 || !$this->refFoot) return [[], []];
        $common = $part === 'head' ? $this->headCommon : $this->tailCommon;
        $before = $after = [];
        $seen = false;
        foreach ($part === 'head' ? $this->headItems($p) : $this->tailItems($p) as [$n, $key]) {
            if (isset($common[$key])) $seen = true;
            elseif ($seen) $after[] = $n;
            else $before[] = $n;
        }
        if (!$seen) return [[], $before]; // no common item: all after
        return [$before, $after];
    }

    private function bodyAttrs(MkPage $p): string
    {
        $body = $p->doc->root->first('body');
        return $body ? trim(rtrim(substr($p->src(), $body->start + 5, $body->openEnd - 1 - $body->start - 5), '/')) : '';
    }

    private function bodyAttrsVary(): bool
    {
        $seen = [];
        foreach ($this->pages as $p) if ($p->headerCount > 0 && $p->template !== '') $seen[$this->bodyAttrs($p)] = true;
        if ($this->refHead) $seen[$this->bodyAttrs($this->refHead)] = true;
        return count($seen) > 1;
    }

    /** Takes $n out, with its line when it stands alone on it. */
    private function cutLine(MkSplice $sp, MkPage $p, MkNode $n): void
    {
        $s = $p->src();
        $len = strlen($s);
        $a = $n->start;
        $b = $n->end;
        while ($a > 0 && ($s[$a - 1] === ' ' || $s[$a - 1] === "\t")) $a--;
        while ($b < $len && ($s[$b] === ' ' || $s[$b] === "\t")) $b++;
        if (($a === 0 || $s[$a - 1] === "\n") && ($b === $len || $s[$b] === "\n" || $s[$b] === "\r")) {
            if ($b < $len && $s[$b] === "\r") $b++;
            if ($b < $len && $s[$b] === "\n") $b++;
            $sp->put($a, $b, '');
        } else {
            $sp->put($n->start, $n->end, '');
        }
    }

    // ---- the menu ------------------------------------------------------------------------------------------------

    /** The menu of the header: the items of the columns become {nav}, the home item stays and is marked on the home page. */
    private function navPass(MkPage $p, MkSplice $sp): void
    {
        $items = $this->items($p, $p->nav);
        if (count($items) !== count($this->nav['items'])) return;
        $cols = [];
        foreach ($this->nav['items'] as $i => $it) if (($it['slug'] ?? null) !== null && $this->columns[$it['slug']]['in_nav']) $cols[] = $i;
        foreach ($this->nav['items'] as $i => $it) {
            if ($it['home'] && $this->homeState) $this->stateAttr($p, $sp, $this->navState[0] === 'a' ? $items[$i]['a'] : $items[$i]['node'], $this->navState[1], "{page:route}==''");
        }
        if (!$cols) return;
        $pat = $cols[0];
        foreach ($cols as $i) if ($items[$i]['subBox'] !== null) {
            $pat = $i;
            break;
        }
        $first = $items[$cols[0]]['node'];
        $last = $items[end($cols)]['node'];
        $gap = count($cols) > 1 ? [$items[$cols[0]]['node']->end, $items[$cols[1]]['node']->start] : null;
        $body = $this->loopItem($p, $items[$pat]['node'], $items[$pat]['a'], 'nav', $this->navState, $items[$pat]['subBox']);
        // An item with a submenu built unlike one without (<li class="dropdown"> with a toggle): each as it is.
        foreach ($cols as $i) {
            if ($items[$pat]['subBox'] === null || $items[$i]['subBox'] !== null) continue;
            $plain = $this->loopItem($p, $items[$i]['node'], $items[$i]['a'], 'nav', $this->navState);
            $bare = preg_replace('/\{nav parent=\[nav:scode\] as=sub\}.*\{\/nav\}/s', '', $body);
            if (preg_replace('/\s+/', '', $bare) !== preg_replace('/\s+/', '', $plain)) $body = "{if([nav:soncount])}$body{else}$plain{/if}";
            break;
        }
        $loop = $this->loop($p, 'nav', $body, $gap);
        // Items that are no column, between the columns, come after them.
        for ($i = $cols[0] + 1; $i < end($cols); $i++) {
            if (!in_array($i, $cols, true)) $loop .= $this->plainPart($p, $items[$i]['node']->start, $items[$i]['node']->end);
        }
        $sp->put($first->start, $last->end, $loop);
        $this->done[$p->rel][] = '导航菜单 → {nav}';
    }

    /**
     * {OPEN}BODY{/CLOSE} with what stands between two items ($gap): the space as it is, after each item; a separator
     * only between items, as sep= ({last}{else}…{/last} when it holds a word of the theme or both quotes). $end ends
     * each item after that.
     */
    private function loop(MkPage $p, string $open, string $body, ?array $gap, ?string $close = null, string $end = ''): string
    {
        $text = $gap === null ? '' : $p->doc->cut($gap[0], $gap[1]);
        if (trim($text) !== '') {
            $text = $this->plainPart($p, $gap[0], $gap[1]);
            $q = strpbrk($text, '{}') !== false ? null : (!str_contains($text, '"') ? '"' : (!str_contains($text, "'") ? "'" : null));
            [$open, $text] = $q === null ? [$open, '{last}{else}' . $text . '{/last}'] : ["$open sep=$q$text$q", ''];
        }
        return '{' . $open . '}' . $body . $text . $end . '{/' . ($close ?? strtok($open, ' ')) . '}';
    }

    /**
     * The template of an item of a loop of columns ({nav}, {sort}): its link, its name (and a subtitle beside it, the
     * column's intro), the class of the item of the page, its picture (the column's cover), its submenu.
     */
    private function loopItem(MkPage $p, MkNode $node, ?MkNode $a, string $kind, array $state, ?MkNode $subBox = null): string
    {
        $sp = new MkSplice($p->doc);
        if ($a) {
            if (isset($a->attrs['href']) && $a->attrs['href'][1] >= 0) $sp->put($a->attrs['href'][1], $a->attrs['href'][2], "[$kind:link]");
            elseif (!isset($a->attrs['href'])) $sp->put($a->start + 2, $a->start + 2, " href=\"[$kind:link]\"");
            if (isset($a->attrs['title']) && $a->attrs['title'][1] >= 0) $sp->put($a->attrs['title'][1], $a->attrs['title'][2], "[$kind:name]");
            $texts = $this->textNodes($a, $subBox);
            if ($texts) $this->putText($sp, $texts[0], "[$kind:name]");
            if (count($texts) > 1 && preg_match(MK_LATIN, mk_clean($texts[1]->raw))) $this->putText($sp, $texts[1], "[$kind:intro]");
        }
        if ($state[1] !== '') $this->stateAttr($p, $sp, $state[0] === 'a' && $a ? $a : $node, $state[1], "[$kind:active]");
        // aria-current="page" goes with the class of the item of the page.
        foreach (array_filter([$node, $a]) as $x) {
            if (!isset($x->attrs['aria-current']) || ($subBox && $subBox->contains($x))) continue;
            if (preg_match('/\saria-current\s*=\s*("[^"]*"|\x27[^\x27]*\x27|[^\s>]*)/i', $p->doc->cut($x->start, $x->openEnd), $m, PREG_OFFSET_CAPTURE)) {
                $sp->put($x->start + $m[0][1], $x->start + $m[0][1] + strlen($m[0][0]), "{if([$kind:active])}{$m[0][0]}{/if}");
            }
        }
        $img = $node->first('img');
        if ($img && (!$subBox || !$subBox->contains($img)) && isset($img->attrs['src']) && $img->attrs['src'][1] >= 0) {
            $default = $this->assetUrl($this->assetOf($p, $img->attr('src') ?? '', $img) ?? '') ?? '';
            $sp->put($img->attrs['src'][1], $img->attrs['src'][2], "[$kind:cover" . ($default !== '' ? ' default=' . $this->quote($default) : '') . ']');
        }
        if ($subBox) {
            $subs = [];
            foreach ($subBox->elements() as $c) if (($sa = $c->tag === 'a' ? $c : $c->first('a')) !== null) $subs[] = [$c, $sa];
            if ($subs) {
                $outer = $subBox;
                while ($outer->parent && $outer->parent !== $node && count($outer->parent->all('a')) === count($subBox->all('a'))) $outer = $outer->parent;
                [$c0, $a0] = $subs[0];
                $subState = $this->groupState(array_column($subs, 0), array_column($subs, 1));
                $sub = $this->loopItem($p, $c0, $a0, 'sub', $subState);
                $gap = count($subs) > 1 ? [$subs[0][0]->end, $subs[1][0]->start] : null;
                $last = end($subs)[0];
                [$open, $close] = [$this->plainPart($p, $outer->start, $c0->start), $this->plainPart($p, $last->end, $outer->end)];
                // The box of the submenu stays outside the list and is left out by itself while there is no column
                // under this one; with text or a picture of its own it goes with the first and the last item.
                $text = trim(strip_tags($open . $close)) === '' && !preg_match('/<(img|svg)\b/i', $open . $close)
                    ? $open . $this->loop($p, "nav parent=[$kind:scode] as=sub", $sub, $gap) . $close
                    : $this->loop($p, "nav parent=[$kind:scode] as=sub", "{first}$open{/first}$sub", $gap, null, "{last}$close{/last}");
                $sp->put($outer->start, $outer->end, $text);
            }
        }
        return $this->plainPart($p, $node->start, $node->end, $sp);
    }

    /** The class that marks the item of the page in a group of items: [on the item or its link, class], or ['', '']. */
    private function groupState(array $nodes, array $links): array
    {
        foreach ($nodes as $k => $n) {
            foreach ($n->classes() as $c) if (mk_state_class($c)) return ['item', $c];
            if (isset($links[$k])) foreach ($links[$k]->classes() as $c) if (mk_state_class($c)) return ['a', $c];
        }
        return ['', ''];
    }

    /** The class attribute of $n with $class only when $cond holds ('first': on the first item of the loop). */
    private function stateAttr(MkPage $p, MkSplice $sp, MkNode $n, string $class, string $cond): void
    {
        if ($class === '') return;
        [$if, $fi] = $cond === 'first' ? ['{first}', '{/first}'] : ["{if($cond)}", '{/if}'];
        $base = implode(' ', array_filter($n->classes(), fn ($c) => !mk_state_class($c)));
        if (isset($n->attrs['class']) && $n->attrs['class'][1] >= 0 && $base !== '') {
            $sp->put($n->attrs['class'][1], $n->attrs['class'][2], "$base$if $class$fi");
            return;
        }
        $tag = $p->doc->cut($n->start, $n->openEnd);
        if (isset($n->attrs['class']) && preg_match('/\sclass\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]*)/i', $tag, $m, PREG_OFFSET_CAPTURE)) {
            $sp->put($n->start + $m[0][1], $n->start + $m[0][1] + strlen($m[0][0]), "$if class=\"$class\"$fi");
            return;
        }
        $at = $n->start + 1 + strlen($n->tag);
        $sp->put($at, $at, "$if class=\"$class\"$fi");
    }

    /**
     * 轮播图片: the slideshow of the home page becomes {slide gid=home}, its pictures, links and captions the slides of
     * the starter, which the owner changes in 扩展 › 轮播图片. A slideshow is a group of two or more items of the same
     * tag and classes, each with one picture, in or around something named like one (MK_SLIDES). Its pictures must be
     * photos the CMS takes (JPG, PNG, WebP); else it stays as it is.
     * shortcut: dots and numbers beside the slides (carousel-indicators) stay as many as the slides were; a loop over
     * them would need [slide:i] - 1 for data-bs-slide-to.
     */
    private function slidePass(MkPage $p, MkSplice $sp, int $a, int $b): void
    {
        $named = function (MkNode $n): bool {
            foreach ([...$n->classes(), (string) $n->attr('id')] as $c) if ($c !== '' && preg_match(MK_SLIDES, $c)) return true;
            return false;
        };
        $shape = fn (MkNode $n) => $n->tag . '.' . implode('.', array_filter($n->classes(), fn ($c) => !mk_state_class($c)));
        foreach ($p->doc->body()->walk() as $box) {
            if (!$box->isElement() || $box->start < $a || $box->end > $b) continue;
            $items = array_values(array_filter($box->elements(), fn ($c) => !isset(MK_RAW[$c->tag])));
            if (count($items) < 2 || count(array_unique(array_map($shape, $items))) > 1) continue;
            if (array_filter($items, fn ($c) => count($c->all('img')) !== 1 || count($this->textNodes($c)) > 4)) continue;
            $near = array_filter([$box, $box->parent, $box->parent?->parent, $items[0]]);
            if (!array_filter($near, $named) || $sp->taken($items[0]->start, end($items)->end)) continue;
            $slides = [];
            foreach ($items as $it) {
                $img = $it->first('img');
                $rel = $this->assetOf($p, (string) ($img->attr('src') ?? ''), $img);
                if ($rel === null || !$this->pictureOk($rel)) return;
                $texts = array_map(fn ($t) => mk_clean($t->raw), $this->textNodes($it));
                $href = $it->tag === 'a' ? $it->attr('href') : $it->first('a')?->attr('href');
                $l = $href === null ? ['t' => 'empty'] : $this->resolve($p->rel, $href);
                $link = match ($l['t']) {
                    'page' => ['page', $l['rel']],
                    'external' => preg_match('#^https?://#i', trim((string) $href)) ? ['url', trim((string) $href)] : null,
                    default => null,
                };
                $slides[] = [$rel, $link, $texts[0] ?? mk_clean((string) $img->attr('alt')), $texts[1] ?? ''];
            }
            $sp->put($items[0]->start, end($items)->end, $this->loop($p, 'slide gid=home', $this->slideItem($p, $items), [$items[0]->end, $items[1]->start]));
            $this->slides['home'] = $slides;
            $this->done[$p->rel][] = '轮播图片 → {slide gid=home}';
            $this->note('note', '首页的 ' . count($slides) . ' 张轮播图片导入后在后台「扩展 › 轮播图片」的分组 home 里，换图片、链接和文字都在那里');
            return;
        }
    }

    /** The template of a slide, from the first of $items: its picture, link, title and subtitle, the class of the first. */
    private function slideItem(MkPage $p, array $items): string
    {
        $it = $items[0];
        $sp = new MkSplice($p->doc);
        $img = $it->first('img');
        foreach (['src', 'data-src', 'data-original', 'data-lazy', 'data-lazy-src'] as $k) if (isset($img->attrs[$k]) && $img->attrs[$k][1] >= 0) $sp->put($img->attrs[$k][1], $img->attrs[$k][2], '[slide:src]');
        if (isset($img->attrs['alt']) && $img->attrs['alt'][1] >= 0) $sp->put($img->attrs['alt'][1], $img->attrs['alt'][2], '[slide:title]');
        $texts = $this->textNodes($it);
        if ($texts) $this->putText($sp, $texts[0], '[slide:title]');
        // The second line of the caption, unless it is the text of a button of its own.
        if (count($texts) > 1 && (!($ta = $texts[1]->closest('a')) || $ta->contains($texts[0]))) $this->putText($sp, $texts[1], '[slide:subtitle]');
        // Its links go where the slide goes, and are left out for a slide without a link: the picture then stays alone.
        foreach ($it->tag === 'a' ? [$it] : $it->all('a') as $l) {
            if (isset($l->attrs['href']) && $l->attrs['href'][1] >= 0) $sp->put($l->attrs['href'][1], $l->attrs['href'][2], '[slide:link]');
            if (!$l->contains($img)) {
                $sp->wrap($l->start, $l->end, '{if([slide:link])}', '{/if}');
            } elseif ($l !== $it) {
                $sp->wrap($l->start, $l->openEnd, '{if([slide:link])}', '{/if}');
                if ($l->end > $l->closeStart) $sp->wrap($l->closeStart, $l->end, '{if([slide:link])}', '{/if}');
            }
        }
        $state = $this->groupState($items, []);
        if ($state[1] !== '') $this->stateAttr($p, $sp, $it, $state[1], 'first');
        return $this->plainPart($p, $it->start, $it->end, $sp);
    }

    /** The text nodes inside $n that show (not in a script, not in $not), in page order. */
    private function textNodes(MkNode $n, ?MkNode $not = null): array
    {
        $out = [];
        foreach ($n->walk() as $t) {
            if ($t->tag !== '#text' || mk_clean($t->raw) === '' || ($not && $not->contains($t))) continue;
            if ($t->parent && isset(MK_RAW[$t->parent->tag])) continue;
            $out[] = $t;
        }
        return $out;
    }

    /** Replaces the text of a text node, keeping the space around it. */
    private function putText(MkSplice $sp, MkNode $t, string $with): void
    {
        $raw = $t->raw;
        $l = strlen($raw) - strlen(ltrim($raw));
        $r = strlen(rtrim($raw));
        $sp->put($t->start + $l, $t->start + max($l, $r), $with);
    }

    /** The template text of $a…$b of a page with the site's words and the addresses converted (and what $sp holds already). */
    private function plainPart(MkPage $p, int $a, int $b, ?MkSplice $sp = null): string
    {
        $sp ??= new MkSplice($p->doc);
        if ($b <= $a) return '';
        $this->sitePass($p, $sp, $a, $b);
        $this->urlPass($p, $sp, $a, $b);
        return $sp->render($a, $b);
    }

    /** A value for a parameter of a tag, in quotes. */
    private function quote(string $s): string
    {
        return "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], $s) . "'";
    }

    // ---- menus and lists in a page ---------------------------------------------------------------------------------

    /**
     * Groups of links to columns in $a…$b (a menu beside the text, the links in the footer, a block of the home page
     * with a box for each column): {sort parent=…} for the children of a column, {nav} for the menu, else
     * {sort scode=…} for the columns they are.
     */
    private function menus(MkPage $p, MkSplice $sp, int $a, int $b): void
    {
        $crumb = $this->crumb($p);
        $bar = $this->pagebar($p);
        foreach ($this->groups($p->doc->body()) as $g) {
            $items = $g['items'];
            $s = $items[0]->start;
            $e = end($items)->end;
            if ($s < $a || $e > $b || $sp->taken($s, $e) || ($p->nav && ($p->nav === $g['box'] || $p->nav->contains($items[0])))) continue;
            if (($crumb && ($crumb === $g['box'] || $crumb->contains($items[0]))) || ($bar && ($bar === $g['box'] || $bar->contains($items[0])))) continue;
            if (!$this->menuLike($p, $items)) continue;
            $slugs = $this->menuColumns($p, $items);
            if (!$slugs) continue;
            // A picture for each column (a block of the home page for each): the column's cover in the starter.
            foreach ($items as $i => $it) {
                $img = $it->tag === 'img' ? $it : $it->first('img');
                if ($img && ($rel = $this->assetOf($p, $img->attr('src') ?? '', $img)) !== null) $this->columns[$slugs[$i]]['cover'] ??= $rel;
            }
            $top = $p->col !== null ? $this->topOf($p->col) : null;
            $navTop = array_values(array_keys(array_filter($this->columns, fn ($c) => $c['parent'] === null && $c['in_nav'])));
            $open = match (true) {
                $top !== null && $slugs === $this->columns[$top]['children'] => 'sort parent={sort:tcode}',
                $p->col !== null && $slugs === $this->columns[$p->col]['children'] => 'sort parent={sort:scode}',
                $slugs === $navTop => 'nav',
                count(array_unique(array_map(fn ($x) => $this->columns[$x]['parent'], $slugs))) === 1 && $this->columns[$slugs[0]]['parent'] !== null
                    && $slugs === $this->columns[$this->columns[$slugs[0]]['parent']]['children'] => 'sort parent=' . $this->columns[$slugs[0]]['parent'],
                default => 'sort scode=' . implode(',', $slugs),
            };
            $kind = $open === 'nav' ? 'nav' : 'sort';
            $links = array_map(fn ($it) => $it->tag === 'a' ? $it : $it->first('a'), $items);
            $state = $this->groupState($items, array_filter($links));
            $body = $this->loopItem($p, $items[0], $links[0], $kind, $state);
            $gap = count($items) > 1 ? [$items[0]->end, $items[1]->start] : null;
            $sp->put($s, $e, $this->loop($p, $open, $body, $gap, $kind));
            $this->done[$p->rel][] = '栏目链接 → {' . $open . '}';
        }
    }

    /** The columns the items of a menu stand for, by where they link or by their names; [] when not all are known. */
    private function menuColumns(MkPage $p, array $items): array
    {
        $out = [];
        foreach ($items as $it) {
            $a = $it->tag === 'a' ? $it : $it->first('a');
            if (!$a) return [];
            $name = $this->linkName($a);
            $l = $this->link($p, $a);
            $slug = null;
            $named = array_keys(array_filter($this->columns, fn ($c) => $c['name'] === $name));
            if ($l['t'] === 'page' && isset($this->colOf[$l['rel']]) && $this->columns[$this->colOf[$l['rel']]]['name'] === $name) $slug = $this->colOf[$l['rel']];
            elseif (count($named) === 1) $slug = $named[0];
            elseif ($named && $p->col !== null) {
                $top = $this->topOf($p->col);
                foreach ($named as $n) if ($this->topOf($n) === $top) $slug = $n;
            }
            if ($slug === null || in_array($slug, $out, true)) return [];
            $out[] = $slug;
        }
        return $out;
    }

    /** The name a link shows: its first text when a subtitle in Latin letters follows it (关于我们 ABOUT US). */
    public function linkName(MkNode $a): string
    {
        $texts = array_map(fn ($t) => mk_clean($t->raw), $this->textNodes($a));
        if (count($texts) >= 2 && preg_match(MK_LATIN, $texts[1]) && !preg_match(MK_LATIN, $texts[0])) return $texts[0];
        return $a->text();
    }

    /** The lists of entries in $a…$b that are not done yet: on the home page and beside an entry. */
    private function entryLists(MkPage $p, MkSplice $sp, int $a, int $b): void
    {
        foreach ($this->groups($p->doc->body()) as $g) {
            $items = $g['items'];
            $s = $items[0]->start;
            $e = end($items)->end;
            if ($s < $a || $e > $b || $sp->taken($s, $e) || ($p->nav && $p->nav->contains($items[0]))) continue;
            $col = $this->listColumn($p, $items);
            if ($col === null) continue;
            // The links to the entries before and after this one are no list.
            $near = $this->nearTargets($p);
            if ($near && count($items) <= 2 && !array_filter($items, fn ($it) => !($x = $it->tag === 'a' ? $it : $it->first('a')) || !isset($near[$this->link($p, $x)['rel'] ?? '']))) continue;
            $dated = $this->dated($items);
            // The page's own column: on an entry's page the entry's.
            $own = in_array($p->kind, ['item', 'list'], true) ? ($p->kind === 'item' ? $this->entries[$p->record['entry'] ?? -1]['column'] ?? $p->col : $p->col) : null;
            $scode = match (true) {
                $own === null => " scode=$col",
                $col === $own => '',
                $col === $this->topOf($own) => ' scode={sort:tcode}',
                default => " scode=$col",
            };
            $open = 'list' . $scode . ' num=' . count($items) . ($dated ? ' order=date' : '');
            $this->loopInto($p, $sp, $items, $open, 'list', $g);
            $this->done[$p->rel][] = '内容列表 → {' . $open . '}';
        }
    }

    /** The column whose entries the items of a list are (the nearest one above the pages they link to), or null. */
    private function listColumn(MkPage $p, array $items): ?string
    {
        $cols = [];
        foreach ($items as $it) {
            $hit = null;
            foreach ($it->tag === 'a' ? [$it] : $it->all('a') as $a) {
                $l = $this->link($p, $a);
                if ($l['t'] === 'page' && ($q = $this->pages[$l['rel']] ?? null) && $q->kind === 'item' && $q->col !== null) {
                    $hit = $q->col;
                    break;
                }
            }
            if ($hit !== null) $cols[] = $hit;
        }
        if (count($cols) * 10 < count($items) * 6) return null;
        // The lowest column above all of them.
        $path = function (string $s) {
            $out = [];
            for ($c = $s; $c !== null; $c = $this->columns[$c]['parent']) array_unshift($out, $c);
            return $out;
        };
        $common = $path($cols[0]);
        foreach ($cols as $c) {
            $pc = $path($c);
            $k = 0;
            while ($k < count($common) && $k < count($pc) && $common[$k] === $pc[$k]) $k++;
            $common = array_slice($common, 0, $k);
        }
        return $common ? end($common) : null;
    }

    private function dated(array $items): bool
    {
        $n = 0;
        foreach ($items as $it) if ($this->dateIn($it)) $n++;
        return $n * 2 > count($items);
    }

    /**
     * Puts a loop for the items $items: {OPEN}PATTERN GAP{/KIND}, the pattern made from the item that shows the most.
     * The cells of a grid ($g['rows'], $g['per'] a row) get the rows around them: one opens before every per-th item,
     * and closes after it and after the last.
     */
    private function loopInto(MkPage $p, MkSplice $sp, array $items, string $open, string $kind, ?array $g = null): void
    {
        $best = $items[0];
        $bestScore = -1;
        $all = [];
        foreach ($items as $it) {
            $v = $this->itemValues($p, $it);
            $all[] = $v;
            $score = ($v['titleNode'] ? 8 : 0) + ($v['img'] || $v['cover'] ? 4 : 0) + ($v['dateAt'] ? 2 : 0) + ($v['summaryNode'] ? 2 : 0);
            if ($score > $bestScore) [$best, $bestScore] = [$it, $score];
        }
        $pattern = $this->entryItem($p, $best, $kind, $all);
        $word = explode(' ', $open)[0];
        if (isset($g['rows'])) {
            [$rows, $k] = [$g['rows'], $g['per']];
            $part = fn (int $a, int $b) => trim($text = $p->doc->cut($a, $b)) === '' ? $text : $this->plainPart($p, $a, $b);
            $rowOpen = $part($rows[0]->start, $items[0]->start);
            $rowClose = $part($items[$k - 1]->end, $rows[0]->end);
            $rowGap = count($rows) > 1 ? $part($rows[0]->end, $rows[1]->start) : '';
            $cellGap = $part($items[0]->end, $items[1]->start);
            $sp->put($rows[0]->start, end($rows)->end, '{' . $open . '}'
                . "{if([$kind:n] % $k == 0)}$rowOpen{/if}$pattern"
                . "{if([$kind:i] % $k == 0)}$rowClose{last}{else}$rowGap{/last}{else}{last}$rowClose{else}$cellGap{/last}{/if}"
                . '{/' . $word . '}');
            return;
        }
        $gap = count($items) > 1 ? [$items[0]->end, $items[1]->start] : null;
        $sp->put($items[0]->start, end($items)->end, $this->loop($p, $open, $pattern, $gap, $word));
    }

    /** The template of an item of a list of entries: [list:link], [list:title], [list:cover], [list:date], [list:summary]. */
    private function entryItem(MkPage $p, MkNode $it, string $kind, array $all): string
    {
        $v = $this->itemValues($p, $it);
        $sp = new MkSplice($p->doc);
        foreach ($it->tag === 'a' ? [$it, ...$it->all('a')] : $it->all('a') as $a) {
            $l = $this->link($p, $a);
            if ($l['t'] === 'external' || ($l['t'] === 'special' && !preg_match('/^\s*javascript:/i', $a->attr('href') ?? ''))) continue;
            if (isset($a->attrs['href']) && $a->attrs['href'][1] >= 0) $sp->put($a->attrs['href'][1], $a->attrs['href'][2], "[$kind:link]");
            if (isset($a->attrs['title']) && $a->attrs['title'][1] >= 0 && mk_clean($a->attr('title') ?? '') !== '') $sp->put($a->attrs['title'][1], $a->attrs['title'][2], "[$kind:title]");
        }
        if ($v['titleNode']) {
            $texts = $this->textNodes($v['titleNode']);
            $own = array_values(array_filter($texts, fn ($t) => $t->parent === $v['titleNode']));
            $t = $own[0] ?? $texts[0] ?? null;
            if ($t) {
                $shown = mk_clean($t->raw);
                $len = '';
                if (preg_match('/^(.*?)(\.{2,}|…+)$/u', $shown, $m) && $m[1] !== '') $len = ' len=' . mb_strlen($m[1]) . ' more=' . $this->quote($m[2]);
                $this->putText($sp, $t, "[$kind:title$len]");
            }
        }
        if ($v['img']) {
            $img = $v['img'];
            if (isset($img->attrs['src']) && $img->attrs['src'][1] >= 0) $sp->put($img->attrs['src'][1], $img->attrs['src'][2], "[$kind:cover]");
            foreach (['data-original', 'data-src', 'data-lazy', 'data-lazy-src', 'lay-src', 'data-echo', 'data-normal'] as $att) {
                if (isset($img->attrs[$att]) && $img->attrs[$att][1] >= 0) $sp->put($img->attrs[$att][1], $img->attrs[$att][2], "[$kind:cover]");
            }
            foreach (['srcset', 'data-srcset', 'sizes'] as $att) $this->dropAttr($p, $sp, $img, $att);
            if (isset($img->attrs['alt']) && $img->attrs['alt'][1] >= 0) $sp->put($img->attrs['alt'][1], $img->attrs['alt'][2], "[$kind:title]");
            $missing = count(array_filter($all, fn ($x) => !$x['img'] && !$x['cover']));
            if ($missing) {
                $box = $img;
                while ($box->parent && $box->parent !== $it && $box->parent->text() === '' && count($box->parent->all('img')) === 1) $box = $box->parent;
                // The picture alone is left out by itself while its src is empty; a box around it is not (its alt fills it).
                if ($box !== $img) $sp->wrap($box->start, $box->end, "{if([$kind:cover])}", '{/if}');
            }
        } elseif ($v['cover']) {
            // A picture as the background of an element: the address in its style.
            foreach ([$it, ...$it->find(fn () => true)] as $x) {
                if (!isset($x->attrs['style']) || $x->attrs['style'][1] < 0) continue;
                $raw = $p->doc->cut($x->attrs['style'][1], $x->attrs['style'][2]);
                if (preg_match('/url\(\s*(?:&quot;|["\'])?([^"\')&]+)/i', $raw, $m, PREG_OFFSET_CAPTURE)) {
                    $at = $x->attrs['style'][1] + $m[1][1];
                    $sp->put($at, $at + strlen($m[1][0]), "[$kind:cover]");
                    break;
                }
            }
        }
        if ($d = $v['dateAt']) {
            if (isset($d['split'])) {
                [$day, $ym, $style] = $d['split'];
                if ($t = $this->textNodes($day)[0] ?? null) $this->putText($sp, $t, "[$kind:date style=" . $this->quote($d['style']) . ']');
                if ($t = $this->textNodes($ym)[0] ?? null) $this->putText($sp, $t, "[$kind:date style=" . $this->quote($style) . ']');
            } else {
                $at = $d['text']->start + $d['at'];
                $sp->put($at, $at + $d['len'], "[$kind:date style=" . $this->quote($d['style']) . ']');
            }
        }
        // Who wrote it, as its page says.
        $author = '';
        foreach ($this->entries as $e) if ($v['target'] !== null && ($e['target'] ?? null) === $v['target'] && ($e['author'] ?? '') !== '') $author = $e['author'];
        if ($author !== '') {
            foreach ($this->textNodes($it) as $t) {
                if ($sp->taken($t->start, $t->end) || ($at = strpos($t->raw, htmlspecialchars($author, ENT_NOQUOTES))) === false) continue;
                $sp->put($t->start + $at, $t->start + $at + strlen(htmlspecialchars($author, ENT_NOQUOTES)), "[$kind:author]");
                break;
            }
        }
        if ($v['summaryNode'] && $v['summaryNode'] !== $v['titleNode']) {
            $t = $this->textNodes($v['summaryNode'])[0] ?? null;
            if ($t && !$sp->taken($t->start, $t->end)) {
                $shown = mk_clean($t->raw);
                $len = preg_match('/^(.*?)(\.{2,}|…+)$/u', $shown, $m) && $m[1] !== '' ? ' len=' . mb_strlen($m[1]) . ' more=' . $this->quote($m[2]) : '';
                $this->putText($sp, $t, "[$kind:summary$len]");
            }
        }
        return $this->plainPart($p, $it->start, $it->end, $sp);
    }

    /** Takes the attribute $name out of the start tag of $n. */
    private function dropAttr(MkPage $p, MkSplice $sp, MkNode $n, string $name): void
    {
        if (!isset($n->attrs[$name])) return;
        $tag = $p->doc->cut($n->start, $n->openEnd);
        if (preg_match('/\s' . preg_quote($name, '/') . '(\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]*))?/i', $tag, $m, PREG_OFFSET_CAPTURE)) {
            $sp->put($n->start + $m[0][1], $n->start + $m[0][1] + strlen($m[0][0]), '');
        }
    }

    // ---- the page of a column ----------------------------------------------------------------------------------------

    private function listPass(MkPage $p, MkSplice $sp): void
    {
        $c = $this->columns[$p->col];
        if (!$c['list']) return;
        $items = $c['list']['items'];
        $bar = $this->pagebar($p);
        $open = 'list' . ($bar ? ' num=' . count($items) . ' page=1' : '') . ($this->dated($items) ? ' order=date' : '');
        $this->loopInto($p, $sp, $items, $open, 'list', $c['list']);
        $this->done[$p->rel][] = '栏目的内容列表 → {' . $open . '}';
        if ($bar) $this->barPass($p, $sp, $bar);
    }

    /** The page bar: first, previous, next and last page, the numbers of the pages near this one, how many in all. */
    private function barPass(MkPage $p, MkSplice $sp, MkNode $bar): void
    {
        $bsp = new MkSplice($p->doc);
        $nums = [];
        foreach ($bar->find(fn (MkNode $x) => in_array($x->tag, ['a', 'span', 'li', 'b', 'strong', 'em', 'font', 'i'], true) && !$x->find(fn (MkNode $y) => in_array($y->tag, ['a', 'span', 'li', 'b', 'strong'], true))) as $x) {
            $t = $x->text();
            $a = $x->tag === 'a' ? $x : $x->closest('a');
            if (preg_match('/^\d{1,4}$/', $t)) {
                $nums[] = $x->closest('li') && $bar->contains($x->closest('li')) ? $x->closest('li') : ($a ?? $x);
                continue;
            }
            $href = function (string $v) use ($a, $bsp) {
                if ($a && isset($a->attrs['href']) && $a->attrs['href'][1] >= 0) $bsp->put($a->attrs['href'][1], $a->attrs['href'][2], $v);
            };
            if (preg_match(MK_BAR_FIRST, $t)) $href('{page:index}');
            elseif (preg_match(MK_BAR_PREV, $t)) $href('{if({page:pre})}{page:pre}{else}javascript:;{/if}');
            elseif (preg_match(MK_BAR_NEXT, $t)) $href('{if({page:next})}{page:next}{else}javascript:;{/if}');
            elseif (preg_match(MK_BAR_LAST, $t)) $href('{page:last}');
        }
        $re = '/(共\s*)(\d+)(\s*条)|(共\s*)(\d+)(\s*页)|(\d+)\s*\/\s*(\d+)(?=\s*页|\s*$)|(第\s*)(\d+)(\s*页)|(page\s*)(\d+)(\s*of\s*)(\d+)|(total[:：]?\s*)(\d+)/iu';
        foreach ($this->textNodes($bar) as $t) {
            if (!preg_match($re, $t->raw) || $this->inside($t, $nums)) continue;
            $bsp->put($t->start, $t->end, $this->replaceIn($bsp, $t->start, $t->end, $re, function ($m) {
                return match (true) {
                    ($m[1] ?? '') !== '' => $m[1] . '{page:rows}' . $m[3],
                    ($m[4] ?? '') !== '' => $m[4] . '{page:count}' . $m[6],
                    ($m[7] ?? '') !== '' => '{page:current}/{page:count}',
                    ($m[9] ?? '') !== '' => $m[9] . '{page:current}' . $m[11],
                    ($m[12] ?? '') !== '' => $m[12] . '{page:current}' . $m[14] . '{page:count}',
                    default => $m[16] . '{page:rows}',
                };
            }));
        }
        $nums = array_values(array_unique($nums, SORT_REGULAR));
        if ($nums) {
            $cur = $other = null;
            foreach ($nums as $n) {
                $isCur = $n->tag !== 'a' && !$n->first('a') || array_filter($n->classes(), 'mk_state_class') || isset($n->attrs['aria-current'])
                    || ($n->first('a') && array_filter($n->first('a')->classes(), 'mk_state_class'));
                if ($isCur) $cur ??= $n;
                else $other ??= $n;
            }
            $url = "{{ _n == 1 ? cms_paging('index') : cms_paging('index') ~ 'page/' ~ _n ~ '/' }}";
            $one = function (MkNode $n) use ($p, $url) {
                $isp = new MkSplice($p->doc);
                $a = $n->tag === 'a' ? $n : $n->first('a');
                if ($a && isset($a->attrs['href']) && $a->attrs['href'][1] >= 0) $isp->put($a->attrs['href'][1], $a->attrs['href'][2], $url);
                if ($t = $this->textNodes($n)[0] ?? null) $this->putText($isp, $t, '{{ _n }}');
                return $this->plainPart($p, $n->start, $n->end, $isp);
            };
            $curT = $cur ? $one($cur) : $one($other);
            // A list of one page shows only its own number: the others link like the first and last page do.
            $othT = $other ? $one($other) : ($cur->tag === 'a' || $cur->first('a') ? $curT : "<a href=\"$url\">{{ _n }}</a>");
            $gap = count($nums) > 1 ? $p->doc->cut($nums[0]->end, $nums[1]->start) : '';
            $sep = trim($gap) === '' ? $gap : $this->plainPart($p, $nums[0]->end, $nums[1]->start);
            $loop = "{% set _pc = cms_paging('count') %}{% set _pn = cms_paging('current') %}{% for _n in max(1, _pn - 2)..max(1, min(_pc, _pn + 2)) %}"
                . ($sep !== '' ? "{% if not loop.first %}$sep{% endif %}" : '') . "{% if _n == _pn %}$curT{% else %}$othT{% endif %}{% endfor %}";
            $bsp->put($nums[0]->start, end($nums)->end, $loop);
        }
        $sp->put($bar->start, $bar->end, $this->plainPart($p, $bar->start, $bar->end, $bsp));
        $this->done[$p->rel][] = '分页条 → {page:…}';
    }

    private function inside(MkNode $n, array $boxes): bool
    {
        foreach ($boxes as $b) if ($b === $n || $b->contains($n)) return true;
        return false;
    }

    /** The trail (当前位置：首页 > 产品中心 > …): the element with a link to the home page and the links of the columns. */
    public function crumb(MkPage $p): ?MkNode
    {
        $key = spl_object_id($p);
        if (array_key_exists($key, $this->crumbs)) return $this->crumbs[$key];
        $found = null;
        if ($p->kind !== 'home') {
            [$a, $b] = $this->middle($p);
            foreach ($p->doc->body()->find(fn (MkNode $n) => in_array($n->tag, ['div', 'p', 'span', 'ul', 'ol', 'nav', 'section', 'td', 'li', 'h2', 'h3', 'h4', 'h5', 'dd', 'em', 'strong', 'font'], true)) as $n) {
                if ($n->start < $a || $n->end > $b) continue;
                $text = $n->text();
                if ($text === '' || mb_strlen($text) > 160 || ($p->nav && ($p->nav->contains($n) || $n->contains($p->nav)))) continue;
                $home = null;
                foreach ($n->all('a') as $x) {
                    $l = $this->link($p, $x);
                    if (($l['t'] === 'page' && $l['rel'] === $this->home) || preg_match(MK_HOME_WORDS, $x->text())) $home ??= $x;
                }
                // The item of the link home alone (<li class="breadcrumb-item"><a>Home</a></li>) is no trail.
                if (!$home || $text === $home->text()) continue;
                $word = preg_match('/当前位置|您的位置|你的位置|所在位置|现在位置|位置\s*[:：]|you are here|current location|location\s*[:：]/iu', $text)
                    || preg_match('/crumb|bread|position|location|weizhi|(^|[\s_-])(pos|dqwz|mbx|path|place|site-?path)([\s_-]|$)/', $n->names());
                $sep = preg_match('/[>»›→]|\s\/\s/u', $text) || ($n->tag === 'ol' || $n->tag === 'ul') && count($n->all('a')) <= 6;
                if ($word || ($sep && count($n->all('a')) <= 6 && mb_strlen($text) <= 80)) $found = $n;
            }
        }
        return $this->crumbs[$key] = $found;
    }

    /** {position}: the link home stays, the columns (and on an entry's page the entry itself) come from the trail of the page. */
    private function crumbPass(MkPage $p, MkSplice $sp, int $a, int $b): void
    {
        $c = $this->crumb($p);
        if (!$c || $c->start < $a || $c->end > $b) return;
        $links = $c->all('a');
        $homeA = null;
        foreach ($links as $x) {
            $l = $this->link($p, $x);
            if (($l['t'] === 'page' && $l['rel'] === $this->home) || preg_match(MK_HOME_WORDS, $x->text())) {
                $homeA = $x;
                break;
            }
        }
        if (!$homeA) return;
        $after = array_values(array_filter($links, fn ($x) => $x->start > $homeA->start));
        $active = $p->kind === 'item' ? $this->detail($p)['title'] : ($p->col !== null ? $this->columns[$p->col]['name'] : '');
        $li = $homeA->closest('li');
        if ($li && $c->contains($li) && $li->parent && ($li->parent === $c || $c->contains($li->parent))) {
            // A trail of list items.
            $lis = array_values(array_filter($li->parent->elements(), fn ($n) => $n->tag === 'li' && $n->start > $li->start));
            if (!$lis) return;
            $linkLi = null;
            $textLi = null;
            foreach ($lis as $n) {
                if ($n->first('a')) $linkLi ??= $n;
                else $textLi = $n;
            }
            $open = '<li>';
            if (!$linkLi && $textLi) {
                // Only the item of the page: the others are built like it, without its state, with a link.
                $open = preg_replace('/\s+aria-current\s*=\s*("[^"]*"|\x27[^\x27]*\x27|[^\s>]+)/i', '', $p->doc->cut($textLi->start, $textLi->openEnd));
                $open = preg_replace_callback('/(\sclass\s*=\s*")([^"]*)"/i', fn ($m) => $m[1] . implode(' ', array_filter(preg_split('/\s+/', $m[2]), fn ($c) => $c !== '' && !mk_state_class($c))) . '"', $open);
            }
            $link = $linkLi ? $this->crumbItem($p, $linkLi) : $open . '<a href="[position:link]">[position:name]</a></li>';
            $item = $textLi ? '{if([position:active])}' . $this->crumbText($p, $textLi, $active) . '{else}' . $link . '{/if}' : $link;
            $gap = $p->doc->cut($li->end, $lis[0]->start);
            $sp->put($li->end, end($lis)->end, '{position}' . (trim($gap) === '' ? $gap : $this->plainPart($p, $li->end, $lis[0]->start)) . $item . '{/position}');
        } else {
            $end = $c->closeStart;
            $tail = $after ? end($after)->end : $homeA->end;
            $trail = mk_clean($p->doc->cut($tail, $end));
            $sepEnd = $after ? $after[0]->start : $this->sepEnd($p, $homeA->end, $end);
            $sep = $this->plainPart($p, $homeA->end, $sepEnd);
            $link = $after ? $this->crumbItem($p, $after[0]) : '<a href="[position:link]">[position:name]</a>';
            $lastText = trim(preg_replace('/^[\s>»›→\/|-]+/u', '', $trail) ?? '');
            $item = $lastText !== '' ? '{if([position:active])}' . ($lastText === $active || $lastText === '' ? '[position:name]' : htmlspecialchars($lastText, ENT_NOQUOTES)) . '{else}' . $link . '{/if}' : $link;
            $sp->put($homeA->end, $end, '{position}' . $sep . $item . '{/position}');
        }
        $this->done[$p->rel][] = '当前位置 → {position}';
    }

    /** Where the separator after the link home ends, when no other link follows: before the first letter of the next name. */
    private function sepEnd(MkPage $p, int $from, int $to): int
    {
        $s = $p->doc->cut($from, $to);
        return preg_match('/^(\s|&gt;|&raquo;|&rsaquo;|[>»›→\/|-]|&nbsp;)*/u', $s, $m) ? $from + strlen($m[0]) : $from;
    }

    private function crumbItem(MkPage $p, MkNode $n): string
    {
        $isp = new MkSplice($p->doc);
        $a = $n->tag === 'a' ? $n : $n->first('a');
        if ($a && isset($a->attrs['href']) && $a->attrs['href'][1] >= 0) $isp->put($a->attrs['href'][1], $a->attrs['href'][2], '[position:link]');
        if ($a && ($t = $this->textNodes($a)[0] ?? null)) $this->putText($isp, $t, '[position:name]');
        if ($a && isset($a->attrs['title']) && $a->attrs['title'][1] >= 0) $isp->put($a->attrs['title'][1], $a->attrs['title'][2], '[position:name]');
        foreach ($n->classes() as $cl) if (mk_state_class($cl)) $this->stateAttr($p, $isp, $n, $cl, '[position:active]');
        return $this->plainPart($p, $n->start, $n->end, $isp);
    }

    private function crumbText(MkPage $p, MkNode $n, string $active): string
    {
        $isp = new MkSplice($p->doc);
        $t = $this->textNodes($n)[0] ?? null;
        if ($t && (mk_clean($t->raw) === $active || mb_strlen(mk_clean($t->raw)) > 6)) $this->putText($isp, $t, '[position:name]');
        return $this->plainPart($p, $n->start, $n->end, $isp);
    }

    // ---- the page of an entry, a single page ---------------------------------------------------------------------------

    /** The field of a model that holds the text of an entry, and the one of its pictures. */
    private function bodyField(string $model): string
    {
        return match ($model) {
            'product' => 'details',
            'page' => 'content',
            default => 'body',
        };
    }

    private function itemPass(MkPage $p, MkSplice $sp, int $a, int $b): void
    {
        $d = $this->detail($p);
        $model = $this->columns[$p->col]['model'];
        if ($d['titleNode'] && ($t = $this->textNodes($d['titleNode'])[0] ?? null)) $this->putText($sp, $t, '{content:title}');
        if ($d['dateAt'] && !isset($d['dateAt']['split'])) {
            $at = $d['dateAt']['text']->start + $d['dateAt']['at'];
            $sp->put($at, $at + $d['dateAt']['len'], '{content:date style=' . $this->quote($d['dateAt']['style']) . '}');
        }
        if ($d['specRows']) {
            $rows = $d['specRows'];
            $first = $rows[0][2];
            $isp = new MkSplice($p->doc);
            foreach ($first->tag === '#text' ? [$first] : $this->textNodes($first) as $t) {
                $raw = $t->raw;
                $label = preg_quote($rows[0][0], '/');
                if (preg_match("/^(\s*)($label)(\s*[：:]\s*)(.*?)(\s*)$/su", mk_decode($raw), $m) && $m[4] !== '') {
                    $isp->put($t->start, $t->end, $m[1] . '[field:label]' . htmlspecialchars($m[3], ENT_NOQUOTES) . '[field:value]' . $m[5]);
                    break;
                }
                if (mk_clean($raw) === $rows[0][0]) $this->putText($isp, $t, '[field:label]');
                elseif (preg_match('/^\s*' . $label . '\s*([:：])\s*$/u', mk_decode($raw), $m)) $this->putText($isp, $t, '[field:label]' . $m[1]);
                elseif (mk_clean($raw) === $rows[0][1]) $this->putText($isp, $t, '[field:value]');
            }
            $gap = count($rows) > 1 ? [$rows[0][2]->end, $rows[1][2]->start] : null;
            $sp->put($first->start, end($rows)[2]->end, $this->loop($p, 'field gid=specs filled=1', $this->plainPart($p, $first->start, $first->end, $isp), $gap));
            $this->done[$p->rel][] = '参数 → {field gid=specs}';
        }
        if ($d['author']) {
            $at = $d['author']['text']->start + $d['author']['at'];
            $sp->put($at, $at + $d['author']['len'], '{content:author}');
        }
        $photos = 0;
        if ($d['cover']) {
            $img = $d['cover'];
            $photos = 1;
            $isp = new MkSplice($p->doc);
            if (isset($img->attrs['src']) && $img->attrs['src'][1] >= 0) $isp->put($img->attrs['src'][1], $img->attrs['src'][2], '{content:cover}');
            if (isset($img->attrs['alt']) && $img->attrs['alt'][1] >= 0) $isp->put($img->attrs['alt'][1], $img->attrs['alt'][2], '{content:title}');
            foreach (['srcset', 'data-srcset', 'sizes'] as $att) $this->dropAttr($p, $isp, $img, $att);
            foreach (['data-original', 'data-src', 'lay-src', 'data-lazy'] as $att) if (isset($img->attrs[$att]) && $img->attrs[$att][1] >= 0) $isp->put($img->attrs[$att][1], $img->attrs[$att][2], '{content:cover}');
            $sp->put($img->start, $img->end, $this->plainPart($p, $img->start, $img->end, $isp)); // left out by itself without a cover
        }
        if ($d['bodyNode']) $this->bodyInto($p, $sp, $d['bodyNode'], $this->bodyField($model), $photos);
        // The summary the list shows, when the page shows it as well (<p class="lead">).
        $summary = $this->entries[$p->record['entry'] ?? -1]['summary'] ?? '';
        if ($summary !== '') {
            foreach ($this->textNodes($p->doc->body()) as $t) {
                if ($t->start >= $a && $t->end <= $b && !$sp->taken($t->start, $t->end) && mk_clean($t->raw) === $summary) {
                    $this->putText($sp, $t, '{content:summary}');
                    break;
                }
            }
        }
        $this->prevNext($p, $sp, $a, $b);
    }

    /** The text of an entry: {content:FIELD}, then its pictures after those before it ({pics start=…}). */
    private function bodyInto(MkPage $p, MkSplice $sp, MkNode $body, string $field, int $before): void
    {
        $pics = '';
        $img = $body->first('img');
        if ($img) {
            $box = $img;
            while ($box->parent && $box->parent !== $body && $box->parent->text() === '' && count($box->parent->all('img')) === 1) $box = $box->parent;
            $isp = new MkSplice($p->doc);
            if (isset($img->attrs['src']) && $img->attrs['src'][1] >= 0) $isp->put($img->attrs['src'][1], $img->attrs['src'][2], '[pics:src]');
            if (isset($img->attrs['alt']) && $img->attrs['alt'][1] >= 0) $isp->put($img->attrs['alt'][1], $img->attrs['alt'][2], '{content:title}');
            foreach (['srcset', 'data-srcset', 'sizes', 'width', 'height', 'style'] as $att) $this->dropAttr($p, $isp, $img, $att);
            foreach (['data-original', 'data-src', 'lay-src', 'data-lazy'] as $att) if (isset($img->attrs[$att]) && $img->attrs[$att][1] >= 0) $isp->put($img->attrs[$att][1], $img->attrs[$att][2], '[pics:src]');
            $pics = '{pics field=photos' . ($before ? ' start=' . ($before + 1) : '') . '}' . $this->plainPart($p, $box->start, $box->end, $isp) . '{/pics}';
        }
        $sp->put($body->openEnd, $body->closeStart, "{content:$field}" . $pics);
        $this->done[$p->rel][] = "正文 → {content:$field}" . ($pics !== '' ? '、{pics}' : '');
    }

    /** The lines 上一篇：… and 下一篇：…: the entry before and after this one, or the words for none. */
    private function prevNext(MkPage $p, MkSplice $sp, int $a, int $b): void
    {
        $lines = [];
        foreach ($p->doc->body()->find(fn (MkNode $n) => in_array($n->tag, ['p', 'li', 'div', 'span', 'dd', 'td', 'em'], true)) as $n) {
            if ($n->start < $a || $n->end > $b || $sp->taken($n->start, $n->end) || mb_strlen($n->text()) > 120 || count($n->all('a')) > 1) continue;
            foreach (['pre' => MK_PREV, 'next' => MK_NEXT] as $which => $re) {
                if (!preg_match($re, $n->text())) continue;
                if (isset($lines[$which]) && $lines[$which]->contains($n)) $lines[$which] = $n; // the innermost
                else $lines[$which] ??= $n;
            }
        }
        if (!$lines) return;
        $proto = null;
        foreach ($lines as $n) if ($n->first('a')) $proto ??= $n->first('a');
        $none = '';
        foreach ($lines as $n) if (!$n->first('a')) $none = trim(preg_replace([MK_PREV, MK_NEXT], '', $n->text()) ?? '');
        if ($none === '') $none = $this->lang === 'zh' ? '没有了' : 'None';
        // A site may call the entry after this one in its list 上一篇 (the older one): the words stay, the links swap.
        $near = $this->near($p);
        $shown = fn (string $w) => ($x = ($lines[$w] ?? null)?->first('a')) ? mk_clean($x->text()) : null;
        $title = fn (string $w) => isset($near[$w]) ? $this->entries[$near[$w]]['title'] : null;
        $swap = ($shown('pre') !== null && $shown('pre') === $title('next')) || ($shown('next') !== null && $shown('next') === $title('pre'));
        foreach ($lines as $line => $n) {
            $which = $swap ? ($line === 'pre' ? 'next' : 'pre') : $line;
            // From the end of the words 上一篇： to the end of the line.
            $label = null;
            foreach ($this->textNodes($n) as $t) {
                if (preg_match($line === 'pre' ? MK_PREV : MK_NEXT, ltrim(mk_decode($t->raw)), $m)) {
                    $label = $t;
                    break;
                }
            }
            if (!$label) continue;
            if ($label->parent === $n) {
                $lead = strlen($label->raw) - strlen(ltrim($label->raw));
                $raw = ltrim($label->raw);
                $from = $label->start + $lead + strlen(preg_match('/^(上一篇|上一条|上一个|上一則|上一则|前一篇|上篇|下一篇|下一条|下一个|下一則|下一则|后一篇|下篇|previous|prev|next)\s*(?:[:：]|&#65306;)?\s*/iu', $raw, $mm) ? $mm[0] : '');
            } else {
                for ($x = $label; $x->parent !== $n; $x = $x->parent);
                $from = $x->end;
            }
            if ($proto) {
                $isp = new MkSplice($p->doc);
                if (isset($proto->attrs['href']) && $proto->attrs['href'][1] >= 0) $isp->put($proto->attrs['href'][1], $proto->attrs['href'][2], "{content:{$which}link}");
                if (isset($proto->attrs['title']) && $proto->attrs['title'][1] >= 0) $isp->put($proto->attrs['title'][1], $proto->attrs['title'][2], "{content:{$which}title}");
                if ($t = $this->textNodes($proto)[0] ?? null) $this->putText($isp, $t, "{content:{$which}title}");
                $link = $this->plainPart($p, $proto->start, $proto->end, $isp);
            } else {
                $link = "<a href=\"{content:{$which}link}\">{content:{$which}title}</a>";
            }
            $sp->put($from, $n->closeStart, "{if({content:{$which}link})}$link{else}" . htmlspecialchars($none, ENT_NOQUOTES) . '{/if}');
        }
        $this->done[$p->rel][] = '上一篇、下一篇 → {content:prelink}…';
    }

    /** The entries before and after the entry of page $p in its column, as the CMS orders them: pre, next => key. */
    private function near(MkPage $p): array
    {
        $k = $p->kind === 'item' ? $p->record['entry'] ?? null : null;
        if ($k === null) return [];
        $same = array_keys(array_filter($this->entries, fn ($e) => $e['column'] === $this->entries[$k]['column']));
        $at = (int) array_search($k, $same, true);
        return array_filter(['pre' => $same[$at - 1] ?? null, 'next' => $same[$at + 1] ?? null], fn ($x) => $x !== null);
    }

    /** The pages of the entries before and after the entry of page $p in its column: rel => [pre or next, title]. */
    private function nearTargets(MkPage $p): array
    {
        $out = [];
        foreach ($this->near($p) as $which => $k) if ($this->entries[$k]['target'] !== null) $out[$this->entries[$k]['target']] = [$which, $this->entries[$k]['title']];
        return $out;
    }

    /** Links to the entry before and after this one by their titles alone (&larr; Packing light, Choosing a headlamp &rarr;). */
    private function nearLinks(MkPage $p, MkSplice $sp, int $a, int $b): void
    {
        $near = $this->nearTargets($p);
        $found = false;
        foreach ($p->doc->body()->all('a') as $x) {
            if ($x->start < $a || $x->end > $b || $sp->taken($x->start, $x->end)) continue;
            $l = $this->link($p, $x);
            if ($l['t'] !== 'page' || !isset($near[$l['rel']])) continue;
            [$which, $title] = $near[$l['rel']];
            $t = null;
            foreach ($this->textNodes($x) as $n) if (str_contains(mk_decode($n->raw), $title)) $t = $n;
            if ($t === null || mb_strlen(mk_clean($x->text())) > mb_strlen($title) + 12) continue;
            $isp = new MkSplice($p->doc);
            if (isset($x->attrs['href']) && $x->attrs['href'][1] >= 0) $isp->put($x->attrs['href'][1], $x->attrs['href'][2], "{content:{$which}link}");
            if (isset($x->attrs['title']) && $x->attrs['title'][1] >= 0) $isp->put($x->attrs['title'][1], $x->attrs['title'][2], "{content:{$which}title}");
            $needle = str_contains($t->raw, $title) ? $title : htmlspecialchars($title, ENT_NOQUOTES);
            if (($from = strpos($t->raw, $needle)) === false) continue;
            $isp->put($t->start + $from, $t->start + $from + strlen($needle), "{content:{$which}title}");
            // A link on one line is left out by itself without its title; one over several lines may keep its own text.
            $link = $this->plainPart($p, $x->start, $x->end, $isp);
            $sp->put($x->start, $x->end, str_contains($link, "\n") ? "{if({content:{$which}link})}$link{/if}" : $link);
            $found = true;
        }
        if ($found) $this->done[$p->rel][] = '上一篇、下一篇 → {content:prelink}…';
    }

    private function singlePass(MkPage $p, MkSplice $sp): void
    {
        if ($p->main) $this->bodyInto($p, $sp, $p->main, 'content', 0);
    }

    // ---- words and addresses -----------------------------------------------------------------------------------------

    /** The names of columns: of this page's column {sort:name}, of its top {sort:topname}; on the home page {sort:name scode=…}. */
    private function namePass(MkPage $p, MkSplice $sp, int $a, int $b): void
    {
        foreach ($this->leaves($p->doc->body()) as $n) {
            if ($n->start < $a || $n->end > $b || isset(MK_RAW[$n->tag])) continue;
            $t = null;
            foreach ($n->children as $c) if ($c->tag === '#text' && mk_clean($c->raw) !== '') {
                $t = $c;
                break;
            }
            if (!$t || $sp->taken($t->start, $t->end) || mk_clean($t->raw) !== $n->text()) continue;
            $text = $n->text();
            $slug = $this->columnNamed($text, $p);
            if ($slug === null) {
                // A link to a column, with its name.
                $a2 = $n->tag === 'a' ? $n : $n->closest('a');
                $l = $a2 ? $this->link($p, $a2) : ['t' => ''];
                if ($l['t'] === 'page' && isset($this->colOf[$l['rel']]) && $this->columns[$this->colOf[$l['rel']]]['name'] === $text) {
                    $this->putText($sp, $t, '{sort:name scode=' . $this->colOf[$l['rel']] . '}');
                }
                continue;
            }
            if ($p->col !== null && $this->ownCol($p, $n)) {
                // The top column's name stays on the pages of the columns below it and of the entries, as on this page.
                $tag = $slug === $this->topOf($p->col) ? '{sort:topname}' : '{sort:name}';
                $this->putText($sp, $t, $tag);
                $sib = $this->nextElement($n);
                if ($sib && !$sib->elements() && $this->columns[$slug]['intro'] !== '' && $sib->text() === $this->columns[$slug]['intro'] && ($st = $this->textNodes($sib)[0] ?? null)) {
                    $this->putText($sp, $st, $tag === '{sort:name}' ? '{sort:intro}' : '{sort:intro scode={sort:tcode}}');
                }
            } elseif ($p->col === null) {
                $this->putText($sp, $t, "{sort:name scode=$slug}");
                $sib = $this->nextElement($n);
                if ($sib && !$sib->elements() && $this->columns[$slug]['intro'] !== '' && $sib->text() === $this->columns[$slug]['intro'] && ($st = $this->textNodes($sib)[0] ?? null)) {
                    $this->putText($sp, $st, "{sort:intro scode=$slug}");
                }
            }
        }
    }

    /** Whether $n is in the own part of a column's page (the name there is the page's own), not a partial. */
    private function ownCol(MkPage $p, MkNode $n): bool
    {
        [$a, $b] = $this->ownRange($p);
        return $p->template !== '' && $n->start >= $a && $n->end <= $b;
    }

    /** The site's own words: its name, phone, e-mail, address … as {site:…}, the year of the copyright as {page:year}. */
    private function sitePass(MkPage $p, MkSplice $sp, int $a, int $b): void
    {
        $values = [];
        foreach (['company.name', 'company.address', 'email', 'company.phone', 'company.mobile', 'company.fax', 'whatsapp', 'company.qq', 'company.postcode', 'company.person', 'icp'] as $k) {
            $v = $this->site[$k] ?? '';
            if ($v === '' || mb_strlen($v) < ($k === 'company.person' ? 2 : 5)) continue;
            $values[$v] ??= $k;
        }
        // The site's name as the titles write it (Northwind Outdoor), in the footer, the logo's alt.
        $name = $this->titleForm['site'] ?? '';
        if ($name !== '' && $name !== ($this->site['company.name'] ?? null) && mb_strlen($name) >= 4 && mb_strlen($name) <= 20) {
            $this->site['siteName'] = $name;
            $values[$name] ??= 'siteName';
        }
        uksort($values, fn ($x, $y) => strlen((string) $y) <=> strlen((string) $x));
        foreach ($p->doc->root->walk() as $n) {
            if ($n->start < $a || $n->end > $b) continue;
            if ($n->tag === '#text') {
                if (!$n->parent || isset(MK_RAW[$n->parent->tag]) || $sp->taken($n->start, $n->end)) continue;
                [$dec, $map] = mk_raw_map($n->raw);
                $hits = [];
                foreach ($values as $v => $k) {
                    $re = '/' . preg_replace('/\\\\ /', '[\s\x{00A0}\x{3000}]+', preg_quote((string) $v, '/')) . '/u';
                    if (!preg_match_all($re, $dec, $m, PREG_OFFSET_CAPTURE)) continue;
                    foreach ($m[0] as [$s, $at]) $hits[] = [$at, $at + strlen($s), '{site:' . site_tag($k) . '}'];
                }
                // The year of the copyright.
                if (preg_match('/copyright|©|版权/iu', $n->parent->text()) && preg_match_all('/(?<!\d)(?:19|20)\d{2}(?!\d)/', $dec, $m, PREG_OFFSET_CAPTURE)) {
                    [$y, $at] = end($m[0]);
                    if ((int) $y >= (int) date('Y') - 6) $hits[] = [$at, $at + 4, '{page:year}'];
                }
                usort($hits, fn ($x, $y) => [$x[0], $y[1]] <=> [$y[0], $x[1]]);
                $end = -1;
                foreach ($hits as [$s, $e, $with]) {
                    if ($s < $end) continue;
                    $sp->put($n->start + $map[$s], $n->start + $map[$e], $with);
                    $end = $e;
                }
                continue;
            }
            if (!$n->isElement()) continue;
            foreach (['alt', 'title'] as $att) {
                if (!isset($n->attrs[$att]) || $n->attrs[$att][1] < 0 || $sp->taken($n->attrs[$att][1], $n->attrs[$att][2])) continue;
                $v = mk_clean($n->attr($att) ?? '');
                if ($v !== '' && isset($values[$v])) $sp->put($n->attrs[$att][1], $n->attrs[$att][2], '{site:' . site_tag($values[$v]) . '}');
            }
            if ($n->tag === 'a' && isset($n->attrs['href']) && $n->attrs['href'][1] >= 0 && !$sp->taken($n->attrs['href'][1], $n->attrs['href'][2])) {
                $href = trim($n->attr('href') ?? '');
                if (preg_match('/^mailto:\s*([^?]+)(.*)$/i', $href, $m) && trim($m[1]) === ($this->site['email'] ?? '')) $sp->put($n->attrs['href'][1], $n->attrs['href'][2], 'mailto:{site:email}' . htmlspecialchars($m[2]));
                elseif (preg_match('/^tel:\s*(.+)$/i', $href, $m)) {
                    $digits = preg_replace('/\D/', '', $m[1]);
                    foreach (['company.phone', 'company.mobile'] as $k) {
                        if (($this->site[$k] ?? '') !== '' && $digits === preg_replace('/\D/', '', $this->site[$k])) {
                            $sp->put($n->attrs['href'][1], $n->attrs['href'][2], '{site:' . site_tag($k) . '|tel_link}');
                            break;
                        }
                    }
                }
            }
        }
    }

    /** Addresses: pages of the site as the addresses of the columns, files as /assets/…, links to nothing as javascript:;. */
    private function urlPass(MkPage $p, MkSplice $sp, int $a, int $b): void
    {
        foreach ($p->doc->root->find(fn (MkNode $n) => $n->start >= $a && $n->end <= $b) as $n) {
            foreach ($n->attrs as $name => [$value, $vs, $ve]) {
                if ($vs < 0 || $sp->taken($vs, $ve)) continue;
                if (in_array($name, MK_URL_ATTRS, true)) {
                    if ($name === 'href' && !in_array($n->tag, ['a', 'area', 'link'], true) || ($name === 'data-url' || $name === 'data-href') && !preg_match('/^[\w.\/-]+\.\w{2,5}$/', $value)) continue;
                    $to = $this->urlOf($p, $value, $n, $name, $a, $b);
                    if ($to !== null) $sp->put($vs, $ve, $this->attrValue($p, $vs, $ve, $to));
                } elseif ($name === 'srcset' || $name === 'data-srcset') {
                    // The address of each candidate: the first word, after a comma.
                    $to = $this->replaceIn($sp, $vs, $ve, '/(?:^|,)\s*\K[^\s,]+/', fn ($m) => $this->urlOf($p, mk_decode($m[0]), $n, 'src', $a, $b));
                    $sp->put($vs, $ve, $this->attrValue($p, $vs, $ve, $to));
                } elseif ($name === 'style' && stripos($value, 'url(') !== false) {
                    $sp->put($vs, $ve, $this->attrValue($p, $vs, $ve, $this->cssUrls($p, $sp, $vs, $ve)));
                } elseif ($name === 'content' && $n->tag === 'meta' && preg_match('/^(og:image|twitter:image|msapplication-tileimage)$/i', $kind = ($n->attr('property') ?? '') . ($n->attr('name') ?? ''))) {
                    $to = $this->urlOf($p, $value, $n, 'src', $a, $b);
                    // A share image is the page's own ({page:image}), else the one the old site had.
                    $share = preg_match('/^(og|twitter):image$/i', $kind) && preg_match('~^/[^\'"\s{}\[\]]*$~', (string) $to);
                    if ($to !== null && str_starts_with($to, '/')) $sp->put($vs, $ve, $share ? "{page:image default='{page:base_url}$to'}" : '{page:base_url}' . $to);
                }
            }
            if ($n->tag === 'style' && ($t = $n->children[0] ?? null) && $t->tag === '#text' && stripos($t->raw, 'url(') !== false && !$sp->taken($t->start, $t->end)) {
                $sp->put($t->start, $t->end, $this->cssUrls($p, $sp, $t->start, $t->end));
            }
        }
    }

    /** An attribute value as the template writes it: in quotes (a value without quotes gets them). */
    private function attrValue(MkPage $p, int $vs, int $ve, string $to): string
    {
        $q = $vs > 0 ? $p->src()[$vs - 1] : '';
        return $q === '"' || $q === "'" ? $to : '"' . $to . '"';
    }

    /** The CSS of the page from $a to $b as template text, the addresses of its url(…) as those of the theme's files. */
    private function cssUrls(MkPage $p, MkSplice $sp, int $a, int $b): string
    {
        return $this->replaceIn($sp, $a, $b, '/url\(\s*(&quot;|["\']?)([^"\')]*?)\1\s*\)/i', function ($m) use ($p) {
            $to = str_starts_with(trim($m[2]), 'data:') ? null : $this->urlOf($p, mk_decode($m[2]), null, 'src', 0, 0);
            return $to === null ? null : 'url(' . $m[1] . $to . $m[1] . ')';
        });
    }

    /**
     * The page's text from $a to $b as template text: each match of $re in it replaced by the template text $fn returns
     * for the match's groups (null keeps it), the rest as literal() text, which shows as itself.
     */
    private function replaceIn(MkSplice $sp, int $a, int $b, string $re, Closure $fn): string
    {
        $out = '';
        $at = $a;
        preg_match_all($re, $sp->doc->cut($a, $b), $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($all as $m) {
            $to = $fn(array_column($m, 0));
            if ($to === null) continue;
            $out .= $sp->literal($at, $a + $m[0][1]) . $to;
            $at = $a + $m[0][1] + strlen($m[0][0]);
        }
        return $out . $sp->literal($at, $b);
    }

    /**
     * Where an address of the page goes in the theme: null to keep it. A page of the site: its column's address; the
     * home page {lang:home}; a file /assets/…; a link to nothing javascript:; (the build checks every link).
     */
    private function urlOf(MkPage $p, string $url, ?MkNode $n, string $attr, int $a, int $b): ?string
    {
        $l = $this->resolve($p->rel, $url);
        $isLink = $attr === 'href' && $n && $n->tag !== 'link';
        switch ($l['t']) {
            case 'external':
            case 'special':
                return null;
            case 'empty':
                return $isLink && $n && isset($n->attrs['href']) ? 'javascript:;' : null;
            case 'hash':
                $f = $l['frag'];
                if ($f === '' || $f === '!' || !$this->hasId($p, $f, $a, $b)) return $isLink ? 'javascript:;' : null;
                return null;
            case 'page':
                $q = $this->pages[$l['rel']];
                if ($isLink || $attr === 'data-href' || $attr === 'data-url') {
                    $to = $l['rel'] === $this->home ? '{lang:home}' : ($q->col !== null ? '{sort:link scode=' . $q->col . '}' : '{lang:home}');
                    return $to;
                }
                return null;
            case 'page-skipped':
            case 'missing':
                if ($isLink) return 'javascript:;';
                if ($l['t'] === 'missing') $this->missing[$l['rel']] = true;
                return null;
            case 'file':
                $rel = $this->assetOf($p, $url, $n);
                if ($rel === null) return null;
                if ($n && $n->tag === 'img' && $attr === 'src') {
                    $kind = $this->siteImage($p, $n);
                    if ($kind !== '') return "{site:$kind default=" . $this->quote((string) $this->assetUrl($rel)) . '}';
                }
                return $this->assetUrl($rel);
        }
        return null;
    }

    /** Whether the page's text in $a…$b (or the header and the footer every page has) holds id="$frag". */
    private function hasId(MkPage $p, string $frag, int $a, int $b): bool
    {
        $re = '/\s(?:id|name)\s*=\s*["\']?' . preg_quote(rawurldecode($frag), '/') . '["\'\s>]/';
        if (preg_match($re, substr($p->src(), $a, max(0, $b - $a)))) return true;
        foreach ([[$this->refHead, 'h'], [$this->refFoot, 'f']] as [$r, $w]) {
            if (!$r) continue;
            [$ra, $rb] = $w === 'h' ? [0, $r->blocks[$r->headerCount - 1]->end] : [$r->blocks[count($r->blocks) - $r->footerCount]->start, strlen($r->src())];
            if (preg_match($re, substr($r->src(), $ra, $rb - $ra))) return true;
        }
        return false;
    }

    /** Whether a picture is the site's logo or its WeChat code: 'logo', 'wechat' or ''. */
    private function siteImage(MkPage $p, MkNode $img): string
    {
        $words = strtolower(($img->attr('src') ?? '') . ' ' . ($img->attr('alt') ?? '') . ' ' . $img->names() . ' ' . ($img->parent?->names() ?? '') . ' ' . ($img->parent?->parent?->names() ?? ''));
        if (preg_match('/二维码|微信|公众号|wechat|weixin|qrcode|qr-code|\bewm\b|erweima|ewm\./u', $words)) return 'wechat';
        $a = $img->closest('a');
        $home = $a && ($l = $this->link($p, $a)) && $l['t'] === 'page' && $l['rel'] === $this->home;
        if (preg_match('/logo/', $words) && ($home || $img->closest('header') || preg_match('/head|top|logo/', $img->parent?->names() ?? ''))) return 'logo';
        return '';
    }

    // ---- the templates --------------------------------------------------------------------------------------------

    /** The title of a page as its template sets it. */
    private function titleOf(MkPage $p): string
    {
        if ($p->kind === 'home' || $this->titleForm['same']) return '{site:title}';
        $name = $p->kind === 'item' ? '{content:title}' : '{sort:name}';
        $site = $this->titleSite();
        if ($site === '') return $name;
        $sep = $this->titleForm['sep'];
        return $this->titleForm['prefix'] ? $site . $sep . $name : $name . $sep . $site;
    }

    /**
     * The {set} line of a page's title and description, without what {page:title} and {page:description} give by
     * themselves (Pages::pageTitle()): nothing for the home page, no title for "name — 网站名称".
     */
    private function setLine(string $kind, string $title, string $description): string
    {
        $home = $kind === 'home';
        $set = '';
        if ($title !== ($home ? '{site:title}' : ($kind === 'item' ? '{content:title}' : '{sort:name}') . ' — {site:siteName}')) {
            $text = preg_replace('/\{[a-z]+:[A-Za-z.]+\}/', '', $title); // what is between the tags
            if (strpbrk($text, '\'"\\{}[]') !== false) $block = '{set title}' . preg_replace_callback('/\{[a-z]+:[A-Za-z.]+\}|[^{]+|\{/', fn ($m) => preg_match('/^\{[a-z]/', $m[0]) ? $m[0] : htmlspecialchars($m[0], ENT_NOQUOTES), $title) . "{/set}\n";
            else $set .= ' title=' . ($text === '' && substr_count($title, '{') === 1 ? $title : "'$title'");
        }
        if (!$home || $description !== '{site:description}') $set .= " description=$description";
        return ($block ?? '') . ($set === '' ? '' : "{set$set}\n");
    }

    /** The site's part of the titles: the company's name, the site's name, or a label when it is longer than a name. */
    private function titleSite(): string
    {
        $s = $this->titleForm['site'];
        if ($s === '') return '';
        if ($s === ($this->site['company.name'] ?? null)) return '{site:company}';
        if (mb_strlen($s) <= 20) {
            $this->site['siteName'] = $s;
            return '{site:siteName}';
        }
        $this->labels['site.suffix'] = $s;
        return '{label:site.suffix}';
    }

    private function descriptionOf(MkPage $p): string
    {
        return match ($p->kind) {
            'home' => '{site:description}',
            'item' => '{content:summary default={site:description}}',
            default => $this->introSubtitle ? '{site:description}' : '{sort:intro default={site:description}}',
        };
    }

    /** The {set} lines a page's template starts with: its title, description, and its own items of the head and the end. */
    private function setsOf(MkPage $p): string
    {
        $out = $this->setLine($p->kind, $this->titleOf($p), $this->descriptionOf($p));
        foreach (['head' => ['head_pre', 'head'], 'tail' => ['foot_pre', 'foot']] as $part => $names) {
            foreach ($this->extras($p, $part) as $k => $nodes) {
                if (!$nodes) continue;
                $text = implode("\n", array_map(fn (MkNode $n) => $this->plainPart($p, $n->start, $n->end), $nodes));
                $out .= "{set {$names[$k]}}$text{/set}\n";
            }
        }
        if ($p->headerCount > 0 && $this->refHead && $this->bodyAttrsVary() && ($attrs = $this->bodyAttrs($p)) !== '') {
            $out .= '{set body_attrs} ' . $this->plainPart($p, ($b = $p->doc->root->first('body'))->start + 5, $b->openEnd - 1) . "{/set}\n";
        }
        return $out;
    }

    /** The page templates: each page's sets, header, own part and footer; alike ones merged; the columns' choices. */
    private function assemble(array $reps): void
    {
        $byText = [];
        $named = [];
        foreach ($reps as $rel => $name) {
            $p = $this->pages[$rel];
            $t = $this->setsOf($p) . ($p->headerCount > 0 && $this->refHead ? '{include header}' : '') . $p->body . ($p->footerCount > 0 && $this->refFoot ? '{include footer}' : '');
            $kind = explode('-', $name)[0];
            // The same template for two columns: one file.
            $key = $kind . "\x1F" . $t;
            if (isset($byText[$key])) {
                $named[$name] = $byText[$key];
                continue;
            }
            $byText[$key] = $name;
            $named[$name] = $name;
            $this->templates[$name] = $t;
        }
        // The template each column uses: its page's, else its parent's; its entries' page, else one of the same model.
        $itemOfModel = [];
        foreach ($this->columns as $slug => $c) if (isset($named["item-$slug"])) $itemOfModel[$c['model']] ??= $named["item-$slug"];
        foreach ($this->columns as $slug => $c) {
            $list = $named["{$c['kind']}-$slug"] ?? null;
            $item = $named["item-$slug"] ?? null;
            for ($up = $c['parent']; ($list === null || $item === null) && $up !== null; $up = $this->columns[$up]['parent']) {
                $list ??= $named["{$c['kind']}-$up"] ?? null;
                $item ??= $named["item-$up"] ?? null;
            }
            $this->colTemplates[$slug] = [$list, $c['kind'] === 'list' ? ($item ?? $itemOfModel[$c['model']] ?? null) : null];
        }
        // The names the system needs: list, item and page (of the kind single), the one most columns use of each; the others
        // keep theirs, those of single pages as page-….
        $renamed = [];
        $rename = function (string $from, string $to, int $k) use (&$renamed): void {
            $this->templates[$to] = $this->templates[$from];
            unset($this->templates[$from]);
            $renamed[$from] = $to;
            foreach ($this->colTemplates as $slug => $t) if ($t[$k] === $from) $this->colTemplates[$slug][$k] = $to;
        };
        foreach (['list' => 0, 'item' => 1, 'single' => 0] as $kind => $k) {
            $use = [];
            foreach ($this->colTemplates as $slug => $t) if ($t[$k] !== null && str_starts_with($t[$k], "$kind-") && ($kind !== 'list' || $this->columns[$slug]['kind'] === 'list') && ($kind !== 'single' || $this->columns[$slug]['kind'] === 'single')) $use[$t[$k]] = ($use[$t[$k]] ?? 0) + 1;
            $file = $kind === 'single' ? 'page' : $kind;
            if (!$use) {
                $this->templates[$file] = $this->fallback($kind);
                continue;
            }
            arsort($use);
            $rename((string) array_key_first($use), $file, $k);
        }
        foreach (array_keys($this->templates) as $name) if (str_starts_with($name, 'single-')) $rename($name, 'page-' . substr($name, 7), 0);
        // Those of a model that uses others than these: named as the system names them, newslist and news.
        foreach (MK_MODEL_TEMPLATES as $model => $names) foreach ($names as $k => $name) {
            $main = $this->modelTemplate($model, $k);
            if (str_starts_with($main, $k ? 'item-' : 'list-') && !isset($this->templates[$name])) $rename($main, $name, $k);
        }
        foreach ($this->colTemplates as $slug => $t) {
            if ($t[0] === null) $this->colTemplates[$slug][0] = $this->columns[$slug]['kind'] === 'list' ? 'list' : 'page';
            if ($t[1] === null && $this->columns[$slug]['kind'] === 'list') $this->colTemplates[$slug][1] = 'item';
        }
        $this->templates['home'] ??= $this->fallback('home');
        foreach ($reps as $rel => $name) $this->pages[$rel]->template = $renamed[$named[$name]] ?? $named[$name];
    }

    /** A plain page template of a kind no page of the site was: the header, what the kind shows, the footer. */
    private function fallback(string $kind): string
    {
        $crumb = "<p class=\"crumb\">{page:position home={label:nav.home}}</p>\n";
        $this->labels['nav.home'] ??= $this->lang === 'zh' ? '首页' : 'Home';
        $main = match ($kind) {
            'home' => "<div class=\"wrap\">\n<h1>{site:title}</h1>\n<ul>{nav}<li><a href=\"[nav:link]\">[nav:name]</a></li>{/nav}</ul>\n</div>\n",
            'list' => "<div class=\"wrap\">\n$crumb<h1>{sort:name}</h1>\n<ul>{list num=12 page=1}<li><a href=\"[list:link]\">[list:title]</a> [list:date style='Y-m-d']</li>{/list}</ul>\n{page:bar}\n</div>\n",
            'item' => "<div class=\"wrap\">\n$crumb<h1>{content:title}</h1>\n{pics}<p><img src=\"[pics:src]\" alt=\"{content:title}\"></p>{/pics}\n{field type=richtext filled=1}[field:value]{/field}\n</div>\n",
            default => "<div class=\"wrap\">\n$crumb<h1>{content:title default={sort:name}}</h1>\n{content:content}\n{pics}<p><img src=\"[pics:src]\" alt=\"\"></p>{/pics}\n</div>\n",
        };
        $sets = $this->setLine($kind, $kind === 'home' ? '{site:title}' : ($kind === 'item' ? '{content:title}' : '{sort:name}') . ($this->titleSite() !== '' ? ($this->titleForm['sep'] ?: ' - ') . $this->titleSite() : ''),
            $kind === 'item' ? '{content:summary default={site:description}}' : '{site:description}');
        $frame = $this->refHead && $this->refFoot ? ['{include header}', '{include footer}']
            : ["<!doctype html>\n<html lang=\"{lang:html_lang}\">\n<head>\n<meta charset=\"utf-8\">\n<title>{page:title}</title>\n<meta name=\"description\" content=\"{page:description}\">\n<meta name=\"keywords\" content=\"{page:keywords}\">\n<meta property=\"og:image\" content=\"{page:image}\">\n{page:schema}\n</head>\n<body>\n", "{visit:code}</body>\n</html>\n"];
        return $sets . $frame[0] . "\n" . $main . $frame[1];
    }
}

/** Text of HTML with its entities decoded, and for each byte of it the offset in the raw text where it comes from. */
function mk_raw_map(string $raw): array
{
    $out = '';
    $map = [];
    $n = strlen($raw);
    for ($i = 0; $i < $n;) {
        if ($raw[$i] === '&' && preg_match('/\G&(#\d{1,7}|#x[0-9a-f]{1,6}|[a-z][a-z0-9]{1,31});?/i', $raw, $m, 0, $i)) {
            $dec = mk_decode($m[0]);
            if ($dec !== $m[0]) {
                for ($k = 0, $l = strlen($dec); $k < $l; $k++) $map[] = $i;
                $out .= $dec;
                $i += strlen($m[0]);
                continue;
            }
        }
        $map[] = $i;
        $out .= $raw[$i];
        $i++;
    }
    $map[] = $n;
    return [$out, $map];
}
