<?php

use App\Core\Csrf;
use App\Core\View;

$photo = fn (array $candidate): string => View::partial('elections/_photo', ['candidate' => $candidate]);
$base ??= 'vote'; // public voting uses its own address
$instructions = trim((string) ($voter['voter_instructions'] ?? ''));
?>
<div class="readable mx-auto">
    <p class="text-body-secondary small mb-1"><?= View::e($voter['organization_name']) ?></p>
    <h1 class="h3 break"><?= View::e($voter['title']) ?></h1>
    <p><?= $voter['name'] !== null ? 'Voting as ' . View::e($voter['name']) . '. ' : '' ?><?= count($positions) === 1 ? 'Make your choice below. You can also abstain.' : 'Answer each of the ' . count($positions) . ' questions below. You can abstain on any of them.' ?></p>

    <?php if ($instructions !== ''): ?>
        <div class="alert alert-info small multiline"><?= View::e($instructions) ?></div>
    <?php endif; ?>

    <?php if ($error !== null): ?>
        <div class="alert alert-danger" role="alert"><?= View::e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= View::e(View::url("{$base}/review")) ?>">
        <?= Csrf::field() ?>
        <?php foreach ($positions as $positionId => $position):
            $multi = $position['seats'] > 1;
            $motion = $position['kind'] === 'motion';
            $picked = $choices[$positionId] ?? null; // null: not answered, []: abstain
            $type = $multi ? 'checkbox' : 'radio';
            $name = 'choice[' . (int) $positionId . ']' . ($multi ? '[]' : ''); ?>
            <fieldset class="card shadow-sm mb-4<?= $motion ? ' ballot-motion' : '' ?>">
                <legend class="card-header bg-body mb-0 py-3 fs-6">
                    <?php if ($motion): ?><span class="badge text-bg-warning mb-1">Motion</span><?php endif; ?>
                    <span class="d-block h6 mb-0 break"><?= View::e($position['title']) ?></span>
                    <?php if ($position['description'] !== null): ?>
                        <span class="d-block small text-body-secondary fw-normal mt-1 multiline"><?= View::e($position['description']) ?></span>
                    <?php endif; ?>
                    <?php if ($multi): ?>
                        <span class="d-block small fw-semibold text-primary mt-1">Choose up to <?= (int) $position['seats'] ?></span>
                    <?php endif; ?>
                </legend>
                <div class="list-group list-group-flush">
                    <?php foreach ($position['candidates'] as $candidateId => $candidate): ?>
                        <?php $id = "choice-{$positionId}-{$candidateId}"; ?>
                        <div class="list-group-item ballot-option py-3">
                            <label class="d-flex align-items-center gap-3 w-100" for="<?= $id ?>">
                                <input class="form-check-input" type="<?= $type ?>" id="<?= $id ?>" name="<?= $name ?>" value="<?= (int) $candidateId ?>"<?= $multi ? '' : ' required' ?>
                                       <?= $picked !== null && in_array($candidateId, $picked, true) ? 'checked' : '' ?>>
                                <?php if (!$motion): ?><?= $photo($candidate) ?><?php endif; ?>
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
                            <input class="form-check-input" type="<?= $type ?>" id="choice-<?= (int) $positionId ?>-0" name="<?= $name ?>" value="0"
                                   <?= $picked === [] ? 'checked' : '' ?>>
                            <span class="text-body-secondary">Abstain</span>
                        </label>
                    </div>
                </div>
            </fieldset>
        <?php endforeach; ?>
        <button class="btn btn-primary btn-lg w-100" type="submit">Review my vote</button>
    </form>

    <?php if ($base === 'vote'): ?>
        <form class="text-center mt-3" method="post" action="<?= View::e(View::url('vote/leave')) ?>">
            <?= Csrf::field() ?>
            <button class="btn btn-link text-body-secondary" type="submit">Leave without voting</button>
        </form>
    <?php endif; ?>
</div>
