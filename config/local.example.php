<?php

// Copy to config/local.php and change what differs on this machine.
return [
    'debug' => true,   // shows error details in the browser; keep false in production
    'db'    => [
        'password' => '',
    ],
    'app_url' => 'http://localhost/UniVote',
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
