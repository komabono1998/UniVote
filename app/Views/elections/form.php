<?php

use App\Core\Csrf;
use App\Core\ElectionTypes;
use App\Core\View;

$action = $election ? "elections/{$election['id']}" : 'elections';
$back = $election ? "elections/{$election['id']}" : 'elections/new';
$type = $old['type'] ?? 'general';
$typeInfo = ElectionTypes::get($type);
?>
<div class="readable">
    <h1 class="h3 mb-3"><?= View::e($title) ?></h1>

    <form class="card card-body shadow-sm mb-3" method="post" action="<?= View::e(View::url($action)) ?>">
        <?= Csrf::field() ?>

        <?php if ($election === null): ?>
            <input type="hidden" name="type" value="<?= View::e($type) ?>">
            <div class="d-flex justify-content-between align-items-center mb-3 pb-3 border-bottom">
                <span><span class="text-body-secondary">Type:</span> <strong><?= View::e($typeInfo['label']) ?></strong></span>
                <a class="small" href="<?= View::e(View::url('elections/new')) ?>">Change type</a>
            </div>
        <?php else: ?>
            <div class="mb-3">
                <label class="form-label" for="type">Type</label>
                <select class="form-select" id="type" name="type">
                    <?php foreach (ElectionTypes::all() as $key => $info): ?>
                        <option value="<?= View::e($key) ?>"<?= $key === $type ? ' selected' : '' ?>><?= View::e($info['label']) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text">Changes the suggested group names. Positions you have added stay as they are.</div>
            </div>
        <?php endif; ?>

        <div class="mb-3">
            <label class="form-label" for="title">Title</label>
            <input class="form-control<?= View::invalid($errors, 'title') ?>" id="title" name="title" maxlength="200" required value="<?= View::e($old['title'] ?? '') ?>">
            <?= View::feedback($errors, 'title') ?>
        </div>

        <div class="mb-3">
            <label class="form-label" for="description">Description <span class="text-body-secondary">(optional)</span></label>
            <textarea class="form-control<?= View::invalid($errors, 'description') ?>" id="description" name="description" maxlength="2000" rows="3"><?= View::e($old['description'] ?? '') ?></textarea>
            <?= View::feedback($errors, 'description') ?>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-sm-6">
                <label class="form-label" for="starts_at">Voting starts <span class="text-body-secondary">(optional)</span></label>
                <input class="form-control<?= View::invalid($errors, 'starts_at') ?>" id="starts_at" name="starts_at" type="datetime-local" value="<?= View::e($old['starts_at'] ?? '') ?>">
                <?= View::feedback($errors, 'starts_at') ?>
            </div>
            <div class="col-sm-6">
                <label class="form-label" for="ends_at">Voting ends <span class="text-body-secondary">(optional)</span></label>
                <input class="form-control<?= View::invalid($errors, 'ends_at') ?>" id="ends_at" name="ends_at" type="datetime-local" value="<?= View::e($old['ends_at'] ?? '') ?>">
                <?= View::feedback($errors, 'ends_at') ?>
            </div>
        </div>

        <h2 class="h6 fw-bold mt-2 mb-3">Who can vote</h2>
        <?php $access = $old['access'] ?? 'register'; ?>
        <div class="mb-3 access-options<?= isset($errors['access']) ? ' is-invalid' : '' ?>">
            <?php foreach ([
                'register'      => ['Only voters on the register', 'You import the voters. Each gets a one-time code, by email or on a printed slip, and votes once with their voter ID and code.'],
                'public_device' => ['Anyone with the link: one vote per device', 'For pageants, awards and polls. No register. A phone or browser can vote once; someone with several devices could vote more than once.'],
                'public_email'  => ['Anyone with the link who confirms an email address', 'No register. Voters type their email, receive a one-time code and vote once per address. Needs email set up on the server.'],
            ] as $value => [$label, $explain]): ?>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="radio" name="access" id="access-<?= $value ?>" value="<?= $value ?>"<?= $access === $value ? ' checked' : '' ?>>
                    <label class="form-check-label" for="access-<?= $value ?>"><strong><?= View::e($label) ?></strong>
                        <span class="d-block small text-body-secondary"><?= View::e($explain) ?></span></label>
                </div>
            <?php endforeach; ?>
            <?= View::feedback($errors, 'access') ?>
        </div>
        <div class="mb-3">
            <label class="form-label" for="public_ip_limit">Public votes per day from one network <span class="text-body-secondary">(optional, public voting only)</span></label>
            <input class="form-control<?= View::invalid($errors, 'public_ip_limit') ?>" id="public_ip_limit" name="public_ip_limit" type="number" min="1" max="10000" inputmode="numeric" value="<?= View::e($old['public_ip_limit'] ?? '') ?>" placeholder="No limit">
            <?= View::feedback($errors, 'public_ip_limit') ?>
            <div class="form-text">Limits repeat voting from one connection. Many people can share one connection (a campus or office Wi-Fi), so keep it generous.</div>
        </div>

        <div class="mb-3">
            <label class="form-label" for="voter_instructions">Instructions for voters <span class="text-body-secondary">(optional)</span></label>
            <textarea class="form-control<?= View::invalid($errors, 'voter_instructions') ?>" id="voter_instructions" name="voter_instructions" maxlength="2000" rows="3"
                      placeholder="For example: polling help desk in the Main Hall, 8am to 5pm."><?= View::e($old['voter_instructions'] ?? '') ?></textarea>
            <?= View::feedback($errors, 'voter_instructions') ?>
            <div class="form-text">Printed on code slips, sent in code emails and shown above the ballot, with the standard steps for voting.</div>
        </div>

        <h2 class="h6 fw-bold mt-2 mb-3">Voting rules</h2>

        <div class="form-check mb-3">
            <input class="form-check-input" id="weighted" name="weighted" type="checkbox" value="1"<?= ($old['weighted'] ?? '0') === '1' ? ' checked' : '' ?>>
            <label class="form-check-label" for="weighted">Weighted votes: each voter's ballot counts by their shares or units</label>
            <div class="form-text">Give each voter a weight when you add them. Leave this off for one person, one vote.</div>
        </div>

        <div class="mb-3 quorum-field">
            <label class="form-label" for="quorum">Quorum <span class="text-body-secondary">(optional)</span></label>
            <div class="input-group">
                <input class="form-control<?= View::invalid($errors, 'quorum') ?>" id="quorum" name="quorum" type="number" min="1" max="100" inputmode="numeric" value="<?= View::e($old['quorum'] ?? '') ?>">
                <span class="input-group-text">% of voters must vote</span>
                <?= View::feedback($errors, 'quorum') ?>
            </div>
            <div class="form-text">Results will say whether it was reached. Usual for AGMs.</div>
        </div>

        <div class="form-check mb-4">
            <input class="form-check-input" id="live_results" name="live_results" type="checkbox" value="1"<?= ($old['live_results'] ?? '1') === '1' ? ' checked' : '' ?>>
            <label class="form-check-label" for="live_results">Show live results to staff while voting is open</label>
            <div class="form-text">The count moves on in steps of several ballots, so no one can see how the last person voted. Final results always appear after closing.</div>
        </div>

        <?php if ($election === null && $typeInfo['positions'] !== []): ?>
            <div class="form-check mb-4 p-3 ps-5 rounded bg-body-tertiary">
                <input class="form-check-input" id="add_suggested" name="add_suggested" type="checkbox" value="1"<?= ($old['add_suggested'] ?? '1') === '1' ? ' checked' : '' ?>>
                <label class="form-check-label fw-semibold" for="add_suggested">Add the suggested positions</label>
                <ul class="small text-body-secondary mb-0 mt-1 ps-3">
                    <?php foreach ($typeInfo['positions'] as [$name, $kind, $seats]): ?>
                        <li><?= View::e($name) ?><?= $kind === 'motion' ? ' (motion: Yes or No)' : ($seats > 1 ? " ({$seats} seats)" : '') ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="d-flex gap-2">
            <button class="btn btn-primary" type="submit"><?= $election ? 'Save changes' : 'Create election' ?></button>
            <a class="btn btn-outline-secondary" href="<?= View::e(View::url($back)) ?>">Cancel</a>
        </div>
    </form>
</div>
