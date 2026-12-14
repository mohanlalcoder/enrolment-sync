<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Database\Connection;

try {
    $pdo = Connection::get();

    echo "Database connected successfully.\n";

    echo $pdo->query('SELECT version()')->fetchColumn() . "\n";
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}