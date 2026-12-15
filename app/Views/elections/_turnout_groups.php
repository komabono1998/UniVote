<?php

// Turnout for each voter group. Expects $groups, $labels and $turnout (from VoterGroups).

use App\Core\View;

if ($groups === []) {
    return;
}
$percent = fn (int $part, int $whole): int => $whole === 0 ? 0 : (int) round($part * 100 / $whole);
?>
<details class="card border-0 shadow-sm mb-4" open>
    <summary class="card-header bg-body fw-semibold">Turnout by <?= View::e(strtolower(implode(', ', $labels))) ?></summary>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr><th scope="col">Group</th><th scope="col" class="text-end">Voted</th><th scope="col" class="w-25">Turnout</th></tr></thead>
            <tbody>
                <?php foreach ($groups as $group):
                    $t = $turnout[$group['id']] ?? ['voters' => 0, 'voted' => 0]; ?>
                    <tr class="group-turnout level-<?= $group['level'] ?>">
                        <td class="break"><span class="text-body-secondary small"><?= View::e($labels[$group['level'] - 1] ?? '') ?></span> <?= View::e($group['name']) ?></td>
                        <td class="text-end text-nowrap"><?= number_format($t['voted']) ?> / <?= number_format($t['voters']) ?></td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <progress class="result-bar" max="<?= max(1, $t['voters']) ?>" value="<?= $t['voted'] ?>"></progress>
                                <span class="small text-nowrap"><?= $percent($t['voted'], $t['voters']) ?>%</span>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (($turnout[0]['voters'] ?? 0) > 0): ?>
                    <tr class="text-body-secondary">
                        <td>In no group</td>
                        <td class="text-end"><?= number_format($turnout[0]['voted']) ?> / <?= number_format($turnout[0]['voters']) ?></td>
                        <td class="small"><?= $percent($turnout[0]['voted'], $turnout[0]['voters']) ?>%</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</details>
