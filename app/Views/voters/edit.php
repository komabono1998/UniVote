<?php

use App\Core\Csrf;
use App\Core\View;

$draft = $election['status'] === 'draft';
$back = View::e(View::url("elections/{$election['id']}/voters"));
?>
<div class="narrow">
    <h1 class="h3 mb-3">Edit voter</h1>

    <form class="card card-body shadow-sm mb-3" method="post" action="<?= View::e(View::url("elections/{$election['id']}/voters/{$voter['id']}")) ?>">
        <?= Csrf::field() ?>
        <?php if ($error !== null): ?>
            <div class="alert alert-danger py-2" role="alert"><?= View::e($error) ?></div>
        <?php endif; ?>
        <div class="mb-3">
            <label class="form-label" for="identifier">Identifier</label>
            <input class="form-control" id="identifier" name="identifier" maxlength="190" required value="<?= View::e($old['identifier']) ?>"<?= $draft ? '' : ' readonly aria-describedby="identifier-help"' ?>>
            <?php if (!$draft): ?>
                <div class="form-text" id="identifier-help">The identifier cannot change once the election has opened.</div>
            <?php endif; ?>
        </div>
        <div class="mb-3">
            <label class="form-label" for="name">Name <span class="text-body-secondary">(optional)</span></label>
            <input class="form-control" id="name" name="name" maxlength="150" value="<?= View::e($old['name']) ?>">
        </div>
        <div class="mb-3">
            <label class="form-label" for="email">Email <span class="text-body-secondary">(optional)</span></label>
            <input class="form-control" id="email" name="email" type="email" maxlength="190" value="<?= View::e($old['email']) ?>" aria-describedby="email-help">
            <div class="form-text" id="email-help">After fixing an address, use “Email code” on the voter list to send them a new code.</div>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-primary" type="submit">Save</button>
            <a class="btn btn-outline-secondary" href="<?= $back ?>">Cancel</a>
        </div>
    </form>
</div>
