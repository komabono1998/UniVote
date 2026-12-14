<?php

// End-to-end check of election, position and candidate management.
// Usage: php tests/election_test.php

declare(strict_types=1);

require __DIR__ . '/helpers.php';

$run = bin2hex(random_bytes(4));
$emails = ['a' => "a-{$run}@example.test", 'b' => "b-{$run}@example.test"];

try {
    [$a, $tokenA] = signUp($base, $emails['a']);
    [$b, $tokenB] = signUp($base, $emails['b']);

    $details = ['_token' => $tokenA, 'title' => "Council {$run}", 'description' => '<script>x</script>', 'starts_at' => '', 'ends_at' => ''];

    $r = $a('/elections', ['title' => ''] + $details);
    check('empty title is rejected', $r['status'] === 422);

    $r = $a('/elections', ['starts_at' => '2027-03-02T10:00', 'ends_at' => '2027-03-01T10:00'] + $details);
    check('end before start is rejected', $r['status'] === 422);

    $r = $a('/elections', ['starts_at' => '2027-02-31T10:00'] + $details);
    check('impossible date is rejected', $r['status'] === 422);

    $r = $a('/elections', $details);
    check('election is created', $r['status'] === 303 && preg_match('#/elections/(\d+)$#', $r['location'], $m));
    $election = $m[1];

    $r = $a("/elections/{$election}");
    check('description is escaped', str_contains($r['body'], '&lt;script&gt;') && !str_contains($r['body'], '<script>x'));

    $a("/elections/{$election}", ['title' => "Renamed {$run}", 'starts_at' => '2027-03-01T08:00', 'ends_at' => '2027-03-01T17:00'] + $details);
    check('election is updated', value($pdo, 'SELECT CONCAT(title, " ", ends_at) FROM elections WHERE id = ?', [$election]) === "Renamed {$run} 2027-03-01 17:00:00");

    $a("/elections/{$election}/positions", ['_token' => $tokenA, 'title' => 'President']);
    $position = value($pdo, 'SELECT id FROM positions WHERE election_id = ?', [$election]);
    check('position is added', (bool) $position);
    $positionPath = "/elections/{$election}/positions/{$position}";

    $a("{$positionPath}/candidates", ['_token' => $tokenA, 'name' => 'Alex', 'description' => '']);
    $candidate = value($pdo, 'SELECT id FROM candidates WHERE position_id = ?', [$position]);
    check('candidate is added', (bool) $candidate);
    $candidatePath = "{$positionPath}/candidates/{$candidate}";

    $a($candidatePath, ['_token' => $tokenA, 'name' => 'Alex Cruz', 'description' => 'Grade 12']);
    check('candidate is updated', value($pdo, 'SELECT name FROM candidates WHERE id = ?', [$candidate]) === 'Alex Cruz');

    $a("{$positionPath}/candidates", ['_token' => $tokenA, 'name' => '  ']);
    check('blank candidate name is rejected', (int) value($pdo, 'SELECT COUNT(*) FROM candidates WHERE position_id = ?', [$position]) === 1);

    // Organization B must not be able to see or change anything of organization A.
    $attempt = ['_token' => $tokenB, 'title' => 'Hijack', 'name' => 'Hijack'];
    check('other organization cannot view', $b("/elections/{$election}")['status'] === 404);
    check('other organization cannot open the edit form', $b("/elections/{$election}/edit")['status'] === 404);
    foreach ([
        "/elections/{$election}", "/elections/{$election}/delete", "/elections/{$election}/positions",
        $positionPath, "{$positionPath}/delete", "{$positionPath}/candidates", $candidatePath, "{$candidatePath}/delete",
    ] as $path) {
        check("other organization cannot post to {$path}", $b($path, $attempt)['status'] === 404);
    }
    check('other dashboard does not list it', !str_contains($b('/dashboard')['body'], "Renamed {$run}"));

    // B cannot reach A's position by nesting it under B's own election either.
    $r = $b('/elections', ['_token' => $tokenB] + $details);
    $own = basename($r['location']);
    check('mismatched election and position is refused', $b("/elections/{$own}/positions/{$position}/delete", $attempt)['status'] === 404);
    check('data survived the attempts', value($pdo, 'SELECT name FROM candidates WHERE id = ?', [$candidate]) === 'Alex Cruz');

    // Once an election is no longer a draft it is locked.
    $pdo->prepare("UPDATE elections SET status = 'open' WHERE id = ?")->execute([$election]);
    check('open election cannot be edited', $a("/elections/{$election}", $details)['status'] === 409);
    check('open election cannot be deleted', $a("/elections/{$election}/delete", $details)['status'] === 409);
    check('candidates are locked', $a("{$candidatePath}/delete", $details)['status'] === 409);
    $pdo->prepare("UPDATE elections SET status = 'draft' WHERE id = ?")->execute([$election]);

    $a("{$candidatePath}/delete", ['_token' => $tokenA]);
    check('candidate is removed', value($pdo, 'SELECT COUNT(*) FROM candidates WHERE id = ?', [$candidate]) == 0);
    $a("{$positionPath}/delete", ['_token' => $tokenA]);
    check('position is deleted', value($pdo, 'SELECT COUNT(*) FROM positions WHERE id = ?', [$position]) == 0);
    $a("/elections/{$election}/delete", ['_token' => $tokenA]);
    check('election is deleted', value($pdo, 'SELECT COUNT(*) FROM elections WHERE id = ?', [$election]) == 0);
} finally {
    foreach ($emails as $email) {
        removeOrganization($pdo, $email);
    }
}

finish();
