<?php
// The content checks every build runs first.

test('check_site names every problem that would make a page wrong or half translated', function () {
    $site = load_site(open_root(project_copy('check')));
    same([], check_site($site));
    $find = fn ($slug) => array_search($slug, array_column($site['columns'], 'slug', 'id'), true);
    $cat = &$site['columns'][$find('smart-appliances')];
    $sub = $site['columns'][$find('fans')];
    $item = &$site['entries'][array_key_first($site['entries'])];
    $cat['slug'] = 'Smart Appliances';
    $site['columns'][$find('tableware')]['slug'] = $sub['slug'];
    $cat['name']['fr'] = ' ';
    $item['fields']['intro'] = ['en' => 'Only in English']; // may be left out, but not in some languages only
    $item['fields']['color'] = ['en' => 'Red', 'zh' => '红色', 'fr' => "\u{3000}"];
    $site['models']['product']['fields']['color']['label']['zh'] = '';
    unset($site['ui']['zh']['hero.lead']); // not a problem: the page shows its key (Pages::t())
    $site['ui']['fr']['cats.title'] = ''; // nor this: the page shows nothing there
    unset($site['settings']['title.zh']); // a text of 站点信息, in every language
    $site['settings']['company.address.fr'] = ' ';
    $site['settings']['siteUrl'] = 'www.maisom.com';
    $site['settings']['email'] = '';
    $site['settings']['social.x'] = 'http://x.com/maisom';
    $errs = check_site($site);
    $expected = [
        'zh：网站设置的首页标题没有填写',
        'fr：网站设置的地址没有填写',
        'zh：产品字段 color 的名称没有填写',
        '网址名 "Smart Appliances" 不合格：只能用小写字母、数字和 -',
        'fr：栏目 Smart Appliances 的名称没有填写',
        "zh：产品 {$item['slug']} 的简介没有填写",
        "fr：产品 {$item['slug']} 的简介没有填写",
        "fr：产品 {$item['slug']} 的颜色没有填写",
        "网址名 \"{$sub['slug']}\" 重复",
        '网站设置：正式网址要填网站的地址，例如 https://www.your-domain.com',
        '网站设置：联系邮箱 没有填写',
        '网站设置：社媒链接 x 要以 https:// 开头',
    ];
    sort($expected);
    sort($errs);
    same($expected, $errs);
});

test('check_settings checks an optional setting only when it is filled in', function () {
    $s = ['siteUrl' => 'http://www.maisom.com', 'email' => 'a@b.co', 'whatsapp' => '+86 138 0000 0000', 'formsubmitId' => 'a@b.co'];
    same([], check_settings($s + ['company.qq' => '', 'company.phone' => '', 'analytics.ga4' => '', 'analytics.baidu' => '', 'keywords.en' => '', 'icp' => '']));
    same([], check_settings($s + ['company.qq' => '12345', 'company.phone' => '(021) 6000-0000', 'analytics.ga4' => 'G-AB12CD34',
        'analytics.baidu' => str_repeat('a1', 16), 'keywords.zh' => str_repeat('字', 200), 'company.other.en' => str_repeat('o', 500)]));
    $errs = array_keys(check_settings([
        'email' => 'no-address', 'whatsapp' => 'call me', 'company.qq' => '0123', 'company.fax' => '1', 'analytics.ga4' => "G-1234');alert(1);//",
        'analytics.baidu' => 'ABC', 'keywords.fr' => str_repeat('k', 201), 'company.other.en' => str_repeat('o', 501), 'icp' => str_repeat('备', 51),
    ] + $s));
    sort($errs);
    same(['analytics.baidu', 'analytics.ga4', 'company.fax', 'company.other.en', 'company.qq', 'email', 'icp', 'keywords.fr', 'whatsapp'], $errs);
    // A social link without social. (a backup from elsewhere) is what {site:facebook} shows: the same rule.
    same(['facebook' => '社媒链接 facebook 要以 https:// 开头'], check_settings($s + ['facebook' => 'javascript:alert(1)']));
});

test('a site may leave out WhatsApp, FormSubmit, the tagline, the copyright and the company, but a text in every language or none', function () {
    same([], check_settings(['siteUrl' => 'http://www.mili.cc', 'email' => 'a@b.co', 'whatsapp' => '', 'formsubmitId' => '']));
    $site = load_site(open_root(project_copy('optional-texts')));
    $langs = array_column($site['languages'], 'code');
    foreach (OPTIONAL_TEXTS as $key) foreach ($langs as $l) unset($site['settings']["$key.$l"]);
    unset($site['settings']['whatsapp'], $site['settings']['formsubmitId']);
    same([], check_site($site));
    $site['settings']['tagline.zh'] = '只有中文';
    $expected = array_map(fn ($l) => "{$l}：网站设置的页脚标语没有填写", array_values(array_diff($langs, ['zh'])));
    same($expected, check_site($site));
});

test('check_site needs an enabled default language', function () {
    $site = load_site(open_root(project_copy('check-lang')));
    same(['语言：没有启用任何语言'], check_site(['languages' => []] + $site));
    $site['default_lang'] = '';
    same(['语言：默认语言没有启用'], check_site($site));
});
