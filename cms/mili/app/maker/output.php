<?php
// 自动生成模板 (doc/CMS建设方案.md §23): writing the theme. The folder MK_OUT gets the theme (a folder named like the
// site, ready to be copied into template/), 栏目导入.csv (the columns, for 栏目 › 导入 of a site that keeps its own
// theme; the models they need come from the theme's starter once the theme is in template/) and 转换报告.txt. The files the pages use (styles, scripts, pictures, fonts, and the files their styles use)
// go into the theme's assets/ in the folders they were in, so the styles' own relative addresses still work. Then a
// scratch site is made from the theme's starter and built with it, as the admin would: the build checks every link,
// and each page it makes is compared with the page it was made from.
declare(strict_types=1);

// What a run leaves in MK_OUT besides the theme: a run again replaces only what an earlier run made.
const MK_MARK = '.mili-maker.json';
const MK_IMPORT = '栏目导入.csv';
const MK_REPORT = '转换报告.txt';
// Files the CMS does not publish (SVG may hold scripts) that the pages and styles take as data: addresses, up to this size.
const MK_DATA_TYPES = ['svg' => 'image/svg+xml', 'bmp' => 'image/bmp', 'avif' => 'image/avif', 'cur' => 'image/x-icon'];
const MK_INLINE_MAX = 100 * 1024;
// Languages a site's pages may be in: name, short name, hreflang, html lang, og:locale.
const MK_LANGS = [
    'zh' => ['中文', '中文', 'zh-Hans', 'zh-CN', 'zh_CN'], 'en' => ['English', 'EN', 'en', 'en', 'en_US'], 'fr' => ['Français', 'FR', 'fr', 'fr', 'fr_FR'],
    'es' => ['Español', 'ES', 'es', 'es', 'es_ES'], 'de' => ['Deutsch', 'DE', 'de', 'de', 'de_DE'], 'ja' => ['日本語', '日本語', 'ja', 'ja', 'ja_JP'],
    'ko' => ['한국어', '한국어', 'ko', 'ko', 'ko_KR'], 'ru' => ['Русский', 'RU', 'ru', 'ru', 'ru_RU'], 'pt' => ['Português', 'PT', 'pt', 'pt', 'pt_BR'],
    'it' => ['Italiano', 'IT', 'it', 'it', 'it_IT'], 'ar' => ['العربية', 'AR', 'ar', 'ar', 'ar_SA'], 'vi' => ['Tiếng Việt', 'VI', 'vi', 'vi', 'vi_VN'],
];

trait MkOutput
{
    /** rel (under root) of every file the theme takes along => true */
    public array $assets = [];
    /** rel of files the pages name that are not there => true */
    public array $missing = [];
    /** rel of files the CMS does not publish: written into the pages as data: addresses, or left as they were */
    public array $inlined = [];
    public array $unpublished = [];
    public string $themeName = '';
    public string $themeDir = '';
    /** what the trial build said: ok, error, warnings, likeness (rel => [route, percent]) */
    public array $trial = [];

    // ---- the files ---------------------------------------------------------------------------------------------

    /** The file the address $url of page $p names (under root), recorded to go along with the theme; null when none. */
    public function assetOf(MkPage $p, string $url, ?MkNode $n = null): ?string
    {
        $l = $this->resolve($p->rel, $url);
        if ($l['t'] !== 'file') {
            if ($l['t'] === 'missing' && $url !== '') $this->missing[$l['rel']] = true;
            return null;
        }
        $this->assets[$l['rel']] = true;
        return $l['rel'];
    }

    /**
     * The address of a file of the theme on the site: /assets/ and its path, each part escaped. A kind of file the CMS
     * does not publish becomes a data: address when it is small; else null, and the page keeps its own address.
     */
    public function assetUrl(?string $rel): ?string
    {
        if ($rel === null || $rel === '') return null;
        if (publishable('assets/' . $this->themeRel($rel))) return '/assets/' . $this->themeUrl($rel);
        $file = "{$this->root}/$rel";
        $type = MK_DATA_TYPES[strtolower(pathinfo($rel, PATHINFO_EXTENSION))] ?? null;
        if ($type === null || !is_file($file) || filesize($file) > MK_INLINE_MAX) {
            $this->unpublished[$rel] = true;
            return null;
        }
        $this->inlined[$rel] = true;
        return "data:$type;base64," . base64_encode((string) file_get_contents($file));
    }

