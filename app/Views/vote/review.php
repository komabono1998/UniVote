<?php

use App\Core\Csrf;
use App\Core\View;

$photo = fn (array $candidate): string => View::partial('elections/_photo', ['candidate' => $candidate]);
$base ??= 'vote';
?>
<div class="readable mx-auto">
    <h1 class="h3">Review your vote</h1>
    <p><?= View::e($voter['title']) ?>. Nothing is recorded until you cast it, and it cannot be changed afterwards.</p>

    <form method="post" action="<?= View::e(View::url("{$base}/cast")) ?>">
        <?= Csrf::field() ?>
        <div class="card shadow-sm mb-4">
            <ul class="list-group list-group-flush">
                <?php foreach ($positions as $positionId => $position): ?>
                    <li class="list-group-item py-3">
                        <div class="small text-body-secondary mb-1 break"><?= View::e($position['title']) ?></div>
                        <?php if ($choices[$positionId] === []): ?>
                            <strong>Abstain</strong>
                            <input type="hidden" name="choice[<?= (int) $positionId ?>][]" value="0">
                        <?php endif; ?>
                        <?php foreach ($choices[$positionId] as $candidateId):
                            $chosen = $position['candidates'][$candidateId]; ?>
                            <div class="d-flex align-items-center gap-3 mb-1">
                                <?php if ($position['kind'] !== 'motion'): ?><?= $photo($chosen) ?><?php endif; ?>
                                <strong class="break"><?= View::e($chosen['name']) ?></strong>
                            </div>
                            <input type="hidden" name="choice[<?= (int) $positionId ?>][]" value="<?= (int) $candidateId ?>">
                        <?php endforeach; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div class="d-grid gap-2 d-sm-flex">
            <button class="btn btn-success btn-lg" type="submit">Cast my vote</button>
            <button class="btn btn-outline-secondary btn-lg" type="submit" formaction="<?= View::e(View::url("{$base}/ballot")) ?>">Change my choices</button>
        </div>
    </form>
</div>
