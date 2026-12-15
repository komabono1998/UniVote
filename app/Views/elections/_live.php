<?php

// The part of the live results page that refreshes. Expects what Results::live() returns, plus $election, $state and $every.

use App\Core\View;

$percent = fn (int $part, int $whole): int => $whole === 0 ? 0 : (int) round($part * 100 / $whole);
$stateText = [
    'running'   => ['success', 'Voting is open.'],
    'paused'    => ['warning', 'Voting is paused. No votes are accepted until it is resumed.'],
    'scheduled' => ['secondary', 'Voting has not started yet.'],
    'ended'     => ['secondary', 'The end time has passed. Close the election to publish the final results.'],
][$state] ?? ['secondary', ''];
?>
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <?php if ($election['access'] === 'public_device'): ?>
                    <div class="small text-body-secondary fw-semibold">Votes cast</div>
                    <div class="dash-stat-value"><?= number_format($ballots) ?></div>
                    <div class="small text-body-secondary">by the public, one per device</div>
                <?php else: ?>
                    <div class="small text-body-secondary fw-semibold">Turnout</div>
                    <div class="dash-stat-value"><?= $percent($voted, $voters) ?>%</div>
                    <div class="small text-body-secondary"><?= number_format($voted) ?> of <?= number_format($voters) ?> <?= $election['access'] === 'public_email' ? 'confirmed addresses' : 'voters' ?> have voted</div>
                    <progress class="result-bar mt-2" max="<?= max(1, $voters) ?>" value="<?= $voted ?>"></progress>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="small text-body-secondary fw-semibold">Ballots counted</div>
                <div class="dash-stat-value"><?= number_format($counted) ?></div>
                <div class="small text-body-secondary">of <?= number_format($ballots) ?> cast so far</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="small text-body-secondary fw-semibold">Status</div>
                <div class="my-2"><?= View::status($election['status']) ?></div>
                <div class="small"><?= View::e($stateText[1]) ?></div>
            </div>
        </div>
    </div>
</div>

<div class="alert alert-info py-2 small">
    The count moves on only after at least <?= (int) $every ?> new ballots, so no one can tell how the last person voted.
    <?php if ($results !== null): ?>Next update once <?= number_format($next) ?> ballots are in.<?php endif; ?>
    These numbers are not final until the election is closed.
</div>

<?= View::partial('elections/_quorum', ['quorum' => $quorum, 'live' => true]) ?>

<?php if ($results === null): ?>
    <div class="card border-0 shadow-sm">
        <div class="card-body text-center py-5">
            <h2 class="h5">The count appears after the first <?= (int) $every ?> ballots</h2>
            <p class="text-body-secondary mb-0"><?= number_format($ballots) ?> cast so far.</p>
        </div>
    </div>
<?php else: ?>
    <?= View::partial('elections/_tally', ['results' => $results, 'live' => true]) ?>
<?php endif; ?>

<div class="mt-4">
    <?= View::partial('elections/_turnout_groups', ['groups' => $groups, 'labels' => $labels, 'turnout' => $turnout]) ?>
</div>
