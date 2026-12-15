<?php
declare(strict_types=1);

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class DateParser
{
    private DateTimeZone $institutionTimezone;

    private DateTimeZone $utcTimezone;

    public function __construct()
    {
        $this->institutionTimezone = new DateTimeZone(
            'Pacific/Auckland'
        );

        $this->utcTimezone = new DateTimeZone('UTC');
    }

    /**
     * Parse institution-local ISO-8601 datetime
     * and return the equivalent UTC datetime.
     */
    public function toUtc(string $value): DateTimeImmutable
    {
        $value = trim($value);

        if (!preg_match(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?$/',
            $value
        )) {
            throw new InvalidArgumentException(
                'Date must use ISO-8601 local time without a timezone offset.'
            );
        }

        $hasFraction = str_contains($value, '.');

        if ($hasFraction) {
            [$wholeSeconds, $fraction] = explode('.', $value, 2);

            $fraction = str_pad($fraction, 6, '0');

            $parseValue = $wholeSeconds . '.' . $fraction;

            $format = '!Y-m-d\TH:i:s.u';
        } else {
            $parseValue = $value;

            $format = '!Y-m-d\TH:i:s';
        }

        // Parse the wall-clock value independently of the server timezone.
        $wallClock = DateTimeImmutable::createFromFormat(
            $format,
            $parseValue,
            $this->utcTimezone
        );

        $errors = DateTimeImmutable::getLastErrors();

        if (
            $wallClock === false ||
            (
                $errors !== false &&
                (
                    $errors['warning_count'] > 0 ||
                    $errors['error_count'] > 0
                )
            )
        ) {
            throw new InvalidArgumentException(
                'Invalid date or time value.'
            );
        }

        $fraction = $hasFraction
            ? substr($parseValue, -6)
            : '000000';

        $localComparison = $wallClock->format(
            'Y-m-d\TH:i:s.u'
        );

        // Find all UTC instants that could represent this local time.
        $wallTimestamp = $wallClock->getTimestamp();

        $transitions = $this->institutionTimezone->getTransitions(
            $wallTimestamp - 172800,
            $wallTimestamp + 172800
        );

        if ($transitions === false) {
            throw new InvalidArgumentException(
                'Unable to determine institution timezone.'
            );
        }

        $offsets = [];

        foreach ($transitions as $transition) {
            $offsets[$transition['offset']] = true;
        }

        $matches = [];

        foreach (array_keys($offsets) as $offset) {
            $candidateTimestamp = $wallTimestamp - $offset;

            $candidate = (new DateTimeImmutable('@' . $candidateTimestamp))
                ->setTimezone($this->institutionTimezone);

            $candidateLocal = $candidate->format(
                'Y-m-d\TH:i:s'
            );

            if (
                $candidateLocal === $wallClock->format('Y-m-d\TH:i:s')
            ) {
                $candidateUtc = $candidate->setTimezone(
                    $this->utcTimezone
                );

                if ($hasFraction) {
                    $candidateUtc = $candidateUtc->modify(
                        '+' . (int) $fraction . ' microseconds'
                    );
                }

                $matches[$candidateUtc->format('U.u')] = $candidateUtc;
            }
        }

        if (count($matches) === 0) {
            throw new InvalidArgumentException(
                'Local time does not exist in Pacific/Auckland because of a daylight-saving transition.'
            );
        }

        if (count($matches) > 1) {
            throw new InvalidArgumentException(
                'Local time is ambiguous in Pacific/Auckland because of a daylight-saving transition.'
            );
        }

        return array_values($matches)[0];
    }
}
