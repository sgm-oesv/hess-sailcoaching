<?php

declare(strict_types=1);

use HessSailcoaching\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/src/bootstrap.php';

Database::migrate();
echo 'Datenbankschema (' . Database::driver() . ") ist aktuell.\n";
