<?php
// English for what mili/views says about 登录两步验证 (totp.twig, login-code.twig). See views.php.
return [
    '登录两步验证在' => 'Two-step sign-in is switched on and off under',
    '里开启和关闭。' => '.',
    '两步验证' => 'Two-step sign-in',

    // login-code.twig
    '密码正确。打开手机上的 Google 身份验证器，输入这个网站现在的 6 位验证码。' => 'The password is right. Open Google Authenticator on your phone and enter the 6 digits it shows for this site now.',
    '验证码' => 'Code',
    '手机不在身边？用恢复码' => 'No phone at hand? Use a recovery code',
    '恢复码' => 'Recovery code',
    '开启两步验证时给你的 10 个恢复码里，还没用过的一个。恢复码也没有的话，回到登录页点「忘记密码？」，用重设密钥重设密码，两步验证会一起关闭。' => 'One you have not used yet of the 10 you got when you switched two-step sign-in on. Without any, go back to the sign-in page, click “Forgot the password?” and set a new password with the reset key: that switches two-step sign-in off.',

    // totp.twig
    '登录两步验证' => 'Two-step sign-in',
    '已开启' => 'On',
    '已关闭' => 'Off',
    '开启后，登录时除了密码，还要输入手机上的 6 位验证码。别人就算知道了密码，也进不了后台。只管你自己的账号' => 'When it is on, signing in takes the password and the 6 digits your phone shows. Whoever learns the password still cannot get in. It is for your own account',
    '，别的账号要自己开启。' => 'only; the others switch it on themselves.',
    '两步验证已经开启，下次登录就要输入验证码。' => 'Two-step sign-in is on. The next sign-in asks for the code.',
    '把恢复码存好' => 'Keep the recovery codes safe',
    '手机丢了或者换了，就用恢复码登录，每个只能用一次。请现在抄下来或者打印，和手机分开放。' => 'If the phone is lost or replaced, sign in with one of these; each works once. Write them down or print them now, and keep them apart from the phone.',
    '离开这一页以后不再显示。' => 'They are not shown again after you leave this page.',
    '个恢复码没有用过。换手机，或者要新的恢复码：先关闭，再重新开启。' => 'recovery codes are left. For another phone, or new recovery codes, switch it off and on again.',
    '关闭两步验证' => 'Switch off',
    '你还在用初始密码。先' => 'You still use the initial password. First',
    '，再开启两步验证。' => ', then switch two-step sign-in on.',
    '扫不了？手动输入密钥' => 'Cannot scan it? Type the key',
    '在 app 里选「输入设置密钥」，类型选「基于时间」：' => 'In the app choose “Enter a setup key” and the type “Time based”:',
    '在手机的应用商店安装「Google 身份验证器」（Google Authenticator）。找不到的话，「Microsoft Authenticator」也一样能用。' => 'Install Google Authenticator from the app store of your phone. Microsoft Authenticator works just as well.',
    '打开它，点右下角的「+」，选「扫描二维码」，对准左边的二维码。' => 'Open it, tap + at the bottom right, choose “Scan a QR code” and point it at the code on the left.',
    '手机上会出现 6 位数字，30 秒换一次。把它和你现在的密码填在下面。' => 'The phone shows 6 digits that change every 30 seconds. Enter them below, with your current password.',
    '确认开启' => 'Switch on',
    '开启两步验证' => 'Set up two-step sign-in',
];
