<?php
// English for what mili/app says about 回收站, 修改历史, 自动保存, 预览 and 定时发布: the Chinese pieces, as
// mili/tools/i18n-missing.php lists them => English. See app.php.
return [
    // admin/columns.php, admin/entries.php
    '，在回收站里保留' => '. It stays in the recycle bin for',
    '天，可以还原。' => 'days and can be put back.',
    '条内容，在回收站里保留' => 'entries. They stay in the recycle bin for',

    // admin/entry.php
    '请选择发布的日期和时间。' => 'Choose the date and time of publishing.',
    '发布的时间已经过了，请选以后的时间，或者直接选「发布」。' => 'The time of publishing is past. Choose a later one, or choose Published.',
    '自动发布，那以前网站上不显示。' => 'it is published by itself; the site does not show it before.',
    '这一页现在还做不出来：' => 'This page cannot be made yet: ',
    '预览：只有你能看到，还没有保存' => 'Preview: only you see this, it is not saved',
    '换图片' => 'Replace photo',
    '删除图片' => 'Delete photo',
    '导入' => 'Import',

    // admin/history.php
    '回收站是空的。' => 'The recycle bin is empty.',
    '：回收站里的这一条已经损坏，还原不了。' => ': this one is damaged in the recycle bin and cannot be put back.',
    '：它的模型' => ': its model',
    '已经删除了，还原不了。' => 'has been deleted, so it cannot be put back.',
    '现在是单页，还原不了。' => 'is a single page now, so it cannot be put back.',
    '：还没有模型是「' => ': there is no section with the model “',
    '」的栏目。请先在「栏目」里新增一个，再还原。' => '” yet. Add one under Sections, then put it back.',
    '（网址名已经被用了，改成' => ' (its URL name is taken; it is now',
    '勾选的内容已经不在回收站里了。' => 'What you ticked is no longer in the recycle bin.',
    '从回收站还原：' => 'Put back from the recycle bin: ',
    '没有还原。' => 'Nothing was put back. ',
    '已还原' => 'Put back:',
    '从回收站彻底删除：' => 'Deleted for good from the recycle bin: ',
    '已彻底删除' => 'Deleted for good:',
    '条。' => '.',
    '没有这个版本，可能已经删除了。' => 'There is no such version; it may have been deleted.',
    '开' => 'On',
    '关' => 'Off',
    'SEO 标题' => 'SEO title',
    'SEO 关键词' => 'SEO keywords',
    'SEO 描述' => 'SEO description',
    '页面模板' => 'Page template',
    '这个版本已经损坏，还原不了。' => 'This version is damaged and cannot be put back.',
    '把' => 'Put',
    '还原成以前的版本' => 'back to an earlier version',
    '已还原成' => 'It is as it was before',
    '以前的样子。还原前的内容也留在修改历史里。' => 'again. What it was until now is in the history too.',

    '还原' => 'Restore',

    // admin/packages.php
    '只有管理员能打包网站：里面有数据库和全部账号。' => 'Only the Administrator role can pack the site: it holds the database and every account.',
    '服务器的 PHP 没有 zip 扩展，不能打包。' => 'The server’s PHP has no zip extension, so the site cannot be packed.',
    '没有这种打包。' => 'There is no such package.',
    '打包了整个网站' => 'Packed the whole site',
    '打包了 HTML 目录' => 'Packed the folder html',
    '没有打包，网站生成不了：' => 'Nothing was packed, the site cannot be built: ',
    '。点「生成全站」，仪表盘会列出全部原因。' => '. Click “Build site” and the dashboard lists every reason.',
    '找不到后台文件夹。请用 /后台文件夹名/ 这样的网址打开后台，再打包。' => 'The admin folder was not found. Open the admin with an address like /admin-folder/ and pack again.',

    // admin/jobs.php
    '定时发布：' => 'Published on schedule: ',
];
