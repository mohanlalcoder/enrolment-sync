<?php
declare(strict_types=1);

namespace App\Core;

use App\Support\DataNormalizer;
use App\Support\DateParser;
use DateTimeImmutable;
use Throwable;

final class RowValidator
{
    private const REQUIRED_FIELDS = [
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

    private const ALLOWED_ROLES = [
        'student',
        'teacher',
        'assistant',
    ];

    private const ALLOWED_STATUSES = [
        'active',
        'suspended',
    ];

    public function __construct(
        private readonly DataNormalizer $normalizer,
        private readonly DateParser $dateParser
    ) {
    }

    /**
     * @param array<string, string> $row
     * @return array{
     *     valid: bool,
     *     reason: string,
     *     errors: list<string>,
     *     data: array<string, mixed>
     * }
     */
    public function validate(array $row): array
    {
        $errors = [];
        $reason = 'ok';

        // 1. Check required fields.
        foreach (self::REQUIRED_FIELDS as $field) {
            if (
                !isset($row[$field]) ||
                trim((string) $row[$field]) === ''
            ) {
                $errors[] = "{$field} is required.";

                if ($reason === 'ok') {
                    $reason = 'missing_field';
                }
            }
        }

        // 2. Normalise incoming values.
        $data = [
            'email' => $this->normalizer->email(
                $row['email'] ?? ''
            ),

            'first_name' => $this->normalizer->displayName(
                $row['first_name'] ?? ''
            ),

            'last_name' => $this->normalizer->displayName(
                $row['last_name'] ?? ''
            ),

            'course_code' => $this->normalizer->courseCode(
                $row['course_code'] ?? ''
            ),

            'role' => $this->normalizer->role(
                $row['role'] ?? ''
            ),

            'status' => $this->normalizer->status(
                $row['status'] ?? ''
            ),
        ];

        // 3. Validate email.
        $email = $data['email'];

        if (
            $email !== '' &&
            (
                strlen($email) > 320 ||
                filter_var($email, FILTER_VALIDATE_EMAIL) === false
            )
        ) {
            $errors[] = 'Email address is invalid.';

            if ($reason === 'ok') {
                $reason = 'invalid_email';
            }
        }

        // 4. Validate role.
        if (
            $data['role'] !== '' &&
            !in_array($data['role'], self::ALLOWED_ROLES, true)
        ) {
            $errors[] = 'Role must be student, teacher or assistant.';

            if ($reason === 'ok') {
                $reason = 'missing_field';
            }
        }

        // 5. Validate status.
        if (
            $data['status'] !== '' &&
            !in_array($data['status'], self::ALLOWED_STATUSES, true)
        ) {
            $errors[] = 'Status must be active or suspended.';

            if ($reason === 'ok') {
                $reason = 'missing_field';
            }
        }

        // 6. Validate dates.
        $dateFields = [
            'starts_at',
            'ends_at',
            'source_updated_at',
        ];

        $parsedDates = [];

        foreach ($dateFields as $field) {
            $value = trim($row[$field] ?? '');

            if ($value === '') {
                continue;
            }

            try {
                $parsedDates[$field] = $this->dateParser->toUtc(
                    $value
                );
            } catch (Throwable $exception) {
                $errors[] = "{$field}: {$exception->getMessage()}";

                if ($reason === 'ok') {
                    $reason = 'bad_date';
                }
            }
        }

        // 7. Check enrolment date range.
        if (
            isset($parsedDates['starts_at']) &&
            isset($parsedDates['ends_at']) &&
            $parsedDates['ends_at'] <= $parsedDates['starts_at']
        ) {
            $errors[] = 'ends_at must be later than starts_at.';

            if ($reason === 'ok') {
                $reason = 'ends_before_start';
            }
        }

        // 8. Convert dates into database-friendly UTC values.
        foreach ($parsedDates as $field => $date) {
            $data[$field] = $date->format(
                'Y-m-d H:i:s.uP'
            );
        }

        return [
            'valid' => $errors === [],
            'reason' => $reason,
            'errors' => $errors,
            'data' => $data,
        ];
    }
}
