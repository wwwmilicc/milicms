<?php
// English for what mili/app says about HTTPS (admin/https.php). See app.php.
return [
    'HTTPS 证书失效，用 https 打不开网站' => 'The HTTPS certificate stopped working',
    'HTTPS 打不开了，已经暂停从 http 跳转到 https' => 'HTTPS stopped working: http is no longer sent on to https',
    '网站的 HTTPS 打不开了' => 'HTTPS of the site stopped working',
    '连续' => 'In',
    '次用' => 'tries in a row',
    '打不开网站，多半是证书过期了。' => 'did not open. The certificate has probably expired.',
    '已经暂停从 http 跳转到 https，用 http 还能打开网站。' => 'http is no longer sent on to https, so the site still opens with http.',
    '请到主机面板续期或重新申请证书，证书好了以后会自动恢复。' => 'Please renew the certificate in the panel of the host; the redirect comes back by itself then.',
    '发现 HTTPS 证书已经生效，正式网址改成了' => 'The HTTPS certificate works: the site address is now',
    '发现这个网站可以用 HTTPS 打开了：到「站点 › 站点信息」的 HTTPS 那里切换。' => 'This site opens with HTTPS now: go to HTTPS under Site › Site information to switch.',
    '现在不能检查 HTTPS：先填写正式网址，再用这个网址打开主机上的后台。' => 'HTTPS cannot be checked now: fill in the site address first, then open the admin on the host with that address.',
    '检查完了：HTTPS 正常。' => 'Checked: HTTPS works.',
    'HTTPS 已经生效，网站已经切换过去。以后用 https:// 打开后台，要重新登录一次。' => 'HTTPS works and the site has gone over to it. From now on open the admin with https://; you have to sign in once more.',
    '服务器连不上自己，检查不了。请在浏览器里打开' => 'The server cannot reach itself, so it cannot check. Please open',
    '看一看。' => 'in your browser and see.',
    '还不能用' => 'The site does not open with',
    '打开网站。请在主机面板申请证书；刚申请的话，等几分钟再检查。' => 'yet. Request a certificate in the panel of the host; if you just did, check again in a few minutes.',
];
