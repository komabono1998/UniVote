<?php

// Live results while voting: shown in steps of several ballots, switched off per election, final after closing.
// Usage: php tests/live_test.php

declare(strict_types=1);

require __DIR__ . '/helpers.php';

$run = bin2hex(random_bytes(4));
$email = "live-{$run}@example.test";
$other = "live-other-{$run}@example.test";

try {
    $app = startApp(['live_results_every' => 2]);
    [$owner, $token] = signUp($app, $email);
    $post = fn (string $path, array $data = []): array => $owner($path, ['_token' => $token] + $data);

    $election = basename($post('/elections', ['title' => "Live {$run}", 'live_results' => '1'])['location']);
    $path = "/elections/{$election}";
    $post("{$path}/positions", ['title' => 'Chair']);
    $position = (int) value($pdo, 'SELECT id FROM positions WHERE election_id = ?', [$election]);
    $post("{$path}/positions/{$position}/candidates", ['name' => 'Ana']);
    $post("{$path}/positions/{$position}/candidates", ['name' => 'Ben']);
    $ana = (int) value($pdo, "SELECT id FROM candidates WHERE position_id = ? AND name = 'Ana'", [$position]);
    $post("{$path}/voters", ['list' => "p1\np2\np3\np4\np5"]);
    preg_match_all('/^"?(p\d)"?,[^,]*,([A-Z0-9-]{19})/m', $post("{$path}/voters/codes")['body'], $m);
    $codes = array_combine($m[1], $m[2]);

    check('no results while the election is a draft', $owner("{$path}/results")['status'] === 409);
    $post("{$path}/open");

    $vote = function (string $id) use ($app, $codes, $position, $ana): void {
        $voter = client($app);
        $token = $voter('/vote')['token'];
        $voter('/vote', ['_token' => $token, 'identifier' => $id, 'code' => $codes[$id]]);
        $voter('/vote/cast', ['_token' => $token, 'choice' => [$position => (string) $ana]]);
    };
    $live = fn (): array => $owner("{$path}/results");
    $votesFor = function (string $body): ?int {
        return preg_match('/Ana<\/strong>.*?(\d+) · /s', $body, $found) ? (int) $found[1] : null;
    };

    $r = $live();
    check('the live page opens while voting', $r['status'] === 200 && str_contains($r['body'], 'Live results') && str_contains($r['body'], 'live.js'));
    check('before the first step there is no count', str_contains($r['body'], 'appears after the first 2 ballots'));

    $vote('p1');
    check('one ballot does not show yet', $votesFor($live()['body']) === null && str_contains($live()['body'], '1 of 5 voters have voted'));
    $vote('p2');
    check('the count appears after 2 ballots', $votesFor($live()['body']) === 2);
    $vote('p3');
    check('a third ballot does not move the count', $votesFor($live()['body']) === 2 && str_contains($live()['body'], 'of 3 cast so far'));
    $vote('p4');
    check('the fourth moves it on', $votesFor($live()['body']) === 4);

    $part = $owner("{$path}/results?part=live");
    check('the refresh request returns only the changing part', $part['status'] === 200 && !str_contains($part['body'], '<html') && $votesFor($part['body']) === 4);
    check('no results file while open', $owner("{$path}/results.csv")['status'] === 409);
    [$stranger] = signUp($app, $other);
    check('another organisation cannot see the live count', $stranger("{$path}/results")['status'] === 404);
    check('live results show on the dashboard and election page', str_contains($owner('/dashboard')['body'], 'Live results')
        && str_contains($owner($path)['body'], 'Live results'));

    $post("{$path}/close");
    check('after closing, the refresh request says so', str_contains($owner("{$path}/results?part=live")['body'], 'data-closed="1"'));
    $r = $live();
    check('after closing, final results show every ballot', str_contains($r['body'], 'Final results') && $votesFor($r['body']) === 4);

    // An election with live results switched off.
    $quiet = basename($post('/elections', ['title' => "Quiet {$run}"])['location']);
    check('the switch can be left off', (int) value($pdo, 'SELECT live_results FROM elections WHERE id = ?', [$quiet]) === 0);
    $pdo->prepare("UPDATE elections SET status = 'open' WHERE id = ?")->execute([$quiet]);
    $r = $owner("/elections/{$quiet}/results");
    check('switched off, the live page says so', $r['status'] === 409 && str_contains($r['body'], 'switched off'));
    check('switched off, no live link on the election page', !str_contains($owner("/elections/{$quiet}")['body'], 'Live results'));
} finally {
    removeOrganization($pdo, $email);
    removeOrganization($pdo, $other);
}

finish();
