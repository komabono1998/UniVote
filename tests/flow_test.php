<?php

// Every step of setting up and running an election points to the next one.
// Usage: php tests/flow_test.php

declare(strict_types=1);

require __DIR__ . '/helpers.php';

$run = bin2hex(random_bytes(4));
$email = "flow-{$run}@example.test";

try {
    [$owner, $token] = signUp($base, $email);
    $post = fn (string $path, array $data = []): array => $owner($path, ['_token' => $token] + $data);
    // The page an action leads to, with its message and next-step button.
    $follow = fn (array $r): string => $owner(parse_url($r['location'], PHP_URL_PATH) . (parse_url($r['location'], PHP_URL_QUERY) ? '?' . parse_url($r['location'], PHP_URL_QUERY) : ''))['body'];
    $button = fn (string $page): ?string => preg_match('/class="btn btn-sm btn-success fw-semibold flash-next" href="([^"]+)">([^<]+) →/', $page, $m)
        ? html_entity_decode($m[2]) . ' @ ' . html_entity_decode($m[1]) : null;

    $r = $post('/elections', ['title' => "Flow {$run}", 'type' => 'general', 'live_results' => '1']);
    $election = basename($r['location']);
    $path = "/elections/{$election}";
    $page = $follow($r);
    check('a new election points to adding a position', $button($page) === 'Next: add a position @ ' . \App\Core\View::url("elections/{$election}#ballot"));
    check('pages load the guide script', str_contains($page, 'assets/app.js'));

    $r = $post("{$path}/positions", ['title' => 'Chair']);
    $position = (int) value($pdo, 'SELECT id FROM positions WHERE election_id = ?', [$election]);
    check('adding a position opens its candidate form', str_contains($r['location'], "?add={$position}#position-{$position}"));
    $page = $follow($r);
    check('the candidate form is open and ready', preg_match('/<details class="confirm" open data-autofocus>\s*<summary>\+ Add a candidate/', $page) === 1);
    check('and the next step names that position', str_contains((string) $button($page), 'Next: candidates for Chair'));
    check('what stops opening links to where to fix it', str_contains($page, 'href="' . \App\Core\View::e(\App\Core\View::url("elections/{$election}?add={$position}#position-{$position}")) . '">Add a candidate for &quot;Chair&quot;.'));

    $r = $post("{$path}/positions/{$position}/candidates", ['name' => 'Ana']);
    check('after a candidate the form stays open for the next one', str_contains($r['location'], "?add={$position}"));
    check('and the next step is the voter register', str_contains((string) $button($follow($r)), "Next: import voters @ " . \App\Core\View::url("elections/{$election}/voters#add-voters")));

    $page = $owner("{$path}/voters")['body'];
    check('the voters page says what is next', str_contains($page, "What's next:</strong> import voters"));
    $r = $post("{$path}/voters", ['list' => "v1\nv2"]);
    check('after importing, the next step is the codes', str_contains((string) $button($follow($r)), 'Next: issue voting codes'));
    $page = $owner("{$path}/voters")['body'];
    check('without email, the codes step lands on the download', str_contains($page, 'id="codes" data-focus="#download-codes-button"'));
    check('the download refreshes the page afterwards', str_contains($page, 'data-reload-after="2500"'));

    $post("{$path}/voters/codes");
    $page = $owner("{$path}/voters")['body'];
    check('with codes issued, the next step is opening', str_contains($page, "What's next:</strong> review and open voting"));

    $r = $post("{$path}/open");
    $page = $follow($r);
    check('after opening, the next step is the live results', str_contains($page, 'The election is open') && str_contains((string) $button($page), "Watch live results @ " . \App\Core\View::url("elections/{$election}/results")));
    $r = $post("{$path}/close");
    check('after closing, the next step is the results', str_contains((string) $button($follow($r)), 'View the results'));
} finally {
    removeOrganization($pdo, $email);
}

finish();
