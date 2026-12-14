<?php

use App\Core\Csrf;
use App\Core\Role;
use App\Core\View;

$manage = Role::allows('elections.manage');
$draft = $manage && $election['status'] === 'draft';           // list can be changed
$canIssue = $manage && $election['status'] !== 'closed';      // codes can be issued
$url = fn (string $path = ''): string => View::e(View::url("elections/{$election['id']}/voters{$path}"));
?>
<p><a href="<?= View::e(View::url("elections/{$election['id']}")) ?>">&larr; <?= View::e($election['title']) ?></a></p>
<h1>Voters</h1>
<p><?= (int) $counts['total'] ?> on the list · <?= (int) $counts['without_code'] ?> without a code · <?= (int) $counts['voted'] ?> voted</p>

<?php if ($draft): ?>
    <form class="card" method="post" action="<?= $url() ?>" enctype="multipart/form-data">
        <?= Csrf::field() ?>
        <h2>Add voters</h2>
        <p>One voter per line: an identifier (student number, member ID or email), then optionally the name and email, separated by commas.</p>

        <?php foreach (array_slice($errors, 0, 5) as $error): ?>
            <p class="error" role="alert"><?= View::e($error) ?></p>
        <?php endforeach; ?>
        <?php if (count($errors) > 5): ?>
            <p class="error">And <?= count($errors) - 5 ?> more. Nothing was added.</p>
        <?php endif; ?>

        <label for="list">Type or paste the list</label>
        <textarea id="list" name="list" rows="5" placeholder="2024-0001, Alex Cruz, alex@example.com"><?= View::e($pasted) ?></textarea>

        <label for="file">Or choose a CSV file (used instead of the box above)</label>
        <input id="file" name="file" type="file" accept=".csv,.txt,text/csv,text/plain">

        <button type="submit">Add voters</button>
    </form>
<?php endif; ?>

<?php if ($canIssue && $counts['total'] > 0): ?>
    <div class="card">
        <h2>Email codes</h2>
        <?php if (!$canEmail): ?>
            <p>Email is not set up on this server.</p>
        <?php elseif ((int) $counts['with_email'] === 0): ?>
            <p>No voters waiting to vote have an email address.</p>
        <?php else: ?>
            <p>Each voter is sent a new code directly, replacing any code they had. You will not see it.</p>
            <?php if ($counts['to_email'] > 0): ?>
                <form method="post" action="<?= $url('/email') ?>">
                    <?= Csrf::field() ?>
                    <button type="submit">Email <?= min(50, (int) $counts['to_email']) ?> code(s)</button>
                </form>
                <p><?= (int) $counts['to_email'] ?> not yet emailed. They are sent 50 at a time.</p>
            <?php else: ?>
                <details>
                    <summary>Everyone has been emailed. Send new codes again</summary>
                    <form method="post" action="<?= $url('/email') ?>">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="resend" value="1">
                        <p>Codes already emailed to people who have not voted will stop working.</p>
                        <button class="danger" type="submit">Replace and email</button>
                    </form>
                </details>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2>Download codes</h2>
        <p>Codes download as a CSV file and cannot be shown again. Anyone holding a code can vote with it, so give each one only to its voter and delete the file afterwards.</p>

        <?php if ($counts['without_code'] > 0): ?>
            <form method="post" action="<?= $url('/codes') ?>">
                <?= Csrf::field() ?>
                <button type="submit">Generate and download <?= (int) $counts['without_code'] ?> code(s)</button>
            </form>
            <p>Reload this page after the download to update the list.</p>
        <?php endif; ?>

        <?php if ($counts['total'] - $counts['without_code'] - $counts['voted'] > 0): ?>
            <details>
                <summary>Lost the file? Replace all codes</summary>
                <form method="post" action="<?= $url('/codes') ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="replace" value="1">
                    <p>Every code already handed out to someone who has not voted will stop working.</p>
                    <button class="danger" type="submit">Replace and download</button>
                </form>
            </details>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($voters !== []): ?>
    <div class="card table-wrap">
        <table>
            <thead>
                <tr><th>Identifier</th><th>Name and email</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
                <?php foreach ($voters as $voter): ?>
                    <tr>
                        <td><?= View::e($voter['identifier']) ?></td>
                        <td>
                            <?= View::e($voter['name']) ?>
                            <small class="sub"><?= View::e($voter['email']) ?></small>
                        </td>
                        <td><?= $voter['has_voted'] ? 'Voted' : ($voter['code_emailed'] ? 'Code emailed' : ($voter['has_code'] ? 'Code issued' : 'No code')) ?></td>
                        <td class="row-actions">
                            <?php if ($canEmail && $canIssue && !$voter['has_voted'] && $voter['email'] !== null): ?>
                                <form method="post" action="<?= $url("/{$voter['id']}/email") ?>">
                                    <?= Csrf::field() ?>
                                    <button class="link" type="submit">Email code</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($canIssue && !$voter['has_voted']): ?>
                                <form method="post" action="<?= $url("/{$voter['id']}/code") ?>">
                                    <?= Csrf::field() ?>
                                    <button class="link" type="submit">New code</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($draft): ?>
                                <form method="post" action="<?= $url("/{$voter['id']}/delete") ?>">
                                    <?= Csrf::field() ?>
                                    <button class="link" type="submit">Remove</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php if ($pages > 1): ?>
    <p>
        <?php if ($page > 1): ?><a href="<?= $url() ?>?page=<?= $page - 1 ?>">Previous</a> · <?php endif; ?>
        Page <?= $page ?> of <?= $pages ?>
        <?php if ($page < $pages): ?> · <a href="<?= $url() ?>?page=<?= $page + 1 ?>">Next</a><?php endif; ?>
    </p>
<?php endif; ?>

<?php if ($draft && $counts['total'] > 0): ?>
    <details class="danger-zone">
        <summary>Clear the voter list</summary>
        <form method="post" action="<?= $url('/delete-all') ?>">
            <?= Csrf::field() ?>
            <p>This removes all <?= (int) $counts['total'] ?> voters and their codes. It cannot be undone.</p>
            <button class="danger" type="submit">Remove all voters</button>
        </form>
    </details>
<?php endif; ?>
