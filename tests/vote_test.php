<?php

// End-to-end check of opening, voting and closing.
// Usage: php tests/vote_test.php

declare(strict_types=1);

use App\Core\VotingCode;

require __DIR__ . '/helpers.php';

$run = bin2hex(random_bytes(4));
$emails = ['a' => "wa-{$run}@example.test", 'b' => "wb-{$run}@example.test"];

try {
    [$owner, $token] = signUp($base, $emails['a']);
    [$other, $otherToken] = signUp($base, $emails['b']);
    $post = fn (string $path, array $data = []): array => $owner($path, ['_token' => $token] + $data);

    $election = basename($post('/elections', ['title' => "Vote test {$run}", 'live_results' => '1'])['location']);
    $path = "/elections/{$election}";
    $status = fn (): string => value($pdo, 'SELECT status FROM elections WHERE id = ?', [$election]);

    $post("{$path}/open");
    check('cannot open without a ballot and voters', $status() === 'draft');

    $ids = [];
    foreach (['President' => ['Alex', 'Sam'], 'Secretary' => ['Jamie']] as $title => $names) {
        $post("{$path}/positions", ['title' => $title]);
        $position = (int) value($pdo, 'SELECT id FROM positions WHERE election_id = ? AND title = ?', [$election, $title]);
        foreach ($names as $name) {
            $post("{$path}/positions/{$position}/candidates", ['name' => $name]);
            $ids[$name] = (int) value($pdo, 'SELECT id FROM candidates WHERE position_id = ? AND name = ?', [$position, $name]);
        }
        $ids[$title] = $position;
    }
    $post("{$path}/voters", ['list' => "v1\nv2\nv3\nv4"]);
    $csv = $post("{$path}/voters/codes")['body'];
    preg_match_all('/^"?(v\d)"?,[^,]*,([A-Z0-9-]{19})/m', $csv, $m);
    $codes = array_combine($m[1], $m[2]);
    check('four codes issued', count($codes) === 4);

    /** Enters a code in a fresh browser and returns [client, token, response]. */
    $enter = function (string $code, ?string $identifier = null) use ($base, &$codes): array {
        $voter = client($base);
        $voterToken = $voter('/vote')['token'];
        $identifier ??= array_search(strtoupper($code), $codes, true) ?: 'nobody';

        return [$voter, $voterToken, $voter('/vote', ['_token' => $voterToken, 'identifier' => $identifier, 'code' => $code])];
    };

    [, , $r] = $enter($codes['v1']);
    check('no voting while draft', $r['status'] === 422 && str_contains($r['body'], 'not open yet'));

    check('other organization cannot open it', $other("{$path}/open", ['_token' => $otherToken])['status'] === 404);
    $post("{$path}/open");
    check('election opens', $status() === 'open');
    check('other organization cannot close it', $other("{$path}/close", ['_token' => $otherToken])['status'] === 404 && $status() === 'open');

    [, , $r] = $enter('AAAA-BBBB-CCCC-DDDD');
    check('wrong code is refused', $r['status'] === 422);
    [, , $r] = $enter($codes['v1'], 'v2');
    check("a code with someone else's voter ID is refused", $r['status'] === 422 && str_contains($r['body'], 'voter register'));
    [, , $r] = $enter($codes['v1'], 'not-on-the-list');
    check('a voter ID that is not on the register is refused', $r['status'] === 422);
    [, , $r] = $enter($codes['v1'], '');
    check('the voter ID is required', $r['status'] === 422 && str_contains($r['body'], 'voter ID'));
    [, , $r] = $enter($codes['v1'], ' V1 ');
    check('the voter ID ignores case and spaces', str_ends_with($r['location'], '/vote/ballot'));

    $pdo->prepare('UPDATE elections SET starts_at = NOW() + INTERVAL 2 DAY WHERE id = ?')->execute([$election]);
    [, , $r] = $enter($codes['v1']);
    check('no voting before the start time', str_contains($r['body'], 'not started'));
    $pdo->prepare('UPDATE elections SET starts_at = NULL, ends_at = NOW() - INTERVAL 2 DAY WHERE id = ?')->execute([$election]);
    [, , $r] = $enter($codes['v1']);
    check('no voting after the end time', str_contains($r['body'], 'has ended'));
    $pdo->prepare('UPDATE elections SET ends_at = NULL WHERE id = ?')->execute([$election]);

    [$voter, $voterToken, $r] = $enter(strtolower($codes['v1']));
    check('valid code reaches the ballot', str_ends_with($r['location'], '/vote/ballot'));
    $r = $voter('/vote/ballot');
    check('ballot lists the candidates', str_contains($r['body'], 'Alex') && str_contains($r['body'], 'Secretary'));

    $choice = ['_token' => $voterToken, "choice[{$ids['President']}]" => $ids['Alex'], "choice[{$ids['Secretary']}]" => 0];
    $r = $voter('/vote/review', ['_token' => $voterToken, "choice[{$ids['President']}]" => $ids['Alex']]);
    check('a skipped position is rejected', $r['status'] === 422);
    $r = $voter('/vote/cast', ["choice[{$ids['President']}]" => $ids['Jamie']] + $choice);
    check('a candidate from another position is rejected', $r['status'] === 422);
    $r = $voter('/vote/review', $choice);
    check('review shows the choices', $r['status'] === 200 && str_contains($r['body'], 'Alex') && str_contains($r['body'], 'Abstain'));

    $ballots = fn (): int => (int) value($pdo, 'SELECT COUNT(*) FROM ballots WHERE election_id = ?', [$election]);
    check('nothing is recorded before casting', $ballots() === 0);
    $r = $voter('/vote/cast', $choice);
    check('vote is cast', str_ends_with($r['location'], '/vote/done'));
    check('one ballot, abstention stores nothing', $ballots() === 1
        && (int) value($pdo, 'SELECT COUNT(*) FROM ballot_choices WHERE election_id = ?', [$election]) === 1);
    check('voter is marked as voted', (int) value($pdo, 'SELECT has_voted FROM voters WHERE code_hash = ?', [VotingCode::hash($codes['v1'])]) === 1);
    check('casting again does nothing', $voter('/vote/cast', $choice)['status'] === 303 && $ballots() === 1);
    [, , $r] = $enter($codes['v1']);
    check('used code is refused', str_contains($r['body'], 'already voted'));

    // The same code in two browsers, both casting at the same moment.
    $multi = curl_multi_init();
    $servers = [$base, startApp()];
    $handles = [];
    foreach ([0, 1] as $i) {
        $curl = curl_init();
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_HEADER => true]);
        curl_setopt($curl, CURLOPT_URL, "{$base}/vote");
        preg_match('/name="_token" value="([a-f0-9]+)"/', curl_exec($curl), $found);
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query(['_token' => $found[1], 'identifier' => 'v2', 'code' => $codes['v2']]));
        curl_exec($curl);
        // Entering a code keeps the CSRF token.
        curl_setopt($curl, CURLOPT_URL, "{$servers[$i]}/vote/cast");
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query(['_token' => $found[1]] + $choice));
        curl_multi_add_handle($multi, $curl);
        $handles[] = $curl;
    }
    do {
        curl_multi_exec($multi, $running);
        curl_multi_select($multi);
    } while ($running);
    $succeeded = count(array_filter($handles, fn ($h) => str_contains(curl_multi_getcontent($h), '/vote/done')));
    check('simultaneous casts count once', $succeeded === 1 && $ballots() === 2);

    // A replaced code ends the session that was using the old one.
    [$voter, $voterToken] = $enter($codes['v3']);
    $id = value($pdo, "SELECT id FROM voters WHERE election_id = ? AND identifier = 'v3'", [$election]);
    $post("{$path}/voters/{$id}/code");
    $r = $voter('/vote/cast', ['_token' => $voterToken] + $choice);
    check('replaced code cannot cast', str_ends_with($r['location'], '/vote') && $ballots() === 2);

    [$voter, $voterToken] = $enter($codes['v4']);
    check('turnout is shown to the organizer', str_contains($owner($path)['body'], '2 of 4'));
    $r = $owner("{$path}/results");
    check('while open, only a live count is shown, and none before 10 ballots', $r['status'] === 200
        && str_contains($r['body'], 'Live results') && str_contains($r['body'], 'appears after the first 10 ballots') && !str_contains($r['body'], 'Winning') && !str_contains($r['body'], 'Elected'));
    check('no results file while open', $owner("{$path}/results.csv")['status'] === 409);
    $post("{$path}/close");
    check('election closes', $status() === 'closed');
    $r = $voter('/vote/cast', ['_token' => $voterToken] + $choice);
    check('no casting after close', str_ends_with($r['location'], '/vote') && $ballots() === 2);
    $post("{$path}/open");
    check('a closed election cannot reopen', $status() === 'closed');
    check('a closed election cannot be deleted', $post("{$path}/delete")['status'] === 409);

    // Two ballots so far, both for Alex, both abstaining for Secretary.
    $csv = fn (): string => $owner("{$path}/results.csv")['body'];
    $r = $owner("{$path}/results");
    check('results show after close', $r['status'] === 200 && str_contains($r['body'], '2 of 4') && str_contains($r['body'], 'Elected'));
    $body = $csv();
    check('results CSV has the right counts', str_contains($body, 'President,Alex,2') && str_contains($body, 'President,Sam,0')
        && str_contains($body, 'President,Abstain,0') && str_contains($body, 'Secretary,Jamie,0') && str_contains($body, 'Secretary,Abstain,2'));
    check('matching totals raise no warning', !str_contains($r['body'], 'Check these results'));
    check('other organization cannot see results', $other("{$path}/results")['status'] === 404 && $other("{$path}/results.csv")['status'] === 404);

    // Ballots slipped straight into the database must be flagged, and a tie reported.
    foreach ([1, 2] as $i) {
        $ballot = random_bytes(16);
        $pdo->prepare('INSERT INTO ballots (id, election_id) VALUES (?, ?)')->execute([$ballot, $election]);
        $pdo->prepare('INSERT INTO ballot_choices VALUES (?, ?, ?, ?)')->execute([$ballot, $election, $ids['President'], $ids['Sam']]);
    }
    $r = $owner("{$path}/results");
    check('extra ballots raise a warning', str_contains($r['body'], 'Check these results'));
    check('a tie is reported', substr_count($r['body'], 'Tied: needs a decision') === 2);

    $log = $owner('/audit');
    check('audit log lists organizer actions', $log['status'] === 200 && str_contains($log['body'], 'Election opened')
        && str_contains($log['body'], 'Election closed') && str_contains($log['body'], 'Voter code reset'));
    check('audit log holds no voting actions', (int) value($pdo, "SELECT COUNT(*) FROM audit_log a JOIN users u ON u.organization_id = a.organization_id
        WHERE u.email = ? AND (a.action LIKE '%vote.%' OR a.action LIKE '%ballot%')", [$emails['a']]) === 0);
    check('audit log is private to the organization', !str_contains($other('/audit')['body'], 'Election opened'));
    check('audit log requires login', client($base)('/audit')['status'] === 303);
} finally {
    foreach ($emails as $email) {
        removeOrganization($pdo, $email);
    }
}

finish();
