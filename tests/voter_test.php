<?php

// End-to-end check of voter import and voting codes.
// Usage: php tests/voter_test.php

declare(strict_types=1);

use App\Core\VotingCode;

require __DIR__ . '/helpers.php';

$run = bin2hex(random_bytes(4));
$emails = ['a' => "va-{$run}@example.test", 'b' => "vb-{$run}@example.test"];
$upload = tempnam(sys_get_temp_dir(), 'voters');

/** @return array<string, string> identifier => code, from a downloaded CSV response */
function codesFrom(string $response): array
{
    $csv = substr($response, strpos($response, "\r\n\r\n") + 4);
    $codes = [];
    foreach (array_slice(explode("\n", trim($csv)), 1) as $line) {
        [$identifier, , $code] = str_getcsv($line, ',', '"', '');
        $codes[$identifier] = $code;
    }

    return $codes;
}

try {
    [$a, $tokenA] = signUp($base, $emails['a']);
    [$b, $tokenB] = signUp($base, $emails['b']);

    $r = $a('/elections', ['_token' => $tokenA, 'title' => 'Voter test']);
    $election = basename($r['location']);
    $path = "/elections/{$election}/voters";
    $count = fn (): int => (int) value($pdo, 'SELECT COUNT(*) FROM voters WHERE election_id = ?', [$election]);

    check('voter page loads', $a($path)['status'] === 200);

    $a($path, ['_token' => $tokenA, 'list' => "identifier,name\n001, Alex Cruz\n002,\"Reyes, Sam\"\n\n003\n=1+1,Formula\n001, Again"]);
    check('pasted list is imported, header and duplicate skipped', $count() === 4);
    check('quoted names keep their commas', value($pdo, "SELECT name FROM voters WHERE election_id = ? AND identifier = '002'", [$election]) === 'Reyes, Sam');

    $r = $a($path, ['_token' => $tokenA, 'list' => "004,Fine\n,No identifier"]);
    check('a bad line rejects the whole import', $r['status'] === 422 && str_contains($r['body'], 'Line 2') && $count() === 4);

    // Windows-1252 bytes, as Excel on Windows can save them.
    file_put_contents($upload, "005,Jos\xE9 Pe\xF1a\r\n");
    $a($path, ['_token' => $tokenA, 'file' => new CURLFile($upload, 'text/csv', 'voters.csv')]);
    check('CSV upload is imported as UTF-8', value($pdo, "SELECT name FROM voters WHERE election_id = ? AND identifier = '005'", [$election]) === 'José Peña');

    $r = $a("{$path}/codes", ['_token' => $tokenA]);
    $codes = codesFrom($r['body']);
    check('codes download as CSV', $r['status'] === 200 && str_contains($r['body'], 'text/csv') && count($codes) === 5);
    check('formulas are neutralised in the CSV', isset($codes["'=1+1"]));
    check('codes are unique and well formed', count(array_unique($codes)) === 5
        && preg_match('/^([2-9A-HJKMNP-Z]{4}-){3}[2-9A-HJKMNP-Z]{4}$/', $codes['001']) === 1);

    $hashOf = fn (string $identifier): ?string => value($pdo, 'SELECT code_hash FROM voters WHERE election_id = ? AND identifier = ?', [$election, $identifier]);
    check('only the hash is stored', $hashOf('001') === VotingCode::hash($codes['001']));
    check('typing without dashes or capitals still matches', $hashOf('001') === VotingCode::hash(strtolower(str_replace('-', ' ', $codes['001']))));

    $r = $a("{$path}/codes", ['_token' => $tokenA]);
    check('generating again leaves issued codes alone', $r['status'] === 303 && $hashOf('001') === VotingCode::hash($codes['001']));

    $voter = value($pdo, "SELECT id FROM voters WHERE election_id = ? AND identifier = '001'", [$election]);
    $r = $a("{$path}/{$voter}/code", ['_token' => $tokenA]);
    preg_match('/class="code-display">([A-Z0-9-]+)</', $r['body'], $m);
    check('a single code can be replaced', isset($m[1]) && $hashOf('001') === VotingCode::hash($m[1]) && $m[1] !== $codes['001']);

    // A voter who has voted keeps their code and is left out of replacements.
    $pdo->prepare("UPDATE voters SET has_voted = 1 WHERE election_id = ? AND identifier = '002'")->execute([$election]);
    $voted = value($pdo, "SELECT id FROM voters WHERE election_id = ? AND identifier = '002'", [$election]);
    $before = $hashOf('002');
    check('no new code after voting', $a("{$path}/{$voted}/code", ['_token' => $tokenA])['status'] === 409);
    $replaced = codesFrom($a("{$path}/codes", ['_token' => $tokenA, 'replace' => '1'])['body']);
    check('replace all skips voters who voted', count($replaced) === 4 && !isset($replaced['002']) && $hashOf('002') === $before);

    check('other organization cannot see the list', $b($path)['status'] === 404);
    foreach (['', '/codes', '/delete-all', "/{$voter}/code", "/{$voter}/delete"] as $suffix) {
        check("other organization cannot post to voters{$suffix}", $b($path . $suffix, ['_token' => $tokenB, 'list' => 'x'])['status'] === 404);
    }
    $own = basename($b('/elections', ['_token' => $tokenB, 'title' => 'Mine'])['location']);
    check('voter cannot be reached through another election', $b("/elections/{$own}/voters/{$voter}/code", ['_token' => $tokenB])['status'] === 404);

    $pdo->prepare("UPDATE elections SET status = 'open' WHERE id = ?")->execute([$election]);
    check('open election: list is locked', $a($path, ['_token' => $tokenA, 'list' => '009'])['status'] === 409
        && $a("{$path}/{$voter}/delete", ['_token' => $tokenA])['status'] === 409
        && $a("{$path}/delete-all", ['_token' => $tokenA])['status'] === 409);
    check('open election: a lost code can be replaced', $a("{$path}/{$voter}/code", ['_token' => $tokenA])['status'] === 200);
    $pdo->prepare("UPDATE elections SET status = 'closed' WHERE id = ?")->execute([$election]);
    check('closed election: no codes', $a("{$path}/codes", ['_token' => $tokenA])['status'] === 409);
    $pdo->prepare("UPDATE elections SET status = 'draft' WHERE id = ?")->execute([$election]);

    $a("{$path}/{$voter}/delete", ['_token' => $tokenA]);
    check('a voter can be removed', $count() === 4);
    $a("{$path}/delete-all", ['_token' => $tokenA]);
    check('the list can be cleared', $count() === 0);
} finally {
    unlink($upload);
    foreach ($emails as $email) {
        removeOrganization($pdo, $email);
    }
}

finish();
