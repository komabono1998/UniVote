<?php

use App\Core\Csrf;
use App\Core\Role;
use App\Core\View;

$manage = Role::allows('elections.manage');
$draft = $manage && $election['status'] === 'draft';           // list can be changed
$canIssue = $manage && $election['status'] !== 'closed';      // codes can be issued and details fixed
$url = fn (string $path = ''): string => View::e(View::url("elections/{$election['id']}/voters{$path}"));
$pageUrl = fn (int $n): string => $url() . '?' . View::e(http_build_query(array_filter(['q' => $search, 'group' => $groupFilter, 'page' => $n])));
$issued = $counts['total'] - $counts['without_code'] - $counts['voted'];
?>
<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= View::e(View::url('dashboard')) ?>">Dashboard</a></li>
        <li class="breadcrumb-item break"><a href="<?= View::e(View::url("elections/{$election['id']}")) ?>"><?= View::e($election['title']) ?></a></li>
        <li class="breadcrumb-item active" aria-current="page">Voters</li>
    </ol>
</nav>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Voters</h1>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($counts['total'] > 0): ?>
            <a class="btn btn-outline-secondary btn-sm" href="<?= $url('/export') ?>" download>Download register (CSV)</a>
        <?php endif; ?>
        <a class="btn btn-outline-secondary btn-sm" href="<?= View::e(View::url("elections/{$election['id']}/groups")) ?>">Voter groups<?= $groups !== [] ? ' (' . count($groups) . ')' : '' ?></a>
    </div>
</div>

<?php if (!empty($next)): ?>
    <div class="next-bar d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <span><strong>What's next:</strong> <?= View::e(preg_replace('/^Next: /', '', $next[0])) ?></span>
        <a class="btn btn-primary btn-sm" href="<?= View::e(View::url($next[1])) ?>"><?= View::e($next[0]) ?> →</a>
    </div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <?php foreach ([['On the list', $counts['total']], ['Without a code', $counts['without_code']], ['Voted', $counts['voted']]] as [$label, $number]): ?>
        <div class="col-4">
            <div class="card card-body shadow-sm py-3">
                <div class="stat"><?= (int) $number ?></div>
                <div class="small text-body-secondary"><?= View::e($label) ?></div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<p class="visually-hidden"><?= (int) $counts['total'] ?> on the list · <?= (int) $counts['without_code'] ?> without a code · <?= (int) $counts['voted'] ?> voted</p>

