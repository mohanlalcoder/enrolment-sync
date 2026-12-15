<?php
namespace App\Http;

use App\Core\CsvReader;
use App\Core\ImportApplier;
use App\Core\ImportDiffEngine;
use App\Core\RowValidator;
use App\Support\DataNormalizer;
use App\Support\DateParser;
use PDO;
use RuntimeException;
use Throwable;

class ImportController
{
    private string $storageDirectory;

    public function __construct(private PDO $pdo)
    {
        $this->storageDirectory = dirname(__DIR__, 2)
            . '/storage/imports';

        if (!is_dir($this->storageDirectory)) {
            mkdir($this->storageDirectory, 0775, true);
        }
    }

    private function engine(): ImportDiffEngine
    {
        return new ImportDiffEngine(
            $this->pdo,
            new CsvReader(),
            new RowValidator(
                new DataNormalizer(),
                new DateParser()
            )
        );
    }

    private function applier(): ImportApplier
    {
        return new ImportApplier($this->pdo);
    }

    private function filePath(string $id): string
    {
        if (!preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
            $id
        )) {
            throw new RuntimeException('Invalid import ID.');
        }

        return $this->storageDirectory . '/' . $id . '.csv';
    }

    public function preview(): never
    {
        if (
            !isset($_FILES['file']) ||
            $_FILES['file']['error'] !== UPLOAD_ERR_OK
        ) {
            JsonResponse::error('Please upload a valid CSV file.');
        }

        $upload = $_FILES['file'];

        if (
            strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION))
            !== 'csv'
        ) {
            JsonResponse::error('Only CSV files are accepted.');
        }

        if (!is_uploaded_file($upload['tmp_name'])) {
            JsonResponse::error('Invalid uploaded file.');
        }

        $temporaryPath = $this->storageDirectory
            . '/' . bin2hex(random_bytes(16)) . '.upload';

        if (!move_uploaded_file(
            $upload['tmp_name'],
            $temporaryPath
        )) {
            JsonResponse::error('Could not store uploaded CSV.', 500);
        }

        $batchId = null;

        try {
            $batchId = $this->applier()->createBatch(
                $temporaryPath,
                basename($upload['name'])
            );

            $finalPath = $this->filePath($batchId);

            if (!rename($temporaryPath, $finalPath)) {
                throw new RuntimeException(
                    'Could not save uploaded CSV.'
                );
            }

            $counts = [
                'create' => 0,
                'update' => 0,
                'unchanged' => 0,
                'skip' => 0,
                'conflict' => 0,
            ];

            foreach ($this->engine()->preview($finalPath) as $row) {
                $this->applier()->recordPreviewRow($batchId, $row);
                $counts[$row['action']]++;
            }

            $updateCounts = $this->pdo->prepare(
                "UPDATE import_batches
                SET
                    total_rows = :total,
                    created_count = :created,
                    updated_count = :updated,
                    unchanged_count = :unchanged,
                    skipped_count = :skipped,
                    conflict_count = :conflict,
                    updated_at = NOW()
                WHERE id = :id"
            );

            $updateCounts->execute([
                'total' => array_sum($counts),
                'created' => $counts['create'],
                'updated' => $counts['update'],
                'unchanged' => $counts['unchanged'],
                'skipped' => $counts['skip'],
                'conflict' => $counts['conflict'],
                'id' => $batchId,
            ]);

            JsonResponse::send([
                'message' => 'CSV preview created successfully.',
                'batch_id' => $batchId,
                'filename' => basename($upload['name']),
                'status' => 'previewed',
                'summary' => $counts,
            ], 201);
        } catch (Throwable $e) {
            @unlink($temporaryPath);

            if ($batchId !== null) {
                @unlink($this->filePath($batchId));

                $failed = $this->pdo->prepare(
                    "UPDATE import_batches
                     SET status = 'failed',
                         updated_at = NOW()
                     WHERE id = :id
                       AND status <> 'completed'"
                );

                $failed->execute(['id' => $batchId]);
            }

            JsonResponse::error($e->getMessage(), 422);
        }
    }

    public function show(string $id): never
    {
        $batch = $this->findBatch($id);

        if (!$batch) {
            JsonResponse::error('Import batch not found.', 404);
        }

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = min(
            100,
            max(1, (int) ($_GET['per_page'] ?? 10))
        );

        $action = $_GET['action'] ?? null;

        $allowedActions = [
            'create',
            'update',
            'unchanged',
            'skip',
            'conflict',
        ];

        if ($action !== null && !in_array(
            $action,
            $allowedActions,
            true
        )) {
            JsonResponse::error('Invalid action filter.');
        }

        $where = 'WHERE batch_id = :batch_id';

        if ($action !== null) {
            $where .= ' AND action = :action';
        }

        $count = $this->pdo->prepare(
            "SELECT COUNT(*) FROM import_rows {$where}"
        );

        $count->bindValue(':batch_id', $id);

        if ($action !== null) {
            $count->bindValue(':action', $action);
        }

        $count->execute();

        $total = (int) $count->fetchColumn();

        $offset = ($page - 1) * $perPage;

        $query = $this->pdo->prepare(
            "SELECT
                line_number,
                action,
                reason,
                row_data
             FROM import_rows
             {$where}
             ORDER BY line_number
             LIMIT :limit OFFSET :offset"
        );

        $query->bindValue(':batch_id', $id);
        $query->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $query->bindValue(':offset', $offset, PDO::PARAM_INT);

        if ($action !== null) {
            $query->bindValue(':action', $action);
        }

        $query->execute();

        $rows = array_map(
            static function (array $row): array {
                $row['line_number'] = (int) $row['line_number'];

                if (is_string($row['row_data'])) {
                    $row['row_data'] = json_decode(
                        $row['row_data'],
                        true
                    );
                }

                return $row;
            },
            $query->fetchAll(PDO::FETCH_ASSOC)
        );

        JsonResponse::send([
            'batch' => $batch,
            'rows' => $rows,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ]);
    }

    public function apply(string $id): never
    {
        $batch = $this->findBatch($id);

        if (!$batch) {
            JsonResponse::error('Import batch not found.', 404);
        }

        if ($batch['status'] !== 'previewed') {
            JsonResponse::error(
                'Only previewed imports can be applied.',
                409
            );
        }

        try {
            $file = $this->filePath($id);

            if (!is_file($file)) {
                JsonResponse::error(
                    'Original uploaded CSV is no longer available.',
                    404
                );
            }

            if (!hash_equals(
                $batch['file_sha256'],
                hash_file('sha256', $file)
            )) {
                JsonResponse::error(
                    'Uploaded CSV has changed. Preview it again.',
                    409
                );
            }

            // Rebuild the temporary staging table on this request's
            // database connection. Do not record preview rows again.
            foreach ($this->engine()->preview($file) as $_row) {
                // Consume the generator to complete staging.
            }

            $summary = $this->applier()->apply($id);

            JsonResponse::send([
                'message' => 'Import applied successfully.',
                'summary' => $summary,
            ]);
        } catch (Throwable $e) {
            JsonResponse::error($e->getMessage(), 422);
        }
    }

    public function rejects(string $id): never
    {
        $batch = $this->findBatch($id);

        if (!$batch) {
            JsonResponse::error('Import batch not found.', 404);
        }

        header('Content-Type: text/csv; charset=utf-8');
        header(
            'Content-Disposition: attachment; filename="'
            . $id . '-rejected.csv"'
        );

        $output = fopen('php://output', 'w');

        fputcsv($output, [
            'line',
            'action',
            'reason',
            'raw_data',
        ], ',', '"', '');

        $query = $this->pdo->prepare(
            "SELECT line_number, action, reason, row_data
             FROM import_rows
             WHERE batch_id = :id
               AND action IN ('skip', 'conflict')
             ORDER BY line_number"
        );

        $query->execute(['id' => $id]);

        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            fputcsv($output, [
                $row['line_number'],
                $row['action'],
                $row['reason'],
                $row['row_data'],
            ], ',', '"', '');
        }

        fclose($output);
        exit;
    }

    private function findBatch(string $id): ?array
    {
        $query = $this->pdo->prepare(
            'SELECT
                id,
                filename,
                file_sha256,
                status,
                total_rows,
                created_count,
                updated_count,
                unchanged_count,
                skipped_count,
                conflict_count,
                created_at,
                updated_at
             FROM import_batches
             WHERE id = :id'
        );

        $query->execute(['id' => $id]);

        $batch = $query->fetch(PDO::FETCH_ASSOC);

        return $batch ?: null;
    }

    public function index(): never
    {
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = min(50, max(1, (int) ($_GET['per_page'] ?? 10)));
        $offset = ($page - 1) * $perPage;

        $total = (int) $this->pdo
            ->query('SELECT COUNT(*) FROM import_batches')
            ->fetchColumn();

        $query = $this->pdo->prepare(
            'SELECT
                id,
                filename,
                status,
                total_rows,
                created_count,
                updated_count,
                unchanged_count,
                skipped_count,
                conflict_count,
                created_at
            FROM import_batches
            ORDER BY created_at DESC
            LIMIT :limit OFFSET :offset'
        );

        $query->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $query->bindValue(':offset', $offset, PDO::PARAM_INT);
        $query->execute();

        JsonResponse::send([
            'imports' => $query->fetchAll(PDO::FETCH_ASSOC),
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ]);
    }
}
