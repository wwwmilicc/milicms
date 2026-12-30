<?php
// The page templates of the theme (Twig, in a sandbox), and the functions they call.
declare(strict_types=1);

use Twig\Environment;
use Twig\Error\Error as TwigError;
use Twig\Error\LoaderError;
use Twig\Error\SyntaxError;
use Twig\Extension\SandboxExtension;
use Twig\Loader\FilesystemLoader;
use Twig\Loader\LoaderInterface;
use Twig\Markup;
use Twig\Runtime\EscaperRuntime;
use Twig\Sandbox\SecurityError;
use Twig\Sandbox\SecurityNotAllowedFilterError;
use Twig\Sandbox\SecurityNotAllowedFunctionError;
use Twig\Sandbox\SecurityNotAllowedTagError;
use Twig\Sandbox\SecurityNotAllowedTestError;
use Twig\Sandbox\SecurityPolicy;
use Twig\Source;
use Twig\TwigFilter;
use Twig\TwigFunction;

/** The address of the folder assets/ of the theme in $themeDir: the server sends its files from the theme itself, so html/ holds no copy of them. */
function assets_url(string $themeDir): string
{
    return '/template/' . basename($themeDir) . '/assets/';
}

/** A file's path below the media folder as part of an address: each part encoded, the slashes kept. */
function url_path(string $file): string
{
    return implode('/', array_map(encode_uri_component(...), explode('/', $file)));
}

/**
 * The theme's own interface words, lang/<code>.json in its folder ({"nav.menu": "Menu", …}), by language: each one's
 * file over the default language's, so what a translation lacks is said in the default language. $missing gets what
 * the translations lack, one line each, for the build's warnings. A theme comes from someone else: only its own files
 * are read (a link may lead to mili/config.php), and only texts are taken, which the pages escape as every label.
 */
function theme_words(string $themeDir, array $codes, string $default, ?array &$missing = null): array
{
    $root = realpath($themeDir);
    $read = function (string $code) use ($root): ?array {
        $real = preg_match(LANG_CODE, $code) && $root !== false ? realpath("$root/lang/$code.json") : false;
        if ($real === false || !is_file($real)) return null;
        if (!str_starts_with($real, $root . DIRECTORY_SEPARATOR)) throw new RuntimeException("模板的 lang/$code.json 不在模板的文件夹里（可能是一个链接），不读取");
        $words = json_decode((string) file_get_contents($real), true);
        if (!is_array($words) || array_filter($words, fn ($v) => !is_string($v))) throw new RuntimeException("模板的 lang/$code.json 不对：要写成 {\"代号\": \"文字\"}");
        return $words;
    };
    $base = $read($default);
    $out = $missing = [];
    foreach ($codes as $code) {
        $own = $code === $default ? $base : $read($code);
        if ($base !== null && $own === null) $missing[] = "模板没有 lang/$code.json，{$code} 的界面文字先用 {$default} 的";
        elseif ($base !== null && ($gap = array_diff_key($base, $own))) $missing[] = "模板的 lang/$code.json 缺少 " . implode('、', array_keys($gap)) . "，先用 {$default} 的";
        $out[$code] = ($own ?? []) + ($base ?? []);
    }
    return $out;
}

/**
 * What a template may use. Everything else fails the build with the template's file and line: a theme from
 * someone else cannot call PHP, read files, reach objects or the database; it gets the site's data as plain arrays.
 * Left out on purpose: the function constant() and the test "constant" (PHP constants), source() (reads files),
 * attribute(), enum() and enum_cases(), dump(), date() and random() (pages must not change from one build to the
 * next without a change of content) and the filters shuffle and invoke.
 */
const SANDBOX_TAGS = ['apply', 'autoescape', 'block', 'do', 'embed', 'extends', 'for', 'from', 'if', 'import', 'include', 'macro', 'set', 'use', 'verbatim', 'with'];
const SANDBOX_FILTERS = ['abs', 'batch', 'capitalize', 'column', 'date', 'default', 'e', 'escape', 'filter', 'find', 'first', 'format', 'join',
    'json_encode', 'keys', 'last', 'length', 'lower', 'map', 'merge', 'nl2br', 'number_format', 'raw', 'reduce', 'replace', 'reverse', 'round',
    'slice', 'sort', 'split', 'striptags', 'title', 'trim', 'upper', 'url_encode'];
const SANDBOX_TESTS = ['defined', 'divisible by', 'empty', 'even', 'iterable', 'mapping', 'none', 'null', 'odd', 'same as', 'sequence', 'true'];
const SANDBOX_FUNCTIONS = ['block', 'cycle', 'include', 'max', 'min', 'parent', 'range'];

final class Pages
{
    private Environment $twig;
    private array $words; // the theme's own interface words by language (theme_words())
    private array $page = []; // the variables of the page being rendered, for the cms tags (in macros too)
    private int $lazy = 0; // the images {lazy} has marked on the page being rendered
    // 分页 of the page being rendered: base (the route of its first page), current, and once its {list page} ran
    // (or known from the first render of the page, paged()) rows and num; used tells a second {list page}.
    private array $paging = [];
    private array $missing = []; // [key => [lang => true]]: the labels t() did not find
    private ?array $routes = null; // the pages of the site as keys, for ownLink()
    private ?array $days = null; // page_days() of the site, for the dateModified of {page:schema}

    private bool $search; // whether the theme has a search page (pages/search.twig), which {search:link} leads to

