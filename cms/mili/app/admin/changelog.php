<?php
// 更新日志: what each version of MILICMS added or changed, the newest first. The first version here is the version of
// the program (milicms_version(), manual.php): the admin shows it after 网站后台 at the top left and a click on it opens
// this log; {milicms:changelog} prints the log on a site (the page 更新日志 of the theme mili). Every change to the
// program adds its items at the top, under the next version (3.1, 3.2…) with the day, in zh, en, fr and es: the admin
// shows zh or en, a site page its own language, else English. An item is HTML: <code> around a tag, &lt; for <.
// Written in four languages, so i18n.php skips this file.
declare(strict_types=1);

return [
    ['version' => '3.22', 'date' => '2026-12-30', 'items' => [
        [
            'zh' => '「日志 › CMS 介绍」里「作者的话」更新了文字。MILICMS 调试器 v1.7.12 里也已更新。',
            'en' => 'The words from the author on the page about the CMS (under Logs) have been revised. The MILICMS debugger v1.7.12 has this too.',
            'fr' => 'Le mot de l’auteur, sur la page de présentation du CMS (dans les journaux), a été revu. Le débogueur MILICMS v1.7.12 en profite aussi.',
            'es' => 'Se ha revisado el texto del autor en la página de presentación del CMS (en los registros). El depurador MILICMS v1.7.12 también lo incluye.',
        ],
    ]],
    ['version' => '3.21', 'date' => '2026-12-30', 'items' => [
        [
            'zh' => '「生成模板」做出的模板，导入初始内容后语言的名称不对的问题已经修好：中文网页的语言以前显示成「案例」，现在是「中文」；英文网页的以前是「Cases」，现在是「English」。MILICMS 调试器 v1.7.11 里也已更新。',
            'en' => 'A template made from web pages now brings the right name of its language with the starter content: Chinese pages used to give the language the name “案例” (cases) instead of “中文”, English pages “Cases” instead of “English”. The MILICMS debugger v1.7.11 has this too.',
            'fr' => 'Un modèle créé à partir de pages web apporte désormais le bon nom de langue avec son contenu de départ : les pages chinoises donnaient à la langue le nom « 案例 » (réalisations) au lieu de « 中文 », les pages anglaises « Cases » au lieu de « English ». Le débogueur MILICMS v1.7.11 en profite aussi.',
            'es' => 'Una plantilla creada a partir de páginas web trae ahora el nombre correcto de su idioma con el contenido inicial: las páginas en chino daban al idioma el nombre «案例» (casos) en vez de «中文», y las páginas en inglés «Cases» en vez de «English». El depurador MILICMS v1.7.11 también lo incluye.',
        ],
    ]],
    ['version' => '3.20', 'date' => '2026-12-28', 'items' => [
        [
            'zh' => '栏目的「跳转链接」多了「打开方式」：默认在当前页面打开，也可以选「新页面打开」，这时网站上到这个栏目的链接（菜单、页脚、面包屑、模板里的 <code>[link]</code> 和 <code>{sort:link …}</code>）都另开一个标签页。由程序自动处理，用什么模板都一样，不用改模板；模板自己在链接上写了 <code>target</code> 的，照模板的。栏目的「导出」多了一列 <code>新页面打开(link_new)</code>。',
            'en' => 'The Redirect link of a section now has a choice of how it opens: in the current page, as before, or in a new page. Links to that section all over the site (the menu, the footer, the breadcrumb, <code>[link]</code> and <code>{sort:link …}</code> of a theme) then open another tab. The program sees to it, whatever the theme, so no template has to be changed; a link with a <code>target</code> of its own in the theme keeps it. The export of the sections has one more column, <code>新页面打开(link_new)</code>.',
            'fr' => 'Le lien de redirection d’une rubrique a désormais un mode d’ouverture : dans la page actuelle, comme avant, ou dans une nouvelle page. Les liens vers cette rubrique dans tout le site (menu, pied de page, fil d’Ariane, <code>[link]</code> et <code>{sort:link …}</code> d’un thème) ouvrent alors un autre onglet. Le programme s’en charge, quel que soit le thème : aucun modèle à modifier ; un lien qui a déjà son <code>target</code> dans le thème le garde. L’export des rubriques a une colonne de plus, <code>新页面打开(link_new)</code>.',
            'es' => 'El enlace de redirección de una sección permite elegir cómo se abre: en la página actual, como antes, o en una página nueva. Los enlaces a esa sección en todo el sitio (menú, pie de página, ruta de navegación, <code>[link]</code> y <code>{sort:link …}</code> de una plantilla) abren entonces otra pestaña. Lo hace el programa, con cualquier plantilla, sin cambiar ningún archivo; un enlace que ya tiene su <code>target</code> en la plantilla lo conserva. La exportación de las secciones tiene una columna más, <code>新页面打开(link_new)</code>.',
        ],
        [
            'zh' => '「栏目」和「单页」的列表里，填了跳转链接的栏目，名称旁边有一个链接图标；鼠标停在上面，显示跳到哪里、是不是在新页面打开。',
            'en' => 'In the lists of Sections and Pages, a section with a Redirect link has a link icon beside its name; under the mouse it says where the link leads and whether it opens in a new page.',
            'fr' => 'Dans les listes Rubriques et Pages, une rubrique qui a un lien de redirection porte une icône de lien à côté de son nom ; au survol, elle indique où il mène et s’il s’ouvre dans une nouvelle page.',
            'es' => 'En las listas de Secciones y Páginas, una sección con enlace de redirección lleva un icono de enlace junto a su nombre; al pasar el ratón, indica adónde lleva y si se abre en una página nueva.',
        ],
    ]],
    ['version' => '3.19', 'date' => '2026-12-28', 'items' => [
        [
            'zh' => '自带的模板 mili 重新做了（2.0 版）：首页就是 MILICMS 的完整介绍和下载，横幅是可以左右切换的幻灯片（在「扩展 › 轮播图片」的 <code>home</code> 组里换图和文字）；每种 cms 标签都有用到，模板文件里写了中文说明，适合照着学。每款软件换成一页简短的介绍，整套模板从 13 MB 减到不到 2 MB。升级时先删掉旧的 <code>template/mili</code> 文件夹，再上传新的：只覆盖的话，旧的软件介绍页还留在里面，会照旧用上，显示的却是标签的代号。',
            'en' => 'The theme that comes with the system, mili, is made anew (version 2.0): the home page is the whole introduction to MILICMS with the download, under a banner of slides (pictures and texts are in the group <code>home</code> of Extensions › Slides); every cms tag is used somewhere and its files explain themselves, so it is a theme to learn from. Each piece of software now has one short page, and the theme went from 13 MB to less than 2. When upgrading, delete the old folder <code>template/mili</code> before uploading the new one: if it is only overwritten, the old introduction pages stay in it and are still used, showing the codes of labels instead of texts.',
            'fr' => 'Le thème livré avec le système, mili, a été refait (version 2.0) : l’accueil est la présentation complète de MILICMS avec le téléchargement, sous un bandeau de diapositives (images et textes dans le groupe <code>home</code> de Extensions › Diapositives) ; chaque balise cms y est utilisée et les fichiers sont commentés, pour apprendre par l’exemple. Chaque logiciel tient désormais sur une courte page, et le thème passe de 13 Mo à moins de 2. Lors de la mise à niveau, supprimez l’ancien dossier <code>template/mili</code> avant d’envoyer le nouveau : s’il est seulement écrasé, les anciennes pages de présentation y restent et sont encore utilisées, avec les codes des étiquettes à la place des textes.',
            'es' => 'La plantilla que trae el sistema, mili, se ha rehecho (versión 2.0): la portada es la presentación completa de MILICMS con la descarga, bajo un banner de diapositivas (imágenes y textos en el grupo <code>home</code> de Extensiones › Diapositivas); usa todas las etiquetas cms y sus archivos llevan explicaciones, para aprender de ella. Cada programa tiene ahora una página breve, y la plantilla pasa de 13 MB a menos de 2. Al actualizar, borre la carpeta antigua <code>template/mili</code> antes de subir la nueva: si solo se sobrescribe, las antiguas páginas de presentación se quedan en ella y se siguen usando, con los códigos de las etiquetas en lugar de los textos.',
        ],
        [
            'zh' => '轮播图片和友情链接的网址填本站的页面时，例如 <code>/manual/</code> 或 <code>/#download</code>，每种语言打开自己的那一页，英文网页上就是 <code>/en/manual/</code>。以前总是打开默认语言的。',
            'en' => 'When the address of a slide or a friend link is a page of this site, such as <code>/manual/</code> or <code>/#download</code>, each language opens its own page: <code>/en/manual/</code> on the English pages. It used to open the page of the default language.',
            'fr' => 'Quand l’adresse d’une diapositive ou d’un lien ami est une page du site, comme <code>/manual/</code> ou <code>/#download</code>, chaque langue ouvre sa propre page : <code>/fr/manual/</code> sur les pages françaises. Auparavant, c’était toujours celle de la langue par défaut.',
            'es' => 'Cuando la dirección de una diapositiva o de un enlace amigo es una página del sitio, como <code>/manual/</code> o <code>/#download</code>, cada idioma abre su propia página: <code>/es/manual/</code> en las páginas en español. Antes se abría siempre la del idioma predeterminado.',
        ],
        [
            'zh' => '「忘记密码」改用单独的重设密钥：在主机上 <code>mili/config.php</code> 的 <code>reset_key</code> 那一行，第一次打开后台时自动生成。每台主机不一样，不会放进「打包网站」的包，用过一次就换新的，「配置 › 安全配置」里也可以随时更换。以前用的 <code>install_key</code> 在打包的文件里也有，拿到旧包的人能重设后台密码；现在它不能再用来重设密码。',
            'en' => 'Forgotten password now asks for a reset key of its own: it is on the <code>reset_key</code> line of <code>mili/config.php</code> on the host, made when the admin is first opened. Every host has its own, no package of the site holds it, it is replaced once used, and Configuration › Security replaces it at any time. The <code>install_key</code> asked for until now is in every package too, so whoever had an old one could reset the admin password; it can no longer be used for that.',
            'fr' => 'Le mot de passe oublié demande désormais une clé à part : la ligne <code>reset_key</code> de <code>mili/config.php</code> chez l’hébergeur, créée à la première ouverture de l’administration. Chaque hébergement a la sienne, aucun paquet du site ne la contient, elle est remplacée après usage et peut l’être à tout moment dans Configuration › Sécurité. L’<code>install_key</code> demandée jusqu’ici se trouve aussi dans chaque paquet : qui en avait un ancien pouvait changer le mot de passe de l’administration ; elle ne le permet plus.',
            'es' => 'La contraseña olvidada pide ahora una clave propia: está en la línea <code>reset_key</code> de <code>mili/config.php</code> en el alojamiento y se crea al abrir la administración por primera vez. Cada alojamiento tiene la suya, ningún paquete del sitio la contiene, se cambia tras usarla y puede cambiarse cuando quiera en Configuración › Seguridad. La <code>install_key</code> que se pedía hasta ahora también está en cada paquete: quien tuviera uno antiguo podía cambiar la contraseña de la administración; ya no sirve para eso.',
        ],
        [
            'zh' => '登录锁定改为认浏览器：登录成功过的浏览器只算自己输错的次数，别人猜密码锁不住你，换了网络、网站前面有 CDN 也一样。更新以后，每个浏览器要先登录一次才认得。没有登录的访客不再在主机上留下会话文件。',
            'en' => 'The sign-in lock now knows your browser: one you have signed in with counts only its own wrong passwords, so others guessing cannot lock you out, also on another network or with a CDN in front of the site. After this update each browser is known once you have signed in with it. Visitors who do not sign in no longer leave a session file on the host.',
            'fr' => 'Le verrouillage de la connexion reconnaît désormais votre navigateur : celui avec lequel vous vous êtes connecté ne compte que ses propres erreurs, et les essais des autres ne vous bloquent plus, même sur un autre réseau ou derrière un CDN. Après cette mise à jour, chaque navigateur est reconnu dès la première connexion. Les visiteurs non connectés ne laissent plus de fichier de session chez l’hébergeur.',
            'es' => 'El bloqueo del acceso reconoce ahora su navegador: el que ya ha usado para entrar solo cuenta sus propios errores, y los intentos de otros no le bloquean, tampoco en otra red ni detrás de una CDN. Tras esta actualización, cada navegador se reconoce después de entrar una vez con él. Los visitantes que no entran ya no dejan un archivo de sesión en el alojamiento.',
        ],
        [
            'zh' => '表单留言存满 5000 条以后，每来一条新的就自动删掉最旧的一条，不再拒收。网站前面有 CDN、又开着验证码时，不再按 IP 限制留言次数，因为很多访客共用一个 IP。',
            'en' => 'Once 5,000 form messages are stored, each new one replaces the oldest instead of being refused. With a CDN in front of the site and the code picture on, messages are no longer limited by IP, as many visitors share one.',
            'fr' => 'Une fois 5 000 messages de formulaire enregistrés, chaque nouveau message remplace le plus ancien au lieu d’être refusé. Derrière un CDN et avec le code de vérification activé, les messages ne sont plus limités par adresse IP, car de nombreux visiteurs partagent la même.',
            'es' => 'Cuando hay 5000 mensajes de formulario guardados, cada mensaje nuevo sustituye al más antiguo en lugar de rechazarse. Con una CDN delante del sitio y el código de verificación activado, los mensajes ya no se limitan por IP, porque muchos visitantes comparten la misma.',
        ],
        [
            'zh' => '微信打赏码的图片换了文件名：有的浏览器会按名字把它当广告拦掉，后台和网页上就看不到。',
            'en' => 'The picture of the WeChat Pay code has another file name: some browsers took it for an ad by its name, so it was missing in the admin and on the page.',
            'fr' => 'L’image du code WeChat Pay a changé de nom de fichier : certains navigateurs la prenaient pour une publicité à cause de son nom, et elle manquait dans l’administration et sur la page.',
            'es' => 'La imagen del código de WeChat Pay tiene otro nombre de archivo: algunos navegadores la tomaban por publicidad por su nombre y no aparecía ni en la administración ni en la página.',
        ],
    ]],
    ['version' => '3.18', 'date' => '2026-12-27', 'items' => [
        [
            'zh' => '每个栏目和单页都能设「跳转链接」（在「修改栏目」里，上级栏目的下面）：填了以后，点这个栏目就打开那个地址。可以是别的网站，例如 <code>https://ai.example.com</code>；也可以是这个网站的另一页，例如 <code>/news/</code>，每种语言打开自己的那一页。栏目自己的网址也会自动跳过去，清空就恢复。栏目的导出和导入里也有它。',
            'en' => 'Every section and single page can have a Redirect link (when editing a section, below Parent section): once filled in, the section opens that address. It can be another site, such as <code>https://ai.example.com</code>, or another page of this one, such as <code>/news/</code>, where each language opens its own page. The address of the section itself leads there too; empty the field and all is as before. Exports and imports of sections have it as well.',
            'fr' => 'Chaque rubrique et chaque page unique peut avoir un lien de redirection (dans la modification d’une rubrique, sous la rubrique parente) : une fois rempli, la rubrique ouvre cette adresse. Ce peut être un autre site, comme <code>https://ai.example.com</code>, ou une autre page de celui-ci, comme <code>/news/</code> : chaque langue ouvre alors sa propre page. L’adresse de la rubrique elle-même y mène aussi ; videz le champ et tout redevient comme avant. L’export et l’import des rubriques le contiennent également.',
            'es' => 'Cada sección y cada página única puede tener un enlace de redirección (al editar una sección, debajo de la sección superior): una vez rellenado, la sección abre esa dirección. Puede ser otro sitio, como <code>https://ai.example.com</code>, u otra página de este, como <code>/news/</code>, y cada idioma abre su propia página. La dirección de la propia sección también lleva allí; vacíe el campo y todo vuelve a ser como antes. La exportación e importación de secciones también lo incluye.',
        ],
    ]],
    ['version' => '3.17', 'date' => '2026-12-26', 'items' => [
        [
            'zh' => '网站前面有 CDN 时，登录后台不再反复提示「网络地址变了」：程序会认出 CDN 后面的你，不用再改 <code>mili/config.php</code>。CDN 没有说明访客地址的，登录页会多一个「网站前面有 CDN」，勾上再登录就行，以后在「配置 › 安全配置 › 自动退出」里改。没有 CDN 的网站和以前一样严格。',
            'en' => 'With a CDN in front of the site, signing in no longer ends again and again with “Your network address has changed”: the program recognises you behind the CDN, and <code>mili/config.php</code> need not be edited. Where the CDN does not name the visitor’s address, the sign-in page shows “There is a CDN in front of the site”: tick it and sign in; it can be changed later under Security settings. Sites without a CDN are as strict as before.',
            'fr' => 'Avec un CDN devant le site, la connexion ne se termine plus sans cesse par « l’adresse réseau a changé » : le programme vous reconnaît derrière le CDN et il n’est plus nécessaire de modifier <code>mili/config.php</code>. Si le CDN n’indique pas l’adresse du visiteur, la page de connexion affiche une case « CDN devant le site » : cochez-la et connectez-vous ; ce choix se modifie ensuite dans les réglages de sécurité. Les sites sans CDN restent aussi stricts qu’avant.',
            'es' => 'Con una CDN delante del sitio, la sesión ya no se cierra una y otra vez con el aviso de que la dirección de red ha cambiado: el programa le reconoce detrás de la CDN y no hace falta editar <code>mili/config.php</code>. Si la CDN no indica la dirección del visitante, la página de acceso muestra una casilla «CDN delante del sitio»: márquela y entre; después se puede cambiar en los ajustes de seguridad. Los sitios sin CDN siguen siendo igual de estrictos.',
        ],
        [
            'zh' => '登录两步验证在这类 CDN 后面也能用了：以前输入验证码那一步总是退回登录页。',
            'en' => 'Two-step sign-in works behind such a CDN too: the step that asks for the code used to go back to the sign-in page every time.',
            'fr' => 'La connexion en deux étapes fonctionne aussi derrière un tel CDN : l’étape du code renvoyait toujours à la page de connexion.',
            'es' => 'El acceso en dos pasos también funciona detrás de una CDN así: el paso del código volvía siempre a la página de acceso.',
        ],
    ]],
    ['version' => '3.16', 'date' => '2026-12-26', 'items' => [
        [
            'zh' => '后台能在更老的虚拟主机上运行了：SQLite 从 3.7.17（CentOS 7 系统自带的版本）起就可以，以前要 3.27。这类主机上换 PHP 版本也没有用，后台只显示「主机的 SQLite 版本是 3.7.17」。数据库在打开后台时自动升级一次：请先在自己的电脑上打开后台，再重新「打包整个网站」上传。',
            'en' => 'The admin now runs on older hosts: SQLite 3.7.17, the one that comes with CentOS 7, is enough, where it had to be 3.27. On such a host another PHP version did not help, and the admin only said that the SQLite version is 3.7.17. The database is upgraded once when the admin is opened: open it on your own computer first, then pack the whole site again and upload it.',
            'fr' => 'L’administration fonctionne désormais chez des hébergeurs plus anciens : SQLite 3.7.17, la version fournie avec CentOS 7, suffit, alors qu’il fallait la 3.27. Sur un tel hébergement, changer de version de PHP ne servait à rien et l’administration indiquait seulement que la version de SQLite était 3.7.17. La base de données est mise à niveau une fois, à l’ouverture de l’administration : ouvrez-la d’abord sur votre ordinateur, puis empaquetez de nouveau tout le site et envoyez-le.',
            'es' => 'La administración funciona ahora en alojamientos más antiguos: basta con SQLite 3.7.17, la versión que trae CentOS 7, cuando antes hacía falta la 3.27. En esos alojamientos no servía cambiar de versión de PHP y la administración solo decía que la versión de SQLite era la 3.7.17. La base de datos se actualiza una vez al abrir la administración: ábrala primero en su ordenador, vuelva a empaquetar el sitio completo y súbalo.',
        ],
        [
            'zh' => '还原完整备份时检查得更严：数据库里有虚拟表，或者提到能运行代码的函数，一律拒绝；默认语言必须正好有一种。',
            'en' => 'Restoring a full backup checks more: a database with virtual tables, or one that names a function able to run code, is refused, and there must be exactly one default language.',
            'fr' => 'La restauration d’une sauvegarde complète vérifie davantage : une base de données qui contient des tables virtuelles ou qui cite une fonction capable d’exécuter du code est refusée, et il doit y avoir exactement une langue par défaut.',
            'es' => 'La restauración de una copia completa comprueba más cosas: se rechaza una base de datos con tablas virtuales o que nombre una función capaz de ejecutar código, y debe haber exactamente un idioma predeterminado.',
        ],
    ]],
    ['version' => '3.15', 'date' => '2026-12-25', 'items' => [
        [
            'zh' => '系统只自带一套模板 mili，不再带示例模板 basic，开发手册跟着改了。自己做模板时，从「给 AI 的速查」里的配方改起：每条配方都是一个完整的文件，照文件名存好就是一套最简单的模板；新增了一条「界面文字」的配方，「做一套新主题」的步骤也重写了。',
            'en' => 'The system comes with one theme, mili; the example theme basic is no longer part of it, and the manual follows. To make a theme of your own, start from the recipes in the Cheat sheet for AI: each is a whole file, and saved under their names they are the simplest theme. There is a new recipe for the interface words, and the steps under Making a new theme are rewritten.',
            'fr' => 'Le système est livré avec un seul thème, mili ; le thème d’exemple basic n’en fait plus partie, et le manuel a été adapté. Pour créer votre propre thème, partez des recettes de l’aide-mémoire pour l’IA : chacune est un fichier complet et, enregistrées sous leur nom, elles forment le thème le plus simple. Une nouvelle recette donne les mots de l’interface, et les étapes pour créer un thème ont été réécrites.',
            'es' => 'El sistema incluye una sola plantilla, mili; la plantilla de ejemplo basic ya no forma parte de él, y el manual se ha adaptado. Para hacer una plantilla propia, empiece por las recetas de la hoja de referencia para IA: cada una es un archivo completo y, guardadas con su nombre, forman la plantilla más sencilla. Hay una receta nueva con los textos de la interfaz, y se han reescrito los pasos para hacer una plantilla.',
        ],
    ]],
    ['version' => '3.14', 'date' => '2026-12-25', 'items' => [
        [
            'zh' => '正文编辑器重新设计：工具栏按用途分成两排，往下翻长文章时留在屏幕上方，全屏时正文居中，手机上先显示最常用的按钮。新增字体、字号下拉框、行距、首行缩进、两端对齐、上标、下标、格式刷（双击可以连续刷）、特殊符号和表情、插入日期、粘贴时只要文字，下面显示字数和图片数。',
            'en' => 'The text editor has a new design: its toolbar stands in two rows by purpose, stays at the top of the screen in a long text, centres the text in full screen and shows the most used buttons first on a phone. New: fonts, a list of sizes, line height, first-line indent, justified text, superscript, subscript, a format painter (double-click to keep painting), symbols and emoji, today’s date and pasting as plain text; the count of words and images stands below the text.',
            'fr' => 'L’éditeur de texte a une nouvelle présentation : sa barre d’outils est rangée sur deux lignes, reste en haut de l’écran dans un long texte, centre le texte en plein écran et montre d’abord les boutons les plus utiles sur un téléphone. Nouveautés : polices, liste des tailles, interligne, retrait de première ligne, texte justifié, exposant, indice, pinceau de mise en forme (double-clic pour continuer), symboles et émojis, date du jour, collage en texte brut ; le nombre de mots et d’images s’affiche sous le texte.',
            'es' => 'El editor de texto tiene un diseño nuevo: la barra de herramientas ocupa dos filas ordenadas por uso, permanece arriba en los textos largos, centra el texto a pantalla completa y en el móvil muestra primero los botones más usados. Novedades: fuentes, lista de tamaños, interlineado, sangría de primera línea, texto justificado, superíndice, subíndice, copiar formato (doble clic para seguir), símbolos y emojis, fecha de hoy y pegar solo texto; debajo se ven las palabras y las imágenes.',
        ],
        [
            'zh' => 'HTML 源码直接在编辑器的位置打开，不再是小窗口：有颜色、行号，能「整理代码」。编辑器不支持的写法会去掉，并说明去掉了什么；开着源码点保存，改的内容一样会保存。',
            'en' => 'The HTML source opens in the place of the editor, no longer in a small window: with colours, line numbers and a button that formats the code. What the editor does not support is taken out, and it says what; saving while the source is open keeps your changes too.',
            'fr' => 'Le code HTML s’ouvre à la place de l’éditeur et non plus dans une petite fenêtre : avec des couleurs, des numéros de ligne et un bouton qui remet le code en forme. Ce que l’éditeur n’accepte pas est retiré, et il dit quoi ; enregistrer pendant que le code est ouvert garde aussi les modifications.',
            'es' => 'El código HTML se abre en el lugar del editor y ya no en una ventana pequeña: con colores, números de línea y un botón que ordena el código. Lo que el editor no admite se quita, y se indica qué; si guarda con el código abierto, los cambios también se guardan.',
        ],
        [
            'zh' => '正文里可以放附件（PDF、Word、Excel、PowerPoint、ZIP，最大 20 MB），变成下载链接；导入导出和打包时一起带上，正文不再用到时自动清理。图片可以放在文字左边或右边，文字环绕，并能直接选大小。加链接时可以从网站的页面里选，不用抄网址。',
            'en' => 'A text can hold attachments (PDF, Word, Excel, PowerPoint, ZIP, up to 20 MB) as download links; import, export and packages take them along, and those no text uses any more are cleaned up. An image can stand at the left or right with the text beside it, in a size chosen from a list. A link can be chosen from the pages of the site instead of copying its address.',
            'fr' => 'Un texte peut contenir des pièces jointes (PDF, Word, Excel, PowerPoint, ZIP, jusqu’à 20 Mo) sous forme de liens de téléchargement ; l’import, l’export et les archives les emportent, et celles qui ne servent plus sont supprimées. Une image peut se placer à gauche ou à droite, avec le texte à côté, dans une taille choisie dans une liste. Un lien peut se choisir parmi les pages du site, sans copier l’adresse.',
            'es' => 'Un texto puede llevar archivos adjuntos (PDF, Word, Excel, PowerPoint, ZIP, hasta 20 MB) como enlaces de descarga; la importación, la exportación y los paquetes los incluyen, y los que ya no se usan se eliminan. Una imagen puede ir a la izquierda o a la derecha con el texto al lado, en un tamaño elegido de una lista. Un enlace se puede elegir entre las páginas del sitio, sin copiar la dirección.',
        ],
        [
            'zh' => '「一键排版」：一次去掉粘贴来的颜色、字体、空行和段首空格，首行缩进两个字，图片居中，全角字母和数字改成半角，要做哪几样自己勾选，不满意可以撤销。',
            'en' => 'Tidy up: in one go it removes pasted colours, fonts, empty lines and leading blanks, indents first lines, centres images and turns full-width letters and digits into normal ones; tick what you want, and undo it if you do not like it.',
            'fr' => 'Remise en ordre en un clic : elle retire les couleurs, les polices, les lignes vides et les espaces de début venus d’un collage, met un retrait de première ligne, centre les images et convertit les lettres et chiffres pleine chasse ; cochez ce que vous voulez, et annulez si le résultat ne convient pas.',
            'es' => 'Ordenar el texto de una vez: quita los colores, las fuentes, las líneas vacías y los espacios iniciales que vienen al pegar, pone sangría de primera línea, centra las imágenes y convierte las letras y cifras de ancho completo; marque lo que quiera y deshágalo si no le gusta.',
        ],
        [
            'zh' => '「扩展 › 标签」里类型是编辑器的标签，每种语言一个大的编辑框，不再挤在窄格子里。',
            'en' => 'In Extensions › Labels, a rich text label has a wide editor for each language instead of narrow columns.',
            'fr' => 'Dans « Extensions › Labels », une étiquette de texte riche a un grand éditeur par langue au lieu de colonnes étroites.',
            'es' => 'En «Extensions › Labels», una etiqueta de texto enriquecido tiene un editor amplio para cada idioma en lugar de columnas estrechas.',
        ],
    ]],
    ['version' => '3.13', 'date' => '2026-12-25', 'items' => [
        [
            'zh' => 'MILICMS 以 Apache 许可证 2.0 版开源，源代码在 GitHub：可以免费使用、修改和分发，商业网站也可以。许可证全文在网站根目录的 <code>LICENSE.txt</code> 文件里，附带的开源组件和它们各自的许可证列在 <code>NOTICE.txt</code> 里，打包整个网站时一起带上。',
            'en' => 'MILICMS is open source under the Apache License, version 2.0, with its source code on GitHub: use, change and distribute it for free, also for commercial websites. The full text is the file <code>LICENSE.txt</code> in the web root; <code>NOTICE.txt</code> lists the open-source parts that come with it and their own licenses. The package of the whole site holds both.',
            'fr' => 'MILICMS est libre sous la licence Apache, version 2.0, et son code source est sur GitHub : utilisation, modification et distribution gratuites, y compris pour les sites commerciaux. Le texte complet est le fichier <code>LICENSE.txt</code> à la racine du site ; <code>NOTICE.txt</code> énumère les composants libres fournis et leurs propres licences. L’archive du site entier contient les deux.',
            'es' => 'MILICMS es de código abierto con la licencia Apache, versión 2.0, y su código está en GitHub: se puede usar, modificar y distribuir gratis, también en sitios comerciales. El texto completo es el archivo <code>LICENSE.txt</code> en la raíz del sitio; <code>NOTICE.txt</code> enumera los componentes de código abierto incluidos y sus propias licencias. El paquete del sitio completo lleva ambos.',
        ],
        [
            'zh' => '「日志」增加标签页「CMS 介绍」，在「服务器信息」右边：米莉CMS 是什么、作者为什么做它、许可证的简要说明和全文。',
            'en' => 'Logs has a new tab, About the CMS, to the right of Server: what MILICMS is, why its author made it, and the license, in short and in full.',
            'fr' => '« Logs » a un nouvel onglet, « About the CMS », à droite de « Server » : ce qu’est MILICMS, pourquoi son auteur l’a créé, et la licence, résumée et complète.',
            'es' => '«Logs» tiene una pestaña nueva, «About the CMS», a la derecha de «Server»: qué es MILICMS, por qué lo hizo su autor y la licencia, resumida y completa.',
        ],
    ]],
    ['version' => '3.12', 'date' => '2026-12-25', 'items' => [
        [
            'zh' => '网站的表单加了验证码：访客先填图片里的 5 个数字才能发送，挡住自动发垃圾信息的程序。每张图片只能用一次，一小时内有效，看不清可以换一张；同一个 IP 连续填错 10 次，要等 10 分钟。图片由程序自己画，不用别的公司的服务。每套模板的表单都能用，不用改模板。在「扩展 › 表单留言」里开启和关闭，默认开启。',
            'en' => 'The forms of the site have a captcha: a visitor types the 5 digits of a picture before the message goes, which stops programs that send spam. A picture is good once and for an hour, and a click gives another one; after 10 wrong ones an IP waits 10 minutes. The program draws the pictures itself, without the service of another company. It works with the forms of every theme, unchanged. Switch it on or off in Extensions › Form messages; it is on by default.',
            'fr' => 'Les formulaires du site ont un captcha : le visiteur recopie les 5 chiffres d’une image avant l’envoi, ce qui arrête les programmes qui envoient du spam. Une image sert une seule fois, pendant une heure, et un clic en donne une autre ; après 10 erreurs, une adresse IP attend 10 minutes. Le programme dessine les images lui-même, sans service extérieur. Il fonctionne avec les formulaires de tous les thèmes, sans les modifier. Il s’active et se désactive dans « Extensions › Form messages » ; il est actif par défaut.',
            'es' => 'Los formularios del sitio tienen un captcha: el visitante escribe los 5 números de una imagen antes de enviar, lo que detiene a los programas que envían spam. Cada imagen sirve una sola vez, durante una hora, y con un clic se obtiene otra; tras 10 errores, una IP espera 10 minutos. El programa dibuja las imágenes, sin servicios de otra empresa. Funciona con los formularios de todas las plantillas, sin cambiarlas. Se activa y desactiva en «Extensions › Form messages»; viene activado.',
        ],
    ]],
    ['version' => '3.11', 'date' => '2026-12-25', 'items' => [
        [
            'zh' => 'MILICMS 调试器 v1.7.1：「说明 › 关于」里增加「微信联系作者」，用微信扫一扫就能加作者为好友。',
            'en' => 'MILICMS debugger v1.7.1: its help page now has the WeChat code of the author; scan it to get in touch.',
            'fr' => 'Débogueur MILICMS v1.7.1 : sa page d’aide montre maintenant le code WeChat de l’auteur ; scannez-le pour le contacter.',
            'es' => 'Depurador MILICMS v1.7.1: su página de ayuda muestra ahora el código WeChat del autor; escanéelo para ponerse en contacto.',
        ],
        [
            'zh' => '模板「米莉」的「联系我们」页，微信二维码显示得更大，更好扫。在「站点 › 公司信息」上传微信二维码，它就出现在这一页。',
            'en' => 'In the theme Mili, the WeChat code on the page Contact is larger and easier to scan. Upload yours in Site › Company info and it shows there.',
            'fr' => 'Dans le thème Mili, le code WeChat de la page « Contact » est plus grand et plus facile à scanner. Envoyez le vôtre dans « Site › Company info » et il s’y affiche.',
            'es' => 'En la plantilla Mili, el código WeChat de la página «Contacto» es más grande y más fácil de escanear. Suba el suyo en «Site › Company info» y aparecerá allí.',
        ],
    ]],
    ['version' => '3.10', 'date' => '2026-12-25', 'items' => [
        [
            'zh' => '「站点 › 模板」可以导入、导出和删除模板：右上角「导入模板」选一套模板的压缩包，每套模板下面可以「导出模板」，不用的可以「删除」，正在使用的不能删除。导入的模板放在自己的文件夹，已有的模板和网站都不变；压缩包里不是模板用的文件（例如 PHP 程序）不会放进去。导入和删除只有管理员能做。',
            'en' => 'Site › Template can import, export and delete themes: Import a theme at the top right takes the zip of a theme, each theme can be exported, and one you do not use can be deleted, never the one in use. An imported theme gets a folder of its own, and the themes there and the site do not change; files in the zip that no theme uses, such as PHP programs, are left out. Only an administrator can import and delete.',
            'fr' => '« Site › Template » permet d’importer, d’exporter et de supprimer des thèmes : « Import a theme », en haut à droite, prend l’archive zip d’un thème, chaque thème s’exporte, et ceux qui ne servent pas se suppriment, jamais celui en service. Un thème importé reçoit son propre dossier, sans rien changer aux autres ni au site ; les fichiers de l’archive qui n’appartiennent pas à un thème, comme des programmes PHP, sont écartés. Seul un administrateur peut importer et supprimer.',
            'es' => '«Site › Template» permite importar, exportar y eliminar plantillas: «Import a theme», arriba a la derecha, admite el zip de una plantilla, cada plantilla se puede exportar, y las que no se usan se pueden eliminar, nunca la que está en uso. Una plantilla importada recibe su propia carpeta, y ni las demás ni el sitio cambian; los archivos del zip que no son de una plantilla, como los programas PHP, se descartan. Solo un administrador puede importar y eliminar.',
        ],
        [
            'zh' => '没有使用的模板，「导入初始内容」是灰的，不会再误把别的模板的示例新闻、示例公司信息加进网站。换模板时，新模板要用的栏目网站还没有，就勾上「同时导入它的初始内容」。导入初始内容不再改动网站菜单原来的顺序，新栏目排在后面。',
            'en' => 'Import the starter content is grey for a theme the site does not use, so the sample news and sample company of another theme no longer end up on the site by mistake. When you change to a theme that needs sections the site lacks, tick Import its starter content too. The import no longer changes the order of the menu: new sections come last.',
            'fr' => '« Import the starter content » est grisé pour un thème que le site n’utilise pas : les actualités et l’entreprise d’exemple d’un autre thème n’arrivent plus sur le site par erreur. Pour passer à un thème qui demande des rubriques absentes du site, cochez « Import its starter content too ». L’import ne change plus l’ordre du menu : les nouvelles rubriques viennent à la fin.',
            'es' => '«Import the starter content» aparece en gris en una plantilla que el sitio no usa: las noticias y la empresa de ejemplo de otra plantilla ya no llegan al sitio por error. Al cambiar a una plantilla que necesita secciones que el sitio no tiene, marque «Import its starter content too». La importación ya no cambia el orden del menú: las secciones nuevas van al final.',
        ],
        [
            'zh' => '模板「米莉」把「关于我们」和「联系我们」合并成一页「联系我们」：上面是关于我们，下面是留言表单和联系方式。原来的 <code>/about/</code> 自动跳到 <code>/contact/</code>。',
            'en' => 'In the theme Mili, About us and Contact are now one page, Contact: About us at the top, the form and the ways to reach the company below. The old <code>/about/</code> leads to <code>/contact/</code>.',
            'fr' => 'Dans le thème Mili, « À propos » et « Contact » ne font plus qu’une page, « Contact » : la présentation en haut, le formulaire et les coordonnées en dessous. L’ancienne adresse <code>/about/</code> mène à <code>/contact/</code>.',
            'es' => 'En la plantilla Mili, «Sobre nosotros» y «Contacto» son ahora una sola página, «Contacto»: arriba la presentación, abajo el formulario y los datos de contacto. La antigua dirección <code>/about/</code> lleva a <code>/contact/</code>.',
        ],
    ]],
    ['version' => '3.9', 'date' => '2026-12-25', 'items' => [
        [
            'zh' => '「备份」里新增「打包网站」，把网站打成一个 zip，传到主机解压就能用。有两种：「整个网站」有后台、程序、数据库、模板、图片和网页，用在有 PHP 的主机上；「HTML 目录」只有网页和用到的样式、脚本、图片，用在没有 PHP 的主机上，按现在保存的内容临时生成，自己的 <code>html</code> 文件夹和设置都不变。',
            'en' => 'Backup has a new part, Pack the site: one zip to upload to the host and unpack. There are two kinds. Whole site has the admin, the program, the database, the themes, the pictures and the pages, for a host with PHP. The folder html has just the pages with the styles, scripts and pictures they use, for a host without PHP: they are generated from the content as it is saved now, and your own folder <code>html</code> and the settings stay as they are.',
            'fr' => '« Backup » a une nouvelle partie, « Pack the site » : un zip à envoyer chez l’hébergeur et à décompresser. Il y en a deux. « Whole site » contient l’administration, le programme, la base de données, les thèmes, les images et les pages, pour un hébergement avec PHP. « The folder html » contient seulement les pages et les styles, scripts et images qu’elles utilisent, pour un hébergement sans PHP : elles sont générées à partir du contenu enregistré, sans toucher à votre dossier <code>html</code> ni aux réglages.',
            'es' => '«Backup» tiene una parte nueva, «Pack the site»: un zip para subir al alojamiento y descomprimir. Hay dos. «Whole site» contiene el panel, el programa, la base de datos, las plantillas, las imágenes y las páginas, para un alojamiento con PHP. «The folder html» contiene solo las páginas y los estilos, scripts e imágenes que usan, para un alojamiento sin PHP: se generan con el contenido guardado, sin tocar su carpeta <code>html</code> ni los ajustes.',
        ],
        [
            'zh' => '「备份 › 打包网站」里新增「FTP 上传」：填好主机的 FTP 地址、端口、账号和密码保存下来，以后点一下就打包并传到主机，断了可以接着传。主机支持时自动加密，密码加密保存，打包和备份都不带走。传完在主机面板里解压，再点一下删掉主机上的 zip。',
            'en' => 'Pack the site under Backup can now upload by FTP: save the address, port, user name and password of your host once, and a click packs the site and sends it there; an upload that broke goes on where it stopped. The connection is encrypted where the host can, and the password is kept encrypted, in no package and no backup. Unpack the zip in the panel of the host, and delete it there with another click.',
            'fr' => '« Pack the site », dans « Backup », peut maintenant envoyer par FTP : enregistrez une fois l’adresse, le port, l’identifiant et le mot de passe de votre hébergeur, et un clic empaquette le site et l’y envoie ; un envoi interrompu reprend où il s’est arrêté. La connexion est chiffrée si l’hébergeur le permet, et le mot de passe est conservé chiffré, dans aucun paquet ni sauvegarde. Décompressez le zip dans le panneau de l’hébergeur, puis supprimez-le d’un clic.',
            'es' => '«Pack the site», en «Backup», ahora también sube por FTP: guarde una vez la dirección, el puerto, el usuario y la contraseña de su alojamiento, y un clic empaqueta el sitio y lo envía; una subida interrumpida sigue donde se quedó. La conexión se cifra si el alojamiento lo permite, y la contraseña se guarda cifrada, en ningún paquete ni copia. Descomprima el zip en el panel del alojamiento y bórrelo allí con otro clic.',
        ],
        [
            'zh' => '自动切换到 HTTPS。在主机面板里申请好证书就行：系统发现证书生效，就把正式网址改成 <code>https://</code>，重新生成网站，旧的 <code>http://</code> 网址自动跳转过去；证书失效时暂停跳转并发邮件提醒。在「站点 › 站点信息」的「HTTPS」里看状态，也可以关闭。',
            'en' => 'The site goes over to HTTPS by itself. Ask for the certificate in the panel of the host, and that is all: once it works, the site address becomes <code>https://</code>, the site is built again and the old <code>http://</code> addresses lead there; when the certificate stops working, the redirect pauses and you get a mail. HTTPS under Site › Site info shows the state and can switch it off.',
            'fr' => 'Le site passe tout seul en HTTPS. Demandez le certificat dans le panneau de l’hébergeur, c’est tout : dès qu’il fonctionne, l’adresse du site devient <code>https://</code>, le site est généré de nouveau et les anciennes adresses <code>http://</code> y mènent ; si le certificat ne fonctionne plus, la redirection s’arrête et vous recevez un e-mail. « HTTPS » dans « Site › Site info » montre l’état et permet de le désactiver.',
            'es' => 'El sitio pasa solo a HTTPS. Pida el certificado en el panel del alojamiento y ya está: en cuanto funciona, la dirección del sitio pasa a <code>https://</code>, el sitio se genera de nuevo y las direcciones <code>http://</code> antiguas llevan allí; si el certificado deja de funcionar, la redirección se detiene y recibe un correo. «HTTPS», en «Site › Site info», muestra el estado y permite desactivarlo.',
        ],
        [
            'zh' => '登录两步验证，在「配置 › 安全配置」开启和关闭：用手机上的 Google Authenticator 等应用扫二维码，以后登录要再输入手机上的 6 位数字。手机丢了可以用恢复码登录。',
            'en' => 'Two-step sign-in, switched on and off in Configuration › Security: scan the QR code with Google Authenticator or a similar app on your phone, and a sign-in then also takes the 6 digits it shows. Recovery codes let you in when the phone is lost.',
            'fr' => 'Connexion en deux étapes, à activer ou désactiver dans « Configuration › Security » : scannez le QR code avec Google Authenticator ou une application semblable, et la connexion demande aussi les 6 chiffres affichés sur le téléphone. Des codes de secours permettent d’entrer si le téléphone est perdu.',
            'es' => 'Inicio de sesión en dos pasos, que se activa y desactiva en «Configuration › Security»: escanee el código QR con Google Authenticator o una aplicación parecida, y al entrar se piden también los 6 dígitos que muestra el teléfono. Los códigos de recuperación permiten entrar si se pierde el teléfono.',
        ],
        [
            'zh' => '删错了、改错了都能找回：删除的内容、单页和栏目进回收站，30 天内可以还原；每条内容保留最近 20 次修改前的样子，可以查看和还原。',
            'en' => 'What was deleted or changed by mistake can be brought back: deleted entries, single pages and sections go to a recycle bin for 30 days, and each entry keeps what it was before its last 20 changes, to look at and to restore.',
            'fr' => 'Ce qui a été supprimé ou modifié par erreur se récupère : contenus, pages simples et rubriques supprimés restent 30 jours dans une corbeille, et chaque contenu garde ses 20 dernières versions, à consulter et à rétablir.',
            'es' => 'Lo borrado o cambiado por error se puede recuperar: los contenidos, páginas y secciones borrados van 30 días a una papelera, y cada contenido guarda sus 20 últimas versiones, para verlas y restaurarlas.',
        ],
        [
            'zh' => '写内容更放心：「预览」看还没保存的页面，正在写的内容自动保存，状态可以选「定时发布」，到时间自动上线。',
            'en' => 'Writing is safer: Preview shows a page before it is saved, what you are writing is saved by itself, and with the status Scheduled an entry goes online at the time you set.',
            'fr' => 'Écrire est plus sûr : « Preview » montre la page avant l’enregistrement, le texte en cours est enregistré tout seul, et avec l’état « Scheduled » un contenu est publié à l’heure choisie.',
            'es' => 'Escribir es más seguro: «Preview» muestra la página antes de guardarla, lo que se está escribiendo se guarda solo, y con el estado «Scheduled» un contenido se publica a la hora elegida.',
        ],
        [
            'zh' => '改了网址名、换了栏目或者改了默认语言，旧网址自动跳转到新网址，搜索引擎收录的和别人保存的链接不会打不开。',
            'en' => 'When a URL name, a section or the default language changes, the old address leads to the new one by itself: links in search engines and bookmarks go on working.',
            'fr' => 'Quand un nom d’URL, une rubrique ou la langue par défaut change, l’ancienne adresse mène toute seule à la nouvelle : les liens des moteurs de recherche et les favoris continuent de fonctionner.',
            'es' => 'Cuando cambia un nombre de URL, una sección o el idioma predeterminado, la dirección antigua lleva sola a la nueva: los enlaces de los buscadores y los marcadores siguen funcionando.',
        ],
        [
            'zh' => '模板「米莉」新增「联系我们」页，访客的留言存进「扩展 › 表单留言」。接收地址在网站和后台同一个域名时填 <code>/form.php</code> 就行。模板的初始内容（<code>theme.json</code> 的 <code>starter</code>）可以带表单了。',
            'en' => 'The theme Mili has a Contact page whose messages arrive in Extensions › Form messages. Where the site and the admin share a domain, the receiving address is just <code>/form.php</code>. The starter content of a theme (<code>starter</code> in <code>theme.json</code>) can bring forms.',
            'fr' => 'Le thème Mili a une page « Contact » dont les messages arrivent dans « Extensions › Form messages ». Si le site et l’administration partagent un domaine, l’adresse de réception est simplement <code>/form.php</code>. Le contenu de départ d’un thème (<code>starter</code> dans <code>theme.json</code>) peut apporter des formulaires.',
            'es' => 'La plantilla Mili tiene una página de contacto cuyos mensajes llegan a «Extensions › Form messages». Si el sitio y el panel comparten dominio, la dirección de recepción es simplemente <code>/form.php</code>. El contenido inicial de una plantilla (<code>starter</code> en <code>theme.json</code>) puede traer formularios.',
        ],
        [
            'zh' => '伪静态规则改过，Kangle 服务器的虚拟主机（例如 kangle-PHP41）上后台不再显示 404。升级时把 <code>.htaccess</code> 和 <code>web.config</code> 一起换掉；Nginx 主机重新粘贴一次 <code>mili/nginx.conf</code>。数据库的自动备份压缩保存，占的空间小很多；留言和访问统计的数据库改用别人猜不到的名字。',
            'en' => 'The rewrite rules have changed, and on hosts with the Kangle server (such as kangle-PHP41) the admin no longer shows 404. When you update, replace <code>.htaccess</code> and <code>web.config</code> as well; on an Nginx host paste <code>mili/nginx.conf</code> once more. The automatic copies of the database are compressed and take far less space, and the databases of the messages and the statistics have names nobody can guess.',
            'fr' => 'Les règles de réécriture ont changé, et chez les hébergeurs avec le serveur Kangle (par exemple kangle-PHP41) l’administration n’affiche plus 404. Lors d’une mise à jour, remplacez aussi <code>.htaccess</code> et <code>web.config</code> ; avec Nginx, collez de nouveau <code>mili/nginx.conf</code>. Les copies automatiques de la base sont compressées et prennent bien moins de place, et les bases des messages et des statistiques ont des noms impossibles à deviner.',
            'es' => 'Las reglas de reescritura han cambiado, y en los alojamientos con el servidor Kangle (por ejemplo kangle-PHP41) el panel ya no muestra 404. Al actualizar, sustituya también <code>.htaccess</code> y <code>web.config</code>; con Nginx, pegue de nuevo <code>mili/nginx.conf</code>. Las copias automáticas de la base de datos se comprimen y ocupan mucho menos, y las bases de los mensajes y las estadísticas tienen nombres que nadie puede adivinar.',
        ],
    ]],
    ['version' => '3.8', 'date' => '2026-12-25', 'items' => [
        [
            'zh' => '系统小了很多。「站点 › 站点信息」的网站状态下面多了「HTML 目录」，默认是「只生成 HTML」：<code>html</code> 里只有网页，样式、脚本、图片和字体直接取自 <code>template</code> 里的模板，上传的图片放在新的 <code>upload</code> 文件夹里，都只存一份。以前复制到 <code>html</code> 里的，生成全站时自动删掉；生成完，暂存的那份网站也马上删掉。官网的 <code>html</code> 从 17 MB 变成 4 MB。改了模板的样式和图片，网站上马上就是新的。',
            'en' => 'The system is much smaller. Site › Site info has a new choice below Website status, The folder html, which starts as Pages only: <code>html</code> holds the pages alone, while styles, scripts, pictures and fonts come straight from the theme in <code>template</code> and uploaded pictures from the new folder <code>upload</code>, each kept once. Copies made in <code>html</code> before are deleted by the next build, and the temporary copy of the site as soon as a build is done. For our own site <code>html</code> went from 17 MB to 4 MB. A change to the styles or pictures of a theme is online at once.',
            'fr' => 'Le système est bien plus léger. Les informations du site ont un nouveau choix sous l’état du site, « The folder html », réglé au départ sur « Pages only » : <code>html</code> ne contient que les pages ; styles, scripts, images et polices viennent directement du thème dans <code>template</code>, et les images envoyées du nouveau dossier <code>upload</code>, en un seul exemplaire. Les copies faites auparavant dans <code>html</code> sont supprimées à la prochaine génération, et la copie temporaire du site dès la fin de la génération. Pour notre site, <code>html</code> est passé de 17 à 4 Mo. Une modification des styles ou des images d’un thème est en ligne aussitôt.',
            'es' => 'El sistema ocupa mucho menos. La información del sitio tiene una nueva opción debajo del estado del sitio, «The folder html», que empieza en «Pages only»: <code>html</code> contiene solo las páginas; los estilos, scripts, imágenes y fuentes se toman directamente de la plantilla en <code>template</code>, y las imágenes subidas de la nueva carpeta <code>upload</code>, una sola vez. Las copias hechas antes en <code>html</code> se borran en la siguiente generación, y la copia temporal del sitio en cuanto esta termina. En nuestro sitio, <code>html</code> pasó de 17 a 4 MB. Un cambio en los estilos o las imágenes de una plantilla se ve en línea al momento.',
        ],
        [
            'zh' => '选「只生成 HTML」时，主机上要有整个系统：<code>admin</code>、<code>html</code>、<code>mili</code>、<code>template</code>、<code>upload</code> 和根目录的两个设置文件。只想上传 <code>html</code>，或者域名绑定在 <code>html</code> 上，就选「生成全量网站」：样式、脚本和图片也复制进去，这个文件夹自己就是完整的网站。用 Nginx 的主机，请把新的 <code>mili/nginx.conf</code> 重新粘贴到面板的伪静态里；忘了的话，仪表盘的「网址检查」会提醒。',
            'en' => 'With Pages only, the whole system goes to the host: <code>admin</code>, <code>html</code>, <code>mili</code>, <code>template</code>, <code>upload</code> and the two settings files beside them. To upload only <code>html</code>, or where the domain points at <code>html</code>, choose A whole site: styles, scripts and pictures are copied into it as well, and the folder is a complete site by itself. On an Nginx host, paste the new <code>mili/nginx.conf</code> into the rewrite rules of the control panel again; if you forget, the URL check on the dashboard says so.',
            'fr' => 'Avec « Pages only », le système entier va chez l’hébergeur : <code>admin</code>, <code>html</code>, <code>mili</code>, <code>template</code>, <code>upload</code> et les deux fichiers de réglages à côté. Pour envoyer seulement <code>html</code>, ou si le domaine pointe sur <code>html</code>, choisissez « A whole site » : styles, scripts et images y sont copiés aussi, et le dossier est à lui seul un site complet. Chez un hébergeur Nginx, collez de nouveau <code>mili/nginx.conf</code> dans les règles de réécriture du panneau ; en cas d’oubli, le contrôle des adresses du tableau de bord le signale.',
            'es' => 'Con «Pages only», al alojamiento va el sistema entero: <code>admin</code>, <code>html</code>, <code>mili</code>, <code>template</code>, <code>upload</code> y los dos archivos de ajustes que los acompañan. Para subir solo <code>html</code>, o si el dominio apunta a <code>html</code>, elija «A whole site»: los estilos, scripts e imágenes se copian también ahí, y la carpeta es por sí sola un sitio completo. En un alojamiento con Nginx, pegue de nuevo el nuevo <code>mili/nginx.conf</code> en las reglas de reescritura del panel; si se olvida, la comprobación de direcciones del panel de control lo avisa.',
        ],
        [
            'zh' => '修复：主机把 PHP 限制在网站文件夹里（<code>open_basedir</code>，宝塔等面板默认打开）时，从备份还原总是出错。Windows 主机上，访客正在打开图片时也能还原了。',
            'en' => 'Fixed: restoring a backup always failed on a host that keeps PHP to the folders of the site (<code>open_basedir</code>, on by default in panels such as BT). On a Windows host a restore now also works while visitors are loading pictures.',
            'fr' => 'Corrigé : la restauration d’une sauvegarde échouait toujours chez un hébergeur qui limite PHP aux dossiers du site (<code>open_basedir</code>, activé d’office dans des panneaux comme BT). Sur un hébergement Windows, la restauration fonctionne aussi pendant que des visiteurs chargent des images.',
            'es' => 'Corregido: la restauración de una copia de seguridad fallaba siempre en un alojamiento que limita PHP a las carpetas del sitio (<code>open_basedir</code>, activado de serie en paneles como BT). En un alojamiento Windows, la restauración funciona también mientras los visitantes cargan imágenes.',
        ],
        [
            'zh' => '去掉了「站点 › 模板设置」，模板里的 <code>{theme:代号}</code> 标签和 <code>theme.json</code> 的 <code>options</code> 也一起去掉。每套模板都不一样，颜色、显示哪些部分由模板自己的文件决定，系统不再放一页固定的设置。自带的两套模板样子不变。',
            'en' => 'Site › Theme settings is gone, and with it the tag <code>{theme:code}</code> and the <code>options</code> of <code>theme.json</code>. Every theme is different: its own files decide its colours and which parts show, and the system no longer has a fixed page of settings for it. The two themes that come with the system look as before.',
            'fr' => '« Site › Theme settings » disparaît, avec la balise <code>{theme:code}</code> et la partie <code>options</code> de <code>theme.json</code>. Chaque thème est différent : ses propres fichiers décident de ses couleurs et des parties affichées, et le système n’a plus de page de réglages fixe pour cela. L’apparence des deux thèmes fournis ne change pas.',
            'es' => 'Desaparece «Site › Theme settings», y con ella la etiqueta <code>{theme:code}</code> y la parte <code>options</code> de <code>theme.json</code>. Cada plantilla es distinta: sus propios archivos deciden los colores y qué partes se muestran, y el sistema ya no tiene una página fija de ajustes para ello. Las dos plantillas incluidas se ven igual que antes.',
        ],
        [
            'zh' => '关站页的小狗米莉往下挪了一点，坐在地面上，不再悬空。',
            'en' => 'On the closed page Mili the dog sits a little lower, on the ground instead of just above it.',
            'fr' => 'Sur la page de fermeture, le chien Mili est assis un peu plus bas, sur le sol et non plus juste au-dessus.',
            'es' => 'En la página de cierre, el perro Mili está sentado un poco más abajo, en el suelo y no justo encima.',
        ],
    ]],
    ['version' => '3.7', 'date' => '2026-12-25', 'items' => [
        [
            'zh' => '「单页」「产品」「新闻」「案例」和自己新增的列表，右上角都有「导入」和「导出」。导出把这个列表的全部内容打包成一个 zip：每种语言的文字、SEO、图片（正文里的也在内）、所在的栏目、置顶、推荐和排序。导入可以选放到哪个栏目；网址名已经有的，可以跳过、覆盖，或者两条都留。有一处不对就什么都不导入。压缩包可以比主机的上传限制大，会自动分段上传。',
            'en' => 'Single pages, Products, News, Cases and every list of your own now have Import and Export at the top right. Export packs everything of the list into one zip: the texts in every language, the SEO, the pictures (those inside the texts too), the section, pinned, featured and the order. Import asks which section it goes into, and whether an entry whose address exists is skipped, replaced or kept beside the other. If anything is wrong with the zip, nothing is imported. The zip may be bigger than the upload limit of the host: it is sent in parts.',
            'fr' => 'Les pages simples, les produits, les actualités, les réalisations et toutes vos listes ont maintenant « Import » et « Export » en haut à droite. L’export réunit tout le contenu de la liste dans un zip : les textes dans chaque langue, le SEO, les images (y compris celles des textes), la rubrique, les contenus épinglés ou mis en avant et l’ordre. L’import demande la rubrique de destination et s’il faut ignorer, remplacer ou garder en double un contenu dont l’adresse existe déjà. Si quelque chose ne va pas dans le zip, rien n’est importé. Le zip peut dépasser la limite d’envoi de l’hébergeur : il est envoyé en plusieurs parties.',
            'es' => 'Las páginas, los productos, las noticias, los casos y todas sus listas tienen ahora «Import» y «Export» arriba a la derecha. La exportación reúne todo el contenido de la lista en un zip: los textos en cada idioma, el SEO, las imágenes (también las de los textos), la sección, los fijados, los destacados y el orden. La importación pregunta a qué sección va y si un contenido cuya dirección ya existe se omite, se reemplaza o se conserva junto al otro. Si algo del zip no es correcto, no se importa nada. El zip puede superar el límite de subida del alojamiento: se envía por partes.',
        ],
        [
            'zh' => '关站页和 404 页热闹多了。关站页有彩灯、招牌跑马灯、烟囱冒烟、萤火虫、流星、扫地机器人，卷帘门还会抬起来，一只猫往外看；404 页的数字会跳，放大镜会动，兔子从数字后面探头，还有蝴蝶、小鸟、热气球和风车，米莉的眼睛跟着鼠标转。电脑设了「减少动态效果」的访客看到安静的版本；右下角的按钮可以随时播放或暂停。',
            'en' => 'The closed page and the 404 page are much livelier. The closed page has strings of coloured lights, lights running round the sign, smoke, fireflies, shooting stars and a sweeping robot, and now and then the shutter lifts and a cat looks out. On the 404 page the numbers jump, the magnifying glass moves, a rabbit peeps out from behind a number, with butterflies, birds, a balloon and a windmill, and Mili\'s eyes follow the pointer. Visitors whose device asks for less motion see a calm version; a button at the bottom right of the picture plays or pauses it at any time.',
            'fr' => 'La page de fermeture et la page 404 sont bien plus animées. Page de fermeture : guirlandes lumineuses, lumières qui courent autour de l’enseigne, fumée, lucioles, étoiles filantes, robot balayeur, et le rideau se lève parfois sur un chat qui regarde dehors. Page 404 : les chiffres sautent, la loupe bouge, un lapin se montre derrière un chiffre, avec papillons, oiseaux, montgolfière et moulin, et les yeux de Mili suivent le pointeur. Les visiteurs dont l’appareil demande moins d’animations voient une version calme ; un bouton en bas à droite de l’image lance ou arrête l’animation à tout moment.',
            'es' => 'La página de cierre y la página 404 tienen mucha más vida. La de cierre tiene guirnaldas de luces, luces que recorren el letrero, humo, luciérnagas, estrellas fugaces y un robot que barre, y a veces la persiana se levanta y un gato mira hacia fuera. En la 404 los números saltan, la lupa se mueve y un conejo asoma detrás de un número, con mariposas, pájaros, un globo y un molino, y los ojos de Mili siguen el puntero. Quien tiene su dispositivo con menos movimiento ve una versión tranquila; un botón abajo a la derecha de la imagen la reproduce o la pausa en cualquier momento.',
        ],
    ]],
    ['version' => '3.6', 'date' => '2026-12-25', 'items' => [
        [
            'zh' => '「站点 › 站点信息」最上面新增「网站状态」开关。关闭时展开「关站提示」，每种语言可以写一段话；保存后整个网站马上变成专门设计的关站页，后台照常使用。打不开的网址显示新的 404 页。两个页面都有动画，按访客的语言显示，跟随系统的深色和浅色；关站页告诉搜索引擎只是暂时关闭，不影响收录。',
            'en' => 'Site › Site info now begins with a switch, Site status. Turn it off and the message for the closed page unfolds, a text for each language; once saved, the whole site becomes a page designed for it, while the admin works as always. Addresses that do not exist show a new 404 page. Both pages are animated, in the language of the visitor and in dark or light like their device; the closed page tells search engines that it is only for now, so your pages stay listed.',
            'fr' => '« Site › Site info » commence par un interrupteur, « Site status ». À la fermeture, le message de la page de fermeture se déplie, un texte par langue ; une fois enregistré, tout le site devient une page conçue pour cela, et l’administration fonctionne comme toujours. Les adresses inexistantes affichent une nouvelle page 404. Les deux pages sont animées, dans la langue du visiteur, en clair ou en sombre selon son appareil ; la page de fermeture indique aux moteurs de recherche que c’est provisoire, vos pages restent donc référencées.',
            'es' => '«Site › Site info» empieza ahora con un interruptor, «Site status». Al cerrar se despliega el mensaje de la página de cierre, un texto por idioma; al guardar, todo el sitio pasa a ser una página diseñada para ello, y la administración sigue funcionando. Las direcciones que no existen muestran una nueva página 404. Ambas páginas están animadas, en el idioma del visitante y en claro u oscuro según su dispositivo; la de cierre indica a los buscadores que es temporal, así que sus páginas siguen indexadas.',
        ],
        [
            'zh' => '编辑器大大加强：可以上传图片（一次多张）、从已上传的图片里选、直接粘贴截图，插入表格、合并单元格，插入哔哩哔哩、YouTube、腾讯视频、优酷和 Vimeo 的视频；还有文字颜色和背景色、字号、对齐、多种列表、引用、特殊符号、查找替换、源代码和全屏。外来的脚本和不认识的嵌入代码照样会被去掉。',
            'en' => 'A much stronger editor: upload pictures, several at once, choose from those uploaded before or paste a screenshot; insert tables and merge cells; insert videos of Bilibili, YouTube, Tencent Video, Youku and Vimeo. Also text and background colours, font sizes, alignment, more kinds of lists, quotes, special characters, find and replace, source code and full screen. Scripts and unknown embed codes are still taken out.',
            'fr' => 'Un éditeur bien plus complet : téléverser des images, plusieurs à la fois, choisir parmi celles déjà envoyées ou coller une capture d’écran ; insérer des tableaux et fusionner des cellules ; insérer des vidéos de Bilibili, YouTube, Tencent Video, Youku et Vimeo. Et aussi couleurs du texte et du fond, tailles, alignement, plusieurs types de listes, citations, caractères spéciaux, rechercher-remplacer, code source et plein écran. Les scripts et les codes d’intégration inconnus restent supprimés.',
            'es' => 'Un editor mucho más completo: subir imágenes, varias a la vez, elegir entre las ya subidas o pegar una captura; insertar tablas y combinar celdas; insertar vídeos de Bilibili, YouTube, Tencent Video, Youku y Vimeo. También colores de texto y de fondo, tamaños, alineación, más tipos de listas, citas, caracteres especiales, buscar y reemplazar, código fuente y pantalla completa. Los scripts y los códigos de inserción desconocidos se siguen eliminando.',
        ],
        [
            'zh' => '前台的样子可以在后台调：「站点 › 模板设置」是新的标签页，改主色和深色，选择显示哪些部分、每行几张卡片、首页显示几个案例等，每套模板自己说明有哪些设置。模型和栏目里可以设「每页条数」和「列表排序」，栏目没设时用模型的。模板里用新标签 <code>{theme:代号}</code> 取这些设置。',
            'en' => 'The look of the site can be set in the admin: Site › Theme settings, a new tab, has the main and the dark colour, which parts show, how many cards a row holds, how many cases the home page shows and so on; each theme says which settings it has. Models and sections have Entries per page and Order of the list; a section without its own takes those of its model. Templates read these settings with the new tag <code>{theme:code}</code>.',
            'fr' => 'L’apparence du site se règle dans l’administration : « Site › Theme settings », un nouvel onglet, propose la couleur principale et la couleur sombre, les parties à afficher, le nombre de cartes par ligne, de réalisations sur l’accueil, etc. ; chaque thème indique ses réglages. Les modèles et les rubriques ont un nombre de contenus par page et un ordre de liste ; une rubrique sans réglage prend ceux de son modèle. Les gabarits lisent ces réglages avec la nouvelle balise <code>{theme:code}</code>.',
            'es' => 'El aspecto del sitio se ajusta en la administración: «Site › Theme settings», una pestaña nueva, tiene el color principal y el oscuro, qué partes se muestran, cuántas tarjetas por fila, cuántos casos en la portada, etc.; cada plantilla indica sus ajustes. Los modelos y las secciones tienen número de contenidos por página y orden de la lista; una sección sin ajuste propio toma los de su modelo. Las plantillas leen estos ajustes con la nueva etiqueta <code>{theme:code}</code>.',
        ],
        [
            'zh' => '每条内容都可以单独选「页面模板」：有专门设计的产品页，也可以换成普通的单页。通用模板改了名字，和用途一致：单页是 <code>page</code>（原来的 <code>single</code>），新闻列表是 <code>newslist</code>，新闻详情是 <code>news</code>；升级时自动换好。',
            'en' => 'Every entry can choose its own Page template: a product page designed for it, or a plain single page. The general templates are named after what they are for: a single page is <code>page</code> (once <code>single</code>), the news list is <code>newslist</code>, a news entry is <code>news</code>; the update changes them over by itself.',
            'fr' => 'Chaque contenu peut choisir son propre gabarit de page : une page produit conçue pour lui ou une simple page. Les gabarits généraux portent le nom de leur usage : une page simple est <code>page</code> (auparavant <code>single</code>), la liste des actualités <code>newslist</code>, une actualité <code>news</code> ; la mise à jour les remplace d’elle-même.',
            'es' => 'Cada contenido puede elegir su propia plantilla de página: una página de producto diseñada para él o una página sencilla. Las plantillas generales se llaman según su uso: una página es <code>page</code> (antes <code>single</code>), la lista de noticias <code>newslist</code> y una noticia <code>news</code>; la actualización las cambia sola.',
        ],
        [
            'zh' => '内容列表、搜索结果和「栏目」的右上角新增「显示语言」：选哪种语言，标题和栏目名称就用哪种，下次打开还是它。「新增单页」和新增产品一样是标签页。「栏目」里单页的「内容」一列显示 1，点一下就编辑。',
            'en' => 'A new menu, Language, at the top right of the content lists, the search results and Sections, sets the language of the titles and section names, and is remembered for the next time. Add page is a tab, as it is for products. In Sections, the Entries column of a single page shows 1; click it to edit the page.',
            'fr' => 'En haut à droite des listes de contenus, des résultats de recherche et des rubriques, un menu choisit la langue des titres et des noms de rubriques ; il est conservé pour la prochaine fois. L’ajout d’une page est un onglet, comme pour les produits. Dans les rubriques, la colonne des contenus d’une page affiche 1 ; un clic l’ouvre pour modification.',
            'es' => 'Arriba a la derecha de las listas de contenido, de los resultados de búsqueda y de las secciones, un menú elige el idioma de los títulos y de los nombres de sección, y se recuerda para la próxima vez. Añadir una página es una pestaña, como en los productos. En las secciones, la columna de contenidos de una página muestra 1; haga clic para editarla.',
        ],
        [
            'zh' => '同一局域网里的电脑和手机可以看网站：在 MILICMS调试器 的「调试」或托盘菜单里打开「局域网访问」，用这台电脑的 IP 加端口打开。后台仍然只能在这台电脑上打开。',
            'en' => 'Computers and phones on the same network can see the site: turn on 局域网访问 (network access) under 调试 in the MILICMS debugger or in its tray menu, then open the IP address of this computer with its port. The admin still opens on this computer only.',
            'fr' => 'Les ordinateurs et téléphones du même réseau peuvent voir le site : activez 局域网访问 (accès réseau) sous 调试 dans le débogueur MILICMS ou dans son menu de la zone de notification, puis ouvrez l’adresse IP de cet ordinateur avec son port. L’administration ne s’ouvre toujours que sur cet ordinateur.',
            'es' => 'Los ordenadores y teléfonos de la misma red pueden ver el sitio: active 局域网访问 (acceso de red) en 调试 del depurador MILICMS o en su menú de la bandeja, y abra la dirección IP de este ordenador con su puerto. La administración sigue abriéndose solo en este ordenador.',
        ],
        [
            'zh' => '修正：打开一条内容什么都没改，离开时不再提示有修改没保存；调试器的「检查服务」不再偶尔误报出错。',
            'en' => 'Fixed: leaving an entry you did not change no longer asks about unsaved changes; the check of the services in the debugger no longer reports an error now and then where there is none.',
            'fr' => 'Corrigé : quitter un contenu non modifié ne demande plus d’enregistrer ; la vérification des services dans le débogueur ne signale plus parfois une erreur qui n’existe pas.',
            'es' => 'Corregido: al salir de un contenido sin cambios ya no se pregunta por cambios sin guardar; la comprobación de los servicios en el depurador ya no indica a veces un error inexistente.',
        ],
    ]],
    ['version' => '3.5', 'date' => '2026-12-25', 'items' => [
        [
            'zh' => '保存很快：修改先留在后台，不再每保存一次就生成整个网站。改好以后点一次顶部的「生成全站」，改过的页面一起更新到网站；生成在后台进行，可以继续做别的。想要每次保存都更新网站，在「配置 › 基础配置」勾选「保存以后自动生成网站」。',
            'en' => 'Saving is fast: a change stays in the admin first, and the whole site is no longer built after every save. When you are done, click “Build site” at the top once, and all changed pages go online together; it builds in the background while you go on. To update the site at every save, tick “Build the website after every save” in Settings › General.',
            'fr' => 'L’enregistrement est rapide : une modification reste d’abord dans l’administration, le site entier n’est plus généré à chaque fois. Quand tout est prêt, un clic sur « Build site » en haut met en ligne toutes les pages modifiées ; la génération se fait en arrière-plan pendant que vous continuez. Pour mettre à jour le site à chaque enregistrement, cochez cette option dans la configuration de base.',
            'es' => 'Guardar es rápido: un cambio se queda primero en la administración y ya no se genera todo el sitio cada vez. Cuando termine, haga clic una vez en «Build site» arriba y todas las páginas modificadas se publican juntas; se genera en segundo plano mientras usted sigue. Para actualizar el sitio en cada guardado, marque esa opción en la configuración básica.',
        ],
        [
            'zh' => '列表里的「状态」「置顶」「推荐」点一下马上变，不再等待和刷新页面，也不再弹出绿色提示；只有没保存成功时才提示。',
            'en' => 'The switches for status, pinned and recommended in the lists turn at the click: no waiting, no new page and no green message. You are told only when something was not saved.',
            'fr' => 'Dans les listes, les interrupteurs de statut, d’épinglage et de recommandation changent au clic : ni attente, ni rechargement, ni message vert. Un message n’apparaît que si l’enregistrement a échoué.',
            'es' => 'En las listas, los interruptores de estado, fijado y recomendado cambian al hacer clic: sin espera, sin recargar la página y sin mensaje verde. Solo se avisa si algo no se guardó.',
        ],
        [
            'zh' => '菜单打开更快：点菜单和标签页时只换右边的内容，菜单里的页面提前取好，点下去约 20 毫秒就显示出来，再和服务器核对一遍。登录、角色和防伪造检查都和以前一样。',
            'en' => 'The menu opens faster: a click on the menu or a tab changes only the content on the right, and the pages of the menu are fetched ahead, so they show about 20 milliseconds after the click and are then compared with the server. Sign-in, roles and the protection against forged requests are as before.',
            'fr' => 'Le menu s’ouvre plus vite : un clic sur le menu ou un onglet ne change que le contenu de droite, et les pages du menu sont chargées d’avance ; elles s’affichent environ 20 millisecondes après le clic, puis sont comparées avec le serveur. Connexion, rôles et protection contre les requêtes falsifiées restent inchangés.',
            'es' => 'El menú se abre más rápido: un clic en el menú o en una pestaña cambia solo el contenido de la derecha, y las páginas del menú se cargan de antemano; se muestran unos 20 milisegundos después del clic y luego se comparan con el servidor. El inicio de sesión, los roles y la protección contra peticiones falsificadas siguen igual.',
        ],
        [
            'zh' => '内容列表（单页、产品、新闻、案例）的标题和网址名排成一行，不再上下两行，一屏能看到更多内容。标题太长时用省略号，鼠标停在上面显示全部。',
            'en' => 'In the content lists (Pages, Products, News, Cases) the title and its address name share one line instead of two, so more fits on the screen. A title that is too long ends in …; rest the mouse on it to read it in full.',
            'fr' => 'Dans les listes de contenus (pages, produits, actualités, réalisations), le titre et son nom d’adresse tiennent sur une seule ligne au lieu de deux : l’écran en montre davantage. Un titre trop long se termine par « … » ; laissez la souris dessus pour le lire en entier.',
            'es' => 'En las listas de contenido (páginas, productos, noticias, casos), el título y su nombre de dirección van en una sola línea en vez de dos, y así cabe más en la pantalla. Un título demasiado largo termina en «…»; deje el ratón encima para leerlo entero.',
        ],
        [
            'zh' => '左边菜单收窄到刚好放下标志和文字（144 像素，最早是 240），右边的内容更宽。以前拖动菜单边线留下的宽度不再使用；想要别的宽度，拖动边线即可，双击边线恢复默认。',
            'en' => 'The menu on the left is now just wide enough for the logo and its names (144 pixels, once 240), which leaves more room for the pages. A width kept from dragging its edge in an earlier version no longer counts; drag the edge for another width, double-click it for the default.',
            'fr' => 'Le menu de gauche a désormais juste la largeur du logo et de ses noms (144 pixels, autrefois 240), ce qui laisse plus de place aux pages. Une largeur réglée dans une version précédente n’est plus prise en compte ; faites glisser le bord pour la changer, double-cliquez dessus pour revenir à la valeur par défaut.',
            'es' => 'El menú de la izquierda tiene ahora justo el ancho del logotipo y de sus nombres (144 píxeles, antes 240) y deja más sitio a las páginas. Un ancho ajustado en una versión anterior ya no cuenta; arrastre el borde para cambiarlo y haga doble clic en él para volver al predeterminado.',
        ],
        [
            'zh' => '页面细节再打磨：列表里的勾选框、开关和文字对齐，搜索框和按钮等高；仪表盘最近的修改和登录一条一行；表单底部、卡片之间的空白统一；SEO 一栏的箭头和下拉框一致；没有内容的列表不再显示「共 0 条」。取消离开有修改的页面时，菜单回到原来那一项。',
            'en' => 'Finer details: the boxes and switches in lists sit on the line of the text, the search box is as high as its buttons; the latest changes and sign-ins on the dashboard take one line each; the space under forms and between cards is even; the arrow of the SEO part matches the select boxes; an empty list no longer says “0 in all”. When you choose to stay on a page with unsaved changes, the menu goes back to its item.',
            'fr' => 'Des détails plus soignés : cases et interrupteurs des listes sont alignés sur le texte, le champ de recherche a la hauteur de ses boutons ; dans le tableau de bord, chaque modification et chaque connexion récente tient sur une ligne ; l’espace sous les formulaires et entre les cartes est régulier ; une liste vide n’affiche plus « 0 ». Si vous restez sur une page non enregistrée, le menu revient à son entrée.',
            'es' => 'Detalles más cuidados: las casillas y los interruptores de las listas se alinean con el texto y el buscador tiene la altura de sus botones; en el panel, cada cambio y cada inicio de sesión recientes ocupan una línea; el espacio bajo los formularios y entre las tarjetas es uniforme; una lista vacía ya no indica «0». Si decide quedarse en una página sin guardar, el menú vuelve a su entrada.',
        ],
    ]],
    ['version' => '3.4', 'date' => '2026-12-25', 'items' => [
        [
            'zh' => '后台菜单更简单：「信息」改名为「站点」，语言和模板并进来，四个标签页依次是站点信息、公司信息、语言、模板；「内容」下面改叫单页、产品、新闻、案例。菜单默认窄了四分之一，仍可拖动边线改宽。每个角色能打开的页面和以前一样。',
            'en' => 'A simpler admin menu: “Site info” is now Site and takes in the languages and the templates, as four tabs: Site info, Company info, Languages, Template. The menu is a quarter narrower by default; drag its edge to make it wider. Every role opens the same pages as before.',
            'fr' => 'Un menu d’administration plus simple : « Site info » devient « Site » et reprend les langues et les thèmes, en quatre onglets : Site info, Company info, Languages, Template. Le menu est d’un quart plus étroit par défaut ; faites glisser son bord pour l’élargir. Chaque rôle ouvre les mêmes pages qu’avant.',
            'es' => 'Un menú de administración más sencillo: «Site info» pasa a ser «Site» y reúne los idiomas y las plantillas en cuatro pestañas: Site info, Company info, Languages, Template. El menú es una cuarta parte más estrecho por defecto; arrastre su borde para ensancharlo. Cada rol abre las mismas páginas que antes.',
        ],
        [
            'zh' => '后台每一页重新排版：长的设置页分成几段，左边是说明，右边是填写的地方；编辑内容和栏目时，发布、排序和「保存」固定在右边，不用滚到底；列表加了淡淡的竖线，筛选和列表放在一起；模板并排显示。',
            'en' => 'Every page of the admin is laid out anew: long settings pages are divided into parts, with what a part is for on the left and its fields on the right; while you edit an entry or a section, publishing, order and Save stay in view on the right; lists have faint vertical lines and their filters in the same card; templates show side by side.',
            'fr' => 'Chaque page de l’administration a une nouvelle mise en page : les longues pages de réglages sont divisées en parties, l’explication à gauche et les champs à droite ; pendant l’édition d’un contenu ou d’une rubrique, la publication, l’ordre et « Save » restent visibles à droite ; les listes ont de fines lignes verticales et leurs filtres dans la même carte ; les thèmes s’affichent côte à côte.',
            'es' => 'Cada página de la administración tiene una nueva disposición: las páginas largas de ajustes se dividen en partes, con la explicación a la izquierda y los campos a la derecha; al editar un contenido o una sección, la publicación, el orden y «Save» quedan siempre a la vista a la derecha; las listas tienen finas líneas verticales y sus filtros en la misma tarjeta; las plantillas se muestran una junto a otra.',
        ],
        [
            'zh' => '点菜单几乎没有等待：鼠标停在菜单上时，浏览器先把那一页准备好，点下去直接显示；后台的页面模板编译后存在 <code>mili/data/cache</code>，样式和脚本由浏览器保存；调试器和「启动后台.bat」打开了 OPcache。登录和权限每次照样检查，缓存文件带签名，被改动过就不用。「日志 › 服务器信息」显示主机有没有开 OPcache。',
            'en' => 'A click in the menu hardly waits any more: while the mouse rests on an item the browser makes its page ready, and the click only shows it; the compiled pages of the admin are kept in <code>mili/data/cache</code>, and the browser keeps styles and scripts; the debugger and 启动后台.bat run with OPcache. Sign-in and permissions are checked every time as before, and a kept file is signed and not used once it was altered. Logs › Server info says whether the host has OPcache on.',
            'fr' => 'Un clic dans le menu ne fait presque plus attendre : quand la souris s’arrête sur une entrée, le navigateur prépare sa page, et le clic ne fait que l’afficher ; les pages compilées de l’administration sont conservées dans <code>mili/data/cache</code>, et le navigateur garde les styles et les scripts ; le débogueur et 启动后台.bat fonctionnent avec OPcache. La connexion et les droits sont vérifiés à chaque fois comme avant, et un fichier conservé est signé : modifié, il n’est pas utilisé. « Logs › Server info » indique si OPcache est activé sur l’hébergement.',
            'es' => 'Un clic en el menú ya casi no hace esperar: cuando el ratón se detiene en una entrada, el navegador prepara su página y el clic solo la muestra; las páginas compiladas de la administración se guardan en <code>mili/data/cache</code>, y el navegador conserva los estilos y los scripts; el depurador y 启动后台.bat funcionan con OPcache. El acceso y los permisos se comprueban cada vez como antes, y un archivo guardado va firmado: si se ha modificado, no se usa. «Logs › Server info» indica si el alojamiento tiene OPcache activado.',
        ],
        [
            'zh' => '修正：左上角的网站名称在 3.3 里显示成了一个黄色小标签，现在恢复正常。',
            'en' => 'Fixed: in 3.3 the site name at the top left looked like a small yellow label; it is itself again.',
            'fr' => 'Corrigé : dans la 3.3, le nom du site en haut à gauche ressemblait à une petite étiquette jaune ; il a retrouvé son aspect.',
            'es' => 'Corregido: en la 3.3 el nombre del sitio, arriba a la izquierda, parecía una pequeña etiqueta amarilla; ha recuperado su aspecto.',
        ],
    ]],
    ['version' => '3.3', 'date' => '2026-12-24', 'items' => [
        [
            'zh' => '后台菜单重新分组：「内容」下面每个模型一项，单页内容、产品内容、新闻内容、案例内容，新增一个列表模型就多一项；「扩展」移到「网站」下面，在「信息」和「栏目」中间；「标签」放进「扩展」，是它的第一个标签页，点「扩展」就先看到。每个角色能打开的页面和以前一样。',
            'en' => 'The admin menu is grouped anew: under Content each model has an item, Single pages, Products, News and Cases, and a list model you add gets its own; Extensions is now under Website, between Site info and Sections, and Labels is its first tab, the one it opens with. Every role opens the same pages as before.',
            'fr' => 'Le menu de l’administration est regroupé autrement : sous « Content », chaque modèle a son entrée, Single pages, Products, News et Cases, et un modèle de liste ajouté a aussitôt la sienne ; « Extensions » passe sous « Website », entre « Site info » et « Sections », et « Labels » en est le premier onglet, celui qui s’ouvre d’abord. Chaque rôle ouvre les mêmes pages qu’avant.',
            'es' => 'El menú de la administración se agrupa de otra forma: en «Content» cada modelo tiene su entrada, Single pages, Products, News y Cases, y un modelo de lista que añada tiene la suya al momento; «Extensions» pasa a «Website», entre «Site info» y «Sections», y «Labels» es su primera pestaña, la que se abre primero. Cada rol abre las mismas páginas que antes.',
        ],
        [
            'zh' => '新增默认模型「案例」：代号 <code>case</code>，列表页模板 <code>cases</code>，详情页模板 <code>case</code>，字段有标题、摘要、正文和图片。mili 和 basic 两套模板都带这两个页面。新网站一开始就有单页、产品、新闻、案例四个模型。',
            'en' => 'A new default model, Cases: its code is <code>case</code>, its list template <code>cases</code>, its item template <code>case</code>, and its fields are title, summary, body and photos. Both themes, mili and basic, have the two pages. A new site starts with four models: single page, product, news and case.',
            'fr' => 'Un nouveau modèle par défaut, les réalisations : son code est <code>case</code>, son modèle de liste <code>cases</code>, son modèle de contenu <code>case</code>, et ses champs sont le titre, le résumé, le texte et les photos. Les deux thèmes, mili et basic, ont ces deux pages. Un nouveau site commence avec quatre modèles : page unique, produit, actualité et réalisation.',
            'es' => 'Un nuevo modelo por defecto, los casos: su código es <code>case</code>, su plantilla de lista <code>cases</code>, su plantilla de contenido <code>case</code>, y sus campos son título, resumen, texto y fotos. Los dos temas, mili y basic, tienen estas dos páginas. Un sitio nuevo empieza con cuatro modelos: página única, producto, noticia y caso.',
        ],
        [
            'zh' => '内容列表重做：每一行有「状态」「置顶」「推荐」三个开关，点一下就改；排序直接填数字，改好点「保存排序」；还能看到网站上每个页面的访问量。勾选几条可以一起发布、设为草稿、复制、移动或删除。「单页内容」也有状态开关，关掉的单页从网站和导航里去掉，内容还在后台。置顶的内容在网站的列表里排最前面；模板里写 <code>{list products featured}</code> 只列出推荐的，<code>[pinned]</code>、<code>[featured]</code> 可以用来显示标记。',
            'en' => 'The lists of entries are new: each row has the switches Status, Pinned and Featured, changed with one click; the order is a number to type in, kept with “Save order”; and the views of each page of the site are shown. Tick several to publish, draft, copy, move or delete them together. Single pages has a status switch too: a page switched off leaves the site and its navigation, its content stays in the admin. Pinned entries come first in the lists of the site; in a template <code>{list products featured}</code> lists only the featured ones, and <code>[pinned]</code> and <code>[featured]</code> can show a mark.',
            'fr' => 'Les listes de contenus sont refaites : chaque ligne a les interrupteurs « Status », « Pinned » et « Featured », modifiés d’un clic ; l’ordre est un nombre à saisir, enregistré avec « Save order » ; et les vues de chaque page du site sont affichées. Cochez-en plusieurs pour les publier, les mettre en brouillon, les copier, les déplacer ou les supprimer ensemble. « Single pages » a aussi un interrupteur : une page désactivée quitte le site et sa navigation, son contenu reste dans l’administration. Les contenus épinglés viennent en premier dans les listes du site ; dans un modèle, <code>{list products featured}</code> ne donne que les contenus mis en avant, et <code>[pinned]</code> et <code>[featured]</code> permettent d’afficher une marque.',
            'es' => 'Las listas de contenidos son nuevas: cada fila tiene los interruptores «Status», «Pinned» y «Featured», que se cambian con un clic; el orden es un número que se escribe y se guarda con «Save order»; y se muestran las visitas de cada página del sitio. Marque varios para publicarlos, pasarlos a borrador, copiarlos, moverlos o eliminarlos juntos. «Single pages» también tiene un interruptor: una página desactivada sale del sitio y de su navegación, y su contenido queda en la administración. Los contenidos fijados van primero en las listas del sitio; en una plantilla, <code>{list products featured}</code> muestra solo los destacados, y <code>[pinned]</code> y <code>[featured]</code> sirven para mostrar una marca.',
        ],
        [
            'zh' => '模板标签更短、更好读。标签后面直接写名字：<code>{list news}</code>、<code>{slide home}</code>、<code>{pics photos}</code>；列表里直接写 <code>[title]</code>、<code>[link]</code>，指最里面的那个列表；条件不用括号：<code>{if [i]=1}</code>；开关只写名字：<code>{list num=12 page}</code>。原来的写法全部照样能用，旧主题不用改；想改成简写，运行 <code>php mili/tools/short-tags.php --write</code>。开发手册、调试器的标签卡片和「生成模板」都用简写。简写里写错的标签名和列表里写错的名字同样会在生成前指出来。',
            'en' => 'Template tags are shorter and easier to read. A name goes right after the tag: <code>{list news}</code>, <code>{slide home}</code>, <code>{pics photos}</code>; in a list write just <code>[title]</code> or <code>[link]</code>, which is of the innermost list; a condition needs no brackets: <code>{if [i]=1}</code>; a switch is only its name: <code>{list num=12 page}</code>. The long forms all still work and older themes need no change; <code>php mili/tools/short-tags.php --write</code> rewrites a theme in the short forms. The developer manual, the tag cards of the debugger and the themes it makes from static pages all use them. A misspelt tag, or a misspelt name in a list, still stops the build with its line.',
            'fr' => 'Les balises des modèles sont plus courtes et plus lisibles. Le nom suit directement la balise : <code>{list news}</code>, <code>{slide home}</code>, <code>{pics photos}</code> ; dans une liste, écrivez simplement <code>[title]</code> ou <code>[link]</code>, qui désigne la liste la plus intérieure ; une condition se passe de parenthèses : <code>{if [i]=1}</code> ; une option s’écrit par son seul nom : <code>{list num=12 page}</code>. Les formes longues restent valables et les anciens thèmes n’ont rien à changer ; <code>php mili/tools/short-tags.php --write</code> réécrit un thème en formes courtes. Le manuel du développeur, les fiches de balises du débogueur et les thèmes qu’il crée à partir de pages statiques les emploient tous. Une balise mal orthographiée, ou un nom mal orthographié dans une liste, arrête toujours la génération en indiquant la ligne.',
            'es' => 'Las etiquetas de las plantillas son más cortas y fáciles de leer. El nombre va justo después de la etiqueta: <code>{list news}</code>, <code>{slide home}</code>, <code>{pics photos}</code>; dentro de una lista basta con <code>[title]</code> o <code>[link]</code>, que se refiere a la lista más interior; una condición no necesita paréntesis: <code>{if [i]=1}</code>; un interruptor es solo su nombre: <code>{list num=12 page}</code>. Las formas largas siguen funcionando y los temas anteriores no necesitan cambios; <code>php mili/tools/short-tags.php --write</code> reescribe un tema con las formas cortas. El manual del desarrollador, las fichas de etiquetas del depurador y los temas que este crea a partir de páginas estáticas las usan todos. Una etiqueta mal escrita, o un nombre mal escrito en una lista, sigue deteniendo la generación e indica la línea.',
        ],
        [
            'zh' => '每个页面自己就有标题和描述，模板里不用再写 <code>{set title=…}</code>：<code>{page:title}</code> 是「内容或栏目的名称 — 网站名称」，首页用首页标题；<code>{page:description}</code> 用摘要或栏目简介；新的 <code>{page:name}</code> 只有名称。用 <code>{set}</code> 或在后台的 SEO 里填了的，以填的为准。',
            'en' => 'Every page has its title and description by itself, without <code>{set title=…}</code> in the template: <code>{page:title}</code> is “name of the entry or section — site name”, on the home page the home page title; <code>{page:description}</code> is the summary or the section’s introduction; the new <code>{page:name}</code> is the name alone. What <code>{set}</code> or the SEO fields in the admin give comes first.',
            'fr' => 'Chaque page a d’elle-même son titre et sa description, sans <code>{set title=…}</code> dans le modèle : <code>{page:title}</code> donne « nom du contenu ou de la rubrique — nom du site », et sur l’accueil le titre de l’accueil ; <code>{page:description}</code> donne le résumé ou la présentation de la rubrique ; la nouvelle balise <code>{page:name}</code> donne le nom seul. Ce que donnent <code>{set}</code> ou les champs SEO de l’administration l’emporte.',
            'es' => 'Cada página tiene por sí misma su título y su descripción, sin <code>{set title=…}</code> en la plantilla: <code>{page:title}</code> es «nombre del contenido o de la sección — nombre del sitio», y en la portada el título de la portada; <code>{page:description}</code> es el resumen o la presentación de la sección; la nueva <code>{page:name}</code> es solo el nombre. Lo que indiquen <code>{set}</code> o los campos SEO del panel tiene prioridad.',
        ],
        [
            'zh' => '程序不再加密，全部是明文 PHP：加密的程序在一些虚拟主机上不能运行。PHP 8.2 或更新的版本就可以（原来要 8.3.37）。',
            'en' => 'The program is no longer encrypted, all of it is plain PHP: the encrypted one did not run on some shared hosts. PHP 8.2 or newer is enough (it was 8.3.37).',
            'fr' => 'Le programme n’est plus chiffré, tout est en PHP lisible : la version chiffrée ne fonctionnait pas sur certains hébergements mutualisés. PHP 8.2 ou plus récent suffit (il fallait 8.3.37).',
            'es' => 'El programa ya no está cifrado, todo es PHP legible: la versión cifrada no funcionaba en algunos alojamientos compartidos. Basta con PHP 8.2 o posterior (antes, 8.3.37).',
        ],
        [
            'zh' => '主机的 PHP 版本太旧、少了扩展或文件没有传完整时，后台用文字说明原因，不再是空白的 500 错误；运行时间或内存不够、文件夹不能写入时也一样。主机禁用了一部分 PHP 函数、限制 PHP 只能读网站目录时，后台照常运行。',
            'en' => 'When the PHP of the host is too old, an extension is missing or the upload is not complete, the admin says why instead of a blank error 500; so it does when time or memory runs out, or a folder cannot be written. It also runs where the host has switched off some PHP functions or keeps PHP to the site’s folder.',
            'fr' => 'Quand le PHP de l’hébergement est trop ancien, qu’une extension manque ou que l’envoi des fichiers est incomplet, l’administration en donne la raison au lieu d’une erreur 500 vide ; de même quand le temps ou la mémoire manque, ou qu’un dossier n’est pas accessible en écriture. Elle fonctionne aussi là où l’hébergeur a désactivé certaines fonctions de PHP ou limite PHP au dossier du site.',
            'es' => 'Cuando el PHP del alojamiento es demasiado antiguo, falta una extensión o la subida está incompleta, el panel explica el motivo en vez de mostrar un error 500 vacío; también cuando falta tiempo o memoria, o no se puede escribir en una carpeta. Funciona además donde el alojamiento ha desactivado algunas funciones de PHP o limita PHP a la carpeta del sitio.',
        ],
        [
            'zh' => '伪静态规则重写：Apache（<code>.htaccess</code>）和 IIS（<code>web.config</code>）之外，新增 Nginx 的规则 <code>mili/nginx.conf</code>，粘贴到主机面板的「伪静态」里。三种服务器上都一样：隐藏文件打不开，文件夹里有什么不会列出来，别人放进后台文件夹和网站里的 PHP 不运行。',
            'en' => 'The rewrite rules are new: besides Apache (<code>.htaccess</code>) and IIS (<code>web.config</code>) there are rules for Nginx, <code>mili/nginx.conf</code>, to paste into the control panel of the host. The same on all three servers: hidden files are refused, no folder is listed, and a PHP file someone else puts in the admin’s folder or the site does not run.',
            'fr' => 'Règles de réécriture refaites : en plus d’Apache (<code>.htaccess</code>) et d’IIS (<code>web.config</code>), il y a des règles pour Nginx, <code>mili/nginx.conf</code>, à coller dans le panneau de l’hébergeur. De même sur les trois serveurs : les fichiers cachés sont refusés, aucun dossier n’est listé, et un fichier PHP déposé par autrui dans le dossier de l’administration ou dans le site ne s’exécute pas.',
            'es' => 'Reglas de reescritura rehechas: además de Apache (<code>.htaccess</code>) e IIS (<code>web.config</code>), hay reglas para Nginx, <code>mili/nginx.conf</code>, para pegar en el panel del alojamiento. Igual en los tres servidores: los archivos ocultos se rechazan, no se muestra el contenido de ninguna carpeta, y un archivo PHP que otra persona ponga en la carpeta del panel o en el sitio no se ejecuta.',
        ],
        [
            'zh' => '还原备份时，伪造的备份不能再把脚本带进网站的网页。',
            'en' => 'A forged backup can no longer bring a script into the pages of the site when it is restored.',
            'fr' => 'Une sauvegarde falsifiée ne peut plus introduire de script dans les pages du site lors de sa restauration.',
            'es' => 'Una copia de seguridad falsificada ya no puede introducir un script en las páginas del sitio al restaurarla.',
        ],
        [
            'zh' => '登录和表单留言的次数限制：IPv6 地址按 /64 段算，不停换地址也绕不过去。',
            'en' => 'The limits on sign-ins and form messages count an IPv6 address by its /64: changing addresses does not get around them.',
            'fr' => 'Les limites des connexions et des messages de formulaire comptent une adresse IPv6 par son /64 : changer d’adresse ne permet plus de les contourner.',
            'es' => 'Los límites de inicios de sesión y de mensajes de formulario cuentan una dirección IPv6 por su /64: cambiar de dirección ya no permite evitarlos.',
        ],
        [
            'zh' => '默认密码改为 123456：新网站的账号是 <code>admin</code>，不用再填安装密钥创建账号；在「用户」里新增或重设的账号也用它。用初始密码登录会提示马上改掉，也可以稍后再说，下次登录时再提醒。登录页会写明用户名和默认密码，密码改掉以后不再显示。',
            'en' => 'The default password is now 123456: a new site has the account <code>admin</code>, and no account has to be created with the install key; accounts added or reset under Users start with it too. Signing in with it asks you to change it at once; that can wait until the next sign-in. The sign-in page tells the user name and the default password until it is changed.',
            'fr' => 'Le mot de passe par défaut est désormais 123456 : un nouveau site a le compte <code>admin</code>, sans compte à créer avec la clé d’installation ; les comptes ajoutés ou réinitialisés dans Utilisateurs commencent aussi avec lui. À la connexion, il est demandé de le changer tout de suite ; cela peut attendre la connexion suivante. La page de connexion indique le nom d’utilisateur et le mot de passe par défaut tant qu’il n’a pas été changé.',
            'es' => 'La contraseña predeterminada es ahora 123456: un sitio nuevo tiene la cuenta <code>admin</code>, sin crear una con la clave de instalación; las cuentas añadidas o restablecidas en Usuarios también empiezan con ella. Al entrar se pide cambiarla enseguida; puede esperar hasta el siguiente inicio de sesión. La página de acceso indica el nombre de usuario y la contraseña predeterminada hasta que se cambie.',
        ],
        [
            'zh' => '新增「安全向导」：第一次登录时打开，改密码和用户名、修改后台目录的名字、给数据库换成随机的名字，并检查数据库能不能被下载。以后在「配置 › 安全配置」里再打开。',
            'en' => 'New: the security wizard. It opens at the first sign-in to change the password and user name, rename the admin folder, give the database a random name, and check whether the database can be downloaded. Open it again under Configuration › Security.',
            'fr' => 'Nouveau : l’assistant de sécurité. Il s’ouvre à la première connexion pour changer le mot de passe et le nom d’utilisateur, renommer le dossier de l’administration, donner un nom aléatoire à la base de données et vérifier si elle peut être téléchargée. Il se rouvre dans Configuration › Sécurité.',
            'es' => 'Nuevo: el asistente de seguridad. Se abre en el primer inicio de sesión para cambiar la contraseña y el nombre de usuario, renombrar la carpeta del panel, dar un nombre aleatorio a la base de datos y comprobar si se puede descargar. Se vuelve a abrir en Configuración › Seguridad.',
        ],
        [
            'zh' => '网站前面有 CDN 或反向代理时，后台也能登录和保存。CDN 每次换一个 IP、每次登录后又要重新登录的，页面上会写明在 <code>mili/config.php</code> 里加哪一行。',
            'en' => 'Behind a CDN or a reverse proxy, signing in and saving work too. Where the CDN comes from another IP each time and every sign-in ends at once, the page says which line to add to <code>mili/config.php</code>.',
            'fr' => 'Derrière un CDN ou un proxy inverse, la connexion et l’enregistrement fonctionnent aussi. Si le CDN change d’IP à chaque fois et que chaque connexion prend fin aussitôt, la page indique la ligne à ajouter dans <code>mili/config.php</code>.',
            'es' => 'Detrás de una CDN o un proxy inverso también se puede entrar y guardar. Si la CDN llega cada vez desde otra IP y cada sesión termina enseguida, la página indica qué línea añadir en <code>mili/config.php</code>.',
        ],
        [
            'zh' => 'MILICMS 调试器 v1.6.3：自带 PHP 8.3.38 和这一版的程序。',
            'en' => 'MILICMS debugger v1.6.3: it comes with PHP 8.3.38 and the program of this version.',
            'fr' => 'Débogueur MILICMS v1.6.3 : il inclut PHP 8.3.38 et le programme de cette version.',
            'es' => 'Depurador MILICMS v1.6.3: incluye PHP 8.3.38 y el programa de esta versión.',
        ],
    ]],
    ['version' => '3.2', 'date' => '2026-12-06', 'items' => [
        [
            'zh' => '本机运行时，网站在 http://localhost:8009/ 打开，后台在 http://127.0.0.1:8009/admin/，开错了会自动跳过去。两个地址分开，网站里的脚本（统计代码、模板自带的脚本）就碰不到后台。',
            'en' => 'On this computer the site opens at http://localhost:8009/ and the admin at http://127.0.0.1:8009/admin/; the wrong one sends you on to the right one. With two addresses, the scripts of the site (statistics, a theme’s own) cannot reach the admin.',
            'fr' => 'Sur cet ordinateur, le site s’ouvre à l’adresse http://localhost:8009/ et l’administration à http://127.0.0.1:8009/admin/ ; la mauvaise adresse renvoie vers la bonne. Avec deux adresses, les scripts du site (statistiques, ceux d’un modèle) ne peuvent pas atteindre l’administration.',
            'es' => 'En este ordenador, el sitio se abre en http://localhost:8009/ y el panel en http://127.0.0.1:8009/admin/; la dirección equivocada lleva a la correcta. Con dos direcciones, los scripts del sitio (estadísticas, los de una plantilla) no pueden llegar al panel.',
        ],
        [
            'zh' => '模板标签写在 HTML 属性里时，按那个属性转义：链接和图片地址只收 http、https、mailto 和 tel；<code>onclick</code> 这类属性按脚本转义；没加引号的属性值不会多出一个属性。',
            'en' => 'A tag inside an HTML attribute is escaped for that attribute: links and image addresses take only http, https, mailto and tel; <code>onclick</code> and the like are escaped as script; a value without quotes cannot add an attribute.',
            'fr' => 'Une balise placée dans un attribut HTML est échappée pour cet attribut : les liens et les adresses d’images n’acceptent que http, https, mailto et tel ; <code>onclick</code> et les attributs semblables sont échappés comme du script ; une valeur sans guillemets ne peut pas ajouter d’attribut.',
            'es' => 'Una etiqueta dentro de un atributo HTML se escapa para ese atributo: los enlaces y las direcciones de imágenes solo aceptan http, https, mailto y tel; <code>onclick</code> y similares se escapan como script; un valor sin comillas no puede añadir un atributo.',
        ],
        [
            'zh' => '完整备份不再带账号和日志，还原时账号保持不变。数据库的自动备份里有全部账号，只有管理员能下载；自动备份保留最近 30 份，另外最近 30 天每天最后的一份也留着。',
            'en' => 'The full backup no longer holds the accounts and the log; a restore keeps the accounts as they are. The automatic copies of the database hold every account, so only administrators download them; the newest 30 are kept, and the last of each of the past 30 days.',
            'fr' => 'La sauvegarde complète ne contient plus les comptes ni le journal ; une restauration garde les comptes tels qu’ils sont. Les copies automatiques de la base de données contiennent tous les comptes : seuls les administrateurs les téléchargent ; les 30 plus récentes sont gardées, ainsi que la dernière de chacun des 30 derniers jours.',
            'es' => 'La copia de seguridad completa ya no incluye las cuentas ni el registro; al restaurar, las cuentas quedan como están. Las copias automáticas de la base de datos contienen todas las cuentas, así que solo los administradores las descargan; se guardan las 30 más recientes y la última de cada uno de los últimos 30 días.',
        ],
        [
            'zh' => '表单留言和访客统计只收本站网页发来的：网页要在「站点信息」的正式网址上，或者是本机预览，所以正式网址要填对。留言里少见的换行符当作换行，留言来自的页面只记本站的。',
            'en' => 'Form messages and visitor statistics are taken only from pages of the site: at the Site URL of Site info, or a preview on this computer, so that address must be right. Unusual line breaks in a message count as line breaks, and only a page of the site is kept as the page a message came from.',
            'fr' => 'Les messages des formulaires et les statistiques de visites ne sont acceptés que depuis les pages du site : à l’adresse du site (Site URL dans Site info), ou un aperçu sur cet ordinateur ; cette adresse doit donc être juste. Les sauts de ligne inhabituels d’un message comptent comme des sauts de ligne, et seule une page du site est gardée comme page d’origine d’un message.',
            'es' => 'Los mensajes de los formularios y las estadísticas de visitas solo se aceptan desde páginas del sitio: en la dirección del sitio (Site URL en Site info) o en una vista previa en este ordenador, así que esa dirección debe ser correcta. Los saltos de línea poco habituales de un mensaje cuentan como saltos de línea, y solo una página del sitio se guarda como la página de origen de un mensaje.',
        ],
        [
            'zh' => '访客统计：IPv6 地址按 /64 段算一个访客；每次访问的记录保留 30 天（原来是 90 天），每天的总数照旧一直保留。',
            'en' => 'Visitor statistics: an IPv6 address counts by its /64, as one visitor; each visit is kept 30 days (it was 90), and the totals of each day still stay for good.',
            'fr' => 'Statistiques de visites : une adresse IPv6 compte par son /64, comme un seul visiteur ; chaque visite est gardée 30 jours (contre 90 auparavant), et les totaux de chaque jour restent toujours.',
            'es' => 'Estadísticas de visitas: una dirección IPv6 cuenta por su /64, como un solo visitante; cada visita se guarda 30 días (antes eran 90), y los totales de cada día se siguen guardando siempre.',
        ],
        [
            'zh' => '「安全配置」的 IP 名单：在本机运行（调试器或 <code>启动后台.bat</code>）时，127.0.0.1 总能打开后台；在主机上 127.0.0.1 不再自动放行，主机前面的代理不会被当成本机。',
            'en' => 'The IP lists of Security: on this computer (the debugger, or the start script in <code>mili/</code>) 127.0.0.1 always opens the admin; on a host it is no longer let through, so a proxy in front of the host is not taken for this computer.',
            'fr' => 'Les listes d’IP de Security : sur cet ordinateur (le débogueur, ou le script de démarrage de <code>mili/</code>), 127.0.0.1 ouvre toujours l’administration ; sur un hébergement, elle n’est plus laissée passer, et un proxy placé devant l’hébergement n’est pas pris pour cet ordinateur.',
            'es' => 'Las listas de IP de Security: en este ordenador (el depurador, o el script de inicio de <code>mili/</code>), 127.0.0.1 siempre abre el panel; en un alojamiento ya no se deja pasar, y un proxy delante del alojamiento no se toma por este ordenador.',
        ],
        [
            'zh' => '角色只有「栏目」、没有「单页」权限的账号，不能再在栏目列表里新建、修改或导入单页。',
            'en' => 'An account whose role has Sections but not Pages can no longer add, change or import single pages on the list of sections.',
            'fr' => 'Un compte dont le rôle a Sections mais pas Pages ne peut plus ajouter, modifier ni importer de pages uniques dans la liste des rubriques.',
            'es' => 'Una cuenta cuyo rol tiene Sections pero no Pages ya no puede añadir, cambiar ni importar páginas únicas en la lista de secciones.',
        ],
        [
            'zh' => '「网址检查」只连接公网地址和这台服务器自己：请求里的主机名和正式网址都不能把它引去连服务器所在的内网。',
            'en' => 'The URL check connects only to public addresses and to the server itself: neither a host name in a request nor the Site URL can send it into the network around the server.',
            'fr' => 'La vérification des adresses (URL check) ne se connecte qu’à des adresses publiques et au serveur lui-même : ni un nom d’hôte dans une requête ni l’adresse du site ne peuvent l’envoyer dans le réseau autour du serveur.',
            'es' => 'La comprobación de direcciones (URL check) solo se conecta a direcciones públicas y al propio servidor: ni un nombre de host en una petición ni la dirección del sitio pueden enviarla a la red que rodea al servidor.',
        ],
        [
            'zh' => '更多加固：连点两次「随机改名」不再多出一个空数据库；不存在的用户名登录，等的时间和真实账号一样；还原不会删掉正要还原的那份还原前备份；备份里像素太多的图片不能还原；生成清单写完整才替换旧的；<code>mili/config.php</code> 写错时访客看不到服务器路径；IIS 主机的 <code>mili/</code> 和 <code>template/</code> 里加了禁止访问的 <code>web.config</code>。',
            'en' => 'More hardening: two clicks on “Give it a random name” no longer leave an empty database; signing in with a user name that does not exist takes as long as with a real one; a restore never deletes the saved copy it restores from; a picture of too many pixels in a backup is refused; the list of a build’s files replaces the old one only when written whole; a broken <code>mili/config.php</code> shows visitors no path of the server; on IIS hosts, <code>mili/</code> and <code>template/</code> have a <code>web.config</code> that refuses every request.',
            'fr' => 'Plus de protections : deux clics sur le bouton du nom aléatoire ne laissent plus de base de données vide ; une connexion avec un nom d’utilisateur qui n’existe pas prend autant de temps qu’avec un vrai ; une restauration ne supprime jamais la copie dont elle part ; une image de trop de pixels dans une sauvegarde est refusée ; la liste des fichiers d’une génération ne remplace l’ancienne qu’une fois écrite en entier ; un <code>mili/config.php</code> mal écrit ne montre aux visiteurs aucun chemin du serveur ; sur les hébergements IIS, <code>mili/</code> et <code>template/</code> ont un <code>web.config</code> qui refuse toute requête.',
            'es' => 'Más protecciones: dos clics en el botón del nombre aleatorio ya no dejan una base de datos vacía; entrar con un nombre de usuario que no existe tarda lo mismo que con uno real; una restauración nunca borra la copia desde la que restaura; una imagen con demasiados píxeles en una copia se rechaza; la lista de archivos de una generación solo sustituye a la anterior cuando está escrita entera; un <code>mili/config.php</code> mal escrito no muestra a los visitantes ninguna ruta del servidor; en los alojamientos IIS, <code>mili/</code> y <code>template/</code> tienen un <code>web.config</code> que rechaza toda petición.',
        ],
        [
            'zh' => 'MILICMS 调试器 v1.6.2：网站预览改在 localhost 打开。',
            'en' => 'MILICMS debugger v1.6.2: the site preview opens at localhost.',
            'fr' => 'Débogueur MILICMS v1.6.2 : l’aperçu du site s’ouvre à localhost.',
            'es' => 'Depurador MILICMS v1.6.2: la vista previa del sitio se abre en localhost.',
        ],
    ]],
    ['version' => '3.1', 'date' => '2026-12-06', 'items' => [
        [
            'zh' => '后台左上角「网站后台」后面显示软件版本，点一下弹出更新日志。网站的「更新日志」页用同一份日志（<code>{milicms:changelog}</code>），程序每次更新，它也跟着更新。',
            'en' => 'The admin shows the version of the software after “Website admin” at the top left; a click opens the changelog. The Changelog page of the site prints the same log (<code>{milicms:changelog}</code>), so it changes with every update of the program.',
            'fr' => 'L’administration affiche la version du logiciel après « Administration du site », en haut à gauche ; un clic ouvre les nouveautés. La page Nouveautés du site affiche le même journal (<code>{milicms:changelog}</code>), qui suit chaque mise à jour du programme.',
            'es' => 'El panel muestra la versión del software junto a «Panel del sitio», arriba a la izquierda; un clic abre las novedades. La página Novedades del sitio muestra el mismo registro (<code>{milicms:changelog}</code>), que cambia con cada actualización del programa.',
        ],
        [
            'zh' => '完整备份把网站模板也打包进去：一个备份文件就能在另一个 MILICMS 上还原整个网站，内容、图片和模板都在。',
            'en' => 'The full backup holds the site’s theme too: one backup file restores the whole site on another MILICMS, with its content, pictures and theme.',
            'fr' => 'La sauvegarde complète contient aussi le thème du site : un seul fichier restaure tout le site sur un autre MILICMS, avec son contenu, ses images et son thème.',
            'es' => 'La copia de seguridad completa incluye también la plantilla del sitio: un solo archivo restaura todo el sitio en otro MILICMS, con su contenido, sus imágenes y su plantilla.',
        ],
        [
            'zh' => '网址改为 www.mili.cc。',
            'en' => 'The address is now www.mili.cc.',
            'fr' => 'L’adresse est désormais www.mili.cc.',
            'es' => 'La dirección es ahora www.mili.cc.',
        ],
        [
            'zh' => '模板 mili 的首页：大标题换成网站名称「米莉软件」，下面的开源软件轮流展示，每个都像 MILICMS 一样配一幅动画画面；点软件名就换过去，鼠标停在上面或按暂停键就不再轮换。',
            'en' => 'The home page of the theme mili: the big title is the site’s name, and below it the open-source software takes turns, each with an animated screen of its own, as MILICMS had; a click on a name shows that one, and the pointer on it or the pause button stops the turns.',
            'fr' => 'La page d’accueil du modèle mili : le grand titre est le nom du site, et en dessous les logiciels open source passent tour à tour, chacun avec son propre écran animé, comme MILICMS ; un clic sur un nom affiche celui-ci, et le pointeur posé dessus ou le bouton pause arrête le défilement.',
            'es' => 'La página de inicio de la plantilla mili: el título grande es el nombre del sitio y, debajo, el software de código abierto se muestra por turnos, cada uno con su propia pantalla animada, como MILICMS; un clic en un nombre muestra ese, y el puntero encima o el botón de pausa detienen el pase.',
        ],
        [
            'zh' => '「免费下载」后面加了 GitHub 和 CNB 按钮。地址在「内容 › 标签」里填：链接标签 <code>github.软件的网址名</code> 和 <code>cnb.软件的网址名</code>，例如 <code>github.milicms</code>；没填地址的按钮不显示。',
            'en' => 'GitHub and CNB buttons after “Free download”. Their addresses are link labels in Content › Labels: <code>github.&lt;URL name&gt;</code> and <code>cnb.&lt;URL name&gt;</code> of the software, for example <code>github.milicms</code>; a button without an address is left out.',
            'fr' => 'Des boutons GitHub et CNB après « Téléchargement gratuit ». Leurs adresses sont des libellés de type lien dans Content › Labels : <code>github.&lt;URL name&gt;</code> et <code>cnb.&lt;URL name&gt;</code> du logiciel, par exemple <code>github.milicms</code> ; un bouton sans adresse n’apparaît pas.',
            'es' => 'Botones GitHub y CNB después de «Descarga gratuita». Sus direcciones son etiquetas de tipo enlace en Content › Labels: <code>github.&lt;URL name&gt;</code> y <code>cnb.&lt;URL name&gt;</code> del software, por ejemplo <code>github.milicms</code>; un botón sin dirección no aparece.',
        ],
        [
            'zh' => '「免费下载」按钮换成渐变金色。',
            'en' => 'The “Free download” buttons are now gold, in a gradient.',
            'fr' => 'Les boutons « Téléchargement gratuit » sont désormais dorés, en dégradé.',
            'es' => 'Los botones «Descarga gratuita» son ahora dorados, en degradado.',
        ],
        [
            'zh' => '程序文件夹 <code>okmi</code> 改名为 <code>mili</code>；后台搬进最外层自己的文件夹 <code>admin</code>，默认地址是 http://127.0.0.1:8009/admin/。把 <code>admin</code> 改成别人猜不到的名字，后台地址跟着变。',
            'en' => 'The program’s folder <code>okmi</code> is now <code>mili</code>, and the admin has a folder of its own beside it, <code>admin</code>: by default at http://127.0.0.1:8009/admin/. Rename the folder to something nobody guesses and the admin’s address follows.',
            'fr' => 'Le dossier du programme <code>okmi</code> s’appelle désormais <code>mili</code>, et l’administration a son propre dossier à côté, <code>admin</code> : par défaut à l’adresse http://127.0.0.1:8009/admin/. Donnez au dossier un nom que personne ne devine, et l’adresse de l’administration suit.',
            'es' => 'La carpeta del programa <code>okmi</code> se llama ahora <code>mili</code>, y el panel tiene su propia carpeta al lado, <code>admin</code>: por defecto en http://127.0.0.1:8009/admin/. Ponle a la carpeta un nombre que nadie adivine y la dirección del panel cambia con él.',
        ],
        [
            'zh' => '数据库还叫默认的 <code>site.sqlite</code> 时，仪表盘提示「随机改名」：点一下换成随机的名字，写在 <code>mili/config.php</code> 里，别人猜不到数据库的网址。',
            'en' => 'While the database keeps its default name <code>site.sqlite</code>, the dashboard offers to give it a random name: one click, the name goes into <code>mili/config.php</code>, and nobody can guess the address of the database.',
            'fr' => 'Tant que la base de données garde son nom par défaut <code>site.sqlite</code>, le tableau de bord propose de lui donner un nom aléatoire : un clic, le nom est écrit dans <code>mili/config.php</code>, et personne ne peut deviner l’adresse de la base.',
            'es' => 'Mientras la base de datos conserva su nombre por defecto <code>site.sqlite</code>, el panel ofrece darle un nombre aleatorio: un clic, el nombre queda en <code>mili/config.php</code> y nadie puede adivinar la dirección de la base de datos.',
        ],
        [
            'zh' => '后台的说明文字精简了：每个页面只留下要用的那几句。',
            'en' => 'Shorter explanations in the admin: each page keeps only the lines you need.',
            'fr' => 'Des explications plus courtes dans l’administration : chaque page ne garde que les lignes utiles.',
            'es' => 'Explicaciones más cortas en el panel: cada página conserva solo las líneas necesarias.',
        ],
    ]],
    ['version' => '3.0', 'date' => '2026-12-06', 'items' => [
        [
            'zh' => '定位企业展示型网站：让 AI 帮忙做企业网站。',
            'en' => 'Made for company showcase websites: let AI help build your company website.',
            'fr' => 'Pensé pour les sites vitrines d’entreprise : laissez l’IA vous aider à créer le site de votre entreprise.',
            'es' => 'Pensado para webs corporativas: deja que la IA te ayude a crear la web de tu empresa.',
        ],
        [
            'zh' => '搜索引擎优化：栏目和每条内容可以单独设 SEO 标题、关键词和描述，每种语言一份；没填关键词的页面用上级栏目的，再没有就用「站点信息」里的。',
            'en' => 'Search engine optimization: each section and each entry can have an SEO title, keywords and description of its own, in each language; a page without keywords takes those of the section above it, else those of Site info.',
            'fr' => 'Référencement : chaque rubrique et chaque contenu peuvent avoir leurs propres titre, mots-clés et description SEO, dans chaque langue ; une page sans mots-clés prend ceux de la rubrique au-dessus, sinon ceux des informations du site.',
            'es' => 'Posicionamiento en buscadores: cada sección y cada contenido pueden tener su propio título, palabras clave y descripción SEO, en cada idioma; una página sin palabras clave toma las de la sección superior y, si no, las de la información del sitio.',
        ],
        [
            'zh' => '分享图片（og:image）：网页分享到社交网站时，卡片上是内容的第一张图片或栏目的封面，都没有时用「站点信息」里的分享图片，再没有就用模板 mili 自带的一张。',
            'en' => 'Share image (og:image): when a page is shared on a social site, the card shows the first photo of the entry or the cover of the section, else the share image of Site info, else the card that comes with the theme mili.',
            'fr' => 'Image de partage (og:image) : quand une page est partagée sur un réseau social, la carte montre la première photo du contenu ou la couverture de la rubrique, sinon l’image de partage des informations du site, et à défaut celle fournie avec le modèle mili.',
            'es' => 'Imagen para compartir (og:image): al compartir una página en una red social, la tarjeta muestra la primera foto del contenido o la portada de la sección y, si no hay, la imagen para compartir de la información del sitio y, si tampoco, la que trae la plantilla mili.',
        ],
        [
            'zh' => '结构化数据：首页告诉搜索引擎公司和网站是谁；其他页面写明这一页是什么、属于哪家公司、哪天发布和修改，并给出面包屑（<code>{page:schema}</code>）。',
            'en' => 'Structured data: the home page tells search engines who the company and the website are; the other pages say what the page is, which company it belongs to and the days it was published and changed, and give their breadcrumb (<code>{page:schema}</code>).',
            'fr' => 'Données structurées : la page d’accueil dit aux moteurs de recherche qui sont l’entreprise et le site ; les autres pages disent ce qu’est la page, à quelle entreprise elle appartient, quand elle a été publiée et modifiée, et donnent leur fil d’Ariane (<code>{page:schema}</code>).',
            'es' => 'Datos estructurados: la página de inicio dice a los buscadores quiénes son la empresa y el sitio; las demás páginas dicen qué es la página, a qué empresa pertenece y cuándo se publicó y se modificó, y dan su ruta de navegación (<code>{page:schema}</code>).',
        ],
        [
            'zh' => '百度主动推送：在「配置 › 基础配置」填上百度给的接口调用地址，第一次发布的网页自动推送给百度。',
            'en' => 'Baidu active push: with the API address Baidu gives in Settings › General, the pages published for the first time are sent to Baidu.',
            'fr' => 'Envoi actif à Baidu : avec l’adresse d’API que donne Baidu, dans Settings › General, les pages publiées pour la première fois sont envoyées à Baidu.',
            'es' => 'Envío activo a Baidu: con la dirección de la API que da Baidu, en Settings › General, las páginas publicadas por primera vez se envían a Baidu.',
        ],
        [
            'zh' => 'Google、必应和百度的网站验证：在「站点信息 › 搜索引擎验证」粘贴它们给的 &lt;meta&gt; 标记。sitemap.xml 给每一页写上修改日期（lastmod），搜索引擎据此知道哪些页面改过。',
            'en' => 'Site verification for Google, Bing and Baidu: paste the &lt;meta&gt; tag they give into Site info › Search engine verification. sitemap.xml gives each page the day it changed (lastmod), so search engines know which pages changed.',
            'fr' => 'Validation du site pour Google, Bing et Baidu : collez la balise &lt;meta&gt; qu’ils donnent dans Site info › Search engine verification. sitemap.xml donne à chaque page le jour de sa dernière modification (lastmod) ; les moteurs de recherche savent ainsi quelles pages ont changé.',
            'es' => 'Verificación del sitio para Google, Bing y Baidu: pega la etiqueta &lt;meta&gt; que dan en Site info › Search engine verification. sitemap.xml da a cada página el día de su último cambio (lastmod), así los buscadores saben qué páginas han cambiado.',
        ],
        [
            'zh' => '模板 mili：首页的标题（H1）包含副标题，搜索引擎看到的不只是网站名称。',
            'en' => 'Theme mili: the heading (H1) of the home page includes the tagline, so search engines see more than the name.',
            'fr' => 'Modèle mili : le titre (H1) de la page d’accueil comprend le slogan ; les moteurs de recherche voient plus que le nom.',
            'es' => 'Plantilla mili: el título (H1) de la página de inicio incluye el lema, así los buscadores ven algo más que el nombre.',
        ],
        [
            'zh' => '新标签 <code>{page:keywords}</code> 和 <code>{page:image}</code>；「生成模板」做出的模板也带上关键词、分享图片和结构化数据。开发手册新增「搜索引擎优化」和「生成式引擎优化 · GEO」：怎样让 Google 的 AI 摘要、Gemini、ChatGPT 这些 AI 搜索引用自己的网站。',
            'en' => 'New tags <code>{page:keywords}</code> and <code>{page:image}</code>; themes made with Make theme get keywords, a share image and structured data too. The developer manual has new parts on search engine optimization and on GEO: how to get the site quoted by AI search such as Google’s AI Overviews, Gemini and ChatGPT.',
            'fr' => 'Nouvelles balises <code>{page:keywords}</code> et <code>{page:image}</code> ; les modèles faits avec 生成模板 (Make theme) reçoivent aussi les mots-clés, l’image de partage et les données structurées. Le manuel du développeur a de nouvelles parties sur le référencement et sur le GEO : comment faire citer son site par les recherches à base d’IA comme les AI Overviews de Google, Gemini et ChatGPT.',
            'es' => 'Nuevas etiquetas <code>{page:keywords}</code> y <code>{page:image}</code>; las plantillas hechas con 生成模板 (Make theme) también llevan palabras clave, imagen para compartir y datos estructurados. El manual del desarrollador tiene partes nuevas sobre el posicionamiento en buscadores y sobre GEO: cómo lograr que las búsquedas con IA, como los AI Overviews de Google, Gemini y ChatGPT, citen tu sitio.',
        ],
        [
            'zh' => '整个文件夹放进网站根目录时，后台地址也是 <code>/mili/</code>；密码一律用 bcrypt 保存，本机的数据传到主机上也能登录。',
            'en' => 'With the whole folder in the web root, the admin is at <code>/mili/</code> as well; passwords are always kept as bcrypt, so the data of your computer signs in on any host.',
            'fr' => 'Avec tout le dossier à la racine du site, l’administration est aussi à <code>/mili/</code> ; les mots de passe sont toujours enregistrés en bcrypt, si bien que les données de votre ordinateur permettent de se connecter sur n’importe quel hébergement.',
            'es' => 'Con toda la carpeta en la raíz del sitio, la administración también está en <code>/mili/</code>; las contraseñas se guardan siempre con bcrypt, así que los datos de tu ordenador permiten iniciar sesión en cualquier alojamiento.',
        ],
        [
            'zh' => '主机在 PHP 前面结束 HTTPS 时，后台的表单也能正常提交。',
            'en' => 'The forms of the admin work on hosts that end HTTPS before PHP.',
            'fr' => 'Les formulaires de l’administration fonctionnent sur les hébergements qui terminent le HTTPS avant PHP.',
            'es' => 'Los formularios de la administración funcionan en alojamientos que terminan el HTTPS antes de PHP.',
        ],
        [
            'zh' => '「内容 › 标签」新增「链接」类型，软件的下载按钮可以用标签管理。',
            'en' => 'Content › Labels has a new type, Link: the download buttons of the software can be managed as labels.',
            'fr' => 'Content › Labels a un nouveau type, Link : les boutons de téléchargement des logiciels peuvent se gérer comme des libellés.',
            'es' => 'Content › Labels tiene un tipo nuevo, Link: los botones de descarga del software se pueden gestionar como etiquetas.',
        ],
        [
            'zh' => 'MILICMS 调试器 v1.6.1。',
            'en' => 'MILICMS debugger v1.6.1.',
            'fr' => 'Débogueur MILICMS v1.6.1.',
            'es' => 'Depurador MILICMS v1.6.1.',
        ],
    ]],
    ['version' => '2.9', 'date' => '2026-12-03', 'items' => [
        [
            'zh' => '模板和系统分开：系统不再依赖哪一套模板。',
            'en' => 'The system and the themes are apart: the system no longer depends on any one theme.',
            'fr' => 'Le système et les modèles sont séparés : le système ne dépend plus d’aucun modèle.',
            'es' => 'El sistema y las plantillas van por separado: el sistema ya no depende de ninguna plantilla.',
        ],
        [
            'zh' => '新的默认模板 mili，就是这个网站：白底墨线，像米莉的画，配上调试器的藏青色和焦糖色；中文、English、Français、Español 四种语言。',
            'en' => 'A new default theme, mili, which is this website: ink lines on white, as Mili is drawn, with the navy of the debugger and a caramel brown, in four languages (Chinese, English, French and Spanish).',
            'fr' => 'Un nouveau modèle par défaut, mili, qui est ce site : des traits d’encre sur fond blanc, comme le dessin de Mili, avec le bleu marine du débogueur et un brun caramel, en quatre langues (中文, English, Français, Español).',
            'es' => 'Una nueva plantilla por defecto, mili, que es esta web: trazos de tinta sobre fondo blanco, como el dibujo de Mili, con el azul marino del depurador y un marrón caramelo, en cuatro idiomas (中文, English, Français, Español).',
        ],
        [
            'zh' => '动画：首页米莉身后，一个网站自己搭起来；栏目的页头上，米莉敲键盘、想问题、开心地跳、看着你、庆祝新版本。',
            'en' => 'Animation: behind Mili on the home page a website builds itself; on the heads of the sections Mili types, thinks, hops for joy, watches you and celebrates a new version.',
            'fr' => 'Animations : derrière Mili, sur la page d’accueil, un site se construit tout seul ; en tête des rubriques, Mili tape au clavier, réfléchit, saute de joie, vous regarde et fête la nouvelle version.',
            'es' => 'Animaciones: detrás de Mili, en la página de inicio, una web se construye sola; en la cabecera de las secciones, Mili teclea, piensa, salta de alegría, te mira y celebra la nueva versión.',
        ],
        [
            'zh' => '运行环境：PHP 8.3.37 或更新。开发手册的「安装和第一次使用」写清了虚拟主机要满足的条件：PHP 的版本和扩展、PHP 的设置、服务器和域名。',
            'en' => 'Requirements: PHP 8.3.37 or newer. Installing and first steps in the developer manual now says what shared hosting needs: the PHP version and extensions, the PHP settings, the server and the domains.',
            'fr' => 'Configuration requise : PHP 8.3.37 ou plus récent. Le chapitre Installing and first steps du manuel du développeur détaille ce qu’il faut à un hébergement mutualisé : la version et les extensions de PHP, ses réglages, le serveur et les domaines.',
            'es' => 'Requisitos: PHP 8.3.37 o posterior. El capítulo Installing and first steps del manual del desarrollador detalla lo que necesita un alojamiento compartido: la versión y las extensiones de PHP, su configuración, el servidor y los dominios.',
        ],
        [
            'zh' => '后台新增「米白」配色。',
            'en' => 'The admin has a new colour scheme, Cream.',
            'fr' => 'L’administration a un nouveau jeu de couleurs, Crème.',
            'es' => 'El panel tiene un nuevo esquema de colores, Crema.',
        ],
        [
            'zh' => '访客统计不用再填地址：每个页面默认报告给网站自己的 /visit.php，「配置 › 统计」里可以关掉。',
            'en' => 'Visitor statistics need no address: each page reports to the site’s own /visit.php, and Settings › Statistics can turn them off.',
            'fr' => 'Les statistiques de visites n’ont plus besoin d’adresse : chaque page se signale au /visit.php du site lui-même ; on peut les désactiver dans Settings › Statistics.',
            'es' => 'Las estadísticas de visitas ya no necesitan dirección: cada página avisa al /visit.php del propio sitio; se pueden desactivar en Settings › Statistics.',
        ],
        [
            'zh' => '网站上放了完整的开发手册。',
            'en' => 'The complete developer manual is on the website.',
            'fr' => 'Le manuel complet du développeur est sur le site.',
            'es' => 'El manual completo del desarrollador está en la web.',
        ],
        [
            'zh' => '为新手：开发手册从「安装和第一次使用」讲起，首页有「三步上手」。',
            'en' => 'For beginners: the manual starts with Installing and first steps, and the home page shows how to begin in three steps.',
            'fr' => 'Pour les débutants : le manuel commence par l’installation et les premiers pas, et la page d’accueil montre comment démarrer en trois étapes.',
            'es' => 'Para principiantes: el manual empieza por la instalación y los primeros pasos, y la página de inicio muestra cómo empezar en tres pasos.',
        ],
    ]],
    ['version' => '2.8', 'date' => '2026-12-03', 'items' => [
        [
            'zh' => '本机的网站和后台用同一个端口，后台地址是 <code>/mili/</code>。',
            'en' => 'On your own computer the site and the admin use one port; the admin is at <code>/mili/</code>.',
            'fr' => 'Sur votre ordinateur, le site et l’administration utilisent un seul port ; l’administration est à <code>/mili/</code>.',
            'es' => 'En tu ordenador, la web y el panel usan un solo puerto; el panel está en <code>/mili/</code>.',
        ],
        [
            'zh' => '密码策略可以在「配置 › 安全配置」里自定义，最少 8 位。',
            'en' => 'The password policy can be set in Settings › Security, at least 8 characters.',
            'fr' => 'La politique des mots de passe se règle dans Settings › Security, 8 caractères au moins.',
            'es' => 'La política de contraseñas se ajusta en Settings › Security, con 8 caracteres como mínimo.',
        ],
        [
            'zh' => '标签更简单：值是空的元素自动不输出；列表用 <code>sep=</code> 写分隔；<code>{page:position}</code> 是整条面包屑。',
            'en' => 'Simpler tags: an element whose value is empty is left out by itself; lists take <code>sep=</code>; <code>{page:position}</code> is a whole breadcrumb.',
            'fr' => 'Des balises plus simples : un élément dont la valeur est vide disparaît tout seul ; les listes acceptent <code>sep=</code> ; <code>{page:position}</code> donne tout le fil d’Ariane.',
            'es' => 'Etiquetas más sencillas: un elemento con el valor vacío desaparece solo; las listas aceptan <code>sep=</code>; <code>{page:position}</code> es toda la ruta de navegación.',
        ],
        [
            'zh' => '栏目的导入导出只用 CSV。',
            'en' => 'Sections are imported and exported as CSV only.',
            'fr' => 'Les rubriques s’importent et s’exportent seulement en CSV.',
            'es' => 'Las secciones se importan y exportan solo en CSV.',
        ],
        [
            'zh' => 'MILICMS 调试器 v1.6.0。',
            'en' => 'MILICMS debugger v1.6.0.',
            'fr' => 'Débogueur MILICMS v1.6.0.',
            'es' => 'Depurador MILICMS v1.6.0.',
        ],
    ]],
    ['version' => '2.7', 'date' => '2026-12-03', 'items' => [
        [
            'zh' => '全部栏目在一页里管理，一级栏目可以收拢。',
            'en' => 'All sections are managed on one page, and top sections can be folded.',
            'fr' => 'Toutes les rubriques se gèrent sur une seule page, et celles du premier niveau se replient.',
            'es' => 'Todas las secciones se gestionan en una sola página, y las de primer nivel se pueden plegar.',
        ],
        [
            'zh' => '第四轮安全加固；模板写错的地方在读模板时就指出。',
            'en' => 'A fourth round of security hardening; mistakes in a template are named as soon as it is read.',
            'fr' => 'Une quatrième série de renforcements de sécurité ; les erreurs d’un modèle sont signalées dès sa lecture.',
            'es' => 'Una cuarta ronda de refuerzo de seguridad; los errores de una plantilla se señalan en cuanto se lee.',
        ],
        [
            'zh' => 'MILICMS 调试器 v1.5.1。',
            'en' => 'MILICMS debugger v1.5.1.',
            'fr' => 'Débogueur MILICMS v1.5.1.',
            'es' => 'Depurador MILICMS v1.5.1.',
        ],
    ]],
    ['version' => '2.6', 'date' => '2026-12-03', 'items' => [
        [
            'zh' => '打赏二维码和米莉的动画放进后台和调试器（调试器 v1.5.0）。',
            'en' => 'The tip QR code and Mili’s animation in the admin and the debugger (debugger v1.5.0).',
            'fr' => 'Le QR code des dons et l’animation de Mili dans l’administration et le débogueur (débogueur v1.5.0).',
            'es' => 'El código QR de donaciones y la animación de Mili en el panel y el depurador (depurador v1.5.0).',
        ],
    ]],
    ['version' => '2.5', 'date' => '2026-12-03', 'items' => [
        [
            'zh' => '系统定名 MILICMS，网址 www.mili.cc；调试器改名 MILICMS调试器.exe（v1.4.0）。',
            'en' => 'The system is named MILICMS, at www.mili.cc; the debugger takes the name MILICMS too (v1.4.0).',
            'fr' => 'Le système s’appelle MILICMS, à l’adresse www.mili.cc ; le débogueur devient MILICMS调试器.exe (v1.4.0).',
            'es' => 'El sistema se llama MILICMS, en www.mili.cc; el depurador pasa a ser MILICMS调试器.exe (v1.4.0).',
        ],
    ]],
    ['version' => '2.4', 'date' => '2026-12-03', 'items' => [
        [
            'zh' => '网站设置的标签用短名字，例如 <code>{site:phone}</code>、<code>{site:wechat}</code>。',
            'en' => 'Short tags for the site settings, such as <code>{site:phone}</code> and <code>{site:wechat}</code>.',
            'fr' => 'Des balises courtes pour les réglages du site, comme <code>{site:phone}</code> et <code>{site:wechat}</code>.',
            'es' => 'Etiquetas cortas para los ajustes del sitio, como <code>{site:phone}</code> y <code>{site:wechat}</code>.',
        ],
    ]],
    ['version' => '2.3', 'date' => '', 'items' => [
        [
            'zh' => '栏目可以导出成 CSV 表格，用 Excel 改好再导入。',
            'en' => 'Sections can be exported as a CSV table, edited in Excel and imported again.',
            'fr' => 'Les rubriques s’exportent en tableau CSV, à modifier dans Excel puis à réimporter.',
            'es' => 'Las secciones se exportan como tabla CSV, para editarlas en Excel y volver a importarlas.',
        ],
    ]],
    ['version' => '2.2', 'date' => '2026-12-02', 'items' => [
        [
            'zh' => '生成模板：把现成的静态网页成批做成模板，同时写出栏目的导入文件。',
            'en' => 'Make theme: finished static pages become a theme in one go, with an import file for the sections.',
            'fr' => 'Créer un modèle : des pages statiques existantes deviennent un modèle d’un coup, avec un fichier d’import pour les rubriques.',
            'es' => 'Crear plantilla: páginas estáticas ya hechas se convierten de una vez en una plantilla, con un archivo de importación para las secciones.',
        ],
        [
            'zh' => '每次生成全站时备份数据库。',
            'en' => 'The database is backed up at every build of the whole site.',
            'fr' => 'La base de données est sauvegardée à chaque génération du site.',
            'es' => 'La base de datos se respalda cada vez que se genera el sitio entero.',
        ],
    ]],
    ['version' => '2.1', 'date' => '2026-12-02', 'items' => [
        [
            'zh' => '访客统计：仪表盘看今日、昨日、本月和全部访客，模板里用 <code>{visit:code}</code>。',
            'en' => 'Visitor statistics: today, yesterday, this month and all visitors on the dashboard; <code>{visit:code}</code> in the templates.',
            'fr' => 'Statistiques des visiteurs : aujourd’hui, hier, ce mois-ci et au total sur le tableau de bord ; <code>{visit:code}</code> dans les modèles.',
            'es' => 'Estadísticas de visitas: hoy, ayer, este mes y en total en el panel de control; <code>{visit:code}</code> en las plantillas.',
        ],
        [
            'zh' => '调试器换成标签生成器的样子：点一下标签就复制。',
            'en' => 'The debugger looks like a tag generator: click a tag to copy it.',
            'fr' => 'Le débogueur ressemble à un générateur de balises : un clic sur une balise la copie.',
            'es' => 'El depurador parece un generador de etiquetas: un clic en una etiqueta la copia.',
        ],
    ]],
    ['version' => '2.0', 'date' => '2026-12-02', 'items' => [
        [
            'zh' => '角色：按菜单授权。',
            'en' => 'Roles, granted by menu.',
            'fr' => 'Des rôles, accordés par menu.',
            'es' => 'Roles, concedidos por menú.',
        ],
        [
            'zh' => '站内搜索和分页条。',
            'en' => 'Site search and page bars.',
            'fr' => 'La recherche sur le site et les barres de pages.',
            'es' => 'Búsqueda en el sitio y barras de páginas.',
        ],
    ]],
    ['version' => '1.9', 'date' => '2026-12-02', 'items' => [
        [
            'zh' => '在后台选模板；模板可以自带初始内容，一键导入。',
            'en' => 'Choose the theme in the admin; a theme can bring starter content, imported in one click.',
            'fr' => 'Le modèle se choisit dans l’administration ; un modèle peut apporter un contenu de départ, importé en un clic.',
            'es' => 'La plantilla se elige en el panel; una plantilla puede traer contenido inicial, importado con un clic.',
        ],
        [
            'zh' => '给 AI 的手册：交给 AI，它就能写一套模板。',
            'en' => 'A manual for AI: hand it to an AI and it can write a theme.',
            'fr' => 'Un manuel pour l’IA : donnez-le à une IA, elle peut écrire un modèle.',
            'es' => 'Un manual para la IA: dáselo a una IA y podrá escribir una plantilla.',
        ],
    ]],
    ['version' => '1.8', 'date' => '2026-12-02', 'items' => [
        [
            'zh' => '标签都可以删除。',
            'en' => 'Every label can be deleted.',
            'fr' => 'Toutes les étiquettes peuvent être supprimées.',
            'es' => 'Todas las etiquetas se pueden borrar.',
        ],
        [
            'zh' => '文件变动检查：网站的文件被改动时发邮件提醒。',
            'en' => 'File change check: an email when files of the site are changed.',
            'fr' => 'Contrôle des fichiers : un e-mail quand des fichiers du site sont modifiés.',
            'es' => 'Control de archivos: un correo cuando se modifican archivos del sitio.',
        ],
    ]],
    ['version' => '1.7', 'date' => '2026-12-01', 'items' => [
        [
            'zh' => '网站设置、栏目和单页代替大部分自定义标签，界面文字归模板。',
            'en' => 'Site settings, sections and single pages take the place of most custom labels; the interface words belong to the theme.',
            'fr' => 'Les réglages du site, les rubriques et les pages uniques remplacent la plupart des étiquettes ; les textes de l’interface appartiennent au modèle.',
            'es' => 'Los ajustes del sitio, las secciones y las páginas únicas sustituyen a la mayoría de las etiquetas; los textos de la interfaz pertenecen a la plantilla.',
        ],
    ]],
    ['version' => '1.6', 'date' => '2026-12-01', 'items' => [
        [
            'zh' => 'cms 标签：一层花括号，例如 <code>{site:siteName}</code>、<code>{list}…{/list}</code>。',
            'en' => 'cms tags with single braces, such as <code>{site:siteName}</code> and <code>{list}…{/list}</code>.',
            'fr' => 'Des balises cms à accolades simples, comme <code>{site:siteName}</code> et <code>{list}…{/list}</code>.',
            'es' => 'Etiquetas cms con llaves simples, como <code>{site:siteName}</code> y <code>{list}…{/list}</code>.',
        ],
    ]],
    ['version' => '1.5', 'date' => '', 'items' => [
        [
            'zh' => '做成通用 CMS：内容模型、栏目、单页和自定义标签都在后台定义，模板可以给别的网站用；保存后自动生成全站。',
            'en' => 'A general CMS: content models, sections, single pages and custom labels are defined in the admin, themes can serve other sites, and every save builds the whole site.',
            'fr' => 'Un CMS généraliste : types de contenu, rubriques, pages uniques et étiquettes se définissent dans l’administration, les modèles servent à d’autres sites, et chaque enregistrement génère tout le site.',
            'es' => 'Un CMS general: tipos de contenido, secciones, páginas únicas y etiquetas se definen en el panel, las plantillas sirven para otros sitios y cada guardado genera todo el sitio.',
        ],
    ]],
];
