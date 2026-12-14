<?php

use App\Core\Csrf;
use App\Core\View;

?>
<p><?= View::e($voter['organization_name']) ?></p>
<h1><?= View::e($voter['title']) ?></h1>
<p><?= $voter['name'] !== null ? 'Voting as ' . View::e($voter['name']) . '. ' : '' ?>Choose one option for each position.</p>

<?php if ($error !== null): ?>
    <p class="flash flash-error" role="alert"><?= View::e($error) ?></p>
<?php endif; ?>

<form method="post" action="<?= View::e(View::url('vote/review')) ?>">
    <?= Csrf::field() ?>
    <?php foreach ($positions as $positionId => $position): ?>
        <fieldset class="card">
            <legend><?= View::e($position['title']) ?></legend>
            <?php foreach ($position['candidates'] as $candidateId => $candidate): ?>
                <label class="option">
                    <input type="radio" name="choice[<?= (int) $positionId ?>]" value="<?= (int) $candidateId ?>" required
                           <?= ($choices[$positionId] ?? null) === $candidateId ? 'checked' : '' ?>>
                    <span>
                        <?= View::e($candidate['name']) ?>
                        <?php if ($candidate['description'] !== null): ?>
                            <small class="multiline"><?= View::e($candidate['description']) ?></small>
                        <?php endif; ?>
                    </span>
                </label>
            <?php endforeach; ?>
            <label class="option">
                <input type="radio" name="choice[<?= (int) $positionId ?>]" value="0"
                       <?= ($choices[$positionId] ?? null) === 0 ? 'checked' : '' ?>>
                <span>Abstain</span>
            </label>
        </fieldset>
    <?php endforeach; ?>
    <button type="submit">Review my vote</button>
</form>

<form method="post" action="<?= View::e(View::url('vote/leave')) ?>">
    <?= Csrf::field() ?>
    <p><button class="link" type="submit">Leave without voting</button></p>
</form>