    public function __construct(string $themeDir, private array $site)
    {
        $this->search = is_file("$themeDir/pages/search.twig");
        $this->words = theme_words($themeDir, array_column($site['languages'], 'code'), $site['default_lang']);
        // Every {{ }} is escaped. "site_html" escapes ' as &#39;, as the pages always have. The cms tags of a file
        // become Twig as it is read (TagLoader).
        $this->twig = new Environment(new TagLoader(new FilesystemLoader($themeDir), cms_fields($site['models'] ?? []), assets_url($themeDir)), ['autoescape' => 'site_html', 'strict_variables' => true]);
        $this->twig->getRuntime(EscaperRuntime::class)->setEscaper('site_html', fn ($s) => esc($s));
        // Twig's own nl2br is safe for "html" only, so under site_html its <br> would be escaped a second time. Rich
        // text is HTML already: it stays as it is.
        $this->twig->addFilter(new TwigFilter('nl2br', fn ($s) => $s instanceof Markup ? $s : nl2br(esc($s), false), ['is_safe' => ['site_html']]));
        $this->twig->addFilter(new TwigFilter('cms_fmt', $this->cmsFormat(...)));
        // A value in a start tag (tags.php): escaped for its attribute here (attr()).
        $this->twig->addFilter(new TwigFilter('cms_attr', $this->attr(...), ['is_safe' => ['site_html']]));
        // {site:whatsapp|whatsapp_link}, {site:phone|tel_link}: a number as a link that calls it.
        $whatsapp = fn (string $number) => 'https://wa.me/' . preg_replace('/\D/', '', $number);
        $tel = fn (string $number) => 'tel:' . preg_replace('/[^\d+]/', '', $number);
        $this->twig->addFilter(new TwigFilter('whatsapp_link', $whatsapp));
        $this->twig->addFilter(new TwigFilter('tel_link', $tel));
        $default = $site['default_lang'];
        $functions = [
            new TwigFunction('t', $this->t(...)),
            // {label:x name=…}: a rich-text label stays HTML, and what goes into it is escaped there
            new TwigFunction('fmt', fn (string|Markup $text, array $vars) => $text instanceof Markup
                ? new Markup(fmt((string) $text, array_map(fn ($v) => $v instanceof Markup ? (string) $v : esc((string) $v), $vars)), 'UTF-8')
                : fmt($text, $vars)),
            new TwigFunction('page_url', fn (string $lang, string $route) => page_url($lang, $route, $default)),
            new TwigFunction('photo_url', media_url(...)),
            new TwigFunction('whatsapp_link', $whatsapp),
            new TwigFunction('tel_link', $tel),
            new TwigFunction('setting', fn (string $key) => (string) ($site['settings'][$key] ?? '')),
            // A field's value in a language: the one for every language, or the language's own; trimmed, '' when empty.
            new TwigFunction('field_text', fn ($value, string $lang) => js_trim((string) (is_array($value) ? ($value[$lang] ?? '') : ($value ?? '')))),
            new TwigFunction('column', $this->column(...)),
            new TwigFunction('children', $this->children(...)),
            new TwigFunction('entries', $this->entries(...)),
            new TwigFunction('fields', $this->fields(...)),
            // 扩展: the slides or links of a group, [] when it has none; the form with a code.
            new TwigFunction('slides', fn (string $group) => $site['slides'][$group] ?? []),
            new TwigFunction('links', fn (string $group) => $site['links'][$group] ?? []),
            new TwigFunction('form', fn (string $code) => $site['forms'][$code] ?? throw new RuntimeException("没有代号是 $code 的表单")),
            // What the cms tags of the 开发手册 become (tags.php).
            new TwigFunction('cms_list', $this->cmsList(...)),
            new TwigFunction('cms_item', $this->cmsItem(...)),
            new TwigFunction('cms_page', $this->cmsPage(...)),
            new TwigFunction('cms_paging', $this->cmsPaging(...)),
            new TwigFunction('cms_seo', $this->cmsSeo(...)),
            // An element whose values are all empty is left out (tags.php): filled is text, a picture or a list with items.
            new TwigFunction('cms_filled', fn (...$values) => (bool) array_filter($values, fn ($v) => is_array($v) ? $v !== []
                : trim(str_replace(['&nbsp;', "\u{a0}"], ' ', strip_tags((string) $v, ['img', 'video', 'audio', 'iframe', 'svg', 'object', 'embed', 'picture', 'canvas', 'input']))) !== '')),
            // {lazy} in an <img>: the first one of the page loads at once, the others when they come near.
            new TwigFunction('cms_lazy', fn () => new Markup($this->lazy++ ? 'loading="lazy" decoding="async"' : 'fetchpriority="high"', 'UTF-8')),
        ];
        foreach ($functions as $function) $this->twig->addFunction($function);
        $allowed = array_merge(SANDBOX_FUNCTIONS, array_map(fn ($f) => $f->getName(), $functions));
        $policy = new SecurityPolicy(SANDBOX_TAGS, [...SANDBOX_FILTERS, 'cms_fmt', 'cms_attr', 'whatsapp_link', 'tel_link'], [], [], $allowed, SANDBOX_TESTS);
        $policy->setStrict(true); // without it Twig 3 still lets every test and attribute() through
        $this->twig->addExtension(new SandboxExtension($policy, true));
    }

    /**
     * The page; a template error names the template file and line. $paging: for a page whose list is split into pages
     * ({list page}), which of them (current) and what the first render found (paged()): base, rows and num.
     */
    public function render(string $template, array $vars, array $paging = []): string
    {
        $this->page = $vars;
        $this->lazy = 0;
        $this->paging = $paging + ['base' => $vars['route'] ?? '', 'current' => 1, 'rows' => null, 'num' => null, 'used' => false];
        try {
            return $this->twig->render($template, $vars);
        } catch (TwigError $e) {
            $why = match (true) {
                $e instanceof SecurityNotAllowedTagError => "不允许使用标签 {$e->getTagName()}",
                $e instanceof SecurityNotAllowedFilterError => "不允许使用过滤器 {$e->getFilterName()}",
                $e instanceof SecurityNotAllowedFunctionError => "不允许使用函数 {$e->getFunctionName()}()",
                $e instanceof SecurityNotAllowedTestError => "不允许使用测试 {$e->getTestName()}",
                $e instanceof SecurityError => '不允许调用对象的方法或属性',
                // Twig's own words, which name the folder of the theme on the server: what to write instead
                $e instanceof LoaderError && preg_match('/^Unable to find template "(.+?)"/', $e->getRawMessage(), $m) === 1 => "找不到模板文件 {$m[1]}",
                preg_match('/^Variable "(\w+)" does not exist/', $e->getRawMessage(), $m) === 1 => "{page:{$m[1]}} 没有值：先用 {set {$m[1]}=…} 设，或在 {include} 后面写 {$m[1]}=… 传进来；条件里的文字要加引号：'{$m[1]}'",
                $e->getPrevious() !== null => $e->getPrevious()->getMessage(),
                default => $e->getRawMessage(),
            };
            $line = $e->getTemplateLine();
            throw new RuntimeException('模板 ' . ($e->getSourceContext()?->getName() ?? $template) . ($line > 0 ? " 第 $line 行" : '') . "：$why", 0, $e);
        }
    }

    /**
     * A label (标签, else the theme's word) by its type: a text in the page's language, HTML for an 编辑器 one; the
     * date of a 时间, '1' or '' for a 开关, the address of an 图片's or 附件's file ('' when there is none). A label
     * that is not there, deleted or never translated, shows its key, so the page names what is missing and every other
     * page is still built; the build lists it (missing()). With $lang (a code, or default), in that language; $default:
     * what an empty label, or one that is not there, shows instead (then it is not listed).
     */
    private function t(string $key, ?string $lang = null, mixed $default = null): mixed
    {
        if ($lang !== null) return $this->inLang($lang, fn () => $this->t($key, default: $default));
        $label = $this->site['labels'][$key] ?? ['type' => 'textarea'];
        // A label of the 标签 page wins over the theme's word with its name.
        $lang = $this->page['lang'];
        $value = in_array($label['type'], LABEL_TEXT_TYPES, true) ? $this->site['ui'][$lang][$key] ?? $this->words[$lang][$key] ?? null : $label['value'];
        if ($default !== null && ($value ?? '') === '') return $default;
        if ($value === null) {
            $this->missing[$key][$lang] = true;
            return $key;
        }
        return match (true) {
            $label['type'] === 'richtext' => new Markup($value, 'UTF-8'), // filtered when saved (purify_details)
            $value === '' => '',
            $label['type'] === 'image', $label['type'] === 'file' => media_url($value),
            default => $value,
        };
    }

    /** After render(): base, rows and num of the list the page splits into pages ({list page}), or null when it has none. */
    public function paged(): ?array
    {
        return $this->paging['used'] ? ['base' => $this->paging['base'], 'rows' => $this->paging['rows'], 'num' => $this->paging['num']] : null;
    }

    /** The address of page $n of the list the page splits: the page itself, then base/page/2/ and so on. */
    private function pageLink(int $n): string
    {
        return page_url($this->page['lang'], $this->paging['base'] . ($n > 1 ? "page/$n/" : ''), $this->site['default_lang']);
    }

