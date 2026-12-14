<?php

declare(strict_types=1);

namespace App\Core;

/** What each staff role may do. Every organizer page checks one of these permissions. */
final class Role
{
    public const LABELS = [
        'owner'             => 'Owner',
        'admin'             => 'Organisation Administrator',
        'election_manager'  => 'Election Manager',
        'returning_officer' => 'Returning Officer',
        'auditor'           => 'Auditor / Observer',
    ];

    public const DESCRIPTIONS = [
        'admin'             => 'Everything, including staff and settings.',
        'election_manager'  => 'Sets up elections, candidates, voters and codes. Cannot open or close.',
        'returning_officer' => 'Opens and closes elections, sees voters, results and the audit log.',
        'auditor'           => 'Sees elections, turnout, results and the audit log. No voter details.',
    ];

    private const PERMISSIONS = [
        'owner'             => ['elections.view', 'elections.manage', 'elections.control', 'voters.view', 'results.view', 'audit.view', 'organization.manage'],
        'admin'             => ['elections.view', 'elections.manage', 'elections.control', 'voters.view', 'results.view', 'audit.view', 'organization.manage'],
        'election_manager'  => ['elections.view', 'elections.manage', 'voters.view', 'results.view'],
        'returning_officer' => ['elections.view', 'elections.control', 'voters.view', 'results.view', 'audit.view'],
        'auditor'           => ['elections.view', 'results.view', 'audit.view'],
    ];

    public static function can(string $role, string $permission): bool
    {
        return in_array($permission, self::PERMISSIONS[$role] ?? [], true);
    }

    /** Whether the signed-in user of this page may do something; for showing or hiding controls. */
    public static function allows(string $permission): bool
    {
        return View::$user !== null && self::can(View::$user['role'], $permission);
    }
}
