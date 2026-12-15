<?php

// The count per position, as cards. Expects $results from Results::tally() and $live (bool).

use App\Core\View;

$live ??= false;
$percent = fn (int $part, int $whole): string => $whole === 0 ? '0%' : round($part * 100 / $whole, 1) . '%';
$photo = fn (array $candidate): string => View::partial('elections/_photo', ['candidate' => $candidate]);
$number = fn (int $n): string => number_format($n);
$groups = $results['groups'] ?? [];
$badges = $live
    ? ['elected' => ['Winning', 'success'], 'tied' => ['Tied', 'warning'], 'passed' => ['Passing', 'success'], 'rejected' => ['Failing', 'danger']]
    : ['elected' => ['Elected', 'success'], 'tied' => ['Tied: needs a decision', 'warning'], 'passed' => ['Passed', 'success'], 'rejected' => ['Not passed', 'danger']];
?>
<div class="row g-4">
    <?php foreach ($results['positions'] as $position):
        $base = $position['ballots'];
        $motion = $position['kind'] === 'motion'; ?>
        <div class="col-lg-6">
            <section class="card shadow-sm h-100">
                <div class="card-header bg-body">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <h2 class="h6 mb-1 break"><?= View::e($position['title']) ?></h2>
                        <?php if ($motion && isset($badges[$position['outcome']])): ?>
                            <span class="badge text-bg-<?= $badges[$position['outcome']][1] ?>"><?= $badges[$position['outcome']][0] ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="d-flex flex-wrap gap-1 small">
                        <?php if ($motion): ?>
                            <span class="badge text-bg-light border fw-normal">Motion · <?= $position['pass_rule'] === 'two_thirds' ? 'needs two thirds Yes' : 'needs more Yes than No' ?></span>
                        <?php elseif ($position['seats'] > 1): ?>
                            <span class="badge text-bg-light border fw-normal"><?= (int) $position['seats'] ?> seats</span>
                        <?php endif; ?>
                        <?php if ($position['group_id'] !== null && isset($groups[$position['group_id']])): ?>
                            <span class="badge text-bg-light border fw-normal break">Only <?= View::e($groups[$position['group_id']]['path']) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <ul class="list-group list-group-flush">
                    <?php foreach ($position['candidates'] as $candidate):
                        $outcome = $motion ? null : ($candidate['outcome'] ?? null);
                        $whole = $motion ? $position['yes'] + $position['no'] : $base; ?>
                        <li class="list-group-item py-3">
                            <div class="d-flex align-items-center gap-3">
                                <?php if (!$motion): ?><?= $photo($candidate) ?><?php endif; ?>
                                <div class="flex-grow-1 min-w-0">
                                    <div class="d-flex flex-wrap justify-content-between gap-2">
                                        <span>
                                            <strong class="break"><?= View::e($candidate['name']) ?></strong>
                                            <?php if ($outcome !== null): ?>
                                                <span class="badge rounded-pill text-bg-<?= $badges[$outcome][1] ?>"><?= $badges[$outcome][0] ?></span>
                                            <?php endif; ?>
                                        </span>
                                        <span class="text-nowrap"><?= $number($candidate['votes']) ?> · <?= $percent($candidate['votes'], $whole) ?></span>
                                    </div>
                                    <progress class="result-bar mt-2" max="<?= max(1, $whole) ?>" value="<?= $candidate['votes'] ?>"></progress>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                    <li class="list-group-item text-body-secondary small">
                        Abstained: <?= $number($position['abstained']) ?> · <?= $percent($position['abstained'], $base) ?>
                        <?php if ($motion): ?>· Yes and No percentages leave abstentions out<?php endif; ?>
                        <?php if ($position['group_id'] !== null): ?>· <?= $number($base) ?> ballot<?= $base === 1 ? '' : 's' ?> had this position<?php endif; ?>
                    </li>
                </ul>
            </section>
        </div>
    <?php endforeach; ?>
</div>
