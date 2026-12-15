<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Support\DataNormalizer;
use PHPUnit\Framework\TestCase;

final class DataNormalizerTest extends TestCase
{
    private DataNormalizer $normalizer;

    protected function setUp(): void
    {
        $this->normalizer = new DataNormalizer();
    }

    public function test_email_is_trimmed_and_lowercase(): void
    {
        self::assertSame(
            'john@example.com',
            $this->normalizer->email('  JOHN@Example.COM  ')
        );
    }

    public function test_display_name_collapses_whitespace(): void
    {
        self::assertSame(
            'John Michael Smith',
            $this->normalizer->displayName("  John   Michael \t Smith ")
        );
    }

    public function test_display_name_preserves_name_case(): void
    {
        self::assertSame(
            "McDonald O'Brien",
            $this->normalizer->displayName("McDonald O'Brien")
        );
    }

    public function test_course_code_is_uppercase(): void
    {
        self::assertSame(
            'ENG120',
            $this->normalizer->courseCode(' eng120 ')
        );
    }

    public function test_role_is_lowercase(): void
    {
        self::assertSame(
            'teacher',
            $this->normalizer->role(' TEACHER ')
        );
    }
}
