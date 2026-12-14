<?php

// Checks every PHP file for syntax errors, then runs each tests/*_test.php in turn.
// Usage: php bin/run-tests.php [name ...]   e.g. php bin/run-tests.php vote voter
// Needs MySQL running and the database migrated, like the tests themselves.

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

$root = dirname(__DIR__);
$php = escapeshellarg(PHP_BINARY);
$failed = [];

$sources = [];
foreach (['app', 'bin', 'config', 'database', 'public', 'tests'] as $folder) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$folder}", FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file->getExtension() === 'php') {
            $sources[] = $file->getPathname();
        }
    }
}
foreach ($sources as $file) {
    exec("{$php} -l " . escapeshellarg($file) . ' 2>&1', $output, $status);
    if ($status !== 0) {
        echo implode("\n", $output) . "\n";
        $failed[] = 'syntax: ' . substr($file, strlen($root) + 1);
    }
    $output = [];
}
echo count($sources) . " files checked for syntax errors.\n\n";

$only = array_slice($argv, 1);
foreach (glob("{$root}/tests/*_test.php") as $test) {
    $name = basename($test, '_test.php');
    if ($only !== [] && !in_array($name, $only, true)) {
        continue;
    }
    echo "== {$name}\n";
    $started = microtime(true);
    passthru("{$php} " . escapeshellarg($test), $status);
    printf("   (%.1f s)\n\n", microtime(true) - $started);
    if ($status !== 0) {
        $failed[] = $name;
    }
}

echo $failed === [] ? "Everything passed.\n" : 'Failed: ' . implode(', ', $failed) . "\n";
exit($failed === [] ? 0 : 1);
