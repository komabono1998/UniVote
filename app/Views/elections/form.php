<?php

use App\Core\Csrf;
use App\Core\View;

$action = $election ? "elections/{$election['id']}" : 'elections';
$back = $election ? "elections/{$election['id']}" : 'dashboard';
?>
<div class="readable">
    <h1 class="h3 mb-3"><?= View::e($title) ?></h1>

    <form class="card card-body shadow-sm mb-3" method="post" action="<?= View::e(View::url($action)) ?>">
        <?= Csrf::field() ?>

        <div class="mb-3">
            <label class="form-label" for="title">Title</label>
            <input class="form-control<?= View::invalid($errors, 'title') ?>" id="title" name="title" maxlength="200" required value="<?= View::e($old['title'] ?? '') ?>">
            <?= View::feedback($errors, 'title') ?>
        </div>

        <div class="mb-3">
            <label class="form-label" for="description">Description <span class="text-body-secondary">(optional)</span></label>
            <textarea class="form-control<?= View::invalid($errors, 'description') ?>" id="description" name="description" maxlength="2000" rows="3"><?= View::e($old['description'] ?? '') ?></textarea>
            <?= View::feedback($errors, 'description') ?>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-sm-6">
                <label class="form-label" for="starts_at">Voting starts <span class="text-body-secondary">(optional)</span></label>
                <input class="form-control<?= View::invalid($errors, 'starts_at') ?>" id="starts_at" name="starts_at" type="datetime-local" value="<?= View::e($old['starts_at'] ?? '') ?>">
                <?= View::feedback($errors, 'starts_at') ?>
            </div>
            <div class="col-sm-6">
                <label class="form-label" for="ends_at">Voting ends <span class="text-body-secondary">(optional)</span></label>
                <input class="form-control<?= View::invalid($errors, 'ends_at') ?>" id="ends_at" name="ends_at" type="datetime-local" value="<?= View::e($old['ends_at'] ?? '') ?>">
                <?= View::feedback($errors, 'ends_at') ?>
            </div>
        </div>

        <div class="form-check mb-4">
            <input class="form-check-input" id="live_results" name="live_results" type="checkbox" value="1"<?= ($old['live_results'] ?? '1') === '1' ? ' checked' : '' ?>>
            <label class="form-check-label" for="live_results">Show live results to staff while voting is open</label>
            <div class="form-text">The count moves on in steps of several ballots, so no one can see how the last person voted. Final results always appear after closing.</div>
        </div>

        <div class="d-flex gap-2">
            <button class="btn btn-primary" type="submit"><?= $election ? 'Save changes' : 'Create election' ?></button>
            <a class="btn btn-outline-secondary" href="<?= View::e(View::url($back)) ?>">Cancel</a>
        </div>
    </form>
</div>
