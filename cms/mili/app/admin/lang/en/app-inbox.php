<?php
// English for what the PHP code of 表单留言 says (inbox.php, and the check of its address in content.php), in the same
// form as app.php: these are also the pieces a longer message is put together from. What visitors wrote goes into the
// daily mail as they wrote it, never translated.
return [
    // The daily mail (inbox_digest, inbox_mail_text).
    '「扩展 › 邮件通知」还没有填好邮件服务器和收件人。' => 'The mail server and the recipients are not filled in yet under Extensions › Email alerts.',
    '条新的表单留言' => 'new form messages',
    '网站上的自定义表单收到了新的留言，按收到的先后排在下面。全部留言在后台「扩展 › 表单留言」里。' => 'The forms on the website have new messages, listed below in the order they came. Every message is in the admin under Extensions › Form messages.',
    '这封邮件放不下的还有' => 'This email leaves out',
    '条，下次一起发。' => 'more; they go with the next one.',
    '后台已经存了' => 'The admin holds',
    '条留言，最多存' => 'messages of the',
    '条。存满以后，每来一条新的就自动删掉最旧的一条，要保留的请先抄下来。' => 'it can keep. Once it is full, each new one replaces the oldest: copy those you want to keep.',
    '表单：' => 'Form:',
    '页面：' => 'Page:',

    // 扩展 › 表单留言 (page_messages, do_messages_config, do_messages_send, do_messages_delete).
    '请填写 http:// 或 https:// 开头的网址，例如' => 'Fill in an address starting with http:// or https://, such as',
    '请填写 /form.php，或者 http:// 或 https:// 开头的网址，例如' => 'Fill in /form.php, or an address starting with http:// or https://, such as',
    '请填写时间，例如 09:00。' => 'Fill in a time, such as 09:00.',
    '清空了表单的接收地址' => 'Cleared the address that receives the forms',
    '表单的接收地址改为' => 'Set the address that receives the forms to',
    '修改了表单留言的设置：每天汇总发送，时间' => 'Changed the settings of form messages: a daily email at',
    '修改了表单留言的设置：不汇总发送' => 'Changed the settings of form messages: no daily email',
    '表单留言的设置已经保存。' => 'The settings of form messages are saved.',
    '另一个请求正在发送留言，请稍后刷新本页看结果。' => 'Another request is sending the messages. Reload this page in a moment to see the result.',
    '没有要发送的留言。' => 'No messages to send.',
    '发送了' => 'Sent',
    '条表单留言' => 'form messages',
    '条留言已经发给' => 'messages were sent to',
    '表单留言没有发出：' => 'Form messages were not sent: ',
    '留言没有发出：' => 'The messages were not sent: ',
    '没有勾选留言。先在左边勾选，再点删除。' => 'No message is selected. Tick some on the left first, then click Delete.',
    '删除了' => 'Deleted',
    '条留言。' => 'messages.',

    // content.php: 接收地址 checked as a setting of the site.
    '表单的接收地址填 /form.php，或者 http:// 或 https:// 开头的网址，例如 http://后台的域名/form.php' => 'The address that receives the forms is /form.php, or one starting with http:// or https://, such as http://admin-domain/form.php',
    '，要填验证码' => ', with the captcha',
    '，不用填验证码' => ', without the captcha',
];
