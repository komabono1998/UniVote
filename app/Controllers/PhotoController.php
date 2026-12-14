<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\CandidatePhoto;
use App\Core\View;

/** Serves candidate photos. Their random names act as the key, so voters need no sign-in to see them. */
final class PhotoController
{
    public function show(string $file): void
    {
        $path = CandidatePhoto::folder() . '/' . $file;
        if (!CandidatePhoto::isValidName($file) || !is_file($path)) {
            View::abort(404, 'Not found', 'That photo does not exist.');
        }

        header('Content-Type: ' . CandidatePhoto::MIME[pathinfo($file, PATHINFO_EXTENSION)]);
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, max-age=86400');
        readfile($path);
    }
}
