<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\RowValidator;
use App\Support\DataNormalizer;
use App\Support\DateParser;
use PHPUnit\Framework\TestCase;

final class RowValidatorTest extends TestCase
{
    private RowValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new RowValidator(
            new DataNormalizer(),
            new DateParser()
        );
    }

    private function validRow(): array
    {
        return [
            'email' => 'john@example.com',
            'first_name' => 'John',
            'last_name' => 'Smith',
            'course_code' => 'ENG120',
            'role' => 'student',
            'starts_at' => '2026-03-11T09:00:00',
            'ends_at' => '2026-03-20T09:00:00',
            'status' => 'active',
            'source_updated_at' => '2026-03-10T10:00:00',
        ];
    }

    public function test_accepts_valid_row(): void
    {
        $result = $this->validator->validate($this->validRow());

        self::assertTrue($result['valid']);
        self::assertSame('john@example.com', $result['data']['email']);
        self::assertSame('ENG120', $result['data']['course_code']);
    }

    public function test_rejects_invalid_email(): void
    {
        $row = $this->validRow();
        $row['email'] = 'invalid-email';

        $result = $this->validator->validate($row);

        self::assertFalse($result['valid']);
        self::assertSame('invalid_email', $result['reason']);
    }

    public function test_rejects_missing_required_field(): void
    {
        $row = $this->validRow();
        $row['last_name'] = '';

        $result = $this->validator->validate($row);

        self::assertFalse($result['valid']);
        self::assertSame('missing_field', $result['reason']);
    }

    public function test_rejects_end_before_start(): void
    {
        $row = $this->validRow();
        $row['ends_at'] = '2026-03-01T09:00:00';

        $result = $this->validator->validate($row);

        self::assertFalse($result['valid']);
        self::assertSame('ends_before_start', $result['reason']);
    }

    public function test_rejects_bad_date(): void
    {
        $row = $this->validRow();
        $row['starts_at'] = 'not-a-date';

        $result = $this->validator->validate($row);

        self::assertFalse($result['valid']);
        self::assertSame('bad_date', $result['reason']);
    }
}
