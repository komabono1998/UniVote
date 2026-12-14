<?php use App\Core\View; ?>
<section class="hero text-center">
    <h1 class="display-5 mb-3">Secure online elections for any organization</h1>
    <p class="lead text-body-secondary mx-auto readable">
        Schools, clubs, cooperatives and companies can set up an election, list their voters and collect secret ballots.
    </p>
    <div class="d-flex flex-wrap justify-content-center gap-2 mt-4">
        <a class="btn btn-primary btn-lg" href="<?= View::e(View::url('vote')) ?>">Vote with your code</a>
        <a class="btn btn-outline-secondary btn-lg" href="<?= View::e(View::url('register')) ?>">Run an election</a>
    </div>
</section>

<div class="row g-4 mt-2">
    <?php foreach ([
        ['One code, one vote', 'Each voter gets a one-time code by email or on paper. Codes are stored only as fingerprints.'],
        ['Secret ballot', 'Ballots are stored with no name, code or time attached, and organizers never see who chose what.'],
        ['Results you can check', 'Counts appear once voting closes, with turnout, abstentions and a full audit log.'],
    ] as [$heading, $text]): ?>
        <div class="col-md-4">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body">
                    <h2 class="h5"><?= View::e($heading) ?></h2>
                    <p class="text-body-secondary mb-0"><?= View::e($text) ?></p>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
