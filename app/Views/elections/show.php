<?php

use App\Core\Csrf;
use App\Core\Election;
use App\Core\Role;
use App\Core\View;

$draft = $election['status'] === 'draft' && Role::allows('elections.manage'); // ballot can be edited here
$control = Role::allows('elections.control');
$url = fn (string $path = ''): string => View::e(View::url("elections/{$election['id']}{$path}"));
$when = fn (?string $value): string => $value === null ? 'not set' : date('M j, Y g:i A', strtotime($value));
$percent = (int) $turnout['total'] === 0 ? 0 : round($turnout['voted'] * 100 / $turnout['total']);
$photo = fn (array $candidate, string $size = ''): string => View::partial('elections/_photo', ['candidate' => $candidate, 'size' => $size]);
$openAdd = (int) ($_GET['add'] ?? 0); // the position whose "Add a candidate" form should be open and ready

// Each thing that stops the election from opening, with where to fix it.
$fix = function (string $blocker) use ($positions, $url): ?string {
    foreach ($positions as $position) {
        if (str_contains($blocker, '"' . $position['title'] . '"')) {
            return $url("?add={$position['id']}#position-{$position['id']}");
        }
    }

    return match (true) {
        str_contains($blocker, 'position')  => $url('#ballot'),
        str_contains($blocker, 'voters')    => $url('/voters#add-voters'),
        str_contains($blocker, 'end time')  => $url('/edit'),
        default                             => null,
    };
};
?>
<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= View::e(View::url('dashboard')) ?>">Dashboard</a></li>
        <li class="breadcrumb-item active break" aria-current="page"><?= View::e($election['title']) ?></li>
    </ol>
</nav>

<div class="d-flex flex-wrap align-items-center gap-2 mb-2">
    <h1 class="h3 mb-0 break"><?= View::e($election['title']) ?></h1>
    <?= View::status($election['status']) ?>
</div>
<?php if ($election['description'] !== null): ?>
    <p class="multiline readable"><?= View::e($election['description']) ?></p>
<?php endif; ?>
<p class="text-body-secondary small">
    <?= View::e(\App\Core\ElectionTypes::get($election['type'])['label']) ?>
    <?php if ($election['weighted']): ?>· Weighted votes<?php endif; ?>
    <?php if ($election['quorum_percent'] !== null): ?>· Quorum <?= (int) $election['quorum_percent'] ?>%<?php endif; ?>
    · Starts: <?= View::e($when($election['starts_at'])) ?> · Ends: <?= View::e($when($election['ends_at'])) ?>
    (<?= View::e(Election::timezone($election)->getName()) ?> time)
</p>

<section class="card border-0 shadow-sm mb-4" aria-labelledby="setup-heading">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-3">
            <h2 class="h6 fw-bold mb-0" id="setup-heading">
                <?= $next === null ? 'All steps done' : View::e(count(array_filter($steps, fn ($s) => $s['done'])) . ' of ' . count($steps) . ' steps done') ?>
            </h2>
            <?php if ($election['status'] === 'draft'): ?><span class="small text-body-secondary">The ballot and voter register lock when voting opens.</span><?php endif; ?>
        </div>
        <ol class="setup-steps list-unstyled mb-0">
            <?php foreach ($steps as $i => $step):
                $current = $next !== null && $step['key'] === $next['key'];
                $tag = $step['path'] !== '' ? 'a' : 'div'; ?>
                <li>
                    <<?= $tag ?> class="setup-step h-100<?= $step['done'] ? ' done' : '' ?><?= $current ? ' current' : '' ?>"<?= $tag === 'a' ? ' href="' . $url($step['path']) . '"' : '' ?><?= $current ? ' aria-current="step"' : '' ?>>
                        <span class="num"><?= $step['done'] ? '✓' : $i + 1 ?></span>
                        <span>
                            <span class="label"><?= View::e($step['label']) ?></span>
                            <span class="hint"><?= View::e($step['hint']) ?></span>
                        </span>
                    </<?= $tag ?>>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php if ($next !== null && $election['status'] === 'draft'): ?>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 pt-3 border-top">
                <span><span class="text-body-secondary">Next:</span> <strong><?= View::e($next['label']) ?></strong> <span class="text-body-secondary">· <?= View::e($next['hint']) ?></span></span>
                <a class="btn btn-primary" href="<?= $url($next['path']) ?>"><?= View::e($next['key'] === 'open' ? 'Review and open' : 'Go to ' . strtolower($next['label'])) ?> →</a>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php if ($publicUrl !== null): ?>
    <section class="card border-0 shadow-sm mb-4 public-link" aria-labelledby="public-heading">
        <div class="card-body">
            <h2 class="h6 fw-bold mb-1" id="public-heading">Public voting link</h2>
            <p class="small text-body-secondary mb-2">
                <?= $election['access'] === 'public_email'
                    ? 'Anyone with this link can vote after confirming an email address. Each address votes once.'
                    : 'Anyone with this link can vote. Each phone or browser votes once.' ?>
                <?= $election['status'] === 'draft' ? 'It starts working when you open voting.' : '' ?>
            </p>
            <div class="input-group">
                <input class="form-control font-monospace" id="public-url" value="<?= View::e($publicUrl) ?>" readonly aria-label="Public voting link">
                <button class="btn btn-primary" type="button" data-copy="#public-url">Copy link</button>
                <a class="btn btn-outline-secondary" href="<?= View::e($publicUrl) ?>" target="_blank" rel="noopener">Open</a>
            </div>
        </div>
    </section>
