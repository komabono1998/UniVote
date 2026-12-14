<?php

use App\Core\View;

$url = View::e(View::url('audit'));
?>
<h1>Audit log</h1>
<p>What organizers in your organization have done, newest first. Votes are never recorded here.</p>

<div class="card table-wrap">
    <table>
        <thead>
            <tr><th>When</th><th>Who</th><th>Action</th><th>Details</th></tr>
        </thead>
        <tbody>
            <?php foreach ($entries as $entry): ?>
                <tr>
                    <td><?= View::e((new DateTimeImmutable("@{$entry['at']}"))->setTimezone($timezone)->format('M j, Y g:i:s A')) ?></td>
                    <td><?= View::e($entry['name'] ?? 'Removed user') ?></td>
                    <td><?= View::e(ucfirst(str_replace(['.', '_'], ' ', $entry['action']))) ?></td>
                    <td><?= View::e($entry['details']) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if ($pages > 1): ?>
    <p>
        <?php if ($page > 1): ?><a href="<?= $url ?>?page=<?= $page - 1 ?>">Newer</a> · <?php endif; ?>
        Page <?= $page ?> of <?= $pages ?>
        <?php if ($page < $pages): ?> · <a href="<?= $url ?>?page=<?= $page + 1 ?>">Older</a><?php endif; ?>
    </p>
<?php endif; ?>
