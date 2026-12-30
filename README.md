# MILICMS（米莉CMS）

专门针对 AI 优化的开源网站管理系统：PHP + SQLite，在后台修改内容，一键生成纯静态网站。普通的虚拟主机就能部署。

官网：<http://www.mili.cc>

## 环境要求

- PHP 8.2 或更新，扩展 pdo_sqlite、mbstring、gd（支持 WebP）、fileinfo、zip、openssl
- SQLite 3.7.17 或更新

## 安装

1. 把 `cms/` 里的全部内容上传到网站根目录。Nginx 主机另外把 `cms/mili/nginx.conf` 的规则粘贴到主机面板；Apache、LiteSpeed 和 IIS 的规则已经带好。
2. 打开 `/admin/`。第一次打开时自动建好数据库，并生成 `mili/config.php`（里面有这个网站自己的密钥，不要公开）。
3. 用账号 `admin`、密码 `123456` 登录，**马上按「安全向导」改掉密码**。
4. 在「网站 › 站点 › 模板」点「导入初始内容」，再点「生成全站」。

在 Windows 电脑上试用：装好 PHP 8.3（解压到 `C:\php83`，或者 `winget install PHP.PHP.NTS.8.3`），双击 `cms/mili/启动后台.bat`。

## 目录

| 目录 | 内容 |
|---|---|
| `cms/admin/` | 后台入口和后台用的样式、脚本 |
| `cms/mili/` | 程序；`mili/data/` 是运行数据（数据库、备份、日志），不进仓库 |
| `cms/template/` | 网站模板 |
| `cms/upload/media/` | 上传的图片，不进仓库 |
| `cms/html/` | 生成的网页，不进仓库 |
| `dev/exe/` | Windows 调试器的 Rust 源码 |
| `dev/doc/开发手册.md` | 模板开发手册 |

## 开发

```
cd cms
php mili/test/run.php        # 测试，用临时目录，不动网站数据
php mili/build.php           # 重新生成 html/
```

生成 Windows 调试器（需要 Rust、Visual Studio 的 C++ 生成工具和 PHP 8.3），在仓库根目录运行：

```
powershell -NoProfile -ExecutionPolicy Bypass -File dev\exe\build.ps1
```

## 许可证

Apache License 2.0，见 [LICENSE](LICENSE)。附带的第三方组件各有自己的许可证，见 [cms/NOTICE.txt](cms/NOTICE.txt)。
