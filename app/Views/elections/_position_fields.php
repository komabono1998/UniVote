<?php

// Settings of one position. Expects $position (null for a new one), $groups, $labels and $prefix.

use App\Core\View;

$kind = $position['kind'] ?? 'candidates';
$isNew = $position === null;
?>
<?php if ($isNew): ?>
    <fieldset class="mb-3">
        <legend class="form-label small mb-1">What do people vote on?</legend>
        <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="kind" id="<?= $prefix ?>kind-c" value="candidates" checked>
            <label class="form-check-label small" for="<?= $prefix ?>kind-c">Candidates for a post</label>
        </div>
        <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="kind" id="<?= $prefix ?>kind-m" value="motion">
            <label class="form-check-label small" for="<?= $prefix ?>kind-m">A motion: Yes or No</label>
        </div>
    </fieldset>
<?php endif; ?>

<div class="mb-2">
    <label class="form-label small mb-1" for="<?= $prefix ?>description"><?= $kind === 'motion' ? 'Wording of the motion' : 'Description' ?> <span class="text-body-secondary">(optional)</span></label>
    <textarea class="form-control form-control-sm" id="<?= $prefix ?>description" name="description" rows="2" maxlength="2000"
              placeholder="<?= $isNew ? 'For a motion: That the audited accounts be approved.' : '' ?>"><?= View::e((string) ($position['description'] ?? '')) ?></textarea>
</div>

<div class="row g-2 mb-2">
    <?php if ($kind !== 'motion'): ?>
        <div class="col-sm-4">
            <label class="form-label small mb-1" for="<?= $prefix ?>seats">Seats</label>
            <input class="form-control form-control-sm" id="<?= $prefix ?>seats" name="seats" type="number" min="1" max="20" value="<?= (int) ($position['seats'] ?? 1) ?>" aria-describedby="<?= $prefix ?>seats-help">
            <div class="form-text" id="<?= $prefix ?>seats-help">Voters choose up to this many.</div>
        </div>
    <?php endif; ?>
    <div class="<?= $kind !== 'motion' ? 'col-sm-8' : 'col-12' ?>">
        <label class="form-label small mb-1" for="<?= $prefix ?>group">Who votes on it</label>
        <select class="form-select form-select-sm" id="<?= $prefix ?>group" name="group_id"<?= $groups === [] ? ' aria-describedby="' . $prefix . 'group-help"' : '' ?>>
            <option value="">Every voter</option>
            <?php foreach ($groups as $g): ?>
                <option value="<?= $g['id'] ?>"<?= (int) ($position['group_id'] ?? 0) === $g['id'] ? ' selected' : '' ?>>Only <?= View::e($labels[$g['level'] - 1] ?? 'group') ?>: <?= View::e($g['path']) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if ($groups === []): ?>
            <div class="form-text" id="<?= $prefix ?>group-help">Add voter groups to limit a position to one <?= View::e(strtolower($labels[1] ?? $labels[0] ?? 'group')) ?>.</div>
        <?php endif; ?>
    </div>
</div>

<?php if ($kind === 'motion' || $isNew): ?>
    <div class="mb-2">
        <label class="form-label small mb-1" for="<?= $prefix ?>pass">A motion passes with</label>
        <select class="form-select form-select-sm" id="<?= $prefix ?>pass" name="pass_rule">
            <option value="majority"<?= ($position['pass_rule'] ?? 'majority') === 'majority' ? ' selected' : '' ?>>More Yes than No (simple majority)</option>
            <option value="two_thirds"<?= ($position['pass_rule'] ?? '') === 'two_thirds' ? ' selected' : '' ?>>At least two thirds Yes (for example a constitution change)</option>
        </select>
        <?php if ($isNew): ?><div class="form-text">Only used for motions. Abstentions do not count either way.</div><?php endif; ?>
    </div>
<?php endif; ?>