    /**
     * {page:NAME} of the page bar (CMS_PAGING); on a page without {list page}, one page of nothing. {page:position}:
     * the breadcrumb, home (home=, 首页 or Home by default) and the columns above to this page, links but this page,
     * with sep= between them (text, " > " by default). {page:schema}: schema().
     */
    private function cmsPaging(string $name, ?string $sep = null, ?string $home = null): int|string|Markup
    {
        if ($name === 'schema') return $this->schema();
        if ($name === 'position') {
            $items = $this->position(['home' => $home ?? (str_starts_with($this->page['lang'], 'zh') ? '首页' : 'Home')]);
            return new Markup(implode(esc($sep ?? ' > '), array_map(fn ($v) => $v['active']
                ? '<span aria-current="page">' . esc($this->text($v['name'])) . '</span>'
                : '<a href="' . esc($this->cmsItem('position', ['v' => $v], 'link')) . '"' . ($this->cmsItem('position', ['v' => $v], 'link!') ? LINK_NEW : '')
                    . '>' . esc($this->text($v['name'])) . '</a>', $items)), 'UTF-8');
        }
        $current = $this->paging['current'];
        $count = $this->paging['rows'] ? (int) ceil($this->paging['rows'] / $this->paging['num']) : 1;
        $numbar = function () use ($current, $count): string {
            $out = '';
            $gap = false;
            for ($n = 1; $n <= $count; $n++) {
                if ($n > 1 && $n < $count && abs($n - $current) > 2) { // the first, the last and two either side of this one
                    if (!$gap) $out .= '<span class="gap">…</span>';
                    $gap = true;
                    continue;
                }
                $gap = false;
                $out .= $n === $current ? "<span aria-current=\"page\">$n</span>" : '<a href="' . esc($this->pageLink($n)) . "\">$n</a>";
            }
            return $out;
        };
        return match ($name) {
            'current' => $current,
            'count' => $count,
            'rows' => (int) $this->paging['rows'],
            'index' => $this->pageLink(1),
            'last' => $this->pageLink($count),
            'pre' => $current > 1 ? $this->pageLink($current - 1) : '',
            'next' => $current < $count ? $this->pageLink($current + 1) : '',
            'numbar' => new Markup($numbar(), 'UTF-8'),
            'bar' => new Markup($count < 2 ? '' : '<nav class="pagebar">'
                . ($current > 1 ? '<a href="' . esc($this->pageLink($current - 1)) . '" rel="prev">‹</a>' : '<span class="off">‹</span>') . $numbar()
                . ($current < $count ? '<a href="' . esc($this->pageLink($current + 1)) . '" rel="next">›</a>' : '<span class="off">›</span>') . '</nav>', 'UTF-8'),
            default => throw new RuntimeException("{page:$name} 不是分页条的标签"),
        };
    }

    /**
     * {page:name}, {page:title}, {page:description}, {page:keywords}, {page:image}; $set is what {set} gave the page
     * (null: nothing). name, which no SEO changes, is what the page is called: $set, else its entry's title, else its
     * column's name, else the site's name. The SEO filled in for this page's entry, else for its column (a column's page,
     * a single page), wins over $set for the others.
     * title: $set, else "name — 网站名称" with the name {set} gave ($called), else with its own; of the home page 首页标题.
     * description: $set, else an entry's summary, else the intro of the column, else (a single page) the start of its
     * text; of a page without a column (the home page, the search page) 首页描述.
     * keywords not filled in are those of the nearest column above that has some, else $set, else 站点信息's.
     * image: $set, else the page's own photo (an entry's first one, its column's cover, a single page's first one),
     * else 站点信息 › 分享图片; a whole address, so '' while 正式网址 is not an http(s):// one.
     */
    private function cmsSeo(string $name, mixed $set, mixed $called = null): mixed
    {
        $entry = $this->page['entry'] ?? null;
        $column = $this->page['column'] ?? null;
        $own = $entry !== null ? ($entry['seo'] ?? []) : ($column['seo'] ?? []);
        if ($name === 'name') return $set ?? $this->pageName();
        if ($name === 'title' || $name === 'description') {
            if (($v = $this->text($own[$name] ?? null)) !== '') return $v;
            return $set ?? ($name === 'title' ? $this->pageTitle((string) $called) : $this->pageAbout());
        }
        if ($name === 'keywords') {
            $v = $this->text($own['keywords'] ?? null);
            for ($c = $column; $v === '' && $c !== null; $c = $this->site['columns'][$c['parent'] ?? 0] ?? null) $v = $this->text($c['seo']['keywords'] ?? null);
            return $v !== '' ? $v : ((string) $set !== '' ? $set : $this->cmsPage('site', 'keywords'));
        }
        $src = (string) $set;
        if ($src === '' && $entry !== null && ($photos = $this->photos($entry))) $src = media_url($photos[0]);
        if ($src === '' && ($column['cover'] ?? null) !== null) $src = media_url($column['cover']);
        if ($src === '' && ($column['page'] ?? null) !== null && ($photos = $this->photos($column['page']))) $src = media_url($photos[0]);
        if ($src === '' && ($share = (string) ($this->site['settings']['image.share'] ?? '')) !== '') $src = media_url($share);
        if (preg_match('#^https?://#i', $src)) return $src;
        $base = rtrim((string) ($this->site['settings']['siteUrl'] ?? ''), '/');
        return str_starts_with($src, '/') && preg_match('#^https?://[^/\s]+\z#', $base) ? $base . $src : '';
    }

    /** What this page is called: its entry (or single page), else its column; '' for the home page and the search page. */
    private function ownName(): string
    {
        $entry = $this->content();
        $name = $entry === null ? '' : (string) $this->entryField($entry, 'title');
        return $name !== '' || !isset($this->page['column']) ? $name : (string) $this->sectionField($this->page['column'], 'name');
    }

    /** {page:name} without {set}. */
    private function pageName(): string
    {
        return ($name = $this->ownName()) !== '' ? $name : (string) $this->cmsPage('site', 'siteName');
    }

    /** {page:title} without {set}. */
    private function pageTitle(string $called): string
    {
        $site = (string) $this->cmsPage('site', 'siteName');
        if (($name = $called !== '' ? $called : $this->ownName()) !== '') return $site === '' || $site === $name ? $name : "$name — $site";
        return ($this->page['route'] ?? '') === '' && ($title = (string) $this->cmsPage('site', 'title')) !== '' ? $title : $site;
    }

    /** {page:description} without {set}. */
    private function pageAbout(): string
    {
        $column = $this->page['column'] ?? null;
        $intro = $column === null ? '' : (string) $this->sectionField($column, 'intro');
        if (($entry = $this->page['entry'] ?? null) !== null) return ($v = (string) $this->entryField($entry, 'summary')) !== '' ? $v : $intro;
        if ($column === null) return (string) $this->cmsPage('site', 'description');
        if ($intro !== '' || !isset($column['page'])) return $intro;
        return (string) $this->cmsFormat((string) $this->entryField($column['page'], 'summary'), ['len' => 160]); // its summary is all its text
    }

