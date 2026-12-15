<?php
namespace App\Core;

use PDO;
use RuntimeException;
use Throwable;

class ImportDiffEngine
{
    public function __construct(
        private PDO $pdo,
        private CsvReader $csvReader,
        private RowValidator $validator
    ) {
    }

    /**
     * Stage the CSV and return a generator of preview results.
     *
     * Each yielded result contains:
     * line, action, reason.
     */
    public function preview(string $file): \Generator
    {
        if (!is_file($file) || !is_readable($file)) {
            throw new RuntimeException("CSV file is not readable: {$file}");
        }

        $this->createTemporaryTable();

        $insert = $this->pdo->prepare(
            'INSERT INTO sync_stage (
                line_number,
                is_valid,
                validation_reason,
                raw_data,
                email,
                first_name,
                last_name,
                course_code,
                role,
                starts_at,
                ends_at,
                status,
                source_updated_at
            ) VALUES (
                :line_number,
                :is_valid,
                :validation_reason,
                CAST(:raw_data AS JSONB),
                :email,
                :first_name,
                :last_name,
                :course_code,
                :role,
                CAST(:starts_at AS TIMESTAMPTZ),
                CAST(:ends_at AS TIMESTAMPTZ),
                :status,
                CAST(:source_updated_at AS TIMESTAMPTZ)
            )'
        );

        $this->pdo->beginTransaction();

        try {
            foreach ($this->csvReader->read($file) as $row) {
                $result = $this->validator->validate($row['data']);

                $data = $result['data'] ?? [];

                $insert->execute([
                    'line_number' => $row['line'],
                    'is_valid' => $result['valid'] ? 'true' : 'false',
                    'validation_reason' => $result['valid']
                        ? null
                        : ($result['reason'] ?? 'missing_field'),
                    'raw_data' => json_encode(
                        $row['data'],
                        JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE
                    ),
                    'email' => $data['email'] ?? null,
                    'first_name' => $data['first_name'] ?? null,
                    'last_name' => $data['last_name'] ?? null,
                    'course_code' => $data['course_code'] ?? null,
                    'role' => $data['role'] ?? null,
                    'starts_at' => $data['starts_at'] ?? null,
                    'ends_at' => $data['ends_at'] ?? null,
                    'status' => $data['status'] ?? null,
                    'source_updated_at' => $data['source_updated_at'] ?? null,
                ]);
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }

        $this->createStageIndexes();

        yield from $this->streamDiffResults();
    }

