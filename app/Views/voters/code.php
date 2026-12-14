<?php use App\Core\View; ?>
<div class="narrow">
    <h1 class="h3">New voting code</h1>
    <p>For <?= View::e($voter['identifier']) ?><?= $voter['name'] !== null ? ' (' . View::e($voter['name']) . ')' : '' ?>. Any earlier code no longer works.</p>
    <div class="card card-body shadow-sm mb-3 code"><span class="code-display"><?= View::e($code) ?></span></div>
    <p class="small text-body-secondary">The voter signs in with their voter ID, <strong><?= View::e($voter['identifier']) ?></strong>, and this code.</p>
    <div class="alert alert-warning py-2">Copy it now: it cannot be shown again.</div>
    <a class="btn btn-outline-secondary" href="<?= View::e(View::url("elections/{$election['id']}/voters")) ?>">Back to voters</a>
</div>
