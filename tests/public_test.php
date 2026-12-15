<?php

// Voting codes as PDF slips and Excel, the code email, and public voting without a register
// (one vote per device, or one per confirmed email address). Uses a fake mail server.
// Usage: php tests/public_test.php

declare(strict_types=1);

use App\Core\CodeMail;
use App\Core\VotingCode;

require __DIR__ . '/helpers.php';

$run = bin2hex(random_bytes(4));
$email = "public-{$run}@example.test";

try {
    $smtpPort = random_int(20000, 24999);
    start(['tests/fake_smtp.php', (string) $smtpPort, $dir], $smtpPort);
    $mail = ['host' => '127.0.0.1', 'port' => $smtpPort, 'encryption' => 'none', 'username' => '', 'password' => '',
        'from_address' => 'vote@example.test', 'from_name' => 'UniVote', 'cafile' => ''];
    $app = startApp(['mail' => $mail]);
    $inbox = function () use ($dir): array {
        $messages = [];
        foreach (glob("{$dir}/*.json") as $file) {
            $messages[] = json_decode(file_get_contents($file), true);
            unlink($file);
        }

        return $messages;
    };

    [$owner, $token] = signUp($app, $email);
    // With email set up, a new account confirms its address first; that is tested elsewhere.
    $pdo->prepare('UPDATE users SET email_verified_at = NOW() WHERE email = ?')->execute([$email]);
    $inbox();
    $post = fn (string $path, array $data = []): array => $owner($path, ['_token' => $token] + $data);

    // --- Code documents --------------------------------------------------------------------------
    $election = basename($post('/elections', ['title' => "Guild {$run}", 'voter_instructions' => 'Help desk: Main Hall.'])['location']);
    $path = "/elections/{$election}";
    $post("{$path}/positions", ['title' => 'President']);
    $president = (int) value($pdo, 'SELECT id FROM positions WHERE election_id = ?', [$election]);
    $post("{$path}/positions/{$president}/candidates", ['name' => 'Ana']);
    $post("{$path}/voters", ['list' => "s1, Amina Nakato, , College of Science\ns2, Brian\ns3"]);

    $r = $post("{$path}/voters/codes", ['format' => 'pdf']);
    check('codes download as PDF slips', str_contains($r['body'], "\r\n\r\n%PDF-1.4")
        && str_contains($r['body'], '(Voter ID: s1)') && str_contains($r['body'], '(Amina Nakato)') && str_contains($r['body'], '/vote)')
        && str_contains($r['body'], 'Help desk: Main Hall.'));
    preg_match_all('/\(([A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4})\)/', $r['body'], $m);
    check('every slip has a working code', count($m[1]) === 3
        && (int) value($pdo, 'SELECT COUNT(*) FROM voters WHERE election_id = ? AND code_hash = ?', [$election, VotingCode::hash($m[1][0])]) === 1);

    $r = $post("{$path}/voters/codes", ['format' => 'xlsx', 'replace' => '1']);
    $file = "{$dir}/codes.xlsx";
    file_put_contents($file, substr($r['body'], strpos($r['body'], "\r\n\r\n") + 4)); // the client keeps the headers
    $zip = new ZipArchive();
    $sheet = $zip->open($file) === true ? (string) $zip->getFromName('xl/worksheets/sheet1.xml') : '';
    check('codes download as an Excel workbook', str_starts_with((string) file_get_contents($file), 'PK') && str_contains($sheet, 'Voting code') && str_contains($sheet, 'College of Science'));
    preg_match('/<t xml:space="preserve">([A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4})<\/t>/', $sheet, $m);
    check('the Excel codes are the valid ones', isset($m[1])
        && (int) value($pdo, 'SELECT COUNT(*) FROM voters WHERE election_id = ? AND code_hash = ?', [$election, VotingCode::hash($m[1])]) === 1);
    $r = $post("{$path}/voters/codes", ['format' => 'csv', 'replace' => '1']);
    check('CSV is still available', str_contains($r['body'], 'identifier,name,voting_code'));

    $body = CodeMail::body(['title' => 'Guild', 'starts_at' => '2027-01-10 08:00:00', 'ends_at' => null, 'timezone' => 'Africa/Kampala',
        'voter_instructions' => 'Help desk: Main Hall.'], ['name' => 'Amina', 'identifier' => 's1'], 'Gulu University', 'https://vote.example', 'ABCD-EFGH-JKLM-NPQR');
    check('the code email has the link, times, steps and instructions', str_contains($body, 'Vote here: https://vote.example/vote')
        && str_contains($body, 'Your voter ID: s1') && str_contains($body, 'Opens Jan 10, 2027') && str_contains($body, 'How to vote')
        && str_contains($body, '2. Enter your voter ID and this voting code.') && str_contains($body, 'Help desk: Main Hall.'));
    $post("{$path}/voters", ['list' => "s4, Cid, cid-{$run}@example.test"]);
    $post("{$path}/voters/email");
    $sent = $inbox();
    check('a bulk code email carries the steps and instructions', count($sent) === 1 && str_contains($sent[0]['body'], 'How to vote')
        && str_contains($sent[0]['body'], 'Help desk: Main Hall.') && str_contains($sent[0]['body'], 'Your voter ID: s4'));

    // --- Public voting, one vote per device ----------------------------------------------------------
    $page = $owner('/elections/new?type=public')['body'];
    check("the pageant type starts as public voting", str_contains($page, "Pageant or people&#039;s choice award") && preg_match('/id="access-public_device"[^>]*checked/', $page));
    $show = basename($post('/elections', ['title' => "Miss Campus {$run}", 'type' => 'public', 'access' => 'public_device',
        'add_suggested' => '1', 'live_results' => '1', 'public_ip_limit' => '3'])['location']);
    $spath = "/elections/{$show}";
    $slug = (string) value($pdo, 'SELECT public_slug FROM elections WHERE id = ?', [$show]);
    $choice = (int) value($pdo, 'SELECT id FROM positions WHERE election_id = ?', [$show]);
    foreach (['Grace', 'Joy', 'Ruth'] as $name) {
        $post("{$spath}/positions/{$choice}/candidates", ['name' => $name]);
    }
    $page = $owner($spath)['body'];
    check('the election page shows the public link', str_contains($page, "/v/{$slug}") && str_contains($page, 'Copy link'));
    check('public voting needs no register or codes', str_contains($page, '2 of 4 steps done') && !str_contains($page, 'Add voters and generate'));

    $visitor = client($app);
    check('before opening, the link says voting has not started', str_contains($visitor("/v/{$slug}")['body'], 'Voting has not opened yet'));
    $post("{$spath}/open");
    check('a public election opens without voters', value($pdo, 'SELECT status FROM elections WHERE id = ?', [$show]) === 'open');

    $grace = (string) value($pdo, "SELECT id FROM candidates WHERE position_id = ? AND name = 'Grace'", [$choice]);
    $joy = (string) value($pdo, "SELECT id FROM candidates WHERE position_id = ? AND name = 'Joy'", [$choice]);
    $voteFrom = function (string $candidate) use ($app, $slug, $choice): array {
        $device = client($app);
        $page = $device("/v/{$slug}");

        return [$device, $page, $device("/v/{$slug}/cast", ['_token' => $page['token'], 'choice' => [$choice => $candidate]])];
    };
    [$phone, $page, $r] = $voteFrom($grace);
    check('anyone with the link sees the ballot', str_contains($page['body'], 'Grace') && str_contains($page['body'], "v/{$slug}/review"));
    check('and can vote', str_contains($r['body'], 'your vote is recorded'));
    $again = $phone("/v/{$slug}");
    check('the same device is told it has voted', str_contains($again['body'], 'already voted from this device'));
    $r = $phone("/v/{$slug}/cast", ['_token' => $page['token'], 'choice' => [$choice => $grace]]);
    check('and cannot vote again', str_contains($r['body'], 'already voted') && (int) value($pdo, 'SELECT COUNT(*) FROM ballots WHERE election_id = ?', [$show]) === 1);
    [, , $r] = $voteFrom($joy);
    [, , $r] = $voteFrom($joy);
    check('other devices can vote', (int) value($pdo, 'SELECT COUNT(*) FROM ballots WHERE election_id = ?', [$show]) === 3);
    [, , $r] = $voteFrom($joy);
    check('the limit per network address applies', $r['status'] === 429 && (int) value($pdo, 'SELECT COUNT(*) FROM ballots WHERE election_id = ?', [$show]) === 3);
    check('no device is linked to a ballot', (int) value($pdo, 'SELECT COUNT(*) FROM public_devices WHERE election_id = ?', [$show]) === 3);

    $page = $owner("{$spath}/results")['body'];
    check('live results count public votes', str_contains($page, 'Votes cast') && str_contains($page, 'one per device'));
    $post("{$spath}/close");
    $page = $owner("{$spath}/results")['body'];
    check('final results show the public votes', str_contains($page, 'votes cast by the public') && preg_match('/Joy<\/strong>\s*<span[^>]*>Elected/', $page) === 1);
    check('after closing the link says so', str_contains(client($app)("/v/{$slug}")['body'], 'Voting has closed'));
    $registerSlug = (string) value($pdo, 'SELECT public_slug FROM elections WHERE id = ?', [$election]);
    check('a register election has no public page', client($app)("/v/{$registerSlug}")['status'] === 404);

    // --- Public voting, one vote per confirmed email address -----------------------------------------
    $award = basename($post('/elections', ['title' => "Awards {$run}", 'type' => 'public', 'access' => 'public_email', 'add_suggested' => '1'])['location']);
    $apath = "/elections/{$award}";
    $aslug = (string) value($pdo, 'SELECT public_slug FROM elections WHERE id = ?', [$award]);
    $best = (int) value($pdo, 'SELECT id FROM positions WHERE election_id = ?', [$award]);
    $post("{$apath}/positions/{$best}/candidates", ['name' => 'Band A']);
    $post("{$apath}/open");
    $fan = client($app);
    $page = $fan("/v/{$aslug}");
    check('the email option asks for an address', str_contains($page['body'], 'Email me a voting code'));
    $r = $fan("/v/{$aslug}/email", ['_token' => $page['token'], 'email' => "Fan-{$run}@Example.test"]);
    $messages = $inbox();
    preg_match('/code: ([A-Z0-9-]{19})/', $messages[0]['body'] ?? '', $m);
    check('a code is emailed to the address', count($messages) === 1 && isset($m[1]) && str_contains($r['location'], 'vote?identifier='));
    $codePage = $fan('/vote?identifier=' . rawurlencode("fan-{$run}@example.test"));
    check('the code page has the address filled in', str_contains($codePage['body'], "value=\"fan-{$run}@example.test\""));
    $fan('/vote', ['_token' => $codePage['token'], 'identifier' => "fan-{$run}@example.test", 'code' => $m[1]]);
    $r = $fan('/vote/cast', ['_token' => $codePage['token'], 'choice' => [$best => (string) value($pdo, 'SELECT id FROM candidates WHERE position_id = ?', [$best])]]);
    check('the address can vote with its code', str_ends_with($r['location'], '/vote/done'));
    $other = client($app);
    $page = $other("/v/{$aslug}");
    $r = $other("/v/{$aslug}/email", ['_token' => $page['token'], 'email' => "fan-{$run}@example.test"]);
    check('an address that has voted cannot get another code', $r['status'] === 409 && $inbox() === []);
    $plainEmail = "public-plain-{$run}@example.test";
    [$plain, $plainToken] = signUp($base, $plainEmail); // the shared test server has no email
    $r = $plain('/elections', ['_token' => $plainToken, 'title' => 'No mail', 'access' => 'public_email']);
    check('without email set up, the email option is refused', $r['status'] === 422 && str_contains($r['body'], 'Email is not set up'));
} finally {
    removeOrganization($pdo, $email);
    removeOrganization($pdo, "public-plain-{$run}@example.test");
}

finish();
