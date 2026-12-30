<?php
// 自动生成模板 (doc/CMS建设方案.md §23): static pages in, a theme out. TemplateMaker reads the pages of a site, finds
// what they share (the head, the header with the menu, the footer) and what each one is (the home page, the page of a
// column with its list, the page of an entry, a single page), and writes a theme of template/ whose tags give back
// these pages from the CMS: partials for the shared parts, a page template for each kind of page, the files of the
// pages (styles, scripts, images) under assets/, and theme.json with a starter that holds the menu as columns and the
// texts and pictures of the pages as content. Besides it: 栏目导入.csv for 栏目 › 导入, and 转换报告.txt.
// The parts: make.php reads and sorts the pages, convert.php finds the columns and entries, parts.php turns each part
// into tags, short.php writes them in their short forms, output.php writes and checks.
declare(strict_types=1);

require_once __DIR__ . '/html.php';
require_once __DIR__ . '/convert.php';
require_once __DIR__ . '/parts.php';
require_once __DIR__ . '/short.php';
require_once __DIR__ . '/output.php';

// Where the theme goes, inside the folder of the pages.
const MK_OUT = 'cms模板';
// Folders that hold no pages of the site.
const MK_SKIP_DIRS = ['cms模板', 'node_modules', '__macosx', '.git', '.svn', '.idea', '.vscode'];
// How many pages are read at most: a mirror of a big site has thousands, alike.
const MK_MAX_PAGES = 400;
const MK_HOME_NAMES = ['index.html', 'index.htm', 'default.html', 'default.htm', 'home.html', 'home.htm', 'index.shtml'];
const MK_HOME_WORDS = '/^(网站首页|首页|主页|回到首页|返回首页|home|home ?page|index|accueil|inicio|startseite)$/iu';

final class MkPage
{
    public MkDoc $doc;
    public MkSplice $sp;
    public string $kind = 'other';   // home, list, item, single, more (a further page of a list), other
    public ?string $col = null;      // the column it belongs to (slug)
    public string $title = '';       // the text of its <title>
    public string $description = '';
    /** spl_object_id of an <a> or <area> => where its href goes (TemplateMaker::resolve()) */
    public array $links = [];
    public ?MkNode $nav = null;      // the menu
    /** @var MkNode[] the blocks of its body: the children of <body>, or of the one element that wraps them all */
    public array $blocks = [];
    public int $headerCount = -1;    // how many blocks at the start are the shared header; -1: its own
    public int $footerCount = -1;    // how many blocks at the end are the shared footer (scripts after them aside)
    public int $tailStart = 0;       // where the scripts after the last block start
    /** @var MkNode[] the scripts after the last block */
    public array $tail = [];
    public ?MkNode $main = null;     // its main list (a column page), its text (a single page, an entry)
    public array $sets = [];         // name => template value, the {set} lines its template starts with
    public string $template = '';    // pages/NAME.twig
    public string $body = '';        // the converted text of its own part
    public array $record = [];       // an entry: title, date, summary, body, cover…

    public function __construct(public readonly string $rel, public readonly string $file, public readonly string $charset, string $src)
    {
        $this->doc = MkDoc::parse($src);
        $this->sp = new MkSplice($this->doc);
    }

    public function src(): string
    {
        return $this->doc->src;
    }
}

