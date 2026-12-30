-- The test content: the real content of 2026-11-30 plus the cases of the phase-2 parity fixture, at schema 2.
-- Made once by the phase-2 import; mili/test/run.php loads it into a new database, and db_open() migrates it.
CREATE TABLE languages (
  id INTEGER PRIMARY KEY,
  code TEXT NOT NULL UNIQUE,           -- en, zh, fr; also the URL folder of every language but the default one
  name TEXT NOT NULL,                  -- in the language itself, for the language menu: English, 中文, Français
  short TEXT NOT NULL,                 -- on the header button: EN, 中文, FR
  hreflang TEXT NOT NULL,              -- en, zh-Hans, fr
  html_lang TEXT NOT NULL,             -- en, zh-CN, fr
  og_locale TEXT NOT NULL,             -- en_US, zh_CN, fr_FR
  sort INTEGER NOT NULL DEFAULT 0,
  enabled INTEGER NOT NULL DEFAULT 0 CHECK (enabled IN (0, 1)),
  is_default INTEGER NOT NULL DEFAULT 0 CHECK (is_default IN (0, 1))  -- at the site root, without a URL folder
);
CREATE TABLE settings (
  key TEXT PRIMARY KEY,
  value TEXT NOT NULL
);
CREATE TABLE ui_strings (
  key TEXT NOT NULL,
  lang TEXT NOT NULL REFERENCES languages (code) ON UPDATE CASCADE ON DELETE CASCADE,
  value TEXT NOT NULL,
  PRIMARY KEY (key, lang)
);
CREATE TABLE media (
  id INTEGER PRIMARY KEY,
  file TEXT NOT NULL UNIQUE,
  width INTEGER,
  height INTEGER,
  size INTEGER NOT NULL,
  sha256 TEXT NOT NULL,
  created_at TEXT NOT NULL
);
CREATE TABLE categories (
  id INTEGER PRIMARY KEY,
  parent_id INTEGER REFERENCES categories (id) ON DELETE RESTRICT,
  slug TEXT NOT NULL UNIQUE,
  sort INTEGER NOT NULL DEFAULT 0,
  cover_media_id INTEGER REFERENCES media (id) ON DELETE SET NULL
);
CREATE INDEX categories_parent ON categories (parent_id);
CREATE TABLE category_i18n (
  category_id INTEGER NOT NULL REFERENCES categories (id) ON DELETE CASCADE,
  lang TEXT NOT NULL REFERENCES languages (code) ON UPDATE CASCADE ON DELETE CASCADE,
  name TEXT NOT NULL DEFAULT '',
  intro TEXT NOT NULL DEFAULT '',      -- categories only
  PRIMARY KEY (category_id, lang)
);
CREATE TABLE products (
  id INTEGER PRIMARY KEY,
  category_id INTEGER NOT NULL REFERENCES categories (id) ON DELETE RESTRICT,  -- its subcategory
  slug TEXT NOT NULL UNIQUE,
  sort INTEGER NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'published')),
  updated_at TEXT NOT NULL
);
CREATE INDEX products_category ON products (category_id);
CREATE TABLE product_i18n (
  product_id INTEGER NOT NULL REFERENCES products (id) ON DELETE CASCADE,
  lang TEXT NOT NULL REFERENCES languages (code) ON UPDATE CASCADE ON DELETE CASCADE,
  name TEXT NOT NULL DEFAULT '',
  intro TEXT NOT NULL DEFAULT '',      -- '' shows the category's intro
  details TEXT NOT NULL DEFAULT '',    -- filtered HTML, one <p> per paragraph
  PRIMARY KEY (product_id, lang)
);
CREATE TABLE spec_fields (
  id INTEGER PRIMARY KEY,
  key TEXT NOT NULL UNIQUE,
  sort INTEGER NOT NULL DEFAULT 0
);
CREATE TABLE spec_field_i18n (
  field_id INTEGER NOT NULL REFERENCES spec_fields (id) ON DELETE CASCADE,
  lang TEXT NOT NULL REFERENCES languages (code) ON UPDATE CASCADE ON DELETE CASCADE,
  name TEXT NOT NULL,
  PRIMARY KEY (field_id, lang)
);
CREATE TABLE product_specs (
  product_id INTEGER NOT NULL REFERENCES products (id) ON DELETE CASCADE,
  field_id INTEGER NOT NULL REFERENCES spec_fields (id) ON DELETE CASCADE,
  lang TEXT NOT NULL DEFAULT '',
  value TEXT NOT NULL,
  PRIMARY KEY (product_id, field_id, lang)
);
CREATE TABLE product_media (
  product_id INTEGER NOT NULL REFERENCES products (id) ON DELETE CASCADE,
  media_id INTEGER NOT NULL REFERENCES media (id) ON DELETE RESTRICT,
  sort INTEGER NOT NULL,
  PRIMARY KEY (product_id, media_id)
);
CREATE TABLE users (
  id INTEGER PRIMARY KEY,
  username TEXT NOT NULL UNIQUE,
  password_hash TEXT NOT NULL,
  created_at TEXT NOT NULL,
  last_login_at TEXT
);
CREATE TABLE logs (
  id INTEGER PRIMARY KEY,
  type TEXT NOT NULL,                  -- login_ok, login_failed, login_blocked, logout, setup, password, change, build, backup
  username TEXT NOT NULL DEFAULT '',
  message TEXT NOT NULL DEFAULT '',
  ip TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL
);
CREATE INDEX logs_type_time ON logs (type, created_at);
CREATE TABLE state (
  key TEXT PRIMARY KEY,
  value TEXT NOT NULL
);
INSERT INTO "languages" VALUES (1, 'en', 'English', 'EN', 'en', 'en', 'en_US', 0, 1, 1);
INSERT INTO "languages" VALUES (2, 'zh', '中文', '中文', 'zh-Hans', 'zh-CN', 'zh_CN', 1, 1, 0);
INSERT INTO "languages" VALUES (3, 'fr', 'Français', 'FR', 'fr', 'fr', 'fr_FR', 2, 1, 0);
INSERT INTO "settings" VALUES ('siteUrl', 'https://www.example.com');
INSERT INTO "settings" VALUES ('email', 'sales@example.com');
INSERT INTO "settings" VALUES ('whatsapp', '+86 138 0013 8000');
INSERT INTO "settings" VALUES ('formsubmitId', 'sales@example.com');
INSERT INTO "settings" VALUES ('social.facebook', '');
INSERT INTO "settings" VALUES ('social.linkedin', '');
INSERT INTO "settings" VALUES ('social.x', '');
INSERT INTO "settings" VALUES ('social.instagram', '');
INSERT INTO "settings" VALUES ('social.youtube', '');
INSERT INTO "settings" VALUES ('social.tiktok', '');
INSERT INTO "ui_strings" VALUES ('meta.home.title', 'en', 'MAISOM — OEM/ODM Household Goods, Small Appliances & Gifts');
INSERT INTO "ui_strings" VALUES ('meta.home.description', 'en', 'Shenzhen Maisom Technology designs, develops, produces and exports daily household goods, small home appliances and fine gifts. OEM & ODM for brands, retailers and distributors.');
INSERT INTO "ui_strings" VALUES ('meta.products.description', 'en', 'MAISOM product categories: smart appliances, home decor, accessories and simulation food. OEM & ODM welcome.');
INSERT INTO "ui_strings" VALUES ('nav.products', 'en', 'Products');
INSERT INTO "ui_strings" VALUES ('nav.about', 'en', 'About Us');
INSERT INTO "ui_strings" VALUES ('nav.service', 'en', 'Our Service');
INSERT INTO "ui_strings" VALUES ('nav.work', 'en', 'Work With Us');
INSERT INTO "ui_strings" VALUES ('nav.contact', 'en', 'Contact');
INSERT INTO "ui_strings" VALUES ('nav.inquiry', 'en', 'Send an inquiry');
INSERT INTO "ui_strings" VALUES ('nav.seeAll', 'en', 'See all categories');
INSERT INTO "ui_strings" VALUES ('nav.menu', 'en', 'Menu');
INSERT INTO "ui_strings" VALUES ('nav.showCategories', 'en', 'Show product categories');
INSERT INTO "ui_strings" VALUES ('nav.skip', 'en', 'Skip to content');
INSERT INTO "ui_strings" VALUES ('nav.language', 'en', 'Language');
INSERT INTO "ui_strings" VALUES ('hero.eyebrow', 'en', 'OEM / ODM Manufacturing Partner');
INSERT INTO "ui_strings" VALUES ('hero.titleBefore', 'en', 'Build your ');
INSERT INTO "ui_strings" VALUES ('hero.titleEm', 'en', 'ideal');
INSERT INTO "ui_strings" VALUES ('hero.titleAfter', 'en', ' home.');
INSERT INTO "ui_strings" VALUES ('hero.lead', 'en', 'Shenzhen Maisom Technology Co., Ltd. specializes in daily household goods, small home appliances and fine gifts. Products are exported to Europe, North America, Southeast Asia and other regions. OEM & ODM are warmly welcomed.');
INSERT INTO "ui_strings" VALUES ('hero.ctaProducts', 'en', 'Explore products');
INSERT INTO "ui_strings" VALUES ('hero.ctaInquiry', 'en', 'Send an inquiry');
INSERT INTO "ui_strings" VALUES ('common.explore', 'en', 'Explore');
INSERT INTO "ui_strings" VALUES ('common.viewAll', 'en', 'View all');
INSERT INTO "ui_strings" VALUES ('common.soon', 'en', 'Images coming soon');
INSERT INTO "ui_strings" VALUES ('cats.title', 'en', 'Product Categories');
INSERT INTO "ui_strings" VALUES ('cats.sub', 'en', 'Explore our main product lines.');
INSERT INTO "ui_strings" VALUES ('about.title', 'en', 'Company Profile');
INSERT INTO "ui_strings" VALUES ('about.sub', 'en', 'Creating unforgettable customer experiences');
INSERT INTO "ui_strings" VALUES ('about.p1', 'en', 'Shenzhen Maisom Technology Co., Ltd. is a modern enterprise focusing on the design, development, production and export of daily household goods, exquisite gifts and small home appliances.');
INSERT INTO "ui_strings" VALUES ('about.p2', 'en', 'We integrate product innovation, quality control and global market service, providing practical, beautiful and cost-effective solutions for brands, retailers and distributors. Our product portfolio covers household essentials, lifestyle accessories, small home appliances, exquisite gift sets and promotional items, widely serving markets in Europe, North America, Southeast Asia and beyond.');
INSERT INTO "ui_strings" VALUES ('about.p3', 'en', 'We support OEM & ODM services, and can customize products according to customers’ design concepts, specifications and branding requirements.');
INSERT INTO "ui_strings" VALUES ('about.p4', 'en', 'Adhering to the philosophy of “quality first, customer orientation, continuous innovation,” Maisom is committed to becoming a reliable global partner in the household goods and gift industry.');
INSERT INTO "ui_strings" VALUES ('about.fact1Label', 'en', 'Partnership');
INSERT INTO "ui_strings" VALUES ('about.fact1', 'en', 'OEM & ODM welcome');
INSERT INTO "ui_strings" VALUES ('about.fact2Label', 'en', 'Main markets');
INSERT INTO "ui_strings" VALUES ('about.fact2', 'en', 'Europe · North America · Southeast Asia');
INSERT INTO "ui_strings" VALUES ('about.fact3Label', 'en', 'Product lines');
INSERT INTO "ui_strings" VALUES ('about.fact3', 'en', 'Household goods · Small appliances · Gifts');
INSERT INTO "ui_strings" VALUES ('service.title', 'en', 'Our Service');
INSERT INTO "ui_strings" VALUES ('service.sub', 'en', 'What you can expect from us');
INSERT INTO "ui_strings" VALUES ('service.range.title', 'en', 'Wide Product Range');
INSERT INTO "ui_strings" VALUES ('service.range.desc', 'en', 'A curated selection of smart appliances, ceramic home goods and stylish gifts for diverse living and gifting needs.');
INSERT INTO "ui_strings" VALUES ('service.materials.title', 'en', 'High Quality Materials');
INSERT INTO "ui_strings" VALUES ('service.materials.desc', 'en', 'Crafted with premium, durable materials for long-lasting beauty and everyday comfort.');
INSERT INTO "ui_strings" VALUES ('service.support.title', 'en', 'Quality Support');
INSERT INTO "ui_strings" VALUES ('service.support.desc', 'en', 'Receive fast, friendly support whenever you need assistance.');
INSERT INTO "ui_strings" VALUES ('service.payments.title', 'en', 'Secure Payments');
INSERT INTO "ui_strings" VALUES ('service.payments.desc', 'en', 'Trusted, secure payment terms for every order.');
INSERT INTO "ui_strings" VALUES ('work.eyebrow', 'en', 'Work with us');
INSERT INTO "ui_strings" VALUES ('work.title', 'en', 'Bring us your next product idea.');
INSERT INTO "ui_strings" VALUES ('work.sub', 'en', 'Tell us what you want to develop, customize, or source.');
INSERT INTO "ui_strings" VALUES ('work.direct', 'en', 'Prefer to reach us directly?');
INSERT INTO "ui_strings" VALUES ('contact.email', 'en', 'Email');
INSERT INTO "ui_strings" VALUES ('contact.whatsapp', 'en', 'WhatsApp');
INSERT INTO "ui_strings" VALUES ('form.name', 'en', 'Name');
INSERT INTO "ui_strings" VALUES ('form.email', 'en', 'Email');
INSERT INTO "ui_strings" VALUES ('form.company', 'en', 'Company');
INSERT INTO "ui_strings" VALUES ('form.country', 'en', 'Country / Region');
INSERT INTO "ui_strings" VALUES ('form.phone', 'en', 'Phone / WhatsApp');
INSERT INTO "ui_strings" VALUES ('form.product', 'en', 'Product interest');
INSERT INTO "ui_strings" VALUES ('form.productPlaceholder', 'en', 'Select a product');
INSERT INTO "ui_strings" VALUES ('form.productOther', 'en', 'Other / New product idea');
INSERT INTO "ui_strings" VALUES ('form.message', 'en', 'Message');
INSERT INTO "ui_strings" VALUES ('form.required', 'en', 'Required');
INSERT INTO "ui_strings" VALUES ('form.privacy', 'en', 'We only use your details to reply to your inquiry.');
INSERT INTO "ui_strings" VALUES ('form.submit', 'en', 'Send inquiry');
INSERT INTO "ui_strings" VALUES ('form.sending', 'en', 'Sending…');
INSERT INTO "ui_strings" VALUES ('form.success', 'en', 'Thank you. Your inquiry has been sent, and we will reply by email.');
INSERT INTO "ui_strings" VALUES ('form.error', 'en', 'Sorry, your inquiry could not be sent. Please try again, or email us directly:');
INSERT INTO "ui_strings" VALUES ('oem.eyebrow', 'en', 'OEM / ODM');
INSERT INTO "ui_strings" VALUES ('oem.title', 'en', 'Planning a new product?');
INSERT INTO "ui_strings" VALUES ('oem.cta', 'en', 'Send an inquiry');
INSERT INTO "ui_strings" VALUES ('footer.tagline', 'en', 'OEM/ODM in daily household goods, small home appliances and fine gifts for global brands, importers and distributors.');
INSERT INTO "ui_strings" VALUES ('footer.company', 'en', 'Shenzhen Maisom Technology Co., Ltd.');
INSERT INTO "ui_strings" VALUES ('footer.address', 'en', 'Room 906, 9F, Fangda Building, No. 011, South Tech 12th Road, High-tech Zone, Yuehai Street, Nanshan District, Shenzhen, China');
INSERT INTO "ui_strings" VALUES ('footer.productsHeading', 'en', 'Products');
INSERT INTO "ui_strings" VALUES ('footer.companyHeading', 'en', 'Company');
INSERT INTO "ui_strings" VALUES ('footer.rights', 'en', 'All rights reserved.');
INSERT INTO "ui_strings" VALUES ('footer.follow', 'en', 'Follow us');
INSERT INTO "ui_strings" VALUES ('products.title', 'en', 'Products');
INSERT INTO "ui_strings" VALUES ('products.intro', 'en', 'Explore our four product lines. OEM & ODM projects are welcome.');
INSERT INTO "ui_strings" VALUES ('category.home', 'en', 'Home');
INSERT INTO "ui_strings" VALUES ('category.products', 'en', 'Products');
INSERT INTO "ui_strings" VALUES ('category.breadcrumb', 'en', 'Breadcrumb');
INSERT INTO "ui_strings" VALUES ('category.inquire', 'en', 'Inquire about {name}');
INSERT INTO "ui_strings" VALUES ('category.imageAlt', 'en', '{name}, image {n}');
INSERT INTO "ui_strings" VALUES ('product.specs', 'en', 'Specifications');
INSERT INTO "ui_strings" VALUES ('product.tbc', 'en', 'To be confirmed');
INSERT INTO "ui_strings" VALUES ('product.details', 'en', 'Product description');
INSERT INTO "ui_strings" VALUES ('product.detailsSoon', 'en', 'Description coming soon');
INSERT INTO "ui_strings" VALUES ('product.photos', 'en', 'Product photos');
INSERT INTO "ui_strings" VALUES ('product.showImage', 'en', 'Show image {n} of {total}');
INSERT INTO "ui_strings" VALUES ('product.zoom', 'en', 'Enlarge image');
INSERT INTO "ui_strings" VALUES ('product.close', 'en', 'Close');
INSERT INTO "ui_strings" VALUES ('product.prev', 'en', 'Previous image');
INSERT INTO "ui_strings" VALUES ('product.next', 'en', 'Next image');
INSERT INTO "ui_strings" VALUES ('meta.home.title', 'zh', 'MAISOM 美崧科技 — 家居日用品、小家电与礼品 OEM/ODM');
INSERT INTO "ui_strings" VALUES ('meta.home.description', 'zh', '深圳市美崧科技有限公司从事家居日用品、小家电、精美礼品的设计、开发、生产及出口，为品牌商、零售商和经销商提供 OEM、ODM 定制服务。');
INSERT INTO "ui_strings" VALUES ('meta.products.description', 'zh', '美崧产品分类：智能家电、家居装饰、配件与仿真食品，欢迎 OEM、ODM 定制合作。');
INSERT INTO "ui_strings" VALUES ('nav.products', 'zh', '产品中心');
INSERT INTO "ui_strings" VALUES ('nav.about', 'zh', '关于我们');
INSERT INTO "ui_strings" VALUES ('nav.service', 'zh', '服务优势');
INSERT INTO "ui_strings" VALUES ('nav.work', 'zh', '合作洽谈');
INSERT INTO "ui_strings" VALUES ('nav.contact', 'zh', '联系我们');
INSERT INTO "ui_strings" VALUES ('nav.inquiry', 'zh', '发送询盘');
INSERT INTO "ui_strings" VALUES ('nav.seeAll', 'zh', '查看全部分类');
INSERT INTO "ui_strings" VALUES ('nav.menu', 'zh', '菜单');
INSERT INTO "ui_strings" VALUES ('nav.showCategories', 'zh', '展开产品分类');
INSERT INTO "ui_strings" VALUES ('nav.skip', 'zh', '跳到正文');
INSERT INTO "ui_strings" VALUES ('nav.language', 'zh', '语言');
INSERT INTO "ui_strings" VALUES ('hero.eyebrow', 'zh', 'OEM / ODM 制造合作伙伴');
INSERT INTO "ui_strings" VALUES ('hero.titleBefore', 'zh', '打造您的');
INSERT INTO "ui_strings" VALUES ('hero.titleEm', 'zh', '理想');
INSERT INTO "ui_strings" VALUES ('hero.titleAfter', 'zh', '之家');
INSERT INTO "ui_strings" VALUES ('hero.lead', 'zh', '深圳市美崧科技有限公司主营家居日用品、小家电、精美礼品，产品远销欧美、东南亚等地区，欢迎 OEM、ODM 定制合作。');
INSERT INTO "ui_strings" VALUES ('hero.ctaProducts', 'zh', '浏览产品');
INSERT INTO "ui_strings" VALUES ('hero.ctaInquiry', 'zh', '发送询盘');
INSERT INTO "ui_strings" VALUES ('common.explore', 'zh', '查看');
INSERT INTO "ui_strings" VALUES ('common.viewAll', 'zh', '查看全部');
INSERT INTO "ui_strings" VALUES ('common.soon', 'zh', '图片即将更新');
INSERT INTO "ui_strings" VALUES ('cats.title', 'zh', '产品分类');
INSERT INTO "ui_strings" VALUES ('cats.sub', 'zh', '了解我们的主要产品线。');
INSERT INTO "ui_strings" VALUES ('about.title', 'zh', '公司简介');
INSERT INTO "ui_strings" VALUES ('about.sub', 'zh', '创造难忘的客户体验');
INSERT INTO "ui_strings" VALUES ('about.p1', 'zh', '深圳市美崧科技有限公司是一家专注于家居日用品、精美礼品、小家电产品的设计、开发、生产及出口的现代化企业。');
INSERT INTO "ui_strings" VALUES ('about.p2', 'zh', '公司融合产品创新、品质控制与全球市场服务，为品牌商、零售商及经销商提供实用、美观、高性价比的解决方案。产品涵盖家居日用品、生活配饰、小家电、精美礼品套装及促销用品，远销欧洲、北美、东南亚等多个国家和地区。');
INSERT INTO "ui_strings" VALUES ('about.p3', 'zh', '我们支持 OEM、ODM 定制服务，可根据客户的设计理念、规格要求与品牌需求进行产品定制开发。');
INSERT INTO "ui_strings" VALUES ('about.p4', 'zh', '美崧始终秉承“品质为本、客户导向、持续创新”的理念，致力于成为全球家居用品与礼品行业值得信赖的合作伙伴。');
INSERT INTO "ui_strings" VALUES ('about.fact1Label', 'zh', '合作方式');
INSERT INTO "ui_strings" VALUES ('about.fact1', 'zh', '欢迎 OEM、ODM 定制');
INSERT INTO "ui_strings" VALUES ('about.fact2Label', 'zh', '主要市场');
INSERT INTO "ui_strings" VALUES ('about.fact2', 'zh', '欧洲 · 北美 · 东南亚');
INSERT INTO "ui_strings" VALUES ('about.fact3Label', 'zh', '品类');
INSERT INTO "ui_strings" VALUES ('about.fact3', 'zh', '家居日用品 · 小家电 · 礼品');
INSERT INTO "ui_strings" VALUES ('service.title', 'zh', '服务优势');
INSERT INTO "ui_strings" VALUES ('service.sub', 'zh', '我们能为您提供');
INSERT INTO "ui_strings" VALUES ('service.range.title', 'zh', '品类丰富');
INSERT INTO "ui_strings" VALUES ('service.range.desc', 'zh', '汇聚智能小家电、陶瓷家居与精美礼品，满足多样化居家与采购需求。');
INSERT INTO "ui_strings" VALUES ('service.materials.title', 'zh', '优质材质');
INSERT INTO "ui_strings" VALUES ('service.materials.desc', 'zh', '采用优质耐用的材质打造，持久焕美，舒适相伴。');
INSERT INTO "ui_strings" VALUES ('service.support.title', 'zh', '优质保障');
INSERT INTO "ui_strings" VALUES ('service.support.desc', 'zh', '随时都能获得快速、贴心的支持服务。');
INSERT INTO "ui_strings" VALUES ('service.payments.title', 'zh', '安全支付');
INSERT INTO "ui_strings" VALUES ('service.payments.desc', 'zh', '可靠、安全的付款条件，让每笔订单都安心。');
INSERT INTO "ui_strings" VALUES ('work.eyebrow', 'zh', '合作洽谈');
INSERT INTO "ui_strings" VALUES ('work.title', 'zh', '把您的下一个产品创意交给我们。');
INSERT INTO "ui_strings" VALUES ('work.sub', 'zh', '告诉我们您想开发、定制或采购的产品。');
INSERT INTO "ui_strings" VALUES ('work.direct', 'zh', '也可以直接联系我们');
INSERT INTO "ui_strings" VALUES ('contact.email', 'zh', '邮箱');
INSERT INTO "ui_strings" VALUES ('contact.whatsapp', 'zh', 'WhatsApp');
INSERT INTO "ui_strings" VALUES ('form.name', 'zh', '姓名');
INSERT INTO "ui_strings" VALUES ('form.email', 'zh', '邮箱');
INSERT INTO "ui_strings" VALUES ('form.company', 'zh', '公司');
INSERT INTO "ui_strings" VALUES ('form.country', 'zh', '国家 / 地区');
INSERT INTO "ui_strings" VALUES ('form.phone', 'zh', '电话 / WhatsApp');
INSERT INTO "ui_strings" VALUES ('form.product', 'zh', '感兴趣的产品');
INSERT INTO "ui_strings" VALUES ('form.productPlaceholder', 'zh', '请选择产品');
INSERT INTO "ui_strings" VALUES ('form.productOther', 'zh', '其他 / 新产品创意');
INSERT INTO "ui_strings" VALUES ('form.message', 'zh', '留言');
INSERT INTO "ui_strings" VALUES ('form.required', 'zh', '必填');
INSERT INTO "ui_strings" VALUES ('form.privacy', 'zh', '您的信息仅用于回复本次询盘。');
INSERT INTO "ui_strings" VALUES ('form.submit', 'zh', '提交询盘');
INSERT INTO "ui_strings" VALUES ('form.sending', 'zh', '正在发送…');
INSERT INTO "ui_strings" VALUES ('form.success', 'zh', '感谢您的询盘，信息已发送，我们会通过邮件回复您。');
INSERT INTO "ui_strings" VALUES ('form.error', 'zh', '抱歉，询盘未能发送。请稍后重试，或直接发邮件给我们：');
INSERT INTO "ui_strings" VALUES ('oem.eyebrow', 'zh', 'OEM / ODM');
INSERT INTO "ui_strings" VALUES ('oem.title', 'zh', '正在规划新产品？');
INSERT INTO "ui_strings" VALUES ('oem.cta', 'zh', '发送询盘');
INSERT INTO "ui_strings" VALUES ('footer.tagline', 'zh', '为全球品牌商、进口商和经销商提供家居日用品、小家电和精美礼品的 OEM/ODM 服务。');
INSERT INTO "ui_strings" VALUES ('footer.company', 'zh', '深圳市美崧科技有限公司');
INSERT INTO "ui_strings" VALUES ('footer.address', 'zh', '中国深圳市南山区粤海街道高新区科技南十二路 011 号方大大厦 9 楼 906 室');
INSERT INTO "ui_strings" VALUES ('footer.productsHeading', 'zh', '产品');
INSERT INTO "ui_strings" VALUES ('footer.companyHeading', 'zh', '公司');
INSERT INTO "ui_strings" VALUES ('footer.rights', 'zh', '版权所有。');
INSERT INTO "ui_strings" VALUES ('footer.follow', 'zh', '关注我们');
INSERT INTO "ui_strings" VALUES ('products.title', 'zh', '产品中心');
INSERT INTO "ui_strings" VALUES ('products.intro', 'zh', '四大产品线，欢迎 OEM、ODM 定制合作。');
INSERT INTO "ui_strings" VALUES ('category.home', 'zh', '首页');
INSERT INTO "ui_strings" VALUES ('category.products', 'zh', '产品中心');
INSERT INTO "ui_strings" VALUES ('category.breadcrumb', 'zh', '当前位置');
INSERT INTO "ui_strings" VALUES ('category.inquire', 'zh', '咨询{name}');
INSERT INTO "ui_strings" VALUES ('category.imageAlt', 'zh', '{name}图片 {n}');
INSERT INTO "ui_strings" VALUES ('product.specs', 'zh', '规格参数');
INSERT INTO "ui_strings" VALUES ('product.tbc', 'zh', '待确认');
INSERT INTO "ui_strings" VALUES ('product.details', 'zh', '产品说明');
INSERT INTO "ui_strings" VALUES ('product.detailsSoon', 'zh', '产品说明即将更新');
INSERT INTO "ui_strings" VALUES ('product.photos', 'zh', '产品图片');
INSERT INTO "ui_strings" VALUES ('product.showImage', 'zh', '查看第 {n} 张图片，共 {total} 张');
INSERT INTO "ui_strings" VALUES ('product.zoom', 'zh', '放大图片');
INSERT INTO "ui_strings" VALUES ('product.close', 'zh', '关闭');
INSERT INTO "ui_strings" VALUES ('product.prev', 'zh', '上一张');
INSERT INTO "ui_strings" VALUES ('product.next', 'zh', '下一张');
INSERT INTO "ui_strings" VALUES ('meta.home.title', 'fr', 'MAISOM — Articles ménagers, petit électroménager et cadeaux en OEM/ODM');
INSERT INTO "ui_strings" VALUES ('meta.home.description', 'fr', 'Shenzhen Maisom Technology conçoit, développe, fabrique et exporte des articles ménagers du quotidien, du petit électroménager et des cadeaux raffinés. OEM et ODM pour marques, détaillants et distributeurs.');
INSERT INTO "ui_strings" VALUES ('meta.products.description', 'fr', 'Les catégories MAISOM : électroménager intelligent, décoration intérieure, accessoires et aliments factices. Projets OEM et ODM bienvenus.');
INSERT INTO "ui_strings" VALUES ('nav.products', 'fr', 'Produits');
INSERT INTO "ui_strings" VALUES ('nav.about', 'fr', 'À propos');
INSERT INTO "ui_strings" VALUES ('nav.service', 'fr', 'Services');
INSERT INTO "ui_strings" VALUES ('nav.work', 'fr', 'Partenariat');
INSERT INTO "ui_strings" VALUES ('nav.contact', 'fr', 'Contact');
INSERT INTO "ui_strings" VALUES ('nav.inquiry', 'fr', 'Demander un devis');
INSERT INTO "ui_strings" VALUES ('nav.seeAll', 'fr', 'Toutes les catégories');
INSERT INTO "ui_strings" VALUES ('nav.menu', 'fr', 'Menu');
INSERT INTO "ui_strings" VALUES ('nav.showCategories', 'fr', 'Afficher les catégories de produits');
INSERT INTO "ui_strings" VALUES ('nav.skip', 'fr', 'Aller au contenu');
INSERT INTO "ui_strings" VALUES ('nav.language', 'fr', 'Langue');
INSERT INTO "ui_strings" VALUES ('hero.eyebrow', 'fr', 'Partenaire de fabrication OEM / ODM');
INSERT INTO "ui_strings" VALUES ('hero.titleBefore', 'fr', 'Créez votre intérieur ');
INSERT INTO "ui_strings" VALUES ('hero.titleEm', 'fr', 'idéal');
INSERT INTO "ui_strings" VALUES ('hero.titleAfter', 'fr', '.');
INSERT INTO "ui_strings" VALUES ('hero.lead', 'fr', 'Shenzhen Maisom Technology Co., Ltd. est spécialisée dans les articles ménagers du quotidien, le petit électroménager et les cadeaux raffinés. Ses produits sont exportés en Europe, en Amérique du Nord, en Asie du Sud-Est et dans d’autres régions. Les projets OEM et ODM sont les bienvenus.');
INSERT INTO "ui_strings" VALUES ('hero.ctaProducts', 'fr', 'Découvrir les produits');
INSERT INTO "ui_strings" VALUES ('hero.ctaInquiry', 'fr', 'Demander un devis');
INSERT INTO "ui_strings" VALUES ('common.explore', 'fr', 'Découvrir');
INSERT INTO "ui_strings" VALUES ('common.viewAll', 'fr', 'Tout voir');
INSERT INTO "ui_strings" VALUES ('common.soon', 'fr', 'Images bientôt disponibles');
INSERT INTO "ui_strings" VALUES ('cats.title', 'fr', 'Nos catégories');
INSERT INTO "ui_strings" VALUES ('cats.sub', 'fr', 'Découvrez nos principales gammes de produits.');
INSERT INTO "ui_strings" VALUES ('about.title', 'fr', 'Présentation');
INSERT INTO "ui_strings" VALUES ('about.sub', 'fr', 'Créer des expériences client inoubliables');
INSERT INTO "ui_strings" VALUES ('about.p1', 'fr', 'Shenzhen Maisom Technology Co., Ltd. est une entreprise moderne spécialisée dans la conception, le développement, la production et l’exportation d’articles ménagers du quotidien, de cadeaux raffinés et de petit électroménager.');
INSERT INTO "ui_strings" VALUES ('about.p2', 'fr', 'Nous associons innovation produit, contrôle qualité et service aux marchés internationaux pour offrir aux marques, détaillants et distributeurs des solutions pratiques, esthétiques et au juste prix. Notre gamme couvre les articles ménagers essentiels, les accessoires du quotidien, le petit électroménager, les coffrets cadeaux raffinés et les articles promotionnels, et dessert l’Europe, l’Amérique du Nord, l’Asie du Sud-Est et au-delà.');
INSERT INTO "ui_strings" VALUES ('about.p3', 'fr', 'Nous proposons des services OEM et ODM et pouvons personnaliser les produits selon les concepts de design, les spécifications et les exigences de marque de nos clients.');
INSERT INTO "ui_strings" VALUES ('about.p4', 'fr', 'Fidèle à sa philosophie « la qualité avant tout, le client au centre, l’innovation continue », Maisom s’engage à devenir un partenaire international fiable dans le secteur des articles ménagers et des cadeaux.');
INSERT INTO "ui_strings" VALUES ('about.fact1Label', 'fr', 'Partenariat');
INSERT INTO "ui_strings" VALUES ('about.fact1', 'fr', 'OEM et ODM bienvenus');
INSERT INTO "ui_strings" VALUES ('about.fact2Label', 'fr', 'Marchés principaux');
INSERT INTO "ui_strings" VALUES ('about.fact2', 'fr', 'Europe · Amérique du Nord · Asie du Sud-Est');
INSERT INTO "ui_strings" VALUES ('about.fact3Label', 'fr', 'Gammes de produits');
INSERT INTO "ui_strings" VALUES ('about.fact3', 'fr', 'Articles ménagers · Petit électroménager · Cadeaux');
INSERT INTO "ui_strings" VALUES ('service.title', 'fr', 'Nos services');
INSERT INTO "ui_strings" VALUES ('service.sub', 'fr', 'Ce que nous vous apportons');
INSERT INTO "ui_strings" VALUES ('service.range.title', 'fr', 'Large gamme');
INSERT INTO "ui_strings" VALUES ('service.range.desc', 'fr', 'Une sélection soignée d’appareils intelligents, d’articles en céramique pour la maison et de cadeaux élégants, pour la vie quotidienne comme pour offrir.');
INSERT INTO "ui_strings" VALUES ('service.materials.title', 'fr', 'Matériaux de qualité');
INSERT INTO "ui_strings" VALUES ('service.materials.desc', 'fr', 'Des matériaux haut de gamme et durables, pour une beauté qui dure et un confort au quotidien.');
INSERT INTO "ui_strings" VALUES ('service.support.title', 'fr', 'Accompagnement');
INSERT INTO "ui_strings" VALUES ('service.support.desc', 'fr', 'Une assistance rapide et attentive dès que vous en avez besoin.');
INSERT INTO "ui_strings" VALUES ('service.payments.title', 'fr', 'Paiements sécurisés');
INSERT INTO "ui_strings" VALUES ('service.payments.desc', 'fr', 'Des conditions de paiement fiables et sûres pour chaque commande.');
INSERT INTO "ui_strings" VALUES ('work.eyebrow', 'fr', 'Travaillons ensemble');
INSERT INTO "ui_strings" VALUES ('work.title', 'fr', 'Confiez-nous votre prochaine idée de produit.');
INSERT INTO "ui_strings" VALUES ('work.sub', 'fr', 'Dites-nous ce que vous souhaitez développer, personnaliser ou acheter.');
INSERT INTO "ui_strings" VALUES ('work.direct', 'fr', 'Vous préférez nous écrire directement ?');
INSERT INTO "ui_strings" VALUES ('contact.email', 'fr', 'E-mail');
INSERT INTO "ui_strings" VALUES ('contact.whatsapp', 'fr', 'WhatsApp');
INSERT INTO "ui_strings" VALUES ('form.name', 'fr', 'Nom');
INSERT INTO "ui_strings" VALUES ('form.email', 'fr', 'E-mail');
INSERT INTO "ui_strings" VALUES ('form.company', 'fr', 'Entreprise');
INSERT INTO "ui_strings" VALUES ('form.country', 'fr', 'Pays / Région');
INSERT INTO "ui_strings" VALUES ('form.phone', 'fr', 'Téléphone / WhatsApp');
INSERT INTO "ui_strings" VALUES ('form.product', 'fr', 'Produit concerné');
INSERT INTO "ui_strings" VALUES ('form.productPlaceholder', 'fr', 'Choisir un produit');
INSERT INTO "ui_strings" VALUES ('form.productOther', 'fr', 'Autre / Nouvelle idée de produit');
INSERT INTO "ui_strings" VALUES ('form.message', 'fr', 'Message');
INSERT INTO "ui_strings" VALUES ('form.required', 'fr', 'Obligatoire');
INSERT INTO "ui_strings" VALUES ('form.privacy', 'fr', 'Vos coordonnées servent uniquement à répondre à votre demande.');
INSERT INTO "ui_strings" VALUES ('form.submit', 'fr', 'Envoyer la demande');
INSERT INTO "ui_strings" VALUES ('form.sending', 'fr', 'Envoi en cours…');
INSERT INTO "ui_strings" VALUES ('form.success', 'fr', 'Merci. Votre demande a bien été envoyée, nous vous répondrons par e-mail.');
INSERT INTO "ui_strings" VALUES ('form.error', 'fr', 'Désolé, votre demande n’a pas pu être envoyée. Réessayez, ou écrivez-nous directement :');
INSERT INTO "ui_strings" VALUES ('oem.eyebrow', 'fr', 'OEM / ODM');
INSERT INTO "ui_strings" VALUES ('oem.title', 'fr', 'Vous préparez un nouveau produit ?');
INSERT INTO "ui_strings" VALUES ('oem.cta', 'fr', 'Demander un devis');
INSERT INTO "ui_strings" VALUES ('footer.tagline', 'fr', 'OEM/ODM d’articles ménagers, de petit électroménager et de cadeaux raffinés pour les marques, importateurs et distributeurs du monde entier.');
INSERT INTO "ui_strings" VALUES ('footer.company', 'fr', 'Shenzhen Maisom Technology Co., Ltd.');
INSERT INTO "ui_strings" VALUES ('footer.address', 'fr', 'Room 906, 9F, Fangda Building, No. 011, South Tech 12th Road, High-tech Zone, Yuehai Street, Nanshan District, Shenzhen, China');
INSERT INTO "ui_strings" VALUES ('footer.productsHeading', 'fr', 'Produits');
INSERT INTO "ui_strings" VALUES ('footer.companyHeading', 'fr', 'Entreprise');
INSERT INTO "ui_strings" VALUES ('footer.rights', 'fr', 'Tous droits réservés.');
INSERT INTO "ui_strings" VALUES ('footer.follow', 'fr', 'Suivez-nous');
INSERT INTO "ui_strings" VALUES ('products.title', 'fr', 'Produits');
INSERT INTO "ui_strings" VALUES ('products.intro', 'fr', 'Découvrez nos quatre gammes de produits. Les projets OEM et ODM sont les bienvenus.');
INSERT INTO "ui_strings" VALUES ('category.home', 'fr', 'Accueil');
INSERT INTO "ui_strings" VALUES ('category.products', 'fr', 'Produits');
INSERT INTO "ui_strings" VALUES ('category.breadcrumb', 'fr', 'Fil d’Ariane');
INSERT INTO "ui_strings" VALUES ('category.inquire', 'fr', 'Devis : {name}');
INSERT INTO "ui_strings" VALUES ('category.imageAlt', 'fr', '{name}, image {n}');
INSERT INTO "ui_strings" VALUES ('product.specs', 'fr', 'Caractéristiques');
INSERT INTO "ui_strings" VALUES ('product.tbc', 'fr', 'À confirmer');
INSERT INTO "ui_strings" VALUES ('product.details', 'fr', 'Description du produit');
INSERT INTO "ui_strings" VALUES ('product.detailsSoon', 'fr', 'Description bientôt disponible');
INSERT INTO "ui_strings" VALUES ('product.photos', 'fr', 'Photos du produit');
INSERT INTO "ui_strings" VALUES ('product.showImage', 'fr', 'Voir l’image {n} sur {total}');
INSERT INTO "ui_strings" VALUES ('product.zoom', 'fr', 'Agrandir l’image');
INSERT INTO "ui_strings" VALUES ('product.close', 'fr', 'Fermer');
INSERT INTO "ui_strings" VALUES ('product.prev', 'fr', 'Image précédente');
INSERT INTO "ui_strings" VALUES ('product.next', 'fr', 'Image suivante');
INSERT INTO "media" VALUES (1, 'fans/portable-mini-fan/01.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (2, 'fans/portable-mini-fan/test-02.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (3, 'fans/portable-mini-fan/test-03.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (4, 'fans/portable-mini-fan/test-04.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (5, 'fans/portable-mini-fan/test-05.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (6, 'fans/portable-mini-fan/test-06.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (7, 'fans/portable-mini-fan/test-07.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (8, 'fans/portable-mini-fan/test-08.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (9, 'timers/cube-timer/01.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (10, 'timers/cube-timer/test-02.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (11, 'timers/cube-timer/test-03.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (12, 'timers/cube-timer/test-04.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (13, 'humidifiers/mushroom-humidifier/01.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (14, 'humidifiers/mushroom-humidifier/test-02.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (15, 'humidifiers/mushroom-humidifier/test-03.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (16, 'humidifiers/mushroom-humidifier/test-04.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (17, 'aroma-diffusers/fireplace-aroma-diffuser/01.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (18, 'aroma-diffusers/fireplace-aroma-diffuser/test-02.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (19, 'aroma-diffusers/fireplace-aroma-diffuser/test-03.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (20, 'aroma-diffusers/fireplace-aroma-diffuser/test-04.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (21, 'tableware/heart-mugs/01.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (22, 'tableware/fixture-one-photo/照片 1.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (23, 'tableware/ribbed-cups/01.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (24, 'tableware/ribbed-cups/test-02.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (25, 'tableware/ribbed-cups/test-03.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (26, 'tableware/ribbed-cups/test-04.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (27, 'tableware/black-rim-plates/01.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (28, 'tableware/black-rim-plates/test-02.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (29, 'tableware/black-rim-plates/test-03.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (30, 'tableware/black-rim-plates/test-04.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (31, 'tableware/grey-ribbed-dinnerware/01.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (32, 'tableware/grey-ribbed-dinnerware/test-02.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (33, 'tableware/grey-ribbed-dinnerware/test-03.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (34, 'tableware/grey-ribbed-dinnerware/test-04.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (35, 'tableware/heart-mugs/test-02.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (36, 'tableware/heart-mugs/test-03.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (37, 'tableware/heart-mugs/test-04.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (38, 'ceramic-handcrafts/face-vase/01.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (39, 'ceramic-handcrafts/face-vase/test-02.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (40, 'ceramic-handcrafts/face-vase/test-03.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (41, 'ceramic-handcrafts/face-vase/test-04.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (42, 'ceramic-handcrafts/white-vases/01.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (43, 'ceramic-handcrafts/white-vases/test-02.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (44, 'ceramic-handcrafts/white-vases/test-03.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (45, 'ceramic-handcrafts/white-vases/test-04.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (46, 'ceramic-handcrafts/colorful-vase-set/01.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (47, 'ceramic-handcrafts/colorful-vase-set/test-02.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (48, 'ceramic-handcrafts/colorful-vase-set/test-03.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (49, 'ceramic-handcrafts/colorful-vase-set/test-04.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (50, 'silicone-accessories/fixture-sorted/2.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (51, 'silicone-accessories/fixture-sorted/10.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (52, 'silicone-accessories/fixture-sorted/100%.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (53, 'silicone-accessories/fixture-sorted/a.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (54, 'silicone-accessories/fixture-sorted/B.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (55, 'silicone-accessories/fixture-sorted/C.JPG', 2, 2, 696, 'cf4890b53511be85d4db435522747d13164d6cdd0828c60e7ecf16349bd2de53', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (56, 'silicone-accessories/fixture-sorted/img#3.png', 2, 2, 100, '40d4f9a96a11fdd76de9e8c693c991649ae8f687a2a6aafa6d109a0ffdaed3f9', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (57, 'silicone-accessories/fixture-sorted/it''s (1).webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (58, 'cakes-pastries/fruit-cream-cake/01.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (59, 'cakes-pastries/fruit-cream-cake/test-02.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (60, 'cakes-pastries/fruit-cream-cake/test-03.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (61, 'cakes-pastries/fruit-cream-cake/test-04.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (62, 'cakes-pastries/custard-tart/01.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (63, 'cakes-pastries/custard-tart/test-02.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (64, 'cakes-pastries/custard-tart/test-03.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (65, 'cakes-pastries/custard-tart/test-04.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (66, 'cakes-pastries/mini-mousse-cakes/01.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (67, 'cakes-pastries/mini-mousse-cakes/test-02.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (68, 'cakes-pastries/mini-mousse-cakes/test-03.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (69, 'cakes-pastries/mini-mousse-cakes/test-04.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (70, 'cakes-pastries/donuts/01.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (71, 'cakes-pastries/donuts/test-02.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (72, 'cakes-pastries/donuts/test-03.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (73, 'cakes-pastries/donuts/test-04.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (74, 'cakes-pastries/bread-assortment/01.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (75, 'cakes-pastries/bread-assortment/test-02.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (76, 'cakes-pastries/bread-assortment/test-03.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (77, 'cakes-pastries/bread-assortment/test-04.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (78, 'cakes-pastries/mille-feuille-cakes/01.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (79, 'cakes-pastries/mille-feuille-cakes/test-02.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (80, 'cakes-pastries/mille-feuille-cakes/test-03.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (81, 'cakes-pastries/mille-feuille-cakes/test-04.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (82, 'cakes-pastries/fruit-cupcakes/01.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (83, 'cakes-pastries/fruit-cupcakes/test-02.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (84, 'cakes-pastries/fruit-cupcakes/test-03.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (85, 'cakes-pastries/fruit-cupcakes/test-04.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (86, 'cakes-pastries/layered-berry-cakes/01.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (87, 'cakes-pastries/layered-berry-cakes/test-02.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (88, 'cakes-pastries/layered-berry-cakes/test-03.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (89, 'cakes-pastries/layered-berry-cakes/test-04.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (90, 'fruits/fruit-slices/01.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (91, 'fruits/fruit-slices/test-02.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (92, 'fruits/fruit-slices/test-03.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "media" VALUES (93, 'fruits/fruit-slices/test-04.webp', 2, 2, 58, '0b7980d516805a9dacc31671704e5ea4c6a7c39f5f2616b940f8f256fa9474e3', '2026-11-30T11:27:08Z');
INSERT INTO "categories" VALUES (1, NULL, 'smart-appliances', 0, NULL);
INSERT INTO "categories" VALUES (2, 1, 'fans', 0, NULL);
INSERT INTO "categories" VALUES (3, 1, 'timers', 1, NULL);
INSERT INTO "categories" VALUES (4, 1, 'humidifiers', 2, NULL);
INSERT INTO "categories" VALUES (5, 1, 'aroma-diffusers', 3, NULL);
INSERT INTO "categories" VALUES (6, NULL, 'home-decor', 1, 21);
INSERT INTO "categories" VALUES (7, 6, 'tableware', 0, NULL);
INSERT INTO "categories" VALUES (8, 6, 'ceramic-handcrafts', 1, NULL);
INSERT INTO "categories" VALUES (9, 6, 'artificial-flowers', 2, NULL);
INSERT INTO "categories" VALUES (10, NULL, 'accessories', 2, NULL);
INSERT INTO "categories" VALUES (11, 10, 'silicone-accessories', 0, NULL);
INSERT INTO "categories" VALUES (12, 10, 'tin-boxes', 1, NULL);
INSERT INTO "categories" VALUES (13, 10, 'keychains', 2, NULL);
INSERT INTO "categories" VALUES (14, 10, 'decoration-crafts', 3, NULL);
INSERT INTO "categories" VALUES (15, 10, 'jewelry-boxes-bags', 4, NULL);
INSERT INTO "categories" VALUES (16, 10, 'squishy', 5, NULL);
INSERT INTO "categories" VALUES (17, NULL, 'simulation-food', 3, 58);
INSERT INTO "categories" VALUES (18, 17, 'cakes-pastries', 0, NULL);
INSERT INTO "categories" VALUES (19, 17, 'fruits', 1, NULL);
INSERT INTO "categories" VALUES (20, NULL, 'fixture-empty', 4, NULL);
INSERT INTO "category_i18n" VALUES (1, 'en', 'Smart Appliances', 'Compact appliances for everyday comfort at home: fans, timers, humidifiers and aroma diffusers.');
INSERT INTO "category_i18n" VALUES (1, 'zh', '智能家电', '让居家生活更舒适的小家电：风扇、计时器、加湿器和香薰机。');
INSERT INTO "category_i18n" VALUES (1, 'fr', 'Électroménager intelligent', 'De petits appareils pour le confort de la maison au quotidien : ventilateurs, minuteurs, humidificateurs et diffuseurs d’arômes.');
INSERT INTO "category_i18n" VALUES (2, 'en', 'Fans', '');
INSERT INTO "category_i18n" VALUES (2, 'zh', '风扇', '');
INSERT INTO "category_i18n" VALUES (2, 'fr', 'Ventilateurs', '');
INSERT INTO "category_i18n" VALUES (3, 'en', 'Timers', '');
INSERT INTO "category_i18n" VALUES (3, 'zh', '计时器', '');
INSERT INTO "category_i18n" VALUES (3, 'fr', 'Minuteurs', '');
INSERT INTO "category_i18n" VALUES (4, 'en', 'Humidifiers', '');
INSERT INTO "category_i18n" VALUES (4, 'zh', '加湿器', '');
INSERT INTO "category_i18n" VALUES (4, 'fr', 'Humidificateurs', '');
INSERT INTO "category_i18n" VALUES (5, 'en', 'Aroma Diffusers', '');
INSERT INTO "category_i18n" VALUES (5, 'zh', '香薰机', '');
INSERT INTO "category_i18n" VALUES (5, 'fr', 'Diffuseurs d’arômes', '');
INSERT INTO "category_i18n" VALUES (6, 'en', 'Home & "Decor" <Living>', 'Tableware, ceramic handcrafts and artificial flowers for the table and the home.');
INSERT INTO "category_i18n" VALUES (6, 'zh', '家居 & ''装饰''', '餐具、陶瓷工艺品和仿真花，装点餐桌与居家空间。');
INSERT INTO "category_i18n" VALUES (6, 'fr', 'Maison & <Déco>', 'Arts de la table, artisanat en céramique et fleurs artificielles pour la table et la maison.');
INSERT INTO "category_i18n" VALUES (7, 'en', 'Kids'' Tableware & Cups', '');
INSERT INTO "category_i18n" VALUES (7, 'zh', '餐具 & 杯子', '');
INSERT INTO "category_i18n" VALUES (7, 'fr', 'Vaisselle d''enfant', '');
INSERT INTO "category_i18n" VALUES (8, 'en', 'Ceramic Handcrafts', '');
INSERT INTO "category_i18n" VALUES (8, 'zh', '陶瓷工艺品', '');
INSERT INTO "category_i18n" VALUES (8, 'fr', 'Artisanat en céramique', '');
INSERT INTO "category_i18n" VALUES (9, 'en', 'Artificial Flowers', '');
INSERT INTO "category_i18n" VALUES (9, 'zh', '仿真花', '');
INSERT INTO "category_i18n" VALUES (9, 'fr', 'Fleurs artificielles', '');
INSERT INTO "category_i18n" VALUES (10, 'en', 'Accessories', 'Small lifestyle items and gift pieces: silicone accessories, tin boxes, keychains, decoration crafts, jewelry boxes and bags, and squishy toys.');
INSERT INTO "category_i18n" VALUES (10, 'zh', '配件', '生活小物与礼品配件：硅胶配件、铁罐、钥匙扣、装饰工艺品、首饰盒和包，以及捏捏乐。');
INSERT INTO "category_i18n" VALUES (10, 'fr', 'Accessoires', 'Petits objets du quotidien et cadeaux : accessoires en silicone, boîtes en fer-blanc, porte-clés, objets décoratifs, boîtes et pochettes à bijoux, et squishies.');
INSERT INTO "category_i18n" VALUES (11, 'en', 'Silicone Accessories', '');
INSERT INTO "category_i18n" VALUES (11, 'zh', '硅胶配件', '');
INSERT INTO "category_i18n" VALUES (11, 'fr', 'Accessoires en silicone', '');
INSERT INTO "category_i18n" VALUES (12, 'en', 'Tin Boxes', '');
INSERT INTO "category_i18n" VALUES (12, 'zh', '铁罐', '');
INSERT INTO "category_i18n" VALUES (12, 'fr', 'Boîtes en fer-blanc', '');
INSERT INTO "category_i18n" VALUES (13, 'en', 'Keychains', '');
INSERT INTO "category_i18n" VALUES (13, 'zh', '钥匙扣', '');
INSERT INTO "category_i18n" VALUES (13, 'fr', 'Porte-clés', '');
INSERT INTO "category_i18n" VALUES (14, 'en', 'Decoration Crafts', '');
INSERT INTO "category_i18n" VALUES (14, 'zh', '装饰工艺品', '');
INSERT INTO "category_i18n" VALUES (14, 'fr', 'Objets décoratifs', '');
INSERT INTO "category_i18n" VALUES (15, 'en', 'Jewelry Boxes & Bags', '');
INSERT INTO "category_i18n" VALUES (15, 'zh', '首饰盒和包', '');
INSERT INTO "category_i18n" VALUES (15, 'fr', 'Boîtes et pochettes à bijoux', '');
INSERT INTO "category_i18n" VALUES (16, 'en', 'Squishy', '');
INSERT INTO "category_i18n" VALUES (16, 'zh', '捏捏乐', '');
INSERT INTO "category_i18n" VALUES (16, 'fr', 'Squishy', '');
INSERT INTO "category_i18n" VALUES (17, 'en', 'Simulation Food', 'Lifelike replica cakes, pastries and fruits for display, decoration and photography.');
INSERT INTO "category_i18n" VALUES (17, 'zh', '仿真食品', '逼真的仿真蛋糕、甜点和水果，可用于陈列、装饰和拍摄。');
INSERT INTO "category_i18n" VALUES (17, 'fr', 'Aliments factices', 'Gâteaux, pâtisseries et fruits factices au rendu réaliste, pour la vitrine, la décoration et la photographie.');
INSERT INTO "category_i18n" VALUES (18, 'en', 'Cakes & Pastries', '');
INSERT INTO "category_i18n" VALUES (18, 'zh', '蛋糕甜点', '');
INSERT INTO "category_i18n" VALUES (18, 'fr', 'Gâteaux et pâtisseries', '');
INSERT INTO "category_i18n" VALUES (19, 'en', 'Fruits', '');
INSERT INTO "category_i18n" VALUES (19, 'zh', '仿真水果', '');
INSERT INTO "category_i18n" VALUES (19, 'fr', 'Fruits factices', '');
INSERT INTO "category_i18n" VALUES (20, 'en', 'Coming soon', 'More to come.');
INSERT INTO "category_i18n" VALUES (20, 'zh', '即将推出', '敬请期待。');
INSERT INTO "category_i18n" VALUES (20, 'fr', 'Bientôt', 'À venir.');
INSERT INTO "products" VALUES (1, 2, 'portable-mini-fan', 0, 'published', '2026-11-30T11:27:08Z');
INSERT INTO "products" VALUES (2, 3, 'cube-timer', 0, 'published', '2026-11-30T11:27:08Z');
INSERT INTO "products" VALUES (3, 4, 'mushroom-humidifier', 0, 'published', '2026-11-30T11:27:08Z');
INSERT INTO "products" VALUES (4, 5, 'fireplace-aroma-diffuser', 0, 'published', '2026-11-30T11:27:08Z');
INSERT INTO "products" VALUES (5, 7, 'fixture-no-photo', 0, 'published', '2026-11-30T11:27:08Z');
INSERT INTO "products" VALUES (6, 7, 'fixture-one-photo', 1, 'published', '2026-11-30T11:27:08Z');
INSERT INTO "products" VALUES (7, 7, 'ribbed-cups', 2, 'published', '2026-11-30T11:27:08Z');
INSERT INTO "products" VALUES (8, 7, 'black-rim-plates', 3, 'published', '2026-11-30T11:27:08Z');
INSERT INTO "products" VALUES (9, 7, 'grey-ribbed-dinnerware', 4, 'published', '2026-11-30T11:27:08Z');
INSERT INTO "products" VALUES (10, 7, 'heart-mugs', 5, 'published', '2026-11-30T11:27:08Z');
INSERT INTO "products" VALUES (11, 8, 'face-vase', 0, 'published', '2026-11-30T11:27:08Z');
INSERT INTO "products" VALUES (12, 8, 'white-vases', 1, 'published', '2026-11-30T11:27:08Z');
INSERT INTO "products" VALUES (13, 8, 'colorful-vase-set', 2, 'published', '2026-11-30T11:27:08Z');
INSERT INTO "products" VALUES (14, 11, 'fixture-sorted', 0, 'published', '2026-11-30T11:27:08Z');
INSERT INTO "products" VALUES (15, 18, 'fruit-cream-cake', 0, 'published', '2026-11-30T11:27:08Z');
INSERT INTO "products" VALUES (16, 18, 'custard-tart', 1, 'published', '2026-11-30T11:27:08Z');
INSERT INTO "products" VALUES (17, 18, 'mini-mousse-cakes', 2, 'published', '2026-11-30T11:27:08Z');
INSERT INTO "products" VALUES (18, 18, 'donuts', 3, 'published', '2026-11-30T11:27:08Z');
INSERT INTO "products" VALUES (19, 18, 'bread-assortment', 4, 'published', '2026-11-30T11:27:08Z');
INSERT INTO "products" VALUES (20, 18, 'mille-feuille-cakes', 5, 'published', '2026-11-30T11:27:08Z');
INSERT INTO "products" VALUES (21, 18, 'fruit-cupcakes', 6, 'published', '2026-11-30T11:27:08Z');
INSERT INTO "products" VALUES (22, 18, 'layered-berry-cakes', 7, 'published', '2026-11-30T11:27:08Z');
INSERT INTO "products" VALUES (23, 19, 'fruit-slices', 0, 'published', '2026-11-30T11:27:08Z');
INSERT INTO "product_i18n" VALUES (1, 'en', 'Portable Mini Fan', '', '<p>Test text: this shows how the product description looks. Replace it with the real description before the site goes live.</p>
<p>A second test paragraph. The description can run to as many paragraphs as needed, each one on a new line.</p>');
INSERT INTO "product_i18n" VALUES (1, 'zh', '便携迷你风扇', '', '<p>测试文字：这里预览产品说明的版式，网站上线前请换成真实的产品说明。</p>
<p>第二段测试文字。产品说明可以写多段，每段另起一行。</p>');
INSERT INTO "product_i18n" VALUES (1, 'fr', 'Mini ventilateur portable', '', '<p>Texte de test, pour voir la mise en page de la description du produit. À remplacer par la vraie description avant la mise en ligne.</p>
<p>Deuxième paragraphe de test. La description peut compter autant de paragraphes que nécessaire, chacun sur une nouvelle ligne.</p>');
INSERT INTO "product_i18n" VALUES (2, 'en', 'Cube Timer', '', '');
INSERT INTO "product_i18n" VALUES (2, 'zh', '方块计时器', '', '');
INSERT INTO "product_i18n" VALUES (2, 'fr', 'Minuteur cube', '', '');
INSERT INTO "product_i18n" VALUES (3, 'en', 'Mushroom Humidifier', '', '');
INSERT INTO "product_i18n" VALUES (3, 'zh', '蘑菇加湿器', '', '');
INSERT INTO "product_i18n" VALUES (3, 'fr', 'Humidificateur champignon', '', '');
INSERT INTO "product_i18n" VALUES (4, 'en', 'Fireplace Aroma Diffuser', '', '');
INSERT INTO "product_i18n" VALUES (4, 'zh', '壁炉香薰机', '', '');
INSERT INTO "product_i18n" VALUES (4, 'fr', 'Diffuseur d’arômes cheminée', '', '');
INSERT INTO "product_i18n" VALUES (5, 'en', 'Mug "Classic" <Plain>', 'A plain mug & saucer <set>.', '');
INSERT INTO "product_i18n" VALUES (5, 'zh', '经典''马克杯''', '一套普通的杯碟。', '');
INSERT INTO "product_i18n" VALUES (5, 'fr', 'Tasse « classique » & co', 'Une tasse simple, l''essentiel.', '');
INSERT INTO "product_i18n" VALUES (6, 'en', 'Kid''s Cup', '', '<p>First line.</p>
<p>Second &amp; &lt;third&gt;</p>');
INSERT INTO "product_i18n" VALUES (6, 'zh', '儿童杯', '', '<p>第一段。</p>
<p>第二段。</p>');
INSERT INTO "product_i18n" VALUES (6, 'fr', 'Tasse d''enfant', '', '<p>Un.</p>
<p>Deux</p>
<p>Trois</p>');
INSERT INTO "product_i18n" VALUES (7, 'en', 'Ribbed Cups', '', '');
INSERT INTO "product_i18n" VALUES (7, 'zh', '竖纹杯', '', '');
INSERT INTO "product_i18n" VALUES (7, 'fr', 'Tasses striées', '', '');
INSERT INTO "product_i18n" VALUES (8, 'en', 'Black-Rim Plates', '', '');
INSERT INTO "product_i18n" VALUES (8, 'zh', '黑边餐盘', '', '');
INSERT INTO "product_i18n" VALUES (8, 'fr', 'Assiettes à liseré noir', '', '');
INSERT INTO "product_i18n" VALUES (9, 'en', 'Grey Ribbed Dinnerware', '', '');
INSERT INTO "product_i18n" VALUES (9, 'zh', '灰色竖纹餐具', '', '');
INSERT INTO "product_i18n" VALUES (9, 'fr', 'Vaisselle grise striée', '', '');
INSERT INTO "product_i18n" VALUES (10, 'en', 'Heart Mugs', '', '');
INSERT INTO "product_i18n" VALUES (10, 'zh', '爱心马克杯', '', '');
INSERT INTO "product_i18n" VALUES (10, 'fr', 'Mugs cœur', '', '');
INSERT INTO "product_i18n" VALUES (11, 'en', 'Face Vase', '', '');
INSERT INTO "product_i18n" VALUES (11, 'zh', '人脸花瓶', '', '');
INSERT INTO "product_i18n" VALUES (11, 'fr', 'Vase visage', '', '');
INSERT INTO "product_i18n" VALUES (12, 'en', 'White Vases', '', '');
INSERT INTO "product_i18n" VALUES (12, 'zh', '白色花瓶', '', '');
INSERT INTO "product_i18n" VALUES (12, 'fr', 'Vases blancs', '', '');
INSERT INTO "product_i18n" VALUES (13, 'en', 'Colorful Vase Set', '', '');
INSERT INTO "product_i18n" VALUES (13, 'zh', '彩色花瓶组合', '', '');
INSERT INTO "product_i18n" VALUES (13, 'fr', 'Ensemble de vases colorés', '', '');
INSERT INTO "product_i18n" VALUES (14, 'en', 'Sorted & named', '', '');
INSERT INTO "product_i18n" VALUES (14, 'zh', '排序', '', '');
INSERT INTO "product_i18n" VALUES (14, 'fr', 'Trié', '', '');
INSERT INTO "product_i18n" VALUES (15, 'en', 'Fruit Cream Cake', '', '');
INSERT INTO "product_i18n" VALUES (15, 'zh', '水果奶油蛋糕', '', '');
INSERT INTO "product_i18n" VALUES (15, 'fr', 'Gâteau à la crème et aux fruits', '', '');
INSERT INTO "product_i18n" VALUES (16, 'en', 'Custard Tart', '', '');
INSERT INTO "product_i18n" VALUES (16, 'zh', '蛋挞', '', '');
INSERT INTO "product_i18n" VALUES (16, 'fr', 'Tartelette à la crème', '', '');
INSERT INTO "product_i18n" VALUES (17, 'en', 'Mini Mousse Cakes', '', '');
INSERT INTO "product_i18n" VALUES (17, 'zh', '迷你慕斯蛋糕', '', '');
INSERT INTO "product_i18n" VALUES (17, 'fr', 'Mini gâteaux mousse', '', '');
INSERT INTO "product_i18n" VALUES (18, 'en', 'Donuts', '', '');
INSERT INTO "product_i18n" VALUES (18, 'zh', '甜甜圈', '', '');
INSERT INTO "product_i18n" VALUES (18, 'fr', 'Donuts', '', '');
INSERT INTO "product_i18n" VALUES (19, 'en', 'Bread Assortment', '', '');
INSERT INTO "product_i18n" VALUES (19, 'zh', '面包组合', '', '');
INSERT INTO "product_i18n" VALUES (19, 'fr', 'Assortiment de pains', '', '');
INSERT INTO "product_i18n" VALUES (20, 'en', 'Mille-Feuille Cakes', '', '');
INSERT INTO "product_i18n" VALUES (20, 'zh', '拿破仑蛋糕', '', '');
INSERT INTO "product_i18n" VALUES (20, 'fr', 'Mille-feuilles', '', '');
INSERT INTO "product_i18n" VALUES (21, 'en', 'Fruit Cupcakes', '', '');
INSERT INTO "product_i18n" VALUES (21, 'zh', '水果杯子蛋糕', '', '');
INSERT INTO "product_i18n" VALUES (21, 'fr', 'Cupcakes aux fruits', '', '');
INSERT INTO "product_i18n" VALUES (22, 'en', 'Layered Berry Cakes', '', '');
INSERT INTO "product_i18n" VALUES (22, 'zh', '莓果千层蛋糕', '', '');
INSERT INTO "product_i18n" VALUES (22, 'fr', 'Gâteaux étagés aux fruits rouges', '', '');
INSERT INTO "product_i18n" VALUES (23, 'en', 'Fruit Slices', '', '');
INSERT INTO "product_i18n" VALUES (23, 'zh', '水果切片', '', '');
INSERT INTO "product_i18n" VALUES (23, 'fr', 'Fruits en tranches', '', '');
INSERT INTO "spec_fields" VALUES (1, 'model', 0);
INSERT INTO "spec_fields" VALUES (2, 'material', 1);
INSERT INTO "spec_fields" VALUES (3, 'size', 2);
INSERT INTO "spec_fields" VALUES (4, 'weight', 3);
INSERT INTO "spec_fields" VALUES (5, 'color', 4);
INSERT INTO "spec_fields" VALUES (6, 'packaging', 5);
INSERT INTO "spec_fields" VALUES (7, 'moq', 6);
INSERT INTO "spec_fields" VALUES (8, 'lead-time', 7);
INSERT INTO "spec_fields" VALUES (9, 'customization', 8);
INSERT INTO "spec_field_i18n" VALUES (1, 'en', 'Model No.');
INSERT INTO "spec_field_i18n" VALUES (1, 'zh', '型号');
INSERT INTO "spec_field_i18n" VALUES (1, 'fr', 'Référence');
INSERT INTO "spec_field_i18n" VALUES (2, 'en', 'Material');
INSERT INTO "spec_field_i18n" VALUES (2, 'zh', '材质');
INSERT INTO "spec_field_i18n" VALUES (2, 'fr', 'Matériau');
INSERT INTO "spec_field_i18n" VALUES (3, 'en', 'Size');
INSERT INTO "spec_field_i18n" VALUES (3, 'zh', '尺寸');
INSERT INTO "spec_field_i18n" VALUES (3, 'fr', 'Dimensions');
INSERT INTO "spec_field_i18n" VALUES (4, 'en', 'Weight');
INSERT INTO "spec_field_i18n" VALUES (4, 'zh', '重量');
INSERT INTO "spec_field_i18n" VALUES (4, 'fr', 'Poids');
INSERT INTO "spec_field_i18n" VALUES (5, 'en', 'Color');
INSERT INTO "spec_field_i18n" VALUES (5, 'zh', '颜色');
INSERT INTO "spec_field_i18n" VALUES (5, 'fr', 'Couleur');
INSERT INTO "spec_field_i18n" VALUES (6, 'en', 'Packaging');
INSERT INTO "spec_field_i18n" VALUES (6, 'zh', '包装');
INSERT INTO "spec_field_i18n" VALUES (6, 'fr', 'Emballage');
INSERT INTO "spec_field_i18n" VALUES (7, 'en', 'MOQ');
INSERT INTO "spec_field_i18n" VALUES (7, 'zh', '起订量');
INSERT INTO "spec_field_i18n" VALUES (7, 'fr', 'Minimum de commande');
INSERT INTO "spec_field_i18n" VALUES (8, 'en', 'Lead time');
INSERT INTO "spec_field_i18n" VALUES (8, 'zh', '交货期');
INSERT INTO "spec_field_i18n" VALUES (8, 'fr', 'Délai de livraison');
INSERT INTO "spec_field_i18n" VALUES (9, 'en', 'Customization');
INSERT INTO "spec_field_i18n" VALUES (9, 'zh', '定制');
INSERT INTO "spec_field_i18n" VALUES (9, 'fr', 'Personnalisation');
INSERT INTO "product_specs" VALUES (5, 1, '', '　MS-01　');
INSERT INTO "product_specs" VALUES (5, 4, '', '350');
INSERT INTO "product_specs" VALUES (5, 3, '', '12.5');
INSERT INTO "product_specs" VALUES (5, 6, '', '0');
INSERT INTO "product_specs" VALUES (5, 5, 'en', 'Red & White');
INSERT INTO "product_specs" VALUES (5, 5, 'zh', '红白');
INSERT INTO "product_specs" VALUES (5, 5, 'fr', 'Rouge & blanc');
INSERT INTO "product_media" VALUES (1, 1, 0);
INSERT INTO "product_media" VALUES (1, 2, 1);
INSERT INTO "product_media" VALUES (1, 3, 2);
INSERT INTO "product_media" VALUES (1, 4, 3);
INSERT INTO "product_media" VALUES (1, 5, 4);
INSERT INTO "product_media" VALUES (1, 6, 5);
INSERT INTO "product_media" VALUES (1, 7, 6);
INSERT INTO "product_media" VALUES (1, 8, 7);
INSERT INTO "product_media" VALUES (2, 9, 0);
INSERT INTO "product_media" VALUES (2, 10, 1);
INSERT INTO "product_media" VALUES (2, 11, 2);
INSERT INTO "product_media" VALUES (2, 12, 3);
INSERT INTO "product_media" VALUES (3, 13, 0);
INSERT INTO "product_media" VALUES (3, 14, 1);
INSERT INTO "product_media" VALUES (3, 15, 2);
INSERT INTO "product_media" VALUES (3, 16, 3);
INSERT INTO "product_media" VALUES (4, 17, 0);
INSERT INTO "product_media" VALUES (4, 18, 1);
INSERT INTO "product_media" VALUES (4, 19, 2);
INSERT INTO "product_media" VALUES (4, 20, 3);
INSERT INTO "product_media" VALUES (6, 22, 0);
INSERT INTO "product_media" VALUES (7, 23, 0);
INSERT INTO "product_media" VALUES (7, 24, 1);
INSERT INTO "product_media" VALUES (7, 25, 2);
INSERT INTO "product_media" VALUES (7, 26, 3);
INSERT INTO "product_media" VALUES (8, 27, 0);
INSERT INTO "product_media" VALUES (8, 28, 1);
INSERT INTO "product_media" VALUES (8, 29, 2);
INSERT INTO "product_media" VALUES (8, 30, 3);
INSERT INTO "product_media" VALUES (9, 31, 0);
INSERT INTO "product_media" VALUES (9, 32, 1);
INSERT INTO "product_media" VALUES (9, 33, 2);
INSERT INTO "product_media" VALUES (9, 34, 3);
INSERT INTO "product_media" VALUES (10, 21, 0);
INSERT INTO "product_media" VALUES (10, 35, 1);
INSERT INTO "product_media" VALUES (10, 36, 2);
INSERT INTO "product_media" VALUES (10, 37, 3);
INSERT INTO "product_media" VALUES (11, 38, 0);
INSERT INTO "product_media" VALUES (11, 39, 1);
INSERT INTO "product_media" VALUES (11, 40, 2);
INSERT INTO "product_media" VALUES (11, 41, 3);
INSERT INTO "product_media" VALUES (12, 42, 0);
INSERT INTO "product_media" VALUES (12, 43, 1);
INSERT INTO "product_media" VALUES (12, 44, 2);
INSERT INTO "product_media" VALUES (12, 45, 3);
INSERT INTO "product_media" VALUES (13, 46, 0);
INSERT INTO "product_media" VALUES (13, 47, 1);
INSERT INTO "product_media" VALUES (13, 48, 2);
INSERT INTO "product_media" VALUES (13, 49, 3);
INSERT INTO "product_media" VALUES (14, 50, 0);
INSERT INTO "product_media" VALUES (14, 51, 1);
INSERT INTO "product_media" VALUES (14, 52, 2);
INSERT INTO "product_media" VALUES (14, 53, 3);
INSERT INTO "product_media" VALUES (14, 54, 4);
INSERT INTO "product_media" VALUES (14, 55, 5);
INSERT INTO "product_media" VALUES (14, 56, 6);
INSERT INTO "product_media" VALUES (14, 57, 7);
INSERT INTO "product_media" VALUES (15, 58, 0);
INSERT INTO "product_media" VALUES (15, 59, 1);
INSERT INTO "product_media" VALUES (15, 60, 2);
INSERT INTO "product_media" VALUES (15, 61, 3);
INSERT INTO "product_media" VALUES (16, 62, 0);
INSERT INTO "product_media" VALUES (16, 63, 1);
INSERT INTO "product_media" VALUES (16, 64, 2);
INSERT INTO "product_media" VALUES (16, 65, 3);
INSERT INTO "product_media" VALUES (17, 66, 0);
INSERT INTO "product_media" VALUES (17, 67, 1);
INSERT INTO "product_media" VALUES (17, 68, 2);
INSERT INTO "product_media" VALUES (17, 69, 3);
INSERT INTO "product_media" VALUES (18, 70, 0);
INSERT INTO "product_media" VALUES (18, 71, 1);
INSERT INTO "product_media" VALUES (18, 72, 2);
INSERT INTO "product_media" VALUES (18, 73, 3);
INSERT INTO "product_media" VALUES (19, 74, 0);
INSERT INTO "product_media" VALUES (19, 75, 1);
INSERT INTO "product_media" VALUES (19, 76, 2);
INSERT INTO "product_media" VALUES (19, 77, 3);
INSERT INTO "product_media" VALUES (20, 78, 0);
INSERT INTO "product_media" VALUES (20, 79, 1);
INSERT INTO "product_media" VALUES (20, 80, 2);
INSERT INTO "product_media" VALUES (20, 81, 3);
INSERT INTO "product_media" VALUES (21, 82, 0);
INSERT INTO "product_media" VALUES (21, 83, 1);
INSERT INTO "product_media" VALUES (21, 84, 2);
INSERT INTO "product_media" VALUES (21, 85, 3);
INSERT INTO "product_media" VALUES (22, 86, 0);
INSERT INTO "product_media" VALUES (22, 87, 1);
INSERT INTO "product_media" VALUES (22, 88, 2);
INSERT INTO "product_media" VALUES (22, 89, 3);
INSERT INTO "product_media" VALUES (23, 90, 0);
INSERT INTO "product_media" VALUES (23, 91, 1);
INSERT INTO "product_media" VALUES (23, 92, 2);
INSERT INTO "product_media" VALUES (23, 93, 3);
PRAGMA user_version = 2;
