<?php

// A form sent after its page expired goes back to that page with a message, and never to another site.
// Usage: php tests/expired_test.php

declare(strict_types=1);

require __DIR__ . '/helpers.php';

/** Posts with a stale token and the given Referer; returns [status, Location]. */
$stalePost = function (string $path, ?string $referer) use ($base): array {
    $curl = curl_init($base . $path);
    curl_setopt_array($curl, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query(['_token' => 'stale', 'email' => 'a@example.test', 'password' => 'x']),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_HTTPHEADER     => $referer === null ? [] : ["Referer: {$referer}"],
    ]);
    $response = (string) curl_exec($curl);
    preg_match('/^Location: (.*)$/mi', $response, $location);

    return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), trim($location[1] ?? '')];
};
$host = parse_url($base, PHP_URL_HOST) . ':' . parse_url($base, PHP_URL_PORT);

[$status, $location] = $stalePost('/login', "http://{$host}/login");
check('an expired login form goes back to the login page', $status === 303 && $location === '/login');
[$status, $location] = $stalePost('/elections/5/positions', "http://{$host}/elections/5?add=3");
check('the page keeps its address', $status === 303 && $location === '/elections/5?add=3');
check('without a referring page it is refused', $stalePost('/login', null)[0] === 403);
check('another site is never the target', $stalePost('/login', 'https://evil.example/login')[0] === 403);
check('"//other-site" is not followed', $stalePost('/login', "http://{$host}//evil.example/")[0] === 403
    && $stalePost('/login', "http://{$host}/\\evil.example/")[0] === 403);
check('only web addresses count', $stalePost('/login', "javascript://{$host}/x")[0] === 403);

// Like a browser: keep cookies, send the Referer, follow the redirect.
$jar = "{$dir}/expired-cookies.txt";
$curl = curl_init($base . '/login');
curl_setopt_array($curl, [CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_RETURNTRANSFER => true]);
curl_exec($curl);
curl_setopt_array($curl, [
    CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['_token' => 'stale', 'email' => 'x@example.test']),
    CURLOPT_HTTPHEADER => ["Referer: {$base}/login"], CURLOPT_FOLLOWLOCATION => true,
]);
$page = (string) curl_exec($curl);
check('the returned page explains what happened, with a fresh form', curl_getinfo($curl, CURLINFO_RESPONSE_CODE) === 200
    && str_contains($page, 'This page had expired, so nothing was sent.') && str_contains($page, 'name="_token"'));

finish();
