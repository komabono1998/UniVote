<?php

use App\Core\Csrf;
use App\Core\View;

$photo = fn (array $candidate): string => View::partial('elections/_photo', ['candidate' => $candidate]);
?>
<div class="readable mx-auto">
    <h1 class="h3">Review your vote</h1>
    <p><?= View::e($voter['title']) ?>. Nothing is recorded until you cast it, and it cannot be changed afterwards.</p>

    <form method="post" action="<?= View::e(View::url('vote/cast')) ?>">
        <?= Csrf::field() ?>
        <div class="card shadow-sm mb-4">
            <ul class="list-group list-group-flush">
                <?php foreach ($positions as $positionId => $position): ?>
                    <?php $chosen = $position['candidates'][$choices[$positionId]] ?? null; ?>
                    <li class="list-group-item py-3">
                        <div class="small text-body-secondary mb-1 break"><?= View::e($position['title']) ?></div>
                        <div class="d-flex align-items-center gap-3">
                            <?php if ($chosen !== null): ?><?= $photo($chosen) ?><?php endif; ?>
                            <strong class="break"><?= View::e($chosen['name'] ?? 'Abstain') ?></strong>
                        </div>
                        <input type="hidden" name="choice[<?= (int) $positionId ?>]" value="<?= (int) $choices[$positionId] ?>">
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div class="d-grid gap-2 d-sm-flex">
            <button class="btn btn-success btn-lg" type="submit">Cast my vote</button>
            <button class="btn btn-outline-secondary btn-lg" type="submit" formaction="<?= View::e(View::url('vote/ballot')) ?>">Change my choices</button>
        </div>
    </form>
</div>
