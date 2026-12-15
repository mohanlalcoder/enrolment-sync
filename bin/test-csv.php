<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Core\CsvReader;

$file = dirname(__DIR__) . '/sample/enrolments_sample.csv';

$reader = new CsvReader();

try {
    $count = 0;

    foreach ($reader->read($file) as $record) {
        $count++;

        if ($count <= 5) {
            echo "Data row: {$record['line']}\n";

            print_r($record['data']);
        }
    }

    echo "\nTotal records: {$count}\n";
} catch (Throwable $exception) {
    fwrite(
        STDERR,
        'CSV Error: ' . $exception->getMessage() . PHP_EOL
    );

    exit(1);
}
