<?php

use App\Core\Csrf;
use App\Core\View;

$action = $election ? "elections/{$election['id']}" : 'elections';
$back = $election ? "elections/{$election['id']}" : 'dashboard';
$error = fn (string $key): string => isset($errors[$key]) ? '<p class="error">' . View::e($errors[$key]) . '</p>' : '';
?>
<h1><?= View::e($title) ?></h1>

<form class="card" method="post" action="<?= View::e(View::url($action)) ?>">
    <?= Csrf::field() ?>

    <label for="title">Title</label>
    <input id="title" name="title" maxlength="200" required value="<?= View::e($old['title'] ?? '') ?>">
    <?= $error('title') ?>

    <label for="description">Description (optional)</label>
    <textarea id="description" name="description" maxlength="2000" rows="3"><?= View::e($old['description'] ?? '') ?></textarea>
    <?= $error('description') ?>

    <label for="starts_at">Voting starts (optional)</label>
    <input id="starts_at" name="starts_at" type="datetime-local" value="<?= View::e($old['starts_at'] ?? '') ?>">
    <?= $error('starts_at') ?>

    <label for="ends_at">Voting ends (optional)</label>
    <input id="ends_at" name="ends_at" type="datetime-local" value="<?= View::e($old['ends_at'] ?? '') ?>">
    <?= $error('ends_at') ?>

    <button type="submit"><?= $election ? 'Save changes' : 'Create election' ?></button>
</form>

<p><a href="<?= View::e(View::url($back)) ?>">Cancel</a></p>
