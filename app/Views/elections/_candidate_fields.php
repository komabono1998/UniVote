<?php

// Fields shared by the add and edit candidate forms. Expects $candidate (or null) and a unique $prefix for ids.

use App\Core\View;

$value = fn (string $key): string => View::e($candidate[$key] ?? '');
?>
<div class="mb-2">
    <label class="form-label small mb-1" for="<?= $prefix ?>-name">Name</label>
    <input class="form-control form-control-sm" id="<?= $prefix ?>-name" name="name" maxlength="150" required value="<?= $value('name') ?>">
</div>
<div class="mb-2">
    <label class="form-label small mb-1" for="<?= $prefix ?>-description">Short description <span class="text-body-secondary">(optional, shown on the ballot)</span></label>
    <textarea class="form-control form-control-sm" id="<?= $prefix ?>-description" name="description" maxlength="2000" rows="2"><?= $value('description') ?></textarea>
</div>
<div class="mb-2">
    <label class="form-label small mb-1" for="<?= $prefix ?>-manifesto">Manifesto <span class="text-body-secondary">(optional, voters can expand it)</span></label>
    <textarea class="form-control form-control-sm" id="<?= $prefix ?>-manifesto" name="manifesto" maxlength="10000" rows="4"><?= $value('manifesto') ?></textarea>
</div>
<div class="mb-2">
    <label class="form-label small mb-1" for="<?= $prefix ?>-photo">Photo <span class="text-body-secondary">(optional; JPEG, PNG or WebP, up to 2 MB)</span></label>
    <input class="form-control form-control-sm" id="<?= $prefix ?>-photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp">
</div>
<?php if (($candidate['photo'] ?? null) !== null): ?>
    <div class="form-check mb-2 small">
        <input class="form-check-input" id="<?= $prefix ?>-remove-photo" name="remove_photo" type="checkbox" value="1">
        <label class="form-check-label" for="<?= $prefix ?>-remove-photo">Remove the current photo</label>
    </div>
<?php endif; ?>
