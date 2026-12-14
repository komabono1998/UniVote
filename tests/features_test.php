<?php

// Pausing elections, single voters (add, edit, search) and candidate profiles (manifesto, photo).
// Usage: php tests/features_test.php

declare(strict_types=1);

require __DIR__ . '/helpers.php';

$run = bin2hex(random_bytes(4));
$email = "feat-{$run}@example.test";
$photoFile = "{$dir}/photo.png";
// A 2x2 PNG, so the test does not need GD.
file_put_contents($photoFile, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAFklEQVQI12P4z8DAwMDAxMDAwMDAAAANHQEDasKb6QAAAABJRU5ErkJggg=='));
file_put_contents("{$dir}/fake.png", "not an image\n");

try {
    [$owner, $token] = signUp($base, $email);
    $post = fn (string $path, array $data = []): array => $owner($path, ['_token' => $token] + $data);
    $election = basename($post('/elections', ['title' => "Features {$run}"])['location']);
    $path = "/elections/{$election}";
    $status = fn (): string => value($pdo, 'SELECT status FROM elections WHERE id = ?', [$election]);

    // Candidate profiles
    $post("{$path}/positions", ['title' => 'Chair']);
    $position = (int) value($pdo, 'SELECT id FROM positions WHERE election_id = ?', [$election]);
    $post("{$path}/positions/{$position}/candidates", [
        'name' => 'Robin', 'manifesto' => "Line one\nLine two", 'photo' => new CURLFile($photoFile, 'image/png', 'robin.png'),
    ]);
    $robin = $pdo->query("SELECT id, manifesto, photo FROM candidates WHERE position_id = {$position} AND name = 'Robin'")->fetch();
    check('manifesto is saved', $robin['manifesto'] === "Line one\nLine two");
    check('photo is stored under a random name', is_string($robin['photo']) && preg_match('/^[a-f0-9]{32}\.png$/', $robin['photo']) === 1
        && is_file(dirname(__DIR__) . "/storage/uploads/{$robin['photo']}"));

    $r = client($base)("/photos/{$robin['photo']}");
    check('photo is served as an image', $r['status'] === 200 && preg_match('/^Content-Type: image\/png/mi', $r['body']) === 1);
    check('unknown or odd photo names are not found', client($base)('/photos/' . str_repeat('a', 32) . '.png')['status'] === 404
        && client($base)('/photos/..%2Fconfig%2Fconfig.php')['status'] === 404);

    $r = $post("{$path}/positions/{$position}/candidates", ['name' => 'Fake', 'photo' => new CURLFile("{$dir}/fake.png", 'image/png', 'fake.png')]);
    check('a file that is not an image is refused', (int) value($pdo, "SELECT COUNT(*) FROM candidates WHERE position_id = ? AND name = 'Fake'", [$position]) === 0
        && str_contains($owner($path)['body'], 'Use a JPEG, PNG or WebP photo.'));

    $post("{$path}/positions/{$position}/candidates", ['name' => 'Kim', 'photo' => new CURLFile($photoFile, 'image/png', 'kim.png')]);
    $kim = $pdo->query("SELECT id, photo FROM candidates WHERE position_id = {$position} AND name = 'Kim'")->fetch();
    $post("{$path}/positions/{$position}/candidates/{$kim['id']}", ['name' => 'Kim', 'remove_photo' => '1']);
    check('removing a photo deletes the file', value($pdo, 'SELECT photo FROM candidates WHERE id = ?', [$kim['id']]) === null
        && !is_file(dirname(__DIR__) . "/storage/uploads/{$kim['photo']}"));

    $post("{$path}/positions/{$position}/candidates", ['name' => 'Temp', 'photo' => new CURLFile($photoFile, 'image/png', 't.png')]);
    $temp = $pdo->query("SELECT id, photo FROM candidates WHERE position_id = {$position} AND name = 'Temp'")->fetch();
    $post("{$path}/positions/{$position}/candidates/{$temp['id']}/delete");
    check('deleting a candidate deletes their photo', !is_file(dirname(__DIR__) . "/storage/uploads/{$temp['photo']}"));

    // Single voters
    $post("{$path}/voters/add", ['identifier' => 'S-1', 'name' => 'Sam Lee', 'email' => 'sam@example.test']);
    $post("{$path}/voters/add", ['identifier' => '50%_off', 'name' => 'Literal']);
    $post("{$path}/voters/add", ['identifier' => 'S-1', 'name' => 'Duplicate']);
    $post("{$path}/voters/add", ['identifier' => 'S-2', 'email' => 'not-an-email']);
    check('one voter can be added', (int) value($pdo, 'SELECT COUNT(*) FROM voters WHERE election_id = ?', [$election]) === 2);
    check('a duplicate or invalid voter is refused', str_contains($owner("{$path}/voters")['body'], 'already on the list')
        || (int) value($pdo, "SELECT COUNT(*) FROM voters WHERE election_id = ? AND identifier = 'S-2'", [$election]) === 0);

    $body = $owner("{$path}/voters?q=" . urlencode('lee'))['body'];
    check('search finds a voter by name', str_contains($body, 'S-1') && !str_contains($body, '50%_off'));
    $body = $owner("{$path}/voters?q=" . urlencode('%'))['body'];
    check('search treats % literally', str_contains($body, '50%_off') && !str_contains($body, '>S-1<'));

    $sam = (int) value($pdo, "SELECT id FROM voters WHERE election_id = ? AND identifier = 'S-1'", [$election]);
    check('edit form opens', $owner("{$path}/voters/{$sam}/edit")['status'] === 200);
    $post("{$path}/voters/{$sam}", ['identifier' => 'S-1b', 'name' => 'Sam Lee', 'email' => 'sam@example.test']);
    check('identifier can change in a draft', value($pdo, 'SELECT identifier FROM voters WHERE id = ?', [$sam]) === 'S-1b');
    $r = $post("{$path}/voters/{$sam}", ['identifier' => '50%_off', 'name' => 'x']);
    check('an identifier already used is refused', $r['status'] === 422 && value($pdo, 'SELECT identifier FROM voters WHERE id = ?', [$sam]) === 'S-1b');

    // Open, pause, resume, close
    $csv = $post("{$path}/voters/codes")['body'];
    preg_match_all('/^"?([^",\n]+)"?,[^,]*,([A-Z0-9-]{19})/m', $csv, $m);
    $codes = array_combine($m[1], $m[2]);
    $post("{$path}/open");
    check('election opens', $status() === 'open');

    $post("{$path}/voters/{$sam}", ['identifier' => 'CHANGED', 'name' => 'Samuel Lee', 'email' => 'samuel@example.test']);
    $row = $pdo->query("SELECT identifier, name, email FROM voters WHERE id = {$sam}")->fetch();
    check('name and email can be fixed while open, identifier cannot', $row === ['identifier' => 'S-1b', 'name' => 'Samuel Lee', 'email' => 'samuel@example.test']);
    check('voters cannot be added once open', $post("{$path}/voters/add", ['identifier' => 'late'])['status'] === 409);

    $voter = client($base);
    $voterToken = $voter('/vote')['token'];
    $r = $voter('/vote', ['_token' => $voterToken, 'identifier' => 'S-1b', 'code' => $codes['S-1b']]);
    check('a voter reaches the ballot', $r['status'] === 303);
    $ballot = $voter('/vote/ballot')['body'];
    check('the ballot shows the photo and manifesto', str_contains($ballot, "photos/{$robin['photo']}") && str_contains($ballot, 'Line two'));

    $post("{$path}/pause");
    check('election pauses', $status() === 'paused');
    $r = $voter('/vote/cast', ['_token' => $voterToken, 'choice' => [$position => (string) $robin['id']]]);
    check('no casting while paused', $r['status'] === 303 && (int) value($pdo, 'SELECT has_voted FROM voters WHERE id = ?', [$sam]) === 0);
    $fresh = client($base);
    $r = $fresh('/vote', ['_token' => $fresh('/vote')['token'], 'identifier' => 'S-1b', 'code' => $codes['S-1b']]);
    check('voters are told voting is paused', $r['status'] === 422 && str_contains($r['body'], 'paused'));
    check('a paused election cannot be paused again', $post("{$path}/pause")['status'] === 409);

    $post("{$path}/resume");
    check('election resumes', $status() === 'open');
    $voter('/vote', ['_token' => $voterToken, 'identifier' => 'S-1b', 'code' => $codes['S-1b']]);
    $voter('/vote/cast', ['_token' => $voter('/vote/ballot')['token'], 'choice' => [$position => (string) $robin['id']]]);
    check('voting works again after resuming', (int) value($pdo, 'SELECT has_voted FROM voters WHERE id = ?', [$sam]) === 1);

    $post("{$path}/pause");
    $post("{$path}/close");
    check('a paused election can be closed', $status() === 'closed');
    check('pausing is in the audit log', str_contains($owner('/audit')['body'], 'Election paused') && str_contains($owner('/audit')['body'], 'Election resumed'));
    check('voters cannot be edited after closing', $post("{$path}/voters/{$sam}", ['name' => 'x'])['status'] === 409);
    check('results show the candidate photo', str_contains($owner("{$path}/results")['body'], "photos/{$robin['photo']}"));
} finally {
    $photos = $pdo->prepare('SELECT c.photo FROM candidates c JOIN positions p ON p.id = c.position_id JOIN elections e ON e.id = p.election_id
        JOIN users u ON u.organization_id = e.organization_id WHERE u.email = ? AND c.photo IS NOT NULL');
    $photos->execute([$email]);
    foreach ($photos->fetchAll(PDO::FETCH_COLUMN) as $photo) {
        @unlink(dirname(__DIR__) . "/storage/uploads/{$photo}");
    }
    removeOrganization($pdo, $email);
}

finish();
