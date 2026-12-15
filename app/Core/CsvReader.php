<?php
declare(strict_types=1);

namespace App\Core;

use Generator;
use RuntimeException;

final class CsvReader
{
    private const REQUIRED_HEADERS = [
        'email',
        'first_name',
        'last_name',
        'course_code',
        'role',
        'starts_at',
        'ends_at',
        'status',
        'source_updated_at',
    ];

    /**
     * Stream CSV records without loading the whole file into memory.
     *
     * @return Generator<int, array{
     *     line: int,
     *     data: array<string, string>
     * }>
     */
    public function read(string $filePath): Generator
    {
        if (!is_file($filePath)) {
            throw new RuntimeException(
                "CSV file does not exist: {$filePath}"
            );
        }

        if (!is_readable($filePath)) {
            throw new RuntimeException(
                "CSV file is not readable: {$filePath}"
            );
        }

        $handle = fopen($filePath, 'rb');

        if ($handle === false) {
            throw new RuntimeException(
                'Unable to open CSV file.'
            );
        }

        try {
            $headers = $this->readHeaders($handle);

            $line = 0;
            $headerCount = count($headers);

            while (($values = fgetcsv(
                $handle,
                null,
                ',',
                '"',
                ''
            )) !== false) {
                // Empty physical records are ignored.
                if ($values === [null] || $values === []) {
                    continue;
                }

                $line++;

                if (count($values) !== $headerCount) {
                    throw new CsvFormatException(
                        sprintf(
                            'CSV data row %d has %d columns; expected %d.',
                            $line,
                            count($values),
                            $headerCount
                        )
                    );
                }

                $row = [];

                foreach ($headers as $index => $header) {
                    $value = $values[$index];

                    $row[$header] = $value === null
                        ? ''
                        : trim((string) $value);
                }

                yield [
                    'line' => $line,
                    'data' => $row,
                ];
            }

            if (!feof($handle)) {
                throw new CsvFormatException(
                    'An error occurred while reading the CSV file.'
                );
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param resource $handle
     * @return list<string>
     */
    private function readHeaders($handle): array
    {
        $headers = fgetcsv(
            $handle,
            null,
            ',',
            '"',
            ''
        );

        if ($headers === false || $headers === [null]) {
            throw new CsvFormatException(
                'CSV file is empty or missing its header.'
            );
        }

        // Remove UTF-8 BOM from the first column.
        if (isset($headers[0])) {
            $headers[0] = preg_replace(
                '/^\xEF\xBB\xBF/',
                '',
                (string) $headers[0]
            ) ?? (string) $headers[0];
        }

        $headers = array_map(
            static fn ($header): string => trim((string) $header),
            $headers
        );

        if (in_array('', $headers, true)) {
            throw new CsvFormatException(
                'CSV contains an empty column name.'
            );
        }

        if (count($headers) !== count(array_unique($headers))) {
            throw new CsvFormatException(
                'CSV contains duplicate column names.'
            );
        }

        $missingHeaders = array_diff(
            self::REQUIRED_HEADERS,
            $headers
        );

        if ($missingHeaders !== []) {
            throw new CsvFormatException(
                'Missing required CSV headers: ' .
                implode(', ', $missingHeaders)
            );
        }

        return $headers;
    }
}
