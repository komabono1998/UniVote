<?php

// End-to-end check of roles, staff accounts, organisation approval and time zones.
// Usage: php tests/staff_test.php

declare(strict_types=1);

require __DIR__ . '/helpers.php';

$run = bin2hex(random_bytes(4));
$mail = fn (string $name): string => "{$name}-{$run}@example.test";

/** Adds a staff member and accepts the invitation; returns [client, token, user id]. */
function addStaff(Closure $owner, string $ownerToken, string $base, string $email, string $role): array
{
    global $pdo;
    $owner('/staff', ['_token' => $ownerToken, 'name' => $role, 'email' => $email, 'role' => $role]);
    // Without a mail server the invitation link is shown on the staff page.
    preg_match('/token=([a-f0-9]{64})/', $owner('/staff')['body'], $m);

    $client = client($base);
    $token = $client('/vote')['token'];
    $password = bin2hex(random_bytes(12));
    $client('/reset-password', ['_token' => $token, 'token' => $m[1] ?? '', 'password' => $password, 'password_confirmation' => $password]);
    $client('/login', ['_token' => $token, 'email' => $email, 'password' => $password]);

    return [$client, $client('/vote')['token'], value($pdo, 'SELECT id FROM users WHERE email = ?', [$email])];
}

try {
    [$owner, $ownerToken] = signUp($base, $mail('owner'));
    [$admin, $adminToken, $adminId] = addStaff($owner, $ownerToken, $base, $mail('admin'), 'admin');
    [$manager, $managerToken, $managerId] = addStaff($owner, $ownerToken, $base, $mail('manager'), 'election_manager');
    [$officer, $officerToken] = addStaff($owner, $ownerToken, $base, $mail('officer'), 'returning_officer');
    [$auditor, $auditorToken, $auditorId] = addStaff($owner, $ownerToken, $base, $mail('auditor'), 'auditor');

    check('invited staff can sign in', $manager('/dashboard')['status'] === 200 && $auditor('/dashboard')['status'] === 200);

    $as = fn (Closure $client, string $token, string $path, array $data = []): int => $client($path, ['_token' => $token] + $data)['status'];

    $r = $manager('/elections', ['_token' => $managerToken, 'title' => "Roles {$run}"]);
    check('an election manager can create elections', $r['status'] === 303);
    $election = basename($r['location']);
    $path = "/elections/{$election}";

    foreach (['returning officer' => [$officer, $officerToken], 'auditor' => [$auditor, $auditorToken]] as $label => [$client, $token]) {
        check("{$label} cannot create or edit", $as($client, $token, '/elections', ['title' => 'x']) === 403
            && $as($client, $token, $path, ['title' => 'x']) === 403
            && $as($client, $token, "{$path}/positions", ['title' => 'x']) === 403
            && $as($client, $token, "{$path}/voters", ['list' => 'x']) === 403
            && $as($client, $token, "{$path}/voters/codes") === 403);
    }

    $as($manager, $managerToken, "{$path}/positions", ['title' => 'Chair']);
    $position = value($pdo, 'SELECT id FROM positions WHERE election_id = ?', [$election]);
    $as($manager, $managerToken, "{$path}/positions/{$position}/candidates", ['name' => 'Alex']);
    $as($manager, $managerToken, "{$path}/voters", ['list' => "s1\ns2"]);
    $csv = $manager("{$path}/voters/codes", ['_token' => $managerToken])['body'];
    preg_match('/^"?s1"?,[^,]*,([A-Z0-9-]{19})/m', $csv, $m);
    $code = $m[1] ?? '';

    check('an election manager cannot open', $as($manager, $managerToken, "{$path}/open") === 403);
    check('an auditor cannot see the voter list', $auditor("{$path}/voters")['status'] === 403);
    check('a returning officer sees voters without edit controls', $officer("{$path}/voters")['status'] === 200
        && !str_contains($officer("{$path}/voters")['body'], 'Add voters'));
    check('a returning officer can open', $as($officer, $officerToken, "{$path}/open") === 303
        && value($pdo, 'SELECT status FROM elections WHERE id = ?', [$election]) === 'open');
    check('an election manager cannot close', $as($manager, $managerToken, "{$path}/close") === 403);
    check('audit log is limited by role', $auditor('/audit')['status'] === 200 && $manager('/audit')['status'] === 403);
    check('only administrators reach staff and settings', $manager('/staff')['status'] === 403 && $officer('/settings')['status'] === 403
        && $admin('/staff')['status'] === 200 && $as($auditor, $auditorToken, '/staff', ['name' => 'x', 'email' => $mail('x'), 'role' => 'admin']) === 403);

    $ownerId = value($pdo, 'SELECT id FROM users WHERE email = ?', [$mail('owner')]);
    check('an admin cannot change the owner', $as($admin, $adminToken, "/staff/{$ownerId}/disable") === 403
        && $as($admin, $adminToken, "/staff/{$ownerId}/role", ['role' => 'auditor']) === 403);
    check('nor their own role', $as($admin, $adminToken, "/staff/{$adminId}/role", ['role' => 'auditor']) === 403);
    check('the owner role cannot be handed out', $as($owner, $ownerToken, "/staff/{$auditorId}/role", ['role' => 'owner']) === 422);

    [$stranger, $strangerToken] = signUp($base, $mail('stranger'));
    check('another organisation cannot touch the staff', $as($stranger, $strangerToken, "/staff/{$managerId}/disable") === 404);

    $as($owner, $ownerToken, "/staff/{$managerId}/role", ['role' => 'auditor']);
    check('a role change applies at once', $manager("{$path}/voters")['status'] === 403);
    $as($owner, $ownerToken, "/staff/{$auditorId}/disable");
    check('a disabled account is signed out', $auditor('/dashboard')['status'] === 303);
    check('and cannot get a reset link', (function () use ($base, $mail, $pdo, $auditorId): bool {
        $guest = client($base);
        $guest('/forgot-password', ['_token' => $guest('/forgot-password')['token'], 'email' => $mail('auditor')]);

        return (int) value($pdo, 'SELECT COUNT(*) FROM password_resets WHERE user_id = ?', [$auditorId]) === 0;
    })());

    // Time zones: the same stored end time has passed far east and not yet far west.
    $settings = fn (string $zone): array => $owner('/settings', ['_token' => $ownerToken, 'name' => 'Roles', 'timezone' => $zone]);
    check('time zone is locked while an election is open', $settings('Pacific/Pago_Pago')['status'] === 422);
    check('an unknown time zone is rejected', $settings('Mars/Base')['status'] === 422);

    $now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    $pdo->prepare('UPDATE elections SET ends_at = ? WHERE id = ?')->execute([$now, $election]);
    $tryCode = function () use ($base, &$code): array {
        $voter = client($base);

        return $voter('/vote', ['_token' => $voter('/vote')['token'], 'identifier' => 's1', 'code' => $code]);
    };
    $zone = $pdo->prepare('UPDATE organizations o JOIN users u ON u.organization_id = o.id SET o.timezone = ? WHERE u.email = ?');
    $zone->execute(['Pacific/Kiritimati', $mail('owner')]); // UTC+14
    check('voting has ended in a zone ahead', str_contains($tryCode()['body'], 'has ended'));
    $zone->execute(['Pacific/Pago_Pago', $mail('owner')]); // UTC-11
    check('voting is still open in a zone behind', str_ends_with($tryCode()['location'], '/vote/ballot'));
    $pdo->prepare('UPDATE elections SET ends_at = NULL WHERE id = ?')->execute([$election]);

    // Platform administrator and approval, on a server that has one configured.
    $platformBase = startApp(['super_admins' => [$mail('super')]]);
    [$super, $superToken] = signUp($platformBase, $mail('super'));
    [$applicant, $applicantToken] = signUp($platformBase, $mail('applicant'));
    check('a new organisation waits for approval', str_ends_with($applicant('/dashboard')['location'], '/pending')
        && str_ends_with($applicant('/elections', ['_token' => $applicantToken, 'title' => 'x'])['location'], '/pending'));
    check('the administrator is approved and sees the platform page', $super('/platform')['status'] === 200
        && str_contains($super('/platform')['body'], $mail('applicant')));
    check('others cannot see the platform page', $applicant('/platform')['status'] === 404);

    $organization = value($pdo, 'SELECT organization_id FROM users WHERE email = ?', [$mail('applicant')]);
    check('applicants cannot approve themselves', $as($applicant, $applicantToken, "/platform/{$organization}/approve") === 404);
    $super("/platform/{$organization}/approve", ['_token' => $superToken]);
    check('approval opens the dashboard', $applicant('/dashboard')['status'] === 200);

    $ownOrganization = value($pdo, 'SELECT organization_id FROM users WHERE email = ?', [$mail('owner')]);
    $platformOwner = $super("/platform/{$ownOrganization}/suspend", ['_token' => $superToken]);
    check('suspension stops voting and staff access', $platformOwner['status'] === 303
        && str_contains($tryCode()['body'], 'not available')
        && str_ends_with($owner('/dashboard')['location'], '/pending'));
    $super("/platform/{$ownOrganization}/approve", ['_token' => $superToken]);
    check('approval restores both', $owner('/dashboard')['status'] === 200 && str_ends_with($tryCode()['location'], '/vote/ballot'));
} finally {
    // Remove the staff organisation by its owner, then the others.
    foreach (['owner', 'stranger', 'super', 'applicant'] as $name) {
        removeOrganization($pdo, $mail($name));
    }
}

finish();
