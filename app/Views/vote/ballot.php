<?php

use App\Core\Csrf;
use App\Core\View;

$photo = fn (array $candidate): string => View::partial('elections/_photo', ['candidate' => $candidate]);
?>
<div class="readable mx-auto">
    <p class="text-body-secondary small mb-1"><?= View::e($voter['organization_name']) ?></p>
    <h1 class="h3 break"><?= View::e($voter['title']) ?></h1>
    <p><?= $voter['name'] !== null ? 'Voting as ' . View::e($voter['name']) . '. ' : '' ?>Choose one option for each position.</p>

    <?php if ($error !== null): ?>
        <div class="alert alert-danger" role="alert"><?= View::e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= View::e(View::url('vote/review')) ?>">
        <?= Csrf::field() ?>
        <?php foreach ($positions as $positionId => $position): ?>
            <fieldset class="card shadow-sm mb-4">
                <legend class="card-header bg-body h6 mb-0 py-3 break"><?= View::e($position['title']) ?></legend>
                <div class="list-group list-group-flush">
                    <?php foreach ($position['candidates'] as $candidateId => $candidate): ?>
                        <?php $id = "choice-{$positionId}-{$candidateId}"; ?>
                        <div class="list-group-item ballot-option py-3">
                            <label class="d-flex align-items-center gap-3 w-100" for="<?= $id ?>">
                                <input class="form-check-input" type="radio" id="<?= $id ?>" name="choice[<?= (int) $positionId ?>]" value="<?= (int) $candidateId ?>" required
                                       <?= ($choices[$positionId] ?? null) === $candidateId ? 'checked' : '' ?>>
                                <?= $photo($candidate) ?>
                                <span class="min-w-0">
                                    <strong class="d-block break"><?= View::e($candidate['name']) ?></strong>
                                    <?php if ($candidate['description'] !== null): ?>
                                        <span class="d-block small text-body-secondary multiline"><?= View::e($candidate['description']) ?></span>
                                    <?php endif; ?>
                                </span>
                            </label>
                            <?php if ($candidate['manifesto'] !== null): ?>
                                <details class="small mt-2 ms-5 ps-3">
                                    <summary>Read <?= View::e($candidate['name']) ?>'s manifesto</summary>
                                    <div class="multiline mt-2"><?= View::e($candidate['manifesto']) ?></div>
                                </details>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    <div class="list-group-item ballot-option py-3">
                        <label class="d-flex align-items-center gap-3 w-100" for="choice-<?= (int) $positionId ?>-0">
                            <input class="form-check-input" type="radio" id="choice-<?= (int) $positionId ?>-0" name="choice[<?= (int) $positionId ?>]" value="0"
                                   <?= ($choices[$positionId] ?? null) === 0 ? 'checked' : '' ?>>
                            <span class="text-body-secondary">Abstain</span>
                        </label>
                    </div>
                </div>
            </fieldset>
        <?php endforeach; ?>
        <button class="btn btn-primary btn-lg w-100" type="submit">Review my vote</button>
    </form>

    <form class="text-center mt-3" method="post" action="<?= View::e(View::url('vote/leave')) ?>">
        <?= Csrf::field() ?>
        <button class="btn btn-link text-body-secondary" type="submit">Leave without voting</button>
    </form>
</div>
