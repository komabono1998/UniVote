<?php

use App\Core\View;

$url = fn (string $path = ''): string => View::e(View::url("elections/{$election['id']}{$path}"));
$percent = fn (int $part, int $whole): string => $whole === 0 ? '0%' : round($part * 100 / $whole, 1) . '%';
$photo = fn (array $candidate): string => View::partial('elections/_photo', ['candidate' => $candidate]);
?>
<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= View::e(View::url('dashboard')) ?>">Dashboard</a></li>
        <li class="breadcrumb-item break"><a href="<?= $url() ?>"><?= View::e($election['title']) ?></a></li>
        <li class="breadcrumb-item active" aria-current="page">Results</li>
    </ol>
</nav>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
    <h1 class="h3 mb-0">Results</h1>
    <a class="btn btn-outline-primary btn-sm" href="<?= $url('/results.csv') ?>">Download CSV</a>
</div>

<div class="card card-body shadow-sm mb-4">
    <div class="stat"><?= $results['voted'] ?> of <?= $results['voters'] ?></div>
    <p class="text-body-secondary mb-0">
        voters voted (<?= $percent($results['voted'], $results['voters']) ?>). Percentages below are of all ballots cast.
    </p>
</div>

<?php if ($results['ballots'] !== $results['voted']): ?>
    <div class="alert alert-danger" role="alert">
        Check these results before relying on them: there are <?= $results['ballots'] ?> ballots
        but <?= $results['voted'] ?> voters marked as having voted.
    </div>
<?php endif; ?>
<?php if ($results['ballots'] > 0 && $results['ballots'] < 5): ?>
    <div class="alert alert-warning">With so few ballots, these totals may reveal how individuals voted.</div>
<?php endif; ?>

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
                                                <span class="badge rounded-pill <?= $position['tie'] ? 'text-bg-warning' : 'text-bg-success' ?>"><?= $position['tie'] ? 'Tied for most votes' : 'Most votes' ?></span>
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