/** Reads a page as UTF-8, whatever it was written in (GB2312, GBK, Big5 …): [text, charset as declared or found]. */
function mk_read_html(string $file): array
{
    $bytes = (string) file_get_contents($file);
    if (str_starts_with($bytes, "\xEF\xBB\xBF")) return [substr($bytes, 3), 'utf-8'];
    if (str_starts_with($bytes, "\xFF\xFE")) return [mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16LE'), 'utf-16'];
    if (str_starts_with($bytes, "\xFE\xFF")) return [mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16BE'), 'utf-16'];
    $declared = preg_match('/<meta[^>]+charset\s*=\s*["\']?\s*([\w-]+)/i', substr($bytes, 0, 4096), $m) ? strtolower($m[1]) : '';
    $from = match (true) {
        in_array($declared, ['gb2312', 'gbk', 'gb18030', 'x-gbk', 'cp936', 'euc-cn'], true) => 'GB18030',
        in_array($declared, ['big5', 'big5-hkscs', 'cp950', 'x-x-big5'], true) => 'CP950',
        in_array($declared, ['shift_jis', 'sjis', 'x-sjis', 'cp932'], true) => 'CP932',
        in_array($declared, ['euc-kr', 'ks_c_5601-1987', 'cp949'], true) => 'UHC',
        in_array($declared, ['iso-8859-1', 'latin1', 'windows-1252', 'cp1252'], true) => 'Windows-1252',
        default => '',
    };
    // Declared UTF-8 (or nothing) but not UTF-8: most such pages of Chinese sites are GBK. A page declared UTF-8 that nearly
    // all is UTF-8 (a word cut in half) stays UTF-8, its bad bytes as '?'.
    if ($from === '' && !mb_check_encoding($bytes, 'UTF-8')) {
        $scrub = mb_scrub($bytes, 'UTF-8');
        if (in_array($declared, ['utf-8', 'utf8'], true) && preg_match_all('/[\x80-\xFF]/', $scrub) * 10 >= preg_match_all('/[\x80-\xFF]/', $bytes) * 9) return [$scrub, $declared];
        $from = 'GB18030';
    }
    if ($from === '') return [$bytes, $declared ?: 'utf-8'];
    $text = mb_convert_encoding($bytes, 'UTF-8', $from);
    // The page now says what it is: UTF-8.
    $text = preg_replace('/(<meta[^>]+charset\s*=\s*["\']?\s*)[\w-]+/i', '${1}utf-8', $text, 1);
    return [$text, $declared ?: strtolower($from)];
}

/** The HTML files in $dir and its folders, but those of MK_SKIP_DIRS and hidden ones. */
function mk_html_files(string $dir): array
{
    $out = [];
    $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS | FilesystemIterator::UNIX_PATHS),
        fn (SplFileInfo $f) => !$f->isDir() || (!str_starts_with($f->getFilename(), '.') && !in_array(mb_strtolower($f->getFilename()), MK_SKIP_DIRS, true))
    ));
    foreach ($it as $f) if ($f->isFile() && !$f->isLink() && preg_match('/\.(html?|shtml)$/i', $f->getFilename())) $out[] = str_replace('\\', '/', $f->getPathname());
    sort($out);
    return $out;
}

final class TemplateMaker
{
    use MkConvert, MkParts, MkOutput;

    public string $root = '';
    /** 'assets/' when the site's files are in its assets/: what the path of a file loses in the theme's assets/ */
    public string $assetsPrefix = '';
    public string $outDir = '';
    /** @var array<string, MkPage> rel => page */
    public array $pages = [];
    /** small-letter rel => rel, of every page and every file under root */
    public array $lower = [];
    public array $files = [];
    public string $home = '';
    /** host names that are this site's own (absolute links to them are internal) */
    public array $hosts = [];
    /** the menu: items => list of [name, target (rel or null), home, subs => list of [name, target, node], node, a] */
    public array $nav = ['items' => [], 'pages' => 0];
    /** slug => column (columns()) */
    public array $columns = [];
    /** report lines: [kind (ok, note, warn), text] */
    public array $notes = [];
    public string $lang = 'zh';
    private $say;

    /**
     * $paths: the files and folders dropped (or named on the command line). $out: where the theme goes; by default
     * MK_OUT in the folder of the pages. $say gets a line for each step.
     */
    public function __construct(private readonly array $paths, ?string $out = null, ?callable $say = null)
    {
        $this->say = $say ?? fn (string $s) => null;
        $this->outDir = $out ?? '';
    }

    public function note(string $kind, string $text): void
    {
        $this->notes[] = [$kind, $text];
    }

    public function say(string $s): void
    {
        ($this->say)($s);
    }

    /** Does it all; returns the summary of output.php (where the theme is, what it holds, how alike the pages came out). */
    public function run(): array
    {
        $this->load();
        $this->say('读取了 ' . count($this->pages) . ' 个网页');
        $this->linkAll();
        $this->findHome();
        $this->findNav();
        $this->findLayout();
        $this->columns();
        $this->say('识别出 ' . count($this->columns) . ' 个栏目：' . implode('、', array_map(fn ($c) => $c['name'], $this->columns)));
        $this->convertAll();
        return $this->write();
    }

    // ---- reading -------------------------------------------------------------------------------------------------

