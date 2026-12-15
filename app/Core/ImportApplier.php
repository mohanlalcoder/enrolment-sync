<?php
namespace App\Core;

use PDO;
use RuntimeException;
use Throwable;

class ImportApplier
{
    public function __construct(private PDO $pdo)
    {
    }

    public function createBatch(
        string $file,
        ?string $originalFilename = null
    ): string {
        $uuid = $this->uuid();

        $statement = $this->pdo->prepare(
            'INSERT INTO import_batches (
                id,
                filename,
                file_sha256,
                status
            ) VALUES (
                :id,
                :filename,
                :file_sha256,
                :status
            )'
        );

        $statement->execute([
            'id' => $uuid,
            'filename' => $originalFilename ?? basename($file),
            'file_sha256' => hash_file('sha256', $file),
            'status' => 'previewed',
        ]);

        return $uuid;
    }

    /**
     * Save a preview row while the preview generator is running.
     */
    public function recordPreviewRow(
        string $batchId,
        array $preview
    ): void {
        $statement = $this->pdo->prepare(
            'INSERT INTO import_rows (
                batch_id,
                line_number,
                action,
                reason,
                row_data
            )
            SELECT
                :batch_id,
                line_number,
                :action,
                :reason,
                raw_data
            FROM sync_stage
            WHERE line_number = :line_number'
        );

        $statement->execute([
            'batch_id' => $batchId,
            'line_number' => $preview['line'],
            'action' => $preview['action'],
            'reason' => $preview['reason'],
        ]);

        if ($statement->rowCount() !== 1) {
            throw new RuntimeException(
                'Could not save preview row ' . $preview['line']
            );
        }
    }

    public function apply(string $batchId): array
    {
        try {
            $this->pdo->beginTransaction();

            // Serialize imports using this application.
            $this->pdo->query(
                "SELECT pg_advisory_xact_lock(
                    hashtext('enrolment-sync-import')::bigint
                )"
            );

            $updateStatus = $this->pdo->prepare(
                "UPDATE import_batches
                 SET status = 'applying',
                     updated_at = NOW()
                 WHERE id = :id
                   AND status = 'previewed'"
            );

            $updateStatus->execute(['id' => $batchId]);

            if ($updateStatus->rowCount() !== 1) {
                throw new RuntimeException(
                    'Import batch is not available for applying.'
                );
            }

            // Create missing people without changing existing names.
            // Names are updated only after successful enrolment writes.
            $this->pdo->exec(
                "INSERT INTO people (
                    email,
                    first_name,
                    last_name
                )
                SELECT DISTINCT ON (s.email)
                    s.email,
                    s.first_name,
                    s.last_name
                FROM sync_stage s
                JOIN import_rows ir
                    ON ir.line_number = s.line_number
                WHERE ir.batch_id = " . $this->pdo->quote($batchId) . "
                  AND ir.action IN ('create', 'update')
                ORDER BY
                    s.email,
                    s.source_updated_at DESC,
                    s.line_number DESC
                ON CONFLICT (email) DO NOTHING"
            );

            // Create missing courses.
            $this->pdo->exec(
                "INSERT INTO courses (course_code)
                SELECT DISTINCT s.course_code
                FROM sync_stage s
                JOIN import_rows ir
                    ON ir.line_number = s.line_number
                WHERE ir.batch_id = " . $this->pdo->quote($batchId) . "
                  AND ir.action IN ('create', 'update')
                ON CONFLICT (course_code) DO NOTHING"
            );

            // Insert new enrolments and update only when the incoming
            // source timestamp is strictly newer. Update person names
            // only when the corresponding enrolment was successfully
            // inserted or updated.
            $upsert = $this->pdo->prepare(
                "WITH applied AS (
                    INSERT INTO enrolments (
                        person_id,
                        course_id,
                        role,
                        starts_at,
                        ends_at,
                        status,
                        source_updated_at
                    )
                    SELECT
                        p.id,
                        c.id,
                        s.role,
                        s.starts_at,
                        s.ends_at,
                        s.status,
                        s.source_updated_at
                    FROM sync_stage s
                    JOIN import_rows ir
                        ON ir.line_number = s.line_number
                    JOIN people p
                        ON p.email = s.email
                    JOIN courses c
                        ON c.course_code = s.course_code
                    WHERE ir.batch_id = :batch_id
                      AND ir.action IN ('create', 'update')
                    ORDER BY s.line_number
                    ON CONFLICT (person_id, course_id, role)
                    DO UPDATE SET
                        starts_at = EXCLUDED.starts_at,
                        ends_at = EXCLUDED.ends_at,
                        status = EXCLUDED.status,
                        source_updated_at = EXCLUDED.source_updated_at,
                        updated_at = NOW()
                    WHERE EXCLUDED.source_updated_at > enrolments.source_updated_at
                    RETURNING person_id, course_id, role, source_updated_at
                ),
                latest_names AS (
                    SELECT DISTINCT ON (a.person_id)
                        a.person_id,
                        s.first_name,
                        s.last_name
                    FROM applied a
                    JOIN people p ON p.id = a.person_id
                    JOIN courses c ON c.id = a.course_id
                    JOIN sync_stage s
                        ON s.email = p.email
                       AND s.course_code = c.course_code
                       AND s.role = a.role
                       AND s.source_updated_at = a.source_updated_at
                    ORDER BY a.person_id, a.source_updated_at DESC, s.line_number DESC
                )
                UPDATE people p
                SET first_name = n.first_name,
                    last_name = n.last_name,
                    updated_at = NOW()
                FROM latest_names n
                WHERE p.id = n.person_id"
            );

            $upsert->execute(['batch_id' => $batchId]);

            // Counts are based on the preview classification.
            $countStatement = $this->pdo->prepare(
                "UPDATE import_batches
                 SET
                    total_rows = (
                        SELECT COUNT(*)
                        FROM import_rows
                        WHERE batch_id = :batch_id
                    ),
                    created_count = (
                        SELECT COUNT(*) FROM import_rows
                        WHERE batch_id = :batch_id
                          AND action = 'create'
                    ),
                    updated_count = (
                        SELECT COUNT(*) FROM import_rows
                        WHERE batch_id = :batch_id
                          AND action = 'update'
                    ),
                    unchanged_count = (
                        SELECT COUNT(*) FROM import_rows
                        WHERE batch_id = :batch_id
                          AND action = 'unchanged'
                    ),
                    skipped_count = (
                        SELECT COUNT(*) FROM import_rows
                        WHERE batch_id = :batch_id
                          AND action = 'skip'
                    ),
                    conflict_count = (
                        SELECT COUNT(*) FROM import_rows
                        WHERE batch_id = :batch_id
                          AND action = 'conflict'
                    ),
                    status = 'completed',
                    updated_at = NOW()
                 WHERE id = :batch_id"
            );

            $countStatement->execute(['batch_id' => $batchId]);

            $summary = $this->getSummary($batchId);

            $this->pdo->commit();

            return $summary;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            // Mark the batch failed outside the rolled-back transaction.
            $failed = $this->pdo->prepare(
                "UPDATE import_batches
                 SET status = 'failed',
                     updated_at = NOW()
                 WHERE id = :id
                   AND status <> 'completed'"
            );

            $failed->execute(['id' => $batchId]);

            throw $e;
        }
    }

    private function getSummary(string $batchId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT
                id,
                status,
                total_rows,
                created_count,
                updated_count,
                unchanged_count,
                skipped_count,
                conflict_count
             FROM import_batches
             WHERE id = :id'
        );

        $statement->execute(['id' => $batchId]);

        return $statement->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function uuid(): string
    {
        $bytes = random_bytes(16);

        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        $hex = bin2hex($bytes);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20)
        );
    }
}
