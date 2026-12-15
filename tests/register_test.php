<?php

// The voter register CSV: a template to fill in, a download of the list, and uploading either to add or update voters.
// Usage: php tests/register_test.php

declare(strict_types=1);

require __DIR__ . '/helpers.php';

$run = bin2hex(random_bytes(4));
$email = "register-{$run}@example.test";

try {
    [$owner, $token] = signUp($base, $email);
    $post = fn (string $path, array $data = []): array => $owner($path, ['_token' => $token] + $data);
    $election = basename($post('/elections', ['title' => "Guild {$run}", 'type' => 'student'])['location']);
    $path = "/elections/{$election}/voters";
    $body = fn (array $r): string => substr($r['body'], strpos($r['body'], "\r\n\r\n") + 4);
    $voter = fn (string $id): array|false => (function () use ($pdo, $election, $id) {
        $stmt = $pdo->prepare('SELECT v.name, v.email, v.code_emailed, g.name AS grp FROM voters v LEFT JOIN voter_groups g ON g.id = v.group_id
                               WHERE v.election_id = ? AND v.identifier = ?');
        $stmt->execute([$election, $id]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    })();

    $page = $owner($path)['body'];
    check('the voters page offers the template', str_contains($page, 'Download the CSV template') && !str_contains($page, 'Download register'));

    $r = $owner("{$path}/template");
    $template = $body($r);
    check('the template downloads as a CSV file', $r['status'] === 200 && str_contains($r['body'], 'Content-Type: text/csv')
        && preg_match('/filename="voter-register-template-guild-[0-9a-f]+-\d+\.csv"/', $r['body']));
    check('it has the columns and instructions', str_contains($template, "identifier,name,email,group\n")
        && str_contains($template, 'College / Faculty') && str_starts_with($template, "\xEF\xBB\xBF"));

    // Filled in as in Excel: the notes and header stay, rows are added, empty rows trail.
    $filled = $template . "2024-0001,Alex Cruz,alex@example.com,Science / Physics\n2024-0002,Bea Lim,,\n,,,\n";
    $r = $post($path, ['list' => $filled]);
    check('the filled-in template uploads', str_contains($owner($path)['body'], '2 voter(s) added.'));
    check('rows are stored with their groups', ($voter('2024-0001')['grp'] ?? null) === 'Physics' && $voter('2024-0002')['name'] === 'Bea Lim');

    // Download the register, change it, upload it again.
    $pdo->prepare('UPDATE voters SET code_emailed = 1 WHERE election_id = ?')->execute([$election]);
    $pdo->prepare("UPDATE voters SET identifier = '-5' WHERE election_id = ? AND identifier = '2024-0002'")->execute([$election]);
    $r = $owner("{$path}/export");
    $register = $body($r);
    check('the register downloads with every voter', $r['status'] === 200 && str_contains($register, "identifier,name,email,group\n")
        && str_contains($register, "2024-0001,\"Alex Cruz\",alex@example.com,\"Science / Physics\"\n") && substr_count($register, "\n") === 3);
    check('a value that looks like a formula is made safe', str_contains($register, "'-5,"));
    check('the voters page offers the download', str_contains($owner($path)['body'], 'Download register (CSV)'));

    $edited = str_replace(['Alex Cruz', 'alex@example.com'], ['Alex M. Cruz', 'alex.cruz@example.com'], $register)
        . "2024-0003,Cy Oduya,cy@example.com,Science / Chemistry\n";
    $post($path, ['list' => $edited]);
    $page = $owner($path)['body'];
    check('uploading again adds and updates', str_contains($page, '1 voter(s) added.') && str_contains($page, '1 already on the list were updated.')
        && str_contains($page, '1 already on the list had no changes.'));
    $alex = $voter('2024-0001');
    check('changed details replace the old ones', $alex['name'] === 'Alex M. Cruz' && $alex['email'] === 'alex.cruz@example.com');
    check('a new address can be sent the code again', (int) $alex['code_emailed'] === 0 && (int) $voter('-5')['code_emailed'] === 1);
    check('the safe marker is removed on the way back', $voter('-5') !== false && $voter("'-5") === false);

    $post($path, ['list' => "2024-0001,,,\n"]);
    check('empty cells keep what is there', $voter('2024-0001')['name'] === 'Alex M. Cruz' && ($voter('2024-0001')['grp'] ?? null) === 'Physics');

    check('a closed register can still be downloaded but not changed', (function () use ($pdo, $election, $owner, $post, $path, $voter): bool {
        $pdo->prepare("UPDATE elections SET status = 'closed' WHERE id = ?")->execute([$election]);
        $ok = $owner("{$path}/export")['status'] === 200;
        $post($path, ['list' => "2024-0001,Someone Else,,\n"]);

        return $ok && $voter('2024-0001')['name'] === 'Alex M. Cruz';
    })());

    $stranger = signUp($base, "register-other-{$run}@example.test")[0];
    check("another organization cannot download it", $stranger("{$path}/export")['status'] === 404 && $stranger("{$path}/template")['status'] === 404);
} finally {
    removeOrganization($pdo, $email);
    removeOrganization($pdo, "register-other-{$run}@example.test");
}

finish();
