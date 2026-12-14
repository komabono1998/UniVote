<?php

use App\Core\View;

$url = View::e(View::url('audit'));
?>
<h1 class="h3 mb-1">Audit log</h1>
<p class="text-body-secondary">What organizers in your organization have done, newest first. Votes are never recorded here.</p>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr><th scope="col">When</th><th scope="col">Who</th><th scope="col">Action</th><th scope="col">Details</th></tr>
            </thead>
            <tbody>
                <?php foreach ($entries as $entry): ?>
                    <tr>
                        <td class="text-nowrap small"><?= View::e((new DateTimeImmutable("@{$entry['at']}"))->setTimezone($timezone)->format('M j, Y g:i:s A')) ?></td>
                        <td><?= View::e($entry['name'] ?? 'Removed user') ?></td>
                        <td><?= View::e(ucfirst(str_replace(['.', '_'], ' ', $entry['action']))) ?></td>
                        <td class="small text-body-secondary break"><?= View::e($entry['details']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($pages > 1): ?>
    <nav class="mt-3" aria-label="Audit log pages">
        <ul class="pagination">
            <li class="page-item<?= $page > 1 ? '' : ' disabled' ?>"><a class="page-link" href="<?= $url ?>?page=<?= $page - 1 ?>">Newer</a></li>
            <li class="page-item disabled"><span class="page-link">Page <?= $page ?> of <?= $pages ?></span></li>
            <li class="page-item<?= $page < $pages ? '' : ' disabled' ?>"><a class="page-link" href="<?= $url ?>?page=<?= $page + 1 ?>">Older</a></li>
        </ul>
    </nav>
<?php endif; ?>
