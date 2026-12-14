<?php

use App\Core\View;

$url = fn (string $path = ''): string => View::e(View::url("elections/{$election['id']}{$path}"));
$percent = fn (int $part, int $whole): string => $whole === 0 ? '0%' : round($part * 100 / $whole, 1) . '%';
?>
<p><a href="<?= $url() ?>">&larr; <?= View::e($election['title']) ?></a></p>
<h1>Results</h1>
<p>
    <strong><?= $results['voted'] ?> of <?= $results['voters'] ?></strong> voters voted
    (<?= $percent($results['voted'], $results['voters']) ?>). Percentages below are of all ballots cast.
</p>

<?php if ($results['ballots'] !== $results['voted']): ?>
    <p class="flash flash-error" role="alert">
        Check these results before relying on them: there are <?= $results['ballots'] ?> ballots
        but <?= $results['voted'] ?> voters marked as having voted.
    </p>
<?php endif; ?>
<?php if ($results['ballots'] > 0 && $results['ballots'] < 5): ?>
    <p class="flash flash-error">With so few ballots, these totals may reveal how individuals voted.</p>
<?php endif; ?>

<?php foreach ($results['positions'] as $position): ?>
    <section class="card">
        <h2><?= View::e($position['title']) ?></h2>
        <?php foreach ($position['candidates'] as $candidate): ?>
            <div class="result">
                <div>
                    <strong><?= View::e($candidate['name']) ?></strong>
                    <?php if ($position['top'] > 0 && $candidate['votes'] === $position['top']): ?>
                        <span class="badge"><?= $position['tie'] ? 'Tied for most votes' : 'Most votes' ?></span>
                    <?php endif; ?>
                </div>
                <div><?= $candidate['votes'] ?> · <?= $percent($candidate['votes'], $results['ballots']) ?></div>
                <progress max="<?= max(1, $results['ballots']) ?>" value="<?= $candidate['votes'] ?>"></progress>
            </div>
        <?php endforeach; ?>
        <p>Abstained: <?= $position['abstained'] ?> · <?= $percent($position['abstained'], $results['ballots']) ?></p>
    </section>
<?php endforeach; ?>

<p><a class="button" href="<?= $url('/results.csv') ?>">Download CSV</a></p>
