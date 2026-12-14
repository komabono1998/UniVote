<?php

// The count per position, as cards. Expects $results from Results::tally() and $live (bool).

use App\Core\View;

$live ??= false;
$percent = fn (int $part, int $whole): string => $whole === 0 ? '0%' : round($part * 100 / $whole, 1) . '%';
$photo = fn (array $candidate): string => View::partial('elections/_photo', ['candidate' => $candidate]);
$leader = $live ? ['Leading', 'Tied for the lead'] : ['Most votes', 'Tied for most votes'];
?>
<div class="row g-4">
    <?php foreach ($results['positions'] as $position): ?>
        <div class="col-lg-6">
            <section class="card shadow-sm h-100">
                <div class="card-header bg-body"><h2 class="h6 mb-0 break"><?= View::e($position['title']) ?></h2></div>
                <ul class="list-group list-group-flush">
                    <?php foreach ($position['candidates'] as $candidate): ?>
                        <?php $leading = $position['top'] > 0 && $candidate['votes'] === $position['top']; ?>
                        <li class="list-group-item py-3">
                            <div class="d-flex align-items-center gap-3">
                                <?= $photo($candidate) ?>
                                <div class="flex-grow-1 min-w-0">
                                    <div class="d-flex flex-wrap justify-content-between gap-2">
                                        <span>
                                            <strong class="break"><?= View::e($candidate['name']) ?></strong>
                                            <?php if ($leading): ?>
                                                <span class="badge rounded-pill <?= $position['tie'] ? 'text-bg-warning' : 'text-bg-success' ?>"><?= $position['tie'] ? $leader[1] : $leader[0] ?></span>
                                            <?php endif; ?>
                                        </span>
                                        <span class="text-nowrap"><?= $candidate['votes'] ?> · <?= $percent($candidate['votes'], $results['ballots']) ?></span>
                                    </div>
                                    <progress class="result-bar mt-2" max="<?= max(1, $results['ballots']) ?>" value="<?= $candidate['votes'] ?>"></progress>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                    <li class="list-group-item text-body-secondary small">
                        Abstained: <?= $position['abstained'] ?> · <?= $percent($position['abstained'], $results['ballots']) ?>
                    </li>
                </ul>
            </section>
        </div>
    <?php endforeach; ?>
</div>
