-- The 公司信息 page adds contact details to the footer, each shown only when filled in. Their labels are interface
-- texts, so every language needs them: English, French and Chinese here, English for any other language until it is
-- translated in 界面文字.
INSERT INTO ui_strings (key, lang, value)
  SELECT k.key, l.code, CASE l.code WHEN 'zh' THEN k.zh WHEN 'fr' THEN k.fr ELSE k.en END FROM (
    SELECT 'contact.person' AS key, 'Contact' AS en, 'Contact' AS fr, '联系人' AS zh
    UNION ALL SELECT 'contact.phone', 'Tel', 'Tél.', '电话'
    UNION ALL SELECT 'contact.mobile', 'Mobile', 'Mobile', '手机'
    UNION ALL SELECT 'contact.fax', 'Fax', 'Fax', '传真'
    UNION ALL SELECT 'contact.qq', 'QQ', 'QQ', 'QQ'
    UNION ALL SELECT 'contact.wechat', 'WeChat', 'WeChat', '微信'
    UNION ALL SELECT 'contact.postcode', 'Postcode', 'Code postal', '邮编'
    UNION ALL SELECT 'contact.license', 'Business licence', 'Licence commerciale', '营业执照'
  ) k, languages l;