    /**
     * {page:schema}: what the page is, for search engines: JSON-LD of schema.org in a <script>. The home page: the
     * organisation (公司名称, else 网站名称; logo, 联系邮箱, 电话, 地址, 社媒链接) and the site in the page's language;
     * another page: the page (a section's list a CollectionPage, an entry or a single page a WebPage: its name, its
     * SEO description else its summary or the section's intro cut to 160 characters, language, image, dates, who
     * publishes it) and its
     * breadcrumb, from the site's name to this page. What AI answers quote (GEO) is read from these facts as well.
     * '' for a page with no way to it (the search page), and while 正式网址 is not an http(s):// address: the
     * addresses in it are whole ones.
     */
    private function schema(): string|Markup
    {
        $s = $this->site['settings'];
        $base = rtrim((string) ($s['siteUrl'] ?? ''), '/');
        if (!preg_match('#^https?://[^/\s]+\z#', $base)) return '';
        $lang = $this->page['lang'];
        $text = fn (string $key) => js_trim((string) ($s["$key.$lang"] ?? $s[$key] ?? ''));
        $name = $text('siteName');
        if (($this->page['route'] ?? '') === '' && !isset($this->page['column']) && !isset($this->page['entry'])) {
            $home = $base . page_url($lang, '', $this->site['default_lang']);
            $social = array_filter($s, fn ($v, $k) => str_starts_with((string) $k, 'social.') && str_starts_with((string) $v, 'https://'), ARRAY_FILTER_USE_BOTH);
            ksort($social);
            $logo = $text('image.logo');
            $graph = [
                ['@type' => 'Organization', '@id' => "$base/#organization", 'name' => $text('company.name') ?: $name, 'url' => "$base/",
                    'logo' => $logo === '' ? '' : $base . media_url($logo), 'email' => $text('email'), 'telephone' => $text('company.phone'),
                    'address' => $text('company.address'), 'sameAs' => array_values($social)],
                ['@type' => 'WebSite', '@id' => "$home#website", 'name' => $name, 'url' => $home, 'inLanguage' => (string) $this->cmsPage('lang', 'html_lang'),
                    'description' => $text('description'), 'publisher' => ['@id' => "$base/#organization"]],
            ];
            $data = ['@context' => 'https://schema.org', '@graph' => array_map(fn ($node) => array_filter($node, fn ($v) => $v !== '' && $v !== []), $graph)];
        } else {
            $items = [];
            foreach ($this->position(['home' => $name]) as $n => $v) {
                $link = $this->cmsItem('position', ['v' => $v], 'link');
                $items[] = ['@type' => 'ListItem', 'position' => $n + 1, 'name' => (string) $this->text($v['name']), 'item' => $link[0] === '/' ? $base . $link : $link];
            }
            if (count($items) < 2) return '';
            $url = $base . page_url($lang, (string) $this->page['route'], $this->site['default_lang']);
            $entry = $this->page['entry'] ?? null;
            $column = $this->page['column'] ?? null;
            $shown = $entry ?? $column['page'] ?? null; // an entry, a single page, or null for the list of a section
            $about = $this->text(($entry !== null ? $entry['seo'] ?? [] : $column['seo'] ?? [])['description'] ?? null);
            // else the summary or the intro, as plain text cut like a description: a single page's summary is all its text
            if ($about === '') $about = (string) $this->cmsFormat($shown !== null ? (string) $this->entryField($shown, 'summary') : $this->text($column['intro'] ?? null), ['len' => 160]);
            $this->days ??= page_days($this->site);
            $graph = [
                ['@type' => $shown === null ? 'CollectionPage' : 'WebPage', '@id' => "$url#webpage", 'url' => $url, 'name' => end($items)['name'],
                    'description' => js_trim($about), 'inLanguage' => (string) $this->cmsPage('lang', 'html_lang'),
                    'isPartOf' => ['@id' => $base . page_url($lang, '', $this->site['default_lang']) . '#website'],
                    'image' => (string) $this->cmsSeo('image', null), 'datePublished' => (string) ($shown['date'] ?? ''),
                    'dateModified' => $this->days[$this->page['route']] ?? '', 'breadcrumb' => ['@id' => "$url#breadcrumb"],
                    'publisher' => ['@type' => 'Organization', '@id' => "$base/#organization", 'name' => $text('company.name') ?: $name]],
                ['@type' => 'BreadcrumbList', '@id' => "$url#breadcrumb", 'itemListElement' => $items],
            ];
            $data = ['@context' => 'https://schema.org', '@graph' => array_map(fn ($node) => array_filter($node, fn ($v) => $v !== ''), $graph)];
        }
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_THROW_ON_ERROR); // <: no </script> in it
        return new Markup("<script type=\"application/ld+json\">$json</script>", 'UTF-8');
    }

    /**
     * /search/LANG.js, what the search page searches (app/site/search.js): every published entry and single page in
     * that language, by its title, summary, section and the text of its text fields (at most 500 characters).
     */
    public function searchIndex(string $lang): string
    {
        $this->page = ['lang' => $lang];
        $plain = fn (mixed $v) => $this->cmsFormat((string) $v, ['drophtml' => 1]);
        $items = [];
        $singles = array_filter($this->site['columns'], fn ($c) => $c['page'] !== null && $c['jump'] === null); // not one that leads elsewhere
        foreach ([...$this->site['entries'], ...array_column($singles, 'page')] as $e) {
            $title = $this->entryField($e, 'title');
            if ($title === '') continue;
            $more = [];
            foreach ($this->entryModel($e)['fields'] as $key => $f) {
                if (in_array($f['type'], ['text', 'textarea', 'richtext'], true)) $more[] = $plain($this->text($e['fields'][$key] ?? null));
            }
            $items[] = ['t' => $title, 'u' => $this->entryField($e, 'link'), 's' => $plain($this->entryField($e, 'summary')),
                'c' => $this->entryField($e, 'sortname'), 'd' => (string) $e['date'], 'x' => mb_substr(implode(' ', array_filter($more)), 0, 500)];
        }
        return 'window.cmsSearch = ' . json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_THROW_ON_ERROR) . ";\n";
    }

    /**
     * {visit:code}: the script that reports the visit of the page (mili/public/visit.php, stats.php): its path, and the
     * site the visitor came from when it is another one. To 统计地址, else to the site's own /visit.php (the site and the
     * admin on one host: root.htaccess, the debugger); '' while 访客统计 is turned off.
     */
    private static function visitCode(array $settings): string|Markup
    {
        if (($settings['statsOff'] ?? '') === '1') return '';
        $url = (string) ($settings['statsUrl'] ?? '');
        $to = json_encode(preg_match('#^https?://#i', $url) ? $url : '/visit.php', JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        return new Markup("<script>(function(u){var r=document.referrer;try{if(new URL(r).host===location.host)r=''}catch(e){r=''}"
            . "var d=JSON.stringify({p:location.pathname,r:r});"
            . "if(!(navigator.sendBeacon&&navigator.sendBeacon(u,d)))fetch(u,{method:'POST',body:d,mode:'no-cors',keepalive:true}).catch(function(){})})($to)</script>", 'UTF-8');
    }

    /** The labels the pages asked for and did not find (t()): key => the languages it is missing in. */
    public function missing(): array
    {
        ksort($this->missing);
        return array_map('array_keys', $this->missing);
    }

    /** The column with this slug. */
    private function column(string $slug): array
    {
        foreach ($this->site['columns'] as $c) if ($c['slug'] === $slug) return $c;
        throw new RuntimeException("没有网址名是 $slug 的栏目");
    }

    /** The columns right below $col, or the top columns; not a single page switched off. */
    private function children(?array $col = null): array
    {
        $parent = $col['id'] ?? null;
        return array_values(array_filter($this->site['columns'], fn ($c) => $c['parent'] === $parent && !$c['off']));
    }

    /**
     * The published entries of a column, or of every column of a model (its code), in page order, those with 置顶 first.
     * $options: deep (also the entries of the columns below), limit (at most that many).
     */
    private function entries(array|string $of, array $options = []): array
    {
        if (is_string($of)) {
            if (!isset($this->site['models'][$of])) throw new RuntimeException("没有代号是 $of 的内容模型");
            $in = array_filter(array_map(fn ($c) => $c['model'] === $of, $this->site['columns']));
        } else {
            $in = [$of['id'] => true];
            // Tree order: a column comes after its parent.
            if ($options['deep'] ?? false) foreach ($this->site['columns'] as $c) if (isset($in[$c['parent'] ?? 0])) $in[$c['id']] = true;
        }
        $out = array_values(array_filter($this->site['entries'], fn ($e) => isset($in[$e['column']])));
        $out = self::pinnedFirst($out);
        return isset($options['limit']) ? array_slice($out, 0, (int) $options['limit']) : $out;
    }

    /** Entries with 置顶 before the others, each kind in the order it had. */
    private static function pinnedFirst(array $entries): array
    {
        usort($entries, fn ($a, $b) => $b['pinned'] <=> $a['pinned']);
        return $entries;
    }

    /** The fields of a model (its code), or only those of one group, such as the rows of the specification table. */
    private function fields(string $model, ?string $group = null): array
    {
        $m = $this->site['models'][$model] ?? throw new RuntimeException("没有代号是 $model 的内容模型");
        return array_values(array_filter($m['fields'], fn ($f) => $group === null || $f['grp'] === $group));
    }

    // ---- The cms tags (tags.php) ----

    /** {KIND …}: the items of a list tag, each {i, n, v}: its number from 1 and from 0, and the thing itself. */
    private function cmsList(string $kind, array $p): array
    {
        $need = fn (string $key) => ($p[$key] ?? '') !== '' ? (string) $p[$key]
            : throw new RuntimeException("{{$kind}} 后面要写它的代号，例如 " . ['slide' => '{slide home}', 'link' => '{link footer}', 'form' => '{form feedback}'][$kind]);
        $items = match ($kind) {
            'nav' => array_filter($this->below($p['parent'] ?? ''), fn ($c) => $c['in_nav']),
            'sort' => isset($p['scode']) ? array_filter(array_map($this->column(...), $this->codes((string) $p['scode'])), fn ($c) => !$c['off']) : $this->below($p['parent'] ?? ''),
            'list' => $this->listEntries($p),
            'content' => $this->oneContent($p),
            'pics' => $this->pics($p),
            'field' => $this->contentFields($p),
            'slide' => $this->site['slides'][$need('gid')] ?? [],
            'link' => $this->site['links'][$need('gid')] ?? [],
            'lang' => $this->site['languages'],
            'position' => $this->position($p),
            'form' => $this->formFields($need('code'), !empty($p['required'])),
            default => throw new RuntimeException("没有 {{$kind}} 这个标签"),
        };
        foreach (['start', 'num'] as $key) {
            if (($p[$key] ?? '') !== '' && !ctype_digit((string) $p[$key])) throw new RuntimeException("{{$kind}} 的 $key= 要写数字，不是 {$p[$key]}");
        }
        $num =($p['num'] ?? '') === '' ? null : max(0, (int) $p['num']);
        $items = array_slice(array_values($items), max(1, (int) ($p['start'] ?? 1)) - 1);
        if ($kind === 'list' && !empty($p['page'])) { // 分页: this page's part of the list; the build makes a page for each part
            if (!isset($this->page['column']) || isset($this->page['entry'])) throw new RuntimeException('{list page} 只能用在栏目的页面上');
            // 每页条数 of the column or its model, else what the template says
            $num = ($this->listOwner($p)['per_page'] ?? 0) ?: $num ?: 12;
            // the same list again is the one an element around it asks for its items (tags.php)
            if ($this->paging['used'] && $this->paging['used'] !== $p) throw new RuntimeException('一个页面只能有一个 {list page}');
            $this->paging = ['used' => $p, 'rows' => count($items), 'num' => $num] + $this->paging;
            $items = array_slice($items, ($this->paging['current'] - 1) * $num);
        }
        $out = [];
        foreach (array_slice($items, 0, $num) as $n => $v) $out[] = ['i' => $n + 1, 'n' => $n, 'v' => $v];
        return $out;
    }

    /** [KIND:FIELD]: a field of an item of a list tag; with lang= (a code, or default), in that language. */
    private function cmsItem(string $kind, mixed $item, string $field, ?string $lang = null): mixed
    {
        if ($lang !== null) return $this->inLang($lang, fn () => $this->cmsItem($kind, $item, $field));
        if (!is_array($item) || !array_key_exists('v', $item)) throw new RuntimeException("[$kind:$field] 要写在 {{$kind}}…{/$kind} 里面");
        if ($field === 'i' || $field === 'n') return $item[$field];
        $v = $item['v'];
        if ($kind === 'nav' || $kind === 'sort') return $this->sectionField($v, $field, $kind === 'nav');
        if ($kind === 'list' || $kind === 'content') return $this->entryField($v, $field);
        if ($kind === 'lang') return $this->langField($v, $field);
        $v = match ($kind) {
            'slide' => ['src' => media_url($v['image']), 'link' => $this->ownLink((string) $v['link']), 'title' => $this->text($v['title']), 'subtitle' => $this->text($v['subtitle'])],
            // external: another site's address, which the theme may open in a new tab
            'link' => ['name' => $v['name'], 'link' => $this->ownLink($v['url']), 'logo' => $v['logo'] === null ? '' : media_url($v['logo']), 'external' => preg_match('#^https?://#i', $v['url']) ? '1' : ''],
            'field' => ['key' => $v['field']['key'], 'label' => $this->text($v['field']['label']), 'type' => $v['field']['type'], 'value' => $this->fieldValue($v['field'], $v['value'])],
            'form' => ['key' => $v['key'], 'type' => $v['type'], 'label' => $this->text($v['label']), 'required' => $v['required'] ? '1' : '', 'formname' => $v['formname']],
            'position' => ['name' => $this->text($v['name']), 'active' => $v['active'],
                'link' => isset($v['column']) ? $this->sectionLink($v['column']) : page_url($this->page['lang'], $v['route'], $this->site['default_lang']),
                'link!' => isset($v['column']) ? $this->sectionNew($v['column']) : ''],
            default => $v, // pics are made ready
        };
        return array_key_exists($field, $v) ? $v[$field] : throw new RuntimeException("[$kind:$field]：没有 $field 这一项，可以用 " . implode('、', ['i', 'n', ...CMS_ITEM_FIELDS[$kind]]));
    }

    /**
     * {site:KEY}, {sort:FIELD}, {content:FIELD}, {lang:FIELD}: of the page being built; '' where the page has none. With
     * lang= (a code, or default), in that language; {sort:…} with scode=, of that column ('' for scode= with nothing).
     */
    private function cmsPage(string $kind, string $name, ?string $lang = null, ?string $scode = null): mixed
    {
        if ($lang !== null) return $this->inLang($lang, fn () => $this->cmsPage($kind, $name, scode: $scode));
        if ($kind === 'site') {
            $s = $this->site['settings'];
            $key = site_key($s, $name, $this->page['lang']);
            $value = (string) ($s["$key.{$this->page['lang']}"] ?? $s[$key] ?? ''); // keywords.en for {site:keywords}
            // a name no setting has, not even in another language, and none of the 站点信息 and 公司信息 pages: a slip
            if ($value === '' && !preg_grep('/^' . preg_quote($key, '/') . '(\.|$)/', array_keys($s)) && !in_array($name, $names = site_names(), true)) {
                $near = TagCompiler::near($name, $names);
                throw new RuntimeException("{site:$name}：没有 $name 这一项" . ($near ? "，是不是 {site:$near}？" : ''));
            }
            return str_starts_with($key, 'image.') && $value !== '' ? media_url($value) : $value;
        }
        if ($kind === 'lang') return $this->langField(array_column($this->site['languages'], null, 'code')[$this->page['lang']] ?? $this->page['language'], $name);
        if ($kind === 'search') return match ($name) { // 站内搜索: the page, the index of the pages in this language, the script
            'link' => $this->search ? page_url($this->page['lang'], SEARCH_ROUTE, $this->site['default_lang']) : '',
            'index' => "/search/{$this->page['lang']}.js",
            'script' => '/search/search.js',
            default => throw new RuntimeException("{search:$name}：没有 $name 这一项，可以用 " . implode('、', ['link', 'index', 'script'])),
        };
        if ($kind === 'visit') return $name === 'code' ? self::visitCode($this->site['settings'] ?? [])
            : throw new RuntimeException("{visit:$name}：没有 $name 这一项，可以用 " . implode('、', ['code']));
        if ($kind === 'milicms') return match ($name) { // the program's own: its version, and its 更新日志 in the page's language
            'version' => milicms_version(),
            'changelog' => new Markup(implode('', array_map(fn ($v) => '<h3>v' . esc($v['version'] . ($v['date'] === '' ? '' : " · {$v['date']}")) . '</h3><ul><li>'
                . implode('</li><li>', $v['items']) . '</li></ul>', milicms_log($this->page['lang']))), 'UTF-8'),
            default => throw new RuntimeException("{milicms:$name}：没有 $name 这一项，可以用 " . implode('、', ['version', 'changelog'])),
        };
        if ($kind === 'sort') {
            $c = $scode === null ? ($this->page['column'] ?? null) : ($scode === '' ? null : $this->column($scode));
            if ($c !== null) return $this->sectionField($c, $name);
            return in_array(rtrim($name, '!'), CMS_SECTION_FIELDS, true) ? '' : throw new RuntimeException("{sort:$name}：栏目没有 $name 这一项，可以用 " . implode('、', CMS_SECTION_FIELDS));
        }
        $entry = $this->content();
        if ($entry !== null) return $this->entryField($entry, $name);
        return in_array(rtrim($name, '!'), CMS_ENTRY_FIELDS, true) || $this->modelField($name) ? '' : throw new RuntimeException("{content:$name}：没有 $name 这个字段");
    }

    /**
     * |cms_fmt: style= a date in that form (Y-m-d, as PHP's date()), drophtml=1 the text without HTML, len= at most
     * that many characters, then more= (… unless set).
     */
    /**
     * cms_attr: a value in an attribute (tags.php attrFilter), escaped. Rich text is only its text, so its HTML cannot
     * end the attribute; a link (url) only with a scheme that runs nothing (url_scheme_ok), else ''; in onclick and the
     * like (js) a JavaScript string, as the browser reads &#39; there as a quote; outside quotes (bare) also the spaces
     * and =, and an empty value alone "".
     */
    private function attr(mixed $v, string $kind = '', int $bare = 0): string
    {
        $text = $v instanceof Markup ? (string) $this->cmsFormat((string) $v, ['drophtml' => 1]) : (string) ($v ?? '');
        if ($kind === 'url' && !url_scheme_ok($text)) $text = '';
        $out = $kind === 'js' ? $this->twig->getRuntime(EscaperRuntime::class)->escape($text, 'js') : esc($text);
        if (!$bare) return $out;
        return $out === '' ? ($bare === 2 ? '""' : '') : strtr($out, ["\t" => '&#9;', "\n" => '&#10;', "\f" => '&#12;', "\r" => '&#13;', ' ' => '&#32;', '=' => '&#61;']);
    }

    private function cmsFormat(mixed $value, array $o): mixed
    {
        if (isset($o['style']) && is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) && ($d = date_create_immutable($value))) {
            $value = $d->format((string) $o['style']);
        }
        if (!empty($o['drophtml']) || isset($o['len'])) {
            $value = preg_replace('~<(?:br|/p|/li|/h[1-6]|/div|/tr|/td|/th)\b[^>]*>~i', ' ', (string) $value);
            $value = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        }
        if (isset($o['len']) && mb_strlen($value) > (int) $o['len']) $value = rtrim(mb_substr($value, 0, max(0, (int) $o['len']))) . ($o['more'] ?? '…');
        return $value;
    }

    /** The columns right below the one with this slug, or the top ones for ''. */
    private function below(string $slug): array
    {
        return $this->children($slug === '' ? null : $this->column($slug));
    }

    /** a,b,c as a list of slugs. */
    private function codes(string $list): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $list)), fn ($s) => $s !== ''));
    }

    /**
     * {list}: the entries of scode= ({list news}; and the columns below), of model=, or of the page's column; only those
     * with 推荐 (featured); those with 置顶 first. The order is order=, else 列表排序 of the column or its model; in the
     * paged list of a column's page ({list page}) that setting comes first.
     */
    private function listEntries(array $p): array
    {
        if (isset($p['model'])) {
            $out = $this->entries((string) $p['model']);
        } else {
            $roots = isset($p['scode']) ? array_map($this->column(...), $this->codes((string) $p['scode']))
                : [$this->page['column'] ?? throw new RuntimeException('{list} 不在栏目页或内容页里时，后面要写栏目的网址名，例如 {list news}，或者写 model=')];
            $in = [];
            foreach ($roots as $c) foreach ($this->entries($c, ['deep' => true]) as $e) $in[$e['id']] = true;
            $out = array_values(array_filter($this->site['entries'], fn ($e) => isset($in[$e['id']])));
        }
        if (!empty($p['featured'])) $out = array_values(array_filter($out, fn ($e) => $e['featured']));
        $said = (string) ($p['order'] ?? '');
        if ($said !== '' && !isset(LIST_ORDERS[$said])) throw new RuntimeException('{list} 的 order= 可以写 sorting（后台里的顺序）、date（日期，新的在前）、date-asc（日期，旧的在前）或 new（最近添加的在前）');
        $set = $this->listOwner($p)['list_order'] ?? '';
        return self::ordered($out, !empty($p['page']) ? ($set ?: $said) : ($said ?: $set));
    }

    /** The column, or the model for model=, whose list settings (列表设置) a {list} follows; null for one of several columns. */
    private function listOwner(array $p): ?array
    {
        if (isset($p['model'])) return $this->site['models'][(string) $p['model']] ?? null;
        if (!isset($p['scode'])) return $this->page['column'] ?? null;
        $codes = $this->codes((string) $p['scode']);
        return count($codes) === 1 ? $this->column($codes[0]) : null;
    }

    /** Entries in an order of LIST_ORDERS, '' as sorting: ties keep the order of the admin, those with 置顶 come first. */
    private static function ordered(array $entries, string $order): array
    {
        $by = match ($order) {
            'date' => fn ($a, $b) => strcmp((string) $b['date'], (string) $a['date']),
            'date-asc' => fn ($a, $b) => [(string) $a['date'] === '', $a['date']] <=> [(string) $b['date'] === '', $b['date']], // without a date: last
            'new' => fn ($a, $b) => $b['id'] <=> $a['id'],
            default => null,
        };
        if ($by) usort($entries, $by);
        return self::pinnedFirst($entries);
    }

    /** {content}: the entry with id=, or the content of the single page scode=. */
    private function oneContent(array $p): array
    {
        if (($p['id'] ?? '') !== '') return array_filter([$this->entryById((int) $p['id'])]);
        if (!isset($p['scode'])) throw new RuntimeException('{content} 后面要写单页栏目的网址名，例如 {content about}，或者写 id=');
        $c = $this->column((string) $p['scode']);
        if ($this->site['models'][$c['model']]['kind'] !== 'single') throw new RuntimeException("scode={$c['slug']} 不是单页栏目，{content} 只读单页栏目的内容");
        return array_filter([$c['page']]);
    }

    /** {pics}: the photos of an image field (field=, else of every one) of the entry id=, else of this page's. */
    private function pics(array $p): array
    {
        $e = ($p['id'] ?? '') !== '' ? $this->entryById((int) $p['id']) : $this->content();
        $field = isset($p['field']) ? (string) $p['field'] : null;
        if ($field !== null && !$this->modelField($field, ['image', 'images'])) throw new RuntimeException("{pics} 后面要写图片字段的代号：没有图片字段 $field");
        return $e === null ? [] : array_map(fn ($file) => ['src' => media_url($file)], $this->photos($e, $field));
    }

    /** The files of an entry's image field $field, else of all its image fields, in the order of the model. */
    private function photos(array $e, ?string $field = null): array
    {
        $out = [];
        foreach ($this->entryModel($e)['fields'] as $key => $f) {
            if (!in_array($f['type'], ['image', 'images'], true) || ($field !== null && $key !== $field)) continue;
            $v = $e['fields'][$key] ?? null;
            array_push($out, ...($f['type'] === 'images' ? (array) $v : array_filter([$v])));
        }
        return $out;
    }

    /** The entry of this page, or the content of its single page; null on the other pages. */
    private function content(): ?array
    {
        return $this->page['entry'] ?? $this->page['column']['page'] ?? null;
    }

    /**
     * {field}: the fields of this page's content but its title, with their values: of the group gid=, of the types
     * type= (text,url…), only those filled in (filled=1).
     */
    private function contentFields(array $p): array
    {
        $e = $this->content();
        if ($e === null) return [];
        $types = isset($p['type']) ? $this->codes((string) $p['type']) : null;
        $out = [];
        foreach ($this->entryModel($e)['fields'] as $key => $f) {
            if ($key === 'title' || (isset($p['gid']) && $f['grp'] !== (string) $p['gid']) || ($types !== null && !in_array($f['type'], $types, true))) continue;
            $item = ['field' => $f, 'value' => $e['fields'][$key] ?? null];
            if (empty($p['filled']) || (string) $this->fieldValue($f, $item['value']) !== '') $out[] = $item;
        }
        return $out;
    }

    /** {form}: the fields of the form with this code (only the required ones), each with the form's name. */
    private function formFields(string $code, bool $required): array
    {
        $form = $this->site['forms'][$code] ?? throw new RuntimeException("没有代号是 $code 的表单");
        return array_map(fn ($f) => $f + ['formname' => $form['name']], array_filter($form['fields'], fn ($f) => !$required || $f['required']));
    }

    /** What $fn gives with the page in the language $code (default: the site's default language). */
    private function inLang(string $code, callable $fn): mixed
    {
        $code = $code === 'default' ? $this->site['default_lang'] : $code;
        if (!in_array($code, array_column($this->site['languages'], 'code'), true)) throw new RuntimeException("lang={$code}：网站没有这个语言");
        $was = $this->page['lang'];
        $this->page['lang'] = $code;
        try {
            return $fn();
        } finally {
            $this->page['lang'] = $was;
        }
    }

    /**
     * {position}: home (when home= names it), the columns above with a link, the entry; the last is this page. Their
     * names and links are of the language [position:…] asks for (cmsItem()).
     */
    private function position(array $p): array
    {
        $out = [];
        if (isset($p['home'])) $out[] = ['name' => (string) $p['home'], 'route' => ''];
        // a column without a page of its own is there when it is a part of a page above: products/home-decor/#vases
        foreach ($this->page['trail'] ?? [] as $c) if (!$c['off'] && ($c['jump'] !== null || $this->pageOf($c) !== null)) $out[] = ['name' => $c['name'], 'column' => $c];
        if (isset($this->page['entry'])) $out[] = ['name' => $this->page['entry']['title'], 'route' => $this->page['entry']['route']];
        foreach ($out as $k => $item) $out[$k]['active'] = $k === count($out) - 1 ? '1' : '';
        return $out;
    }

    /** A published entry, or the content of a single page, by id; null when there is none. */
    private function entryById(int $id): ?array
    {
        if (isset($this->site['entries'][$id])) return $this->site['entries'][$id];
        foreach ($this->site['columns'] as $c) if (($c['page']['id'] ?? null) === $id) return $c['page'];
        return null;
    }

    private function entryModel(array $e): array
    {
        return $this->site['models'][$this->site['columns'][$e['column']]['model']];
    }

    /** Whether some model has a field with this code (of one of these types). */
    private function modelField(string $key, ?array $types = null): bool
    {
        foreach ($this->site['models'] as $m) if (isset($m['fields'][$key]) && ($types === null || in_array($m['fields'][$key]['type'], $types, true))) return true;
        return false;
    }

    /** A text of a field, or a name, in the page's language; '' when there is none. */
    private function text(mixed $value): string
    {
        return js_trim((string) (is_array($value) ? ($value[$this->page['lang']] ?? '') : ($value ?? '')));
    }

    /** The column itself when it has a page, else the nearest column above it that has one; null when none has. */
    private function pageOf(?array $c): ?array
    {
        while ($c !== null && $c['route'] === null) $c = $this->site['columns'][$c['parent'] ?? 0] ?? null;
        return $c;
    }

    /**
     * The address of a column: its page; for a column without one, the page it is a part of with #slug: the nearest
     * page above it, else the home page (a single page shown on the home page). With a 跳转链接, its own or that of the
     * page it would be a part of: where that leads.
     */
    private function sectionLink(array $c): string
    {
        if ($c['off']) return ''; // so an element made of this link is left out as well (tags.php)
        $page = $this->linked($c);
        if (($page['jump'] ?? null) !== null) return $page['jump'][$this->page['lang']];
        $url = page_url($this->page['lang'], $page['route'] ?? '', $this->site['default_lang']);
        return ($page['id'] ?? null) === $c['id'] ? $url : "$url#{$c['slug']}";
    }

    /** The column whose page or 跳转链接 a link to $c opens: its own, else that of the page it is a part of. */
    private function linked(array $c): ?array
    {
        return $c['jump'] !== null ? $c : $this->pageOf($c);
    }

    /**
     * '1' when sectionLink() leads on by a 跳转链接 set to open a new page (修改栏目), else ''. It is the field link! (and
     * parentlink!, toplink!, sortlink!), which no template can write: the compiler asks it behind each such address in
     * the href of an <a> and writes LINK_NEW there (TagCompiler::opens()), so every theme follows the setting.
     */
    private function sectionNew(array $c): string
    {
        $page = $c['off'] ? null : $this->linked($c);
        return ($page['jump'] ?? null) !== null && $page['link_new'] ? '1' : '';
    }

    /**
     * The address typed for a slide or a link of 扩展: a page of this site, such as /manual/ or /news/#top, leads to
     * that page in the language of the page being built. Any other (/en/manual/, another site) stays as it is typed.
     */
    private function ownLink(string $link): string
    {
        if (!preg_match('~^/([^?#]*)(.*)\z~s', $link, $m)) return $link;
        $this->routes ??= array_flip(['', SEARCH_ROUTE, ...array_filter(array_column([...$this->site['columns'], ...$this->site['entries']], 'route'), is_string(...))]);
        $route = $m[1] === '' || str_ends_with($m[1], '/') ? $m[1] : "$m[1]/";
        return isset($this->routes[$route]) ? page_url($this->page['lang'], $route, $this->site['default_lang']) . $m[2] : $link;
    }

    /** A field of a column ([nav:…], [sort:…], {sort:…}); in a menu ($nav) soncount counts the columns below it in the menu. */
    private function sectionField(array $c, string $f, bool $nav = false): mixed
    {
        $lang = $this->page['lang'];
        $parent = $this->site['columns'][$c['parent'] ?? 0] ?? null;
        $top = $c;
        while ($top['parent'] !== null) $top = $this->site['columns'][$top['parent']];
        return match ($f) {
            'id' => $c['id'],
            'scode' => $c['slug'],
            'name' => $c['name'][$lang] ?? '',
            'intro' => $c['intro'][$lang] ?? '',
            'link' => $this->sectionLink($c),
            'link!' => $this->sectionNew($c),
            'cover' => $c['cover'] === null ? '' : media_url($c['cover']),
            'model' => $c['model'],
            'pcode' => $parent['slug'] ?? '',
            'parentname' => $parent === null ? '' : $parent['name'][$lang] ?? '',
            'parentlink' => $parent === null ? '' : $this->sectionLink($parent),
            'parentlink!' => $parent === null ? '' : $this->sectionNew($parent),
            'tcode' => $top['slug'],
            'topname' => $top['name'][$lang] ?? '',
            'toplink' => $this->sectionLink($top),
            'toplink!' => $this->sectionNew($top),
            'rows' => count($this->entries($c, ['deep' => true])),
            'soncount' => count(array_filter($this->children($c), fn ($k) => !$nav || $k['in_nav'])),
            'active' => in_array($c['id'], array_column($this->page['trail'] ?? [], 'id'), true) ? '1' : '',
            default => throw new RuntimeException("栏目没有 $f 这一项，可以用 " . implode('、', CMS_SECTION_FIELDS)),
        };
    }

    /**
     * A field of an entry or a single page ([list:…], [content:…], {content:…}): a field of its model by its code,
     * else a built-in one; a field another model has is '' here.
     */
    private function entryField(array $e, string $f): mixed
    {
        $lang = $this->page['lang'];
        $default = $this->site['default_lang'];
        $fields = $this->entryModel($e)['fields'];
        if ($f !== 'title' && isset($fields[$f])) return $this->fieldValue($fields[$f], $e['fields'][$f] ?? null);
        if ($f === 'cover') return ($photos = $this->photos($e)) ? media_url($photos[0]) : ''; // the first photo
        if ($f === 'piccount') return count($this->photos($e));
        if ($f === 'summary') { // the first multi-line text, else the text of the first rich text (a single page has only that)
            foreach ($fields as $k => $x) if ($x['type'] === 'textarea') return $this->text($e['fields'][$k]);
            foreach ($fields as $k => $x) if ($x['type'] === 'richtext') return $this->cmsFormat($this->text($e['fields'][$k]), ['drophtml' => 1]);
            return '';
        }
        if (in_array($f, ['prelink', 'pretitle', 'nextlink', 'nexttitle'], true)) { // the entry before or after it in its column
            $same = self::ordered(array_values(array_filter($this->site['entries'], fn ($x) => $x['column'] === $e['column'])), $this->site['columns'][$e['column']]['list_order'] ?? '');
            $k = array_search($e['id'], array_column($same, 'id'), true);
            $near = $k === false ? null : $same[$k + (str_starts_with($f, 'pre') ? -1 : 1)] ?? null;
            return $near === null ? '' : (str_ends_with($f, 'link') ? page_url($lang, $near['route'], $default) : $this->text($near['title']));
        }
        $col = $this->site['columns'][$e['column']];
        return match ($f) {
            'id' => $e['id'],
            'title' => $this->text($e['title']),
            'link' => ($col['page']['id'] ?? null) === $e['id'] ? $this->sectionLink($col) : page_url($lang, $e['route'], $default), // a single page is its column
            'link!' => ($col['page']['id'] ?? null) === $e['id'] ? $this->sectionNew($col) : '',
            'slug' => (string) $e['slug'],
            'date' => (string) $e['date'],
            'pinned', 'featured' => $e[$f] ? '1' : '',
            'scode' => $col['slug'],
            'sortname' => $col['name'][$lang] ?? '',
            'sortlink' => $this->sectionLink($col),
            'sortlink!' => $this->sectionNew($col),
            default => $this->modelField($f) ? '' : throw new RuntimeException("内容没有 $f 这一项：它不是模型的字段，也不是 " . implode('、', CMS_ENTRY_FIELDS)),
        };
    }

    /** A field's value as a tag gives it: rich text as HTML (filtered when saved), a photo's address, a switch '1' or ''. */
    private function fieldValue(array $field, mixed $v): mixed
    {
        return match ($field['type']) {
            'image' => $v === null ? '' : media_url($v),
            'images' => $v ? media_url($v[0]) : '',
            'richtext' => ($html = $this->text($v)) === '' ? '' : new Markup($html, 'UTF-8'),
            'switch' => $this->text($v) === '1' ? '1' : '',
            default => $this->text($v),
        };
    }

    /** A field of a language ([lang:…], {lang:…}); link is this page in that language, home its home page. */
    private function langField(array $l, string $f): mixed
    {
        $link = fn () => page_url($l['code'], $this->page['route'] ?? '', $this->site['default_lang']);
        return match ($f) {
            'code', 'name', 'short', 'html_lang', 'hreflang', 'og_locale' => $l[$f],
            'link' => $link(),
            'url' => rtrim((string) ($this->site['settings']['siteUrl'] ?? ''), '/') . $link(),
            'home' => page_url($l['code'], '', $this->site['default_lang']),
            'active' => $l['code'] === $this->page['lang'] ? '1' : '',
            'default' => $l['is_default'] ? '1' : '',
            default => throw new RuntimeException("语言没有 $f 这一项，可以用 " . implode('、', CMS_LANG_FIELDS)),
        };
    }
}

