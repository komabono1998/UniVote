<?php

use App\Core\Csrf;
use App\Core\View;

?>
<h1>Review your vote</h1>
<p><?= View::e($voter['title']) ?>. Nothing is recorded until you cast it, and it cannot be changed afterwards.</p>

<form method="post" action="<?= View::e(View::url('vote/cast')) ?>">
    <?= Csrf::field() ?>
    <div class="card">
        <?php foreach ($positions as $positionId => $position): ?>
            <h3><?= View::e($position['title']) ?></h3>
            <p><?= View::e($position['candidates'][$choices[$positionId]]['name'] ?? 'Abstain') ?></p>
            <input type="hidden" name="choice[<?= (int) $positionId ?>]" value="<?= (int) $choices[$positionId] ?>">
        <?php endforeach; ?>
    </div>
    <button type="submit">Cast my vote</button>
    <button class="link" type="submit" formaction="<?= View::e(View::url('vote/ballot')) ?>">Change my choices</button>
</form>