<?php endif; ?>

<div class="d-flex flex-wrap gap-2 mb-4">
    <?php if (Role::allows('voters.view') && $election['access'] !== 'public_device'): ?><a class="btn btn-outline-primary btn-sm" href="<?= $url('/voters') ?>">Voters</a><?php endif; ?>
    <?php if (Role::allows('voters.view') && $election['access'] === 'register'): ?><a class="btn btn-outline-secondary btn-sm" href="<?= $url('/groups') ?>">Voter groups<?= $groups !== [] ? ' (' . count($groups) . ')' : '' ?></a><?php endif; ?>
    <?php if ($draft): ?><a class="btn btn-outline-secondary btn-sm" href="<?= $url('/edit') ?>">Edit details</a><?php endif; ?>
    <?php if ($election['status'] === 'closed' && Role::allows('results.view')): ?><a class="btn btn-primary btn-sm" href="<?= $url('/results') ?>">View results</a><?php endif; ?>
    <?php if (in_array($election['status'], ['open', 'paused'], true) && $election['live_results'] && Role::allows('results.view')): ?>
        <a class="btn btn-danger btn-sm" href="<?= $url('/results') ?>">● Live results</a>
    <?php endif; ?>
</div>

<div class="row g-4">
    <div class="col-lg-4 order-lg-2">
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h5" id="voting" data-focus="#open-election">Voting</h2>
                <?php if ($election['status'] === 'draft'): ?>
                    <?php if ($blockers !== []): ?>
                        <p class="mb-2">Before this election can open:</p>
                        <ul class="mb-0">
                            <?php foreach ($blockers as $blocker): ?>
                                <li>
                                    <?php if (($link = $fix($blocker)) !== null): ?>
                                        <a href="<?= $link ?>"><?= View::e($blocker) ?></a>
                                    <?php else: ?>
                                        <?= View::e($blocker) ?>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p>Ready to open. The ballot and voter list are locked once it opens.</p>
                        <?php if ($turnout['without_code'] > 0): ?>
                            <div class="alert alert-warning py-2"><?= (int) $turnout['without_code'] ?> voter(s) have no code yet.</div>
                        <?php endif; ?>
                        <?php if ($control): ?>
                            <form method="post" action="<?= $url('/open') ?>">
                                <?= Csrf::field() ?>
                                <button class="btn btn-success w-100 btn-lg" id="open-election" type="submit">Open election</button>
                            </form>
                        <?php else: ?>
                            <p class="text-body-secondary mb-0">A returning officer or administrator opens it.</p>
                        <?php endif; ?>
                    <?php endif; ?>
                <?php else: ?>
                    <?php if ($election['access'] === 'public_device'): ?>
                        <div class="stat"><?= number_format((int) $ballots) ?></div>
                        <p class="text-body-secondary small mb-3">votes cast</p>
                    <?php else: ?>
                        <div class="stat"><?= (int) $turnout['voted'] ?> of <?= (int) $turnout['total'] ?></div>
                        <p class="text-body-secondary small mb-2"><?= $election['access'] === 'public_email' ? 'confirmed email addresses have voted' : 'voters have voted' ?> (<?= $percent ?>%)</p>
                        <progress class="result-bar mb-3" max="<?= max(1, (int) $turnout['total']) ?>" value="<?= (int) $turnout['voted'] ?>"></progress>
                    <?php endif; ?>

                    <?php if ($election['status'] === 'paused'): ?>
                        <div class="alert alert-warning py-2">Voting is paused. Voters are told to try again later.</div>
                    <?php elseif ($election['status'] === 'open'): ?>
                        <p class="small">
                            <?= ['scheduled' => 'Voting begins at the start time.', 'running' => 'Votes are being accepted.', 'ended' => 'The end time has passed. No more votes are accepted.'][$state] ?>
                            <?php if ($publicUrl !== null): ?>
                                Share the public link above.
                            <?php else: ?>
                                Voters go to <a class="break" href="<?= View::e(View::url('vote')) ?>"><?= View::e(View::url('vote')) ?></a>.
                            <?php endif; ?>
                        </p>
                    <?php endif; ?>

                    <?php if ($control && in_array($election['status'], ['open', 'paused'], true)): ?>
                        <form class="mb-3" method="post" action="<?= $url($election['status'] === 'open' ? '/pause' : '/resume') ?>">
                            <?= Csrf::field() ?>
                            <?php if ($election['status'] === 'open'): ?>
                                <button class="btn btn-outline-warning w-100" type="submit">Pause voting</button>
                            <?php else: ?>
                                <button class="btn btn-success w-100" type="submit">Resume voting</button>
                            <?php endif; ?>
                        </form>
                        <details class="confirm text-danger">
                            <summary>Close election</summary>
                            <form method="post" action="<?= $url('/close') ?>">
                                <?= Csrf::field() ?>
                                <p class="small text-body">No one can vote after this, and a closed election cannot be reopened.</p>
                                <button class="btn btn-danger btn-sm" type="submit">Close for good</button>
                            </form>
                        </details>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-8 order-lg-1">
        <h2 class="h5 mb-3" id="ballot" data-focus="#new-position">Positions and candidates</h2>
        <?php if ($positions === []): ?>
            <p class="text-body-secondary">No positions yet.</p>
        <?php endif; ?>

        <?php foreach ($positions as $position): ?>
            <?php $path = "/positions/{$position['id']}"; ?>
            <section class="card shadow-sm mb-3" id="position-<?= (int) $position['id'] ?>">
                <div class="card-header bg-body d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div class="min-w-0">
                        <h3 class="h6 mb-1 break"><?= View::e($position['title']) ?></h3>
                        <div class="d-flex flex-wrap gap-1">
                            <?php if ($position['kind'] === 'motion'): ?>
                                <span class="badge text-bg-warning">Motion</span>
                                <span class="badge text-bg-light border fw-normal"><?= $position['pass_rule'] === 'two_thirds' ? 'Needs two thirds Yes' : 'Needs more Yes than No' ?></span>
                            <?php elseif ($position['seats'] > 1): ?>
                                <span class="badge text-bg-info"><?= (int) $position['seats'] ?> seats</span>
                            <?php endif; ?>
                            <span class="badge text-bg-light border fw-normal break">
                                <?= $position['group_id'] !== null && isset($groups[$position['group_id']])
                                    ? 'Only ' . View::e($groups[$position['group_id']]['path']) : 'Every voter' ?>
                            </span>
                        </div>
                        <?php if ($position['description'] !== null): ?>
                            <p class="small text-body-secondary mb-0 mt-1 multiline"><?= View::e($position['description']) ?></p>
                        <?php endif; ?>
                    </div>
                    <?php if ($draft): ?>
                        <div class="row-actions small">
                            <details class="confirm">
                                <summary>Settings</summary>
                                <form method="post" action="<?= $url($path) ?>">
                                    <?= Csrf::field() ?>
                                    <label class="form-label small mb-1" for="position-title-<?= (int) $position['id'] ?>">Title</label>
                                    <input class="form-control form-control-sm mb-2" id="position-title-<?= (int) $position['id'] ?>" name="title" maxlength="200" required value="<?= View::e($position['title']) ?>">
                                    <?= View::partial('elections/_position_fields', ['position' => $position, 'groups' => $groups, 'labels' => $labels, 'prefix' => "pos{$position['id']}-"]) ?>
                                    <button class="btn btn-primary btn-sm mt-1" type="submit">Save</button>
                                </form>
                            </details>
                            <details class="confirm text-danger">
                                <summary>Delete</summary>
                                <form method="post" action="<?= $url($path . '/delete') ?>">
                                    <?= Csrf::field() ?>
                                    <button class="btn btn-danger btn-sm" type="submit">Delete it and its candidates</button>
                                </form>
                            </details>
                        </div>
                    <?php endif; ?>
                </div>

                <ul class="list-group list-group-flush">
                    <?php foreach ($position['candidates'] as $candidate): ?>
                        <?php $candidatePath = "{$path}/candidates/{$candidate['id']}"; $cid = (int) $candidate['id']; ?>
                        <li class="list-group-item py-3">
                            <div class="d-flex gap-3">
                                <?= $photo($candidate) ?>
                                <div class="flex-grow-1 min-w-0">
                                    <strong class="break"><?= View::e($candidate['name']) ?></strong>
                                    <?php if ($candidate['description'] !== null): ?>
                                        <div class="small text-body-secondary multiline"><?= View::e($candidate['description']) ?></div>
                                    <?php endif; ?>
                                    <?php if ($candidate['manifesto'] !== null): ?>
                                        <details class="small mt-1">
                                            <summary>Manifesto</summary>
                                            <div class="multiline mt-1"><?= View::e($candidate['manifesto']) ?></div>
                                        </details>
                                    <?php endif; ?>

                                    <?php if ($draft && $position['kind'] !== 'motion'): ?>
                                        <div class="row-actions small mt-2">
                                            <details class="confirm">
                                                <summary>Edit</summary>
                                                <form method="post" action="<?= $url($candidatePath) ?>" enctype="multipart/form-data">
                                                    <?= Csrf::field() ?>
                                                    <?= View::partial('elections/_candidate_fields', ['candidate' => $candidate, 'prefix' => "c{$cid}"]) ?>
                                                    <button class="btn btn-primary btn-sm" type="submit">Save</button>
                                                </form>
                                            </details>
                                            <details class="confirm text-danger">
                                                <summary>Remove</summary>
                                                <form method="post" action="<?= $url($candidatePath . '/delete') ?>">
                                                    <?= Csrf::field() ?>
                                                    <button class="btn btn-danger btn-sm" type="submit">Confirm removal</button>
                                                </form>
                                            </details>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                    <?php if ($position['candidates'] === []): ?>
                        <li class="list-group-item text-body-secondary">No candidates yet.</li>
                    <?php endif; ?>
                </ul>

                <?php if ($draft && $position['kind'] !== 'motion'): ?>
                    <div class="card-body border-top">
                        <?php $open = $openAdd === (int) $position['id'] || ($openAdd === 0 && $position['candidates'] === []); ?>
                        <details class="confirm"<?= $open ? ' open' : '' ?><?= $openAdd === (int) $position['id'] ? ' data-autofocus' : '' ?>>
                            <summary>+ Add a candidate</summary>
                            <form method="post" action="<?= $url($path . '/candidates') ?>" enctype="multipart/form-data">
                                <?= Csrf::field() ?>
                                <?= View::partial('elections/_candidate_fields', ['candidate' => null, 'prefix' => "p{$position['id']}"]) ?>
                                <button class="btn btn-primary btn-sm" type="submit">Add candidate</button>
                            </form>
                        </details>
                    </div>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>

        <?php if ($draft): ?>
            <form class="card card-body shadow-sm mb-4" method="post" action="<?= $url('/positions') ?>">
                <?= Csrf::field() ?>
                <label class="form-label" for="new-position">New position or motion</label>
                <div class="input-group">
                    <input class="form-control" id="new-position" name="title" maxlength="200" required placeholder="For example: President, or Approve the budget">
                    <button class="btn btn-primary" type="submit">Add</button>
                </div>
                <details class="mt-2">
                    <summary class="small">More options: motion, several seats, one group only</summary>
                    <div class="mt-2">
                        <?= View::partial('elections/_position_fields', ['position' => null, 'groups' => $groups, 'labels' => $labels, 'prefix' => 'new-']) ?>
                    </div>
                </details>
                <p class="small text-body-secondary mt-2 mb-0">
                    Need one position per <?= View::e(strtolower($labels[1] ?? $labels[0])) ?>, such as a representative for each?
                    <a href="<?= $url('/groups') ?>">Set up voter groups</a>.
                </p>
            </form>

            <details class="confirm text-danger">
                <summary>Delete this election</summary>
                <form method="post" action="<?= $url('/delete') ?>">
                    <?= Csrf::field() ?>
                    <p class="small text-body">This removes the election, its positions, candidates and voter list. It cannot be undone.</p>
                    <button class="btn btn-danger btn-sm" type="submit">Delete election</button>
                </form>
            </details>
        <?php endif; ?>
    </div>
</div>
