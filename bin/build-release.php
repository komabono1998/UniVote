<?php

// Builds what you upload to a web host:
//   dist/univote.zip   the application, without tests or your local settings
//   dist/install.sql   the database, for importing into an empty one with phpMyAdmin
// Usage: php bin/build-release.php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

$root = dirname(__DIR__);
$dist = "{$root}/dist";
is_dir($dist) || mkdir($dist);

// Only what is listed here is shipped, so a new local file cannot slip into a release.
$files = [
    '.htaccess',
    'config/.htaccess', 'config/config.php', 'config/local.production.example.php',
    'database/.htaccess', 'database/migrate.php',
    'storage/.htaccess', 'storage/logs/.gitkeep', 'storage/sessions/.gitkeep', 'storage/uploads/.gitkeep',
];
foreach (['app', 'public', 'database/migrations'] as $folder) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$folder}", FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        $files[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    }
}

$zip = "{$dist}/univote.zip";
is_file($zip) && unlink($zip);
$archive = new PharData($zip);
foreach ($files as $file) {
    $archive->addFile("{$root}/{$file}", $file);
}

$sql = "-- Import into an EMPTY database.\n\n";
$names = [];
foreach (glob("{$root}/database/migrations/*.sql") as $migration) {
    $sql .= str_replace("\r\n", "\n", file_get_contents($migration)) . "\n";
    $names[] = "('" . basename($migration) . "')";
}
$sql .= "CREATE TABLE schema_migrations (\n    name VARCHAR(190) NOT NULL PRIMARY KEY,\n"
    . "    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP\n) ENGINE=InnoDB;\n\n"
    . 'INSERT INTO schema_migrations (name) VALUES ' . implode(', ', $names) . ";\n";
file_put_contents("{$dist}/install.sql", $sql);

echo count($files) . " files written to dist/univote.zip, database to dist/install.sql\n";