<div class="row g-4">
    <div class="col-lg-8">
        <form class="mb-3" method="get" action="<?= $url() ?>" role="search">
            <div class="input-group">
                <input class="form-control" name="q" type="search" maxlength="190" value="<?= View::e($search) ?>"
                       placeholder="Search by identifier, name or email" aria-label="Search voters">
                <?php if ($groups !== []): ?>
                    <select class="form-select flex-grow-0 w-auto" name="group" aria-label="Only this group">
                        <option value="">All groups</option>
                        <?php foreach ($groups as $g): ?>
                            <option value="<?= $g['id'] ?>"<?= $g['id'] === $groupFilter ? ' selected' : '' ?>><?= View::e(str_repeat('— ', $g['level'] - 1) . $g['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
                <button class="btn btn-outline-secondary" type="submit">Search</button>
                <?php if ($search !== '' || $groupFilter): ?><a class="btn btn-outline-secondary" href="<?= $url() ?>">Clear</a><?php endif; ?>
            </div>
        </form>
        <?php if ($search !== ''): ?>
            <p class="small text-body-secondary"><?= $matches ?> voter(s) match “<?= View::e($search) ?>”.</p>
        <?php endif; ?>

        <?php if ($voters !== []): ?>
            <div class="card shadow-sm">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr><th scope="col">Identifier</th><th scope="col">Name and email</th><th scope="col">Status</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($voters as $voter): ?>
                                <?php
                                [$statusLabel, $statusColour] = $voter['has_voted'] ? ['Voted', 'success']
                                    : ($voter['code_emailed'] ? ['Code emailed', 'info'] : ($voter['has_code'] ? ['Code issued', 'primary'] : ['No code', 'secondary']));
                                ?>
                                <tr>
                                    <td class="break"><?= View::e($voter['identifier']) ?></td>
                                    <td>
                                        <?= View::e($voter['name']) ?>
                                        <div class="small text-body-secondary break"><?= View::e($voter['email']) ?></div>
                                        <?php if ($voter['group_id'] !== null && isset($groups[$voter['group_id']])): ?>
                                            <div class="small"><span class="badge text-bg-light border fw-normal break"><?= View::e($groups[$voter['group_id']]['path']) ?></span></div>
                                        <?php endif; ?>
                                        <?php if ($election['weighted']): ?><div class="small text-body-secondary">Weight <?= number_format((int) $voter['weight']) ?></div><?php endif; ?>
                                    </td>
                                    <td><span class="badge rounded-pill text-bg-<?= $statusColour ?> bg-opacity-75"><?= $statusLabel ?></span></td>
                                    <td>
                                        <div class="row-actions small justify-content-end">
                                            <?php if ($canIssue): ?>
                                                <a href="<?= $url("/{$voter['id']}/edit") ?>">Edit</a>
                                            <?php endif; ?>
                                            <?php if ($canEmail && $canIssue && !$voter['has_voted'] && $voter['email'] !== null): ?>
                                                <form method="post" action="<?= $url("/{$voter['id']}/email") ?>">
                                                    <?= Csrf::field() ?>
                                                    <button class="btn-inline" type="submit">Email code</button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if ($canIssue && !$voter['has_voted']): ?>
                                                <form method="post" action="<?= $url("/{$voter['id']}/code") ?>">
                                                    <?= Csrf::field() ?>
                                                    <button class="btn-inline" type="submit">New code</button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if ($draft): ?>
                                                <form method="post" action="<?= $url("/{$voter['id']}/delete") ?>">
                                                    <?= Csrf::field() ?>
                                                    <button class="btn-inline text-danger" type="submit">Remove</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php elseif ($counts['total'] > 0): ?>
            <p class="text-body-secondary">No voters match.</p>
        <?php else: ?>
            <p class="text-body-secondary">No voters yet.</p>
        <?php endif; ?>

        <?php if ($pages > 1): ?>
            <nav class="mt-3" aria-label="Voter pages">
                <ul class="pagination">
                    <li class="page-item<?= $page > 1 ? '' : ' disabled' ?>"><a class="page-link" href="<?= $pageUrl($page - 1) ?>">Previous</a></li>
                    <li class="page-item disabled"><span class="page-link">Page <?= $page ?> of <?= $pages ?></span></li>
                    <li class="page-item<?= $page < $pages ? '' : ' disabled' ?>"><a class="page-link" href="<?= $pageUrl($page + 1) ?>">Next</a></li>
                </ul>
            </nav>
        <?php endif; ?>

        <?php if ($draft && $counts['total'] > 0): ?>
            <details class="confirm text-danger mt-4">
                <summary>Clear the voter list</summary>
                <form method="post" action="<?= $url('/delete-all') ?>">
                    <?= Csrf::field() ?>
                    <p class="small text-body">This removes all <?= (int) $counts['total'] ?> voters and their codes. It cannot be undone.</p>
                    <button class="btn btn-danger btn-sm" type="submit">Remove all voters</button>
                </form>
            </details>
        <?php endif; ?>
    </div>

    <div class="col-lg-4">
        <?php if ($draft): ?>
            <form class="card card-body shadow-sm mb-4" method="post" action="<?= $url() ?>" enctype="multipart/form-data">
                <?= Csrf::field() ?>
                <h2 class="h5" id="add-voters" data-focus="#list">Import voters</h2>
                <p class="small text-body-secondary">One voter per line: an identifier (student number, member ID or email), then optionally the name, email,
                    group<?= $election['weighted'] ? ' and weight' : '' ?>, separated by commas. Write a group as a path such as
                    <code>College of Science / Physics</code>; new groups are created for you.</p>
                <div class="register-files small mb-3">
                    <a href="<?= $url('/template') ?>" download>⬇ Download the CSV template</a>
                    <?php if ($counts['total'] > 0): ?>
                        <br><a href="<?= $url('/export') ?>" download>⬇ Download this register to edit</a>
                        <span class="text-body-secondary d-block">Uploading it again updates voters with the same identifier; empty cells keep what is there.</span>
                    <?php endif; ?>
                </div>

                <?php foreach (array_slice($errors, 0, 5) as $error): ?>
                    <div class="alert alert-danger py-2 small mb-2" role="alert"><?= View::e($error) ?></div>
                <?php endforeach; ?>
                <?php if (count($errors) > 5): ?>
                    <div class="alert alert-danger py-2 small">And <?= count($errors) - 5 ?> more. Nothing was added.</div>
                <?php endif; ?>

                <div class="mb-3">
                    <label class="form-label small" for="list">Type or paste the list</label>
                    <textarea class="form-control font-monospace small" id="list" name="list" rows="5" placeholder="2024-0001, Alex Cruz, alex@example.com<?= $groups !== [] || $election['type'] !== 'general' ? ', ' . View::e(implode(' / ', array_slice(\App\Core\VoterGroups::labels($election), 0, 2))) : '' ?><?= $election['weighted'] ? ', 10' : '' ?>"><?= View::e($pasted) ?></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label small" for="file">Or upload a CSV file, such as the filled-in template (used instead of the box above)</label>
                    <input class="form-control form-control-sm" id="file" name="file" type="file" accept=".csv,.txt,text/csv,text/plain">
                </div>
                <div><button class="btn btn-primary" type="submit">Add or update voters</button></div>
            </form>

            <form class="card card-body shadow-sm mb-4" method="post" action="<?= $url('/add') ?>">
                <?= Csrf::field() ?>
                <h2 class="h5">Add one voter</h2>
                <div class="mb-2">
                    <label class="form-label small mb-1" for="one-identifier">Identifier</label>
                    <input class="form-control form-control-sm" id="one-identifier" name="identifier" maxlength="190" required>
                </div>
                <div class="mb-2">
                    <label class="form-label small mb-1" for="one-name">Name <span class="text-body-secondary">(optional)</span></label>
                    <input class="form-control form-control-sm" id="one-name" name="name" maxlength="150">
                </div>
                <div class="mb-3">
                    <label class="form-label small mb-1" for="one-email">Email <span class="text-body-secondary">(optional)</span></label>
                    <input class="form-control form-control-sm" id="one-email" name="email" type="email" maxlength="190">
                </div>
                <?= View::partial('voters/_group_fields', ['groups' => $groups, 'election' => $election, 'prefix' => 'one-', 'group' => null, 'weight' => '1', 'size' => ' form-select-sm form-control-sm']) ?>
                <div class="mt-3"><button class="btn btn-outline-primary btn-sm" type="submit">Add voter</button></div>
            </form>
        <?php endif; ?>

        <?php if ($canIssue && $counts['total'] > 0):
            // "Issue voting codes" lands on email when it can be used, otherwise on the download.
            $emailFirst = $canEmail && (int) $counts['with_email'] > 0; ?>
            <div class="card card-body shadow-sm mb-4">
                <h2 class="h5"<?= $emailFirst ? ' id="codes" data-focus="#email-codes-button"' : ' id="email-codes"' ?>>Email codes</h2>
                <?php if (!$canEmail): ?>
                    <p class="small text-body-secondary mb-0">Email is not set up on this server.</p>
                <?php elseif ((int) $counts['with_email'] === 0): ?>
                    <p class="small text-body-secondary mb-0">No voters waiting to vote have an email address.</p>
                <?php else: ?>
                    <p class="small">Each voter is sent a new code directly, replacing any code they had. You will not see it.</p>
                    <?php if ($counts['to_email'] > 0): ?>
                        <form method="post" action="<?= $url('/email') ?>">
                            <?= Csrf::field() ?>
                            <button class="btn btn-primary" id="email-codes-button" type="submit">Email <?= min(50, (int) $counts['to_email']) ?> code(s)</button>
                        </form>
                        <p class="small text-body-secondary mt-2 mb-0"><?= (int) $counts['to_email'] ?> not yet emailed. They are sent 50 at a time.</p>
                    <?php else: ?>
                        <details class="confirm">
                            <summary>Everyone has been emailed. Send new codes again</summary>
                            <form method="post" action="<?= $url('/email') ?>">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="resend" value="1">
                                <p class="small text-body">Codes already emailed to people who have not voted will stop working.</p>
                                <button class="btn btn-danger btn-sm" type="submit">Replace and email</button>
                            </form>
                        </details>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <div class="card card-body shadow-sm mb-4">
                <h2 class="h5"<?= $emailFirst ? ' id="download-codes"' : ' id="codes" data-focus="#download-codes-button"' ?>>Download codes</h2>
                <p class="small">Codes download as a CSV file and cannot be shown again. Voters sign in with their voter ID and code together. Give each code only to its voter and delete the file afterwards.</p>

                <?php if ($counts['without_code'] > 0): ?>
                    <form method="post" action="<?= $url('/codes') ?>" data-reload-after="2500">
                        <?= Csrf::field() ?>
                        <p class="small fw-semibold mb-2">Generate <?= (int) $counts['without_code'] ?> code(s) as:</p>
                        <div class="d-flex flex-wrap gap-2">
                            <button class="btn btn-primary" id="download-codes-button" type="submit" name="format" value="pdf">PDF slips to print</button>
                            <button class="btn btn-outline-primary" type="submit" name="format" value="xlsx">Excel list</button>
                            <button class="btn btn-outline-secondary" type="submit" name="format" value="csv">CSV</button>
                        </div>
                    </form>
                    <p class="small text-body-secondary mt-2 mb-0">PDF slips: eight per page with each voter's name, ID, code, the voting address and how to vote. Cut along the dashed lines. The page refreshes by itself after the download.</p>
                <?php endif; ?>

                <?php if ($issued > 0): ?>
                    <details class="confirm">
                        <summary>Lost the file? Replace all codes</summary>
                        <form method="post" action="<?= $url('/codes') ?>" data-reload-after="2500">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="replace" value="1">
                            <p class="small text-body">Every code already handed out to someone who has not voted will stop working.</p>
                            <div class="d-flex flex-wrap gap-2">
                                <button class="btn btn-danger btn-sm" type="submit" name="format" value="pdf">Replace as PDF slips</button>
                                <button class="btn btn-outline-danger btn-sm" type="submit" name="format" value="xlsx">Replace as Excel</button>
                                <button class="btn btn-outline-danger btn-sm" type="submit" name="format" value="csv">Replace as CSV</button>
                            </div>
                        </form>
                    </details>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