    private function createTemporaryTable(): void
    {
        $this->pdo->exec('DROP TABLE IF EXISTS sync_stage');

        $this->pdo->exec(
            'CREATE TEMPORARY TABLE sync_stage (
                line_number INTEGER PRIMARY KEY,
                is_valid BOOLEAN NOT NULL,
                validation_reason TEXT NULL,
                raw_data JSONB NOT NULL,
                email TEXT NULL,
                first_name TEXT NULL,
                last_name TEXT NULL,
                course_code TEXT NULL,
                role TEXT NULL,
                starts_at TIMESTAMPTZ NULL,
                ends_at TIMESTAMPTZ NULL,
                status TEXT NULL,
                source_updated_at TIMESTAMPTZ NULL
            ) ON COMMIT PRESERVE ROWS'
        );
    }

    private function createStageIndexes(): void
    {
        $this->pdo->exec(
            'CREATE INDEX sync_stage_key_idx
             ON sync_stage (email, course_code, role)'
        );

        $this->pdo->exec(
            'CREATE INDEX sync_stage_email_course_idx
             ON sync_stage (email, course_code)'
        );

        $this->pdo->exec('ANALYZE sync_stage');
    }

    private function streamDiffResults(): \Generator
    {
        $sql = <<<'SQL'
            
            WITH role_conflicts AS (
                SELECT email, course_code
                FROM sync_stage
                WHERE is_valid = TRUE
                GROUP BY email, course_code
                HAVING COUNT(DISTINCT role) > 1
            ),
            ranked AS (
                SELECT
                    s.*,
                    ROW_NUMBER() OVER (
                        PARTITION BY email, course_code, role
                        ORDER BY line_number
                    ) AS duplicate_number,
                    FIRST_VALUE(source_updated_at) OVER (
                        PARTITION BY email, course_code, role
                        ORDER BY line_number
                    ) AS first_source_updated_at
                FROM sync_stage s
                WHERE is_valid = TRUE
            ),
            classified AS (
                SELECT
                    s.*,
                    r.duplicate_number,
                    r.first_source_updated_at,
                    CASE
                        WHEN s.is_valid = FALSE THEN 'invalid'
                        WHEN rc.email IS NOT NULL THEN 'role_conflict'
                        WHEN r.duplicate_number > 1
                            AND s.source_updated_at < r.first_source_updated_at
                            THEN 'older_duplicate'
                        WHEN r.duplicate_number > 1 THEN 'duplicate'
                        ELSE 'candidate'
                    END AS classification
                FROM sync_stage s
                LEFT JOIN ranked r ON r.line_number = s.line_number
                LEFT JOIN role_conflicts rc
                    ON rc.email = s.email
                AND rc.course_code = s.course_code
            ),
            compared AS (
                SELECT
                    x.*,
                    e.id AS enrolment_id,
                    e.source_updated_at AS existing_source_updated_at,
                    (
                        p.first_name IS NOT DISTINCT FROM x.first_name
                        AND p.last_name IS NOT DISTINCT FROM x.last_name
                        AND e.starts_at IS NOT DISTINCT FROM x.starts_at
                        AND e.ends_at IS NOT DISTINCT FROM x.ends_at
                        AND e.status IS NOT DISTINCT FROM x.status
                    ) AS business_data_same
                FROM classified x
                LEFT JOIN people p ON p.email = x.email
                LEFT JOIN courses c ON c.course_code = x.course_code
                LEFT JOIN enrolments e
                    ON e.person_id = p.id
                AND e.course_id = c.id
                AND e.role = x.role
                WHERE x.classification = 'candidate'
            ),
            preview AS (
                SELECT
                    line_number AS line,
                    'skip' AS action,
                    validation_reason AS reason
                FROM classified
                WHERE classification = 'invalid'

                UNION ALL

                SELECT
                    line_number,
                    'conflict',
                    'role_conflict_in_file'
                FROM classified
                WHERE classification = 'role_conflict'

                UNION ALL

                SELECT
                    line_number,
                    'skip',
                    'stale_source'
                FROM classified
                WHERE classification = 'older_duplicate'

                UNION ALL

                SELECT
                    line_number,
                    'skip',
                    'duplicate_in_file'
                FROM classified
                WHERE classification = 'duplicate'

                UNION ALL

                SELECT
                    line_number,
                    CASE
                        WHEN enrolment_id IS NULL THEN 'create'
                        WHEN business_data_same = TRUE
                            AND source_updated_at <= existing_source_updated_at
                            THEN 'unchanged'
                        WHEN source_updated_at <= existing_source_updated_at
                            THEN 'skip'
                        ELSE 'update'
                    END,
                    CASE
                        WHEN enrolment_id IS NULL THEN 'ok'
                        WHEN business_data_same = TRUE
                            AND source_updated_at <= existing_source_updated_at
                            THEN 'ok'
                        WHEN source_updated_at <= existing_source_updated_at
                            THEN 'stale_source'
                        ELSE 'ok'
                    END
                FROM compared
            )
            SELECT line, action, reason
            FROM preview
            ORDER BY line

        SQL;

        $this->pdo->beginTransaction();

        try {
            $this->pdo->exec(
                'DECLARE sync_preview_cursor NO SCROLL CURSOR FOR ' . $sql
            );

            while (true) {
                $rows = $this->pdo
                    ->query('FETCH FORWARD 500 FROM sync_preview_cursor')
                    ->fetchAll(PDO::FETCH_ASSOC);

                if ($rows === []) {
                    break;
                }

                foreach ($rows as $row) {
                    yield [
                        'line' => (int) $row['line'],
                        'action' => $row['action'],
                        'reason' => $row['reason'],
                    ];
                }
            }

            $this->pdo->exec('CLOSE sync_preview_cursor');
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }
}
