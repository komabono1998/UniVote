<?php

// Whether the quorum was reached. Expects $quorum from Results::tally() (or null) and $live.

if ($quorum === null) {
    return;
}
$live ??= false;
?>
<div class="alert <?= $quorum['reached'] ? 'alert-success' : 'alert-warning' ?> d-flex flex-wrap justify-content-between gap-2 py-2">
    <span>
        <strong><?= $quorum['reached'] ? 'Quorum reached' : ($live ? 'Quorum not reached yet' : 'Quorum not reached') ?></strong>:
        <?= $quorum['percent'] ?>% voted, <?= (int) $quorum['needed'] ?>% needed.
    </span>
    <?php if (!$quorum['reached'] && !$live): ?><span class="small">Check your rules on whether these results stand.</span><?php endif; ?>
</div>
