<?php
// English for what mili/app says about 登录两步验证 (admin/totp.php, admin/auth.php). See app.php.
return [
    // admin/totp.php
    '密码正确，没有输入两步验证的验证码' => 'Right password, but no code for the second step',
    '等得太久了，请重新输入用户名和密码。' => 'That took too long. Please enter your user name and password again.',
    '密码正确，两步验证的验证码不对' => 'Right password, wrong code for the second step',
    '恢复码不对，或者已经用过了。' => 'This recovery code is wrong or has been used.',
    '验证码不对，或者已经用过了，请等手机上换成下一个再输入。一直不对的话，请看手机的时间准不准：服务器现在是' => 'This code is wrong or has been used: wait for the next one on the phone. If it is never right, check the clock of the phone: the server has',
    '你用了一个恢复码登录，还剩' => 'You signed in with a recovery code; codes left:',
    '个。手机丢了或换了的话，请到「配置 › 安全配置」关闭两步验证，再用新手机重新开启。' => '. If the phone is lost or replaced, switch two-step sign-in off under Configuration › Security, then on again with the new phone.',
    '验证码不对。请输入手机上现在显示的 6 位数字；一直不对的话，请看手机的时间准不准：服务器现在是' => 'Wrong code. Enter the 6 digits the phone shows now. If they are never right, check the clock of the phone: the server has',
    '开启了登录两步验证' => 'Switched two-step sign-in on',
    '关闭了登录两步验证' => 'Switched two-step sign-in off',
    '有人关闭了登录两步验证' => 'Two-step sign-in was switched off',
    '登录两步验证已经关闭，以后登录只要密码。' => 'Two-step sign-in is off. From now on the password alone signs you in.',

    // admin/auth.php
    '，两步验证也关闭了' => ', two-step sign-in is off too',
    '两步验证也关闭了，需要的话请重新开启。' => 'Two-step sign-in is off too; switch it on again if you want it.',
    '。它正在用的登录都已退出' => '. It is signed out everywhere',
    '。谁都猜得到这个密码，请让对方现在就登录，按提示改掉。' => '. Anyone can guess this password: ask them to sign in now and change it when told to.',
];
