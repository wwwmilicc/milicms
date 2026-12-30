<?php
// English for what mili/views says about 回收站, 修改历史, 自动保存, 预览 and 定时发布: the Chinese text, as
// mili/tools/i18n-missing.php lists it => English. See views.php.
return [
    // layout.twig, macros.twig
    '{time} 已自动保存，点「保存」才生效' => 'Kept at {time}; click Save to make it count',
    '没能自动保存，请尽快点「保存」' => 'Could not keep it: please click Save soon',
    '回收站' => 'Recycle bin',

    // columns.twig, entries.twig
    '和它的内容？它会进回收站，保留' => 'and its content? It goes to the recycle bin for',
    '？它会进回收站，保留' => '? It goes to the recycle bin for',
    '天。' => 'days.',
    '定时' => 'Scheduled',
    '删除勾选的内容？它们会进回收站，保留' => 'Delete what is ticked? It goes to the recycle bin for',

    // entry.twig
    '下面是' => 'Below is what was kept at',
    '自动保存的内容，检查以后点「保存」才生效。' => 'without being saved. Check it, then click Save to make it count.',
    '上次有内容没有点「保存」，已在' => 'Something you typed last time was not saved. It was kept at',
    '自动保存。' => '.',
    '恢复' => 'Bring back',
    '丢掉' => 'Drop',
    '丢掉自动保存的内容？' => 'Drop what was kept?',
    '定时发布' => 'Scheduled',
    '定时发布的时间（北京时间）' => 'Time of publishing (Beijing time)',
    '北京时间。到时间后有人打开网站或后台，就自动发布并生成网站，别的还没有生成的修改也一起更新。' => 'Beijing time. From then on, the next visit to the site or the admin publishes it and builds the site, with all other changes not built yet.',
    '修改历史（' => 'History (',
    '每次修改以前的内容自动留一份，保留最近' => 'Before each change, what was there is kept, the last',
    '份。点「查看」和现在的内容比较，再决定要不要还原。' => 'times. Click View to compare it with what is there now, then decide whether to put it back.',
    '做了什么' => 'What was done',
    '删除后，它在每种语言的页面会从网站上删除。内容和图片在回收站里保留' => 'Its page in every language leaves the site. Its texts and photos stay in the recycle bin for',
    '天，可以还原。' => 'days and can be put back.',
    '预览' => 'Preview',

    // entry-version.twig
    '以前的版本' => 'An earlier version',
    '还原成这一版' => 'Put this version back',
    '把内容换成这一版吗？现在的内容会留在修改历史里。' => 'Replace the content with this version? What is there now stays in the history.',
    '以前的样子，和现在比较。还原会换回文字、图片、SEO、日期和页面模板；网址名、栏目和状态保持现在的。' => ': what it was before, beside what it is now. Putting it back brings back the texts, photos, SEO, date and page template; the URL name, section and status stay as they are.',
    '项目' => 'Item',
    '这一版' => 'This version',
    '现在' => 'Now',
    '这一版和现在的内容一样。' => 'This version is the same as what is there now.',

    // trash.twig
    '清空回收站' => 'Empty the recycle bin',
    '彻底删除回收站里的全部内容？不能恢复。' => 'Delete everything in the recycle bin for good? This cannot be undone.',
    '删除的内容在这里保留' => 'What you delete stays here for',
    '天，到时间自动彻底删除。还原后文字、图片、SEO 和以前的版本都回来，状态和删除前一样。' => 'days, then it is deleted for good. Putting it back brings back its texts, photos, SEO and earlier versions, with the status it had.',
    '删除时间' => 'Deleted',
    '还能保留' => 'Time left',
    '天' => 'days',
    '彻底删除' => 'Delete for good',
    '？不能恢复。' => '? This cannot be undone.',
    '彻底删除勾选的内容？不能恢复。' => 'Delete what is ticked for good? This cannot be undone.',
    '回收站是空的。' => 'The recycle bin is empty.',
];
