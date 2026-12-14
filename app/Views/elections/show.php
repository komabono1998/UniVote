<?php

use App\Core\Csrf;
use App\Core\Election;
use App\Core\Role;
use App\Core\View;

$draft = $election['status'] === 'draft' && Role::allows('elections.manage'); // ballot can be edited here
$control = Role::allows('elections.control');
$url = fn (string $path = ''): string => View::e(View::url("elections/{$election['id']}{$path}"));
$when = fn (?string $value): string => $value === null ? 'not set' : date('M j, Y g:i A', strtotime($value));
?>
<p><a href="<?= View::e(View::url('dashboard')) ?>">&larr; Dashboard</a></p>
<h1><?= View::e($election['title']) ?> <span class="badge"><?= View::e($election['status']) ?></span></h1>
<?php if ($election['description'] !== null): ?>
    <p class="multiline"><?= View::e($election['description']) ?></p>
<?php endif; ?>
<p>
    Starts: <?= View::e($when($election['starts_at'])) ?> · Ends: <?= View::e($when($election['ends_at'])) ?>
    (<?= View::e(Election::timezone($election)->getName()) ?> time)
</p>

<p>
    <?php if (Role::allows('voters.view')): ?><a href="<?= $url('/voters') ?>">Voters</a><?php endif; ?>
    <?php if ($draft): ?> · <a href="<?= $url('/edit') ?>">Edit details</a><?php endif; ?>
</p>

<div class="card">
    <h2>Voting</h2>
    <?php if ($election['status'] === 'draft'): ?>
        <?php if ($blockers !== []): ?>
            <p>Before this election can open:</p>
            <ul>
                <?php foreach ($blockers as $blocker): ?>
                    <li><?= View::e($blocker) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p>Ready to open. The ballot and voter list are locked once it opens.</p>
            <?php if ($turnout['without_code'] > 0): ?>
                <p class="error"><?= (int) $turnout['without_code'] ?> voter(s) have no code yet.</p>
            <?php endif; ?>
            <?php if ($control): ?>
                <form method="post" action="<?= $url('/open') ?>">
                    <?= Csrf::field() ?>
                    <button type="submit">Open election</button>
                </form>
            <?php else: ?>
                <p>A returning officer or administrator opens it.</p>
            <?php endif; ?>
        <?php endif; ?>
    <?php else: ?>
        <p><strong><?= (int) $turnout['voted'] ?> of <?= (int) $turnout['total'] ?></strong> voters have voted.</p>
        <?php if ($election['status'] === 'closed'): ?>
            <p><a class="button" href="<?= $url('/results') ?>">View results</a></p>
        <?php endif; ?>
        <?php if ($election['status'] === 'open'): ?>
            <p>
                <?= ['scheduled' => 'Voting begins at the start time.', 'running' => 'Votes are being accepted.', 'ended' => 'The end time has passed. No more votes are accepted.'][$state] ?>
                Voters go to <a href="<?= View::e(View::url('vote')) ?>"><?= View::e(View::url('vote')) ?></a>.
            </p>
            <?php if ($control): ?>
            <details class="danger-zone">
                <summary>Close election</summary>
                <form method="post" action="<?= $url('/close') ?>">
                    <?= Csrf::field() ?>
                    <p>No one can vote after this, and a closed election cannot be reopened.</p>
                    <button class="danger" type="submit">Close for good</button>
                </form>
            </details>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</div>

<h2>Positions and candidates</h2>
<?php if ($positions === []): ?>
    <p>No positions yet.</p>
<?php endif; ?>

<?php foreach ($positions as $position): ?>
    <?php $path = "/positions/{$position['id']}"; ?>
    <section class="card" id="position-<?= (int) $position['id'] ?>">
        <h3><?= View::e($position['title']) ?></h3>

        <ul class="candidates">
            <?php foreach ($position['candidates'] as $candidate): ?>
                <?php $candidatePath = "{$path}/candidates/{$candidate['id']}"; ?>
                <li>
                    <strong><?= View::e($candidate['name']) ?></strong>
                    <?php if ($candidate['description'] !== null): ?>
                        <p class="multiline"><?= View::e($candidate['description']) ?></p>
                    <?php endif; ?>

                    <?php if ($draft): ?>
                        <div class="actions">
                            <details>
                                <summary>Edit</summary>
                                <form method="post" action="<?= $url($candidatePath) ?>">
                                    <?= Csrf::field() ?>
                                    <label>Name
                                        <input name="name" maxlength="150" required value="<?= View::e($candidate['name']) ?>">
                                    </label>
                                    <label>Description (optional)
                                        <textarea name="description" maxlength="2000" rows="2"><?= View::e($candidate['description']) ?></textarea>
                                    </label>
                                    <button type="submit">Save</button>
                                </form>
                            </details>
                            <details>
                                <summary>Remove</summary>
                                <form method="post" action="<?= $url($candidatePath . '/delete') ?>">
                                    <?= Csrf::field() ?>
                                    <button class="danger" type="submit">Confirm removal</button>
                                </form>
                            </details>
                        </div>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>

        <?php if ($position['candidates'] === []): ?>
            <p>No candidates yet.</p>
        <?php endif; ?>

        <?php if ($draft): ?>
            <form method="post" action="<?= $url($path . '/candidates') ?>">
                <?= Csrf::field() ?>
                <label>New candidate
                    <input name="name" maxlength="150" required placeholder="Name">
                </label>
                <label>Description (optional)
                    <textarea name="description" maxlength="2000" rows="2"></textarea>
                </label>
                <button type="submit">Add candidate</button>
            </form>

            <div class="actions">
                <details>
                    <summary>Rename position</summary>
                    <form method="post" action="<?= $url($path) ?>">
                        <?= Csrf::field() ?>
                        <label>Title
                            <input name="title" maxlength="200" required value="<?= View::e($position['title']) ?>">
                        </label>
                        <button type="submit">Save</button>
                    </form>
                </details>
                <details>
                    <summary>Delete position</summary>
                    <form method="post" action="<?= $url($path . '/delete') ?>">
                        <?= Csrf::field() ?>
                        <button class="danger" type="submit">Delete it and its candidates</button>
                    </form>
                </details>
            </div>
        <?php endif; ?>
    </section>
<?php endforeach; ?>

<?php if ($draft): ?>
    <form class="card" method="post" action="<?= $url('/positions') ?>">
        <?= Csrf::field() ?>
        <label>New position
            <input name="title" maxlength="200" required placeholder="For example: President">
        </label>
        <button type="submit">Add position</button>
    </form>

    <details class="danger-zone">
        <summary>Delete this election</summary>
        <form method="post" action="<?= $url('/delete') ?>">
            <?= Csrf::field() ?>
            <p>This removes the election, its positions, candidates and voter list. It cannot be undone.</p>
            <button class="danger" type="submit">Delete election</button>
        </form>
    </details>
<?php endif; ?>
