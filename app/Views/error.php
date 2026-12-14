<?php use App\Core\View; ?>
<h1><?= View::e($title) ?></h1>
<p><?= View::e($message) ?></p>
<p><a href="<?= View::e(View::url()) ?>">Back to home</a></p>
