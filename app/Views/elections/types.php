<?php

use App\Core\View;

$icons = [
    'student'     => '<path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11v5c0 1.5 2.7 3 6 3s6-1.5 6-3v-5M22 9v6"/>',
    'association' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.6 3.4-5.5 6.5-5.5s5.7 1.9 6.5 5.5M16 4.8a3.5 3.5 0 010 6.4M18 14.8c1.8.7 3 2.5 3.5 5.2"/>',
    'cooperative' => '<path d="M3 21h18M5 21V10l7-5 7 5v11M9 21v-6h6v6"/>',
    'community'   => '<path d="M12 21s-7-6.2-7-11.5a7 7 0 0114 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
    'public'      => '<path d="M12 2l2.9 6.2 6.6.6-5 4.5 1.5 6.6L12 16.6 6 19.9l1.5-6.6-5-4.5 6.6-.6z"/>',
    'general'     => '<path d="M12 5v14M5 12h14"/>',
];
?>
<div class="mx-auto types-page">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= View::e(View::url('dashboard')) ?>">Dashboard</a></li>
            <li class="breadcrumb-item active" aria-current="page">New election</li>
        </ol>
    </nav>
    <h1 class="h3 fw-bold mb-1">What kind of election is it?</h1>
    <p class="text-body-secondary mb-4">This fills in sensible starting points: group names, suggested positions and voting rules. You can change all of them.</p>

    <div class="row g-3">
        <?php foreach ($types as $key => $type): ?>
            <div class="col-md-6">
                <a class="card border-0 shadow-sm h-100 dash-action type-card" href="<?= View::e(View::url('elections/new') . '?type=' . $key) ?>">
                    <div class="card-body d-flex gap-3 p-4">
                        <span class="dash-action-icon"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $icons[$key] ?></svg></span>
                        <span>
                            <span class="d-block h6 fw-bold mb-1"><?= View::e($type['label']) ?></span>
                            <span class="d-block small text-body-secondary mb-2"><?= View::e($type['explain']) ?></span>
                            <span class="d-block small"><span class="text-body-secondary">Groups:</span> <?= View::e(implode(' → ', $type['groups'])) ?></span>
                            <?php if ($type['positions'] !== []): ?>
                                <span class="d-block small"><span class="text-body-secondary">Suggests:</span>
                                    <?= View::e(implode(', ', array_slice(array_column($type['positions'], 0), 0, 3))) ?><?= count($type['positions']) > 3 ? '…' : '' ?></span>
                            <?php endif; ?>
                        </span>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
</div>