// Where a template names a file of its theme: /assets/ at the start of an address, in quotes, url(…), a parameter or a
// srcset, or after {page:base_url}. Not in https://example.com/assets/x.css, nor in a text (<code>/assets/</code>).
const THEME_ASSETS = '~(?:["\'(=,}]|&quot;|,\s{1,9})\K/assets/~';

/**
 * The theme's files, each with its cms tags turned into Twig (tags.php) as Twig reads it, and with /assets/, as a theme
 * writes the address of its own files whatever its folder is called, turned into where they are ($assets, assets_url()).
 */
final class TagLoader implements LoaderInterface
{
    /** $fields: the codes of the site's model fields, which [price] in a {list} may name (cms_tags()). */
    public function __construct(private readonly FilesystemLoader $files, private readonly array $fields = [], private readonly string $assets = '/assets/') {}

    public function getSourceContext(string $name): Source
    {
        $source = $this->files->getSourceContext($name);
        // Only the theme's own files: a link in it may lead to the database or mili/config.php.
        $root = realpath($this->files->getPaths()[0]);
        $real = realpath($source->getPath());
        if ($root === false || $real === false || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
            throw new LoaderError("{$name}：不在网站模板的文件夹里（可能是一个链接），不读取");
        }
        try {
            $code = (string) preg_replace(THEME_ASSETS, $this->assets, $source->getCode());
            return new Source(cms_tags($code, $this->fields), $source->getName(), $source->getPath());
        } catch (SyntaxError $e) {
            $e->setSourceContext($source);
            throw $e;
        }
    }

    public function getCacheKey(string $name): string
    {
        return $this->files->getCacheKey($name) . '|' . implode(',', $this->fields); // the same file is other Twig with other fields
    }

    public function isFresh(string $name, int $time): bool
    {
        return $this->files->isFresh($name, $time);
    }

    public function exists(string $name): bool
    {
        return $this->files->exists($name);
    }
}
