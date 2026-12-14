<?php

// For the live server: copy this to config/local.php THERE and fill it in. Never commit the filled copy.
return [
    'debug'    => false,                                // never true on a public site
    'timezone' => 'Asia/Manila',
    'app_url'  => 'https://your-domain.example',        // https makes the site refuse plain http
    'db'       => [
        'host'     => 'localhost',
        'name'     => 'your_database_name',
        'user'     => 'your_database_user',
        'password' => '',
    ],
    'mail'     => [
        'host'         => '',
        'port'         => 587,
        'encryption'   => 'tls',                        // 'tls' for port 587, 'ssl' for port 465
        'username'     => '',
        'password'     => '',
        'from_address' => '',
        'from_name'    => 'UniVote',
    ],
    'signups_per_hour' => 5,
    // Register this account first, then add its email here. New organisations then need your approval.
    'super_admins'     => [],
];
