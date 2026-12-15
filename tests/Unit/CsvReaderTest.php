<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\CsvReader;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CsvReaderTest extends TestCase
{
    private string $temporaryFile;

    protected function setUp(): void
    {
        $this->temporaryFile = tempnam(
            sys_get_temp_dir(),
            'enrolment-test-'
        );
    }

    protected function tearDown(): void
    {
        if (isset($this->temporaryFile) && is_file($this->temporaryFile)) {
            unlink($this->temporaryFile);
        }
    }

    public function test_reads_csv_rows(): void
    {
        file_put_contents(
            $this->temporaryFile,
            "email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at\n" .
            "john@example.com,John,Smith,ENG120,student,2026-03-11T09:00:00,2026-03-20T09:00:00,active,2026-03-10T10:00:00\n"
        );

        $reader = new CsvReader();

        $rows = iterator_to_array(
            $reader->read($this->temporaryFile)
        );

        self::assertCount(1, $rows);
        self::assertSame(1, $rows[0]['line']);
        self::assertSame(
            'john@example.com',
            $rows[0]['data']['email']
        );
    }

    public function test_reads_quoted_commas(): void
    {
        file_put_contents(
            $this->temporaryFile,
            "email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at\n" .
            "\"john@example.com\",\"John, Jr.\",Smith,ENG120,student,2026-03-11T09:00:00,2026-03-20T09:00:00,active,2026-03-10T10:00:00\n"
        );

        $reader = new CsvReader();

        $rows = iterator_to_array(
            $reader->read($this->temporaryFile)
        );

        self::assertSame(
            'John, Jr.',
            $rows[0]['data']['first_name']
        );
    }

    public function test_rejects_missing_required_headers(): void
    {
        file_put_contents(
            $this->temporaryFile,
            "email,first_name,last_name\n"
        );

        $this->expectException(RuntimeException::class);

        iterator_to_array(
            (new CsvReader())->read($this->temporaryFile)
        );
    }
}
