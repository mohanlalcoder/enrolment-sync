<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Support\DateParser;
use PHPUnit\Framework\TestCase;
use Throwable;

final class DateParserTest extends TestCase
{
    private DateParser $parser;

    protected function setUp(): void
    {
        $this->parser = new DateParser();
    }

    public function test_auckland_date_is_converted_to_utc(): void
    {
        $date = $this->parser->toUtc('2026-03-11T09:00:00');

        self::assertSame(
            '2026-03-10 20:00:00.000000+00:00',
            $date->format('Y-m-d H:i:s.uP')
        );
    }

    public function test_fractional_seconds_are_preserved(): void
    {
        $date = $this->parser->toUtc('2026-03-11T09:00:00.123456');

        self::assertSame('123456', $date->format('u'));
    }

    public function test_invalid_date_is_rejected(): void
    {
        $this->expectException(Throwable::class);

        $this->parser->toUtc('not-a-date');
    }

    public function test_nonexistent_daylight_saving_time_is_rejected(): void
    {
        $this->expectException(Throwable::class);

        $this->parser->toUtc('2026-09-27T02:30:00');
    }

    public function test_ambiguous_daylight_saving_time_is_rejected(): void
    {
        $this->expectException(Throwable::class);

        $this->parser->toUtc('2026-04-05T02:30:00');
    }
}
