<?php

// Defaults for a stock XAMPP install. Override anything in config/local.php (not committed).
$config = [
    'app_name' => 'UniVote',
    'debug'    => false,
    'timezone' => 'Asia/Manila',
    // Public address of the app, used for links in emails. Never taken from the request.
    'app_url'  => 'http://localhost/UniVote',
    // Email addresses of platform administrators. While this is empty, new organisations
    // are approved automatically; once set, they wait for one of these people.
    'super_admins' => [],
    // A login created by database/migrate.php if it does not exist yet: an owner of an approved
    // organisation. Set it in config/local.php only (never here: this file is public). For example
    // ['email' => 'you@example.com', 'password' => '...', 'organization' => 'Name', 'name' => 'You']
    'default_account' => null,
    // How many accounts one network address may create per hour.
    'signups_per_hour' => 5,
    // How many wrong voting codes one network address may enter in 15 minutes.
    'code_failures_per_15_minutes' => 50,
    // Live results while voting move on only after this many new ballots, so staff cannot
    // match a change in the count to the one person who just voted. Keep it at 5 or more.
    'live_results_every' => 10,
    // Outgoing mail. Put real values in config/local.php, never in this file.
    'mail'     => [
        'host'         => '',
        'port'         => 587,
        'encryption'   => 'tls',   // 'tls' (STARTTLS, port 587) or 'ssl' (port 465)
        'username'     => '',
        'password'     => '',
        'from_address' => '',
        'from_name'    => 'UniVote',
        'cafile'       => '',      // only if PHP cannot find its certificate bundle
    ],
    'db'       => [
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'name'     => 'univote',
        'user'     => 'root',
        'password' => '',
    ],
];

// The tests point UNIVOTE_CONFIG at their own file so they never use real settings.
$local = getenv('UNIVOTE_CONFIG') ?: __DIR__ . '/local.php';

return is_file($local) ? array_replace_recursive($config, require $local) : $config;
