<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Core\CsvReader;
use App\Core\ImportComponents;

$file = dirname(__DIR__) . '/sample/enrolments_sample.csv';

$reader = new CsvReader();

$validator = ImportComponents::validator();

$total = 0;
$valid = 0;
$invalid = 0;

try {
    foreach ($reader->read($file) as $record) {
        $total++;

        $result = $validator->validate(
            $record['data']
        );

        if ($result['valid']) {
            $valid++;
        } else {
            $invalid++;

            echo "\nInvalid data row: {$record['line']}\n";

            echo "Reason: {$result['reason']}\n";

            foreach ($result['errors'] as $error) {
                echo "- {$error}\n";
            }
        }
    }

    echo "\n========== VALIDATION SUMMARY ==========\n";

    echo "Total rows: {$total}\n";
    echo "Valid rows: {$valid}\n";
    echo "Invalid rows: {$invalid}\n";

} catch (Throwable $exception) {
    fwrite(
        STDERR,
        'Error: ' . $exception->getMessage() . PHP_EOL
    );

    exit(1);
}
