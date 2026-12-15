<?php

declare(strict_types=1);

use App\Controllers\AuditController;
use App\Controllers\AuthController;
use App\Controllers\BallotSetupController;
use App\Controllers\DashboardController;
use App\Controllers\ElectionController;
use App\Controllers\GroupController;
use App\Controllers\HomeController;
use App\Controllers\PasswordResetController;
use App\Controllers\PhotoController;
use App\Controllers\PlatformController;
use App\Controllers\PublicVoteController;
use App\Controllers\ResultsController;
use App\Controllers\SettingsController;
use App\Controllers\StaffController;
use App\Controllers\VerificationController;
use App\Controllers\VoteController;
use App\Controllers\VoterCodeController;
use App\Controllers\VoterController;
use App\Core\Router;

return function (Router $router, array $config): void {
    $home = new HomeController($config);
    $auth = new AuthController($config);
    $dashboard = new DashboardController($config);

    $router->get('/', [$home, 'index']);
    $router->get('/health', [$home, 'health']);

    $router->get('/register', [$auth, 'showRegister']);
    $router->post('/register', [$auth, 'register']);
    $router->get('/login', [$auth, 'showLogin']);
    $router->post('/login', [$auth, 'login']);
    $router->post('/logout', [$auth, 'logout']);

    $verify = new VerificationController($config);
    $router->get('/verify-email', [$verify, 'show']);
    $router->post('/verify-email', [$verify, 'confirm']);
    $router->post('/verify-email/resend', [$verify, 'resend']);

    $reset = new PasswordResetController($config);
    $router->get('/forgot-password', [$reset, 'showRequest']);
    $router->post('/forgot-password', [$reset, 'request']);
    $router->get('/reset-password', [$reset, 'showReset']);
    $router->post('/reset-password', [$reset, 'reset']);

    $router->get('/dashboard', [$dashboard, 'index']);

    $elections = new ElectionController($config);
    $router->get('/elections/new', [$elections, 'create']);
    $router->post('/elections', [$elections, 'store']);
    $router->get('/elections/{id}', [$elections, 'show']);
    $router->get('/elections/{id}/edit', [$elections, 'edit']);
    $router->post('/elections/{id}', [$elections, 'update']);
    $router->post('/elections/{id}/delete', [$elections, 'delete']);

    $router->post('/elections/{id}/open', [$elections, 'open']);
    $router->post('/elections/{id}/pause', [$elections, 'pause']);
    $router->post('/elections/{id}/resume', [$elections, 'resume']);
    $router->post('/elections/{id}/close', [$elections, 'close']);

    $router->get('/photos/{file}', [new PhotoController(), 'show']);

    $staff = new StaffController($config);
    $router->get('/staff', [$staff, 'index']);
    $router->post('/staff', [$staff, 'invite']);
    $router->post('/staff/{userId}/invite', [$staff, 'resend']);
    $router->post('/staff/{userId}/role', [$staff, 'changeRole']);
    $router->post('/staff/{userId}/disable', [$staff, 'disable']);
    $router->post('/staff/{userId}/enable', [$staff, 'enable']);

    $settings = new SettingsController($config);
    $router->get('/settings', [$settings, 'show']);
    $router->post('/settings', [$settings, 'update']);
    $router->get('/pending', [$settings, 'pending']);

    $platform = new PlatformController($config);
    $router->get('/platform', [$platform, 'index']);
    $router->post('/platform/{id}/approve', [$platform, 'approve']);
    $router->post('/platform/{id}/suspend', [$platform, 'suspend']);

    $results = new ResultsController($config);
    $router->get('/elections/{id}/results', [$results, 'show']);
    $router->get('/elections/{id}/results\.csv', [$results, 'csv']);
    $router->get('/audit', [new AuditController($config), 'index']);

    $public = new PublicVoteController($config);
    $router->get('/v/{slug}', [$public, 'show']);
    $router->post('/v/{slug}/ballot', [$public, 'ballotAgain']);
    $router->post('/v/{slug}/review', [$public, 'review']);
    $router->post('/v/{slug}/cast', [$public, 'cast']);
    $router->post('/v/{slug}/email', [$public, 'email']);

    $vote = new VoteController($config);
    $router->get('/vote', [$vote, 'showCodeForm']);
    $router->post('/vote', [$vote, 'enter']);
    $router->get('/vote/ballot', [$vote, 'ballot']);
    $router->post('/vote/ballot', [$vote, 'ballot']);
    $router->post('/vote/review', [$vote, 'review']);
    $router->post('/vote/cast', [$vote, 'cast']);
    $router->get('/vote/done', [$vote, 'done']);
    $router->post('/vote/leave', [$vote, 'leave']);

    $groups = new GroupController($config);
    $router->get('/elections/{id}/groups', [$groups, 'index']);
    $router->post('/elections/{id}/groups', [$groups, 'add']);
    $router->post('/elections/{id}/groups/labels', [$groups, 'labels']);
    $router->post('/elections/{id}/groups/positions', [$groups, 'positions']);
    $router->post('/elections/{id}/groups/{groupId}', [$groups, 'rename']);
    $router->post('/elections/{id}/groups/{groupId}/delete', [$groups, 'delete']);

    $voters = new VoterController($config);
    $router->get('/elections/{id}/voters', [$voters, 'index']);
    $router->post('/elections/{id}/voters', [$voters, 'import']);
    $router->post('/elections/{id}/voters/add', [$voters, 'add']);
    $router->get('/elections/{id}/voters/template', [$voters, 'template']);
    $router->get('/elections/{id}/voters/export', [$voters, 'export']);
    $router->post('/elections/{id}/voters/delete-all', [$voters, 'deleteAll']);
    $router->get('/elections/{id}/voters/{voterId}/edit', [$voters, 'edit']);
    $router->post('/elections/{id}/voters/{voterId}/delete', [$voters, 'delete']);

    $codes = new VoterCodeController($config);
    $router->post('/elections/{id}/voters/codes', [$codes, 'codes']);
    $router->post('/elections/{id}/voters/email', [$codes, 'emailCodes']);
    $router->post('/elections/{id}/voters/{voterId}/email', [$codes, 'emailCode']);
    $router->post('/elections/{id}/voters/{voterId}/code', [$codes, 'resetCode']);
    // After the fixed paths above, so "codes" and "email" are never read as a voter id.
    $router->post('/elections/{id}/voters/{voterId}', [$voters, 'update']);

    $setup = new BallotSetupController($config);
    $positions = '/elections/{id}/positions';
    $router->post($positions, [$setup, 'addPosition']);
    $router->post($positions . '/{positionId}', [$setup, 'updatePosition']);
    $router->post($positions . '/{positionId}/delete', [$setup, 'deletePosition']);
    $router->post($positions . '/{positionId}/candidates', [$setup, 'addCandidate']);
    $router->post($positions . '/{positionId}/candidates/{candidateId}', [$setup, 'updateCandidate']);
    $router->post($positions . '/{positionId}/candidates/{candidateId}/delete', [$setup, 'deleteCandidate']);
};
