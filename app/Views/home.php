<?php

use App\Core\Auth;
use App\Core\View;

$url = fn (string $path): string => View::e(View::url($path));
$icons = [
    'lock'   => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 018 0v4"/>',
    'key'    => '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M17 6l3 3M15 8l2 2"/>',
    'chart'  => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
    'log'    => '<path d="M6 3h9l4 4v14H6zM14 3v5h5M9 13h7M9 17h7"/>',
    'phone'  => '<rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/>',
    'staff'  => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.6 3.4-5.5 6.5-5.5s5.7 1.9 6.5 5.5M16 4.8a3.5 3.5 0 010 6.4M18 14.8c1.8.7 3 2.5 3.5 5.2"/>',
    'check'  => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
];
$icon = fn (string $name, int $size = 24): string => '<svg viewBox="0 0 24 24" width="' . $size . '" height="' . $size
    . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $icons[$name] . '</svg>';
$signedIn = Auth::check();
?>
<section class="home-hero mb-5">
    <div class="row g-5 align-items-center">
        <div class="col-lg-6">
            <span class="home-eyebrow"><?= $icon('lock', 16) ?> Secret ballots, one vote each</span>
            <h1 class="home-title">Elections your members can trust</h1>
            <p class="home-lead">
                Schools, clubs, cooperatives and companies set up an election, upload their voter register and collect secret
                ballots online. Voters need only a phone.
            </p>
            <div class="d-flex flex-wrap gap-2 mt-4">
                <a class="btn btn-warning btn-lg fw-semibold px-4" href="<?= $url('vote') ?>">Vote with your code</a>
                <?php if ($signedIn): ?>
                    <a class="btn btn-outline-light btn-lg px-4" href="<?= $url('dashboard') ?>">Go to your dashboard</a>
                <?php else: ?>
                    <a class="btn btn-outline-light btn-lg px-4" href="<?= $url('register') ?>">Run an election</a>
                <?php endif; ?>
            </div>
            <?php if (!$signedIn): ?>
                <p class="home-signin mt-3 mb-0">Already running elections? <a href="<?= $url('login') ?>">Log in</a></p>
            <?php endif; ?>
        </div>

        <div class="col-lg-6" aria-hidden="true">
            <div class="home-mock">
                <div class="home-mock-ballot">
                    <div class="small text-body-secondary">Guild President</div>
                    <div class="home-mock-option chosen"><span class="dot"><?= $icon('check', 14) ?></span><span class="avatar">A</span> Candidate A</div>
                    <div class="home-mock-option"><span class="dot"></span><span class="avatar">B</span> Candidate B</div>
                    <div class="home-mock-option"><span class="dot"></span><span class="avatar">C</span> Candidate C</div>
                    <div class="home-mock-button">Review my vote</div>
                </div>
                <div class="home-mock-live">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-semibold small">Live results</span>
                        <span class="live-badge"><span class="live-dot"></span> Live</span>
                    </div>
                    <?php foreach ([['A', 54], ['B', 31], ['C', 15]] as [$who, $share]): ?>
                        <div class="d-flex justify-content-between small"><span>Candidate <?= $who ?></span><span><?= $share ?>%</span></div>
                        <div class="home-mock-bar mb-2"><span class="w-<?= $share ?>"></span></div>
                    <?php endforeach; ?>
                    <div class="small text-body-secondary">Turnout 68%</div>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="mb-5">
    <div class="text-center mb-4">
        <h2 class="h3 fw-bold mb-1">How it works</h2>
        <p class="text-body-secondary mb-0">From a new election to final results in five steps.</p>
    </div>
    <ol class="home-steps list-unstyled row g-3 mb-0">
        <?php foreach ([
            ['Create', 'Name the election and set when voting opens and closes.'],
            ['Add candidates', 'Positions, candidates, photos and manifestos.'],
            ['Upload voters', 'Import your register from Excel (CSV) or add people one by one.'],
            ['Send codes', 'Email each voter a one-time code, or print them.'],
            ['Vote and count', 'Watch turnout and live results, then close for the final count.'],
        ] as $i => [$heading, $text]): ?>
            <li class="col-sm-6 col-lg">
                <div class="home-step h-100">
                    <span class="num"><?= $i + 1 ?></span>
                    <h3 class="h6 fw-bold mt-3 mb-1"><?= View::e($heading) ?></h3>
                    <p class="small text-body-secondary mb-0"><?= View::e($text) ?></p>
                </div>
            </li>
        <?php endforeach; ?>
    </ol>
</section>

<section class="mb-5">
    <div class="text-center mb-4">
        <h2 class="h3 fw-bold mb-1">Built for fair elections</h2>
        <p class="text-body-secondary mb-0">The safeguards are part of how UniVote works, not settings you have to find.</p>
    </div>
    <div class="row g-3">
        <?php foreach ([
            ['lock', 'Secret ballot', 'Ballots are stored with no name, code or time attached, so nobody can look up how someone voted.'],
            ['key', 'One vote per voter', "Voters enter their voter ID and a one-time code. Both must match the register, and a code works once."],
            ['chart', 'Live and final results', 'Staff can watch turnout and a live count while voting is open. Final results appear when it closes.'],
            ['log', 'Full audit log', 'Every action by staff is recorded: who opened, paused or closed an election, and when.'],
            ['phone', 'Works on any phone', 'A simple ballot that fits small screens. Voters review their choices before casting.'],
            ['staff', 'Roles for your team', 'Administrators, election managers, returning officers and auditors each see only what they need.'],
        ] as [$name, $heading, $text]): ?>
            <div class="col-md-6 col-lg-4">
                <div class="card border-0 shadow-sm h-100 home-feature">
                    <div class="card-body p-4">
                        <span class="home-feature-icon"><?= $icon($name) ?></span>
                        <h3 class="h5 fw-bold mt-3 mb-2"><?= View::e($heading) ?></h3>
                        <p class="text-body-secondary mb-0"><?= View::e($text) ?></p>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="home-band">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div>
            <h2 class="h4 fw-bold mb-1">Got a voting code?</h2>
            <p class="mb-0">Have your voter ID ready. It takes about a minute.</p>
        </div>
        <a class="btn btn-primary btn-lg px-4" href="<?= $url('vote') ?>">Vote now →</a>
    </div>
</section>
