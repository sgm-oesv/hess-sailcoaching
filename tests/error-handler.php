<?php

declare(strict_types=1);

putenv('APP_ENV=testing');
putenv('DB_DRIVER=invalid');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/de/home';
$_GET['route'] = 'de/home';

ob_start();
require dirname(__DIR__) . '/public/index.php';
$output = ob_get_clean();
$status = http_response_code();

if ($output === 'Internal Server Error' && $status === 500) {
    echo "OK  Exception wird als 500 mit generischer Antwort behandelt.\n";
    exit(0);
}

echo 'FAIL  Unerwartetes Ergebnis: Status ' . var_export($status, true) . ', Output ' . var_export($output, true) . "\n";
exit(1);
