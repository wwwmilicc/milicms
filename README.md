# MILICMS（米莉CMS）

**AI 写好网页，拖进来，就变成有后台的企业网站。**

让 AI 写一套静态网页很容易，难的是以后：加一个产品、改一个电话，都要再改 HTML。MILICMS 把做好的网页自动变成模板，栏目、产品、新闻和图片一起放进后台。以后在后台改内容，点一下重新生成，访客看到的始终是纯静态网页。

https://github.com/user-attachments/assets/5bc24201-1d87-45d6-b48c-ab41a6f07874

<sub>66 秒演示。播放不了时，可以[下载视频](https://github.com/wwwmilicc/milicms/raw/main/docs/video/milicms-demo.mp4)（MP4，7 MB）。</sub>

![左边是 AI 写的静态网页，右边是转换后由 MILICMS 生成的网站](docs/images/before-after.webp)

<sub>示例「山野茶舍」是虚构的，16 个网页由 AI 写成，在 [docs/example/tea-shop](docs/example/tea-shop)，你可以自己转换一遍。</sub>

[**下载最新版**](https://github.com/wwwmilicc/milicms/releases/latest) · [从网页到网站](docs/html-to-site.md) · [部署到主机](docs/deploy.md) · [标签手册](http://www.mili.cc/manual/) · [官网](http://www.mili.cc) · QQ 技术交流群：**1138026580**

## 三步做出一个网站

1. **让 AI 写网页。** 首页、栏目页、详情页，普通的 HTML 就行。[提示词在这里](docs/html-to-site.md#1-让-ai-写网页)。
2. **拖进来。** 在 Windows 上打开 `MILICMS调试器.exe`，选「生成模板」，把网页文件夹拖进窗口，再点「装进网站」。
3. **导入，生成。** 在后台导入初始内容，使用这套模板，点「生成全站」。

![MILICMS 调试器的「生成模板」：拖进 16 个网页，认出 6 个栏目、11 条内容](docs/images/debugger-convert.webp)

转换时，它会认出导航、栏目、列表、详情页、参数表和网站信息，换成简短的标签。原来一张张写死的产品卡片：

```html
<li class="card"><a href="product-1.html"><img src="img/tea-1.webp" alt="明前龙井"><h3>明前龙井</h3>…</a></li>
<li class="card"><a href="product-2.html"><img src="img/tea-2.webp" alt="高山云雾"><h3>高山云雾</h3>…</a></li>
…
```

变成一段循环，内容从后台来：

```twig
{list products num=6}<li class="card"><a href="[link]"><img src="[cover]" alt="[title]"><h3>[title]</h3><p>[summary]</p></a></li>
{/list}
```

转完会自动试生成一遍，和原网页逐页比较，写出一份报告。仓库里几套示例的结果：

| 示例 | 网页 | 认出的栏目 | 和原网页的平均相似度 |
|---|---|---|---|
| [山野茶舍](docs/example/tea-shop)（中文） | 16 | 6 | 100% |
| [户外用品店](cms/mili/test/fixture/maker/bootstrap-en)（英文，Bootstrap 写法） | 17 | 7 | 98% |
| [照明公司](cms/mili/test/fixture/maker/cn-corp)（中文企业站） | 8 | 17 | 96% |

相似度由程序计算，文字和结构各占一半。这些示例的结构都比较规整，复杂的网页会低一些，转完请看一遍报告。

## 还有什么

- **纯静态**：访客打开的只有 HTML、样式和图片，不运行 PHP，也不读数据库。
- **不用装数据库**：内容存在一个 SQLite 文件里，支持 PHP 8.2 以上的虚拟主机就能放。Apache、LiteSpeed、IIS、Nginx 和 Kangle 的规则都写好了。
- **写错会告诉你**：标签写错、链接断了，生成会停下并写明哪里不对，线上的网站保持原样。
- **内容管理**：多语言、自定义模型、定时发布、修改历史、回收站、留言表单、访客统计、SEO 和站点地图。
- **安全**：两步验证、IP 名单、文件变动检查、后台地址和数据库改名。

## 后台和调试器

下面是「山野茶舍」转换以后的后台，点图片看大图。

| | |
|---|---|
| [![编辑产品](docs/images/admin-edit.webp)](docs/images/admin-edit.webp)<br>**编辑产品**：文字、图片、参数和发布状态 | [![产品列表](docs/images/admin-products.webp)](docs/images/admin-products.webp)<br>**产品列表**：发布、置顶、推荐，点开关就行 |
| [![栏目](docs/images/admin-columns.webp)](docs/images/admin-columns.webp)<br>**栏目**：导航和栏目直接在表格里改 | [![模板](docs/images/admin-themes.webp)](docs/images/admin-themes.webp)<br>**模板**：转换好的模板，点一下就换上 |
| [![安全配置](docs/images/admin-security.webp)](docs/images/admin-security.webp)<br>**安全配置**：登录保护、自动退出和密码规则 | [![调试器的模板标签](docs/images/debugger-tags.webp)](docs/images/debugger-tags.webp)<br>**调试器**：点一下就复制标签，边写模板边查 |

## 适合谁

适合企业官网、产品展示、作品集和新闻不太频繁的小网站。

**不适合**会员系统、商城、论坛这类要实时互动的网站。它也没有插件市场：需要大量现成插件时，WordPress 更合适。

## 试一试

**Windows**：下载 [最新版](https://github.com/wwwmilicc/milicms/releases/latest) 的 `milicms.zip`，解压后双击 `MILICMS调试器.exe`。它自带 PHP，不用另外安装。

**其他系统**：装好 PHP 8.2 以上，然后：

```sh
git clone https://github.com/wwwmilicc/milicms.git
cd milicms/cms
mkdir -p html
php -S 127.0.0.1:8009 -t html mili/router.php
```

打开 <http://127.0.0.1:8009/admin/>，账号 `admin`，密码 `123456`。**登录后请马上按「安全向导」改掉密码。**

命令行也能转换网页：

```sh
php mili/debugger.php make ../docs/example/tea-shop
```

## 环境要求

- PHP 8.2 或更新，扩展 pdo_sqlite、mbstring、gd（支持 WebP）、fileinfo、zip、openssl
- SQLite 3.7.17 或更新

## 参与

**QQ 技术交流群：1138026580**，安装、写模板、转换网页的问题都可以在群里交流。

遇到问题或有想法，请提 [Issue](https://github.com/wwwmilicc/milicms/issues)。转换效果不好的网页特别欢迎：附上网页和 `转换报告.txt`，能帮它认得更准。

改代码以后运行测试（用临时目录，不动网站数据）：

```sh
cd cms
php mili/test/run.php
```

| 目录 | 内容 |
|---|---|
| `cms/` | 网站程序，部署时上传里面的全部内容 |
| `cms/mili/app/maker/` | 网页转模板 |
| `cms/template/` | 模板 |
| `docs/` | 文档和示例 |

## 需要帮忙做网站？

可以找作者，按需求报价：

- **做企业网站**：给资料，交付一个有后台的网站
- **网页转后台**：已经有 AI 写好的网页，帮你转换、上线，教会你用
- **长期维护**：更新、备份和改内容

邮箱：<cxyx@qq.com>，或者用微信扫码加好友，请注明 MILICMS：

<img src="docs/images/wechat.png" width="180" alt="作者的微信二维码">

程序本身的问题请提 [Issue](https://github.com/wwwmilicc/milicms/issues) 或到 QQ 群 1138026580 里问，这样别人也能看到答案。

## 米莉和打赏

米莉是作者的小狗。MILICMS 为纪念它而做，开源给每一个想要自己网站的人。

程序免费，打赏全凭心意。如果它帮到了你，欢迎用微信扫码，支持作者照顾小狗和家人。点一个 Star 也是很大的鼓励，谢谢你！

<img src="docs/images/tip.png" width="200" alt="微信支付打赏码">

## 许可证

[Apache License 2.0](LICENSE)。附带的第三方组件各有自己的许可证，见 [NOTICE.txt](cms/NOTICE.txt)。
