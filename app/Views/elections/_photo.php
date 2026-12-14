<?php

// A candidate's photo, or their initial when there is none. Expects $candidate and optional $size ('' or 'lg').

use App\Core\View;

$size ??= '';
?>
<?php if (($candidate['photo'] ?? null) !== null): ?>
    <img class="candidate-photo <?= $size ?>" src="<?= View::e(View::url("photos/{$candidate['photo']}")) ?>" alt="" width="56" height="56">
<?php else: ?>
    <span class="candidate-photo candidate-initial <?= $size ?>" aria-hidden="true"><?= View::e(mb_strtoupper(mb_substr($candidate['name'], 0, 1))) ?></span>
<?php endif; ?>
