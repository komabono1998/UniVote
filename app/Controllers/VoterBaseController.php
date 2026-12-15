<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\View;

/** Shared by the pages that work on one election's voter list. */
abstract class VoterBaseController extends Controller
{
    protected function voter(array $election, string $voterId): array
    {
        $stmt = $this->pdo()->prepare('SELECT id, identifier, name, email, group_id, weight FROM voters WHERE id = ? AND election_id = ?');
        $stmt->execute([ctype_digit($voterId) ? $voterId : 0, $election['id']]);

        return $stmt->fetch() ?: View::abort(404, 'Not found', 'That voter does not exist.');
    }

    protected function back(array $election): never
    {
        View::redirect("elections/{$election['id']}/voters");
    }
}
