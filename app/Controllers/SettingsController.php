<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Election;
use App\Core\View;
use DateTimeZone;

final class SettingsController extends Controller
{
    public function show(): void
    {
        $user = $this->staff('organization.manage');
        $this->form($user['organization_name'], Election::timezone($user)->getName());
    }

    public function update(): void
    {
        $user = $this->staff('organization.manage');
        $name = trim($this->input('name'));
        $timezone = $this->input('timezone');
        $errors = [];

        if ($name === '' || mb_strlen($name) > 150) {
            $errors['name'] = 'Enter the organisation name (up to 150 characters).';
        }
        if (!in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            $errors['timezone'] = 'Choose a time zone from the list.';
        } elseif ($timezone !== Election::timezone($user)->getName()) {
            // Election times are local times, so changing the zone would move a running election.
            $stmt = $this->pdo()->prepare("SELECT COUNT(*) FROM elections WHERE organization_id = ? AND status IN ('open', 'paused')");
            $stmt->execute([$user['organization_id']]);
            if ($stmt->fetchColumn() > 0) {
                $errors['timezone'] = 'The time zone cannot change while an election is open or paused.';
            }
        }

        if ($errors !== []) {
            $this->form($name, $timezone, $errors, 422);

            return;
        }

        $this->pdo()->prepare('UPDATE organizations SET name = ?, timezone = ? WHERE id = ?')
            ->execute([$name, $timezone, $user['organization_id']]);
        $this->audit($user, 'organization.updated', "time zone {$timezone}");
        View::flash('Settings saved.');
        View::redirect('settings');
    }

    /** Shown to staff of an organisation that is not approved. */
    public function pending(): void
    {
        $user = Auth::user($this->pdo()) ?? View::redirect('login');
        if ($user['organization_status'] === 'approved') {
            View::redirect('dashboard');
        }

        View::render('pending', [
            'title'        => 'Not yet available',
            'status'       => $user['organization_status'],
            'organization' => $user['organization_name'],
        ]);
    }

    private function form(string $name, string $timezone, array $errors = [], int $status = 200): void
    {
        View::render('settings', [
            'title'    => 'Settings',
            'name'     => $name,
            'timezone' => $timezone,
            'errors'   => $errors,
        ], $status);
    }
}