    private function load(): void
    {
        $files = [];
        $dirs = [];
        foreach ($this->paths as $p) {
            $p = rtrim(str_replace('\\', '/', (string) $p), '/');
            if ($p === '') continue;
            if (is_dir($p)) {
                $dirs[] = $p;
                array_push($files, ...mk_html_files($p));
            } elseif (is_file($p) && preg_match('/\.(html?|shtml)$/i', $p)) {
                $files[] = $p;
                $dirs[] = dirname($p);
            }
        }
        $files = array_values(array_unique($files));
        if (!$files) throw new UserError('没有找到网页：请拖入 .html 文件，或放着网页的文件夹。');
        // The folder of the site: the dropped folder, else the folder all dropped pages are in.
        $root = array_shift($dirs);
        foreach ($dirs as $d) {
            while (!str_starts_with($d . '/', $root . '/')) {
                $up = dirname($root);
                if ($up === $root) throw new UserError('拖入的网页要在同一个磁盘上。');
                $root = $up;
            }
        }
        $this->root = $root;
        // A site with its files in assets/ keeps them there, not in assets/assets/, unless a name would be taken twice.
        if (is_dir("$root/assets")) {
            $this->assetsPrefix = 'assets/';
            foreach (scandir("$root/assets") ?: [] as $f) if ($f !== '.' && $f !== '..' && file_exists("$root/$f")) $this->assetsPrefix = '';
        }
        $this->outDir = $this->outDir !== '' ? $this->outDir : "$root/" . MK_OUT;

        // Every file under the folder, to find what a page links to (in any case: Windows does not tell A.jpg from a.jpg).
        $n = 0;
        $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS | FilesystemIterator::UNIX_PATHS),
            fn (SplFileInfo $f) => !$f->isDir() || (!str_starts_with($f->getFilename(), '.') && !in_array(mb_strtolower($f->getFilename()), MK_SKIP_DIRS, true))
        ));
        foreach ($it as $f) {
            if (!$f->isFile() || $f->isLink() || ++$n > 50000) continue;
            $rel = substr(str_replace('\\', '/', $f->getPathname()), strlen($root) + 1);
            $this->files[mb_strtolower($rel)] = $rel;
        }

        // Many pages: those near the top first (the home page, the columns), the rest as far as the limit goes.
        usort($files, fn ($a, $b) => [substr_count($a, '/'), $a] <=> [substr_count($b, '/'), $b]);
        if (count($files) > MK_MAX_PAGES) {
            $this->note('warn', '网页太多，只读了前 ' . MK_MAX_PAGES . ' 个（共 ' . count($files) . ' 个）：同一类的网页读几个就够做模板了');
            $files = array_slice($files, 0, MK_MAX_PAGES);
        }
        foreach ($files as $f) {
            $rel = str_starts_with($f, "$root/") ? substr($f, strlen($root) + 1) : basename($f);
            [$src, $charset] = mk_read_html($f);
            if (trim($src) === '') continue;
            $page = new MkPage($rel, $f, $charset, $src);
            if (!preg_match('/<(html|body|div|p|table)[\s>]/i', $src)) {
                $this->note('note', "$rel 不像网页，跳过了");
                continue;
            }
            $this->pages[$rel] = $page;
            $this->lower[mb_strtolower($rel)] = $rel;
            $t = $page->doc->head()?->first('title') ?? $page->doc->root->first('title');
            $page->title = $t ? $t->text() : '';
            foreach ($page->doc->root->all('meta') as $m) {
                if (strtolower($m->attr('name') ?? '') === 'description') $page->description = mk_clean($m->attr('content') ?? '');
            }
        }
        if (!$this->pages) throw new UserError('拖入的文件里没有网页。');
        $charsets = array_count_values(array_map(fn ($p) => $p->charset, $this->pages));
        foreach ($charsets as $c => $count) if ($c !== 'utf-8') $this->note('ok', "有 $count 个网页是 $c 编码，已转成 UTF-8");
        // The language of the site: <html lang>, else Chinese when the pages have Chinese characters.
        $first = reset($this->pages);
        $lang = strtolower((string) ($first->doc->root->first('html')?->attr('lang') ?? ''));
        $this->lang = match (true) {
            str_starts_with($lang, 'zh') => 'zh',
            $lang !== '' && preg_match('/^[a-z]{2}/', $lang, $m) === 1 => $m[0],
            default => preg_match('/\p{Han}/u', $first->doc->body()->text()) ? 'zh' : 'en',
        };
    }

    // ---- links ---------------------------------------------------------------------------------------------------

    /**
     * Where a link of the page $from goes: ['t' => page|file|missing, 'rel' => path from the root, 'frag' => …], or
     * ['t' => hash (#frag), empty, special (javascript:, mailto:, tel:), external].
     */
    public function resolve(string $from, string $url): array
    {
        $u = trim(preg_replace('/[\t\n\r]/', '', $url));
        if ($u === '') return ['t' => 'empty'];
        if ($u[0] === '#') return ['t' => 'hash', 'frag' => substr($u, 1)];
        if (preg_match('/^(javascript|mailto|tel|sms|data|about|callto|weixin|wtai):/i', $u)) return ['t' => 'special'];
        if (preg_match('#^(?:https?:)?//([^/?\#]+)(.*)$#i', $u, $m)) {
            if (!in_array(strtolower($m[1]), $this->hosts, true)) return ['t' => 'external', 'host' => strtolower($m[1])];
            $u = $m[2] === '' ? '/' : $m[2];
        } elseif (preg_match('/^[a-z][a-z0-9+.-]*:/i', $u)) {
            return ['t' => 'external', 'host' => ''];
        }
        $frag = null;
        if (($h = strpos($u, '#')) !== false) {
            $frag = substr($u, $h + 1);
            $u = substr($u, 0, $h);
        }
        $u = explode('?', $u, 2)[0];
        $path = rawurldecode($u);
        $base = $path !== '' && $path[0] === '/' ? [] : array_filter(explode('/', dirname($from)), fn ($s) => $s !== '' && $s !== '.');
        $parts = array_values($base);
        foreach (explode('/', $path) as $seg) {
            if ($seg === '' || $seg === '.') continue;
            if ($seg === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $seg;
        }
        $rel = implode('/', $parts);
        if ($u === '' && $frag !== null) return ['t' => 'hash', 'frag' => $frag];
        $isDir = $u === '' || str_ends_with($u, '/') || ($rel !== '' && isset($this->files[mb_strtolower($rel) . '/index.html']));
        $tries = $isDir || $rel === '' ? array_map(fn ($n) => ltrim("$rel/$n", '/'), MK_HOME_NAMES) : [$rel];
        foreach ($tries as $t) {
            $k = mb_strtolower($t);
            if (isset($this->lower[$k])) return ['t' => 'page', 'rel' => $this->lower[$k], 'frag' => $frag];
        }
        foreach ($tries as $t) {
            $k = mb_strtolower($t);
            if (isset($this->files[$k])) return ['t' => preg_match('/\.(html?|shtml)$/i', $t) ? 'page-skipped' : 'file', 'rel' => $this->files[$k], 'frag' => $frag];
        }
        return ['t' => 'missing', 'rel' => $rel, 'frag' => $frag];
    }

    /** The link of an <a> (or <area>) of a page, as linkAll() found it. */
    public function link(MkPage $p, MkNode $a): array
    {
        return $p->links[spl_object_id($a)] ?? ['t' => 'empty'];
    }

    private function linkAll(): void
    {
        // This site's own host names: those of absolute links that reach pages that are here.
        $hits = [];
        foreach ($this->pages as $p) {
            foreach ($p->doc->root->all('a', 'link') as $a) {
                $href = $a->attr('href') ?? '';
                if (preg_match('#^(?:https?:)?//([^/?\#]+)(/[^?\#]*)?#i', $href, $m)) {
                    $path = ltrim(rawurldecode($m[2] ?? '/'), '/');
                    $host = strtolower($m[1]);
                    $hits[$host] ??= [[], 0];
                    $hits[$host][1]++;
                    foreach ($path === '' || str_ends_with($path, '/') ? array_map(fn ($n) => $path . $n, MK_HOME_NAMES) : [$path] as $try) {
                        if (isset($this->lower[mb_strtolower($try)])) {
                            $hits[$host][0][] = mb_strtolower($try);
                            break;
                        }
                    }
                }
            }
        }
        // Links to the front page of another site (the record office's) find index.html too: two pages at least.
        foreach ($hits as $host => [$found, $all]) if (count(array_unique($found)) >= 2 && count($found) * 2 >= $all) $this->hosts[] = $host;
        foreach ($this->pages as $p) {
            foreach ($p->doc->root->all('a', 'area') as $a) $p->links[spl_object_id($a)] = $this->resolve($p->rel, $a->attr('href') ?? '');
        }
    }

    // ---- the home page -----------------------------------------------------------------------------------------

    private function findHome(): void
    {
        foreach (MK_HOME_NAMES as $n) {
            if (isset($this->pages[$n])) {
                $this->home = $n;
                break;
            }
        }
        if ($this->home === '') {
            // The page the logo and the 首页 links go to.
            $votes = [];
            foreach ($this->pages as $p) {
                foreach ($p->doc->body()->all('a') as $a) {
                    $l = $this->link($p, $a);
                    if ($l['t'] === 'page' && (preg_match(MK_HOME_WORDS, $a->text()) || $a->first('img') && preg_match('/logo/i', $a->names() . ' ' . ($a->parent?->names() ?? '')))) $votes[$l['rel']] = ($votes[$l['rel']] ?? 0) + 1;
                }
            }
            arsort($votes);
            $this->home = (string) (array_key_first($votes) ?? array_key_first($this->pages));
        }
        $this->pages[$this->home]->kind = 'home';
    }

    // ---- the menu ----------------------------------------------------------------------------------------------

    /**
     * The items of a list of links such as a menu: the element children of $box that hold a link, each with its link
     * (the first) and the links of its submenu (an element inside it that holds two or more links).
     */
    public function items(MkPage $p, MkNode $box): array
    {
        $out = [];
        foreach ($box->elements() as $c) {
            if (in_array($c->tag, ['script', 'style', 'template'], true)) continue;
            $as = $c->tag === 'a' ? [$c] : $c->all('a');
            if (!$as) continue;
            $a = $as[0];
            $subBox = null;
            $subs = [];
            if (count($as) > 1) {
                // The submenu: the element (ul, div, dl…) that holds the other links, not the first one.
                foreach ($c->find(fn (MkNode $n) => !$n->contains($a) && $n !== $a && count($n->all('a')) >= 1 && in_array($n->tag, ['ul', 'ol', 'div', 'dl', 'dd', 'section', 'nav'], true)) as $n) {
                    $subBox = $n;
                    break;
                }
                if ($subBox !== null) {
                    // The box of the items: down while it has a single element child that holds them all.
                    while (count($subBox->elements()) === 1 && $subBox->elements()[0]->tag !== 'a' && count($subBox->elements()[0]->all('a')) === count($subBox->all('a'))) $subBox = $subBox->elements()[0];
                    foreach ($subBox->elements() as $sc) {
                        $sa = $sc->tag === 'a' ? $sc : $sc->first('a');
                        if ($sa) $subs[] = ['name' => $this->linkName($sa), 'link' => $this->link($p, $sa), 'node' => $sc, 'a' => $sa];
                    }
                }
            }
            $name = $this->linkName($a);
            $rest = trim(mb_substr($a->text(), mb_strlen($name)));
            $out[] = ['node' => $c, 'a' => $a, 'name' => $name, 'intro' => preg_match(MK_LATIN, $rest) ? $rest : '', 'link' => $this->link($p, $a), 'subs' => $subs, 'subBox' => $subBox];
        }
        return $out;
    }

    /** The candidates for the menu of a page: [node, items, score, sig], the best first. */
    private function navCandidates(MkPage $p): array
    {
        $body = $p->doc->body();
        $len = max(1, $body->end - $body->start);
        $out = [];
        foreach ($body->find(fn (MkNode $n) => count($n->elements()) >= 2) as $box) {
            if ($box->closest('footer') || in_array($box->tag, ['select', 'table', 'tbody', 'tr', 'p', 'form'], true)) continue;
            $items = $this->items($p, $box);
            $min = count($this->pages) <= 3 ? 2 : 3;
            if (count($items) < $min) continue;
            $targets = [];
            $long = 0;
            foreach ($items as $it) {
                if ($it['link']['t'] === 'page') $targets[$it['link']['rel']] = true;
                if (mb_strlen($it['name']) > (preg_match('/\p{Han}/u', $it['name']) ? 10 : 24)) $long++;
            }
            if (count($targets) < 2) continue;
            $names = $box->names() . ' ' . ($box->parent?->names() ?? '') . ' ' . ($box->parent?->parent?->names() ?? '');
            $score = count($targets) * 2 - $long * 3;
            if (preg_match('/nav|menu|daohang|\bdh\b|topbar|navbar/', $names)) $score += 4;
            if ($box->closest('nav', 'header')) $score += 3;
            if (isset($targets[$this->home])) $score += 3;
            if (preg_match('/foot|bottom|copyright|\bfnav|link/', $names) || $this->inFooterish($box)) $score -= 8;
            if (($box->start - $body->start) / $len > 0.5) $score -= 5;
            // A menu is near the top: before most of the page's text.
            $out[] = ['node' => $box, 'items' => $items, 'score' => $score, 'sig' => implode('|', array_map(fn ($it) => $it['link']['t'] === 'page' ? $it['link']['rel'] : '-', $items))];
        }
        usort($out, fn ($a, $b) => $b['score'] <=> $a['score']);
        return $out;
    }

    private function inFooterish(MkNode $n): bool
    {
        for ($x = $n; $x !== null; $x = $x->parent) {
            if ($x->tag === 'footer' || preg_match('/(^|[\s_-])(foot|footer|bottom|copyright|copy)([\s_-]|$)/', $x->names())) return true;
        }
        return false;
    }

    private function findNav(): void
    {
        $best = [];
        foreach ($this->pages as $rel => $p) {
            $c = $this->navCandidates($p);
            if ($c && $c[0]['score'] > 0) $best[$rel] = $c;
        }
        if (!$best) {
            $this->note('warn', '没有找到网站导航（菜单）：模板里的导航保持原样，栏目要在后台添加');
            return;
        }
        // The menu is the one most pages share.
        $votes = [];
        foreach ($best as $c) $votes[$c[0]['sig']] = ($votes[$c[0]['sig']] ?? 0) + 1;
        arsort($votes);
        $sig = (string) array_key_first($votes);
        $ref = null;
        foreach ($best as $rel => $c) {
            foreach ($c as $cand) {
                if ($cand['sig'] !== $sig) continue;
                $this->pages[$rel]->nav = $cand['node'];
                $ref ??= [$rel, $cand];
                break;
            }
        }
        [$rel, $cand] = $ref;
        $items = [];
        foreach ($cand['items'] as $it) {
            $target = $it['link']['t'] === 'page' ? $it['link']['rel'] : null;
            $items[] = [
                'name' => $it['name'], 'intro' => $it['intro'], 'target' => $target, 'type' => $it['link']['t'], 'home' => $target === $this->home || preg_match(MK_HOME_WORDS, $it['name']) === 1,
                'subs' => array_map(fn ($s) => ['name' => $s['name'], 'target' => $s['link']['t'] === 'page' ? $s['link']['rel'] : null, 'type' => $s['link']['t']], $it['subs']),
            ];
        }
        $this->nav = ['items' => $items, 'pages' => count(array_filter($this->pages, fn ($p) => $p->nav !== null)), 'ref' => $rel];
    }

    // ---- the parts every page shares ---------------------------------------------------------------------------

    /**
     * A text that stands for an element of page $p as it is, but what marks the menu item of the page (a class such as
     * on, aria-current), with its addresses as what they reach: a header in a page of a subfolder links to ../about.html.
     */
    public function canonOf(MkPage $p, MkNode $n): string
    {
        if ($n->tag === '#text') return trim(preg_replace('/\s+/u', ' ', $n->raw) ?? '');
        if (!$n->isElement()) return '';
        $attrs = [];
        foreach ($n->attrs as $k => [$v]) {
            if ($k === 'aria-current') continue;
            if ($k === 'class') {
            $v = implode(' ', array_filter(preg_split('/\s+/', trim($v)) ?: [], fn ($c) => !mk_state_class($c)));
            if ($v === '') continue; // <li class="on"> is the <li> of the other pages
        }
            elseif ($k === 'href' || $k === 'src') {
                $l = $this->resolve($p->rel, $v);
                if (isset($l['rel'])) $v = $l['t'] . ':' . $l['rel'] . (isset($l['frag']) ? '#' . $l['frag'] : '');
            }
            $attrs[] = "$k=$v";
        }
        sort($attrs);
        $inner = '';
        foreach ($n->children as $c) $inner .= $this->canonOf($p, $c);
        return "<{$n->tag} " . implode(' ', $attrs) . ">$inner</>";
    }

    /** The blocks of a page's body: the children of <body>, or of the element that wraps them all. */
    private function blocks(MkPage $p): array
    {
        $box = $p->doc->body();
        $skip = fn (MkNode $n) => in_array($n->tag, ['script', 'noscript', 'style', 'link', 'template', 'meta'], true);
        for ($depth = 0; $depth < 4; $depth++) {
            $kids = array_values(array_filter($box->elements(), fn ($n) => !$skip($n)));
            if (count($kids) !== 1 || !in_array($kids[0]->tag, ['div', 'section', 'main', 'article', 'center', 'form', 'table', 'tbody'], true)) break;
            if ($kids[0]->tag === 'table' || $kids[0]->tag === 'tbody') {
                // A page laid out in one table: its rows are the blocks.
                $box = $kids[0];
                continue;
            }
            $box = $kids[0];
        }
        $blocks = array_values(array_filter($box->elements(), fn ($n) => !in_array($n->tag, ['template', 'meta'], true)));
        // The scripts after the last block that is no script: the tail.
        $k = count($blocks);
        while ($k > 0 && $skip($blocks[$k - 1])) $k--;
        $p->tail = array_slice($blocks, $k);
        return array_slice($blocks, 0, $k);
    }

    private function findLayout(): void
    {
        $sigs = [];
        foreach ($this->pages as $rel => $p) {
            $p->blocks = $this->blocks($p);
            $sigs[$rel] = array_map(fn ($b) => md5($this->canonOf($p, $b)), $p->blocks);
        }
        $need = max(2, (int) ceil(count($this->pages) * 0.5));
        if (count($this->pages) < 2) $need = 1;
        // The header: the longest start of blocks that enough pages have, and not the whole page.
        $match = array_keys($sigs);
        $head = [];
        for ($k = 0; ; $k++) {
            $votes = [];
            foreach ($match as $rel) if (isset($sigs[$rel][$k]) && $k < count($sigs[$rel]) - 1) $votes[$sigs[$rel][$k]][] = $rel;
            if (!$votes) break;
            uasort($votes, fn ($a, $b) => count($b) <=> count($a));
            $top = reset($votes);
            if (count($top) < $need) break;
            // The home page shares the header so far: the header ends where it stops sharing (a banner of inner pages).
            if ($k > 0 && in_array($this->home, $match, true) && !in_array($this->home, $top, true)) break;
            $head[] = array_key_first($votes);
            $match = $top;
        }
        foreach ($this->pages as $rel => $p) {
            $p->headerCount = $head && array_slice($sigs[$rel], 0, count($head)) === $head ? count($head) : -1;
            if (count($this->pages) === 1) $p->headerCount = $this->guessHeader($p);
        }
        // The footer: the longest end of blocks that enough pages have, after their header.
        $foot = [];
        $match = array_keys($sigs);
        for ($k = 1; ; $k++) {
            $votes = [];
            foreach ($match as $rel) {
                $n = count($sigs[$rel]);
                if ($n - $k >= max(0, $this->pages[$rel]->headerCount) + 1) $votes[$sigs[$rel][$n - $k]][] = $rel;
            }
            if (!$votes) break;
            uasort($votes, fn ($a, $b) => count($b) <=> count($a));
            $top = reset($votes);
            if (count($top) < $need) break;
            if ($k > 1 && in_array($this->home, $match, true) && !in_array($this->home, $top, true)) break;
            array_unshift($foot, array_key_first($votes));
            $match = $top;
        }
        foreach ($this->pages as $rel => $p) {
            $p->footerCount = $foot && array_slice($sigs[$rel], -count($foot)) === $foot ? count($foot) : -1;
            if (count($this->pages) === 1) $p->footerCount = $this->guessFooter($p);
            if ($p->footerCount === -1 && $foot) {
                // Fewer shared blocks at the end: the longest end it shares.
                for ($k = count($foot) - 1; $k >= 1; $k--) {
                    if (array_slice($sigs[$rel], -$k) === array_slice($foot, -$k)) {
                        $p->footerCount = -1; // its own footer: the partial would not fit
                        break;
                    }
                }
            }
        }
        $shared = count(array_filter($this->pages, fn ($p) => $p->headerCount > 0));
        $this->say("页头 {$this->countText(count($head))}个区块，{$shared} 个网页共用；页脚 {$this->countText(count($foot))}个区块");
    }

    private function countText(int $n): string
    {
        return "$n ";
    }

    /** One page only: the header is the blocks down to the one with the menu, or with header-like names. */
    private function guessHeader(MkPage $p): int
    {
        foreach ($p->blocks as $k => $b) {
            if ($k >= count($p->blocks) - 1) break;
            if (($p->nav && ($b === $p->nav || $b->contains($p->nav))) || $b->tag === 'header' || preg_match('/(^|[\s_-])(header|head|top|nav|menu)([\s_-]|$)/', $b->names())) {
                $last = $k;
                if ($p->nav && ($b === $p->nav || $b->contains($p->nav))) return $k + 1;
            } elseif (isset($last)) {
                return $last + 1;
            }
        }
        return isset($last) ? $last + 1 : 0;
    }

    private function guessFooter(MkPage $p): int
    {
        $n = 0;
        for ($k = count($p->blocks) - 1; $k > max(0, $p->headerCount); $k--) {
            $b = $p->blocks[$k];
            if ($b->tag === 'footer' || preg_match('/(^|[\s_-])(footer|foot|bottom|copyright|copy|fnav)([\s_-]|$)/', $b->names())) $n = count($p->blocks) - $k;
            elseif ($n) break;
        }
        return $n;
    }

    /** Where a page's own part starts and ends: after the shared header, before the shared footer. */
    public function middle(MkPage $p): array
    {
        $b = $p->blocks;
        if (!$b) {
            $body = $p->doc->body();
            return [$body->openEnd, $body->closeStart];
        }
        $start = $p->headerCount > 0 ? $b[$p->headerCount - 1]->end : $b[0]->start;
        $end = $p->footerCount > 0 ? $b[count($b) - $p->footerCount]->start : end($b)->end;
        return [$start, max($start, $end)];
    }

    // ---- lists -------------------------------------------------------------------------------------------------

    /**
     * The lists inside $within: every element whose children repeat, $min or more alike in a row: [box, items].
     * @return list<array{box: MkNode, items: MkNode[]}>
     */
    public function groups(MkNode $within, int $min = 2): array
    {
        $out = [];
        foreach ([$within, ...$within->find(fn () => true)] as $box) {
            if (in_array($box->tag, ['select', 'head', 'svg', 'script', 'style'], true)) continue;
            $kids = array_values(array_filter($box->elements(), fn ($c) => !in_array($c->tag, ['script', 'style', 'br', 'hr', 'link', 'meta', 'input'], true)));
            if (count($kids) < $min) continue;
            $run = [$kids[0]];
            $runs = [];
            for ($k = 1, $n = count($kids); $k <= $n; $k++) {
                $c = $kids[$k] ?? null;
                if ($c !== null && $c->tag === $run[0]->tag && mk_alike($this->bag($c), $this->bag($run[0])) >= 0.5) {
                    $run[] = $c;
                    continue;
                }
                if (count($run) >= $min) $runs[] = $run;
                if ($c !== null) $run = [$c];
            }
            foreach ($runs as $r) {
                if ($box->tag === 'tr' && array_filter($r, fn ($c) => !$this->entryCell($c))) continue; // the parts of a layout
                $out[] = $this->grid($box, $r) ?? ['box' => $box, 'items' => $r];
            }
        }
        return $out;
    }

    /** A cell of a table that can be an entry of a list: a link or a picture, and no table or list of its own. */
    private function entryCell(MkNode $c): bool
    {
        return in_array($c->tag, ['td', 'th'], true) && ($c->first('a') || $c->first('img'))
            && !$c->find(fn (MkNode $x) => in_array($x->tag, ['table', 'ul', 'ol', 'dl', 'form', 'iframe'], true));
    }

    /**
     * Rows of a table that are each a run of alike cells, as in a grid of products: the cells are the items, $per of
     * them a row (the last row may have fewer, and empty cells after them). Null for rows of another kind.
     * @return array{box: MkNode, items: MkNode[], rows: MkNode[], per: int}|null
     */
    private function grid(MkNode $box, array $rows): ?array
    {
        if ($rows[0]->tag !== 'tr') return null;
        $cells = [];
        $per = 0;
        foreach ($rows as $k => $tr) {
            $tds = $tr->elements();
            if ($k === count($rows) - 1) while (count($tds) > 1 && end($tds)->text() === '' && !end($tds)->first('img')) array_pop($tds);
            if ($k === 0) $per = count($tds);
            if ($per < 2 || count($tds) > $per || count($tds) < $per && $k < count($rows) - 1) return null;
            foreach ($tds as $td) {
                if (!$this->entryCell($td) || mk_alike($this->bag($td), $this->bag($cells[0] ?? $td)) < 0.5) return null;
                $cells[] = $td;
            }
        }
        return ['box' => $box, 'items' => $cells, 'rows' => $rows, 'per' => $per];
    }

    private array $bags = [];

    public function bag(MkNode $n): array
    {
        return $this->bags[spl_object_id($n)] ??= $n->shapeBag(4);
    }
}
