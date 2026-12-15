<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Starting points for common kinds of election. A type only fills in defaults: the names of
 * the group levels, suggested positions and motions, weighted votes and a quorum. Everything
 * can be changed afterwards.
 */
final class ElectionTypes
{
    /** Each position: [title, kind, seats, description]. */
    private const TYPES = [
        'student' => [
            'label'       => 'Student or school',
            'explain'     => 'Guild, student council or class elections, with colleges, faculties and classes.',
            'groups'      => ['College', 'Faculty', 'Class'],
            'weighted'    => false,
            'quorum'      => null,
            'positions'   => [
                ['Guild President', 'candidates', 1, null],
                ['Vice President', 'candidates', 1, null],
                ['General Secretary', 'candidates', 1, null],
                ['Finance Secretary', 'candidates', 1, null],
            ],
        ],
        'association' => [
            'label'       => 'Association or AGM',
            'explain'     => 'Annual general meetings, clubs and professional bodies: committee posts and motions.',
            'groups'      => ['Region', 'Branch', 'Membership category'],
            'weighted'    => false,
            'quorum'      => 50,
            'positions'   => [
                ['Chairperson', 'candidates', 1, null],
                ['Vice Chairperson', 'candidates', 1, null],
                ['Secretary', 'candidates', 1, null],
                ['Treasurer', 'candidates', 1, null],
                ['Committee members', 'candidates', 3, null],
                ['Adopt the minutes of the last AGM', 'motion', 1, 'That the minutes of the last annual general meeting be adopted as a true record.'],
                ['Approve the audited accounts', 'motion', 1, 'That the audited accounts for the year be approved.'],
            ],
        ],
        'cooperative' => [
            'label'       => 'Cooperative, SACCO or company',
            'explain'     => 'Boards and committees, resolutions, and votes that can count by shares.',
            'groups'      => ['Region', 'Branch', 'Member class'],
            'weighted'    => true,
            'quorum'      => 50,
            'positions'   => [
                ['Board of Directors', 'candidates', 5, null],
                ['Supervisory Committee', 'candidates', 3, null],
                ['Approve the audited financial statements', 'motion', 1, 'That the audited financial statements for the year be approved.'],
                ['Approve the proposed dividend', 'motion', 1, 'That the dividend proposed by the board be approved.'],
            ],
        ],
        'community' => [
            'label'       => 'Community or local',
            'explain'     => 'Village, parish, residents and community groups, by area.',
            'groups'      => ['District', 'Sub-county', 'Parish or village'],
            'weighted'    => false,
            'quorum'      => null,
            'positions'   => [
                ['Chairperson', 'candidates', 1, null],
                ['Vice Chairperson', 'candidates', 1, null],
                ['Secretary', 'candidates', 1, null],
                ['Treasurer', 'candidates', 1, null],
            ],
        ],
        'public' => [
            'label'       => "Pageant or people's choice award",
            'explain'     => 'Open to the public with a link, no voter register: pageants, awards, competitions and polls.',
            'groups'      => ['Category', 'Subcategory', 'Section'],
            'weighted'    => false,
            'quorum'      => null,
            'access'      => 'public_device',
            'positions'   => [
                ["People's Choice", 'candidates', 1, 'Vote for your favourite.'],
            ],
        ],
        'general' => [
            'label'       => 'Other or custom',
            'explain'     => 'Start empty and set it up your own way.',
            'groups'      => ['Group', 'Subgroup', 'Section'],
            'weighted'    => false,
            'quorum'      => null,
            'positions'   => [],
        ],
    ];

    /** @return array<string, array> */
    public static function all(): array
    {
        return self::TYPES;
    }

    public static function get(string $type): array
    {
        return self::TYPES[$type] ?? self::TYPES['general'];
    }

    public static function exists(string $type): bool
    {
        return isset(self::TYPES[$type]);
    }
}
