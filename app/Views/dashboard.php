<?php

use App\Core\Role;
use App\Core\View;

$icons = [
    'plus'    => '<path d="M12 5v14M5 12h14"/>',
    'ballot'  => '<rect x="5" y="3" width="14" height="10" rx="2"/><path d="M9 8l2 2 4-4M3 13h18v8H3z"/>',
    'users'   => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.6 3.4-5.5 6.5-5.5s5.7 1.9 6.5 5.5M16 4.8a3.5 3.5 0 010 6.4M18 14.8c1.8.7 3 2.5 3.5 5.2"/>',
    'check'   => '<path d="M4 12.5l5 5L20 6.5"/>',
    'chart'   => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
    'link'    => '<path d="M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1"/>',
    'log'     => '<path d="M6 3h9l4 4v14H6zM14 3v5h5M9 13h7M9 17h7"/>',
    'staff'   => '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4-6 8-6s7 2 8 6"/>',
    'gear'    => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M4.9 19.1L7 17M17 7l2.1-2.1"/>',
    'arrow'   => '<path d="M5 12h14M13 6l6 6-6 6"/>',
];
$icon = fn (string $name, int $size = 22): string => '<svg class="icon" viewBox="0 0 24 24" width="' . $size . '" height="' . $size
    . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
    . $icons[$name] . '</svg>';
$url = fn (string $path): string => View::e(View::url($path));
$percent = fn (int $part, int $whole): int => $whole === 0 ? 0 : (int) round($part * 100 / $whole);

