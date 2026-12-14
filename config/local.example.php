<?php

// Copy to config/local.php and change what differs on this machine.
return [
    'debug' => true,   // shows error details in the browser; keep false in production
    'db'    => [
        'password' => '',
    ],
    'app_url' => 'http://localhost/UniVote',
    // Optional: a login that database/migrate.php creates if it is missing. Local testing only.
    // 'default_account' => [
    //     'email'        => 'you@example.com',
    //     'password'     => 'at least 10 characters',
    //     'organization' => 'Your organisation',
    //     'name'         => 'Your name',
    // ],
    'mail'    => [
        'host'         => '',      // for example smtp.yourprovider.com
        'port'         => 587,
        'encryption'   => 'tls',
        'username'     => '',
        'password'     => '',
        'from_address' => '',
        'from_name'    => 'UniVote',
    ],
];
