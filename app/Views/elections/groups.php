<?php

use App\Core\Csrf;
use App\Core\Role;
use App\Core\View;

$url = fn (string $path = ''): string => View::e(View::url("elections/{$election['id']}{$path}"));
$draft = $election['status'] === 'draft' && Role::allows('elections.manage');
$levelsUsed = $groups === [] ? 0 : max(array_column($groups, 'level'));
$example = [
    'student'     => "College of Health Sciences / School of Medicine / MBChB Year 1\nCollege of Health Sciences / School of Nursing\nFaculty of Science / Physics",
    'association' => "Northern Region / Gulu Branch\nNorthern Region / Lira Branch\nCentral Region / Kampala Branch",
    'cooperative' => "Northern Region / Gulu Branch\nCentral Region / Kampala Branch\nOrdinary members",
    'community'   => "Gulu / Bardege / Layibi\nGulu / Laroo / Pece",
][$election['type']] ?? "Group A / Subgroup 1\nGroup A / Subgroup 2\nGroup B";
?>
<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= View::e(View::url('dashboard')) ?>">Dashboard</a></li>
        <li class="breadcrumb-item break"><a href="<?= $url() ?>"><?= View::e($election['title']) ?></a></li>
        <li class="breadcrumb-item active" aria-current="page">Voter groups</li>
    </ol>
</nav>

<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div>
        <h1 class="h3 mb-1">Voter groups <span class="badge rounded-pill text-bg-light border align-middle fs-6"><?= count($groups) ?></span></h1>
        <p class="text-body-secondary mb-0 readable">
            Optional. Use groups such as <?= View::e(strtolower(implode(', ', $labels))) ?> to give some positions only to the voters in one group,
            and to see turnout for each group.
        </p>
    </div>
    <a class="btn btn-outline-secondary btn-sm" href="<?= $url('/voters') ?>">Voters</a>
</div>

<?php if (!empty($next)): ?>
    <div class="next-bar d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <span><strong>What's next for this election:</strong> <?= View::e(preg_replace('/^Next: /', '', $next[0])) ?></span>
        <a class="btn btn-primary btn-sm" href="<?= View::e(View::url($next[1])) ?>"><?= View::e($next[0]) ?> →</a>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <h2 class="h6 fw-bold mb-3">All groups</h2>
                <?php if ($groups === []): ?>
                    <p class="text-body-secondary mb-0">No groups yet. Everyone votes on every position until you add some.</p>
                <?php else: ?>
                    <ul class="list-unstyled mb-0 group-tree">
                        <?php foreach ($groups as $group):
                            $t = $turnout[$group['id']]; ?>
                            <li class="group-row level-<?= $group['level'] ?>">
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <span class="badge text-bg-light border"><?= View::e($labels[$group['level'] - 1] ?? 'Group') ?></span>
                                    <strong class="break"><?= View::e($group['name']) ?></strong>
                                    <span class="small text-body-secondary ms-auto">
                                        <?= number_format($t['voters']) ?> voter<?= $t['voters'] === 1 ? '' : 's' ?>
                                        <?php if ($election['status'] !== 'draft'): ?>· <?= number_format($t['voted']) ?> voted<?php endif; ?>
                                        <?php if (!empty($positions[$group['id']])): ?>· <?= $positions[$group['id']] ?> position<?= $positions[$group['id']] === 1 ? '' : 's' ?><?php endif; ?>
                                    </span>
                                    <?php if ($draft): ?>
                                        <details class="group-actions">
                                            <summary class="small">Edit</summary>
                                            <div class="d-flex flex-wrap gap-2 mt-2">
                                                <form class="d-flex gap-2" method="post" action="<?= $url("/groups/{$group['id']}") ?>">
                                                    <?= Csrf::field() ?>
                                                    <input class="form-control form-control-sm" name="name" maxlength="120" required value="<?= View::e($group['name']) ?>" aria-label="New name">
                                                    <button class="btn btn-sm btn-outline-primary" type="submit">Rename</button>
                                                </form>
                                                <form method="post" action="<?= $url("/groups/{$group['id']}/delete") ?>">
                                                    <?= Csrf::field() ?>
                                                    <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                                                </form>
                                            </div>
                                        </details>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                        <?php if ($turnout[0]['voters'] > 0): ?>
                            <li class="group-row level-1 text-body-secondary">
                                <div class="d-flex">
                                    <span>Voters in no group</span>
                                    <span class="small ms-auto"><?= number_format($turnout[0]['voters']) ?> voters</span>
                                </div>
                            </li>
                        <?php endif; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if ($draft): ?>
        <div class="col-lg-5">
            <form class="card border-0 shadow-sm mb-4" method="post" action="<?= $url('/groups') ?>">
                <div class="card-body">
                    <?= Csrf::field() ?>
                    <h2 class="h6 fw-bold">Add groups</h2>
                    <p class="small text-body-secondary">One per line. Separate levels with <strong>/</strong>. Missing levels are created for you.</p>
                    <textarea class="form-control font-monospace small mb-3" name="paths" rows="5" required placeholder="<?= View::e($example) ?>"></textarea>
                    <button class="btn btn-primary" type="submit">Add groups</button>
                    <p class="small text-body-secondary mt-3 mb-0">Tip: groups are also created when you import voters with a group column.</p>
                </div>
            </form>

            <?php if ($groups !== []): ?>
                <form class="card border-0 shadow-sm mb-4" method="post" action="<?= $url('/groups/positions') ?>">
                    <div class="card-body">
                        <?= Csrf::field() ?>
                        <h2 class="h6 fw-bold">A position for each group</h2>
                        <p class="small text-body-secondary">For example a representative for every faculty. Only that group's voters will see it.</p>
                        <div class="mb-2">
                            <label class="form-label small" for="per-title">Position title</label>
                            <input class="form-control" id="per-title" name="title" maxlength="120" required placeholder="Representative">
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-7">
                                <label class="form-label small" for="per-level">One for every</label>
                                <select class="form-select" id="per-level" name="level">
                                    <?php for ($level = 1; $level <= $levelsUsed; $level++): ?>
                                        <option value="<?= $level ?>"<?= $level === $levelsUsed ? ' selected' : '' ?>><?= View::e($labels[$level - 1] ?? "Level {$level}") ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="col-5">
                                <label class="form-label small" for="per-seats">Seats each</label>
                                <input class="form-control" id="per-seats" name="seats" type="number" min="1" max="20" value="1">
                            </div>
                        </div>
                        <button class="btn btn-outline-primary" type="submit">Add positions</button>
                    </div>
                </form>
            <?php endif; ?>

            <form class="card border-0 shadow-sm" method="post" action="<?= $url('/groups/labels') ?>">
                <div class="card-body">
                    <?= Csrf::field() ?>
                    <h2 class="h6 fw-bold">Level names</h2>
                    <p class="small text-body-secondary">What your groups are called, from the top level down.</p>
                    <?php foreach ([1, 2, 3] as $level): ?>
                        <div class="input-group input-group-sm mb-2">
                            <span class="input-group-text">Level <?= $level ?></span>
                            <input class="form-control" name="label<?= $level ?>" maxlength="40" value="<?= View::e($labels[$level - 1] ?? '') ?>" aria-label="Name of level <?= $level ?>">
                        </div>
                    <?php endforeach; ?>
                    <button class="btn btn-outline-secondary btn-sm mt-1" type="submit">Save names</button>
                </div>
            </form>
        </div>
    <?php endif; ?>
</div>
