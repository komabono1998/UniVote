<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Election;
use App\Core\Role;
use App\Core\View;

final class DashboardController extends Controller
{
    private const ACTIVITY = 8;

    public function index(): void
    {
        $user = Auth::require($this->pdo());

        $stmt = $this->pdo()->prepare(Election::COUNTS_SQL . ' WHERE e.organization_id = ? ORDER BY e.created_at DESC, e.id DESC');
        $stmt->execute([$user['organization_id']]);

        $groups = ['live' => [], 'setup' => [], 'closed' => []];
        $totals = ['elections' => 0, 'live' => 0, 'voters' => 0, 'voted' => 0, 'ballots' => 0];
        foreach ($stmt->fetchAll() as $row) {
            $counts = array_map('intval', array_intersect_key($row, array_flip(Election::COUNT_KEYS)));
            $steps = Election::steps($row, $counts);
            $election = $row + [
                'counts' => $counts,
                'steps'  => $steps,
                'next'   => Election::nextStep($steps),
                'state'  => Election::votingState($row),
                'timing' => Election::timing($row),
            ];
            $group = match ($row['status']) {
                'draft'  => 'setup',
                'closed' => 'closed',
                default  => 'live',
            };
            $groups[$group][] = $election;

            $totals['elections']++;
            $totals['live'] += $group === 'live' ? 1 : 0;
            if ($row['status'] !== 'draft') { // turnout only means something once voting has started
                $totals['voters'] += $counts['voters'];
                $totals['voted'] += $counts['voted'];
                $totals['ballots'] += $counts['ballots'];
            }
        }

        $activity = [];
        if (Role::can($user['role'], 'audit.view')) {
            // UNIX_TIMESTAMP keeps times right even if the database uses another time zone than the app.
            $stmt = $this->pdo()->prepare(
                'SELECT UNIX_TIMESTAMP(a.created_at) AS at, a.action, a.details, u.name
                 FROM audit_log a LEFT JOIN users u ON u.id = a.user_id
                 WHERE a.organization_id = ? ORDER BY a.id DESC LIMIT ' . self::ACTIVITY
            );
            $stmt->execute([$user['organization_id']]);
            $activity = $stmt->fetchAll();
        }

        View::render('dashboard', [
            'title'    => 'Dashboard',
            'user'     => $user,
            'groups'   => $groups,
            'totals'   => $totals,
            'activity' => $activity,
            'timezone' => Election::timezone($user),
        ]);
    }
}
