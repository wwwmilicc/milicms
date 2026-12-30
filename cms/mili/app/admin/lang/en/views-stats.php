<?php
// English for the page 配置 › 统计 (stats.twig) and the visitor totals of 仪表盘 (home.twig, macros.twig), in the same
// form as views.php: looked up whole only, never used as pieces of a message from the PHP code.
return [
    // The totals (macros.twig) and 仪表盘 (home.twig).
    '统计' => 'Statistics',
    '访客统计' => 'Visitor statistics',
    '今日访客' => 'Visitors today',
    '昨日访客' => 'Visitors yesterday',
    '本月访客' => 'Visitors this month',
    '全部访客' => 'All visitors',
    '次浏览' => 'page views',
    '访客统计已经关闭。' => 'Visitor statistics are turned off.',
    '打开访客统计' => 'Turn visitor statistics on',
    '请管理员在 配置 › 统计 打开。' => 'An administrator can turn them on under Settings › Statistics.',
    '今天的访客' => "Today's visitors",
    '直接访问' => 'Direct',
    '今天还没有访客。' => 'No visitors today yet.',
    '全部访客统计' => 'All visitor statistics',
    '最近 30 天的来源' => 'Sources, last 30 days',
    '位访客' => 'visitors',
    '还没有从别的网站来的访客。' => 'No visitors from other sites yet.',

    // 配置 › 统计 (stats.twig).
    '一个 IP 一天算一个访客。每次访问的记录保留' => 'One IP on one day is one visitor. Each visit is kept for',
    '天，每天的总数一直保留。' => 'days, the totals of each day for good.',
    '统计设置' => 'Statistics settings',
    '统计访客' => 'Count visitors',
    '统计地址' => 'Statistics address',
    '空着时，网页向网站自己的 /visit.php 报告访问。域名绑定在 html 上时，填绑定到 mili/public 的子域名加 /visit.php。模板里要有 {visit:code}。' => 'Left empty, pages report visits to the site\'s own /visit.php. Where the domain is bound to html, fill in the subdomain bound to mili/public with /visit.php. The template needs {visit:code}.',
    '最近 30 天' => 'Last 30 days',
    '浏览量' => 'Page views',
    '访客' => 'Visitors',
    '访客从哪里来' => 'Where visitors came from',
    '来源网站' => 'Site',
    '最近 30 天没有从别的网站来的访客：都是直接打开的，或者来自收藏夹。' => 'No visitors came from other sites in the last 30 days: they typed the address or used a bookmark.',
    '打开最多的页面' => 'Most opened pages',
    '最近 30 天还没有访问。' => 'No visits in the last 30 days.',
    '最后访问' => 'Last visit',
    '来源' => 'Source',
    '最后打开的页面' => 'Last page',
    '还没有访客。' => 'No visitors yet.',
    '先勾选下面的「统计访客」，保存。' => 'Tick “Count visitors” below and save first.',
];
