<?php

// Group and weight fields for one voter. Expects $groups, $election, $prefix (for ids), $group and $weight.

use App\Core\View;

$size = $size ?? '';
?>
<?php if ($groups !== []): ?>
    <div class="mb-2">
        <label class="form-label small mb-1" for="<?= $prefix ?>group">Group <span class="text-body-secondary">(optional)</span></label>
        <select class="form-select<?= $size ?>" id="<?= $prefix ?>group" name="group_id">
            <option value="">No group</option>
            <?php foreach ($groups as $g): ?>
                <option value="<?= $g['id'] ?>"<?= (string) $g['id'] === (string) ($group ?? '') ? ' selected' : '' ?>><?= View::e($g['path']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
<?php endif; ?>
<?php if ($election['weighted']): ?>
    <div class="mb-2">
        <label class="form-label small mb-1" for="<?= $prefix ?>weight">Weight <span class="text-body-secondary">(shares or units)</span></label>
        <input class="form-control<?= $size ?>" id="<?= $prefix ?>weight" name="weight" type="number" min="1" step="1" inputmode="numeric" value="<?= View::e((string) ($weight ?? '1')) ?>">
    </div>
<?php endif; ?>
