<?php use App\Core\View; ?>
<h1>New voting code</h1>
<p>For <?= View::e($voter['identifier']) ?><?= $voter['name'] !== null ? ' (' . View::e($voter['name']) . ')' : '' ?>. Any earlier code no longer works.</p>
<p class="card code"><?= View::e($code) ?></p>
<p>Copy it now: it cannot be shown again.</p>
<p><a href="<?= View::e(View::url("elections/{$election['id']}/voters")) ?>">Back to voters</a></p>
