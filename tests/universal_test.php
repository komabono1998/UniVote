<?php

// Election types, voter groups, positions for one group, several seats, motions, weighted votes and a quorum.
// Usage: php tests/universal_test.php

declare(strict_types=1);

require __DIR__ . '/helpers.php';

$run = bin2hex(random_bytes(4));
$email = "universal-{$run}@example.test";

try {
    [$owner, $token] = signUp($base, $email);
    $post = fn (string $path, array $data = []): array => $owner($path, ['_token' => $token] + $data);
    $id = fn (string $location): string => basename($location);
    $positionId = fn (string $election, string $title): int => (int) value($pdo, 'SELECT id FROM positions WHERE election_id = ? AND title = ?', [$election, $title]);

    // --- Types -------------------------------------------------------------------------------------
    $page = $owner('/elections/new')['body'];
    check('new election starts by choosing a type', str_contains($page, 'What kind of election is it?')
        && str_contains($page, 'Student or school') && str_contains($page, 'Association or AGM') && str_contains($page, 'Cooperative, SACCO or company'));
    $page = $owner('/elections/new?type=cooperative')['body'];
    check('a type fills in its defaults', str_contains($page, 'Cooperative, SACCO or company') && str_contains($page, 'Board of Directors (5 seats)')
        && preg_match('/id="weighted"[^>]*checked/', $page) && str_contains($page, 'value="50"'));

    $agm = $id($post('/elections', ['title' => "AGM {$run}", 'type' => 'association', 'add_suggested' => '1', 'quorum' => '50'])['location']);
    check('suggested positions and motions are added', (int) value($pdo, 'SELECT COUNT(*) FROM positions WHERE election_id = ?', [$agm]) === 7
        && value($pdo, "SELECT seats FROM positions WHERE election_id = ? AND title = 'Committee members'", [$agm]) == 3);
    $minutes = $positionId($agm, 'Adopt the minutes of the last AGM');
    check('a suggested motion gets Yes and No', value($pdo, "SELECT GROUP_CONCAT(name ORDER BY sort_order) FROM candidates WHERE position_id = ?", [$minutes]) === 'Yes,No'
        && value($pdo, 'SELECT kind FROM positions WHERE id = ?', [$minutes]) === 'motion');
    check('the quorum is saved', (int) value($pdo, 'SELECT quorum_percent FROM elections WHERE id = ?', [$agm]) === 50);
    check('a bad quorum is refused', $post('/elections', ['title' => 'Bad', 'type' => 'association', 'quorum' => '150'])['status'] === 422);
    $r = $post("/elections/{$agm}/positions/{$minutes}/candidates", ['name' => 'Maybe']);
    check("a motion's answers cannot be changed", (int) value($pdo, 'SELECT COUNT(*) FROM candidates WHERE position_id = ?', [$minutes]) === 2);

    // --- Groups ------------------------------------------------------------------------------------
    $uni = $id($post('/elections', ['title' => "Guild {$run}", 'type' => 'student', 'live_results' => '1'])['location']);
    $path = "/elections/{$uni}";
    check('no suggested positions unless asked', (int) value($pdo, 'SELECT COUNT(*) FROM positions WHERE election_id = ?', [$uni]) === 0);
    $page = $owner("{$path}/groups")['body'];
    check('the groups page uses the type\'s level names', str_contains($page, 'college, faculty, class'));

    $post("{$path}/groups", ['paths' => "College of Science / Physics / Year 1\nCollege of Science / Physics / Year 2\nCollege of Science / Chemistry\nCollege of Arts / History"]);
    $groups = fn (): int => (int) value($pdo, 'SELECT COUNT(*) FROM voter_groups WHERE election_id = ?', [$uni]);
    check('group paths create each level once', $groups() === 7
        && (int) value($pdo, "SELECT level FROM voter_groups WHERE election_id = ? AND name = 'Year 2'", [$uni]) === 3);
    $post("{$path}/groups", ['paths' => "college of science / physics"]);
    check('existing groups are matched without regard to case', $groups() === 7);
    $r = $post("{$path}/groups", ['paths' => 'A / B / C / D']);
    check('more than three levels is refused', $groups() === 7 && str_contains($owner("{$path}/groups")['body'], 'at most 3 levels'));

    $group = fn (string $name): int => (int) value($pdo, 'SELECT id FROM voter_groups WHERE election_id = ? AND name = ?', [$uni, $name]);
    $post("{$path}/groups/{$group('History')}", ['name' => 'History and Archaeology']);
    check('a group can be renamed', $group('History and Archaeology') > 0);
    $post("{$path}/groups/labels", ['label1' => 'College', 'label2' => 'School', 'label3' => 'Year']);
    check('level names can be changed', str_contains((string) value($pdo, 'SELECT group_labels FROM elections WHERE id = ?', [$uni]), 'School'));

    // --- Voters with groups and weights ------------------------------------------------------------
    $post("{$path}/voters", ['list' => "s1, Ann, , College of Science / Physics / Year 1\ns2, Ben, , College of Science / Physics / Year 2\n"
        . "s3, Cid, , College of Science / Chemistry\ns4, Dee, , College of Arts / History and Archaeology\ns5, Eve\ns6, Fay, , College of Music / Strings"]);
    check('voters are imported with their groups', (int) value($pdo, 'SELECT group_id FROM voters WHERE election_id = ? AND identifier = ?', [$uni, 's1']) === $group('Year 1')
        && value($pdo, 'SELECT group_id FROM voters WHERE election_id = ? AND identifier = ?', [$uni, 's5']) === null);
    check('importing creates missing groups', $group('Strings') > 0);
    $post("{$path}/voters", ['list' => 's6, Fay, , College of Arts / History and Archaeology']);
    check('importing again moves a voter to the new group', (int) value($pdo, 'SELECT group_id FROM voters WHERE election_id = ? AND identifier = ?', [$uni, 's6']) === $group('History and Archaeology'));
    $r = $post("{$path}/groups/{$group('Year 1')}/delete");
    check('a group with voters cannot be deleted', $group('Year 1') > 0);
    $post("{$path}/groups/{$group('Strings')}/delete");
    $post("{$path}/groups/{$group('College of Music')}/delete");
    check('an empty group can be deleted', $group('Strings') === 0 && $group('College of Music') === 0);
    $page = $owner("{$path}/voters?group={$group('College of Science')}")['body'];
    check('voters can be filtered by group, including groups under it', str_contains($page, 'Ann') && str_contains($page, 'Cid') && !str_contains($page, 'Dee'));

    // --- Positions ---------------------------------------------------------------------------------
    $post("{$path}/positions", ['title' => 'Guild President']);
    $post("{$path}/positions", ['title' => 'Committee', 'seats' => '2']);
    $post("{$path}/positions", ['title' => 'Science Rep', 'group_id' => (string) $group('College of Science')]);
    $post("{$path}/positions", ['title' => 'Raise the fee', 'kind' => 'motion', 'pass_rule' => 'two_thirds', 'description' => 'That the fee goes up.']);
    $post("{$path}/groups/positions", ['title' => 'School Rep', 'level' => '2', 'seats' => '1']);
    check('a position for every group of a level', (int) value($pdo, "SELECT COUNT(*) FROM positions WHERE election_id = ? AND title LIKE 'School Rep – %'", [$uni]) === 3);
    check('seats, group and motion settings are saved', (int) value($pdo, 'SELECT seats FROM positions WHERE id = ?', [$positionId($uni, 'Committee')]) === 2
        && (int) value($pdo, 'SELECT group_id FROM positions WHERE id = ?', [$positionId($uni, 'Science Rep')]) === $group('College of Science')
        && value($pdo, 'SELECT pass_rule FROM positions WHERE id = ?', [$positionId($uni, 'Raise the fee')]) === 'two_thirds');
    $r = $post("{$path}/groups/{$group('College of Science')}/delete");
    check('a group used by a position cannot be deleted', $group('College of Science') > 0);

    foreach (['Guild President' => ['Gil', 'Hal'], 'Committee' => ['Ivy', 'Jon', 'Kim'], 'Science Rep' => ['Lee', 'May'],
              'School Rep – Physics' => ['Ned'], 'School Rep – Chemistry' => ['Oli'], 'School Rep – History and Archaeology' => ['Pam']] as $title => $names) {
        foreach ($names as $name) {
            $post("{$path}/positions/{$positionId($uni, $title)}/candidates", ['name' => $name]);
        }
    }
    $page = $owner($path)['body'];
    check('the election page shows the settings', str_contains($page, '2 seats') && str_contains($page, 'Only College of Science')
        && str_contains($page, 'Needs two thirds Yes') && str_contains($page, 'Student or school'));

    preg_match_all('/^"?(s\d)"?,[^,]*,([A-Z0-9-]{19})/m', $post("{$path}/voters/codes")['body'], $m);
    $codes = array_combine($m[1], $m[2]);
    $post("{$path}/open");
    check('the election opens', value($pdo, 'SELECT status FROM elections WHERE id = ?', [$uni]) === 'open');

    // --- Voting ------------------------------------------------------------------------------------
    $candidate = fn (string $name): string => (string) value($pdo, 'SELECT c.id FROM candidates c JOIN positions p ON p.id = c.position_id WHERE p.election_id = ? AND c.name = ?', [$uni, $name]);
    $enter = function (string $voterId) use ($base, &$codes): array {
        $voter = client($base);
        $token = $voter('/vote')['token'];
        $voter('/vote', ['_token' => $token, 'identifier' => $voterId, 'code' => $codes[$voterId]]);

        return [$voter, $token];
    };
    $P = fn (string $title): int => $positionId($uni, $title);

    [$ann, $annToken] = $enter('s1');
    $page = $ann('/vote/ballot')['body'];
    check('a Physics voter sees the Science and Physics positions', str_contains($page, 'Science Rep') && str_contains($page, 'School Rep – Physics')
        && !str_contains($page, 'School Rep – History') && !str_contains($page, 'School Rep – Chemistry'));
    check('several seats show as checkboxes', str_contains($page, 'Choose up to 2') && str_contains($page, 'name="choice[' . $P('Committee') . '][]"'));
    check('a motion shows its wording', str_contains($page, 'That the fee goes up.'));

    $annVote = [$P('Guild President') => $candidate('Gil'), $P('Committee') => [$candidate('Ivy'), $candidate('Jon')],
        $P('Science Rep') => $candidate('Lee'), $P('School Rep – Physics') => $candidate('Ned'), $P('Raise the fee') => $candidate('Yes')];
    $r = $ann('/vote/cast', ['_token' => $annToken, 'choice' => [$P('Committee') => [$candidate('Ivy'), $candidate('Jon'), $candidate('Kim')]] + $annVote]);
    check('choosing more than the seats is refused', $r['status'] === 422 && str_contains($r['body'], 'choose 1 to 2'));
    $r = $ann('/vote/cast', ['_token' => $annToken, 'choice' => [$P('Committee') => ['0', $candidate('Ivy')]] + $annVote]);
    check('abstaining and choosing together is refused', $r['status'] === 422);
    $r = $ann('/vote/cast', ['_token' => $annToken, 'choice' => array_diff_key($annVote, [$P('Science Rep') => 1])]);
    check('every position on the ballot must be answered', $r['status'] === 422 && str_contains($r['body'], 'Science Rep'));
    $r = $ann('/vote/review', ['_token' => $annToken, 'choice' => $annVote]);
    check('the review lists both committee choices', str_contains($r['body'], 'Ivy') && str_contains($r['body'], 'Jon'));
    $r = $ann('/vote/cast', ['_token' => $annToken, 'choice' => $annVote]);
    check('the Physics voter votes', str_ends_with($r['location'], '/vote/done'));

    [$dee, $deeToken] = $enter('s4');
    $page = $dee('/vote/ballot')['body'];
    check('an Arts voter does not see the Science position', !str_contains($page, 'Science Rep') && str_contains($page, 'School Rep – History'));
    $r = $dee('/vote/cast', ['_token' => $deeToken, 'choice' => [
        $P('Guild President') => $candidate('Gil'), $P('Committee') => '0', $P('School Rep – History and Archaeology') => $candidate('Pam'),
        $P('Raise the fee') => $candidate('No'), $P('Science Rep') => $candidate('May')]]);
    check('a choice for a position not on the ballot is ignored', str_ends_with($r['location'], '/vote/done')
        && (int) value($pdo, 'SELECT COUNT(*) FROM ballot_choices WHERE position_id = ?', [$P('Science Rep')]) === 1);

    [$eve, $eveToken] = $enter('s5');
    $page = $eve('/vote/ballot')['body'];
    check('a voter in no group sees only positions for everyone', !str_contains($page, 'Science Rep') && !str_contains($page, 'School Rep'));
    $eve('/vote/cast', ['_token' => $eveToken, 'choice' => [$P('Guild President') => $candidate('Hal'), $P('Committee') => [$candidate('Ivy')], $P('Raise the fee') => $candidate('Yes')]]);

    [$ben, $benToken] = $enter('s2');
    $ben('/vote/cast', ['_token' => $benToken, 'choice' => [$P('Guild President') => $candidate('Gil'), $P('Committee') => [$candidate('Kim'), $candidate('Jon')],
        $P('Science Rep') => '0', $P('School Rep – Physics') => $candidate('Ned'), $P('Raise the fee') => $candidate('Yes')]]);

    $post("{$path}/close");
    $page = $owner("{$path}/results")['body'];
    check('results mark the winner', preg_match('/Gil<\/strong>\s*<span[^>]*>Elected/', $page) === 1);
    check('both committee seats are filled', preg_match('/Ivy<\/strong>\s*<span[^>]*>Elected/', $page) === 1 && preg_match('/Jon<\/strong>\s*<span[^>]*>Elected/', $page) === 1
        && preg_match('/Kim<\/strong>\s*<span/', $page) === 0);
    check('a two-thirds motion with 3 of 4 Yes passes', preg_match('/Raise the fee<\/h2>\s*<span class="badge text-bg-success">Passed/', $page) === 1);
    check('a group-only position counts only its own ballots', str_contains($page, '2 ballots had this position'));
    check('turnout is shown for every group', str_contains($page, 'Turnout by college, school, year') && preg_match('/College of Science<\/td>\s*<td[^>]*>2 \/ 3/', $page) === 1);
    $csv = $owner("{$path}/results.csv")['body'];
    check('the CSV has a result column', str_contains($csv, 'position,choice,votes,result') && str_contains($csv, 'Committee,Ivy,2,elected')
        && str_contains($csv, '"Raise the fee",Yes,3,passed'));

    // --- Weighted votes and quorum ------------------------------------------------------------------
    $coop = $id($post('/elections', ['title' => "Coop {$run}", 'type' => 'cooperative', 'weighted' => '1', 'quorum' => '60', 'live_results' => '1'])['location']);
    $cpath = "/elections/{$coop}";
    $post("{$cpath}/positions", ['title' => 'Dividend', 'kind' => 'motion']);
    $post("{$cpath}/voters", ['list' => "m1, , , , 70\nm2, , , , 20\nm3, , , , 10"]);
    check('weights are imported', (int) value($pdo, 'SELECT SUM(weight) FROM voters WHERE election_id = ?', [$coop]) === 100);
    $r = $post("{$cpath}/voters", ['list' => 'm4, , , , -3']);
    check('a bad weight is refused', $r['status'] === 422 && str_contains($r['body'], 'weight'));
    preg_match_all('/^"?(m\d)"?,[^,]*,([A-Z0-9-]{19})/m', $post("{$cpath}/voters/codes")['body'], $m);
    $codes = array_combine($m[1], $m[2]);
    $post("{$cpath}/open");
    $dividend = (int) value($pdo, 'SELECT id FROM positions WHERE election_id = ?', [$coop]);
    $answer = fn (string $name): string => (string) value($pdo, 'SELECT id FROM candidates WHERE position_id = ? AND name = ?', [$dividend, $name]);
    foreach (['m2' => 'Yes', 'm3' => 'Yes'] as $member => $choice) {
        [$voter, $voterToken] = $enter($member);
        $voter('/vote/cast', ['_token' => $voterToken, 'choice' => [$dividend => $answer($choice)]]);
    }
    check('ballots carry their weight', (int) value($pdo, 'SELECT SUM(weight) FROM ballots WHERE election_id = ?', [$coop]) === 30);
    $live = $owner("{$cpath}/results")['body'];
    check('live results show the quorum is not reached yet', str_contains($live, 'Quorum not reached yet') && str_contains($live, '30% voted, 60% needed'));
    [$voter, $voterToken] = $enter('m1');
    $voter('/vote/cast', ['_token' => $voterToken, 'choice' => [$dividend => $answer('No')]]);
    $post("{$cpath}/close");
    $page = $owner("{$cpath}/results")['body'];
    check('final results show the quorum reached', str_contains($page, 'Quorum reached') && str_contains($page, '100% voted'));
    check('weighted votes decide: 70 shares No beat 30 Yes', str_contains($page, '70 · 70%') && str_contains($page, 'Not passed')
        && str_contains($page, 'weighted by shares'));
} finally {
    removeOrganization($pdo, $email);
}

finish();
