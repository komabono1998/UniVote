<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Election;
use App\Core\Results;
use App\Core\View;
use App\Core\VoterList;

/**
 * Final results once an election is closed, and a live count while it is open or paused.
 * The live count moves on only in steps of several ballots (see Results::live()), so a change
 * cannot be matched to the one voter who just voted. An election can switch live results off.
 */
final class ResultsController extends Controller
{
    public function show(string $id): void
    {
        [, $election] = $this->election($id, 'results.view');

        if ($election['status'] === 'closed') {
            if (($_GET['part'] ?? '') === 'live') {
                echo '<div data-closed="1"></div>'; // tells an open live page to load the final results

                return;
            }
            View::render('elections/results', [
                'title'    => 'Results',
                'election' => $election,
                'results'  => Results::tally($this->pdo(), (int) $election['id']),
            ]);

            return;
        }

        if ($election['status'] === 'draft') {
            View::abort(409, 'No results yet', 'Results appear once voting opens.');
        }
        if (!(bool) $election['live_results']) {
            View::abort(409, 'Results not available', 'Live results are switched off for this election. Results appear after it is closed.');
        }

        header('Cache-Control: no-store');
        $data = [
            'election' => $election,
            'state'    => Election::votingState($election),
            'every'    => (int) $this->config['live_results_every'],
        ] + Results::live($this->pdo(), (int) $election['id'], (int) $this->config['live_results_every']);

        // The page's script asks for just the changing part every few seconds.
        if (($_GET['part'] ?? '') === 'live') {
            echo View::partial('elections/_live', $data);

            return;
        }
        View::render('elections/live', ['title' => 'Live results'] + $data);
    }

    public function csv(string $id): void
    {
        [, $election] = $this->election($id, 'results.view');
        if ($election['status'] !== 'closed') {
            View::abort(409, 'Results not available', 'The results file is available after the election is closed.');
        }
        $results = Results::tally($this->pdo(), (int) $election['id']);

        header('Content-Type: text/csv; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"results-election-{$election['id']}.csv\"");
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        $row = fn (array $cells) => fputcsv($out, $cells, ',', '"', '');

        $row(['position', 'choice', 'votes', 'result']);
        $labels = ['elected' => 'elected', 'tied' => 'tied', 'passed' => 'passed', 'rejected' => 'not passed'];
        foreach ($results['positions'] as $position) {
            $title = VoterList::safeCell($position['title']);
            foreach ($position['candidates'] as $candidate) {
                $outcome = $position['kind'] === 'motion'
                    ? (strtolower($candidate['name']) === 'yes' ? ($labels[$position['outcome']] ?? '') : '')
                    : ($labels[$candidate['outcome'] ?? ''] ?? '');
                $row([$title, VoterList::safeCell($candidate['name']), $candidate['votes'], $outcome]);
            }
            $row([$title, 'Abstain', $position['abstained'], '']);
        }
    }
}
