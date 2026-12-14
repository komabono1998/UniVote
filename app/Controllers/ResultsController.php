<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Results;
use App\Core\View;
use App\Core\VoterList;

/** Results stay hidden until an election is closed, so no one can act on a running count. */
final class ResultsController extends Controller
{
    public function show(string $id): void
    {
        $election = $this->closedElection($id);

        View::render('elections/results', [
            'title'    => 'Results',
            'election' => $election,
            'results'  => Results::tally($this->pdo(), (int) $election['id']),
        ]);
    }

    public function csv(string $id): void
    {
        $election = $this->closedElection($id);
        $results = Results::tally($this->pdo(), (int) $election['id']);

        header('Content-Type: text/csv; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"results-election-{$election['id']}.csv\"");
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        $row = fn (array $cells) => fputcsv($out, $cells, ',', '"', '');

        $row(['position', 'choice', 'votes']);
        foreach ($results['positions'] as $position) {
            $title = VoterList::safeCell($position['title']);
            foreach ($position['candidates'] as $candidate) {
                $row([$title, VoterList::safeCell($candidate['name']), $candidate['votes']]);
            }
            $row([$title, 'Abstain', $position['abstained']]);
        }
    }

    private function closedElection(string $id): array
    {
        [, $election] = $this->election($id, 'results.view');

        if ($election['status'] !== 'closed') {
            View::abort(409, 'Results not available', 'Results appear after the election is closed.');
        }

        return $election;
    }
}
