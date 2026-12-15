<?php

use App\Core\Role;
use App\Core\View;

$url = fn (string $path = ''): string => View::e(View::url("elections/{$election['id']}{$path}"));
?>
<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= View::e(View::url('dashboard')) ?>">Dashboard</a></li>
        <li class="breadcrumb-item break"><a href="<?= $url() ?>"><?= View::e($election['title']) ?></a></li>
        <li class="breadcrumb-item active" aria-current="page">Live results</li>
    </ol>
</nav>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <h1 class="h3 mb-0">Live results</h1>
        <span class="live-badge"><span class="live-dot" aria-hidden="true"></span> Live</span>
    </div>
    <div class="d-flex align-items-center gap-3">
        <span class="small text-body-secondary" id="live-updated" aria-live="polite">Updates every 10 seconds</span>
        <a class="btn btn-outline-secondary btn-sm" href="<?= $url('/results') ?>">Refresh now</a>
        <?php if (Role::allows('elections.control')): ?>
            <a class="btn btn-outline-primary btn-sm" href="<?= $url('#voting') ?>">Pause or close voting</a>
        <?php endif; ?>
    </div>
</div>

<div id="live-results" data-source="<?= $url('/results?part=live') ?>" data-final="<?= $url('/results') ?>">
    <?= View::partial('elections/_live', compact('election', 'state', 'every', 'results', 'counted', 'ballots', 'next', 'voters', 'voted', 'quorum', 'groups', 'labels', 'turnout')) ?>
</div>

<script src="<?= View::e(View::url('assets/live.js')) ?>"></script>
