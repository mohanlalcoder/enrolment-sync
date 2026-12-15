<?php
declare(strict_types=1);

$output = $argv[1] ?? 'storage/large-test.csv';
$count = (int) ($argv[2] ?? 200000);

$directory = dirname($output);

if (!is_dir($directory)) {
    mkdir($directory, 0775, true);
}

$handle = fopen($output, 'wb');

if ($handle === false) {
    throw new RuntimeException('Cannot create output CSV.');
}

fputcsv($handle, [
    'email',
    'first_name',
    'last_name',
    'course_code',
    'role',
    'starts_at',
    'ends_at',
    'status',
    'source_updated_at',
], ',', '"', '');

for ($i = 1; $i <= $count; $i++) {
    $written = fputcsv($handle, [
        "student{$i}@example.test",
        'Student',
        (string) $i,
        'ENG120',
        'student',
        '2026-03-11T09:00:00',
        '2026-03-20T09:00:00',
        'active',
        '2026-03-10T10:00:00',
    ], ',', '"', '');

    if ($written === false) {
        fclose($handle);

        throw new RuntimeException(
            "Failed writing CSV at row {$i}."
        );
    }
}

fclose($handle);

echo "Generated {$count} rows: {$output}\n";
