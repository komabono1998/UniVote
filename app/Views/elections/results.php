<?php

use App\Core\View;

$url = fn (string $path = ''): string => View::e(View::url("elections/{$election['id']}{$path}"));
$percent = fn (int $part, int $whole): string => $whole === 0 ? '0%' : round($part * 100 / $whole, 1) . '%';
?>
<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= View::e(View::url('dashboard')) ?>">Dashboard</a></li>
        <li class="breadcrumb-item break"><a href="<?= $url() ?>"><?= View::e($election['title']) ?></a></li>
        <li class="breadcrumb-item active" aria-current="page">Results</li>
    </ol>
</nav>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
    <h1 class="h3 mb-0">Final results <span class="fs-6 align-middle"><?= View::status('closed') ?></span></h1>
    <a class="btn btn-outline-primary btn-sm" href="<?= $url('/results.csv') ?>">Download CSV</a>
</div>

<div class="card card-body shadow-sm mb-4">
    <?php if ($election['access'] === 'public_device'): ?>
        <div class="stat"><?= number_format($results['ballots']) ?></div>
        <p class="text-body-secondary mb-0">votes cast by the public, one per device. Percentages below are of the ballots that had each position.
    <?php else: ?>
    <div class="stat"><?= $results['voted'] ?> of <?= $results['voters'] ?></div>
    <p class="text-body-secondary mb-0">
        <?= $election['access'] === 'public_email' ? 'confirmed email addresses voted' : 'voters voted' ?> (<?= $percent($results['voted'], $results['voters']) ?>). Percentages below are of the ballots that had each position.
    <?php endif; ?>
        <?php if ($results['weighted']): ?>
            <br>Votes are weighted by shares or units: <?= number_format($results['voted_weight']) ?> of <?= number_format($results['voter_weight']) ?> voted.
        <?php endif; ?>
    </p>
</div>

<?= View::partial('elections/_quorum', ['quorum' => $results['quorum'], 'live' => false]) ?>

<?php if ($results['ballots'] !== $results['voted']): ?>
    <div class="alert alert-danger" role="alert">
        Check these results before relying on them: there are <?= $results['ballots'] ?> ballots
        but <?= $results['voted'] ?> voters marked as having voted.
    </div>
<?php endif; ?>
<?php if ($results['ballots'] > 0 && $results['ballots'] < 5): ?>
    <div class="alert alert-warning">With so few ballots, these totals may reveal how individuals voted.</div>
<?php endif; ?>

<?= View::partial('elections/_tally', ['results' => $results, 'live' => false]) ?>

<div class="mt-4">
    <?= View::partial('elections/_turnout_groups', ['groups' => $results['groups'], 'labels' => $results['labels'], 'turnout' => $results['turnout']]) ?>
</div>