    /** The address of the file $rel of the site from the theme's assets/, each part escaped. */
    private function themeUrl(string $rel): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $this->themeRel($rel))));
    }

    /** Where the file $rel of the site is in the theme's assets/. */
    public function themeRel(string $rel): string
    {
        return $this->assetsPrefix !== '' && str_starts_with($rel, $this->assetsPrefix) ? substr($rel, strlen($this->assetsPrefix)) : $rel;
    }

    /**
     * Copies the files the theme takes along into its assets/: styles with the files they use (url(), @import), which
     * keep their relative addresses; an address from the root of the old site (/images/x.png) becomes a relative one.
     */
    private function copyAssets(string $dir): void
    {
        $done = [];
        for ($todo = array_keys($this->assets); $todo; ) {
            $rel = (string) array_shift($todo);
            if (isset($done[$rel])) continue;
            $done[$rel] = true;
            $from = "{$this->root}/$rel";
            $to = "$dir/assets/" . $this->themeRel($rel);
            if (!is_file($from) || !publishable("assets/" . $this->themeRel($rel))) continue;
            if (!is_dir(dirname($to))) mkdir(dirname($to), 0777, true);
            if (!preg_match('/\.css$/i', $rel)) {
                copy($from, $to);
                continue;
            }
            $css = (string) file_get_contents($from);
            // The SVG font of an @font-face only old iPhones read: the others do without it.
            $svgFont = 'url\(\s*["\']?[^"\')]+\.svg(?:[?#][^"\')]*)?["\']?\s*\)\s*format\(\s*["\']?svg["\']?\s*\)';
            $css = preg_replace(["/,\s*$svgFont/i", "/$svgFont\s*,\s*/i"], '', $css) ?? $css;
            $css = preg_replace_callback('/(@import\s+)(["\'])([^"\']+)\2|url\(\s*(["\']?)([^"\')]+?)\4\s*\)/i', function ($m) use ($rel, &$todo) {
                $import = ($m[1] ?? '') !== '';
                $url = trim($import ? $m[3] : $m[5]);
                if ($url === '' || preg_match('/^(data:|#|about:)/i', $url)) return $m[0];
                $l = $this->resolve($rel, $url);
                if ($l['t'] !== 'file') {
                    if ($l['t'] === 'missing') $this->missing[$l['rel']] = true;
                    return $m[0];
                }
                $this->assets[$l['rel']] = true;
                $todo[] = $l['rel'];
                // A relative address that stays inside the site works from assets/ as it is.
                $abs = preg_match('#^(/|[a-z][a-z0-9+.-]*:|//)#i', $url) || $this->climbs($rel, $url)
                    || ($this->themeRel($rel) === $rel) !== ($this->themeRel($l['rel']) === $l['rel']); // one of them left assets/
                $pub = publishable('assets/' . $this->themeRel($l['rel']));
                if (!$abs && $pub) return $m[0];
                $new = $pub ? relative_url($this->themeUrl($rel), $this->themeUrl($l['rel'])) : $this->assetUrl($l['rel']);
                if ($new === null) return $m[0];
                if ($pub && preg_match('/[?#].*$/', $url, $q)) $new .= $q[0];
                return $import ? $m[1] . $m[2] . $new . $m[2] : 'url(' . $m[4] . $new . $m[4] . ')';
            }, $css) ?? $css;
            file_put_contents($to, $css);
        }
        // The icon every theme has.
        $ico = "$dir/assets/img/favicon.ico";
        if (!is_file($ico)) {
            if (!is_dir(dirname($ico))) mkdir(dirname($ico), 0777, true);
            $own = isset($this->files['favicon.ico']) ? "{$this->root}/{$this->files['favicon.ico']}" : '';
            $own !== '' && is_file($own) ? copy($own, $ico) : file_put_contents($ico, mk_blank_ico());
        }
    }

    /** Whether the relative address $url of the file $from goes above the folder of the site. */
    private function climbs(string $from, string $url): bool
    {
        $depth = substr_count($from, '/');
        foreach (explode('/', explode('?', $url)[0]) as $seg) {
            if ($seg === '..') $depth--;
            elseif ($seg !== '' && $seg !== '.') $depth++;
            if ($depth < 0) return true;
        }
        return false;
    }

    // ---- the theme -----------------------------------------------------------------------------------------------

    /** Writes the theme, the import file and the report; builds a scratch site with the theme. Returns the summary. */
    private function write(): array
    {
        $this->themeName = $this->pickName();
        $this->clearOut();
        $this->themeDir = "{$this->outDir}/{$this->themeName}";
        $dir = $this->themeDir;
        foreach (['pages', 'partials', 'lang', 'assets/img'] as $d) if (!is_dir("$dir/$d")) mkdir("$dir/$d", 0777, true);
        $starter = $this->starter();
        $fields = array_values(array_unique(array_merge(...array_map(fn ($m) => array_column($m['fields'] ?? [], 'key'), array_values($starter['models'] ?? [])))));
        $write = function (string $file, string $text) use ($fields): void {
            $text = $this->tidy($text);
            try {
                $text = short_tags($text, $fields);
            } catch (Twig\Error\SyntaxError) {} // the trial build below says what is wrong
            file_put_contents($file, $text);
        };
        foreach ($this->templates as $name => $text) $write("$dir/pages/$name.twig", $text);
        foreach ($this->partials as $name => $text) $write("$dir/partials/$name.twig", $text);
        $this->copyAssets($dir);
        $info = ['name' => mb_substr($this->site['company.name'] ?? $this->siteName(), 0, 34) . ' 模板', 'version' => '1.0',
            'description' => '由 MILICMS调试器「生成模板」从 ' . count($this->pages) . ' 个静态网页自动生成（' . date('Y-m-d') . '）。starter 里是原网页的栏目、内容和图片。', 'pages' => $this->pageNames(), 'starter' => $starter];
        file_put_contents("$dir/theme.json", mk_json($info));
        file_put_contents("$dir/lang/{$this->lang}.json", mk_json((object) $this->labels));
        file_put_contents("{$this->outDir}/" . MK_IMPORT, columns_csv($starter['languages'], $starter['columns'])); // as 栏目 › 导出 writes it
        file_put_contents("{$this->outDir}/" . MK_MARK, mk_json(['theme' => $this->themeName, 'made' => date('Y-m-d H:i:s')]));
        $this->say('写出模板：' . $dir);
        $this->trial = $this->tryBuild($starter);
        $report = $this->report();
        file_put_contents("{$this->outDir}/" . MK_REPORT, $report);
        $likes = array_column($this->trial['likeness'] ?? [], 1);
        return ['dir' => $this->outDir, 'theme' => $this->themeName, 'themeDir' => $dir, 'templates' => array_keys($this->templates),
            'columns' => count($this->columns), 'entries' => count($this->entries), 'ok' => $this->trial['ok'] ?? false, 'error' => $this->trial['error'] ?? '',
            'likeness' => $likes ? (int) round(array_sum($likes) / count($likes)) : 0, 'report' => "{$this->outDir}/" . MK_REPORT];
    }

    /** The theme's folder name: from the site's host name, else the folder of the pages, else "site". */
    private function pickName(): string
    {
        $tries = [];
        foreach ($this->hosts as $h) $tries[] = preg_replace('/^(www|m|wap)\./', '', explode(':', $h)[0]);
        $tries[] = basename($this->root);
        foreach ($tries as $t) {
            $t = strtolower(preg_replace('/\.(com|cn|net|org|com\.cn|cc|top|vip|info|biz|co|io|hk|tw)(\.[a-z]{2})?$/', '', (string) $t));
            $t = trim(preg_replace('/[^a-z0-9_-]+/', '-', $t) ?? '', '-');
            if (preg_match('/^[a-z0-9][a-z0-9_-]{1,40}$/', $t) && !in_array($t, ['mili', 'cms', 'html', 'admin', 'okmi', 'template'], true)) return $t;
        }
        return 'site';
    }

    /** Empties the output folder of what an earlier run made; refuses a folder that holds other files. */
    private function clearOut(): void
    {
        $out = $this->outDir;
        if (!is_dir($out)) {
            mkdir($out, 0777, true);
            return;
        }
        $mark = json_decode((string) @file_get_contents("$out/" . MK_MARK), true);
        $ours = [MK_MARK, MK_IMPORT, '栏目导入.json', MK_REPORT]; // 栏目导入.json: what a run before v2.7 made
        if (is_array($mark) && is_string($mark['theme'] ?? null) && preg_match('/^[a-z0-9_-]+$/', $mark['theme'])) $ours[] = $mark['theme'];
        $others = array_diff(array_map('basename', scandir($out) ?: []), ['.', '..'], $ours);
        if ($others) throw new UserError("输出文件夹 $out 里有别的文件（" . implode('、', array_slice($others, 0, 5)) . '），请先移走或换一个文件夹');
        foreach ($ours as $f) {
            if (is_dir("$out/$f")) remove_tree("$out/$f");
            elseif (is_file("$out/$f")) unlink("$out/$f");
        }
    }

    /** A template's text without the spaces at the ends of lines that a cut left, with one line break at the end. */
    private function tidy(string $text): string
    {
        return rtrim(preg_replace('/[ \t]+(\r?\n)/', '$1', $text) ?? $text) . "\n";
    }

    // ---- the starter -----------------------------------------------------------------------------------------------

    private function siteName(): string
    {
        $s = $this->site['siteName'] ?? '';
        if ($s === '') $s = $this->site['company.name'] ?? '';
        if ($s === '' || mb_strlen($s) > 20) $s = mb_substr(preg_replace('/(股份有限公司|有限责任公司|有限公司|集团|公司)$/u', '', $s ?: $this->themeName) ?? '', 0, 20);
        return $s !== '' ? $s : $this->themeName;
    }

    /** What theme.json's starter holds: the language, the site's details, the models, the columns, the entries. */
    private function starter(): array
    {
        $l = $this->lang;
        $zh = $l === 'zh';
        [$name, $short, $hreflang, $html, $og] = MK_LANGS[$l] ?? [$l, strtoupper($l), $l, $l, $l . '_' . strtoupper($l)];
        $own = strtolower((string) ($this->pages[$this->home]->doc->root->first('html')?->attr('lang') ?? ''));
        if (preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})*$/i', $own) && str_starts_with(strtolower($own), $l)) $html = $own;
        $home = $this->pages[$this->home];
        $keywords = '';
        foreach ($home->doc->root->all('meta') as $m) if (strtolower($m->attr('name') ?? '') === 'keywords') $keywords = mk_clean($m->attr('content') ?? '');
        $s = $this->site;
        $phone = $s['company.mobile'] ?? $s['company.phone'] ?? '';
        $settings = [
            'siteName' => $this->siteName(),
            'siteUrl' => $this->hosts ? 'http://' . $this->hosts[0] : 'http://www.example.com',
            'email' => $s['email'] ?? 'info@example.com',
            'whatsapp' => preg_match('/^\+?[\d\s()-]{4,30}$/', $phone) ? $phone : '+10000000000',
            'formsubmitId' => $s['email'] ?? 'info@example.com',
            "title.$l" => mb_substr($home->title !== '' ? $home->title : $this->siteName(), 0, 200),
            "description.$l" => mb_substr($home->description !== '' ? $home->description : ($home->title ?: $this->siteName()), 0, 300),
            "tagline.$l" => $home->title !== '' ? mb_substr($home->title, 0, 100) : $this->siteName(),
            "copyright.$l" => $zh ? '版权所有' : 'All rights reserved.',
            "company.name.$l" => $s['company.name'] ?? $this->siteName(),
            "company.address.$l" => $s['company.address'] ?? ($zh ? '地址' : 'Address'),
        ];
        if ($keywords !== '') $settings["keywords.$l"] = mb_substr($keywords, 0, 200);
        foreach (['company.phone', 'company.mobile', 'company.fax', 'company.qq', 'company.person', 'company.postcode', 'icp'] as $k) if (($s[$k] ?? '') !== '') $settings[$k] = $s[$k];

        // The fields of the "label：value" lines of products, each with a key of its own.
        $specFields = [];
        foreach ($this->entries as $k => $e) {
            $model = $this->columns[$e['column']]['model'];
            foreach (array_keys($e['specs']) as $label) {
                if (isset($this->specs[$model][$label])) continue;
                $key = MK_SPEC_KEYS[$label] ?? (preg_match('/^[a-z][a-z0-9 _-]*$/i', $label) ? trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($label)), '_') : '');
                if ($key === '' || in_array($key, ['title', 'intro', 'details', 'photos', 'summary', 'body', 'content', ...FIELD_KEY_TAKEN], true) || in_array($key, $this->specs[$model] ?? [], true)) $key = 'spec_' . (count($this->specs[$model] ?? []) + 1);
                $this->specs[$model][$label] = $key;
                $specFields[$model][] = ['key' => $key, 'name' => mb_substr($label, 0, 20), 'type' => 'text', 'grp' => 'specs', 'label' => [$l => $label]];
            }
        }
        // Who wrote the entries, when their pages say it.
        $authored = [];
        foreach ($this->entries as $e) {
            $model = $this->columns[$e['column']]['model'];
            if (($e['author'] ?? '') === '' || $model === 'page' || isset($authored[$model])) continue;
            $authored[$model] = true;
            $specFields[$model][] = ['key' => 'author', 'name' => '作者', 'type' => 'text', 'label' => [$l => $zh ? '作者' : 'Author']];
        }
        $models = [
            ['key' => 'product', 'list_template' => $this->modelTemplate('product', 0), 'item_template' => $this->modelTemplate('product', 1), 'fields' => $specFields['product'] ?? []],
        ];
        foreach (['news' => $zh ? '新闻' : 'News', 'case' => $zh ? '案例' : 'Cases'] as $key => $modelName) {
            if (!$this->usesModel($key)) continue;
            $models[] = ['key' => $key, 'name' => $modelName, 'kind' => 'list', 'list_template' => $this->modelTemplate($key, 0), 'item_template' => $this->modelTemplate($key, 1),
                'fields' => [['key' => 'summary', 'name' => '摘要', 'type' => 'textarea'], ['key' => 'body', 'name' => '正文', 'type' => 'richtext'],
                    ['key' => 'photos', 'name' => '图片', 'type' => 'images'], ...($specFields[$key] ?? [])]];
        }
        $models[] = ['key' => 'page', 'list_template' => 'page', 'fields' => [['key' => 'photos', 'name' => '图片', 'type' => 'images']]];

        $tree = function (?string $parent) use (&$tree, $l): array {
            $out = [];
            foreach ($this->columns as $slug => $c) {
                if ($c['parent'] !== $parent) continue;
                [$list, $item] = $this->colTemplates[$slug] ?? [null, null];
                $col = ['slug' => $slug, 'model' => $c['model'], 'name' => [$l => $c['name']]];
                if ($c['intro'] !== '') $col['intro'] = [$l => mb_substr($c['intro'], 0, 500)];
                if (!$c['in_nav']) $col['in_nav'] = false;
                if ($list !== null) $col['list_template'] = $list;
                if ($item !== null && $c['kind'] === 'list') $col['item_template'] = $item;
                if (($c['cover'] ?? null) !== null && $this->pictureOk($c['cover'])) $col['cover'] = 'assets/' . $this->themeRel($c['cover']);
                $kids = $tree($slug);
                if ($kids) $col['children'] = $kids;
                $out[] = $col;
            }
            return $out;
        };
        $entries = [];
        foreach ($this->entries as $e) {
            $c = $this->columns[$e['column']];
            $model = $c['model'];
            $values = ['title' => [$l => mb_substr($e['title'], 0, 200)]];
            $text = $model === 'product' ? ['intro', 'details'] : ($model === 'page' ? [null, 'content'] : ['summary', 'body']);
            if ($text[0] !== null && $e['summary'] !== '') $values[$text[0]] = [$l => $e['summary']];
            if ($e['body'] !== '') $values[$text[1]] = [$l => $e['body']];
            foreach ($e['specs'] as $label => $v) if (isset($this->specs[$model][$label]) && $v !== '') $values[$this->specs[$model][$label]] = [$l => mb_substr($v, 0, 200)];
            if (($e['author'] ?? '') !== '') $values['author'] = [$l => mb_substr($e['author'], 0, 200)];
            $pics = array_values(array_map(fn ($r) => 'assets/' . $this->themeRel($r), array_filter($e['images'], fn ($r) => $this->pictureOk($r))));
            if ($pics) $values['photos'] = array_slice($pics, 0, 30);
            if (!empty($e['single'])) {
                unset($values['title']); // the page has the column's name as its title
                if (count($values)) $entries[] = ['column' => $e['column'], 'values' => $values];
                continue;
            }
            $entry = ['column' => $e['column'], 'slug' => $e['slug']];
            if ($e['date'] !== '') $entry['date'] = $e['date'];
            $entries[] = $entry + ['values' => $values];
        }
        $languages = [['code' => $l, 'name' => $name, 'short' => $short, 'hreflang' => $hreflang, 'html_lang' => $html, 'og_locale' => $og, 'default' => true]];
        $columns = $tree(null);
        // The column products every site has needs a name in the language (takeProducts()).
        if (!isset($this->columns['products'])) $columns[] = ['slug' => 'products', 'model' => 'product', 'name' => [$l => $zh ? '产品中心' : 'Products'], 'in_nav' => false];
        $out = ['languages' => $languages, 'settings' => $settings, 'models' => $models, 'columns' => $columns, 'entries' => $entries];
        // The slideshows (slidePass): a page of the site links to where the CMS puts it.
        $routes = $this->routes();
        foreach ($this->slides as $grp => $slides) {
            foreach ($slides as [$image, $link, $title, $subtitle]) {
                $one = ['image' => 'assets/' . $this->themeRel($image)];
                $to = match ($link[0] ?? '') {
                    'page' => isset($routes[$link[1]]) ? '/' . $routes[$link[1]] : '',
                    'url' => $link[1],
                    default => '',
                };
                if ($to !== '') $one['link'] = $to;
                if ($title !== '') $one['title'] = [$l => mb_substr($title, 0, 200)];
                if ($subtitle !== '') $one['subtitle'] = [$l => mb_substr($subtitle, 0, 200)];
                $out['slides'][$grp][] = $one;
            }
        }
        return $out;
    }

    /** Whether a file of the site can be a photo of the CMS: a JPG, PNG or WebP that is there. */
    private function pictureOk(string $rel): bool
    {
        return preg_match('/\.(jpe?g|png|webp)$/i', $rel) && is_file("{$this->root}/$rel") && filesize("{$this->root}/$rel") <= 20 * 1024 * 1024;
    }

    private function usesModel(string $model): bool
    {
        foreach ($this->columns as $c) if ($c['model'] === $model) return true;
        return false;
    }

    /** What the admin calls the page templates (theme.json 'pages'): after the section whose pages they were made from. */
    private function pageNames(): object
    {
        $out = [];
        foreach (['list' => ['list', '列表页'], 'item' => ['item', '内容页'], 'single' => ['page', '单页']] as $kind => [$generic, $what]) {
            $models = array_column(MK_MODEL_TEMPLATES, $kind === 'item' ? 1 : 0);
            foreach (array_keys($this->templates) as $file) {
                if ($file !== $generic && !str_starts_with($file, "$generic-") && ($kind === 'single' || !in_array($file, $models, true))) continue;
                $used = [];
                foreach ($this->columns as $slug => $c) if (($this->colTemplates[$slug][$kind === 'item' ? 1 : 0] ?? null) === $file) $used[] = $c['name'];
                $out[$kind][$file] = ($file === $generic ? "通用$what" : $what) . ($used ? '：' . mb_substr(implode('、', array_slice($used, 0, 3)), 0, 40) . (count($used) > 3 ? '等' : '') : '');
            }
        }
        return (object) $out;
    }

    /** The template a model chooses: the one most of its columns use ($k 0: of the column's page, 1: of its entries). */
    private function modelTemplate(string $model, int $k): string
    {
        $n = [];
        foreach ($this->columns as $slug => $c) if ($c['model'] === $model && ($t = $this->colTemplates[$slug][$k] ?? null) !== null) $n[$t] = ($n[$t] ?? 0) + 1;
        arsort($n);
        return $n ? (string) array_key_first($n) : ($k === 0 ? 'list' : 'item');
    }


    // ---- the trial ----------------------------------------------------------------------------------------------------

    /**
     * A scratch site made from the starter and built with the theme, as the admin would; then each page it made is
     * compared with the page of the old site it stands for. Nothing outside a temporary folder is touched.
     */
    private function tryBuild(array $starter): array
    {
        if (!function_exists('build_site')) return ['ok' => false, 'error' => '没有试生成（缺少 CMS 程序）', 'likeness' => []];
        $tmp = sys_get_temp_dir() . '/mili-maker-' . bin2hex(random_bytes(4));
        $p = ['template' => $this->outDir] + site_paths($tmp);
        $db = null;
        try {
            mkdir(dirname($p['db']), 0777, true);
            $db = db_open($p['db']);
            $db->beginTransaction();
            starter_import($db, $starter, date('Y-m-d H:i:s'), $this->themeDir, $p['media']);
            // A new site's name is MILICMS (migration 008), which a starter does not change.
            $db->prepare("UPDATE settings SET value = ? WHERE key = 'siteName'")->execute([$starter['settings']['siteName']]);
            $db->commit();
            $r = build_site($db, ['theme' => $this->themeName, 'backups' => ''] + $p);
            $likeness = [];
            foreach ($this->routes() as $rel => $route) {
                $file = $p['out'] . '/' . ($route === '' ? '' : $route) . 'index.html';
                if (!is_file($file)) continue;
                $likeness[$rel] = [$route, $this->likeness($this->pages[$rel], (string) file_get_contents($file))];
            }
            $this->say('试生成通过：' . count($r['pages']) . ' 个网页');
            $out = ['ok' => true, 'error' => '', 'warnings' => $r['warnings'], 'pages' => count($r['pages']), 'likeness' => $likeness];
        } catch (Throwable $e) {
            if ($db?->inTransaction()) $db->rollBack();
            $this->say('试生成没有通过：' . $e->getMessage());
            $out = ['ok' => false, 'error' => $e->getMessage(), 'likeness' => []];
        }
        // Windows does not delete a database that is open: the error's trace holds it too.
        unset($e, $r);
        $db = null;
        gc_collect_cycles();
        remove_tree($tmp);
        return $out;
    }

    /** The pages of the old site that the new one has, with their address there (route, '' for the home page). */
    private function routes(): array
    {
        $out = [$this->home => ''];
        foreach ($this->columns as $slug => $c) if ($c['page'] !== null && !isset($out[$c['page']])) $out[$c['page']] = ltrim($this->columnRoute($slug), '/');
        foreach ($this->entries as $e) {
            if (!empty($e['single']) || ($e['target'] ?? null) === null || isset($out[$e['target']])) continue;
            $out[$e['target']] = ltrim($this->columnRoute($e['column']), '/') . $e['slug'] . '/';
        }
        return $out;
    }

    /**
     * How alike a page made by the CMS is to the page it was made from, in percent: what both show (the texts and the
     * pictures) and how both are built (the tags with their classes); the menu items marked, dates and such count little.
     */
    private function likeness(MkPage $old, string $new): int
    {
        $doc = MkDoc::parse($new);
        $text = fn (MkDoc $d) => array_count_values(array_map(fn ($t) => mk_clean($t->raw), array_filter(iterator_to_array($d->body()->walk(), false),
            fn ($t) => $t->tag === '#text' && mk_clean($t->raw) !== '' && $t->parent && !isset(MK_RAW[$t->parent->tag]))));
        $shape = fn (MkDoc $d) => array_count_values(array_map(fn ($n) => $n->shapeName() . '<' . ($n->parent?->shapeName() ?? ''), $d->body()->find(fn ($n) => !in_array($n->tag, ['script', 'noscript'], true))));
        return (int) round(50 * mk_alike($text($old->doc), $text($doc)) + 50 * mk_alike($shape($old->doc), $shape($doc)));
    }

    // ---- the report ----------------------------------------------------------------------------------------------------

    private function report(): string
    {
        $r = [];
        $r[] = 'CMS 自动生成模板 · 转换报告';
        $r[] = '生成时间：' . date('Y-m-d H:i:s');
        $r[] = '网页文件夹：' . $this->root;
        $r[] = '读取网页：' . count($this->pages) . ' 个；首页 ' . $this->home;
        $r[] = '模板：' . MK_OUT . '/' . $this->themeName . '/（页面模板 ' . count($this->templates) . ' 个，公共部分 ' . count($this->partials) . ' 个）';
        $r[] = '';
        $r[] = '【栏目】（' . count($this->columns) . ' 个，' . MK_IMPORT . ' 是它们的导入文件）';
        $line = function (?string $parent, int $depth) use (&$line, &$r) {
            foreach ($this->columns as $slug => $c) {
                if ($c['parent'] !== $parent) continue;
                [$list, $item] = $this->colTemplates[$slug] ?? [null, null];
                $kind = $c['kind'] === 'list' ? '列表' : '单页';
                $n = count(array_filter($this->entries, fn ($e) => $e['column'] === $slug && empty($e['single'])));
                $r[] = str_repeat('  ', $depth + 1) . "{$c['name']}  /" . ltrim($this->columnRoute($slug), '/') . "  $kind" . ($c['kind'] === 'list' ? "，内容 $n 条" : '')
                    . "  模板 $list" . ($item ? " / $item" : '') . ($c['in_nav'] ? '' : '  （不显示在导航）') . ($c['page'] ? "  ← {$c['page']}" : '');
                $line($slug, $depth + 1);
            }
        };
        $line(null, 0);
        $r[] = '';
        $r[] = '【模板】';
        // The tags as the templates have them: {slide gid=home} is {slide home} there (short_tags()).
        $short = fn (string $done) => preg_replace_callback('/\{(?:[^{}]|\{[^{}]*\})*\}/', fn ($m) => short_tag($m[0], null), $done);
        foreach ($this->pages as $rel => $p) {
            if ($p->template === '') continue;
            $done = array_map($short, array_unique($this->done[$rel] ?? []));
            $r[] = "  {$p->template} ← {$rel}：" . ($done ? implode('；', $done) : '没有可以换成标签的部分');
        }
        $names = array_keys($this->templates);
        $r[] = '  文件：' . implode('、', array_map(fn ($n) => "pages/$n.twig", $names)) . ($this->partials ? '、' . implode('、', array_map(fn ($n) => "partials/$n.twig", array_keys($this->partials))) : '');
        if ($this->site) {
            $r[] = '';
            $r[] = '【识别出的网站信息】（模板里换成了 {site:…}，在后台「网站 › 站点」里改）';
            foreach ($this->site as $k => $v) $r[] = "  {$k}：$v";
        }
        $r[] = '';
        $r[] = '【试生成】';
        if ($this->trial['ok'] ?? false) {
            $r[] = '  通过：用模板自带的初始内容新建网站，生成了 ' . $this->trial['pages'] . ' 个网页，链接检查全部通过。';
            foreach ($this->trial['warnings'] as $w) $r[] = "  提示：$w";
            $likes = $this->trial['likeness'];
            if ($likes) {
                $r[] = '  和原网页的相似度（文字、图片和结构）：平均 ' . (int) round(array_sum(array_column($likes, 1)) / count($likes)) . '%';
                foreach ($likes as $rel => [$route, $pct]) $r[] = "    $pct%  $rel → /$route";
            }
        } else {
            $r[] = '  没有通过：' . ($this->trial['error'] ?? '');
        }
        $notes = $this->notes;
        $files = fn (array $list) => implode('、', array_slice(array_keys($list), 0, 10)) . (count($list) > 10 ? ' 等 ' . count($list) . ' 个' : '');
        if ($this->missing) $notes[] = ['warn', '网页里引用的这些文件不存在，模板里保持原样：' . $files($this->missing)];
        if ($this->inlined) $notes[] = ['note', '这些文件网站不单独发布（SVG 里可以藏脚本），已经直接写进了模板和样式（data: 地址）：' . $files($this->inlined)];
        if ($this->unpublished) $notes[] = ['warn', '这些文件网站不能发布（类型不支持或太大），模板里保留了原来的地址，需要另外处理：' . $files($this->unpublished)];
        $forms = [];
        foreach ($this->pages as $rel => $p) {
            foreach ($p->doc->body()->all('form') as $f) {
                $fields = $f->find(fn (MkNode $n) => in_array($n->tag, ['textarea', 'select'], true) || $n->tag === 'input' && !in_array(strtolower($n->attr('type') ?? 'text'), ['hidden', 'submit', 'button', 'image', 'reset', 'search'], true));
                if (count($fields) >= 2) $forms[$rel] = true;
            }
        }
        if ($forms) $notes[] = ['note', '这些网页里的表单保持原样（提交地址没有换）：' . $files($forms) . '。要在后台收留言：「扩展 › 自定义表单」新建表单，再照开发手册「自定义表单」改模板里的表单'];
        if (isset($this->site['siteName'])) $notes[] = ['note', "网页标题里的网站名称是「{$this->site['siteName']}」，模板用 {site:siteName}：导入后到后台「网站 › 站点」把网站名称改成它"];
        if ($notes) {
            $r[] = '';
            $r[] = '【需要注意】';
            foreach ($notes as [$kind, $text]) $r[] = '  ' . ($kind === 'warn' ? '⚠ ' : '· ') . $text;
        }
        $r[] = '';
        $r[] = '【怎么用】';
        $r[] = '  1. 把 ' . MK_OUT . '/' . $this->themeName . ' 整个文件夹复制到网站的 template/ 文件夹里（MILICMS调试器「装进网站」可以代劳）。';
        $r[] = '  2. 后台「网站 › 站点 › 模板」里找到它：勾上「同时导入它的初始内容」（原网页的栏目、内容和图片），再点「使用这个模板」。';
        $r[] = '  3. 只要栏目（网站已经有内容）：先做第 1 步，再到后台「网站 › 栏目」右上角「导入」，选 ' . MK_OUT . '/' . MK_IMPORT . '。网站没有的模型从这套模板里建。';
        $r[] = '  4. 模板是普通的文本文件，可以再改；标签的写法见后台「开发手册」。';
        return implode("\r\n", $r) . "\r\n";
    }
}

/** JSON as people read it: indented, Chinese as it is, slashes unescaped. */
function mk_json(mixed $v): string
{
    return json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
}

/** An icon of one see-through pixel, for a site without favicon.ico. */
function mk_blank_ico(): string
{
    $bmp = pack('VVVvvVVVVVV', 40, 1, 2, 1, 32, 0, 8, 0, 0, 0, 0) . "\0\0\0\0" . "\0\0\0\0";
    return pack('vvv', 0, 1, 1) . pack('CCCCvvVV', 1, 1, 0, 0, 1, 32, strlen($bmp), 22) . $bmp;
}
