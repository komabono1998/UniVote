<?php use App\Core\View; ?>
<div class="narrow text-center py-5">
    <h1 class="h3"><?= View::e($title) ?></h1>
    <p class="text-body-secondary"><?= View::e($message) ?></p>
    <a class="btn btn-outline-secondary" href="<?= View::e(View::url()) ?>">Back to home</a>
</div>
