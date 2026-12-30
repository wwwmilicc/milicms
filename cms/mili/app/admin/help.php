<?php
// 开发手册: what a theme's templates can use, in both languages of the admin, for people and for AI. It starts with
// installing and first steps and with getting started, for a newcomer; then the cheat sheet for an AI (its recipes are
// whole files that work: config.test.php compares them with the theme basic of the tests); then the cms tags, in
// the order of a page (site, menu, sections, lists, the entry, photos, forms, conditions); Twig, which the tags turn into,
// comes last. help.twig shows it and ?r=help&format=md gives it as Markdown, with the lists that depend
// on the site (labels, settings, sections, fields, groups) added from the database (page_help); doc/开发手册.md is
// that Markdown without the site's own lists (mili/tools/manual.php). Each example compiles in the sandbox of the
// site's templates (config.test.php).
return [
    [
        'id' => 'install',
        'title' => ['zh' => '安装和第一次使用', 'en' => 'Installing and first steps'],
        'intro' => [
            'zh' => '从下载到网站上线，第一次用 MILICMS 照这几步做。在 Windows 上用 MILICMS 调试器最省事：它自带 PHP，不用另外安装任何东西。网站跑起来以后，再看「快速入门」学模板的写法。',
            'en' => 'From the download to a site online: the steps for your first time with MILICMS. On Windows the MILICMS debugger is the easiest way: PHP comes with it, so there is nothing else to install. Once the site runs, Getting started shows how templates are written.',
        ],
        'items' => [
            [
                'name' => '下载和启动 · Download and start',
                'code' => 'MILICMS调试器.exe  http://127.0.0.1:8009/admin/',
                'text' => [
                    'zh' => '下载 MILICMS 的压缩包，解压到一个文件夹，双击里面的 `MILICMS调试器.exe`。屏幕右下角的托盘里出现网站的图标，同时打开调试器的窗口：后台和网站预览已经在运行，网站在 `http://localhost:8009/`，后台在 `http://127.0.0.1:8009/admin/`（`admin` 文件夹改了名，地址跟着变），只能在这台电脑上打开；网站和后台用两个名字，网站里的脚本就碰不到后台。端口被别的程序占用时会自动换一个，窗口里写着实际的地址；窗口和托盘菜单里都有「打开后台」。要让同一个局域网里的手机和别的电脑看网站，在托盘菜单或窗口里打开「局域网访问」，再用窗口里写的地址，例如 `http://192.168.1.10:8009/`：别的电脑只能看网站，后台仍然只在这台电脑上打开。关掉窗口只是藏到托盘里，要停掉，在托盘菜单里点「关闭程序」。不用调试器也行：装好 PHP 8.2 或更新的版本（打开的扩展和下面「虚拟主机的运行环境」里的一样），双击 `mili/启动后台.bat`，地址同上（要开局域网访问，在 `mili/data/debugger.ini` 里写一行 `lan=1`）。',
                    'en' => 'Download the MILICMS archive, unpack it into a folder and double-click `MILICMS调试器.exe` in it (the debugger, whose window is in Chinese). The icon of the site shows in the tray at the bottom right of the screen and the window of the debugger opens: the admin and a preview of the site are already running, the site at `http://localhost:8009/` and the admin at `http://127.0.0.1:8009/admin/` (rename the folder `admin` and the address follows), which open only on this computer; with two names, the scripts of the site cannot reach the admin. When another program uses the port it takes a free one, and the window shows the address in use; the window and the tray menu both have 打开后台 (open the admin). To show the site to phones and other computers of the same local network, switch on 局域网访问 (local network) in the tray menu or the window and use the address the window shows, such as `http://192.168.1.10:8009/`: other computers see the site only, the admin still opens on this computer alone. Closing the window only hides it in the tray; to stop it, click 关闭程序 (quit) in the tray menu. It also runs without the debugger: install PHP 8.2 or newer with the extensions listed under What shared hosting needs below, and double-click `mili/启动后台.bat`; the addresses are the same (a line `lan=1` in `mili/data/debugger.ini` lets the local network in).',
                ],
                'example' => '',
                'search' => 'install download start debugger exe php port tray bat 安装 下载 解压 启动 运行 调试器 端口 托盘 本机 新手',
            ],
            [
                'name' => '登录和安全向导 · Sign in and lock the admin',
                'code' => 'admin  123456',
                'text' => [
                    'zh' => '新网站的账号是 `admin`，密码是 `123456`。谁都会先试这个密码，所以第一次登录后会打开「安全向导」：改成自己的密码（默认至少 12 个字符，太常见的不能用），也可以换一个用户名；把后台文件夹 `admin` 改成别人猜不到的名字，后台地址跟着变，改完马上收藏新地址；把数据库换成随机的名字。每一步都可以点「稍后再说」：没改密码的话，下次登录时再提醒，以后也可以在「配置 › 安全配置」右上角打开「安全向导」。最好在自己电脑上改好密码再上传，这样网上从来没有用过 `123456`。在「用户」里新增或重设的账号，初始密码也是 `123456`，请让对方马上登录改掉。忘记密码时，在登录页点「忘记密码？」，用重设密钥重设：用 FTP 或主机的文件管理打开 `mili/config.php`（第一次打开后台时自动生成），复制 `reset_key` 那一行引号里的内容。每台主机的密钥都不一样，不会放进「打包网站」的包，用过一次就自动换新的；在「配置 › 安全配置」也可以随时更换。`mili/config.php` 不要给别人。想更安全，在「配置 › 安全配置」开启「登录两步验证」：用手机上的 Google Authenticator 这类验证器应用扫页面上的二维码，以后登录除了密码，还要输入手机上的 6 位数字。开启时给你的 10 个恢复码请抄下来，手机丢了时每个能登录一次；用重设密钥重设密码，也会关闭两步验证。',
                    'en' => 'A new site has the account `admin` with the password `123456`. Everyone tries that password first, so the first sign-in opens the security wizard: set a password of your own (at least 12 characters by default, very common ones are refused) and, if you like, another user name; rename the admin folder `admin` to something nobody can guess, which changes the address of the admin, and bookmark the new one right away; give the database a random name. Every step can wait with Later: while the password is not changed you are reminded at the next sign-in, and Security wizard at the top right of Configuration › Security opens it again. Best change the password on your own computer before you upload, so `123456` is never in use online. An account added or reset under Users starts with `123456` too: have the person sign in and change it at once. If you forget your password, click Forgot the password? on the sign-in page and set a new one with the reset key: open `mili/config.php` by FTP or in the host\'s file manager (it is made when the admin first opens) and copy what is between the quotes of the `reset_key` line. Every host has its own key, no package of the site holds it, and once used it is replaced by itself; you can also replace it at any time in Configuration › Security. Keep `mili/config.php` to yourself. For more security turn on Two-step sign-in in Configuration › Security: scan the QR code on the page with an authenticator app on your phone, such as Google Authenticator, and from then on a sign-in takes the 6 digits on the phone as well as the password. Write down the 10 recovery codes you are given: each signs you in once if the phone is lost. A new password set with the reset key turns two-step sign-in off as well.',
                ],
                'example' => '',
                'search' => 'account user password default 123456 admin security wizard rename folder database reset key reset_key sign in login forgot 账号 用户 密码 默认密码 初始密码 安全向导 后台目录 改名 数据库 重设密钥 登录 忘记密码 config',
            ],
            [
                'name' => '导入初始内容 · Import the starter content',
                'code' => '',
                'text' => [
                    'zh' => '新网站的数据库是空的。打开「网站 › 站点 › 模板」，在正在使用的模板上点「导入初始内容」：它的栏目、示例内容和图片一次建好，已经有的不动。没在用的模板，这个按钮是灰的。系统自带一套模板 `mili`，就是 MILICMS 官网这一套，新网站默认用它。换一套时点「使用这个模板」：系统先用它试着生成一次，成功了才换。新模板要用的栏目网站还没有时，勾上旁边的「同时导入它的初始内容」；它的示例新闻、示例公司信息也会一起进来，已经有内容的网站要想好再勾。右上角「导入模板」选一套模板的 zip 压缩包，每套模板下面的「导出模板」就是下载这样的压缩包；导入的模板放在自己的文件夹，已有的模板和网站都不变。不用的模板点「删除」，正在使用的不能删除。导入和删除只有管理员能做。',
                    'en' => 'A new site starts with an empty database. Open Website › Site › Template and click Import the starter content on the theme in use: its sections, sample content and pictures are made at once, and nothing already there is touched. On a theme the site does not use the button is grey. One theme comes with the system: `mili`, the theme of the MILICMS website, which a new site uses. To change themes click Use this theme: the system first builds the site with it once, and changes only when that works. When the site lacks sections the new theme needs, tick Import its starter content too beside it; its sample news and sample company come with it, so think twice on a site that has content. Import a theme at the top right takes the zip of a theme, and Export the theme below each one downloads such a zip; an imported theme gets a folder of its own, and the themes there and the site do not change. Delete removes a theme you do not use; the one in use cannot be deleted. Only an administrator can import and delete.',
                ],
                'example' => '',
                'search' => 'starter import export delete sample content theme zip mili 初始内容 导入 导出 删除 示例 模板 主题 换模板 使用这个模板 导入模板 导出模板',
            ],
            [
                'name' => '填站点信息 · Fill in the site info',
                'code' => '',
                'text' => [
                    'zh' => '打开「网站 › 站点」的「站点信息」，填网站名称、正式网址和邮箱，再给每种语言填网页标题和描述。这几项是生成网站必须的，空着时生成会失败，并告诉你缺哪一项。网站用哪几种语言，在「网站 › 站点 › 语言」里设置。',
                    'en' => 'Open Website › Site › Site info and fill in the site name, the site URL and the email, then a title and a description of the pages for each language. A build needs these: while one is empty the build fails and says which. The languages of the site are set in Website › Site › Languages.',
                ],
                'example' => '',
                'search' => 'site info name url email title description language 站点信息 网站名称 正式网址 邮箱 标题 描述 语言',
            ],
            [
                'name' => '修改内容和生成 · Edit and build',
                'code' => 'html/',
                'text' => [
                    'zh' => '菜单「内容」下面，每个模型一项：在「单页」里改「关于我们」这样只有一页的内容，在「产品」「新闻」「案例」里加、改栏目里的产品、新闻和案例（都从页面上方的「新增…」标签加），表格右上角的「显示语言」选了就一直记住，在列表里点开关就能发布、置顶和推荐；在「网站 › 栏目」里调整导航。保存的修改先留在后台，顶部显示「有修改还没有生成」；改好以后点旁边的「生成全站」，改过的页面一起更新到 `html/` 文件夹，生成前先备份数据库（想每次保存都更新，在「配置 › 基础配置」勾选「保存以后自动生成网站」）。检查不通过时，网站保持上一次的样子，仪表盘逐条列出要改的地方。点右上角的「预览首页」看效果。',
                    'en' => 'Under Content in the menu each model has an item: change what has a single page, such as About us, in Single pages, add and change the products, the news and the cases of the sections in Products, News and Cases (each has a New … tab at the top; Language at the top right of the table is remembered), where a click on a switch publishes, pins or features an entry, and arrange the menu of the site in Website › Sections. A saved change waits in the admin, and the top bar says “Changes not built yet”. When you are done, click “Build site” beside it: every changed page goes into the folder `html/` together, and the database is backed up first (to build after every save, tick “Build the website after every save” in Settings › General). When a check fails, the site stays as it was, and the dashboard lists what to fix. Click Preview site at the top right to see the result.',
                ],
                'example' => '',
                'search' => 'content edit save build preview backup dashboard 内容 单页 栏目 修改 保存 生成 预览 备份 仪表盘',
            ],
            [
                'name' => '预览、定时发布和找回 · Preview, schedule, undo',
                'code' => '',
                'text' => [
                    'zh' => '编辑页上「保存」旁边的「预览」在新标签页里打开这一页的样子，还没保存、还是草稿的都能看，网站不会变。正在写的内容每隔一会儿自动保存一份：浏览器关了、断电了，下次打开这条内容时点「恢复」就接着写。状态选「定时发布」，填上时间（北京时间），到时间自动发布并更新网站；网站没有人访问、后台也没有人打开时会晚一点，想准时，就让主机的计划任务每小时打开一次 `/form.php`。每次保存前的样子留在「修改历史」里，每条内容最多 20 份，可以看，也可以恢复。删除的内容、单页和栏目先进回收站（列表右上角），30 天内点「还原」就原样回来，文字、图片和 SEO 都在。改了内容或栏目的网址名、换了上级栏目，或者改了默认语言，旧网址自动跳转到新的，搜索引擎和别人保存的链接不会打不开；换回去也没有问题。',
                    'en' => 'Preview, beside Save on the edit page, opens the page in a new tab as it would look, also for a draft and for what is not saved yet; the site does not change. What you are writing is kept every now and then: after a closed browser or a power cut, open the entry again and click Bring back to go on. Choose Scheduled as the status and a time (Beijing time), and the entry goes online then by itself; with no visitor on the site and nobody in the admin it takes a little longer, so for the exact time have a scheduled task of the host open `/form.php` every hour. What an entry was before each save stays in its history, up to 20 versions, to look at and to bring back. Deleted entries, single pages and sections go to the recycle bin first (at the top right of the list): within 30 days Restore brings them back as they were, with their texts, pictures and SEO. When the URL name of an entry or a section, the section above it or the default language changes, the old address leads to the new one by itself, so what search engines and other people have saved goes on working; changing it back is no problem either.',
                ],
                'example' => '',
                'search' => 'preview draft autosave schedule publish history version undo restore trash recycle bin redirect 301 slug 草稿 预览 自动保存 恢复 定时发布 修改历史 版本 回收站 删除 还原 旧网址 跳转 网址名',
            ],
            [
                'name' => '正文编辑器 · The text editor',
                'code' => '',
                'text' => [
                    'zh' => '图文字段（例如「产品说明」、单页的正文）和编辑器类型的标签用同一个编辑器。工具栏第一排管文字：撤销、格式刷、清除格式、标题、字体、字号、加粗和颜色；第二排管段落和插入：对齐、列表、首行缩进、行距、链接、图片、视频、附件、表格，「＋」里有引用、代码块、分隔线、特殊符号、表情和日期；最后是一键排版、查找替换、HTML 源码和全屏。格式刷：光标放在样子对的文字上，点一下，再选中要改的文字；双击可以连续刷，按 Esc 停下。一键排版：去掉粘贴来的颜色和字体、空行、段首空格，首行缩进，图片居中，要做哪几样自己勾。图片：点「图片」上传（可以一次选几张），或者选已上传的；从电脑里拖进来、把截图粘贴进来也行。点图片可以放在左边或右边让文字环绕、改大小、写说明。图片存进网站自己的图片库；别的网站的图片贴进来不会显示，先存到电脑里再上传。附件：PDF、Word、Excel、PowerPoint 和 ZIP，正文里变成下载链接；先选中几个字再上传，这几个字就是链接。链接：可以填网址，也可以从网站的页面里选。视频：点「插入视频」，粘贴哔哩哔哩、YouTube、腾讯视频、优酷或 Vimeo 的视频网址，或者它们给的嵌入代码；视频还在原来的网站上，网页里放的是它的播放器。HTML 源码：直接改正文的代码，有颜色和行号；点「完成」放回正文，点「取消」不要这次的修改。保存时会检查一遍：脚本、别的网站的框架和不认识的写法去掉，所以从 Word 或网页里复制过来也可以直接贴。字体要访客的电脑或手机上有才显示，没有时用网站自己的字体。做模板的人注意：图片可以浮动在文字旁边，放正文的容器要加 .prose::after { content: ""; display: block; clear: both; } 这样的一条样式，图片才不会伸到下面的内容里。',
                    'en' => 'Rich text fields (such as the description of a product or the text of a single page) and rich text labels share one editor. The first row of its toolbar is for words: undo, the format painter, clear formatting, headings, fonts, sizes, bold and colours. The second is for paragraphs and what goes in: alignment, lists, first-line indent, line height, links, images, videos, attachments, tables; + has quotations, code blocks, lines, symbols, emoji and the date; then Tidy up, find and replace, the HTML source and full screen. Format painter: put the cursor in words that look right, click it, then select what should look the same; double-click to keep painting, Esc to stop. Tidy up: removes pasted colours and fonts, empty lines and leading blanks, indents first lines and centres images; tick what you want. Images: click Images to upload one or several, or to choose from those already uploaded; dropping files in and pasting a screenshot work too. Click an image to put it at the left or right with the text beside it, change its size or describe it. They are kept in the images of the site; an image of another website pasted in does not show: save it to your computer and upload it. Attachments: PDF, Word, Excel, PowerPoint and ZIP become a download link; select some words first and they become the link. Links: type an address or choose a page of the site. Videos: click Insert video and paste the address of a video on Bilibili, YouTube, Tencent Video, Youku or Vimeo, or the embed code it gives you; the video stays where it is and the page holds its player. HTML source: edit the code of the text, with colours and line numbers; Done puts it back into the text, Cancel leaves the text as it was. Everything is checked when you save: scripts, frames of other sites and what the editor does not know are taken out, so text copied from Word or a web page can be pasted as it is. A font shows only on devices that have it; others use the font of the site. For theme authors: an image can float beside the text, so give the element that holds the text a rule like .prose::after { content: ""; display: block; clear: both; }, or the image reaches into what follows.',
                ],
                'example' => '',
                'search' => 'editor rich text picture image upload paste table video bilibili youtube qq youku vimeo embed iframe 编辑器 图文 富文本 图片 上传 插入 粘贴 表格 视频 B站 哔哩哔哩 腾讯视频 优酷 外链 嵌入 attachment pdf word excel zip download source html format painter tidy indent line height font emoji 附件 下载 源码 格式刷 一键排版 首行缩进 行距 字体 表情 环绕',
            ],
            [
                'name' => '导入和导出内容 · Import and export content',
                'code' => 'content.json  entries/  media/',
                'text' => [
                    'zh' => '「内容」下面的每个列表（「单页」「产品」「新闻」「案例」和你自己新增的模型）右上角都有「导入」和「导出」。「导出」把这个列表的全部内容打包成一个 zip 下载：每条的标题、正文和别的项目（每种语言都有），SEO，图片（正文里插入的也在内），所在的栏目，状态、日期、置顶、推荐和页面模板。标签、轮播图片、模板和账号不在里面，要搬整个网站请用「备份」。「导入」打开一个小窗口，选「导出」做的 zip（别的 MILICMS 网站导出的也可以），再选两件事：放到哪个栏目（平时按压缩包里的栏目，网站没有的会新建；新建要有「栏目」的权限）；网址名已经有的怎么办：跳过，覆盖成压缩包里的，或者两条都留（导入的那条换个网址名，存为草稿）。单页就是一个栏目，所以只有跳过和覆盖。导入前每一处都检查，有一处不对就什么都不导入；覆盖以前先自动备份数据库。这个网站的语言比压缩包多时，已发布的内容先用压缩包里第一种语言的文字代替，导入后的提示里会写明。压缩包最大 1 GB，比主机的上传限制大时自动分段上传。模型要先有：两个网站的模型代号一样才能导入，这里的模型没有的字段不导入。导入以后点「生成全站」，网站才更新。',
                    'en' => 'Every list under Content (Single pages, Products, News, Cases and the models you add) has Import and Export at the top right. Export packs everything of the list into one zip to download: the title, the text and the other fields of each entry in every language, its SEO, its pictures (those inside the texts too), the section it is in, the status, the date, pinned, featured and the page template. Labels, slides, themes and accounts are not in it; to move a whole site, use Backup. Import opens a small window: choose a zip made by Export, of this or another MILICMS site, and two things more. Where it goes: normally into the sections named in the zip, which are made when the site lacks them (the account needs Sections for that). And what happens to an entry whose address exists: skip it, replace it with the one of the zip, or keep both (the imported one gets another address and is a draft). A single page is a section of its own, so it can only be skipped or replaced. Everything is checked first, and if anything is wrong nothing is imported; before anything is replaced the database is backed up. When this site has more languages than the zip, published entries get the text of the first language of the zip for the time being, and the message after the import says so. A zip may have up to 1 GB; when it is bigger than the upload limit of the host, it is sent in parts. The model must be there first: both sites need it with the same code, and a field the model lacks here is not imported. Click “Build site” after an import to update the site.',
                ],
                'example' => '',
                'search' => 'import export zip content entries move copy another site 导入 导出 打包 压缩包 搬家 产品 新闻 案例 单页 文章 批量 覆盖 跳过',
            ],
            [
                'name' => '列表和页面怎么设 · Lists and pages',
                'code' => '',
                'text' => [
                    'zh' => '在哪里改列表和页面，记住三层就够了，下面一层没有设的，就跟着上面一层：

1. 「网站 › 模型」：这一种内容的默认值，例如所有产品的列表页模板、详情页模板、每页条数和列表排序。
2. 「网站 › 栏目」里点「修改」：只改这一个栏目，不设就跟随模型。填了「跳转链接」，点这个栏目就打开那个地址：别的网站，或者这个网站的另一页；下面的「打开方式」选在当前页面打开（默认），还是另开一个新页面。
3. 内容的编辑页，「页面模板」：只改这一条内容的页面。选「单页」里的模板，它就是一个普通的单页；模板里有专门给它做的页面时，默认用那一个。

每页条数和列表排序都不设时，按模板里写的。排序有四种：后台里的顺序、日期新的在前、日期旧的在前、最近添加的在前；置顶的总在最前面，内容页的上一篇、下一篇也按这个顺序。

颜色、页头有没有搜索框、列表里显示不显示日期这样的事，由每套模板自己决定，改模板文件就行（`template/` 里那套模板的 `pages/`、`partials/` 和 `assets/css/`）。',
                    'en' => 'To change lists and pages, three levels are all there is to remember; what a level does not set follows the one above it:

1. Website › Models: the defaults of a kind of content, such as the List template, the Item template, Entries per page and Order of the list for all products.
2. Edit in Website › Sections: this section only; what is not set follows its model. With a Redirect link the section opens that address, another site or another page of this one; "How it opens" below it is in the current page (the default) or in a new one.
3. Page template on the edit page of an entry: this page only. With a template under Single pages it is a plain single page; when the theme has a page made just for it, that one is used by default.

While neither Entries per page nor Order of the list is set, the template decides. There are four orders: as in the admin, newest date first, oldest date first, last added first; pinned entries always come first, and Previous and Next on the page of an entry follow the same order.

Colours, whether the header has a search box, whether lists show dates and the like are up to each theme: change its files (`pages/`, `partials/` and `assets/css/` of the theme in `template/`).',
                ],
                'example' => '',
                'search' => 'list page settings per page order model section template 列表 内容页 每页条数 排序 跟随模型 页面模板 三层 灵活',
            ],
            [
                'name' => '上传到主机 · Put it online',
                'code' => 'mili/  admin/  template/  html/  upload/',
                'text' => [
                    'zh' => '最省事的是在后台「备份」里点「打包网站」：得到一个 zip，传到主机的网站根目录，用主机面板的「解压」解开，再把主机上的 zip 删掉。有两种。「整个网站」用在有 PHP 的主机上（条件见下面的「虚拟主机的运行环境」）：后台、程序、数据库、模板、图片、网页和伪静态规则都在里面，解压就能用，账号和密码不变；主机上已经有这个网站时，留言、访问统计和在主机上改的内容会换成包里的。「HTML 目录」用在没有 PHP 的主机上：按现在保存的内容临时生成一份全量的网页，连同用到的样式、脚本和图片打包，没有后台，留言表单和访问统计在那里不工作；自己电脑上的 `html` 文件夹和「HTML 目录」的设置都不变。打包前先改掉初始密码。同一页的「FTP 上传」替你把包传到主机：填 FTP 地址、端口、账号和密码，点「保存并测试连接」，系统试传一个小文件，自动找到网站文件夹；以后点「整个网站」或「HTML 目录」就打包并上传，断了点「继续上传」接着传。主机支持加密的 FTP 时自动加密；不支持 SFTP（端口 22）。FTP 不能解压，传完后到主机面板的文件管理里解压，再回来点「删掉主机上的 zip」。不打包，自己用 FTP 软件上传也可以：`mili`、`admin`、`template`、`html`、`upload` 五个文件夹，和根目录的 `.htaccess`、`web.config`，一个都不能少。`html` 里只有生成的网页，网页用的图片、样式和脚本直接从 `template/模板/assets/` 和 `upload/media/` 读取。`MILICMS调试器.exe` 只在自己电脑上用，不用上传。域名打开就是网站，后台在 `/admin/`，`admin` 文件夹可以改成别人猜不到的名字。域名绑定在 `html` 上时，在「站点信息」把「HTML 目录」选成「生成全量网站」，保存后生成全站。Nginx 主机先粘贴 `mili/nginx.conf` 里的伪静态规则，再上传。上传以后在「配置 › 安全配置」开 IP 白名单；平时把主机上的文件设为只读，后台自动关闭，要改内容时再放开。',
                    'en' => 'The easiest way is Pack the site under Backup in the admin: it gives you one zip, which you upload to the web root of the host, unpack with the panel of the host and then delete there. There are two kinds. Whole site is for a host with PHP (What shared hosting needs below says what it must offer): the admin, the program, the database, the themes, the pictures, the pages and the rewrite rules are in it, and it works as soon as it is unpacked, with the same accounts and passwords; where the host already has this site, its messages, its visitor statistics and what was changed there are replaced by those of the package. The folder html is for a host without PHP: a complete set of pages is generated from the content as it is saved now and packed with the styles, scripts and pictures they use, without an admin, so message forms and visitor statistics do not work there; the folder `html` and the setting The folder html on your computer stay as they are. Change the initial password before you pack. FTP upload on the same page sends the package to the host for you: enter the FTP address, port, user name and password and click Save and test; a small file is sent as a trial and the folder of the site is found by itself. From then on Whole site or The folder html packs and uploads, and Resume goes on after a break. The connection is encrypted where the host can do that; SFTP (port 22) is not supported. FTP cannot unpack: do that in the file manager of the panel of the host, then come back and click Delete the zip on the host. Uploading without a package, with an FTP program, works too: the five folders `mili`, `admin`, `template`, `html` and `upload`, and the `.htaccess` and `web.config` beside them, none of them left out. `html` holds the pages only; the pictures, styles and scripts they use come straight from `template/<theme>/assets/` and `upload/media/`. `MILICMS调试器.exe` is for your own computer and need not go up. The domain then opens the site, and the admin is at `/admin/`; the folder `admin` can be renamed to something nobody guesses. Where the domain is bound to `html`, choose A whole site for The folder html in Site info, save and build. On an Nginx host, paste the rewrite rules of `mili/nginx.conf` first, then upload. Afterwards turn on the IP whitelist in Settings › Security, and keep the files of the host read-only between changes: the admin then closes by itself.',
                ],
                'example' => '',
                'search' => 'upload host deploy publish online ftp ftps sftp FTP 上传 端口 domain whitelist read-only pack package zip unpack 上传 主机 部署 发布 上线 域名 子域名 白名单 只读 打包 压缩包 解压 整个网站 HTML 目录',
            ],
            [
                'name' => 'HTTPS 证书 · HTTPS certificate',
                'code' => 'https://',
                'text' => [
                    'zh' => '证书在主机的面板里申请（免费的就行，多数面板会自动续期）。网站上传以后，系统每小时看一次证书有没有生效：生效了就把正式网址改成 `https://` 开头、重新生成网站，以后打开 `http://` 的网址都自动跳转过去，不用改设置。主机不能访问自己的网站时，由打开后台的浏览器来检查，「站点 › 站点信息」的「HTTPS」会出现「切换到 HTTPS」按钮，点一下就行；等不及，在那里点「现在检查」。证书过期或失效时自动停止跳转，网站还能用 `http://` 打开，并发邮件通知（填好「邮件通知」以后）；证书好了又自动恢复。不想要，就选「关闭」。Nginx 主机要粘贴新的 `mili/nginx.conf`，跳转才起作用。切换以后要用 `https://` 重新登录一次后台。',
                    'en' => 'Ask for the certificate in the panel of the host (a free one will do, and most panels renew it by themselves). Once the site is online, the system looks every hour whether the certificate works: when it does, the site address becomes `https://`, the site is built again, and from then on every `http://` address leads there; there is nothing to set. Where the host cannot open its own site, the browser that has the admin open looks instead, and HTTPS under Site › Site info shows the button Switch to HTTPS: one click does it. To look at once, click Check now there. When the certificate runs out or fails, the redirect stops by itself, so the site still opens with `http://`, and you get a mail (once Email alerts is set up); it comes back when the certificate works again. To have none of this, choose Off. On an Nginx host the redirect needs the new `mili/nginx.conf` pasted into the panel. After the change, sign in to the admin once more with `https://`.',
                ],
                'example' => '',
                'search' => 'https ssl tls certificate redirect http lets encrypt 证书 加密 跳转 自动 切换 面板 续期 过期 小锁',
            ],
            [
                'name' => '虚拟主机的运行环境 · What shared hosting needs',
                'code' => 'PHP 8.2+  pdo_sqlite  mbstring  gd  fileinfo  zip  openssl  zlib',
                'text' => [
                    'zh' => 'PHP 要 8.2 或更新的版本（在主机控制面板里切换；MILICMS调试器自带的是 8.3），并打开这些扩展：pdo_sqlite（SQLite 3.7.17 或更新，CentOS 7 主机自带的就行）、mbstring、gd（要能写 WebP，否则图片存成 JPG）、fileinfo、zip（备份的打包下载和还原），以及 openssl（邮件通知）和 zlib。程序是明文 PHP，不需要解密扩展。Nginx 主机要先加上 `mili/nginx.conf` 里的伪静态规则。exif 可以不开，开了以后手机拍的照片按拍摄方向自动转正。',
                    'en' => 'The host needs PHP 8.2 or newer (switch it in the control panel of the host; the MILICMS debugger comes with 8.3) with these extensions: pdo_sqlite (SQLite 3.7.17 or newer: that of a host with CentOS 7 will do), mbstring, gd (able to write WebP, else pictures are saved as JPG), fileinfo, zip (to download and restore backups), and openssl (mail) and zlib. The program is plain PHP and needs no decoder. On an Nginx host, first add the rewrite rules of `mili/nginx.conf`. exif is optional: with it, photos taken with a phone are turned upright.',
                ],
                'example' => '',
                'search' => 'host hosting shared virtual environment requirements php version extension openssl zlib pdo_sqlite gd webp 虚拟主机 运行环境 环境要求 PHP 版本 扩展 8.2 8.3',
            ],
            [
                'name' => 'PHP 的设置 · PHP settings',
                'code' => 'upload_max_filesize ≥ 10M  memory_limit ≥ 128M  max_execution_time ≥ 30',
                'text' => [
                    'zh' => 'PHP 要能读写 `mili`、`template`、`html` 和 `upload`，没有被 open_basedir 挡住；`mili/data`、`html` 和 `upload` 要能写入（平时设为只读、后台自动关闭的用法见「上传到主机」）。单个上传文件（upload_max_filesize）至少 10M，post_max_size 不小于它；内存（memory_limit）至少 128M；执行时间（max_execution_time）至少 30 秒，生成全站要在这个时间里做完。ini_set、set_time_limit、ignore_user_abort、fsockopen 和 stream_socket_client 不能写在 disable_functions 里；主机常禁用的 exec、shell_exec、system 这一类，MILICMS 都不用。',
                    'en' => 'PHP must be able to read and write `mili`, `template`, `html` and `upload` (not kept out by open_basedir), and to write to `mili/data`, `html` and `upload` (Put it online tells how to keep them read-only between changes, which closes the admin). A single upload (upload_max_filesize) of at least 10M, post_max_size no smaller, memory_limit at least 128M, and max_execution_time at least 30 seconds: a build of the whole site must finish within it. ini_set, set_time_limit, ignore_user_abort, fsockopen and stream_socket_client must not be in disable_functions; MILICMS uses none of exec, shell_exec, system and the like, which hosts often disable.',
                ],
                'example' => '',
                'search' => 'php ini settings upload_max_filesize post_max_size memory_limit max_execution_time open_basedir disable_functions writable 设置 上传 内存 执行时间 可写 禁用函数',
            ],
            [
                'name' => '服务器和域名 · Server and domains',
                'code' => '.htaccess  web.config  /admin/',
                'text' => [
                    'zh' => '服务器要读 `.htaccess`（Apache，大多数 Linux 虚拟主机）或 `web.config`（IIS，Windows 虚拟主机）：它们挡住别人用网址下载数据库和程序，还设置网页的编码、图片和字体的类型，以及安全响应头。网址转到 `html` 里的网页，后台在 `/admin/`，表单在 `/form.php`；这要 Apache 有 mod_rewrite，或 IIS 装了 URL Rewrite 模块。只用 Nginx 的主机不读这两个文件：把 `mili/nginx.conf` 的内容粘贴到主机面板的「伪静态」里，升级以后重新粘贴一次；这几种规则都加不了的主机不能用，否则数据库能被下载。域名绑定到整个文件夹；要绑定到 `html` 的，先在「站点信息」把「HTML 目录」选成「生成全量网站」，否则网页没有图片和样式，表单和统计再用一个绑定到 `mili/public` 的子域名。网站和后台在同一个域名下，网站里的脚本能借你的登录操作后台：网站里不要加不放心的脚本；控制面板能把子域名绑定到子目录时，再用一个不容易猜到的子域名绑定 `admin`，后台就是这个子域名的首页，以后只从那里登录。网站要在域名的根目录，不能放在子目录（例如 `example.com/site/`）。主机在中国大陆时，域名要先备案。上传以后登录后台：仪表盘提醒运行环境检查没有通过时，到「日志 › 服务器信息」看是哪一项（PHP 版本、扩展、可写的目录、上传和内存都在那里逐项检查）；再在仪表盘的「网址检查」点「检查一次」，结果里不能有 ✗。',
                    'en' => 'The server must read `.htaccess` (Apache, most Linux shared hosting) or `web.config` (IIS, Windows shared hosting): they stop anyone from downloading the database and the program by URL, and set the encoding of the pages, the types of pictures and fonts, and the security headers. Visits go on to the pages in `html`, the admin is at `/admin/` and the form at `/form.php`; this needs mod_rewrite on Apache, or the URL Rewrite module on IIS. A host with Nginx alone reads neither file: paste `mili/nginx.conf` into the rewrite rules of its control panel, and again after an update. A host that takes none of these rules cannot be used, or the database could be downloaded. Bind the domain to the whole folder; to bind it to `html`, first choose A whole site for The folder html in Site info, or the pages have no pictures and styles, and use a subdomain bound to `mili/public` for the form and the statistics. The site and the admin share a domain, and a script on the site can use your sign-in to work the admin: put no script on the site you do not trust; where the control panel binds subdomains to folders, bind one that is hard to guess to `admin` as well: the admin is its home page, and you sign in only there. The site must be at the root of its domain, not in a folder such as `example.com/site/`. A host in mainland China needs the domain registered (ICP) first. After uploading, sign in to the admin: when the dashboard says that checks of the environment failed, Logs › Server shows which (the PHP version, the extensions, the folders to write to, uploads and memory are checked there one by one); then click Check now under URL check on the dashboard: no ✗ may show.',
                ],
                'example' => '',
                'search' => 'server apache iis nginx htaccess web.config mod_rewrite url rewrite domain subdomain bind web root icp check 服务器 域名 子域名 绑定 根目录 伪静态 重写 备案 网址检查 服务器信息',
            ],
            [
                'name' => '搜索引擎优化 · SEO',
                'code' => 'sitemap.xml  robots.txt  {page:schema}',
                'text' => [
                    'zh' => '每次生成，系统自动做好搜索引擎需要的基础：网页是静态 HTML，打开快；网址由栏目和内容的网址名组成（例如 `/news/opening/`），网址名在后台可以改；根目录有 `sitemap.xml`（每种语言的每一页，带各语言版本）和 `robots.txt`（允许抓取，并指向 sitemap）。模板 `mili` 的每一页都写了标题、描述、关键词、规范网址、各语言版本（hreflang）、分享图片（og:image）和结构化数据（`{page:schema}`）。要做的主要是内容：首页的标题、描述和关键词在「站点信息」里按语言填，写进网站最重要的词；栏目页的描述是栏目简介，内容页的描述是摘要（第一个多行文本），都写成一两句完整的话；内容的标题写清楚是什么。某个栏目或某条内容要在搜索结果里显示别的标题、描述或关键词时，在栏目的修改页或内容的编辑页里展开「搜索引擎优化（SEO）」按语言填写，空着的照旧（单页的在它的栏目设置里填）；没填关键词的页面用上级栏目的，再没有就用「站点信息」里的。分享图片是网页分享到社交网站时卡片上的图：内容有图片时用第一张，栏目有封面时用封面，都没有时用「站点信息 › 分享图片」（1200×630），这也没传时模板 mili 用自带的一张。网页里的完整地址都用「正式网址」：以后换域名或开通 HTTPS，改掉它再生成一次。上线后，在 Google Search Console、必应网站管理员工具和百度搜索资源平台添加网站并验证：选「HTML 标记」（百度叫「HTML标签验证」），把给的 `<meta>` 标记整个粘贴进「站点信息 › 搜索引擎验证」，保存、生成以后回去点「验证」；也可以用 DNS 解析验证，或者把平台给的验证文件放进 `html/`（生成不会删除它，「文件变动检查」会列出它，点「确认现状」就行）。验证以后提交 sitemap 的地址（正式网址加 `/sitemap.xml`）。sitemap 里每一页都带修改日期（`<lastmod>`）：内容页是最后一次保存的那天，栏目页和首页是它们下面最新的一条，搜索引擎靠它知道哪些页面要重新抓取。Google 没有百度那样的推送：它的推送接口（Indexing API）只收招聘和直播的页面，通知它 sitemap 有更新的网址也在 2023 年停用了，它按 sitemap 和链接自己来抓；有要紧的新页面时，在 Search Console 上方的「网址检查」里输入网址，再点「请求编入索引」。百度可以主动推送：把百度搜索资源平台「普通收录 › API提交」里的接口调用地址填进「配置 › 基础配置 › 百度主动推送」，以后在网站上（用正式网址打开的后台里）生成时，第一次发布的网页自动推送给百度，结果记在「系统日志」里；在本机生成时不推送。关键词 Google 不看，百度会参考。被 AI 搜索引用见下一节。',
                    'en' => 'Each build does the groundwork search engines need: the pages are static HTML and open fast; addresses are made of the URL names of the sections and entries (such as `/news/opening/`), which you can change in the admin; the root has `sitemap.xml` (every page in every language, with its other languages) and `robots.txt` (crawling allowed, and where the sitemap is). Every page of the theme `mili` has a title, a description, keywords, the canonical address, the other languages (hreflang), a share image (og:image) and structured data (`{page:schema}`). What is left is mostly content: fill in the title, description and keywords of the home page for each language in Site info, with the words that matter most for the site; the description of a section page is the intro of the section, that of an entry page its summary (the first multi-line text): write each as one or two whole sentences; and give each entry a title that says what it is. When a section or an entry should show another title, description or keywords in search results, open 搜索引擎优化（SEO） on the page that edits the section or the entry and fill them in for each language; empty ones stay as they were (a single page has them in the settings of its section); a page without keywords takes those of the sections above it, else those of Site info. The share image is the picture on the card when a page is shared on a social site: the first photo of an entry, else the cover of the section, else Site info › 分享图片 (Share image, 1200×630), and without that the theme mili uses one of its own. Whole addresses in the pages use the site URL: after a new domain or HTTPS, change it and build again. Once online, add the site to Google Search Console, Bing Webmaster Tools and Baidu Search Resource Platform and verify it: choose the HTML tag (HTML标签验证 at Baidu), paste the whole `<meta>` tag into Site info › Search engine verification, save and build, then go back and click Verify; DNS works too, or put the file they give into `html/` (a build does not delete it, and the File change check lists it until you click Confirm as is). Then submit the sitemap (the site URL followed by `/sitemap.xml`). Each page in the sitemap has the day it changed (`<lastmod>`): the last save of an entry, and for a section or the home page that of the newest entry below it, so search engines know which pages to fetch again. Google takes no pushes like Baidu: its Indexing API takes only job and livestream pages, and the address that told it of a changed sitemap was retired in 2023; it crawls by the sitemap and the links. For an important new page, enter its address in URL inspection at the top of Search Console and click Request indexing. Baidu does take pushes: put the API address from 普通收录 › API提交 of Baidu Search Resource Platform into Settings › General › Baidu active push, and each build in the admin opened at the site URL sends the pages published for the first time to Baidu, with the answer in the System log; builds on this computer send nothing. Google ignores keywords; Baidu takes them into account. Being quoted by AI search is the next part.',
                ],
                'example' => '',
                'search' => 'seo search engine baidu google bing sitemap robots canonical hreflang schema og:image share image keywords verify verification meta html tag search console lastmod url inspection request indexing submit push api index 主动推送 搜索引擎 优化 收录 百度 谷歌 必应 站长 验证 搜索引擎验证 网址检查 请求编入索引 修改日期 提交 关键词 描述 标题 分享图片',
            ],
            [
                'name' => '生成式引擎优化 · GEO',
                'code' => '{page:schema}  <lastmod>  robots.txt',
                'text' => [
                    'zh' => 'GEO 是让网站被 AI 搜索引用：Google 的 AI 摘要（AI Overviews）和 AI 模式、Gemini、Copilot、ChatGPT、豆包、DeepSeek 这些回答问题时，会引用网页并附上链接。Google 的说明是：AI 摘要和 AI 模式用的就是 Google 搜索的收录，网页被收录、能在搜索结果里显示摘要，就可能被引用，没有额外的要求，也不用专门为它做什么。所以 GEO 的底子是上一节的 SEO：先让 Google、必应和百度都收录，很多 AI 搜索查的是搜索引擎的索引（例如 Copilot 查必应）。系统已经做好的：网页是静态 HTML，文字都在网页里，不靠脚本显示；每页一个 H1；`robots.txt` 允许所有爬虫，也包括 AI 的；每页都有结构化数据（`{page:schema}`），首页写明公司是谁（名称、logo、地址、电话、邮箱、社媒），其他页面写明这一页是什么、属于哪家公司、哪天发布和修改；sitemap 带修改日期。要做的是把内容写成 AI 好引用的样子：「公司信息」填完整，地图、黄页和社媒上的公司名称、地址、电话和网站上写成一样的，AI 靠这些认出是同一家公司；每个产品或服务一条内容，标题直接写是什么，摘要用一两句话说清是什么、给谁用、和别家有什么不同；正文写具体的事实，比如参数、材料、认证、产地、交期、起订量、服务范围，用列表或表格，不要只做成图片；把客户常问的问题写成问答（例如一个「常见问题」单页），问题用客户的说法，回答的第一句就给出答案；情况变了就到后台改，保存后修改日期跟着变；每种语言都要填，AI 用提问的语言找网页。效果在 Search Console 的「效果」报告里看：AI 摘要和 AI 模式带来的点击算在网页搜索里，没有单独的数字；也可以直接拿客户会问的问题去问这些 AI，看回答里有没有引用自己的网站。',
                    'en' => 'GEO (generative engine optimisation) is getting the site quoted by AI search: Google\'s AI Overviews and AI Mode, Gemini, Copilot, ChatGPT, Doubao and DeepSeek quote web pages with links when they answer. Google says that AI Overviews and AI Mode use what Google Search has indexed: a page that is indexed and may show a snippet in the results may be quoted, with no further requirements and nothing special to do. So GEO stands on the SEO of the previous part: get the site indexed by Google, Bing and Baidu first; much AI search looks things up in a search engine\'s index (Copilot in Bing\'s, for one). What the system already does: the pages are static HTML, with all their text in the page and none of it shown by scripts; each page has one H1; `robots.txt` lets every crawler in, AI ones too; every page has structured data (`{page:schema}`): the home page says who the company is (name, logo, address, phone, email, social links), other pages what the page is, which company it belongs to and the days it was published and changed; and the sitemap has the days pages changed. What is left is writing content that AI can quote: fill in Company info completely, and write the company name, address and phone on maps, directories and social sites as on the site, so AI can tell it is one company; give each product or service an entry whose title says what it is, with a summary of one or two sentences on what it is, who it is for and how it differs from others; write concrete facts in the body, such as specifications, materials, certifications, origin, delivery times, minimum orders and areas served, as lists or tables, not only in pictures; write the questions customers ask as questions and answers (such as a single page of FAQs), the questions in the customers\' words and each answer in its first sentence; change the content in the admin when things change, so the day it changed moves with it; and fill in every language, since AI looks for pages in the language of the question. The Performance report of Search Console shows the effect: clicks from AI Overviews and AI Mode count as web search, with no number of their own; or ask these AIs the questions customers ask and see whether the answers quote the site.',
                ],
                'example' => '',
                'search' => 'geo generative engine optimization ai search ai overviews ai mode gemini copilot chatgpt doubao deepseek llm answer citation faq structured data schema entity 生成式引擎优化 ai 搜索 引用 问答 常见问题 结构化数据 公司信息 豆包',
            ],
            [
                'name' => '换成自己的样子 · Make it your own',
                'code' => 'template/',
                'text' => [
                    'zh' => '每套模板的样子都写在它自己的文件里：颜色在 `assets/css/`，页头和页脚在 `partials/`，每种页面在 `pages/`，打开改就行。想要完全自己的样子，有三条路：照「给 AI 的速查」里的配方存一套最简单的模板，再从它改起；把这份手册的 Markdown 版（后台「开发手册」页左边目录的下面）整份交给 AI，说清楚想要什么样的网站，让它照「给 AI 的速查」写一套；或者用调试器的「生成模板」，把现成的静态网页做成模板。模板放进 `template/` 里的一个新文件夹，在「网站 › 站点 › 模板」里点「使用这个模板」。模板的写法从下一节「快速入门」开始。',
                    'en' => 'How a theme looks is in its own files: the colours in `assets/css/`, the header and footer in `partials/`, each kind of page in `pages/`; open and change them. For a look that is all your own there are three ways: save the recipes of the Cheat sheet for AI as the simplest theme and change it from there; hand the Markdown version of this manual (below the contents on the Developer manual page of the admin) to an AI, say what kind of site you want and let it write a theme by the Cheat sheet for AI; or turn finished static pages into a theme with 生成模板 (make theme) in the debugger. Put the theme in a new folder of `template/` and click Use this theme under Website › Site › Template. How templates are written starts in the next part, Getting started.',
                ],
                'example' => '',
                'search' => 'theme own look ai make template markdown 模板 自己 样子 AI 生成模板 静态网页',
            ],
        ],
    ],
    [
        'id' => 'start',
        'title' => ['zh' => '快速入门', 'en' => 'Getting started'],
        'intro' => [
            'zh' => '网站是静态的：每次生成，系统把后台的内容套进主题的模板，写成一个个 HTML 文件，再发布到网站目录。模板用简短的 cms 标签取内容，例如 `{nav}<a href="[link]">[name]</a>{/nav}`；标签不够用时，同一个文件里也可以直接写 Twig（见「Twig 进阶」）。模板只读取内容，不能修改内容。',
            'en' => 'The site is static: each build puts the content of the admin into the templates of the theme, writes plain HTML files and publishes them to the site folder. Templates take the content with short cms tags, such as `{nav}<a href="[link]">[name]</a>{/nav}`; where the tags are not enough, the same file may use Twig as well (see Twig, advanced). Templates only read the content; they cannot change it.',
        ],
        'items' => [
            [
                'name' => 'template/名字/ · template/name/',
                'code' => '',
                'text' => [
                    'zh' => '网站用的主题是 `template/` 里的一个文件夹（后台「站点 › 模板」页选哪一套，系统自带 `mili`），里面有 `theme.json`（主题的名片）和四个文件夹：`pages/` 是页面模板，`partials/` 是几个页面共用的片段，`assets/` 是样式、脚本、图片和字体，`lang/` 是模板自带的界面文字（按钮、表单提示这类，每种语言一个文件，例如 `lang/en.json`，写成 `{"代号": "文字"}`，用法见 `{label:…}`）。模板文件以 `.twig` 结尾，用 UTF-8 保存。改了模板文件以后，点后台顶部的「生成全站」，网站才会更新。',
                    'en' => 'The site uses a theme, a folder of `template/` (chosen under Site › Template in the admin; `mili` comes with the system), with `theme.json` (the card of the theme) and four folders: `pages/` for the page templates, `partials/` for pieces several pages share, `assets/` for styles, scripts, images and fonts, and `lang/` for the theme\'s own interface words (buttons, form messages and the like: a file a language, such as `lang/en.json`, written as `{"code": "text"}`; see `{label:…}`). Template files end in `.twig` and are saved as UTF-8. After you change a template file, click Build site at the top of the admin to update the site.',
                ],
                'example' => '',
                'search' => 'theme folder mili theme.json 主题 文件夹 目录 模板 pages partials assets lang json 界面文字 生成全站 build',
            ],
            [
                'name' => '标签的写法 · How tags are written',
                'code' => '{site:siteName}  {nav}…{/nav}  [name]',
                'text' => [
                    'zh' => '标签只有三种样子。`{类:名字}` 是这一页的值，在哪儿都能用，例如 `{site:siteName}`、`{label:nav.menu}`、`{sort:name}`。`{类 参数}…{/类}` 是列表，中间的内容对每一项输出一次，一项也没有时输出 `{else}` 后面的；列表有十一种：nav、sort、list、content、pics、field、slide、link、lang、position、form。`[名字]` 是列表里这一项的值，例如 `{nav}` 里的 `[link]` 和 `[name]`。另外还有几个固定的词：`{if 条件}…{/if}`、`{set}`、`{include}`、`{first}`、`{last}`、`{lazy}`，见后面各节。列表要取哪一个，名字直接写在标签后面，例如 `{list news}`、`{slide home}`；别的参数写成 `名字=值`，用空格隔开；值里有空格，或者要把文字和标签连在一起时，加单引号，例如 `title=\'{sort:name} — {site:siteName}\'`，文字里本身的单引号写成 `\\\'`。别的花括号照原样输出；打错的词（例如 `{lsit}`）、列表里打错的名字（例如 `[titel]`）、少了名字的值（`{page}`）、别家的写法（`{breadcrumb}`）和旧写法 `{cms:…}` 会让生成失败，并提示怎么改。`<script>` 和 `<style>` 里只认有冒号的值（列表的值在那里写全：`[list:title]`），脚本和样式自己的括号不受影响；值在那里按 JavaScript 或 CSS 的规则转义，在脚本里要放进引号，例如 `var name = \'{site:siteName}\';`。只有一处要留意：CSS 里紧挨着 `{` 写 `content:none` 这样的，会被当成值，在 `{` 后面加个空格就好。',
                    'en' => 'Tags come in three shapes. `{kind:name}` is a value of the page, which works anywhere, such as `{site:siteName}`, `{label:nav.menu}` or `{sort:name}`. `{kind parameters}…{/kind}` is a list, which prints what is between once for each item, or what follows `{else}` when there are none; the eleven lists are nav, sort, list, content, pics, field, slide, link, lang, position and form. `[name]` is a value of the item of a list, such as `[link]` and `[name]` in `{nav}`. Besides these there are a few fixed words: `{if condition}…{/if}`, `{set}`, `{include}`, `{first}`, `{last}` and `{lazy}`, in the parts below. Which one a list takes is written right after its tag, such as `{list news}` or `{slide home}`; other parameters are written `name=value`, separated by spaces; a value with spaces, or text joined with tags, goes in single quotes, such as `title=\'{sort:name} — {site:siteName}\'`, and a single quote of the text is written `\\\'`. Other braces print as they are; a slip of a tag word (such as `{lsit}`) or of a name in a list (`[titel]`), a value without its name (`{page}`), a tag of another CMS (`{breadcrumb}`) or the old `{cms:…}` stops the build with a hint on what to write. Inside `<script>` and `<style>` only the values with a colon are tags (write those of a list in full there: `[list:title]`), so the braces and brackets of scripts and styles are left alone; a value there is escaped for JavaScript or CSS, and in a script it goes in quotes, such as `var name = \'{site:siteName}\';`. Only take care in CSS, where `content:none` right after a `{` reads as a value: put a space after the `{`.',
                ],
                'example' => <<<'TWIG'
                    <h1>{sort:name}</h1>
                    <ul>
                    {list num=5}
                    <li><a href="[link]">[title]</a> [date style=Y-m-d]</li>
                    {else}
                    <li>{label:common.soon}</li>
                    {/list}
                    </ul>
                    TWIG,
                'search' => 'syntax 语法 写法 标签 tag list 列表 参数 parameter else 引号 quote css content script style 脚本 样式 打错 cms: 前缀',
            ],
            [
                'name' => '简写和全写 · Short and full',
                'code' => '{list news page}  {list scode=news page=1}',
                'text' => [
                    'zh' => implode("\n", [
                        '手册里写的都是简写。每个简写都有一个全写，意思一样，生成的网页也一样；以前按全写做的主题照常能用，不用改。',
                        '',
                        '- 标签后面的第一个名字：`{list news}` 是 `{list scode=news}`，`{sort news}` 是 `{sort scode=news}`，`{sort:link news}` 是 `{sort:link scode=news}`，`{content about}` 是 `{content scode=about}`，`{nav news}` 是 `{nav parent=news}`，`{slide home}`、`{link footer}`、`{field specs}` 是 `gid=`，`{form feedback}` 是 `code=`，`{pics photos}` 是 `field=`。',
                        '- 开关只写名字：`page`、`filled`、`required`、`drophtml` 就是 `page=1` 这样。栏目的网址名正好也叫 `page` 时，写全：`{list scode=page}`。',
                        '- 列表里的值：`[title]` 是最里面那个列表的 `[list:title]`。',
                        '- 条件：`{if [i]=1}` 是 `{if([list:i]==1)}`，括号可有可无，`=` 和 `==` 一样。',
                        '',
                        '把旧主题一次改成简写：`php mili/tools/short-tags.php 主题名 --write`。它逐个核对，改完生成的网页和原来一样；不加 `--write` 只列出哪些文件能改。',
                    ]),
                    'en' => implode("\n", [
                        'The manual writes the short forms. Each has a full form that means the same and gives the same page; a theme written with the full forms goes on working and needs no change.',
                        '',
                        '- The name right after the tag: `{list news}` is `{list scode=news}`, `{sort news}` is `{sort scode=news}`, `{sort:link news}` is `{sort:link scode=news}`, `{content about}` is `{content scode=about}`, `{nav news}` is `{nav parent=news}`; `{slide home}`, `{link footer}` and `{field specs}` are `gid=`, `{form feedback}` is `code=` and `{pics photos}` is `field=`.',
                        '- A switch is only its name: `page`, `filled`, `required` and `drophtml` are `page=1` and so on. For a section whose URL name is `page`, write the full form: `{list scode=page}`.',
                        '- A value in a list: `[title]` is `[list:title]` of the innermost list.',
                        '- A condition: `{if [i]=1}` is `{if([list:i]==1)}`; the brackets may be left out, and `=` is the same as `==`.',
                        '',
                        'To write an older theme in the short forms at once: `php mili/tools/short-tags.php theme-name --write`. It checks each tag, so the pages stay as they were; without `--write` it only lists the files it could change.',
                    ]),
                ],
                'example' => '',
                'search' => 'short full long form old theme convert 简写 全写 完整写法 旧主题 升级 转换 scode= gid= code= field= parent= page=1 filled=1 required=1 drophtml=1 short-tags',
            ],
            [
                'name' => '空的自动不输出 · Left out when empty',
                'code' => ['zh' => '<p>传真：{site:fax}</p>', 'en' => '<p>Fax: {site:fax}</p>'],
                'text' => [
                    'zh' => '一个元素（从开始标签到它的结束标签）里的值都是空的，整个元素连同里面的文字和图片自动不输出，不用写 `{if}`：`<p>传真：{site:fax}</p>` 没填传真时这一行没有，`<a href="https://beian.miit.gov.cn/">{site:icp}</a>` 没填备案号时这个链接没有。值是 `{site:…}`、`{content:…}`、`[title]` 这类；`{label:…}` 是模板自己的文字，不算值。先看元素里面的值，里面没有值时看它自己属性里的值，例如 `<a href="{site:facebook}"><svg>…</svg></a>`；图片看 `src`；包着列表的元素，列表一项也没有时不输出，例如 `<ul>{link footer}…{/link}</ul>`。值写了过滤器时看过滤之前的，所以 `<a href="{site:phone|tel_link}">{site:phone}</a>` 没填电话时也不输出。跨几行的元素，只有里面除了标签没有别的文字和图片时才这样，`<section>` 里有写死的标题就不会整块不见。不会自动去掉的：表格的行和单元格，表单和里面的控件，`<title>`、`<script>`、`<style>`，以及里面写了 `{if}`、`{set}`、`{include}`、`{first}`、`{last}` 或 Twig 的元素，这些由你自己决定。',
                    'en' => 'An element (from its start tag to its end tag) whose values are all empty is left out, with its text and pictures, so no `{if}` is needed: `<p>Fax: {site:fax}</p>` is gone while no fax number is filled in, and `<a href="https://beian.miit.gov.cn/">{site:icp}</a>` while there is no ICP number. Values are `{site:…}`, `{content:…}`, `[title]` and the like; `{label:…}` is the theme\'s own text and no value. The values inside an element decide; when it has none inside, those of its own attributes do, as in `<a href="{site:facebook}"><svg>…</svg></a>`; a picture goes by its `src`; an element around a list is left out when the list has no items, as `<ul>{link footer}…{/link}</ul>`. A value with a filter counts before the filter, so `<a href="{site:phone|tel_link}">{site:phone}</a>` is left out without a phone number as well. An element over several lines is only left out when it holds nothing but tags and markup, without text or pictures of its own: a `<section>` with a heading written in it never goes as a whole. Never left out: rows and cells of a table, a form and its controls, `<title>`, `<script>` and `<style>`, and an element with `{if}`, `{set}`, `{include}`, `{first}`, `{last}` or Twig in it, which are yours to decide.',
                ],
                'example' => <<<'TWIG'
                    <p>传真：{site:fax}</p>
                    <p>© {page:year} {site:company} <a href="https://beian.miit.gov.cn/" target="_blank" rel="noopener">{site:icp}</a></p>
                    <p><a href="{site:phone|tel_link}">{site:phone}</a></p>
                    <ul class="links">{link footer}<li><a href="[link]">[name]</a></li>{/link}</ul>
                    TWIG,
                'search' => 'empty hide auto left out 空 自动 隐藏 不输出 不显示 没填 判断 if 备案 icp 传真 fax 留空',
            ],
            [
                'name' => '页面模板 · A page template',
                'code' => '{include header}  {include footer}',
                'text' => [
                    'zh' => '每个页面模板先放进页头 `partials/header`，接着写这一页自己的内容，最后放进页脚 `partials/footer`。网页的标题和描述不用写，页头里的 `{page:title}` 和 `{page:description}` 自己会取：内容页是「内容标题 — 网站名称」和内容的摘要，栏目页是「栏目名称 — 网站名称」和栏目的简介，首页是「站点信息」里的首页标题和描述；后台填了 SEO 标题、描述的，用填的。想要别的，才在页头前面写一句 `{set title=… description=…}`。照这个样子新建一个 `pages/news.twig`，就能在「模型」或「栏目」里选它。',
                    'en' => 'Each page template first puts in the header `partials/header`, then its own content, and last the footer `partials/footer`. The title and description need no line of their own: `{page:title}` and `{page:description}` in the header find them. The page of an entry has "entry title — site name" and the summary of the entry, the page of a section "section name — site name" and its intro, the home page the title and description of Site info; an SEO title or description filled in in the admin wins. Only a page that wants others writes `{set title=… description=…}` before the header. Write a new `pages/news.twig` the same way and it can be chosen under Models or Sections.',
                ],
                'example' => <<<'TWIG'
                    {# pages/news.twig: the page of a news item #}
                    {include header}
                    <article class="container">
                    {include breadcrumb}
                    <h1>{content:title}</h1>
                    <p><time datetime="{content:date}">{content:date style=Y-m-d}</time></p>
                    {content:body}
                    </article>
                    {include footer}
                    TWIG,
                'search' => 'page template skeleton 页面 模板 骨架 新建 title description header footer 页头 页脚 news',
            ],
            [
                'name' => '自动转义 · Escaping',
                'code' => '|nl2br',
                'text' => [
                    'zh' => '标签输出的文字都会转义：`<`、`>`、`&` 和引号变成实体，后台填的文字弄不乱网页。图文字段和编辑器类型的标签本来就是 HTML（保存时已经过滤），原样输出，例如 `{content:details}`。多行文本要保留换行，加 `|nl2br` 把换行变成 `<br>`，例如 `{content:intro|nl2br}`。',
                    'en' => 'What a tag prints is escaped: `<`, `>`, `&` and quotes become entities, so text from the admin cannot break the page. A Rich text field and a Rich text label are HTML (filtered when saved) and print as they are, such as `{content:details}`. To keep the line breaks of a multi-line text, `|nl2br` turns them into `<br>`: `{content:intro|nl2br}`.',
                ],
                'example' => <<<'TWIG'
                    <p>{site:tagline}</p>
                    <p>{content:intro|nl2br}</p>
                    <div class="rich">{content:details}</div>
                    TWIG,
                'search' => 'escape autoescape raw nl2br html 转义 换行 图文 richtext 编辑器',
            ],
            [
                'name' => '多语言 · Languages',
                'code' => '',
                'text' => [
                    'zh' => '每个页面按「语言」里启用的每种语言各生成一次。默认语言的页面在网站根目录（`/products/`），其他语言在以代号命名的目录里（`/zh/products/`）。标签自己给出这一页语言的文字和地址，模板不用管语言；要另一种语言的值，见「公共标签」里的 `lang=`。',
                    'en' => 'Every page is built once for each language enabled on the Languages page. The default language is at the root of the site (`/products/`), every other language in a folder named after its code (`/zh/products/`). Tags give the text and addresses of the language of the page by themselves, so a template need not care; for a value in another language, see `lang=` under Page tags.',
                ],
                'example' => '',
                'search' => 'language multilingual translation 语言 多语言 翻译 默认语言 default folder 目录',
            ],
            [
                'name' => '生成失败 · Build errors',
                'code' => '',
                'text' => [
                    'zh' => '标签写错（例如 `{lsit}`、参数名不对、`{/list}` 前面没有 `{list}`、还在用旧写法 `{cms:list}`）、选的模板文件不存在、内容检查没通过、有断链，这一次生成都会停下。提示写明模板文件和行号，再说哪里不对、可以怎么写，例如 `模板 pages/item.twig 第 12 行：没有 {lsit} 这个标签，是不是 {list}？`、`{list} 没有参数 sid，可以用 scode、model、order、featured、page、start、num、as`、`{cms:list} 要改成 {list}，标签前面不再写 cms:`。网上的网站保持原样，直到下一次生成成功；原因在仪表盘的生成报告里。',
                    'en' => 'A wrong tag (such as `{lsit}`, a parameter it does not have, a `{/list}` without its `{list}`, or the old `{cms:list}`), a missing template file, a failed content check or a broken link stops the build. The message names the template file and the line, then what is wrong and what would work: that there is no tag `{lsit}` and `{list}` may be meant, that `{list}` has no parameter sid and takes scode, model, order, start, num or as, or that `{cms:list}` is now `{list}`. The live site stays as it was until a build succeeds; the reason is in the report on the Dashboard.',
                ],
                'example' => '',
                'search' => 'error 错误 失败 build 生成 line 行号 report 报告 仪表盘 dashboard 打错 typo 旧写法 cms:',
            ],
            [
                'name' => '断链检查 · Link check',
                'code' => 'href="/…"  src="/…"  href="#…"',
                'text' => [
                    'zh' => '生成后，每个网页里以 `/` 或 `#` 开头的 `href` 和 `src` 都要检查：必须指向这次生成的页面、模板 `assets/` 里的文件或上传的图片，`#名字` 必须对上那个页面里的一个 `id`，否则生成失败（「有断链」）。站内地址请用标签给的，例如 `{nav}` 里的 `[link]`、`{pics}` 里的 `[src]`、`{lang:home}`，或以 `/` 开头的路径，例如 `/assets/…`；站外网址、`mailto:` 和 `tel:` 不检查。样式文件（.css）里写 `url(/assets/…)` 也算断链，那里要写相对地址，例如 `url(../img/bg.webp)`。',
                    'en' => 'After the pages are rendered, every `href` and `src` that starts with `/` or `#` is checked: it must reach a page of this build, a file in `assets/` of the theme or an uploaded picture, and `#name` must match an `id` on that page, or the build stops with a list of the broken links. Take addresses on the site from tags, such as `[link]` in `{nav}`, `[src]` in `{pics}` or `{lang:home}`, or write paths that start with `/`, like `/assets/…`; outside addresses, `mailto:` and `tel:` are not checked. `url(/assets/…)` in a style sheet (.css) is a broken link too: write the address from the file itself there, such as `url(../img/bg.webp)`.',
                ],
                'example' => <<<'TWIG'
                    <a href="{lang:home}#inquiry">{label:nav.inquiry}</a>
                    <img src="/assets/img/mili-face.png" alt="MILICMS">
                    TWIG,
                'search' => 'broken link 断链 href src id anchor 锚点 链接',
            ],
            [
                'name' => '静态网站 · Static site',
                'code' => '',
                'text' => [
                    'zh' => '生成的结果都是静态文件：HTML、样式、脚本、图片、字体、附件，以及 `sitemap.xml` 和 `robots.txt`；网站上不运行 PHP，也没有数据库。改动要等下一次生成才上线：改好以后点后台顶部的「生成全站」，或者在「配置 › 基础配置」里设成保存以后自动生成。站点地图和 robots.txt 由系统写，模板不用管。',
                    'en' => 'A build gives static files: HTML, styles, scripts, images, fonts, attachments, `sitemap.xml` and `robots.txt`; the site runs no PHP and has no database. A change goes online with the next build: when you click “Build site” at the top of the admin, or after every save if Settings › General says so. The sitemap and robots.txt are written by the system, not by the theme.',
                ],
                'example' => '',
                'search' => 'static html 静态 发布 publish sitemap robots 自动生成',
            ],
            [
                'name' => '关闭网站和 404 页 · Closing the site, the 404 page',
                'code' => 'html/closed.html  html/404.html',
                'text' => [
                    'zh' => '「站点 › 站点信息」最上面的「网站状态」有一个开关。拨到关闭，下面展开「关站提示」，每种语言可以写一段话（最多 500 字，空着时用系统自带的一句），点保存就生效，不用生成全站：网站的每个网址都变成关站页，后台照常使用，改内容、生成全站都可以，重新开启以后访客看到的就是最新的。关站页的状态码是 503，搜索引擎知道网站只是暂时关闭，不会因此删掉收录的网页；表单留言和访客统计的地址还在，申请 HTTPS 证书用的 `/.well-known/` 也照常。没有的网址显示 404 页，状态码是 404。两个页面由系统画好，按访客的语言显示，跟随系统的深色和浅色，不属于哪一套模板，模板不用写；开关旁边的「看关站页」「看 404 页」可以先看样子。两个页面都有很多小动画；访客的电脑设了「减少动态效果」时只留下安静的几处，图右下角的按钮可以随时播放或暂停。',
                    'en' => 'Site status, at the top of Site › Site info, is a switch. Turn it off and Message on the closed page unfolds below it, a text for each language (500 characters at most; empty, the system\'s own sentence shows). It takes effect when you save, without a build: every address of the site becomes the closed page, while the admin works as always. You can edit and build, and visitors see the latest once the site is open again. The closed page answers with 503, which tells search engines that the site is closed only for now, so they keep its pages; the addresses of the forms and the statistics stay, and so does `/.well-known/`, through which HTTPS certificates are issued. An address that does not exist shows the 404 page, with the status 404. Both pages come with the system, in the language of the visitor and in dark or light as their device is set; they belong to no theme, and a theme need not write them. See the closed page and See the 404 page, beside the switch, show them beforehand. Both are full of small animations; for a visitor whose device asks for less motion only a few calm ones run, and the button at the bottom right of the picture plays or pauses them at any time.',
                ],
                'example' => '',
                'search' => 'close closed open maintenance 503 404 not found site status 网站状态 关闭网站 开启网站 关站 关站提示 关站页 维护 找不到页面 没有这个页面 closed.html 404.html',
            ],
            [
                'name' => '受保护的名字 · Protected names',
                'code' => '{list products}  model=news  {content:photos}  {form feedback}',
                'text' => [
                    'zh' => '模板里写出来的名字，后台会保护起来，免得生成失败：`{list products}`、`{sort products}`、`{nav products}`、`parent=products` 写到的栏目（`{sort:link products}` 这样的也算）不能改网址名、不能删除；`model=` 写到的模型，`{content:名字}`、`{list}` 里的 `[名字]`、`{pics 名字}` 写到的字段，`{form 代号}` 写到的表单（`{include custom-form code=feedback}` 传给片段的也算），都不能删除；这样的字段不能改代号、类型和语言设置，这样的表单不能改代号。系统在主题的所有 .twig 文件里找这些名字。标签不受保护，都可以删除：删除以后网页上显示它的代号，其他内容照常生成。',
                    'en' => 'Names a template writes out are protected in the admin, so the build keeps working: a section named by `{list products}`, `{sort products}`, `{nav products}` or `parent=products` (`{sort:link products}` too) cannot change its URL name or be deleted; a model named by `model=`, a field named by `{content:name}`, by `[name]` in a `{list}` or by `{pics name}` and a form named by `{form code}` (also when passed to a piece, as in `{include custom-form code=feedback}`) cannot be deleted; such a field keeps its code, type and language setting, and such a form keeps its code. The admin looks for these names in every .twig file of the theme. Labels are not protected: any of them may be deleted, and the page then shows its name while everything else is built as before.',
                ],
                'example' => '',
                'search' => 'locked protected rename delete 保护 不能删除 不能改 锁定 网址名 代号',
            ],
        ],
    ],
    [
        'id' => 'ai',
        'title' => ['zh' => '给 AI 的速查', 'en' => 'Cheat sheet for AI'],
        'intro' => [
            'zh' => '让 AI 做模板，先读这一节：规矩、够用的标签、每种页面怎么写、怎么检查。后面各节是每个标签的完整说明，要用时再查。最省事的做法是从下面的配方改起：每条配方都是一个完整的文件，只用这里列出的标签，照文件名存好，加上 `theme.json`、样式和网站图标，就是一套最简单的主题。',
            'en' => 'To have an AI make a theme, read this part first: the rules, the tags that are enough, how each kind of page is written and how to check. The parts after it describe every tag in full; look there when you need one. The easiest way is to start from the recipes below: each is a whole file and uses only the tags listed here; save them under their names, add `theme.json`, the styles and the site icon, and you have the simplest theme.',
        ],
        'items' => [
            [
                'name' => '规矩 · Rules',
                'code' => '',
                'text' => [
                    'zh' => implode("\n", [
                        '1. 只写 cms 标签（`{…}` 和 `[…]`）；标签做不到的才写 Twig（见「Twig 进阶」）。不要发明标签，也不要用旧写法 `{cms:…}`：打错的标签词会让生成失败。',
                        '2. 标签只用下面「够用的标签」里的那些；别的标签要用时，再查它自己的那一节。',
                        '3. 名字以本站为准：栏目的网址名、模型和字段的代号、标签和站点信息的代号，都列在手册的最后（后台「开发手册」页的后几节，Markdown 版的「本站的名字」）。通用的模板不要写死名字：用 `{nav}`、当前栏目的 `{list}`、`{field type=… filled}` 这样适合任何网站的写法。写了本站没有的栏目、模型或字段，生成会失败；写了没有的标签，页面上显示它的代号。',
                        '4. 页面上的字不要写死在模板里：网站的文字用 `{site:代号}`（后台「站点 › 站点信息」，每种语言各填一份），按钮、提示这样的界面文字用 `{label:代号}`（主题自带的 `lang/语言代号.json`，或后台「扩展 › 标签」）。这样多一种语言，模板不用改。',
                        '5. 站内的地址用标签给的：列表里的 `[link]`、`[src]`，还有 `{lang:home}`、`{sort:link}`；自己写的站内地址以 `/` 开头。链到页面里的一块用 `#名字`，那一块要有 `id="名字"`，否则断链检查不通过。',
                        '6. 每个页面模板以 `{include header}` 开头，以 `{include footer}` 结尾；标题和描述自己会取，不用写。',
                        '7. 每张 `<img>` 里写 `{lazy}`；多行文本用 `|nl2br`；图文字段原样输出，不要再转义。',
                        '8. 做完运行 `php mili/tools/check-theme.php 主题名 --fresh`，出现 `OK` 才算做完（见「检查」）。',
                    ]),
                    'en' => implode("\n", [
                        '1. Write only cms tags (`{…}` and `[…]`); write Twig only where a tag cannot do it (see Twig, advanced). Do not invent tags and do not use the old `{cms:…}`: a slip of a tag word stops the build.',
                        '2. Use only the tags under "The tags that are enough" below; when you need another, look it up in its own part.',
                        '3. Names are those of this site: the URL names of sections, the codes of models and fields, the codes of labels and of site info. They are listed at the end of the manual (the last parts of the Developer manual page, and "The names of this site" in the Markdown). Do not write names into a generic template: use `{nav}`, the `{list}` of the current section and `{field type=… filled}`, which fit any site. A section, model or field the site does not have stops the build; a label it does not have shows its code on the page.',
                        '4. Do not write the words of the page into the template: the words of the site come from `{site:code}` (Site › Site info in the admin, one text for each language), and interface words such as buttons and hints from `{label:code}` (the `lang/language-code.json` of the theme, or Extensions › Labels in the admin). A new language then needs no change to the templates.',
                        '5. Take addresses on the site from tags: `[link]` and `[src]` in lists, `{lang:home}`, `{sort:link}`; a path you write yourself starts with `/`. To link to a part of a page use `#name` and give that part `id="name"`, or the link check stops the build.',
                        '6. Every page template starts with `{include header}` and ends with `{include footer}`; its title and description are found without a line of their own.',
                        '7. Write `{lazy}` in every `<img>`; use `|nl2br` for multi-line text; print a rich text field as it is, without escaping.',
                        '8. When done, run `php mili/tools/check-theme.php theme-name --fresh`; the work is done when it says `OK` (see Checking).',
                    ]),
                ],
                'example' => '',
                'search' => 'rules ai 规矩 规则 给 AI 注意 名字 站点信息 标签 写死 lang 界面文字 断链 lazy nl2br check-theme 检查',
            ],
            [
                'name' => '够用的标签 · The tags that are enough',
                'code' => '',
                'text' => [
                    'zh' => implode("\n", [
                        '一套主题用下面这些就够了，后面的配方就只用它们。',
                        '',
                        '值：`{site:代号}` 站点信息；`{label:代号}` 界面文字；`{page:name}` 这一页的名称（内容的标题，没有就是栏目的名称），`{page:title}`、`{page:description}`、`{page:keywords}`、`{page:image}` 网页的标题、描述、关键词和分享图片（自己会取，`{set}` 可以改），`{page:year}` 年份，`{set}` 设的名字也用 `{page:名字}` 取；`{sort:name}`、`{sort:intro}`、`{sort:scode}` 这一页所在的栏目；`{content:title}`、`{content:date}`、`{content:summary}`、`{content:字段代号}` 这一页的内容；`{lang:home}`、`{lang:url}`、`{lang:html_lang}` 这一页的语言；`{page:position}` 整条面包屑；`{page:schema}` 页头里给搜索引擎的结构化数据。',
                        '',
                        '列表（写成 `{类 参数}…{/类}`，每一项输出一次，一项也没有时输出 `{else}` 后面的；一项的值写成 `[名字]`，永远是最里面那个列表的）：`{nav}` 导航菜单，`{nav [scode]}` 写在它里面就是下一级菜单；`{sort parent=…}` 下一级栏目；`{list}` 这个栏目的内容，`{list 网址名}` 指定栏目的内容；`{pics}` 内容的图片；`{field}` 内容的字段；`{lang}` 各种语言；`{link 分组}` 友情链接。列表套列表时，外面那层的值写上它的类：`[nav:name]`；放在列表里的片段（`{include}`）里也要这样写全。两项之间要分隔时写 `sep=`，例如 `{nav sep=" | "}`。',
                        '',
                        '空的不用判断：一个元素里的值都是空的，整个元素自动不输出，例如 `<p>传真：{site:fax}</p>`、`<a href="https://beian.miit.gov.cn/">{site:icp}</a>`、`<img src="[cover]" alt="">`，还有包着列表的 `<ul>`（列表一项也没有时）。`{if}` 留给真正的条件。',
                        '',
                        '结构：`{set}`、`{include}`、`{else}`、`{if 条件}…{/if}`（例如 `{if [active]}`、`{if [i]=1}`）、`{lazy}`。',
                        '',
                        '分页和搜索：栏目页上 `{list num=每页几条 page}` 把内容分成几页，列表后面用 `{page:count}`、`{page:pre}`、`{page:next}`、`{page:numbar}` 写分页条；主题有 `pages/search.twig` 就有站内搜索，搜索框提交到 `{search:link}`，搜索页加载 `{search:index}` 和 `{search:script}`。',
                        '',
                        '访客统计：页脚的 `</body>` 前面放 `{visit:code}`，每个页面打开时向网站自己的 `/visit.php` 报告一次（后台「配置 › 统计」可以关掉，或者换一个统计地址）。',
                        '',
                        '别的（`{slide}`、`{form}`、`{content}` 列表、Twig）等真的需要时再用，见后面各节。',
                    ]),
                    'en' => implode("\n", [
                        'A theme needs no more than these; the recipes that follow use only them.',
                        '',
                        'Values: `{site:code}` site info; `{label:code}` interface words; `{page:name}` what the page is called (the title of its entry, else the name of its section), `{page:title}`, `{page:description}`, `{page:keywords}` and `{page:image}` the title, description, keywords and share image of the page (found without a line of their own; `{set}` gives others), `{page:year}` the year, and what `{set}` names is read the same way; `{sort:name}`, `{sort:intro}` and `{sort:scode}` the section of the page; `{content:title}`, `{content:date}`, `{content:summary}` and `{content:field-code}` the content of the page; `{lang:home}`, `{lang:url}` and `{lang:html_lang}` the language of the page; `{page:position}` the whole breadcrumb; `{page:schema}` the structured data for search engines, in the head.',
                        '',
                        'Lists (written `{kind parameters}…{/kind}`, printing once for each item, or what follows `{else}` when there are none; a value of an item is written `[name]` and is always of the innermost list): `{nav}` the menu, and `{nav [scode]}` in it the level below; `{sort parent=…}` the sections below one; `{list}` the entries of the section of the page, `{list url-name}` those of a given section; `{pics}` the photos of an entry; `{field}` the fields of an entry; `{lang}` the languages; `{link group}` links. In a list inside a list, a value of the outer one is written with its kind: `[nav:name]`; so is every value in a piece (`{include}`) put into a list. Something between two items is written `sep=`, such as `{nav sep=" | "}`.',
                        '',
                        'Empty needs no check: an element whose values are all empty is left out by itself, such as `<p>Fax: {site:fax}</p>`, `<a href="https://beian.miit.gov.cn/">{site:icp}</a>` or `<img src="[cover]" alt="">`, and a `<ul>` around a list that has no items. `{if}` is for real conditions.',
                        '',
                        'Structure: `{set}`, `{include}`, `{else}`, `{if condition}…{/if}` (such as `{if [active]}` or `{if [i]=1}`) and `{lazy}`.',
                        '',
                        'Pages and search: on a section page `{list num=per-page page}` splits the entries into pages, and after the list `{page:count}`, `{page:pre}`, `{page:next}` and `{page:numbar}` make the page bar; a theme with `pages/search.twig` has a site search: the search box goes to `{search:link}`, and the search page loads `{search:index}` and `{search:script}`.',
                        '',
                        'Visitor statistics: put `{visit:code}` in the footer before `</body>`; each page reports its visit to the site\'s own `/visit.php` when it opens (Settings › Statistics in the admin turns this off or sets another statistics address).',
                        '',
                        'Anything else (`{slide}`, `{form}`, the `{content}` list, Twig) only when it is really needed: see the parts after this one.',
                    ]),
                ],
                'example' => '',
                'search' => 'tags minimal subset 标签 够用 最少 常用 清单 cheat sheet 速查 分页 搜索 访客统计 visit',
                'tags' => true,
            ],
            [
                'name' => '一套主题的文件 · The files of a theme',
                'code' => 'template/…/',
                'text' => [
                    'zh' => '`theme.json` 是主题的名片，可以带初始内容和页面模板的名字（`pages`），见「模板文件」里的 `theme.json`。`pages/` 里有四个页面必须有：`home.twig` 首页，`list.twig` 栏目页，`item.twig` 内容页，`page.twig` 单页；可以没有的有 `newslist.twig` 新闻列表和 `news.twig` 新闻详情（没有时新闻用 list 和 item），还有 `search.twig` 搜索页，有它网站就有站内搜索。`partials/` 是几个页面共用的片段，配方里有 `header`、`footer`、`breadcrumb` 和 `entry-fields`。`assets/` 放样式、脚本和图片，其中 `assets/img/favicon.ico` 必须有。`lang/语言代号.json` 是界面文字，写成 `{"nav.home": "Home"}`，每种语言一个文件；少了的先用默认语言的，生成时给出提示。做一套新主题的步骤见下面的「做一套新主题」。做好以后在后台「站点 › 模板」页点「导入模板」（或者用 FTP 放进 `template/`），再在那里导入初始内容、换用。',
                    'en' => '`theme.json` is the card of the theme and may bring starter content and names for its page templates (`pages`): see `theme.json` under Template files. `pages/` must have four pages: `home.twig` the home page, `list.twig` a section, `item.twig` an entry and `page.twig` a single page. Optional: `newslist.twig`, the news list, and `news.twig`, a news entry (without them the news use list and item), and `search.twig`, the search page: with it the site has a search. `partials/` holds the pieces several pages share: the recipes have `header`, `footer`, `breadcrumb` and `entry-fields`. `assets/` holds styles, scripts and images, and `assets/img/favicon.ico` must exist. `lang/language-code.json` has the interface words, written `{"nav.home": "Home"}`, one file for each language; a missing one uses the words of the default language, with a hint when the site is built. The steps are under Making a new theme below. When it is done, click Import a theme under Site › Template in the admin (or put it into `template/` by FTP), then import its starter content and switch to it there.',
                ],
                'example' => '',
                'search' => 'theme files folder 主题 文件 文件夹 pages partials assets lang theme.json favicon search.twig',
            ],
            [
                'name' => '配方：首页 · Recipe: home page',
                'code' => 'pages/home.twig',
                'text' => [
                    'zh' => '首页没有栏目也没有内容，所以只用站点信息和菜单：标题和标语是 `{site:…}`，每个栏目一张卡片是 `{nav}`，不管网站有什么栏目都能生成。首页上没有自己页面的栏目，链接是 `/#代号`，所以卡片要有 `id="[scode]"`。要在首页放内容列表，写 `{list model=代号 num=6}`，这个模型本站必须有。',
                    'en' => 'The home page has no section and no entry, so it uses only the site info and the menu: the title and tagline are `{site:…}` and a card for each section is `{nav}`, which builds whatever sections the site has. A section without a page of its own is linked as `/#code` on the home page, so its card has `id="[scode]"`. To list entries on the home page, write `{list model=code num=6}`; the site must have that model.',
                ],
                'example' => <<<'TWIG'
                    {include header}
                    <section class="hero"><div class="wrap">
                    <h1>{site:title}</h1>
                    <p>{site:tagline}</p>
                    </div></section>
                    <section class="block"><div class="wrap">
                    <ul class="cards">
                    {nav}
                    <li class="card" id="[scode]"><a href="[link]">
                    <img src="[cover]" alt="" {lazy}>
                    <h2>[name]</h2>
                    <p>[intro]</p>
                    </a></li>
                    {else}
                    <li class="soon">{label:common.soon}</li>
                    {/nav}
                    </ul>
                    </div></section>
                    {include footer}
                    TWIG,
                'search' => 'recipe home page 首页 配方 nav 卡片 cards hero site title tagline',
                'file' => 'pages/home.twig',
            ],
            [
                'name' => '配方：栏目页 · Recipe: section page',
                'code' => 'pages/list.twig',
                'text' => [
                    'zh' => '对任何模型都能用的栏目页：栏目名和简介，下一级栏目的链接，然后是栏目里的内容（`{list}` 后面不写栏目，就是这一页栏目和它下面各级栏目的内容），每页 12 条，下面是分页条，只有一页时不显示。下一级栏目没有自己的页面时，链接是 `#代号`，所以每个 `<li>` 要有 `id="[scode]"`。没有下一级栏目时那个 `<ul>` 自动不输出，没有封面、日期、摘要的那一行也一样，不用写 `{if}`；一条内容也没有时输出 `{else}` 后面的「即将推出」。',
                    'en' => 'A section page that works for any model: the name and intro of the section, links to the sections below it, then its entries (`{list}` without a section gives those of the section of the page and of every section below it), twelve to a page with the page bar under them, shown only when there is more than one page. A section below that has no page of its own is linked as `#code`, so every `<li>` has `id="[scode]"`. Without sections below, that `<ul>` is left out by itself, and so is a line without its cover, date or summary: no `{if}` is needed; with no entry at all, what follows `{else}` (coming soon) is printed.',
                ],
                'example' => <<<'TWIG'
                    {include header}
                    <div class="wrap">
                    {include breadcrumb}
                    <h1>{sort:name}</h1>
                    <p class="intro">{sort:intro}</p>
                    <ul class="chips">
                    {sort parent={sort:scode}}
                    <li id="[scode]"><a href="[link]">[name]</a></li>
                    {/sort}
                    </ul>
                    <ul class="cards">
                    {list order=date num=12 page}
                    <li class="card"><a href="[link]">
                    <img src="[cover]" alt="" {lazy}>
                    <h2>[title]</h2>
                    <time datetime="[date]">[date]</time>
                    <p>[summary]</p>
                    </a></li>
                    {else}
                    <li class="soon">{label:common.soon}</li>
                    {/list}
                    </ul>
                    {if {page:count} > 1}
                    <nav class="pagebar" aria-label="{label:page.nav}">
                    <a href="{page:pre}" rel="prev">{label:page.prev}</a>
                    {page:numbar}
                    <a href="{page:next}" rel="next">{label:page.next}</a>
                    </nav>
                    {/if}
                    </div>
                    {include footer}
                    TWIG,
                'search' => 'recipe section list page 栏目页 列表页 配方 breadcrumb sort list cards 下一级 分页 pagebar',
                'file' => 'pages/list.twig',
            ],
            [
                'name' => '配方：内容页 · Recipe: entry page',
                'code' => 'pages/item.twig',
                'text' => [
                    'zh' => '对任何列表模型都能用的内容页：标题、日期，然后 `{include entry-fields}` 列出填了的字段，不用写字段代号。页面的描述是内容的 `summary`（第一个多行文本），没有就用栏目的简介。',
                    'en' => 'An entry page that works for any list model: the title and date, then `{include entry-fields}` for the fields that are filled in, so no field code is written. The description of the page is the `summary` of the entry (its first multi-line text), else the intro of its section.',
                ],
                'example' => <<<'TWIG'
                    {include header}
                    <article class="wrap">
                    {include breadcrumb}
                    <h1>{content:title}</h1>
                    <p class="intro">{content:date}</p>
                    {include entry-fields}
                    </article>
                    {include footer}
                    TWIG,
                'search' => 'recipe entry item page 内容页 详情页 配方 entry-fields title date',
                'file' => 'pages/item.twig',
            ],
            [
                'name' => '配方：单页 · Recipe: single page',
                'code' => 'pages/page.twig',
                'text' => [
                    'zh' => '单页（模型是「单页」的栏目，例如关于我们）：页面的名字用内容的标题，没填就用栏目名，然后同样 `{include entry-fields}`。',
                    'en' => 'A single page (a section whose model is a single page, such as About us): its name is the title of the content, else the name of the section, then `{include entry-fields}` as well.',
                ],
                'example' => <<<'TWIG'
                    {include header}
                    <article class="wrap">
                    {include breadcrumb}
                    <h1>{page:name}</h1>
                    {if {content:link}='' || {content:link}={sort:link}}
                    <p class="intro">{sort:intro}</p>
                    {/if}
                    {include entry-fields}
                    </article>
                    {include footer}
                    TWIG,
                'search' => 'recipe single page 单页 配方 about 关于我们 entry-fields',
                'file' => 'pages/page.twig',
            ],
            [
                'name' => '配方：搜索页 · Recipe: search page',
                'code' => 'pages/search.twig',
                'text' => [
                    'zh' => '主题有这个文件，网站就有站内搜索：每种语言一个搜索页（`/search/`、`/zh/search/` …），不进 sitemap。搜索在访客的浏览器里进行，不需要 PHP：`{search:index}` 是这种语言所有已发布的内容和单页，`{search:script}` 读地址里的 `?q=`，把含有每个词的页面列进 `[data-search-results]`，`[data-search-count]` 显示 `data-some`（`{n}` 换成找到几个）或 `data-none`。',
                    'en' => 'With this file the site has a search: a search page in each language (`/search/`, `/zh/search/` …), not in the sitemap. The search runs in the browser of the visitor and needs no PHP: `{search:index}` is every published entry and single page of the language, and `{search:script}` reads `?q=` from the address and lists the pages that have every word in `[data-search-results]`; `[data-search-count]` shows `data-some` (with `{n}` the number found) or `data-none`.',
                ],
                'example' => <<<'TWIG'
                    {set name={label:search.title}}
                    {include header}
                    <div class="wrap">
                    <h1>{page:name}</h1>
                    <form class="search" data-search action="{search:link}" role="search">
                    <input type="search" name="q" aria-label="{label:search.title}" placeholder="{label:search.placeholder}">
                    <button>{label:search.button}</button>
                    </form>
                    <p class="intro" data-search-count data-none="{label:search.none}" data-some="{label:search.some}"></p>
                    <ul class="results" data-search-results></ul>
                    </div>
                    <script src="{search:index}" defer></script>
                    <script src="{search:script}" defer></script>
                    {include footer}
                    TWIG,
                'search' => 'recipe search page 搜索页 站内搜索 配方 q data-search results',
                'file' => 'pages/search.twig',
            ],
            [
                'name' => '配方：页头 · Recipe: header',
                'code' => 'partials/header.twig',
                'text' => [
                    'zh' => '从 `<!doctype html>` 到 `<main>`：`{page:title}` 和 `{page:description}` 自己会取这一页的标题和描述（栏目或内容在后台填了 SEO 标题、描述时用填的）；`{page:keywords}` 是这一页的关键词，`{page:image}` 是分享图片的完整网址；三个 `{site:verify.…}` 是「站点信息 › 搜索引擎验证」填的 Google、必应和百度的验证代码，没填的那行不输出；`{lang}` 给每种语言写一个 hreflang，`{lang:url}` 是规范网址；`{page:schema}` 是给搜索引擎的结构化数据；`{nav}` 是菜单，`{if [active]}` 标出这一页所在的栏目；然后是搜索框，提交到搜索页 `{search:link}`；最后是语言切换。样式是 `/assets/css/site.css`。',
                    'en' => 'From `<!doctype html>` to `<main>`: `{page:title}` and `{page:description}` find the title and description of the page (the SEO ones filled in for the section or the entry in the admin win); `{page:keywords}` are the keywords of the page and `{page:image}` the whole address of its share image; the three `{site:verify.…}` are the codes of Google, Bing and Baidu filled in under Site info › Search engine verification, and a line without one is left out; `{lang}` writes an hreflang for each language and `{lang:url}` is the canonical address; `{page:schema}` is the structured data for search engines; `{nav}` is the menu, with `{if [active]}` marking the section of the page; then the search box, which goes to the search page `{search:link}`; last come the language links. The style is `/assets/css/site.css`.',
                ],
                'example' => <<<'TWIG'
                    <!doctype html>
                    <html lang="{lang:html_lang}">
                    <head>
                    <meta charset="utf-8">
                    <meta name="viewport" content="width=device-width, initial-scale=1">
                    <title>{page:title}</title>
                    <meta name="description" content="{page:description}">
                    <meta name="keywords" content="{page:keywords}">
                    <meta property="og:image" content="{page:image}">
                    <meta name="google-site-verification" content="{site:verify.google}">
                    <meta name="msvalidate.01" content="{site:verify.bing}">
                    <meta name="baidu-site-verification" content="{site:verify.baidu}">
                    <link rel="canonical" href="{lang:url}">
                    {lang}
                    <link rel="alternate" hreflang="[hreflang]" href="[url]">
                    {/lang}
                    {page:schema}
                    <link rel="icon" href="/favicon.ico" sizes="any">
                    <link rel="stylesheet" href="/assets/css/site.css">
                    </head>
                    <body>
                    <a class="skip" href="#main">{label:nav.skip}</a>
                    <header class="site-header"><div class="wrap">
                    <a class="brand" href="{lang:home}">{site:title}</a>
                    <nav aria-label="{label:nav.menu}"><ul>
                    <li><a href="{lang:home}">{label:nav.home}</a></li>
                    {nav}
                    <li><a href="[link]"{if [active]} aria-current="page"{/if}>[name]</a></li>
                    {/nav}
                    </ul></nav>
                    <form class="site-search" action="{search:link}" role="search">
                    <input type="search" name="q" aria-label="{label:search.title}" placeholder="{label:search.placeholder}">
                    <button>{label:search.button}</button>
                    </form>
                    <ul class="langs" aria-label="{label:nav.language}">
                    {lang}
                    <li><a href="[link]" hreflang="[hreflang]" lang="[html_lang]"{if [active]} aria-current="true"{/if}>[short]</a></li>
                    {/lang}
                    </ul>
                    </div></header>
                    <main id="main">
                    TWIG,
                'search' => 'recipe header head 页头 配方 doctype hreflang canonical schema nav lang menu 菜单 语言切换 搜索框 结构化数据',
                'file' => 'partials/header.twig',
            ],
            [
                'name' => '配方：页脚 · Recipe: footer',
                'code' => 'partials/footer.twig',
                'text' => [
                    'zh' => '从 `</main>` 到 `</html>`：版权行用 `{page:year}` 和站点信息，备案号 `{site:icp}` 没填时它的链接自动不输出；友情链接是 `{link footer}`（分组 footer 在后台「扩展 › 友情链接」里；没有链接时整个 `<ul>` 都不输出）；`</body>` 前面的 `{visit:code}` 向后台报告访问（访客统计）。',
                    'en' => 'From `</main>` to `</html>`: the copyright line uses `{page:year}` and the site info, and the link of the ICP number `{site:icp}` is left out while it is empty; the links are `{link footer}` (the group footer under Extensions › Links in the admin; with no links the whole `<ul>` is left out); `{visit:code}` before `</body>` reports the visit to the admin (visitor statistics).',
                ],
                'example' => <<<'TWIG'
                    </main>
                    <footer class="site-footer"><div class="wrap">
                    <p>© {page:year} {site:company} {site:copyright} <a href="https://beian.miit.gov.cn/" target="_blank" rel="noopener">{site:icp}</a></p>
                    <ul class="links">
                    {link footer}
                    <li><a href="[link]"{if [external]} target="_blank" rel="noopener"{/if}>[name]</a></li>
                    {/link}
                    </ul>
                    </div></footer>
                    {visit:code}</body>
                    </html>
                    TWIG,
                'search' => 'recipe footer 页脚 配方 copyright 版权 link 友情链接 year visit 访客统计',
                'file' => 'partials/footer.twig',
            ],
            [
                'name' => '配方：面包屑 · Recipe: breadcrumb',
                'code' => 'partials/breadcrumb.twig',
                'text' => [
                    'zh' => '一个标签就是整条面包屑：首页、这一页上面各级栏目、这一页自己（没有链接，是 `<span aria-current="page">`）。`home=` 写首页这一项的名字（用界面文字，不写是「首页」或 Home），`sep=` 写两项之间的文字（不写是 ` > `）。要自己排版时用 `{position}…{/position}` 列表。',
                    'en' => 'One tag is the whole breadcrumb: home, the sections above the page, then the page itself (no link: a `<span aria-current="page">`). `home=` is the name of the home item (an interface word; 首页 or Home when left out), `sep=` the text between two items (` > ` when left out). For markup of your own use the `{position}…{/position}` list.',
                ],
                'example' => <<<'TWIG'
                    <nav class="breadcrumb" aria-label="{label:nav.breadcrumb}">{page:position sep=" › " home={label:nav.home}}</nav>
                    TWIG,
                'search' => 'recipe breadcrumb position 面包屑 配方 路径 home',
                'file' => 'partials/breadcrumb.twig',
            ],
            [
                'name' => '配方：内容的字段 · Recipe: the fields of an entry',
                'code' => 'partials/entry-fields.twig',
                'text' => [
                    'zh' => '一条内容的所有字段：图片用 `{pics}`；多行文本和图文用 `{field type=textarea,richtext filled}`，有字段名就写成小标题（没有名字时 `<h2>` 自动不输出）；单行文本、数字、日期、链接和单选用 `{field type=text,number,date,url,select filled}`，排成一张表。`filled` 只要填了的。没有图片、没有这样的字段时，包着它们的 `<div>` 和 `<table>` 自动不输出。这样以后加一个字段，模板不用改。',
                    'en' => 'Every field of an entry: the photos with `{pics}`; multi-line texts and rich texts with `{field type=textarea,richtext filled}`, each under its name as a heading (the `<h2>` is left out for a field without a name); single-line texts, numbers, dates, links and choices with `{field type=text,number,date,url,select filled}`, in a table. `filled` leaves out the empty ones. Without photos or such fields, the `<div>` and the `<table>` around them are left out by themselves. A field added later needs no change to the template.',
                ],
                'example' => <<<'TWIG'
                    <div class="photos">
                    {pics}
                    <img src="[src]" alt="" {lazy}>
                    {/pics}
                    </div>
                    {field type=textarea,richtext filled}
                    <section class="text">
                    <h2>[label]</h2>
                    {# rich text was filtered when it was saved in the admin, so it is printed as it is #}
                    {if [type]='richtext'}
                    [value]
                    {else}
                    <p>[value|nl2br]</p>
                    {/if}
                    </section>
                    {/field}
                    <table class="values"><tbody>
                    {field type=text,number,date,url,select filled}
                    <tr><th scope="row">[label]</th><td>{if [type]='url'}<a href="[value]">[value]</a>{else}[value]{/if}</td></tr>
                    {/field}
                    </tbody></table>
                    TWIG,
                'search' => 'recipe entry fields field pics 字段 配方 内容的字段 图片 表格 filled richtext textarea',
                'file' => 'partials/entry-fields.twig',
            ],
            [
                'name' => '配方：界面文字 · Recipe: interface words',
                'code' => 'lang/zh.json',
                'text' => [
                    'zh' => '上面的配方里用 `{label:…}` 取的文字。每种启用的语言一个文件，例如 `lang/zh.json`、`lang/en.json`：代号都一样，文字写成那种语言的。`{n}` 会换成数字，要保留。',
                    'en' => 'The words the recipes above take with `{label:…}`, here in Chinese. There is one file for each enabled language, such as `lang/zh.json` and `lang/en.json`: the codes are the same, the words are in that language. Keep `{n}`, it becomes a number.',
                ],
                'example' => <<<'JSON'
                    {
                        "nav.skip": "跳到正文",
                        "nav.menu": "菜单",
                        "nav.language": "语言",
                        "nav.breadcrumb": "当前位置",
                        "nav.home": "首页",
                        "common.soon": "这里还没有内容。",
                        "search.title": "搜索",
                        "search.placeholder": "搜索本站",
                        "search.button": "搜索",
                        "search.none": "没有找到。",
                        "search.some": "找到 {n} 个页面。",
                        "page.nav": "分页",
                        "page.prev": "上一页",
                        "page.next": "下一页"
                    }
                    JSON,
                'search' => 'recipe words lang json label 界面文字 语言 文字 配方 翻译',
                'file' => 'lang/zh.json',
            ],
            [
                'name' => '内容的结构 · How the content is organised',
                'code' => '',
                'text' => [
                    'zh' => implode("\n", [
                        '后台的内容是这样组织的，模板按名字去取：',
                        '',
                        '语言：每种启用的语言，页面各生成一遍。',
                        '',
                        '站点信息：代号对文字，用 `{site:代号}` 取；每种语言各一份的，在后台里是 `title.en`、`title.zh`，模板里只写 `{site:title}`。',
                        '',
                        '栏目：有上下级；每个栏目有网址名、各种语言的名称和简介、封面，属于一个模型；勾了「显示在网站导航里」的出现在 `{nav}`。',
                        '',
                        '模型：决定一种内容有哪些字段，每个字段有代号和类型：text 单行文本、textarea 多行文本、richtext 图文、number 数字、date 日期、url 链接、select 单选、switch 开关、image 一张图片、images 多张图片。种类是「列表」（很多条，例如新闻和产品，每条一个页面）或「单页」（只有一页，例如关于我们）。每个模型都有字段 `title`；新网站里有四个模型：单页 `page`（正文是字段 `content`）、产品 `product`、新闻 `news`、案例 `case`（列表页模板 cases，详情页模板 case；没有这两个文件的主题用 list 和 item）。在「模型」里新增一个列表模型，菜单「内容」下面就多一项。每页条数和列表排序也在模型里设，栏目可以另设。',
                        '',
                        '内容：属于一个栏目，有网址名、日期、状态（草稿或已发布，只生成已发布的），每种语言各一份字段值。',
                        '',
                        '标签：`{label:代号}`，界面文字。扩展：轮播图片、友情链接、自定义表单。',
                    ]),
                    'en' => implode("\n", [
                        'The content of the admin is organised like this, and a template takes it by name:',
                        '',
                        'Languages: every enabled language gets its own copy of every page.',
                        '',
                        'Site info: a code and a text, taken with `{site:code}`; one kept for each language is `title.en`, `title.zh` in the admin and just `{site:title}` in a template.',
                        '',
                        'Sections: they nest; each has a URL name, a name and an intro in each language and a cover image, and belongs to one model; those ticked Show in the site navigation appear in `{nav}`.',
                        '',
                        'Models: they decide which fields a kind of content has, each with a code and a type: text, textarea (multi-line text), richtext, number, date, url, select (single choice), switch, image (one image) and images (several). A model is a List (many entries, such as news and products, each with a page of its own) or a Single page (one page, such as About us). Every model has the field `title`; a new site has one single page model, `page`, with the fields `title` and `content`. Entries per page and the order of the list are set in the model too; a section may have its own.',
                        '',
                        'Entries: each belongs to a section and has a URL name, a date and a status (draft or published; only the published ones are built), and one value of each field for each language.',
                        '',
                        'Labels: `{label:code}`, the interface words. Extensions: slides, links and forms.',
                    ]),
                ],
                'example' => '',
                'search' => 'content model structure 内容 结构 数据 模型 栏目 字段 语言 站点信息 标签 data section field entry language',
            ],
            [
                'name' => '做一套新主题 · Making a new theme',
                'code' => '',
                'text' => [
                    'zh' => implode("\n", [
                        '1. 新建文件夹 `template/新名字/`（名字只用小写字母、数字、- 和 _），把上面的配方照文件名存进去，每条都是完整的文件；再放一个网站图标 `assets/img/favicon.ico`。',
                        '2. 写 `theme.json`：`name`、`version`、`description`；`pages` 给页面模板起后台里显示的名字；`starter` 里写这套主题需要的语言、站点信息、模型、栏目和示例内容（格式见「模板文件」里的 `theme.json`）。',
                        '3. 把 `pages/` 和 `partials/` 改成自己的样子，样式写在 `assets/css/site.css`（配方的页头用的就是它），界面文字写进 `lang/语言代号.json`。',
                        '4. 运行 `php mili/tools/check-theme.php 新名字 --fresh`：它在一个空网站里导入 `starter`，再用这套主题生成；通过了再往下。手上有网站的数据库时，再运行一次不带 `--fresh` 的，看这套主题能不能生成这个网站。',
                        '5. 把主题文件夹压缩成 zip，在后台「站点 › 模板」页点「导入模板」（或者用 FTP 放进网站的 `template/`）；勾上「同时导入它的初始内容」，再点「使用这个模板」。换模板时系统先试着生成一遍，不成功就保持原样并说明原因；要换回去，在同一页选原来的主题。',
                    ]),
                    'en' => implode("\n", [
                        '1. Make the folder `template/new-name/` (the name has only lowercase letters, digits, - and _) and save the recipes above in it under their names, each is a whole file; add a site icon, `assets/img/favicon.ico`.',
                        '2. Write `theme.json`: `name`, `version`, `description`; give the page templates the names the admin shows in `pages`; in `starter` write the languages, site info, models, sections and sample content the theme needs (the format is under `theme.json` in Template files).',
                        '3. Give `pages/` and `partials/` your own look, with the styles in `assets/css/site.css` (the one the header of the recipes loads) and the interface words in `lang/language-code.json`.',
                        '4. Run `php mili/tools/check-theme.php new-name --fresh`: it puts the `starter` into an empty site and builds it with the theme; go on when it passes. When you have the database of a site, run it once more without `--fresh` to see whether the theme builds that site.',
                        '5. Zip the theme folder and click Import a theme under Site › Template in the admin (or put it into `template/` of the site by FTP); tick Import its starter content too, then click Use this theme. The site is built once with the new theme first; if that fails, it stays as it was and you are told why. To go back, choose the old theme on the same page.',
                    ]),
                ],
                'example' => '',
                'search' => 'new theme steps checklist 新主题 步骤 清单 starter 初始内容 ftp 导入 模板页',
            ],
            [
                'name' => '检查 · Checking',
                'code' => 'php mili/tools/check-theme.php [主题名] [--fresh]',
                'text' => [
                    'zh' => '在项目的文件夹里运行（有 `mili/` 和 `template/` 的那一层；发布出去的网站里没有这个工具），不改动网站：用这套主题试着生成一遍，后台换模板之前做的也是这个，再把停下来的原因和提示打印出来。原因写明模板文件和行号，例如 `FAILED: 模板 pages/home.twig 第 24 行：没有 {lsit} 这个标签，是不是 {list}？`：照着改，再运行，直到出现 `OK`。不写主题名是网站现在用的主题；`--fresh` 不碰网站的数据库，在一个空网站里导入 `starter` 再生成，没有数据库、或者主题是新做的时用它。生成成功时退出码是 0，失败是 1。`Warning:` 开头的是提示，不会让生成失败，但值得看，例如主题缺少某种语言的 `lang/` 文件，或者栏目选的页面模板这套主题里没有。',
                    'en' => 'Run it in the folder of the project (the one holding `mili/` and `template/`; a published site does not have this tool); it changes nothing of the site. It builds the site once with the theme, which is also what the admin does before it switches themes, and prints what stops the build or only warns. A reason names the template file and the line, such as `FAILED: 模板 pages/home.twig 第 24 行：没有 {lsit} 这个标签，是不是 {list}？` (the messages are in Chinese): change what it says, run it again, and repeat until `OK` shows. Without a theme name it checks the theme the site uses; `--fresh` leaves the database of the site alone and builds an empty site with the `starter`, for when there is no database or the theme is new. The exit code is 0 when the build works and 1 when it does not. A line that starts with `Warning:` does not stop the build but is worth reading, for example a missing `lang/` file of a language, or a page template that a section chose and this theme does not have.',
                ],
                'example' => '',
                'search' => 'check validate test build error 检查 验证 生成 失败 警告 warning fresh check-theme 命令',
            ],
        ],
    ],
    [
        'id' => 'common',
        'title' => ['zh' => '公共标签', 'en' => 'Page tags'],
        'intro' => [
            'zh' => '在哪个页面、哪个文件里都能用：这一页的值、设值、放进片段、图片加载、注释，以及每个取值标签都能加的默认值、格式、过滤器和 `lang=`。',
            'en' => 'Tags for every page and file: the values of the page, setting a value, putting in a piece, image loading and comments, and the default, formatting, filters and `lang=` that every value tag takes.',
        ],
        'items' => [
            [
                'name' => '页面的值 · Page values',
                'code' => '{page:title}  {page:keywords}  {page:image}  {page:base_url}  {page:year}',
                'text' => [
                    'zh' => '`{page:名字}` 取这一页的值：`name`（这一页的名称：内容的标题，没有就是栏目的名称，首页是网站名称），`title` 和 `description`（网页的标题和描述，不用设就有：内容页是「内容标题 — 网站名称」和内容的摘要，栏目页是「栏目名称 — 网站名称」和栏目的简介，首页是「站点信息」里的首页标题和描述；`{set}` 可以改；栏目或内容在后台填了自己的 SEO 标题、描述时，用填的），`keywords`（这一页的关键词：内容或栏目自己填的，没有就用上级栏目的，再没有就用 `{set keywords=…}` 设的或「站点信息」里的），`image`（分享图片的完整网址：`{set image=…}` 设的，没有就用内容的第一张图片、栏目的封面或「站点信息 › 分享图片」；没填正式网址时为空），`base_url`（「站点 › 站点信息」里的正式网址，去掉末尾的 `/`，例如 `https://www.example.com`），`year`（生成时的年份，用在版权行），`route`（这一页在语言目录下的地址，首页为空，栏目页像 `products/`）；还有 `{set}` 设的名字和 `{include}` 传进片段的值。名字只能用小写字母、数字和下划线。用了没有的名字，生成会失败。',
                    'en' => '`{page:name}` gives a value of the page: `name` (what the page is called: the title of its entry, else the name of its section; on the home page the name of the site), `title` and `description` (there without being set: "entry title — site name" and the summary of the entry, "section name — site name" and the intro of the section, on the home page the title and description of Site info; `{set}` gives others, and the SEO title and description filled in for the section or the entry in the admin win), `keywords` (the keywords of the page: those of the entry or the section, else of the sections above, else those set with `{set keywords=…}` or in Site info), `image` (the whole address of the share image: the one set with `{set image=…}`, else the first photo of the entry, the cover of the section or Site info › 分享图片; empty without the site URL), `base_url` (the address from Site info without its last `/`, such as `https://www.example.com`), `year` (the year of the build, for the copyright line), `route` (the address of the page below its language folder: empty for the home page, like `products/` for a section); and the names `{set}` gives and the values `{include}` passes to a piece. A name has only lowercase letters, digits and underscores. A name the page does not have stops the build.',
                ],
                'example' => <<<'TWIG'
                    <title>{page:title}</title>
                    <meta name="description" content="{page:description}">
                    <meta name="keywords" content="{page:keywords}">
                    <meta property="og:image" content="{page:image default='{page:base_url}/assets/img/og-image.png'}">
                    <p>© {page:year} {site:siteName}</p>
                    TWIG,
                'search' => 'page title description keywords image og:image share seo base_url year route 页面 标题 描述 关键词 分享图片 网址 年份 版权',
            ],
            [
                'name' => '结构化数据 · Structured data',
                'code' => '{page:schema}',
                'text' => [
                    'zh' => '`{page:schema}` 放在 `<head>` 里，写出一段给搜索引擎看的结构化数据（JSON-LD，schema.org 的格式）。首页是公司和网站：公司名称（「公司信息」里的，没有时用网站名称）、logo、联系邮箱、电话、地址、社媒链接，以及这种语言的首页地址、网站名称和首页描述；其他页面是这一页和它的面包屑：这一页的标题、描述（SEO 描述，没填时用摘要或栏目简介）、语言、分享图片、发布日期（内容的日期）、修改日期（最后一次保存的那天，栏目页是它下面最新的一条）和所属的公司、网站，内容页和单页是 WebPage，栏目页是 CollectionPage；面包屑从网站名称到这一页。值都来自后台，空的不写；搜索页没有。里面的地址都是完整的，所以正式网址不是 http:// 或 https:// 开头时，它什么也不输出。',
                    'en' => '`{page:schema}` in the `<head>` writes what the page is, for search engines (JSON-LD in the format of schema.org). On the home page, the organisation and the site: the company name (of Company info, else the site name), the logo, contact email, phone, address and social links, and the address of the home page in its language, the site name and the home description. On any other page, the page and its breadcrumb: the title of the page, its description (the SEO description, else the summary or the intro of the section), language, share image, the day it was published (the date of the entry), the day it last changed (its last save; for a section page, the newest entry below it) and the company and site it belongs to, as a WebPage for an entry or a single page and a CollectionPage for a section; the breadcrumb goes from the site name to the page. All of it comes from the admin, and empty values are left out; the search page has none. Its addresses are whole ones, so it writes nothing while the site URL does not start with http:// or https://.',
                ],
                'example' => <<<'TWIG'
                    <link rel="canonical" href="{lang:url}">
                    {page:schema}
                    TWIG,
                'search' => 'schema json-ld jsonld structured data seo geo ai google organization website webpage collectionpage breadcrumb datepublished datemodified 结构化数据 搜索引擎 优化 公司 面包屑 发布日期 修改日期',
            ],
            [
                'name' => '设值 · Set a value',
                'code' => ['zh' => '{set 名字=值}  {set 名字}…{/set}', 'en' => '{set name=value}  {set name}…{/set}'],
                'text' => [
                    'zh' => '`{set 名字=值}` 给这一页设一个值，之后用 `{page:名字}` 取，一次可以设几个，用空格隔开。值可以是一个标签、一个数字，或单引号里的文字，文字里也能有标签。`{set 名字}…{/set}` 把中间输出的内容整段存起来，适合一段要用几次的 HTML；它空着时，包着 `{page:名字}` 的元素自动不输出。设 `name` 会连网页的标题一起换：没有栏目的页面（例如搜索页）写一句 `{set name={label:search.title}}` 就有「站内搜索 — 网站名称」这样的标题；`{set title=…}` 只换网页的标题。在列表里改了的值，列表结束后还在，但这个名字必须在列表前设好：只在列表里第一次设的名字，列表结束后就没有了。',
                    'en' => '`{set name=value}` gives the page a value, read later with `{page:name}`; several can be set at once, separated by spaces. A value is a tag, a number or text in single quotes, with tags in it if you like. `{set name}…{/set}` keeps what is printed between as one piece, handy for HTML used more than once; while it is empty, the element around `{page:name}` is left out. Setting `name` changes the title of the page with it: a page without a section, such as the search page, has a title like "Search — site name" from the one line `{set name={label:search.title}}`; `{set title=…}` changes the title alone. A value changed inside a list keeps the change after it, but only when the name was set before the list: a name first set inside a list is gone after it.',
                ],
                'example' => <<<'TWIG'
                    {set title='{sort:name} | {site:company}' description={sort:intro}}
                    {set social}<a href="{site:facebook}">Facebook</a> <a href="{site:linkedin}">LinkedIn</a>{/set}
                    <p class="follow">{page:social}</p>
                    TWIG,
                'search' => 'set variable capture 设 变量 赋值 存 一段 列表 作用域 scope',
            ],
            [
                'name' => '放进片段 · Put in a piece',
                'code' => ['zh' => '{include 名字 名字=值}', 'en' => '{include name name=value}'],
                'text' => [
                    'zh' => '把 `partials/` 里的一个文件放进来，文件名不用写 `.twig`；名字里有 `/` 时从主题文件夹算起，例如 `{include partials/home/hero}`。片段看得到这一页的所有值；后面写 `名字=值` 还能多传几个，片段里用 `{page:名字}` 取。片段放在列表里面时，片段里也能用这个列表的项，要写上列表的类，例如 `[list:title]`：片段自己的文件里看不到外面是哪个列表，只写 `[title]` 会原样显示。列表写了 `as=` 也按类写，`as=` 起的名字片段里认不得。',
                    'en' => 'Puts in a file of `partials/`, named without `.twig`; a name with a `/` starts from the theme folder instead, such as `{include partials/home/hero}`. The piece sees every value of the page; `name=value` after the name passes more, read in the piece with `{page:name}`. A piece put in inside a list can use the item of that list too, written with the kind of the list, such as `[list:title]`: the file of the piece does not show which list is around it, so `[title]` alone prints as it is. The same goes when the list has `as=`, whose name the piece does not know.',
                ],
                'example' => <<<'TWIG'
                    {include header}
                    {include custom-form code=feedback}
                    {include footer}
                    TWIG,
                'search' => 'include partial 片段 包含 header footer 页头 页脚 传值 parameter',
            ],
            [
                'name' => '图片加载 · Image loading',
                'code' => '{lazy}',
                'text' => [
                    'zh' => '写在 `<img>` 里：页面上第一张这样写的图片马上加载（`fetchpriority="high"`），其余的滚动到附近再加载（`loading="lazy" decoding="async"`）。首屏的大图和列表里的图片都写上它，不用自己判断哪张是第一张。',
                    'en' => 'Written in an `<img>`: the first image of the page written so loads at once (`fetchpriority="high"`), the others when they come near (`loading="lazy" decoding="async"`). Put it in the large image at the top and in the images of lists; which one comes first is worked out for you.',
                ],
                'example' => <<<'TWIG'
                    <img src="{site:hero default=/assets/img/hero.webp}" alt="" {lazy}>
                    {list}<img src="[cover]" alt="" {lazy}>{/list}
                    TWIG,
                'search' => 'lazy loading fetchpriority decoding 懒加载 加载 图片 首屏 第一张',
            ],
            [
                'name' => '注释 · Comments',
                'code' => '{# … #}',
                'text' => [
                    'zh' => '`{# … #}` 是注释，可以写一行或几行，不会出现在网页里。',
                    'en' => '`{# … #}` is a comment, on one line or several; it never reaches the page.',
                ],
                'example' => <<<'TWIG'
                    {# The home page: slides, product categories and the inquiry form. #}
                    TWIG,
                'search' => 'comment 注释 说明',
            ],
            [
                'name' => '默认值 · Default',
                'code' => 'default=',
                'text' => [
                    'zh' => '取值的标签（`{…:…}` 和 `[…:…]`）都能加 `default=`：值为空时用它，可以是文字，也可以是标签。',
                    'en' => 'Every value tag (`{…:…}` and `[…:…]`) takes `default=`, used when the value is empty: text, or another tag.',
                ],
                'example' => <<<'TWIG'
                    <img src="{site:hero default=/assets/img/hero.webp}" alt="">
                    {set description={content:summary default={sort:intro}}}
                    TWIG,
                'search' => 'default empty fallback 默认值 为空 空着 备用',
            ],
            [
                'name' => '格式 · Formatting',
                'code' => 'style=  len=  more=  drophtml',
                'text' => [
                    'zh' => '取值的标签（`{类:名字}` 和 `[名字]`）都能加：`style=` 把日期换个写法，字母同 PHP 的 date()，例如 `style=Y-m-d`、`style=\'d/m/Y\'`、`style=\'M j, Y\'`；`drophtml` 去掉 HTML，只留文字；`len=` 最多留多少个字（同时去掉 HTML），多出来的换成 `more=` 的文字，不写是 `…`。',
                    'en' => 'Every value tag (`{kind:name}` and `[name]`) takes: `style=` to write a date another way, with the letters of PHP date(), such as `style=Y-m-d`, `style=\'d/m/Y\'` or `style=\'M j, Y\'`; `drophtml` to drop the HTML and keep the text; `len=` for at most that many characters (dropping the HTML as well), the rest replaced by the text of `more=`, or `…`.',
                ],
                'example' => <<<'TWIG'
                    {list news num=3}
                    <time datetime="[date]">[date style='M j, Y']</time>
                    <p>[summary len=80 more='...']</p>
                    {/list}
                    <meta name="description" content="{content:details len=150}">
                    TWIG,
                'search' => 'format style date len more drophtml 日期 格式 截取 长度 字数 去掉 html 摘要',
            ],
            [
                'name' => '过滤器 · Filters',
                'code' => '|upper  |nl2br  |url_encode  |whatsapp_link  |tel_link',
                'text' => [
                    'zh' => '值后面可以接过滤器，写法同 Twig：`|upper` 变大写，`|nl2br` 保留换行，`|url_encode` 放进网址里，`|whatsapp_link` 把号码变成 WhatsApp 链接，`|tel_link` 变成 `tel:` 链接。能用的过滤器见本页最后的「Twig 允许的写法」。',
                    'en' => 'A value may be followed by filters, written as in Twig: `|upper` for capitals, `|nl2br` to keep line breaks, `|url_encode` to put it in an address, `|whatsapp_link` to make a number a WhatsApp link and `|tel_link` a `tel:` link. The filters that work are listed under What Twig allows at the end of this page.',
                ],
                'example' => <<<'TWIG'
                    <a href="{site:whatsapp|whatsapp_link}">WhatsApp</a>
                    <a href="{site:phone|tel_link}">{site:phone}</a>
                    <span>({lang:code|upper})</span>
                    TWIG,
                'search' => 'filter 过滤器 upper nl2br url_encode whatsapp tel 电话',
            ],
            [
                'name' => '另一种语言 · Another language',
                'code' => 'lang=en  lang=default',
                'text' => [
                    'zh' => '取值的标签加 `lang=代号`，就取那种语言的值；`lang=default` 是默认语言。例如询价表单把分类名按默认语言发出去：`[name lang=default]`。`{page:…}` 不能加。',
                    'en' => 'A value tag with `lang=code` gives the value in that language; `lang=default` is the default language. The inquiry form, for example, sends the names of categories in the default language: `[name lang=default]`. `{page:…}` does not take it.',
                ],
                'example' => <<<'TWIG'
                    <select name="product">
                    {sort parent=products}
                    <option value="[name lang=default]">[name]</option>
                    {/sort}
                    </select>
                    TWIG,
                'search' => 'lang language default 语言 默认语言 另一种语言',
            ],
        ],
    ],
    [
        'id' => 'lists',
        'title' => ['zh' => '列表标签', 'en' => 'List tags'],
        'intro' => [
            'zh' => '`{类 参数}…{/类}` 把中间的内容对每一项输出一次。下面这些写法，每种列表都能用；各种列表取什么、每一项有哪些值，见后面各节。',
            'en' => '`{kind parameters}…{/kind}` prints what is between once for each item. What follows works for every list; what each list takes and the values of its items are in the parts after it.',
        ],
        'items' => [
            [
                'name' => '项的值 · Item values',
                'code' => ['zh' => '[名字]  [i]  [n]  [类:名字]', 'en' => '[name]  [i]  [n]  [kind:name]'],
                'text' => [
                    'zh' => '在列表里面用 `[名字]` 取这一项的值，例如 `{nav}` 里的 `[name]` 和 `[link]`。每一项还有 `[i]`（第几项，从 1 数）和 `[n]`（从 0 数）。`[名字]` 永远是最里面那个列表的；列表套列表时，外面那层的值写上它的类：`[nav:name]`。方括号里不是这一项的名字时当作普通文字，照原样输出；只是打错了一个字母的（`[titel]`）、只有外面那层才有的，生成会失败，提示里写着该怎么写。`[nav:name]` 这样的全写哪里都能用，列表的 `{else}` 后面除外：那里没有这一项。',
                    'en' => 'Inside a list, `[name]` gives a value of the item, such as `[name]` and `[link]` in `{nav}`. Every item also has `[i]` (its number, from 1) and `[n]` (from 0). `[name]` is always of the innermost list; in a list inside a list, a value of the outer one is written with its kind: `[nav:name]`. A word in square brackets that is no name of the item is plain text and prints as it is; one that is a letter off (`[titel]`), or that only the outer list has, stops the build, and the message says what to write. The full form `[nav:name]` works everywhere, except after the `{else}` of a list, where there is no item.',
                ],
                'example' => <<<'TWIG'
                    {nav}
                    <a href="[link]" class="item-[i]">[name]</a>
                    {/nav}
                    TWIG,
                'search' => 'item value i n index 项 第几项 序号',
            ],
            [
                'name' => '另起名字 · Naming the items',
                'code' => ['zh' => 'as=名字', 'en' => 'as=name'],
                'text' => [
                    'zh' => '列表套列表时，标签的参数还是外面那一项的值：`{nav}` 里面写 `{nav [scode]}`，就是这一项的下一级。两层是同一类、在里面又要用外面的值时，给外面那层加 `as=名字`，里面就写 `[名字:…]`，例如下面的 `[cat:name]`。别的时候都用不着 `as=`。',
                    'en' => 'In a list inside a list, the parameters of the inner tag still read the item outside: `{nav [scode]}` in `{nav}` is the level below the item. When both are of the same kind and the inner one needs a value from outside, give the outer list `as=name` and write `[name:…]` inside, such as `[cat:name]` below. Nothing else needs `as=`.',
                ],
                'example' => <<<'TWIG'
                    {sort parent=products as=cat}
                    <h3>[name]</h3>
                    <ul>{sort parent=[scode]}<li><a href="[link]" title="[cat:name] [name]">[name]</a></li>{/sort}</ul>
                    {/sort}
                    TWIG,
                'search' => 'as name nested 嵌套 套 另起名字 多层 二级',
            ],
            [
                'name' => '取几项 · How many',
                'code' => 'num=5  start=2',
                'text' => [
                    'zh' => '`num=` 最多输出几项，`start=` 从第几项开始（从 1 数）。',
                    'en' => '`num=` prints at most that many items, `start=` begins at that item (counting from 1).',
                ],
                'example' => <<<'TWIG'
                    {list news num=1}<h3><a href="[link]">[title]</a></h3>{/list}
                    <ul>{list news start=2 num=4}<li><a href="[link]">[title]</a></li>{/list}</ul>
                    TWIG,
                'search' => 'num start limit offset count 数量 几条',
            ],
            [
                'name' => '没有内容时 · When empty',
                'code' => '{else}',
                'text' => [
                    'zh' => '列表一项也没有时，输出 `{else}` 和结束标签之间的内容。',
                    'en' => 'When a list has no items, what is between `{else}` and its closing tag is printed.',
                ],
                'example' => <<<'TWIG'
                    {list}
                    <a href="[link]">[title]</a>
                    {else}
                    <p>{label:common.soon}</p>
                    {/list}
                    TWIG,
                'search' => 'else empty 没有 空 暂无',
            ],
            [
                'name' => '两项之间 · Between items',
                'code' => '{nav sep=" | "}',
                'text' => [
                    'zh' => '列表标签上写 `sep=`，是两项之间的文字，第一项前面和最后一项后面都没有：`{nav sep=" | "}<a href="[link]">[name]</a>{/nav}` 输出「首页 | 产品 | 联系」。有空格时加引号；可以是 HTML，例如 `sep="<br>"`，但不能有 `{` 和 `}`。',
                    'en' => '`sep=` on a list tag is the text between two items, with none before the first or after the last: `{nav sep=" | "}<a href="[link]">[name]</a>{/nav}` prints "Home | Products | Contact". Quote it when it has spaces; it may be HTML, such as `sep="<br>"`, but cannot have `{` or `}`.',
                ],
                'example' => <<<'TWIG'
                    <p class="menu">{nav sep=" | "}<a href="[link]">[name]</a>{/nav}</p>
                    <p>{sort parent=products sep="、"}[name]{/sort}</p>
                    TWIG,
                'search' => 'sep separator between comma 分隔 分隔符 竖线 逗号 两项之间 最后一项',
            ],
            [
                'name' => '第一项和最后一项 · First and last',
                'code' => '{first}…{/first}  {last}…{/last}',
                'text' => [
                    'zh' => '写在列表里面：`{first}…{/first}` 只跟着第一项输出，`{last}…{/last}` 只跟着最后一项输出，例如给第一项加一个 class。要和列表写在同一个文件里。包着列表的 `<ul>` 和标题直接写在列表外面就好：列表一项也没有时，只装着列表的元素自动不输出（见「空的自动不输出」）。',
                    'en' => 'Inside a list, `{first}…{/first}` prints with the first item only and `{last}…{/last}` with the last, such as a class for the first item. Write them in the same file as their list. The `<ul>` and heading around a list are simply written outside it: while the list has no items, an element that holds the list is left out by itself (see Left out when empty).',
                ],
                'example' => <<<'TWIG'
                    {slide home}<div class="slide{first} is-current{/first}"><img src="[src]" alt=""></div>{/slide}
                    <div class="news"><h2>News</h2><ul>{list news num=3}<li><a href="[link]">[title]</a></li>{/list}</ul></div>
                    TWIG,
                'search' => 'first last wrap ul heading 第一项 最后一项 包住 外面 标题 有没有',
            ],
        ],
    ],
    [
        'id' => 'site',
        'title' => ['zh' => '站点信息', 'en' => 'Site info'],
        'intro' => [
            'zh' => '整个网站共用的内容：「站点」里填的设置，「扩展 › 标签」里的文字和图片。',
            'en' => 'What the whole site shares: the settings of the Site pages, and the texts and images of Labels.',
        ],
        'items' => [
            [
                'name' => '{site:…}',
                'code' => '{site:siteName}  {site:logo}  {site:phone}',
                'text' => [
                    'zh' => '「站点 › 站点信息」和「站点 › 公司信息」里填的内容，一项一个名字：`siteName` 网站名称，`siteUrl` 正式网址，`title` 首页标题，`description` 首页描述，`tagline` 页脚标语，`copyright` 版权文字，`keywords` 关键词，`icp` 备案号，`email` 联系邮箱，`whatsapp`，`company` 公司名称，`address` 地址，`person` 联系人，`phone` 电话，`mobile` 手机，`fax` 传真，`qq`，`postcode` 邮编，`license` 营业执照号，`other` 其他信息，`facebook`、`linkedin`、`x`、`instagram`、`youtube`、`tiktok` 社媒主页，`ga4`、`baidu` 统计代码，`verify.google`、`verify.bing`、`verify.baidu` 搜索引擎验证代码，`formsubmitId`，`formUrl`（表单的接收地址，在「扩展 › 表单留言」里填）。title、description、tagline、copyright、keywords、company、address 和 other 每种语言一份，自动取这一页的语言。图片给出图片地址：`logo` 网站 logo，`share` 分享图片，`hero` 首页大图，`wechat` 微信二维码。没填的是空的，包着它的元素自动不输出，不用判断（见「空的自动不输出」）。以前的长写法（`{site:company.phone}`、`{site:image.logo}`）照样能用。本站现在的设置见本页最后。',
                    'en' => 'What is filled in under Site › Site info and Site › Company info, each by one name: `siteName`, `siteUrl` (the address of the site), `title` and `description` (of the home page), `tagline` (of the footer), `copyright`, `keywords`, `icp`, `email`, `whatsapp`, `company` (the name of the company), `address`, `person` (the contact), `phone`, `mobile`, `fax`, `qq`, `postcode`, `license`, `other`, `facebook`, `linkedin`, `x`, `instagram`, `youtube` and `tiktok` (the pages on social media), `ga4` and `baidu` (the codes of the statistics), `verify.google`, `verify.bing` and `verify.baidu` (the codes of search engine verification), `formsubmitId` and `formUrl` (the address that receives the forms, set under Extensions › Form messages). title, description, tagline, copyright, keywords, company, address and other are kept for each language, and the language of the page is taken. The images give their address: `logo`, `share` (the share image), `hero` (the big photo of the home page) and `wechat` (the WeChat QR code). What is not filled in is empty, and the element around it is left out by itself: no test is needed (see Left out when empty). The long names of before (`{site:company.phone}`, `{site:image.logo}`) work as well. The settings this site has are listed at the end of this page.',
                ],
                'example' => <<<'TWIG'
                    <img src="{site:logo}" alt="{site:siteName}">
                    <p>电话：<a href="{site:phone|tel_link}">{site:phone}</a></p>
                    <meta name="keywords" content="{site:keywords}">
                    <p>© {page:year} {site:company} {site:copyright} <a href="https://beian.miit.gov.cn/" target="_blank" rel="noopener">{site:icp}</a></p>
                    TWIG,
                'search' => 'site setting info 站点信息 公司信息 网站名称 首页标题 首页描述 页脚标语 版权 公司名称 company 地址 address phone 电话 mobile 手机 fax 传真 postcode 邮编 logo hero wechat 微信 二维码 邮箱 whatsapp facebook social 社媒 keywords 关键词 icp 备案 analytics 统计',
            ],
            [
                'name' => '{label:…}',
                'code' => '{label:hero.lead}  {label:category.imageAlt name=… n=…}  {label:download.[slug]}',
                'text' => [
                    'zh' => '「扩展 › 标签」里的标签；那里没有的，用网站模板自带的文字（模板的 `lang/语言代号.json`，例如按钮、表单提示）。文字类（单行文本、多行文本、编辑器）每种语言一份，自动取这一页的语言；哪种语言还没填文字（或标签已经删除），网页上显示标签的代号，生成时会提示；写了 `default=` 的，显示 `default=` 的值。加 `lang=代号` 取另一种语言的文字。模板的 lang 文件少了哪种语言、缺了哪几个词，先用默认语言的，生成时会提示。标签和模板的文字同名时用标签。文字里的 `{名字}` 用标签后面的参数填：文字是「{name} 第 {n} 张图」，就写 `{label:category.imageAlt name={content:title} n=[i]}`。别的类型所有语言一样：时间给日期，开关打开时为 `1`、关闭时为空，链接给填的网址，图片和附件给文件地址，没填、没上传时为空。代号的最后一段可以是一个标签，每条内容取自己的标签：`{label:download.[slug]}` 是 `download.` 加这条内容的网址名，例如 `download.milicms`；没有这个标签或者它是空的，就用 `default=` 的值。新增标签后，后台会提示它的写法。',
                    'en' => 'The labels of Labels; a name that is not there gives the theme\'s own word (in the theme\'s `lang/<code>.json`, such as buttons and form messages). A text (single line, multi-line or rich text) is kept for each language and the language of the page is taken; a language without its text (or a deleted label) shows the name of the label, with a warning at the build; with `default=`, the value of `default=` shows instead. With `lang=code` it gives the text in another language. A language the theme has no lang file for, or a word missing from one, takes the default language\'s, with a warning at the build. A label with the name of a theme word wins over it. `{name}` in the text is filled from the parameters after the tag: for "{name}, photo {n}", write `{label:category.imageAlt name={content:title} n=[i]}`. The other types are the same in every language: a date gives the date, a switch `1` when on and nothing when off, a link the address filled in, an image or attachment the address of its file, or nothing before one is filled in or uploaded. The last part of the name may be a tag, so that each entry takes a label of its own: `{label:download.[slug]}` is `download.` and the URL name of the entry, such as `download.milicms`; without such a label, or with an empty one, the value of `default=` shows. When you add a label, the admin tells you how to write it.',
                ],
                'example' => <<<'TWIG'
                    <p class="lead">{label:hero.lead}</p>
                    {pics}<img src="[src]" alt="{label:category.imageAlt name={content:title} n=[i]}">{/pics}
                    {if {label:custom.showBanner}}<img src="{label:custom.banner}" alt="">{/if}
                    {list open-source}{set dl={label:download.[slug] default=[download]}}<a href="{page:dl}">下载</a>{/list}
                    TWIG,
                'search' => 'label text 标签 文字 翻译 placeholder 占位 图片 附件 开关 时间 链接 image file switch date url link lang json 界面文字 模板自带 slug 网址名 每条内容',
            ],
        ],
    ],
    [
        'id' => 'lang',
        'title' => ['zh' => '语言', 'en' => 'Languages'],
        'intro' => '',
        'items' => [
            [
                'name' => '{lang:…}',
                'code' => '{lang:code}  {lang:html_lang}  {lang:url}',
                'text' => [
                    'zh' => '这一页的语言：`code` 代号（例如 `en`），`name` 名称（例如 English），`short` 简称，`html_lang` 写进 `<html lang>` 的，`hreflang`，`og_locale`（例如 `en_US`），`link` 这一页的地址，`url` 这一页的完整网址（正式网址加地址，规范网址用它），`home` 这种语言的首页地址，`default` 是默认语言时为 `1`。',
                    'en' => 'The language of the page: `code` (such as `en`), `name` (such as English), `short`, `html_lang` for `<html lang>`, `hreflang`, `og_locale` (such as `en_US`), `link` the address of this page, `url` its full address (the address of the site, then the page, for the canonical link), `home` the home page of the language, and `default`, `1` for the default language.',
                ],
                'example' => <<<'TWIG'
                    <html lang="{lang:html_lang}">
                    <link rel="canonical" href="{lang:url}">
                    <meta property="og:locale" content="{lang:og_locale}">
                    TWIG,
                'search' => 'lang language code html_lang hreflang og_locale canonical url home 语言 代号 规范网址',
            ],
            [
                'name' => '{lang}',
                'code' => '{lang}…{/lang}',
                'text' => [
                    'zh' => '网站启用的每种语言，按「语言」里的顺序，值同上：`[link]` 是这一页在那种语言里的地址，`[active]` 在这一页的语言上为 `1`，`[default]` 在默认语言上为 `1`。用来做语言切换和 hreflang。',
                    'en' => 'Every language the site has enabled, in the order of the Languages page, with the values above: `[link]` is this page in that language, `[active]` is `1` for the language of the page and `[default]` for the default language. For a language switcher and the hreflang links.',
                ],
                'example' => <<<'TWIG'
                    <ul class="lang-menu">
                    {lang}
                    <li><a href="[link]" hreflang="[hreflang]" lang="[html_lang]"{if [active]} aria-current="true"{/if}>[name]</a></li>
                    {/lang}
                    </ul>
                    {lang}
                    <link rel="alternate" hreflang="[hreflang]" href="[url]">
                    {/lang}
                    {lang}{if [default]}<link rel="alternate" hreflang="x-default" href="[url]">{/if}{/lang}
                    TWIG,
                'search' => 'language switcher hreflang alternate x-default 语言切换 多语言 菜单',
            ],
        ],
    ],
    [
        'id' => 'nav',
        'title' => ['zh' => '导航菜单', 'en' => 'Menu'],
        'intro' => '',
        'items' => [
            [
                'name' => '{nav}',
                'code' => ['zh' => '{nav}  {nav 网址名}  {nav [scode]}', 'en' => '{nav}  {nav url-name}  {nav [scode]}'],
                'text' => [
                    'zh' => '「栏目」里勾了「显示在网站导航里」、有地址的栏目，按后台的顺序。`{nav}` 是最上一层；`{nav 网址名}` 是这个栏目的下一层，`{nav [scode]}` 写在 `{nav}` 里面，就是这一项的下一层：要几级菜单就套几层。没有自己页面的栏目，地址是上一级页面里的 `#网址名`；最上一层的（例如显示在首页的单页）是首页的 `#网址名`，网站模板要在那里放一个 `id="网址名"`，不然断链检查会让生成失败。设了「跳转链接」的栏目，地址就是那个链接（别的网站，或者这个网站的另一页）；「打开方式」选了「新页面打开」的，生成网站时自动给 `<a href="[link]">` 加上 `target="_blank" rel="noopener"`，模板里不用写，页脚、面包屑和 `{sort:link …}` 的链接也一样；`<a>` 上自己写了 `target` 的，照模板的。每一项都是栏目，值见下一条。',
                    'en' => 'The sections with Show in the site menu ticked that have an address, in the order of the admin. `{nav}` is the top level; `{nav url-name}` is the level below that section, and `{nav [scode]}` inside `{nav}` the level below the item: nest as many as the menu has levels. A section without a page of its own links to `#url-name` on the page above it; at the top level (such as a single page shown on the home page), to `#url-name` on the home page, where the theme must have an `id="url-name"`, or the link check stops the build. The address of a section with a Redirect link is where that link leads (another site, or another page of this one); when it is set to open in a new page, the build adds `target="_blank" rel="noopener"` to `<a href="[link]">` by itself, so the template need not, and so in the footer, the breadcrumb and for `{sort:link …}`; an `<a>` with a `target` of its own keeps it. Each item is a section, with the values below.',
                ],
                'example' => <<<'TWIG'
                    <nav><ul>
                    <li><a href="{lang:home}">{label:category.home}</a></li>
                    {nav}
                    <li{if [active]} class="active"{/if}><a href="[link]">[name]</a>
                    <ul>{nav [scode]}<li><a href="[link]">[name]</a></li>{/nav}</ul>
                    </li>
                    {/nav}
                    </ul></nav>
                    TWIG,
                'search' => 'nav menu navigation 导航 菜单 主导航 二级菜单 submenu active 当前',
            ],
            [
                'name' => '栏目的值 · Section values',
                'code' => '[name]  [link]  [active]',
                'text' => [
                    'zh' => 'nav 和 sort 的每一项都是栏目，有这些值：`id`，`scode` 网址名，`name` 名称，`intro` 简介，`link` 地址（设了「跳转链接」的，就是它跳去的地址），`cover` 封面图地址，`model` 模型代号，`pcode`、`parentname`、`parentlink` 上一级栏目的网址名、名称和地址，`tcode`、`topname`、`toplink` 最上一级栏目的，`rows` 内容条数（包括下面各级栏目的），`soncount` 下一级栏目个数（nav 里只数显示在导航里的），`active` 这一页就是这个栏目或在它下面时为 `1`。',
                    'en' => 'Each item of nav and sort is a section, with these values: `id`, `scode` (the URL name), `name`, `intro`, `link` (with a Redirect link, where that leads), `cover` (the address of its cover image), `model` (the code of its model), `pcode`, `parentname` and `parentlink` of the section above, `tcode`, `topname` and `toplink` of the one at the top, `rows` (its entries, with those of the sections below), `soncount` (the sections right below; in nav only those shown in the menu) and `active`, `1` when the page is the section or below it.',
                ],
                'example' => '',
                'search' => 'section fields scode name intro link cover pcode parentname tcode topname rows soncount active 栏目 字段 网址名 封面 上级 顶级 数量',
            ],
        ],
    ],
    [
        'id' => 'sort',
        'title' => ['zh' => '栏目', 'en' => 'Sections'],
        'intro' => '',
        'items' => [
            [
                'name' => '当前栏目 · Section of the page',
                'code' => '{sort:name}  {sort:intro}  {sort:scode}',
                'text' => [
                    'zh' => '这一页所在的栏目：栏目页是它自己，内容页是这条内容所在的栏目，值同「栏目的值」。首页没有栏目，是空的。',
                    'en' => 'The section of the page: on the page of a section the section itself, on the page of an entry the section the entry is in, with the values of a section. The home page has none: the values are empty.',
                ],
                'example' => <<<'TWIG'
                    <h1>{sort:name}</h1>
                    <p class="page-intro">{sort:intro}</p>
                    <a href="{sort:parentlink}">{sort:parentname}</a>
                    TWIG,
                'search' => 'current section 当前栏目 栏目名 简介 sort',
            ],
            [
                'name' => '指定栏目 · Given sections',
                'code' => ['zh' => '{sort 网址名}  {sort parent=…}  {sort:名字 网址名}', 'en' => '{sort url-name}  {sort parent=…}  {sort:name url-name}'],
                'text' => [
                    'zh' => '`{sort 网址名}` 取指定的栏目，几个用逗号隔开，按写的顺序，例如 `{sort news,products}`；`parent=网址名` 取这个栏目下一层的所有栏目（不管在不在导航里），按后台的顺序；都不写是最上一层的栏目。参数里可以写别的标签，例如 `parent={sort:scode}` 是这一页栏目的下一层。只要一个栏目的值时不用列表：`{sort:link products}`。',
                    'en' => '`{sort url-name}` gives that section, several separated by commas in the order written, such as `{sort news,products}`; `parent=url-name` gives every section right below it (in the menu or not), in the order of the admin; without either, the sections at the top. A parameter may be another tag: `parent={sort:scode}` gives the sections below the one of the page. A value of one section needs no list: `{sort:link products}`.',
                ],
                'example' => <<<'TWIG'
                    <a class="btn" href="{sort:link products}">{sort:name products}</a>
                    <nav class="chips"><ul>
                    {sort parent={sort:scode}}
                    <li><a href="[link]">[name]</a></li>
                    {/sort}
                    </ul></nav>
                    TWIG,
                'search' => 'section sort scode parent children 指定栏目 子栏目 下级 分类',
            ],
        ],
    ],
    [
        'id' => 'list',
        'title' => ['zh' => '内容列表', 'en' => 'Entry lists'],
        'intro' => '',
        'items' => [
            [
                'name' => '{list}',
                'code' => ['zh' => '{list}  {list 网址名}  {list 网址名 featured}  {list model=… order=… num=… page}', 'en' => '{list}  {list url-name}  {list url-name featured}  {list model=… order=… num=… page}'],
                'text' => [
                    'zh' => '一组已发布的内容。`{list 网址名}` 是这个栏目和它下面各级栏目的内容，几个栏目用逗号隔开；`{list model=代号}` 是这个模型所有栏目的内容；都不写是这一页栏目的内容（只能在栏目页和内容页上这样写）。`order=` 是顺序：`sorting` 后台里的顺序，`date` 日期新的在前，`date-asc` 日期旧的在前，`new` 最近添加的在前；不写就按栏目或模型在后台设的「列表排序」，也没设时是后台里的顺序。打开了「置顶」的内容总在最前面。写上 `featured`，只要打开了「推荐」的内容，例如 `{list products featured num=4}`（栏目的网址名就叫 featured 时，写成 `scode=featured`）。在栏目页上再写一个 `page`，内容分成几页，见「分页条」。',
                    'en' => 'A set of published entries. `{list url-name}` gives those of that section and of every section below it, several sections separated by commas; `{list model=code}` gives those of every section of that model; without either, those of the section of the page (only on the pages of sections and entries). `order=` is the order: `sorting` that of the admin, `date` newest date first, `date-asc` oldest date first, `new` last added first; without it, the Order of the list set for the section or the model in the admin, else that of the admin. Entries switched to Pinned in the admin always come first. The word `featured` gives only those switched to Featured, as in `{list products featured num=4}` (a section whose URL name is featured is written `scode=featured`). On the page of a section, the word `page` splits the entries into pages: see The page bar.',
                ],
                'example' => <<<'TWIG'
                    <ul class="news">
                    {list news order=date num=5}
                    <li><a href="[link]">[title]</a> <time datetime="[date]">[date style=Y-m-d]</time></li>
                    {/list}
                    </ul>
                    TWIG,
                'search' => 'list entries 内容列表 文章 新闻 产品 scode model order date date-asc new 列表排序 排序 最新 featured 推荐 pinned 置顶',
            ],
            [
                'name' => '内容的值 · Entry values',
                'code' => '[title]  [link]  [cover]  [date style=Y-m-d]',
                'text' => [
                    'zh' => 'list 和 content 的每一项都是一条内容，有这些值：`id`，`title` 标题，`link` 地址，`slug` 网址名，`date` 日期（`2026-12-01` 这样，没有时为空），`scode`、`sortname`、`sortlink` 所在栏目的网址名、名称和地址，`cover` 第一张图片的地址，`piccount` 图片张数，`summary` 第一个多行文本（没有多行文本时，是第一个图文字段去掉 HTML 的文字），`pinned`、`featured` 打开了「置顶」「推荐」时为 `1`，没打开时为空，`prelink`、`pretitle`、`nextlink`、`nexttitle` 同一栏目里上一条、下一条的地址和标题（没有时为空）。模型的字段也按代号取，例如 `[price]`：图文给 HTML，一张图片给地址，多张图片给第一张的地址，开关打开时为 `1`，别的给文字。',
                    'en' => 'Each item of list and content is an entry, with these values: `id`, `title`, `link`, `slug` (its URL name), `date` (like `2026-12-01`, or empty), `scode`, `sortname` and `sortlink` of its section, `cover` (the address of its first photo), `piccount` (how many photos), `summary` (its first multi-line text; without one, the text of its first rich text field without the HTML), `pinned` and `featured` (`1` when switched on in the admin, else empty), and `prelink`, `pretitle`, `nextlink` and `nexttitle` of the entries before and after it in its section (empty where there is none). The fields of its model work by their code too, such as `[price]`: rich text gives HTML, an image its address, multiple images the address of the first, a switch `1` when on, any other field its text.',
                ],
                'example' => <<<'TWIG'
                    {list}
                    <a class="card" href="[link]">
                    <img src="[cover]" alt="" {lazy}>
                    <h3>[title]</h3>
                    <p>[summary len=80]</p>
                    </a>
                    {/list}
                    TWIG,
                'search' => 'entry fields title link date cover piccount summary pinned featured 标题 地址 日期 封面 图片 摘要 置顶 推荐 字段 card 卡片',
            ],
            [
                'name' => '分页条 · The page bar',
                'code' => '{list num=12 page}  {page:count}  {page:pre}  {page:next}  {page:numbar}',
                'text' => [
                    'zh' => implode("\n", [
                        '栏目页上的 `{list num=每页几条 page}` 把这一页栏目的内容分成几页：第 1 页是栏目的地址，第 2 页起是 `栏目地址/page/2/`、`page/3/` …，每种语言都生成。一个页面只能有一个写了 `page` 的列表，而且只能在栏目页上（列表页或单页；写在首页和内容页上，生成会失败）。这个列表听后台的：栏目或模型设了「每页条数」「列表排序」，就按设的来，`num=` 和 `order=` 只在没设时用；都没有写也没有设时，一页 12 条。',
                        '',
                        '分页条用这些值，写在页面的任何地方都行（列表的前面或后面）：`{page:current}` 这是第几页，`{page:count}` 一共几页，`{page:rows}` 一共几条，`{page:index}` 第一页的地址，`{page:last}` 最后一页的地址，`{page:pre}`、`{page:next}` 上一页、下一页的地址（没有时为空），`{page:numbar}` 页码：第一页、最后一页和当前页前后两页是链接，当前页是 `<span aria-current="page">`，中间跳过的是 `<span class="gap">…</span>`。`{page:bar}` 是现成的整条分页条（`<nav class="pagebar">`，上一页、下一页是 ‹ ›），只有一页时为空。',
                        '',
                        '没有这种列表的页面只有一页：`{page:count}` 是 1，地址都为空，所以同一个片段放在哪个页面上都行。这些名字不能用作 `{set}` 的名字。',
                    ]),
                    'en' => implode("\n", [
                        'On the page of a section, `{list num=per-page page}` splits the entries of the section into pages: page 1 is the address of the section, the others are `section-address/page/2/`, `page/3/` …, in every language. A page can have only one list with `page`, and only on the page of a section (a list or a single page; on the home page or an entry it stops the build). This list does as the admin says: Entries per page and Order of the list of the section or its model win, and `num=` and `order=` hold only while those are not set; with neither, a page has 12 entries.',
                        '',
                        'The page bar uses these values, anywhere on the page (before or after the list): `{page:current}` the number of this page, `{page:count}` how many pages, `{page:rows}` how many entries, `{page:index}` the address of the first page, `{page:last}` that of the last, `{page:pre}` and `{page:next}` those of the pages before and after (empty where there is none), and `{page:numbar}` the page numbers: the first and last pages and two on each side of this one are links, this one is `<span aria-current="page">`, and a gap is `<span class="gap">…</span>`. `{page:bar}` is a whole page bar ready made (`<nav class="pagebar">`, with ‹ and › for before and after), empty when there is one page.',
                        '',
                        'A page without such a list is one page: `{page:count}` is 1 and the addresses are empty, so the same partial works on any page. These names cannot be names of `{set}`.',
                    ]),
                ],
                'example' => <<<'TWIG'
                    {list order=date num=12 page}
                    <a href="[link]">[title]</a>
                    {/list}
                    {if {page:count} > 1}
                    <nav class="pagebar" aria-label="{label:page.nav}">
                    <a href="{page:pre}" rel="prev">{label:page.prev}</a>
                    {page:numbar}
                    <a href="{page:next}" rel="next">{label:page.next}</a>
                    </nav>
                    {/if}
                    TWIG,
                'search' => 'page bar pagination paging 分页 分页条 翻页 页码 上一页 下一页 num page current count rows index last pre next numbar bar',
            ],
        ],
    ],
    [
        'id' => 'content',
        'title' => ['zh' => '内容详情', 'en' => 'The entry'],
        'intro' => '',
        'items' => [
            [
                'name' => '当前内容 · Content of the page',
                'code' => '{content:title}  {content:details}',
                'text' => [
                    'zh' => '内容页上是这条内容，单页栏目（例如关于我们）上是这一页的内容，值同「内容的值」。别的页面上是空的；写了哪个模型都没有的字段，生成会失败。',
                    'en' => 'On the page of an entry, the entry; on a single page (such as About us), its content; with the values of an entry. Elsewhere the values are empty; a field no model has stops the build.',
                ],
                'example' => <<<'TWIG'
                    <h1>{content:title}</h1>
                    <p class="lead">{content:intro|nl2br}</p>
                    <div class="rich">{content:details}</div>
                    TWIG,
                'search' => 'content entry detail 内容 详情 当前内容 字段 单页 关于我们',
            ],
            [
                'name' => '上一条和下一条 · Previous and next',
                'code' => '{content:prelink}  {content:nexttitle}',
                'text' => [
                    'zh' => '同一栏目里按后台顺序的上一条、下一条内容的地址和标题，没有时为空。',
                    'en' => 'The addresses and titles of the entries before and after this one in its section, in the order of the admin; empty where there is none.',
                ],
                'example' => <<<'TWIG'
                    <nav class="pager">
                    <a href="{content:prelink}" rel="prev">{content:pretitle}</a>
                    <a href="{content:nextlink}" rel="next">{content:nexttitle}</a>
                    </nav>
                    TWIG,
                'search' => 'previous next prev 上一条 下一条 上一篇 下一篇 翻页',
            ],
            [
                'name' => '字段列表 · Fields',
                'code' => ['zh' => '{field 分组 type=… filled}', 'en' => '{field group type=… filled}'],
                'text' => [
                    'zh' => '这一页内容的字段（标题除外），按模型里的顺序。每一项有 `key` 代号、`label` 字段名（这一页的语言）、`type` 类型、`value` 值。`{field 分组}` 只要这个分组的（分组在「模型」的字段里填），`type=` 只要这几种类型的，几种用逗号隔开，`filled` 只要填了的。适合规格表这类不想把字段一个个写出来的地方。类型的代号：text 单行文本，textarea 多行文本，richtext 图文，number 数字，date 日期，url 链接，select 单选，switch 开关，image 一张图片，images 多张图片。',
                    'en' => 'The fields of the content of the page (all but the title), in the order of its model. Each item has `key`, `label` (in the language of the page), `type` and `value`. `{field group}` keeps those of that group (set on the fields in Models), `type=` those of the types given, separated by commas, and `filled` those filled in. For spec tables and other places where you would rather not write each field. The type codes: text, textarea (multi-line), richtext, number, date, url, select, switch, image and images.',
                ],
                'example' => <<<'TWIG'
                    <table class="specs">
                    {field specs filled}
                    <tr><th>[label]</th><td>[value]</td></tr>
                    {/field}
                    </table>
                    TWIG,
                'search' => 'field fields specs 字段 规格 参数表 分组 group gid filled type',
            ],
            [
                'name' => '指定内容 · A given entry',
                'code' => ['zh' => '{content 网址名}  {content id=…}', 'en' => '{content url-name}  {content id=…}'],
                'text' => [
                    'zh' => '在任何页面上取一条指定的内容：`{content 网址名}` 是一个单页栏目的内容，例如 `{content about}`；`id=` 是内容的编号（后台内容列表里的 ID）。里面的值同「内容的值」。',
                    'en' => 'One given entry, on any page: `{content url-name}` is the content of a single page section, such as `{content about}`; `id=` is the number of an entry (its ID in the lists of the admin). Inside, it has the values of an entry.',
                ],
                'example' => <<<'TWIG'
                    {content about}
                    <h2>[title]</h2>
                    <p>[summary len=200]</p>
                    {/content}
                    TWIG,
                'search' => 'content id scode single page 指定内容 单页 关于我们 about 某一条',
            ],
        ],
    ],
    [
        'id' => 'pics',
        'title' => ['zh' => '内容多图', 'en' => 'Photos'],
        'intro' => '',
        'items' => [
            [
                'name' => '{pics}',
                'code' => ['zh' => '{pics}  {pics 字段代号}  {pics id=…}', 'en' => '{pics}  {pics field-code}  {pics id=…}'],
                'text' => [
                    'zh' => '这一页内容的图片，按模型里图片字段的顺序，每一项的 `[src]` 是图片地址。`{pics 字段代号}` 只要这个字段的图片，`id=` 取另一条内容的图片。张数是 `{content:piccount}`，第一张是 `{content:cover}`。',
                    'en' => 'The photos of the content of the page, in the order of the image fields of its model; `[src]` of each is the address of the photo. `{pics field-code}` keeps the photos of that field, `id=` takes those of another entry. `{content:piccount}` is how many there are, `{content:cover}` the first.',
                ],
                'example' => <<<'TWIG'
                    <div class="gallery">
                    {pics photos}<img src="[src]" alt="{content:title}" {lazy}>{/pics}
                    </div>
                    TWIG,
                'search' => 'pics photos images gallery 图片 多图 相册 图集 轮播 photos',
            ],
        ],
    ],
    [
        'id' => 'position',
        'title' => ['zh' => '面包屑', 'en' => 'Breadcrumbs'],
        'intro' => '',
        'items' => [
            [
                'name' => '{position}',
                'code' => '{page:position}  {position home=…}',
                'text' => [
                    'zh' => '整条面包屑一个标签就够：`{page:position}`，可写 `home=` 和 `sep=`，见「配方：面包屑」。要自己排版时用列表 `{position}…{/position}`，它是从首页到这一页的路径：`home=` 写首页这一项的名字（不写就没有首页），然后是上面各级有地址的栏目，内容页最后是这条内容。每一项有 `name` 和 `link`，最后一项（这一页）的 `active` 为 `1`。',
                    'en' => 'One tag is a whole breadcrumb: `{page:position}`, with `home=` and `sep=` if you like (see Recipe: breadcrumb). For markup of your own, the list `{position}…{/position}` is the way from the home page to this one: `home=` names the home page (without it the home page is left out), then the sections above that have an address, and on the page of an entry, the entry last. Each item has `name` and `link`; `active` is `1` for the last, the page itself.',
                ],
                'example' => <<<'TWIG'
                    <nav class="breadcrumb" aria-label="{label:category.breadcrumb}"><ol>
                    {position home={label:category.home}}{if [active]}
                    <li aria-current="page">[name]</li>
                    {else}
                    <li><a href="[link]">[name]</a></li>
                    {/if}{/position}
                    </ol></nav>
                    TWIG,
                'search' => 'breadcrumb position trail 面包屑 当前位置 路径',
            ],
        ],
    ],
    [
        'id' => 'slide',
        'title' => ['zh' => '幻灯片', 'en' => 'Slides'],
        'intro' => '',
        'items' => [
            [
                'name' => '{slide}',
                'code' => ['zh' => '{slide 代号}', 'en' => '{slide code}'],
                'text' => [
                    'zh' => '「扩展 › 轮播图片」里一个轮播的图片，按后台排的顺序：`[src]` 图片地址，`[link]` 链接（可能为空；填本站的页面时，例如 `/manual/`，每种语言打开自己的那一页），`[title]` 和 `[subtitle]` 标题、副标题（这一页的语言）。标签后面是轮播的代号，必须写，例如 `{slide home}`；这个轮播还没有图片时，列表是空的。完整的例子见模板 mili 首页的横幅：`partials/home/banner.twig`，左右切换、圆点、暂停和自动播放在 `assets/js/site.js`（元素上写 `data-slider`）。',
                    'en' => 'The images of a slideshow in Extensions › Slides, in the order of the admin: `[src]` the address of the image, `[link]` its link (may be empty; a page of this site, such as `/manual/`, opens in the language of the page), `[title]` and `[subtitle]` (in the language of the page). The code of the slideshow after the tag is required, such as `{slide home}`; a slideshow without images gives an empty list. For a whole example see the banner of the home page of mili: `partials/home/banner.twig`, with the arrows, the dots, the pause button and the turning by itself in `assets/js/site.js` (an element with `data-slider`).',
                ],
                'example' => <<<'TWIG'
                    {slide home}
                    <figure class="slide">
                    {if [link]}<a href="[link]"><img src="[src]" alt="[title]"></a>{else}<img src="[src]" alt="[title]">{/if}
                    <figcaption>[title] <small>[subtitle]</small></figcaption>
                    </figure>
                    {/slide}
                    TWIG,
                'search' => 'slide slides slideshow banner carousel 幻灯片 轮播 轮播图 横幅 gid',
            ],
        ],
    ],
    [
        'id' => 'link',
        'title' => ['zh' => '友情链接', 'en' => 'Links'],
        'intro' => '',
        'items' => [
            [
                'name' => '{link}',
                'code' => ['zh' => '{link 分组}', 'en' => '{link group}'],
                'text' => [
                    'zh' => '「扩展 › 友情链接」里一个分组的链接，按后台的顺序：`[name]` 名称，`[link]` 网址（填本站的页面时，例如 `/manual/`，每种语言打开自己的那一页），`[logo]` 图标地址（没有时为空），`[external]` 网址以 http:// 或 https:// 开头（一般是别的网站）时为 `1`，可以据此在新窗口打开。标签后面是分组名，必须写，例如 `{link footer}`。',
                    'en' => 'The links of a group in Extensions › Links, in the order of the admin: `[name]`, `[link]` (the address; a page of this site, such as `/manual/`, opens in the language of the page), `[logo]` (the address of its logo, or empty) and `[external]` (`1` when the address starts with http:// or https://, as another site\'s does, to open it in a new tab). The group after the tag is required, such as `{link footer}`.',
                ],
                'example' => <<<'TWIG'
                    <ul class="partners">
                    {link footer}
                    <li><a href="[link]"{if [external]} target="_blank" rel="noopener"{/if}>{if [logo]}<img src="[logo]" alt="[name]">{else}[name]{/if}</a></li>
                    {/link}
                    </ul>
                    TWIG,
                'search' => 'link links friend partner 友情链接 合作伙伴 链接 gid logo external 新窗口 站外',
            ],
        ],
    ],
    [
        'id' => 'form',
        'title' => ['zh' => '自定义表单', 'en' => 'Forms'],
        'intro' => '',
        'items' => [
            [
                'name' => '{form}',
                'code' => ['zh' => '{form 代号}  {form 代号 required}', 'en' => '{form code}  {form code required}'],
                'text' => [
                    'zh' => '「扩展 › 自定义表单」里一个表单的字段，按后台的顺序：`[key]` 字段代号（写进 `name`），`[type]` 类型（text、textarea、email、tel），`[label]` 字段名（这一页的语言），`[required]` 必填时为 `1`，`[formname]` 表单名称。标签后面是表单代号，必须写，例如 `{form feedback}`；再写 `required` 只要必填的。网站是静态的：「扩展 › 表单留言」填了接收地址时，表单提交到 `{site:formUrl}`，带上隐藏字段 `_form`（表单代号），还可以带 `_lang`（这一页的语言）和 `_page`（这一页的网址），留言存进后台，每天汇总发邮件；隐藏字段 `_honey` 有内容时当作机器人，不保存。「表单留言」里开了验证码（默认开着）时，访客提交后先看到一页填验证码，填对了才保存，模板什么都不用写；想把验证码直接放在表单里，用脚本取 `{site:formUrl}?code=1`，得到 `token` 和图片 `image`，提交时带上 `_token` 和访客填的 `_code`，照 mili 的写法就行。没填接收地址时，表单交给 FormSubmit 发到 `{site:formsubmitId}` 对应的邮箱。接收地址在网站和后台同一个域名时填 `/form.php` 就行，换域名、换成 HTTPS 都不用改。把表单写成主题的一个片段，放进页面时传代号就行：mili 的 `partials/message-form.twig` 就是这样，「联系我们」页用 `{include message-form code=message}` 放进去，`assets/js/site.js` 提交时不离开页面。',
                    'en' => 'The fields of a form in Extensions › Forms, in the order of the admin: `[key]` (for `name`), `[type]` (text, textarea, email or tel), `[label]` (in the language of the page), `[required]` (`1` when required) and `[formname]`, the name of the form. The code of the form after the tag must be there, such as `{form feedback}`; the word `required` after it keeps the required fields. The site is static: once Extensions › Form messages has a receiving address, a form is sent to `{site:formUrl}` with the hidden field `_form` (the code of the form), and may add `_lang` (the language of the page) and `_page` (its address); the admin keeps the message and mails it once a day. A message whose hidden field `_honey` is filled in is taken as sent by a robot and not kept. With the captcha switched on under Form messages (it is by default), a visitor who sends the form first gets a page that asks for the digits of a picture, and the message is kept once they are right: the theme needs nothing for it. To have the captcha in the form itself, a script fetches `{site:formUrl}?code=1`, which gives a `token` and the picture, `image`, and sends `_token` and the digits typed, `_code`, with the form, as mili does. Without the receiving address a form goes through FormSubmit to the address of `{site:formsubmitId}`. Where the site and the admin share a domain the receiving address is just `/form.php`, which goes on working with another domain and with HTTPS. Written once as a partial of the theme, a form goes into a page with its code: mili has `partials/message-form.twig`, its Contact page takes it with `{include message-form code=message}`, and `assets/js/site.js` sends it without leaving the page.',
                ],
                'example' => <<<'TWIG'
                    <form method="POST" action="{if {site:formUrl}}{site:formUrl}{else}https://formsubmit.co/{site:formsubmitId}{/if}">
                    <input type="hidden" name="_form" value="feedback">
                    <input type="hidden" name="_lang" value="{lang:code}">
                    {form feedback}
                    <label>[label]{if [required]} *{/if}
                    {if [type]='textarea'}<textarea name="[key]"{if [required]} required{/if}></textarea>{else}<input name="[key]" type="[type]"{if [required]} required{/if}>{/if}
                    </label>
                    {/form}
                    <button type="submit">{label:form.submit}</button>
                    </form>
                    TWIG,
                'search' => 'form forms custom 表单 自定义表单 留言 表单留言 询价 feedback formsubmit formUrl code required 验证码 captcha 垃圾信息 spam token',
            ],
        ],
    ],
    [
        'id' => 'search',
        'title' => ['zh' => '站内搜索', 'en' => 'Site search'],
        'intro' => '',
        'items' => [
            [
                'name' => '{search}',
                'code' => '{search:link}  {search:index}  {search:script}',
                'text' => [
                    'zh' => '主题有 `pages/search.twig`，生成时每种语言多一个搜索页（`/search/`、`/zh/search/` …），还有 `/search/语言代号.js`（这种语言所有已发布的内容和单页：标题、地址、摘要、栏目、日期和文字）和 `/search/search.js`（搜索用的脚本）。`{search:link}` 是这一页的语言的搜索页地址，主题没有搜索页时为空；`{search:index}`、`{search:script}` 是搜索页要加载的两个脚本。有搜索页时，栏目的网址不能是 `/search/`。',
                    'en' => 'With `pages/search.twig` in the theme, the build adds a search page in each language (`/search/`, `/zh/search/` …), with `/search/language-code.js` (every published entry and single page of that language: title, address, summary, section, date and text) and `/search/search.js` (the script that searches). `{search:link}` is the address of the search page in the language of the page, empty when the theme has no search page; `{search:index}` and `{search:script}` are the two scripts the search page loads. With a search page, no section can have the address `/search/`.',
                ],
                'example' => <<<'TWIG'
                    <form action="{search:link}" role="search">
                    <input type="search" name="q" aria-label="{label:search.title}">
                    <button>{label:search.button}</button>
                    </form>
                    TWIG,
                'search' => 'search 搜索 站内搜索 search box 搜索框 link index script',
            ],
            [
                'name' => '搜索页 · The search page',
                'code' => 'data-search  data-search-count  data-search-results',
                'text' => [
                    'zh' => '搜索在访客的浏览器里进行：脚本读地址里的 `?q=`，填进 `[data-search]` 表单的 `q`，把含有每个词的页面（在标题、摘要、栏目和文字里找，不分大小写）列进 `[data-search-results]`，每个一行：`<li><a>标题</a><small>栏目 · 日期</small><p>摘要</p></li>`。`[data-search-count]` 显示 `data-some`（`{n}` 换成找到的个数）或 `data-none`。结果只当文字写进页面，不会当 HTML 执行。',
                    'en' => 'The search runs in the browser of the visitor: the script reads `?q=` from the address, puts it in the `q` of the `[data-search]` form and lists the pages that have every word (in the title, summary, section and text, in any case) in `[data-search-results]`, one each: `<li><a>title</a><small>section · date</small><p>summary</p></li>`. `[data-search-count]` shows `data-some` (with `{n}` the number found) or `data-none`. The results go into the page as text, never as HTML.',
                ],
                'example' => <<<'TWIG'
                    <form data-search action="{search:link}" role="search">
                    <input type="search" name="q" aria-label="{label:search.title}">
                    <button>{label:search.button}</button>
                    </form>
                    <p data-search-count data-none="{label:search.none}" data-some="{label:search.some}"></p>
                    <ul data-search-results></ul>
                    <script src="{search:index}" defer></script>
                    <script src="{search:script}" defer></script>
                    TWIG,
                'search' => 'search page results 搜索页 结果 data-search data-search-count data-search-results',
            ],
        ],
    ],
    [
        'id' => 'visit',
        'title' => ['zh' => '访客统计', 'en' => 'Visitor statistics'],
        'intro' => '',
        'items' => [
            [
                'name' => '{visit:code}',
                'code' => '{visit:code}',
                'text' => [
                    'zh' => '一段小脚本：页面打开时，把这一页的地址和访客从哪个网站来（从本站点进来的不算）报告给网站自己的 `/visit.php`；后台「配置 › 统计」填了统计地址时，报告给那个地址。后台把一个 IP 一天算作一个访客，在仪表盘上显示今日、昨日、本月和全部访客，在「配置 › 统计」里列出每个访客的 IP、来源、设备和打开的页面；每条内容的页面一共被打开了多少次，在「内容」的列表里看（访问量）。在「配置 › 统计」关掉统计时它什么都不输出；改了统计设置，网站会重新生成。放在页脚的 `</body>` 前面，每个页面就都有了。它不用 Cookie，访客看不到任何东西。',
                    'en' => 'A small script: when a page opens, it reports the address of the page and the site the visitor came from (not when that is this site) to the site\'s own `/visit.php`, or to the statistics address when Settings › Statistics in the admin has one. The admin counts an IP on a day as one visitor, shows the visitors of today, yesterday, this month and all time on the dashboard, and lists the IP, source, device and pages of each visitor under Settings › Statistics; how often the page of an entry was opened in all is in the lists under Content (Views). With statistics turned off there it prints nothing; the site is built again when the settings change. Put it in the footer before `</body>` and every page has it. It sets no cookie and shows the visitor nothing.',
                ],
                'example' => <<<'TWIG'
                    {visit:code}</body>
                    TWIG,
                'search' => 'visit visitor visitors statistics stats analytics counter 访客 统计 访客统计 流量 计数 ip 来源 code',
            ],
        ],
    ],
    [
        'id' => 'milicms',
        'title' => ['zh' => '版本和更新日志', 'en' => 'Version and changelog'],
        'intro' => '',
        'items' => [
            [
                'name' => '{milicms:changelog}',
                'code' => '{milicms:version}  {milicms:changelog}',
                'text' => [
                    'zh' => '`{milicms:version}` 是正在运行的 MILICMS 的版本，例如 3.1，和后台左上角「网站后台」后面的一样。`{milicms:changelog}` 是 MILICMS 的更新日志：每个版本一个 `<h3>`（版本号和日期），下面一个 `<ul>` 列出新增和改动的地方，新的在前，用这一页的语言（没有这种语言时用英文）。日志写在程序里，不在后台编辑：换了新版本的程序，再生成一次网站，这一页就是最新的。模板 mili 的「更新日志」单页就用它。',
                    'en' => '`{milicms:version}` is the version of the MILICMS that runs, such as 3.1: the same as after Website admin at the top left of the admin. `{milicms:changelog}` is the changelog of MILICMS: an `<h3>` for each version (its number and day) and a `<ul>` of what it added and changed, newest first, in the language of the page (English when it has none in that language). The log comes with the program and is not edited in the admin: with a new version of the program, build the site again and the page is up to date. The Changelog page of the theme mili uses it.',
                ],
                'example' => <<<'TWIG'
                    <p>MILICMS v{milicms:version}</p>
                    <section class="prose">{milicms:changelog}</section>
                    TWIG,
                'search' => 'milicms version changelog release notes history 版本 版本号 更新日志 更新 日志',
            ],
        ],
    ],
    [
        'id' => 'if',
        'title' => ['zh' => '条件判断', 'en' => 'Conditions'],
        'intro' => '',
        'items' => [
            [
                'name' => '{if}',
                'code' => ['zh' => '{if 条件}…{elseif 条件}…{else}…{/if}', 'en' => '{if condition}…{elseif condition}…{else}…{/if}'],
                'text' => [
                    'zh' => '条件成立时输出里面的内容。条件里直接写标签，不加引号：空的、`0` 算不成立，别的算成立，例如 `{if [active]}`、`{if [i]=1}`。只是看有没有填，不用 `{if}`：值是空的元素自动不输出（见「空的自动不输出」）。比较用 `=`、`!=`、`>`、`<`、`>=`、`<=`，并且、或者、不是写 `&&`、`||`、`!`，可以加括号。跟文字比较时，文字放进单引号：`{if [scode]=\'products\'}`；数字不加：`{if [i]=1}`。还能用 Twig 的 `starts with`、`ends with`、`in`。`{elseif 条件}` 和 `{else}` 可以不写。',
                    'en' => 'Prints what is inside when the condition holds. Write tags right in the condition, without quotes: empty and `0` do not hold, anything else does, as in `{if [active]}` and `{if [i]=1}`. Whether something is filled in needs no `{if}`: an element whose values are empty is left out by itself (see Left out when empty). Compare with `=`, `!=`, `>`, `<`, `>=` and `<=`; write and, or and not as `&&`, `||` and `!`, with brackets as needed. Text to compare with goes in single quotes: `{if [scode]=\'products\'}`; numbers need none: `{if [i]=1}`. Twig\'s `starts with`, `ends with` and `in` work too. `{elseif condition}` and `{else}` are optional.',
                ],
                'example' => <<<'TWIG'
                    {nav}
                    {if [scode]!='products' && [active]}<a class="active" href="[link]">[name]</a>{else}<a href="[link]">[name]</a>{/if}
                    {/nav}
                    {if {content:piccount}>1}<p>Gallery</p>{elseif {content:piccount}=1}<p>One photo</p>{else}<p>No photo</p>{/if}
                    TWIG,
                'search' => 'if else elseif condition 判断 条件 如果 否则 比较 and or not && || !',
            ],
            [
                'name' => '常用写法 · Common checks',
                'code' => 'sep=  {first}  {last}  {if [external]}  {lazy}',
                'text' => [
                    'zh' => '有就显示标题：标题和 `<ul>` 写在列表外面，和列表放在一个元素里，列表空着时整个元素自动不输出；至少两项：`{last}{if [i]>1}…{/if}{/last}`；两项之间加逗号：`sep=", "`；在新窗口打开站外链接：`{if [external]}`；第一张图片先加载：`{lazy}`。',
                    'en' => 'A heading only when there are items: write it and the `<ul>` outside the list, in one element with it, which is left out while the list is empty; two or more: `{last}{if [i]>1}…{/if}{/last}`; commas between items: `sep=", "`; open links to other sites in a new tab: `{if [external]}`; the first image loading first: `{lazy}`.',
                ],
                'example' => <<<'TWIG'
                    {sort parent=products}
                    <p>[name]: {sort parent=[scode] sep=", "}<a href="[link]">[name]</a>{/sort}</p>
                    {/sort}
                    TWIG,
                'search' => 'idiom common 常用 有没有 至少 最后一项 第一张 first last comma 逗号 external lazy',
            ],
        ],
    ],
    [
        'id' => 'files',
        'title' => ['zh' => '模板文件', 'en' => 'Template files'],
        'intro' => [
            'zh' => '系统自己只用 `pages/` 里的模板：首页用 home，栏目页和内容页用模型设的模板（栏目可以另选）。`partials/` 是几个页面共用的片段，用 `{include}` 放进页面。',
            'en' => 'The system itself renders only the templates in `pages/`: home for the home page, and for sections and entries the templates their model sets (a section may choose others). `partials/` holds the pieces several pages share, put in with `{include}`.',
        ],
        'items' => [
            [
                'name' => 'pages/home.twig',
                'code' => '',
                'text' => [
                    'zh' => '首页，地址是 `/`（其他语言是 `/zh/` 这样），`{page:route}` 为空。首页没有栏目和内容：`{sort:…}`、`{content:…}` 都是空的，`{list}` 要写栏目（`{list news}`）或 `model=`。每次生成都要用它，不能删。',
                    'en' => 'The home page, at `/` (`/zh/` and so on for other languages), with an empty `{page:route}`. It has no section and no entry: `{sort:…}` and `{content:…}` are empty, and `{list}` needs a section (`{list news}`) or `model=`. Every build renders it, so it must exist.',
                ],
                'example' => <<<'TWIG'
                    {sort parent=products}
                    <a href="[link]">[name]</a>
                    {/sort}
                    TWIG,
                'search' => 'home index 首页 主页',
            ],
            [
                'name' => 'pages/list.twig',
                'code' => '',
                'text' => [
                    'zh' => '通用列表页：模型是「列表」的栏目，列表页模板是 list 时用它。常见的写法（见「配方：栏目页」）：列出这个栏目和下面各级栏目的内容，每条一张卡片（第一张图、日期、标题、第一个多行文本的开头）；有下级栏目时，上面还有它们的链接。',
                    'en' => 'The generic list page, for a section whose model is a list and whose List template is list. Usually (see Recipe: section page) it lists the entries of the section and of every section below it, each as a card with its first photo, date, title and the start of its first multi-line text; above them, links to the sections below, if any.',
                ],
                'example' => <<<'TWIG'
                    {list page}
                    <a href="[link]">[title]</a>
                    {/list}
                    {page:bar}
                    TWIG,
                'search' => 'list generic 列表 列表页 通用 栏目页 section page',
            ],
            [
                'name' => 'pages/page.twig',
                'code' => '',
                'text' => [
                    'zh' => '通用单页：模型是「单页」的栏目（例如关于我们），页面模板是 page 时用它；一条内容也可以在编辑页选它，变成普通的单页。页面的内容用 `{content:…}` 取，标题没填时用栏目名。',
                    'en' => 'The generic single page, for a section whose model is a single page (such as About us) and whose Page template is page; an entry can choose it too, on its edit page, and is a plain single page then. Its content is read with `{content:…}`; without a title, the name of the section is used.',
                ],
                'example' => <<<'TWIG'
                    {set name={content:title default={sort:name}}}
                    <h1>{page:name}</h1>
                    {include entry-fields}
                    TWIG,
                'search' => 'single page 单页 关于我们 about 页面模板',
            ],
            [
                'name' => 'pages/item.twig',
                'code' => '',
                'text' => [
                    'zh' => '通用内容页：每条已发布的内容一个页面，详情页模板是 item 时用它。常见的写法（见「配方：内容页」）：标题和日期，然后用 `partials/entry-fields` 列出所有填了的字段。',
                    'en' => 'The generic entry page: every published entry gets a page, made with this template when its Item template is item. Usually (see Recipe: entry page) it shows the title and date, then every field filled in through `partials/entry-fields`.',
                ],
                'example' => <<<'TWIG'
                    <h1>{content:title}</h1>
                    <time datetime="{content:date}">{content:date}</time>
                    {include entry-fields}
                    TWIG,
                'search' => 'item detail entry 内容页 详情页 详情页模板',
            ],
            [
                'name' => 'pages/newslist.twig',
                'code' => '',
                'text' => [
                    'zh' => '新闻列表：模型 news 的列表页模板，写法和 `list.twig` 一样，新的在前。主题里没有这个文件时，新闻用 `list.twig`。',
                    'en' => 'The news list: the List template of the model news, written as `list.twig` is, the newest first. A theme without this file shows the news with `list.twig`.',
                ],
                'example' => <<<'TWIG'
                    {list order=date num=12 page}
                    <a href="[link]"><strong>[title]</strong> <time datetime="[date]">[date]</time></a>
                    {/list}
                    {page:bar}
                    TWIG,
                'search' => 'newslist news list 新闻 列表 列表页 列表页模板',
            ],
            [
                'name' => 'pages/news.twig',
                'code' => '',
                'text' => [
                    'zh' => '新闻详情：模型 news 的详情页模板，每条新闻一个页面，写法和 `item.twig` 一样。主题里没有这个文件时，新闻用 `item.twig`。',
                    'en' => 'A news entry: the Item template of the model news, one page for each, written as `item.twig` is. A theme without this file shows the news with `item.twig`.',
                ],
                'example' => <<<'TWIG'
                    <h1>{content:title}</h1>
                    <time datetime="{content:date}">{content:date}</time>
                    {include entry-fields}
                    TWIG,
                'search' => 'news detail entry 新闻 详情 内容页 详情页模板',
            ],
            [
                'name' => 'pages/products.twig',
                'code' => '',
                'text' => [
                    'zh' => 'mili 自己的模板，模型 product 的列表页模板：软件产品总览（网址名 products）每个下级栏目一块，块的 `id` 是下级栏目的网址名，里面是它的软件卡片；没有下级栏目的栏目直接列出自己的软件。卡片是片段 `partials/software.twig`：图标字（字段 `mark`）、名称、简介、下载按钮（链接标签 `download.网址名`，没有就用字段 `download`）和开源地址（链接标签 `source.网址名` 或 `github.网址名`），没填的按钮不显示。',
                    'en' => 'A template of mili, the List template of the model product: the software overview (the section with the URL name products) has a block for each section below it, its `id` the URL name of that section, with a card for each piece of software in it; a section with none below it lists its own. A card is the piece `partials/software.twig`: the mark (the field `mark`), the name, the intro, the download button (the link label `download.<url name>`, else the field `download`) and the source button (the link label `source.<url name>` or `github.<url name>`); a button without an address is left out.',
                ],
                'example' => <<<'TWIG'
                    {sort parent={sort:scode}}
                    <section id="[scode]">
                    <h2>[name]</h2>
                    {list [scode]}<a href="[link]">[title]</a>{else}<p>{label:common.soon}</p>{/list}
                    </section>
                    {else}
                    {list}<a href="[link]">[title]</a>{/list}
                    {/sort}
                    TWIG,
                'search' => 'products overview 产品 总览 软件 下级栏目 分类 mili',
            ],
            [
                'name' => 'pages/product.twig',
                'code' => '',
                'text' => [
                    'zh' => 'mili 的软件详情页，模型 product 的详情页模板。它按代号读模型 product 的字段：`mark`、`intro`、`download`、`photos`（多张图片，`{pics photos}`）和 `details`（图文），所以只给模型是 product 的栏目用，别的模型会让生成失败。下载地址和截图没填时，下载按钮和截图自动不输出。',
                    'en' => 'The page of a piece of software in mili, the Item template of the model product. It reads fields of the model product by code: `mark`, `intro`, `download`, `photos` (multiple images, `{pics photos}`) and `details` (rich text), so use it only for sections whose model is product; another model stops the build. Without a download address or photos, the download button and the screenshots are left out by themselves.',
                ],
                'example' => <<<'TWIG'
                    <h1>{content:title}</h1>
                    <p>{content:intro|nl2br}</p>
                    <a class="btn" href="{content:download}">{label:product.download}</a>
                    <div class="shots">
                    {pics photos}<img src="[src]" alt="" {lazy}>{/pics}
                    </div>
                    {content:details}
                    TWIG,
                'search' => 'product detail 产品 软件 详情 下载 download photos 截图 mili',
            ],
            [
                'name' => 'pages/product-….twig',
                'code' => ['zh' => 'pages/详情页模板-网址名.twig', 'en' => 'pages/item-template-url-name.twig'],
                'text' => [
                    'zh' => '给一条内容单独做的页面：文件名是详情页模板的名字，加上 `-` 和内容的网址名。mili 的产品用 product，所以新建一个 `pages/product-oa.twig`，网址名是 `oa` 的产品就自动用它，不用在后台设；没有这种文件的产品用普通的 `product.twig`。想让这条内容用别的页面，在它的编辑页改「页面模板」。这种页面可以写死这条内容自己的介绍和图片，`{content:…}` 一样能用。',
                    'en' => 'A page made for one entry: its file is named after the Item template, then `-` and the URL name of the entry. The products of mili use product, so make a file `pages/product-oa.twig` and the product with the URL name `oa` gets it by itself, with nothing to set in the admin; a product without such a file gets the plain `product.twig`. To give the entry another page, change Page template on its edit page. Such a page may hold the text and pictures of that one entry; `{content:…}` works in it as anywhere else.',
                ],
                'example' => <<<'TWIG'
                    {include header}
                    <h1>{content:title}</h1>
                    <p>{content:intro|nl2br}</p>
                    {content:details}
                    {include footer}
                    TWIG,
                'search' => 'product own page special 专用页面 单独 页面 一条内容 网址名 slug template 产品 介绍',
            ],
            [
                'name' => '选模板 · Choosing a template',
                'code' => 'list_template  item_template',
                'text' => [
                    'zh' => '每种内容在「模型 › 修改」里设好模板：「列表页模板」决定栏目自己的页面（单页模型叫「页面模板」），「详情页模板」决定每条内容的页面，所以产品和新闻的详情页各用各的。栏目默认「跟随模型」；个别栏目要不一样，在「栏目 › 修改」或「栏目」列表里另选，例如 mili 的软件产品栏目和它的下级栏目都跟随模型 product，用 products；服务案例跟随模型 case，用 cases 和 case； newslist 和 news；开发手册的模型也是 news，栏目另选了 manual 和 chapter。可选的是 `pages/` 里除 home 以外的模板，list、item、page 是通用的；新加一个 `pages/jobs.twig`（名字只用小写字母、数字、- 和 _）就会出现在里面，在 `theme.json` 的 `pages` 里还可以给它起名字、归类。一条内容要和别的不一样，在它的编辑页选「页面模板」，选「单页」里的也行。只用来分组的栏目没有自己的页面，但它的内容仍按详情页模板生成。',
                    'en' => 'Each kind of content has its templates set in Models › Edit: the List template makes the page of a section itself (Page template for a single page model), the Item template the page of each entry, so products and news each get their own item page. A section follows its model (As the model); to make one different, choose another template in Sections › Edit or right in the Sections list: in mili, for example, the software section and the sections below it follow the model product and use products, the cases follow the model case and use cases and case, news follow the model news and use newslist and news, and the manual, of the model news too, chooses manual and chapter. The choices are the templates in `pages/` other than home, where list, item and page are the generic ones; a new `pages/jobs.twig` (lowercase letters, digits, - and _) shows up by itself, and `pages` in `theme.json` can give it a name and a group. To make one entry different, choose a Page template on its edit page, one under Single pages too. A section without its own page (Grouping only) has no List template, but its entries still use the Item template.',
                ],
                'example' => '',
                'search' => 'choose template 选择 模板 模型 列表页模板 详情页模板 页面模板 跟随模型 通用 generic 栏目 修改 model',
            ],
            [
                'name' => 'partials/',
                'code' => ['zh' => '{include 名字}', 'en' => '{include name}'],
                'text' => [
                    'zh' => '几个页面共用的片段。mili 有：`header`（从 `<!doctype html>` 开始，`<head>` 里的标题、描述、规范网址和 hreflang，然后是导航、搜索框和 `<main>`），`footer`（从 `</main>` 到 `</html>`，最后是 `{visit:code}`），`breadcrumb` 面包屑，`entry-fields` 一条内容的所有字段，`pagebar` 分页条，`prevnext` 上一条和下一条，`software` 一组软件的卡片，`message-form` 留言表单，`home/` 里是首页的每一块（一块一个文件，`pages/home.twig` 只写顺序），`millie` 页头右边的米莉（`{include millie pose=work}`，pose 是米莉在做什么，例如 work 敲键盘、think 想问题、happy 开心、celebrate 庆祝；`assets/js/millie.js` 把它画出来）。',
                    'en' => 'Pieces several pages share. mili has: `header` (from `<!doctype html>`, with the title, description, canonical link and hreflang inside `<head>`, to the menu, the search box and `<main>`), `footer` (from `</main>` to `</html>`, ending with `{visit:code}`), `breadcrumb`, `entry-fields` (every field of an entry), `pagebar`, `prevnext`, `software` (a group of software cards), `message-form`, the sections of the home page in `home/` (a file for each; `pages/home.twig` only puts them in order) and `millie` (Mili at the right of the page head: `{include millie pose=work}`, where pose is what Mili does, such as work, think, happy or celebrate; `assets/js/millie.js` draws it).',
                ],
                'example' => <<<'TWIG'
                    {include header}
                    {include breadcrumb}
                    {include entry-fields}
                    {include millie pose=think}
                    {include footer}
                    TWIG,
                'search' => 'partial include 片段 包含 header footer head breadcrumb millie 米莉 页头 页脚',
            ],
            [
                'name' => 'assets/',
                'code' => '/assets/…',
                'text' => [
                    'zh' => '主题的样式、脚本、图片和字体。模板里写 `/assets/…`，例如 `/assets/css/site.css`；生成时换成它真正的地址 `/template/主题文件夹/assets/…`，网页直接从主题里读取，不复制到 `html`，所以改了样式、脚本或图片，刷新网页就能看到，不用生成全站（改了 `.twig` 才要；「站点信息 › HTML 目录」选了「生成全量网站」时另外复制一份，只上传 `html` 的网站要重新生成再上传）。只有模板文件里的 `/assets/` 会换：样式文件里写相对地址（`url(../img/bg.webp)`），脚本里要用图片时，用 `new URL(\'../img/bg.webp\', document.currentScript.src)`。只能放网页用得到的文件类型（css、js、png、jpg、webp、gif、ico、woff、woff2、txt、pdf 等），别的文件（例如 .svg、.ttf、.map、.htaccess）会让生成失败，所以图标直接写成模板里的 `<svg>`；动图用 GIF、WebP 或 CSS 动画（mili 里的米莉是 `assets/js/millie.js` 画的 SVG）。`assets/img/favicon.ico` 必须有，它还会复制成 `/favicon.ico`。',
                    'en' => 'The styles, scripts, images and fonts of the theme. A template writes `/assets/…`, such as `/assets/css/site.css`; the build turns that into the real address, `/template/<theme folder>/assets/…`: the pages load the files from the theme itself, no copy goes into `html`, so a changed style, script or picture shows as soon as you reload the page, without a build (only a changed `.twig` needs one; with A whole site chosen for The folder html in Site info a copy is made as well, and a site of which only `html` is uploaded is built and uploaded again). Only the `/assets/` of a template file is turned: a style sheet writes the address from itself (`url(../img/bg.webp)`), and a script that needs a picture uses `new URL(\'../img/bg.webp\', document.currentScript.src)`. Only file types a web page uses may be there (css, js, png, jpg, webp, gif, ico, woff, woff2, txt, pdf and a few more); any other file, such as .svg, .ttf, .map or .htaccess, stops the build, so write icons as `<svg>` in the template; for something that moves use GIF, WebP or a CSS animation (Mili in mili is an SVG that `assets/js/millie.js` draws). `assets/img/favicon.ico` must exist: it is also copied to `/favicon.ico`.',
                ],
                'example' => <<<'TWIG'
                    <link rel="stylesheet" href="/assets/css/site.css">
                    <script src="/assets/js/site.js" defer></script>
                    <img src="/assets/img/mili-face.png" alt="MILICMS">
                    TWIG,
                'search' => 'assets css js 样式 脚本 图片 字体 fonts favicon svg 静态文件',
            ],
            [
                'name' => 'theme.json',
                'code' => '',
                'text' => [
                    'zh' => '主题的名片，每套主题都要有：`name`（1 到 40 个字，在「站点 › 模板」里显示）、`version` 和 `description`，都写成文字。可以再加两样。`pages` 是页面模板在后台里显示的名字，分成 `list` 列表页、`item` 内容页和 `single` 单页三组，写成 `{"list": {"list": "图文列表", "cards": "卡片列表"}}`；没写的模板照样能选，只显示文件名。名称可以写成 `{"zh": "…", "en": "…"}`，跟着后台的语言。第二样是 `starter`，写这套主题需要网站里有的内容；后台「站点 › 模板」的「导入初始内容」把它补进网站，空网站导入以后就能生成。导入只补不改：网站已有的设置、模型、栏目和内容都不动，只补上没有的（栏目的名称和简介还是空的，也会补上）；导入以后网站生成不了的话，什么都不保存，并说明原因。`starter` 有这几部分，都可以不写：`languages` 语言（`code`、`name`、`short`、`hreflang`、`html_lang`、`og_locale`，`default: true` 的是默认语言）；`settings` 站点信息（代号对文字，每种语言一份的写成 `title.en`）；`models` 内容模型（`key`、`name`、`kind` 是 list 或 single，`list_template`、`item_template`，`fields` 里每个字段有 `key`、`name`、`type`，还可以有 `lang_mode`、`grp`、`choices`、`help`、`required`、`label`）；`columns` 栏目（`slug`、`model`、`name`、`intro`，`children` 是下一级栏目，`in_nav` 和 `is_page` 不写就是 true）；`entries` 内容（`column` 是栏目的网址名，列表的内容还要 `slug`，可以有 `date` 和 `status`；`values` 是字段代号对文字）；`slides` 轮播图片（分组代号对一组图片，每张有 `image`，可以有 `link`、`title`、`subtitle`，模板里用 `{slide 分组代号}` 显示；网站里这个分组已经有图片的，不动）；`forms` 表单（代号对一个表单：`name` 是后台显示的名称，`fields` 里每个字段有 `key`、`type`、`label`，必填的写 `required: true`，模板里用 `{form 代号}` 显示；网站里已经有的，不动）。名称、简介和每种语言各一份的字段值，写成 `{"en": "…", "zh": "…"}`；网站有几种语言就要写全，写不全导入后生成会失败。图片写主题文件夹里的 JPG、PNG 或 WebP 文件，例如 `assets/img/photo.jpg`：多图字段写成列表，单图字段和栏目的 `cover` 写一个；导入时存进图片库，和后台上传的一样。`list_template` 和 `item_template` 写 `pages/` 里的文件名，不带 .twig，用在新建的模型和栏目上。网站已有的栏目、已经有内容的模型选的模板不会改，那是原来那套主题的页面，改了原来的主题就不能生成了；这套主题没有那一个时，生成改用默认的页面并给出提示，到后台的「模型」或「栏目」页改选就行。还没有内容的模型会换成这里写的：新网站自带一个代号是 `product` 的模型，选的是 products 和 product 页面模板（mili 有这两个），用它的别的主题要在 `models` 里写 `{"key": "product", "list_template": "list", "item_template": "item"}` 这样的一项，换上自己的。网站生成前必须有的站点信息：`siteName`、`siteUrl`、`email`，以及每种语言的 `title` 和 `description`（写成 `title.en` 这样）；`tagline`、`copyright`、`company.name`、`company.address` 可以不写，写了就每种语言都要写。空网站的 `starter` 要把必须有的都写上，缺了生成会失败。单页栏目（模型是 single）建好时就有自己的内容，`entries` 里写 `column` 和 `values` 就能填它，不用 `slug`。',
                    'en' => 'The card of the theme, which every theme has: `name` (1 to 40 characters, shown under Site › Template), `version` and `description`, all text. It may have two more parts. `pages` gives the page templates the names the admin shows, in three groups: `list`, `item` and `single`, written `{"list": {"list": "With pictures", "cards": "Cards"}}`; a template that is not there can be chosen all the same, by its file name. The names may be written `{"zh": "…", "en": "…"}`, to follow the language of the admin. The other is a `starter`, the content the theme needs the site to have; Import the starter content under Site › Template in the admin adds it to the site, and an empty site builds after that. An import only adds, it never changes: the settings, models, sections and content the site has stay as they are, and only what is missing is added (a section whose name or intro is still empty gets it filled in); if the site could not be built after the import, nothing is saved and the reason is given. A `starter` has these parts, each of them optional: `languages` (`code`, `name`, `short`, `hreflang`, `html_lang` and `og_locale`; the one with `default: true` is the default language); `settings` the site info (a code and a text; one for each language is written `title.en`); `models` (`key`, `name`, `kind` list or single, `list_template` and `item_template`; each of the `fields` has a `key`, a `name` and a `type`, and may have `lang_mode`, `grp`, `choices`, `help`, `required` and `label`); `columns` the sections (`slug`, `model`, `name` and `intro`; `children` are the sections below; `in_nav` and `is_page` are true when left out); `entries` (`column` is the URL name of the section; an entry of a list also needs a `slug` and may have `date` and `status`; `values` is a field code and its text); `slides` (a group code and its slides, each with an `image` and maybe a `link`, a `title` and a `subtitle`, shown by `{slide code}`; a group the site has slides in already stays as it is); `forms` (a code and its form: `name` is what the admin shows, each of the `fields` has a `key`, a `type` and a `label`, and `required: true` when it must be filled in, shown by `{form code}`; a form the site has already stays as it is). Names, intros and field values kept for each language are written `{"en": "…", "zh": "…"}`, and for every language the site has, or the build stops after the import. A photo is a JPG, PNG or WebP file of the theme folder, such as `assets/img/photo.jpg`: a list for a field of several photos, one path for a field of one photo and for the `cover` of a section; the import saves it into the photos as an upload is. `list_template` and `item_template` are the names of files in `pages/`, without .twig, and are used for the models and sections that are made. A section the site has, and a model that already has entries, keep the template they chose: it is a page of the theme the site was made with, and changing it would stop that theme from building. When this theme lacks it the build uses the default page and says so: choose another on the Models or Sections page of the admin. A model that has no entries yet takes the ones written here: a new site has a model with the code `product` that chose the page templates products and product (those of mili), so another theme that uses it writes an item such as `{"key": "product", "list_template": "list", "item_template": "item"}` in `models` to put its own there. A site cannot be built without this site info: `siteName`, `siteUrl` and `email`, and for each language `title` and `description` (written `title.en` and so on); `tagline`, `copyright`, `company.name` and `company.address` may be left out, but once written, in every language. The `starter` for an empty site must have all that is needed. A single page section (its model is single) has its content as soon as it is made, so `entries` fills it with `column` and `values`, without a `slug`.',
                ],
                'example' => <<<'TWIG'
                    {
                      "name": "My theme",
                      "version": "1.0",
                      "description": "What this theme is for.",
                      "pages": {"list": {"list": "With pictures"}, "item": {"item": "Item page"}, "single": {"page": "Single page"}},
                      "starter": {
                        "languages": [{"code": "en", "name": "English", "short": "EN", "hreflang": "en", "html_lang": "en", "og_locale": "en_US", "default": true}],
                        "settings": {"siteName": "My site", "siteUrl": "http://www.example.com", "email": "info@example.com", "whatsapp": "+10000000000", "formsubmitId": "info@example.com",
                          "title.en": "My site", "description.en": "What the site is about.", "tagline.en": "One line.", "copyright.en": "All rights reserved.",
                          "company.name.en": "My Co.", "company.address.en": "1 Example Road"},
                        "models": [{"key": "news", "name": "News", "kind": "list", "list_template": "list", "item_template": "item",
                          "fields": [{"key": "summary", "name": "Summary", "type": "textarea"}]}],
                        "columns": [{"slug": "news", "model": "news", "name": {"en": "News"}, "intro": {"en": "What is new."}}],
                        "entries": [{"column": "news", "slug": "hello", "date": "2026-01-02", "values": {"title": {"en": "Hello"}, "summary": {"en": "The first news."}}}],
                        "slides": {"home": [{"image": "assets/img/hero.jpg", "link": "/news/", "title": {"en": "Welcome"}}]},
                        "forms": {"message": {"name": "Messages", "fields": [{"key": "email", "type": "email", "required": true, "label": {"en": "Email"}}]}}
                      }
                    }
                    TWIG,
                'search' => 'theme.json pages starter 初始内容 主题 名片 导入 languages settings models columns entries slides forms 轮播 表单 示例内容 版本',
            ],
            [
                'name' => '生成模板',
                'code' => '',
                'text' => [
                    'zh' => '调试器的「生成模板」把一套做好的静态网页做成这样的模板：把网站的文件夹拖到调试器的窗口上，或者运行 `php mili/debugger.php make 文件夹`。写出的文件在网页所在文件夹的 `cms模板/` 里：模板文件夹（`theme.json` 带 `starter`，还有 `pages`、`partials`、`assets`、`lang`）、`栏目导入.csv` 和 `转换报告.txt`。导航、栏目链接、内容列表、分页条、当前位置、正文、日期、作者、参数、上一篇和下一篇、网站信息和首页轮播换成标签，用的就是这份手册里的简写（`{list news num=5}`、`[title]`、`{if [link]}`），其余照原样留着；样式、脚本和图片复制到 `assets`。最后用新模板试生成一次，报告里写着每个网页和原网页有多像。模板要看一遍再用：网页里的表单不会换成自定义表单。`栏目导入.csv` 和「网站 › 栏目 › 导出」的 CSV 一样，在「栏目 › 导入」导进网站：只补网站没有的栏目，已有的不改；新栏目要用而网站没有的模型（例如 news）从模板的 starter 里建，所以先把模板文件夹放进 `template/`。',
                    'en' => '生成模板 in the debugger makes a theme like this one from a set of static pages: drop the folder of the site on the debugger\'s window, or run `php mili/debugger.php make folder`. It writes into `cms模板/` in the folder of the pages: the theme (`theme.json` with a `starter`, and `pages`, `partials`, `assets`, `lang`), `栏目导入.csv` and `转换报告.txt`. The menu, section links, lists of entries, page bars, the breadcrumb, the body, dates, authors, specs, previous and next, the details of the site and the slideshow of the home page become tags, in the short forms of this manual (`{list news num=5}`, `[title]`, `{if [link]}`); the rest stays as written, and the styles, scripts and pictures are copied into `assets`. At the end it builds a site with the new theme, and the report says how alike each page came out. Look through the theme before you use it: forms in the pages are not turned into custom forms. `栏目导入.csv` is a CSV like the one of Website › Sections › Export, for Sections › Import: it adds the sections the site lacks and changes none it has; a model a new section needs that the site lacks (such as news) is made from the theme\'s starter, so put the theme folder into `template/` first.',
                ],
                'example' => <<<'TWIG'
                    {# A slideshow of the home page, as 生成模板 writes it #}
                    <div class="carousel-inner">
                    {slide home}<div class="carousel-item{first} active{/first}">
                    {if [link]}<a href="[link]">{/if}<img src="[src]" alt="[title]">{if [link]}</a>{/if}
                    <div class="carousel-caption"><h2>[title]</h2><p>[subtitle]</p></div>
                    </div>
                    {/slide}
                    </div>
                    TWIG,
                'search' => '生成模板 自动 静态网页 html 转换 模板 cms模板 栏目导入 导入 导出 转换报告 maker make 调试器',
            ],
        ],
    ],
    [
        'id' => 'twig',
        'title' => ['zh' => 'Twig 进阶', 'en' => 'Twig, advanced'],
        'intro' => [
            'zh' => 'cms 标签在生成前先变成 Twig 再运行，所以模板里也能直接写 Twig，两种写法可以在一个文件里混用。标签够用时不必看这几节；要做标签做不到的计算、排序或筛选时，用下面的变量和函数。',
            'en' => 'The cms tags turn into Twig before a page is rendered, so a template may use Twig as well, and both may share a file. While the tags do what you need, you can skip these parts; for sums, sorting or filtering the tags cannot do, use the variables and functions below.',
        ],
        'items' => [
            [
                'name' => 'Twig',
                'code' => '{{ … }}  {% … %}  {# … #}',
                'text' => [
                    'zh' => '`{{ … }}` 输出一个值，`{% … %}` 做判断（if）、循环（for）、设变量（set），`{# … #}` 是注释。用 `.` 或 `[ ]` 取数组里的值，`~` 连接文字，`|` 后面是过滤器，例如 `|upper`。',
                    'en' => '`{{ … }}` prints a value, `{% … %}` runs logic such as if, for and set, and `{# … #}` is a comment. Read a key with `.` or `[ ]`, join texts with `~`, and apply a filter after `|`, such as `|upper`.',
                ],
                'example' => <<<'TWIG'
                    {% set title = setting('title.' ~ lang) %}
                    <h1>{{ title }}</h1>
                    {% for c in children()|filter(c => c.route) %}
                    <a href="{{ page_url(lang, c.route) }}">{{ c.name[lang] ~ ' →' }}</a>
                    {% endfor %}
                    <p>{{ lang|upper }}</p>
                    TWIG,
                'search' => 'twig syntax 语法 输出 output if for set 循环 判断 变量 filter 过滤器',
            ],
            [
                'name' => '标签和 Twig · Tags and Twig',
                'code' => '{label:x} = {{ t(\'x\') }}',
                'text' => [
                    'zh' => '每个标签都对应一段 Twig：`{label:x}` 是 `{{ t(\'x\') }}`，`{site:x}` 近似 `{{ setting(\'x\') }}`，`{page:x}` 是 `{{ x }}`，`{set a=1}` 是 `{% set a = 1 %}`，`{include x}` 是 `{% include \'partials/x.twig\' %}`，`{if c}` 是 `{% if c %}`，`{first}` 是 `{% if loop.first %}`，列表是一个 `{% for %}`。Twig 里设的变量，标签里用 `{page:名字}` 取；`{set}` 设的值，Twig 里直接用它的名字。',
                    'en' => 'Each tag stands for some Twig: `{label:x}` is `{{ t(\'x\') }}`, `{site:x}` is close to `{{ setting(\'x\') }}`, `{page:x}` is `{{ x }}`, `{set a=1}` is `{% set a = 1 %}`, `{include x}` is `{% include \'partials/x.twig\' %}`, `{if c}` is `{% if c %}`, `{first}` is `{% if loop.first %}` and a list is a `{% for %}`. A variable Twig sets is `{page:name}` in tags; a value `{set}` gives is used by its name in Twig.',
                ],
                'example' => <<<'TWIG'
                    {% set n = entries(column('products'), {deep: true})|length %}
                    <p>{page:n} products in {sort:name}</p>
                    TWIG,
                'search' => 'twig tags mix 混用 对应 转换 compile',
            ],
            [
                'name' => '沙箱 · Sandbox',
                'code' => '',
                'text' => [
                    'zh' => '模板在沙箱里运行：只能用本页列出的标签、过滤器、测试和函数；不能运行 PHP、读文件、调用对象的方法或访问数据库，拿到的内容都是普通数组。有意不提供的有：函数 `constant()`、`source()`、`attribute()`、`dump()`，还有 `date()` 和 `random()`（同样的内容每次要生成同样的页面），以及过滤器 `shuffle` 和 `invoke`。用了不允许的东西，生成就会失败。',
                    'en' => 'Templates run in a sandbox: only the tags, filters, tests and functions listed on this page work. A template cannot run PHP, read files, call methods of objects or reach the database; it gets the content as plain arrays. Left out on purpose: the functions `constant()`, `source()`, `attribute()` and `dump()`, also `date()` and `random()` (the same content must give the same pages on every build), and the filters `shuffle` and `invoke`. Anything not allowed stops the build.',
                ],
                'example' => '',
                'search' => 'sandbox security 沙箱 安全 不允许 not allowed php dump random date',
            ],
            [
                'name' => '变量不存在 · Missing values',
                'code' => "?? ''  is defined",
                'text' => [
                    'zh' => '用了这个页面没有的变量（例如首页上的 `entry`），或者数组里没有的键，生成就会失败，不会悄悄留空。可能没有的值，用 `??` 给一个默认值，或者先用 `is defined` 判断。',
                    'en' => 'A variable the page does not have (such as `entry` on the home page), or a key that is not there, stops the build instead of printing nothing. For a value that may be missing, give a default with `??` or test it first with `is defined`.',
                ],
                'example' => <<<'TWIG'
                    {% set intro = entry.fields.intro[lang] ?? '' %}
                    {% if entry is defined %}<h1>{{ entry.title[lang] }}</h1>{% endif %}
                    TWIG,
                'search' => 'strict undefined variable key missing default 不存在 默认值 defined',
            ],
        ],
    ],
    [
        'id' => 'variables',
        'title' => ['zh' => 'Twig：页面变量', 'en' => 'Twig: page variables'],
        'intro' => [
            'zh' => '每个页面都有前七个变量；`column`、`entry`、`trail` 只在写明的页面上有，在别的页面用会让生成失败。',
            'en' => 'Every page gets the first seven variables; `column`, `entry` and `trail` only on the pages named, and using them elsewhere stops the build.',
        ],
        'items' => [
            [
                'name' => 'lang',
                'code' => '{{ lang }}',
                'text' => [
                    'zh' => '正在生成的语言的代号，例如 en、zh、fr。用它从多语言的值里取当前语言：`column.name[lang]`。',
                    'en' => 'The code of the language being built, such as en, zh or fr. Use it to pick the current language from a text in several languages: `column.name[lang]`.',
                ],
                'example' => <<<'TWIG'
                    <h1>{{ column.name[lang] }}</h1>
                    <meta name="keywords" content="{{ setting('keywords.' ~ lang) }}">
                    TWIG,
                'search' => 'language code 语言 代号 当前语言',
            ],
            [
                'name' => 'language',
                'code' => '{{ language.html_lang }}',
                'text' => [
                    'zh' => '正在生成的语言，在「语言」页设置：`code` 代号，`name` 名称（例如 English），`short` 切换按钮上的简称（EN），`hreflang`、`html_lang`、`og_locale` 分别用于 hreflang 链接、`<html lang>` 和 og:locale，`is_default` 默认语言为 1，其他为 0。',
                    'en' => 'The language being built, set on the Languages page: `code`, `name` (such as English), `short` for the switch button (EN), `hreflang`, `html_lang` and `og_locale` for the hreflang links, `<html lang>` and og:locale, and `is_default`, 1 for the default language and 0 for the others.',
                ],
                'example' => <<<'TWIG'
                    <html lang="{{ language.html_lang }}">
                    <meta property="og:locale" content="{{ language.og_locale }}">
                    <button type="button">{{ language.short }}</button>
                    TWIG,
                'search' => 'language 语言 html_lang hreflang og_locale short name is_default 简称',
            ],
            [
                'name' => 'languages',
                'code' => '{% for l in languages %}',
                'text' => [
                    'zh' => '所有启用的语言，按「语言」页的顺序，每个的键和 `language` 一样。用来做语言切换和 hreflang 链接。',
                    'en' => 'Every enabled language, in the order of the Languages page, each with the same keys as `language`. Use it for the language switch and the hreflang links.',
                ],
                'example' => <<<'TWIG'
                    {% for l in languages %}
                    <link rel="alternate" hreflang="{{ l.hreflang }}" href="{{ base_url ~ page_url(l.code, route) }}">
                    {% endfor %}
                    TWIG,
                'search' => 'languages 语言 切换 switch hreflang alternate',
            ],
            [
                'name' => 'default_lang',
                'code' => '{{ default_lang }}',
                'text' => [
                    'zh' => '默认语言的代号，它的页面在网站根目录。',
                    'en' => 'The code of the default language, whose pages are at the root of the site.',
                ],
                'example' => <<<'TWIG'
                    <link rel="alternate" hreflang="x-default" href="{{ base_url ~ page_url(default_lang, route) }}">
                    TWIG,
                'search' => 'default language 默认语言 x-default',
            ],
            [
                'name' => 'base_url',
                'code' => '{{ base_url }}',
                'text' => [
                    'zh' => '「站点 › 站点信息」里的正式网址，去掉末尾的 `/`，例如 `https://www.example.com`。规范网址、og: 标签这类要写完整网址的地方用它。',
                    'en' => 'The Site URL from the Site info page, without the trailing `/`, such as `https://www.example.com`. Use it where a full address is needed, such as the canonical link and og: tags.',
                ],
                'example' => <<<'TWIG'
                    <link rel="canonical" href="{{ base_url ~ page_url(lang, route) }}">
                    <meta property="og:image" content="{{ base_url }}/assets/img/og-image.png">
                    TWIG,
                'search' => 'base url site address domain 正式网址 域名 canonical og',
            ],
            [
                'name' => 'year',
                'code' => '{{ year }}',
                'text' => [
                    'zh' => '生成时的年份（数字），用在版权行。',
                    'en' => 'The year of the build, as a number, for the copyright line.',
                ],
                'example' => <<<'TWIG'
                    <p>© {{ year }} {{ setting('company.name.' ~ lang) }} {{ setting('copyright.' ~ lang) }}</p>
                    TWIG,
                'search' => 'year copyright 年份 版权',
            ],
            [
                'name' => 'route',
                'code' => '{{ route }}',
                'text' => [
                    'zh' => '这个页面在语言目录下的地址：首页为空，栏目页像 `products/`，内容页像 `products/smart-appliances/mini-fan/`，都以 `/` 结尾。配合 `page_url()` 得到这一页在别的语言里的地址，也能看出当前在哪个栏目下。',
                    'en' => 'The address of this page below the language folder: empty for the home page, like `products/` for a section, like `products/smart-appliances/mini-fan/` for an entry, ending in `/`. With `page_url()` it gives this page in another language; it also tells which section the visitor is in.',
                ],
                'example' => <<<'TWIG'
                    {% for l in languages %}<a href="{{ page_url(l.code, route) }}">{{ l.name }}</a>{% endfor %}
                    <a href="{{ page_url(lang, 'products/') }}"{% if route starts with 'products/' %} aria-current="page"{% endif %}>{{ column('products').name[lang] }}</a>
                    TWIG,
                'search' => 'route address path url 地址 路径 当前页面',
            ],
            [
                'name' => 'column',
                'code' => '{{ column.name[lang] }}',
                'text' => [
                    'zh' => '栏目页和内容页上才有：这个栏目，内容页上是这条内容所在的栏目。键见「数据结构」里的 column。首页没有。',
                    'en' => 'On the page of a section, and on an entry page (the section the entry is in). For its keys see column under Data shapes. The home page has none.',
                ],
                'example' => <<<'TWIG'
                    <h1>{{ column.name[lang] }}</h1>
                    <p>{{ column.intro[lang] }}</p>
                    TWIG,
                'search' => 'column section 栏目 当前栏目',
            ],
            [
                'name' => 'entry',
                'code' => '{{ entry.title[lang] }}',
                'text' => [
                    'zh' => '只在内容页上有：这条内容。键见「数据结构」里的 entry。',
                    'en' => 'Only on an entry page: the entry. For its keys see entry under Data shapes.',
                ],
                'example' => <<<'TWIG'
                    <h1>{{ entry.title[lang] }}</h1>
                    TWIG,
                'search' => 'entry item 内容 当前内容 详情',
            ],
            [
                'name' => 'trail',
                'code' => '{% for c in trail %}',
                'text' => [
                    'zh' => '栏目页和内容页上才有：从顶级栏目一直到 `column` 的栏目（`column` 本身在最后）。中间可能有只用来分组、没有页面的栏目，它们的 `route` 是 null。用来做面包屑。',
                    'en' => 'On the page of a section and on an entry page: the sections from the top down to `column` (`column` itself last). It can hold sections that only group and have no page; their `route` is null. Use it for breadcrumbs.',
                ],
                'example' => <<<'TWIG'
                    {% for c in trail|filter(c => c.route) %}<a href="{{ page_url(lang, c.route) }}">{{ c.name[lang] }}</a> › {% endfor %}
                    TWIG,
                'search' => 'trail breadcrumb 面包屑 上级栏目 parents 路径',
            ],
            [
                'name' => 'title · description',
                'code' => '{% set title = … %}',
                'text' => [
                    'zh' => '系统不提供这两个变量：每个页面模板自己设，页头的片段（例如 partials/header.twig）把它们写进 `<title>`、网页描述和 og: 标签。新建页面模板时也要设，不然生成失败。',
                    'en' => 'Not given by the system: each page template sets them, and the piece with the head of the page (such as partials/header.twig) writes them into `<title>`, the meta description and the og: tags. A new page template must set them too, or the build fails.',
                ],
                'example' => <<<'TWIG'
                    {% set title = entry.title[lang] ~ ' — MILICMS' %}
                    {% set description = column.intro[lang] %}
                    TWIG,
                'search' => 'title description seo meta 标题 描述 网页标题',
            ],
        ],
    ],
    [
        'id' => 'data',
        'title' => ['zh' => 'Twig：数据结构', 'en' => 'Twig: data shapes'],
        'intro' => [
            'zh' => '变量和函数给的都是普通数组。多语言的文字是「语言代号 → 文字」的表，例如 `{en: "About", zh: "关于"}`，写 `x.name[lang]` 取当前语言。下面列的就是全部的键，用了没有的键会让生成失败。',
            'en' => 'Variables and functions give plain arrays. A text in several languages is a map from language code to text, such as `{en: "About", zh: "关于"}`: write `x.name[lang]` for the current language. The keys below are all there is; a key that is not there stops the build.',
        ],
        'items' => [
            [
                'name' => 'column',
                'code' => '{id, parent, slug, route, name{}, intro{}, cover, is_page, in_nav, model, list_template, item_template, page, jump{}, link_new}',
                'text' => [
                    'zh' => '一个栏目（`column`、`trail`、`column()`、`children()` 给的）：`parent` 上级栏目的 id，顶级为 null；`slug` 网址名；`route` 它的页面地址，只用来分组的栏目为 null；`name`、`intro` 各语言的名称和简介；`cover` 封面的文件名或 null；`is_page` 有自己的页面；`in_nav` 勾选了「显示在网站导航里」；`model` 模型代号；`list_template`、`item_template` 它用的模板名：栏目自己选的，没选就是模型的；`page` 单页栏目的内容（结构同 entry），否则为 null；`off` 单页在后台关掉了：这时 `route`、`page` 为 null，也不在导航里，`{sort:link …}` 为空，只有这个链接的元素自动不输出；`jump` 后台设了「跳转链接」时，是每种语言跳去的地址，否则为 null：用 cms 标签的 `[link]` 时不用管它，自己用 `route` 写地址时，打开后也会自动跳过去；`link_new` 它的「打开方式」是不是「新页面打开」。',
                    'en' => 'A section (from `column`, `trail`, `column()` and `children()`): `parent`, the id of the section above, null at the top; `slug`, its URL name; `route`, the address of its page, null when it only groups; `name` and `intro` (its Summary) in each language; `cover`, the file of its Cover image or null; `is_page`, whether it has its own page; `in_nav`, "Show in the site navigation" is ticked; `model`, the code of its model; `list_template` and `item_template`, the names of the templates it uses: its own choice, else its model\'s; `page`, the content of a single-page section (shaped like an entry), else null; `off`, whether a single page is switched off in the admin: its `route` and `page` are null then, it is not in the navigation, `{sort:link …}` is empty and an element with only this link is left out; `jump`, where a Redirect link set in the admin leads in each language, else null: `[link]` of the cms tags sees to it, and an address you write yourself from `route` leads on to it as well; `link_new`, whether it is set to open in a new page.',
                ],
                'example' => <<<'TWIG'
                    <a href="{{ page_url(lang, c.route) }}">{{ c.name[lang] }}</a>
                    {% if c.cover %}<img src="{{ photo_url(c.cover) }}" alt="">{% endif %}
                    TWIG,
                'search' => 'section column 栏目 slug 网址名 route cover 封面 in_nav 导航 is_page parent 上级 model 模型',
            ],
            [
                'name' => 'entry',
                'code' => '{id, column, slug, route, title{}, date, pinned, featured, fields{}}',
                'text' => [
                    'zh' => '一条内容（`entry`、`entries()`、`column.page` 给的），只有已发布的：`column` 所在栏目的 id；`slug` 网址名；`route` 页面地址，在上面最近一个有页面的栏目的地址下（单页内容就是栏目的地址）；`title` 各语言的标题；`date` 日期，像 `2026-12-01`，没填为空；`pinned`、`featured` 有没有打开「置顶」「推荐」；`fields` 其他字段，按字段代号（标题不在里面）。',
                    'en' => 'An entry (from `entry`, `entries()` and `column.page`), published ones only: `column`, the id of its section; `slug`, its URL name; `route`, the address of its page, below the address of the nearest section above that has a page (single-page content has the address of its section); `title` in each language; `date`, like `2026-12-01`, empty when not set; `pinned` and `featured`, whether these switches are on; `fields`, its other fields by code (the title is not among them).',
                ],
                'example' => <<<'TWIG'
                    <a href="{{ page_url(lang, item.route) }}">{{ item.title[lang] }}</a>
                    {% if item.date %}<time datetime="{{ item.date }}">{{ item.date }}</time>{% endif %}
                    TWIG,
                'search' => 'entry item 内容 title 标题 date 日期 slug 网址名 fields 字段 published 发布',
            ],
            [
                'name' => 'entry.fields',
                'code' => 'entry.fields.<code>',
                'text' => [
                    'zh' => '字段的值按类型给：一张图片是文件名或 null，多张图片是文件名列表（没有时为空列表），交给 `photo_url()`。其他类型「所有语言用同一个」时是一段文字，「每种语言分别填写」时是按语言的表，「每条内容自己选」两种都可能，所以用 `field_text(值, lang)` 读最稳。开关是 `1` 或空，单选是选中的文字，图文是过滤过的 HTML（用 `|raw` 输出），多行文本用 `|nl2br`。',
                    'en' => 'A field value by its type: a Single image gives a file name or null, Multiple images a list of file names (empty when none), for `photo_url()`. Other types give one text when the field is Same for all languages, a map by language when Separate for each language, and either one when Chosen per entry, so read them with `field_text(value, lang)`. A Switch is `1` or empty, a Single choice the chosen text, Rich text filtered HTML (print it with `|raw`), and a Multi-line text wants `|nl2br`.',
                ],
                'example' => <<<'TWIG'
                    {% for file in entry.fields.photos %}<img src="{{ photo_url(file) }}" alt="">{% endfor %}
                    <p>{{ field_text(entry.fields.intro, lang)|nl2br }}</p>
                    <div>{{ field_text(entry.fields.details, lang)|raw }}</div>
                    TWIG,
                'search' => 'field value 字段 值 image images 图片 photos switch 开关 select 单选 richtext 图文 lang_mode 语言',
            ],
            [
                'name' => 'field',
                'code' => '{id, model_id, key, name, type, lang_mode, required, grp, label{}, choices}',
                'text' => [
                    'zh' => '模型的一个字段（`fields()` 给的，在「模型」里设置）：`key` 代号，`entry.fields[key]` 就是它的值；`name` 后台里的名称；`label` 各语言「网站上显示的名称」；`type` 是 text、textarea、richtext、number、date、url、select、switch、image、images 之一；`lang_mode` 是 each、shared 或 either；`required` 必填为 1，否则为 0；`grp` 分组，例如 specs，没有为空；`choices` 单选的选项列表。',
                    'en' => 'A field of a model (from `fields()`, set on the Models page): `key`, its code, so `entry.fields[key]` is its value; `name`, its name in the admin; `label`, its Name shown on the site, in each language; `type`, one of text, textarea, richtext, number, date, url, select, switch, image and images; `lang_mode`, each, shared or either; `required`, 1 when Required is ticked, else 0; `grp`, its Group, such as specs, empty when none; `choices`, the options of a Single choice field.',
                ],
                'example' => <<<'TWIG'
                    {% for f in fields('product', 'specs') %}
                    <tr><th>{{ f.label[lang] }}</th><td>{{ field_text(entry.fields[f.key], lang) }}</td></tr>
                    {% endfor %}
                    TWIG,
                'search' => 'field model 字段 模型 key 代号 label 名称 type 类型 grp 分组 specs choices 选项 required 必填',
            ],
            [
                'name' => 'slide',
                'code' => '{image, link, title{}, subtitle{}}',
                'text' => [
                    'zh' => '一张轮播图片（`slides()` 给的，在「扩展 › 轮播图片」设置）：`image` 图片文件名，交给 `photo_url()`；`link` 点击后去的地址，可以为空；`title`、`subtitle` 各语言的标题和副标题，可以不填，用 `field_text()` 读。',
                    'en' => 'A slide (from `slides()`, set in Extensions › Slides): `image`, the photo file, for `photo_url()`; `link`, where a click goes, may be empty; `title` and `subtitle` in each language, may be left empty, read with `field_text()`.',
                ],
                'example' => <<<'TWIG'
                    <img src="{{ photo_url(s.image) }}" alt="{{ field_text(s.title, lang) }}">
                    {% if s.link %}<a href="{{ s.link }}">{{ field_text(s.subtitle, lang) }}</a>{% endif %}
                    TWIG,
                'search' => 'slide 轮播 图片 image link 链接 title subtitle 标题 副标题',
            ],
            [
                'name' => 'link',
                'code' => '{name, url, logo}',
                'text' => [
                    'zh' => '一个友情链接（`links()` 给的，在「扩展 › 友情链接」设置）：`name` 名称，所有语言一样；`url` 网址；`logo` 图片文件名，没有时为 null。',
                    'en' => 'A link (from `links()`, set in Extensions › Links): `name`, the same in every language; `url`, the address; `logo`, a photo file, or null when there is none.',
                ],
                'example' => <<<'TWIG'
                    <a href="{{ l.url }}">{% if l.logo %}<img src="{{ photo_url(l.logo) }}" alt="">{% endif %}{{ l.name }}</a>
                    TWIG,
                'search' => 'link 友情链接 partner url logo 网址',
            ],
            [
                'name' => 'form',
                'code' => '{code, name, fields: [{key, type, required, label{}}]}',
                'text' => [
                    'zh' => '一个自定义表单（`form()` 给的，在「扩展 › 自定义表单」设置）：`code` 代号；`name` 名称，所有语言一样；`fields` 按顺序的字段，每个有 `key`（邮件里这一项的名字）、`type`（text、textarea、email 或 tel）、`required`（true 或 false）和各语言的 `label`。',
                    'en' => 'A form (from `form()`, set in Extensions › Forms): `code`; `name`, the same in every language; `fields` in order, each with `key` (the name of the value in the e-mail), `type` (text, textarea, email or tel), `required` (true or false) and `label` in each language.',
                ],
                'example' => <<<'TWIG'
                    {% set f = form('feedback') %}
                    <h2>{{ f.name }}</h2>
                    {% for x in f.fields %}<p>{{ x.key }}: {{ x.label[lang] }}{% if x.required %} *{% endif %}</p>{% endfor %}
                    TWIG,
                'search' => 'form 表单 自定义表单 fields 字段 email tel textarea required 必填',
            ],
        ],
    ],
    [
        'id' => 'functions',
        'title' => ['zh' => 'Twig：函数', 'en' => 'Twig: functions'],
        'intro' => [
            'zh' => '系统给模板的函数。参数里的名字是加引号的文字，例如 `column(\'products\')`。写明「生成失败」的，提示里会有模板文件和行号。',
            'en' => 'The functions the system gives templates. Names in arguments are texts in quotes, such as `column(\'products\')`. Where a function stops the build, the message names the template file and line.',
        ],
        'items' => [
            [
                'name' => 't()',
                'code' => 't(key)',
                'text' => [
                    'zh' => '一个标签（在「标签」页编辑），那里没有的用网站模板自带的文字（`lang/语言代号.json`）。单行文本、多行文本返回当前语言的文字，输出时转义；编辑器返回 HTML，原样输出；时间返回日期，像 `2026-12-01`；开关开着返回 `1`，关着为空；链接返回填的网址；图片和附件返回文件的地址 `/upload/media/…`，没上传时为空。每个标签都可以在「标签」页删除：「标签」页和模板的 lang 文件里都没有的，返回它的代号（例如 `hero.lead`），网页上就显示这个代号，生成照常完成，生成报告里列出这些标签。用「新增标签」建的标签叫「分组.代号」，例如 `custom.hotline`。',
                    'en' => 'A label (edited on the Labels page), else the theme\'s own word (`lang/<code>.json`). A Single-line text or Multi-line text label gives its text in the current language, escaped when printed; a Rich text label gives HTML, printed as it is; a Time label gives its date, like `2026-12-01`; a Switch gives `1` when on and empty when off; a Link gives the address filled in; an Image or Attachment label gives the address of its file (`/upload/media/…`), empty when nothing is uploaded. Any label may be deleted on the Labels page: a name found neither there nor in the theme\'s lang file gives the name itself (such as `hero.lead`), which the page then shows; the build still finishes and its report lists these labels. A label made with Add label is named group.code, such as `custom.hotline`.',
                ],
                'example' => <<<'TWIG'
                    <p class="lead">{{ t('hero.lead') }}</p>
                    <button type="submit">{{ t('form.submit') }}</button>
                    {% for k in ['email', 'phone', 'fax'] %}<dt>{{ t('contact.' ~ k) }}</dt>{% endfor %}
                    TWIG,
                'search' => 'label text translation ui 标签 文字 翻译 缺少标签 richtext 编辑器 switch 开关 image 图片 file 附件 date 时间 url 链接',
            ],
            [
                'name' => 'fmt()',
                'code' => 'fmt(text, values)',
                'text' => [
                    'zh' => '把文字里的 `{名字}` 换成 values 里同名的值（名字只用字母、数字和 _），没给值的占位符原样留着。常和 `t()` 一起用：标签里写占位符，模板填进去。返回普通文字，输出时转义。',
                    'en' => 'Replaces each `{name}` in the text with the value of the same name in values (names are letters, digits and _); a placeholder with no value stays as it is. Mostly used with `t()`: the label holds the placeholder and the template fills it in. Returns plain text, escaped when printed.',
                ],
                'example' => <<<'TWIG'
                    {# category.inquire is "Inquire about {name}" #}
                    {{ fmt(t('category.inquire'), {name: sub.name[lang]}) }}
                    {{ fmt(t('product.showImage'), {n: loop.index, total: loop.length}) }}
                    TWIG,
                'search' => 'format placeholder 占位符 替换 fmt {name}',
            ],
            [
                'name' => 'page_url()',
                'code' => 'page_url(lang, route)',
                'text' => [
                    'zh' => '一个页面在某种语言里的地址：默认语言是 `/` 加 route，其他语言是 `/语言代号/` 加 route。route 为空就是首页；栏目和内容的地址在它们的 `route` 键里。只用来分组的栏目 route 是 null，传进来生成会失败，先用 `|filter(c => c.route)` 过滤；地址也必须是这次生成的页面，不然断链检查会让生成失败。',
                    'en' => 'The address of a page in a language: `/` plus the route for the default language, `/code/` plus the route for the others. An empty route is the home page; sections and entries carry theirs in the key `route`. A section that only groups has a null route, which stops the build, so filter with `|filter(c => c.route)`; the address must also be a page of this build, or the link check stops the build.',
                ],
                'example' => <<<'TWIG'
                    <a href="{{ page_url(lang, '') }}">{{ t('category.home') }}</a>
                    <a href="{{ page_url(lang, item.route) }}">{{ item.title[lang] }}</a>
                    <a href="{{ page_url(l.code, route) }}">{{ l.name }}</a>
                    TWIG,
                'search' => 'url address link href route 地址 链接 网址 page 页面',
            ],
            [
                'name' => 'photo_url()',
                'code' => 'photo_url(file)',
                'text' => [
                    'zh' => '后台上传的图片在网站上的地址：`/upload/media/` 加文件名。用于图片字段、栏目封面、轮播图片、友情链接 logo，以及 `setting(\'image.logo\')` 这类设置里的图片。没有文件（null 或空）时生成会失败，先用 `{% if %}` 判断。',
                    'en' => 'The address on the site of a photo uploaded in the admin: `/upload/media/` plus the file name. Use it for photo fields, section covers, slides, link logos and photos kept in settings such as `setting(\'image.logo\')`. Without a file (null or empty) the build stops, so check with `{% if %}` first.',
                ],
                'example' => <<<'TWIG'
                    {% if cat.cover %}<img src="{{ photo_url(cat.cover) }}" alt="">{% endif %}
                    {% set logo = setting('image.logo') %}
                    <img src="{{ logo ? photo_url(logo) : '/assets/img/mili-face.png' }}" alt="MILICMS">
                    TWIG,
                'search' => 'photo image picture url 图片 照片 地址 cover 封面 logo upload/media',
            ],
            [
                'name' => 'whatsapp_link()',
                'code' => 'whatsapp_link(number)',
                'text' => [
                    'zh' => 'WhatsApp 聊天链接：`https://wa.me/` 加号码里的数字（空格、+ 和 - 都去掉）。',
                    'en' => 'A WhatsApp chat link: `https://wa.me/` plus the digits of the number (spaces, + and - are dropped).',
                ],
                'example' => <<<'TWIG'
                    <a href="{{ whatsapp_link(setting('whatsapp')) }}">{{ setting('whatsapp') }}</a>
                    TWIG,
                'search' => 'whatsapp wa.me chat 聊天 号码 联系',
            ],
            [
                'name' => 'tel_link()',
                'code' => 'tel_link(number)',
                'text' => [
                    'zh' => '电话链接：`tel:` 加号码里的数字和 +，手机上点一下就能拨号。',
                    'en' => 'A phone link: `tel:` plus the digits and + of the number, so a tap on a phone dials it.',
                ],
                'example' => <<<'TWIG'
                    {% set phone = setting('company.phone') %}
                    {% if phone %}<a href="{{ tel_link(phone) }}">{{ phone }}</a>{% endif %}
                    TWIG,
                'search' => 'tel phone call 电话 手机 拨号',
            ],
            [
                'name' => 'setting()',
                'code' => 'setting(key)',
                'text' => [
                    'zh' => '「站点」（站点信息、公司信息）里的一项设置，返回文字，没设置时为空，不会让生成失败。按语言填的设置存成 `名字.<语言>`（title、description、tagline、copyright、keywords、company.name、company.address、company.other），写 `setting(\'title.\' ~ lang)`；`image.logo`、`image.share`、`image.hero`、`image.wechat` 是图片文件名，交给 `photo_url()`。',
                    'en' => 'A setting from the Site page (its Site info and Company info tabs), as text; empty when not set, never a build error. Settings filled in per language are stored as `<name>.<lang>` (title, description, tagline, copyright, keywords, company.name, company.address, company.other): write `setting(\'title.\' ~ lang)`. `image.logo`, `image.share`, `image.hero` and `image.wechat` hold a photo file for `photo_url()`.',
                ],
                'example' => <<<'TWIG'
                    <a href="mailto:{{ setting('email') }}">{{ setting('email') }}</a>
                    {% if setting('icp') %}<a href="https://beian.miit.gov.cn/">{{ setting('icp') }}</a>{% endif %}
                    {% set other = setting('company.other.' ~ lang) %}
                    {% if other %}<p>{{ other|nl2br }}</p>{% endif %}
                    TWIG,
                'search' => 'setting settings 设置 信息 站点信息 公司信息 email whatsapp icp social 社媒 keywords 关键词 image.logo',
            ],
            [
                'name' => 'field_text()',
                'code' => 'field_text(value, lang)',
                'text' => [
                    'zh' => '一个值在某种语言里的文字：值是按语言的表，就取那种语言的（没有为空）；否则就是值本身。去掉首尾空白，null 和空都返回空文字。读字段、轮播标题这类可能是一段文字、也可能按语言存的值时用它。',
                    'en' => 'The text of a value in a language: from a map by language, the text of that language (empty when missing); otherwise the value itself. Spaces at both ends are trimmed; null or empty gives an empty text. Use it for fields, slide titles and any value that may be one text or one per language.',
                ],
                'example' => <<<'TWIG'
                    {% set intro = field_text(entry.fields.intro, lang) %}
                    {% if intro %}<p>{{ intro|nl2br }}</p>{% endif %}
                    <img src="{{ photo_url(s.image) }}" alt="{{ field_text(s.title, lang) }}">
                    TWIG,
                'search' => 'field text value 字段 文字 值 语言 trim',
            ],
            [
                'name' => 'column()',
                'code' => 'column(slug)',
                'text' => [
                    'zh' => '网址名是 slug 的栏目。没有这个栏目时生成失败（「没有网址名是 … 的栏目」）。模板里写了的网址名，后台不能再改，那个栏目也不能删。',
                    'en' => 'The section with this URL name. No such section stops the build. A URL name written in a template can no longer be changed in the admin, and that section cannot be deleted.',
                ],
                'example' => <<<'TWIG'
                    {% set products = column('products') %}
                    <a href="{{ page_url(lang, products.route) }}">{{ products.name[lang] }}</a>
                    TWIG,
                'search' => 'column section slug 栏目 网址名 查找 find',
            ],
            [
                'name' => 'children()',
                'code' => 'children(section)  children()',
                'text' => [
                    'zh' => '一个栏目下面一层的栏目，按「栏目」页的顺序；不给参数就是所有顶级栏目。只用来分组、没有页面的栏目（`route` 为 null）也在里面，要做链接时先 `|filter(c => c.route)`。',
                    'en' => 'The sections one level below a section, in the order of the Sections page; with no argument, the top sections. Sections that only group and have no page (route null) are included, so filter with `|filter(c => c.route)` before linking.',
                ],
                'example' => <<<'TWIG'
                    {% for cat in children(column('products')) %}
                    <h3><a href="{{ page_url(lang, cat.route) }}">{{ cat.name[lang] }}</a></h3>
                    {% for s in children(cat) %}<span>{{ s.name[lang] }}</span>{% endfor %}
                    {% endfor %}
                    TWIG,
                'search' => 'children sub 子栏目 下级 top 顶级 menu 菜单 tree 树',
            ],
            [
                'name' => 'entries()',
                'code' => 'entries(of, {deep: true, limit: n})',
                'text' => [
                    'zh' => '已发布的内容，按页面顺序（置顶的在最前面，再按栏目在树里的顺序，同一栏目里按后台内容列表排的顺序）。of 是栏目：这个栏目的内容；of 是模型代号（文字）：所有用这个模型的栏目的内容。选项 `deep: true` 连下面各级栏目的内容一起，`limit: n` 最多取前 n 条；要最新的在前，就像例子那样按日期排。单页的内容不在里面（用 `column.page`）；模型代号不存在时生成失败。',
                    'en' => 'Published entries in page order (pinned ones first, then sections in tree order, then as sorted in the list of the admin). With a section: its entries; with a model code (a text): the entries of every section of that model. Options: `deep: true` adds the entries of every section below, `limit: n` keeps the first n; for newest first, sort by date as in the example. Single-page content is never among them (use `column.page`); an unknown model code stops the build.',
                ],
                'example' => <<<'TWIG'
                    {% for item in entries(column, {deep: true}) %}
                    <a href="{{ page_url(lang, item.route) }}">{{ item.title[lang] }}</a>
                    {% endfor %}
                    {% set latest = entries('news')|sort((a, b) => b.date <=> a.date)|slice(0, 3) %}
                    TWIG,
                'search' => 'entries list 内容 列表 published 发布 deep limit 最新 latest news 新闻 model 模型 排序 sort',
            ],
            [
                'name' => 'fields()',
                'code' => 'fields(model, group)',
                'text' => [
                    'zh' => '一个模型（代号）的字段，按「模型」里的顺序；给了 group 就只要这个分组的字段，例如产品规格 `specs`。不给 group 时标题字段排在最前，但它的值在 `entry.title`，不在 `entry.fields` 里。模型代号不存在时生成失败。',
                    'en' => 'The fields of a model (by code) in the order of the Models page; with a group, only the fields of that group, such as the product specifications `specs`. Without a group the title comes first, but its value is `entry.title`, not in `entry.fields`. An unknown model code stops the build.',
                ],
                'example' => <<<'TWIG'
                    {% for f in fields('product', 'specs') %}
                    {% set value = field_text(entry.fields[f.key], lang) %}
                    <tr><th>{{ f.label[lang] }}</th><td>{{ value ?: t('product.tbc') }}</td></tr>
                    {% endfor %}
                    TWIG,
                'search' => 'fields model 字段 模型 group 分组 specs 规格 table 表格',
            ],
            [
                'name' => 'slides()',
                'code' => 'slides(group)',
                'text' => [
                    'zh' => '「扩展 › 轮播图片」里一个轮播的图片，按那里排的顺序；轮播里没有图片时是空列表，不会让生成失败。',
                    'en' => 'The images of a slideshow in Extensions › Slides, in the order set there; an empty list when the slideshow has none, never a build error.',
                ],
                'example' => <<<'TWIG'
                    {% for s in slides('home') %}<img src="{{ photo_url(s.image) }}" alt="{{ field_text(s.title, lang) }}">{% endfor %}
                    TWIG,
                'search' => 'slides slideshow banner carousel 轮播 幻灯片 分组 group home',
            ],
            [
                'name' => 'links()',
                'code' => 'links(group)',
                'text' => [
                    'zh' => '「扩展 › 友情链接」里一个分组的链接，按那里排的顺序；没有时是空列表。',
                    'en' => 'The links of a group in Extensions › Links, in the order set there; an empty list when there are none.',
                ],
                'example' => <<<'TWIG'
                    {% for l in links('footer') %}<a href="{{ l.url }}">{{ l.name }}</a>{% endfor %}
                    TWIG,
                'search' => 'links partners 友情链接 分组 group footer 页脚',
            ],
            [
                'name' => 'form()',
                'code' => 'form(code)',
                'text' => [
                    'zh' => '「扩展 › 自定义表单」里代号是 code 的表单。没有这个表单时生成失败（「没有代号是 … 的表单」）。模板里写了的表单，后台不能删除，代号也不能改。',
                    'en' => 'The form with this code in Extensions › Forms. No such form stops the build. A form named in a template cannot be deleted in the admin, nor can its code change.',
                ],
                'example' => <<<'TWIG'
                    {% for x in form('feedback').fields %}<input name="{{ x.key }}" placeholder="{{ x.label[lang] }}"{% if x.required %} required{% endif %}>{% endfor %}
                    TWIG,
                'search' => 'form custom 表单 自定义表单 代号 feedback',
            ],
            [
                'name' => 'range()  cycle()  min()  max()  include()  block()  parent()',
                'code' => '',
                'text' => [
                    'zh' => 'Twig 自带的函数只能用这几个：`range` 一串数字，`cycle` 轮流取值，`min`、`max` 取最小、最大，`include` 函数形式的包含，`block` 和 `parent` 用于模板继承。',
                    'en' => 'Of the functions Twig has, only these work: `range` for a run of numbers, `cycle` to take values in turn, `min` and `max`, `include` as a function, and `block` and `parent` for template inheritance.',
                ],
                'example' => <<<'TWIG'
                    {% for i in range(1, 3) %}
                    <li class="{{ cycle(['odd', 'even'], loop.index0) }}">{{ fmt(t('product.showImage'), {n: i, total: 3}) }}</li>
                    {% endfor %}
                    TWIG,
                'search' => 'twig functions range cycle min max include block parent 函数 内置',
            ],
        ],
    ],
];
