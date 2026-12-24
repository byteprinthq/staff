<?php

// Sentences for the activity log of the panel. Without forms for numbers: the panel does not choose between them there.
return [
    'server' => [
        'staff' => [
            'open' => '以团队成员身份打开了服务器',
            'change' => '以团队成员身份更改了服务器',
        ],
    ],
    'admin' => [
        'staff' => [
            'change' => '以团队成员身份进行了更改',
            'end' => ':name 的角色 :role 已到期',
            'password' => '向 :name 发送了重设密码的邮件',
            'role-new' => '创建了角色 :role',
            'role-change' => '更改了角色 :role',
            'role-delete' => '删除了角色 :role',
            'give' => '将角色 :role 授予 :name',
            'take' => '从 :name 收回了角色 :role',
            'look' => '以角色 :role 查看了面板',
        ],
    ],
];