$hour = (int) (new DateTimeImmutable('now', $timezone))->format('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$firstName = strtok($user['name'], ' ') ?: $user['name'];
$canManage = Role::allows('elections.manage');

$all = array_merge($groups['live'], $groups['setup'], $groups['closed']);
$nextDraft = $groups['setup'][0] ?? null;
$lastClosed = $groups['closed'][0] ?? null;

$sections = [
    'live'   => ['Voting now', 'Open and paused elections.'],
    'setup'  => ['Being set up', 'Drafts. Follow the next step until they are ready to open.'],
    'closed' => ['Closed', 'Finished elections with results.'],
];
?>
<div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-4">
    <div>
        <p class="text-body-secondary mb-1"><?= View::e($user['organization_name']) ?> · <?= View::e(Role::LABELS[$user['role']]) ?></p>
        <h1 class="h2 fw-bold mb-0"><?= View::e("{$greeting}, {$firstName}") ?></h1>
    </div>
    <?php if ($canManage): ?>
        <a class="btn btn-primary btn-lg d-inline-flex align-items-center gap-2" href="<?= $url('elections/new') ?>"><?= $icon('plus', 20) ?> New election</a>
    <?php endif; ?>
</div>

<?php if ($all === []): ?>
    <section class="card border-0 shadow-sm dash-welcome mb-4">
        <div class="card-body p-4 p-lg-5">
            <div class="row g-4 align-items-center">
                <div class="col-lg-5">
                    <h2 class="h3 fw-bold">Run your first election</h2>
                    <p class="text-body-secondary">Set it up once, open it, and voters on your register vote with their ID and a one-time code. Results appear when you close it.</p>
                    <?php if ($canManage): ?>
                        <a class="btn btn-primary btn-lg" href="<?= $url('elections/new') ?>">Create an election</a>
                    <?php else: ?>
                        <p class="mb-0">An administrator or election manager creates elections.</p>
                    <?php endif; ?>
                </div>
                <div class="col-lg-7">
                    <ol class="dash-howto list-unstyled mb-0">
                        <?php foreach (['Name it and set voting times', 'Add positions and candidates', 'Import your voter register', 'Send or print voting codes', 'Open voting, then close it for results'] as $i => $text): ?>
                            <li><span class="num"><?= $i + 1 ?></span><?= View::e($text) ?></li>
                        <?php endforeach; ?>
                    </ol>
                </div>
            </div>
        </div>
    </section>
<?php else: ?>

<div class="row g-3 mb-4">
    <?php foreach ([
        ['Elections', $totals['elections'], count($groups['setup']) . ' being set up', 'ballot'],
        ['Voting now', $totals['live'], $totals['live'] === 1 ? 'election open or paused' : 'elections open or paused', 'check'],
        ['Registered voters', $totals['voters'], 'in elections that have opened', 'users'],
        ['Votes cast', $totals['ballots'], $totals['voters'] > 0 ? $percent($totals['voted'], $totals['voters']) . '% turnout on registers' : 'across your elections', 'chart'],
    ] as [$label, $value, $sub, $name]): ?>
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100 dash-stat">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <span class="text-body-secondary small fw-semibold"><?= View::e($label) ?></span>
                        <span class="dash-stat-icon"><?= $icon($name, 18) ?></span>
                    </div>
                    <div class="dash-stat-value"><?= number_format($value) ?></div>
                    <div class="small text-body-secondary"><?= View::e($sub) ?></div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php
$actions = [];
if ($canManage) {
    $actions[] = ['elections/new', 'plus', 'New election', 'Start a draft'];
}
if ($nextDraft !== null && $nextDraft['next'] !== null && $canManage) {
    $actions[] = ["elections/{$nextDraft['id']}{$nextDraft['next']['path']}", 'ballot', 'Continue setup', $nextDraft['title']];
}
if ($nextDraft !== null && Role::allows('voters.view')) {
    $actions[] = ["elections/{$nextDraft['id']}/voters#add-voters", 'users', 'Voter register', $nextDraft['title']];
}
$actions[] = ['vote', 'link', 'Voting page', 'The link you give voters'];
if ($lastClosed !== null && Role::allows('results.view')) {
    $actions[] = ["elections/{$lastClosed['id']}/results", 'chart', 'Latest results', $lastClosed['title']];
}
if (Role::allows('audit.view')) {
    $actions[] = ['audit', 'log', 'Audit log', 'Everything staff did'];
}
if (Role::allows('organization.manage')) {
    $actions[] = ['staff', 'staff', 'Staff', 'Who can help run elections'];
    $actions[] = ['settings', 'gear', 'Settings', 'Name and time zone'];
}
?>
<h2 class="h5 fw-bold mb-3">Quick actions</h2>
<div class="row g-3 mb-5">
    <?php foreach ($actions as [$path, $name, $label, $sub]): ?>
        <div class="col-12 col-sm-6 col-lg-4 col-xl-3">
            <a class="card border-0 shadow-sm h-100 dash-action" href="<?= $url($path) ?>">
                <div class="card-body d-flex gap-3 align-items-center">
                    <span class="dash-action-icon"><?= $icon($name) ?></span>
                    <span class="min-w-0">
                        <span class="d-block fw-semibold"><?= View::e($label) ?></span>
                        <span class="d-block small text-body-secondary text-truncate"><?= View::e($sub) ?></span>
                    </span>
                </div>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-4">
    <div class="<?= $activity !== [] ? 'col-xl-8' : 'col-12' ?>">
        <?php foreach ($sections as $key => [$heading, $explain]): ?>
            <?php if ($groups[$key] === []) {
                continue;
            } ?>
            <section class="mb-4">
                <div class="d-flex align-items-baseline gap-2 mb-2">
                    <h2 class="h5 fw-bold mb-0"><?= View::e($heading) ?></h2>
                    <span class="badge rounded-pill text-bg-light border"><?= count($groups[$key]) ?></span>
                </div>
                <p class="small text-body-secondary mb-3"><?= View::e($explain) ?></p>
                <div class="row g-3">
                    <?php foreach ($groups[$key] as $election):
                        $c = $election['counts'];
                        $doneSteps = count(array_filter($election['steps'], fn ($s) => $s['done']));
                        $base = "elections/{$election['id']}"; ?>
                        <div class="col-md-6">
                            <article class="card border-0 shadow-sm h-100 dash-election">
                                <div class="card-body d-flex flex-column">
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                        <h3 class="h6 fw-bold mb-0 break"><a class="text-reset text-decoration-none" href="<?= $url($base) ?>"><?= View::e($election['title']) ?></a></h3>
                                        <?= View::status($election['status']) ?>
                                    </div>
                                    <?php if ($election['timing'] !== null): ?>
                                        <p class="small text-body-secondary mb-2"><?= View::e($election['timing']) ?></p>
                                    <?php endif; ?>

                                    <?php if ($key === 'setup'): ?>
                                        <div class="dash-steps my-2" aria-label="<?= $doneSteps ?> of <?= count($election['steps']) ?> steps done">
                                            <?php foreach ($election['steps'] as $step): ?>
                                                <span class="<?= $step['done'] ? 'done' : '' ?><?= $election['next'] !== null && $step['key'] === $election['next']['key'] ? ' current' : '' ?>" title="<?= View::e($step['label']) ?>"></span>
                                            <?php endforeach; ?>
                                        </div>
                                        <p class="small mb-3">
                                            <span class="text-body-secondary">Next:</span>
                                            <strong><?= View::e($election['next']['label'] ?? '') ?></strong>
                                            <span class="text-body-secondary">· <?= View::e($election['next']['hint'] ?? '') ?></span>
                                        </p>
                                    <?php else: ?>
                                        <div class="d-flex justify-content-between small mb-1 mt-1">
                                            <?php if ($election['access'] === 'public_device'): ?>
                                                <span><strong><?= number_format($c['ballots']) ?></strong> public votes</span>
                                                <span class="badge text-bg-light border">Public</span>
                                            <?php else: ?>
                                                <span><strong><?= number_format($c['voted']) ?></strong> of <?= number_format($c['voters']) ?> voted</span>
                                                <span class="fw-semibold"><?= $percent($c['voted'], $c['voters']) ?>%</span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($election['access'] !== 'public_device'): ?>
                                            <progress class="result-bar mb-3" max="<?= max(1, $c['voters']) ?>" value="<?= $c['voted'] ?>"></progress>
                                        <?php else: ?>
                                            <div class="mb-3"></div>
                                        <?php endif; ?>
                                    <?php endif; ?>

                                    <div class="mt-auto d-flex flex-wrap gap-2">
                                        <?php if ($key === 'setup' && $election['next'] !== null): ?>
                                            <a class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1" href="<?= $url($base . $election['next']['path']) ?>">
                                                <?= View::e($election['next']['key'] === 'open' ? 'Review and open' : 'Continue: ' . $election['next']['label']) ?> <?= $icon('arrow', 16) ?>
                                            </a>
                                        <?php elseif ($key === 'closed' && Role::allows('results.view')): ?>
                                            <a class="btn btn-primary btn-sm" href="<?= $url("{$base}/results") ?>">View results</a>
                                        <?php else: ?>
                                            <?php if ($election['live_results'] && Role::allows('results.view')): ?>
                                                <a class="btn btn-danger btn-sm" href="<?= $url("{$base}/results") ?>">● Live results</a>
                                            <?php endif; ?>
                                            <a class="btn btn-primary btn-sm" href="<?= $url($base) ?>">Manage voting</a>
                                        <?php endif; ?>
                                        <?php if (Role::allows('voters.view')): ?>
                                            <a class="btn btn-outline-secondary btn-sm" href="<?= $url("{$base}/voters") ?>">Voters</a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </article>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </div>

    <?php if ($activity !== []): ?>
        <aside class="col-xl-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-baseline mb-3">
                        <h2 class="h5 fw-bold mb-0">Recent activity</h2>
                        <a class="small" href="<?= $url('audit') ?>">Full log</a>
                    </div>
                    <ul class="list-unstyled mb-0 dash-activity">
                        <?php foreach ($activity as $entry): ?>
                            <li>
                                <span class="d-block fw-semibold small"><?= View::e(ucfirst(str_replace(['.', '_'], ' ', $entry['action']))) ?></span>
                                <span class="d-block small text-body-secondary break">
                                    <?= View::e($entry['name'] ?? 'Someone') ?> ·
                                    <?= View::e((new DateTimeImmutable('@' . (int) $entry['at']))->setTimezone($timezone)->format('M j, g:i A')) ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </aside>
    <?php endif; ?>
</div>
