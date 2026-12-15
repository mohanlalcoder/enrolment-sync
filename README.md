# Enrolment Sync

A CSV-based enrolment synchronization tool built with PHP 8.4, PostgreSQL 16, React, TypeScript and Docker Compose.

## 1. Overview

Enrolment Sync imports enrolment records from CSV files into PostgreSQL. The same PHP import core is used by the CLI and HTTP API.

The import workflow is:

1. Upload or provide a CSV file.
2. Parse the CSV incrementally.
3. Normalize and validate each row.
4. Stage validated data in PostgreSQL.
5. Detect duplicate rows and role conflicts.
6. Compare incoming rows with existing enrolments.
7. Preview the proposed actions.
8. Apply eligible creates and updates in a transaction.
9. Record batch summaries and row-level outcomes.

Supported preview actions:

- `create`
- `update`
- `unchanged`
- `skip`
- `conflict`

## 2. Technology

- PHP 8.4
- PostgreSQL 16
- PDO
- React
- TypeScript
- Vite
- Docker Compose
- PHPUnit

## 3. Architecture

### PHP import core

The import core is independent of the entry point.

- `CsvReader`: streams CSV records and validates headers.
- `DataNormalizer`: normalizes email addresses, names, course codes and enum values.
- `DateParser`: converts Pacific/Auckland local timestamps to UTC.
- `RowValidator`: validates individual CSV records.
- `ImportDiffEngine`: stages records and calculates preview actions.
- `ImportApplier`: applies eligible changes and records batch results.

The CLI and HTTP API both use these classes.

### Database

PostgreSQL stores:

- People
- Courses
- Enrolments
- Import batches
- Import row results

Indexes and unique constraints protect lookup performance and enrolment uniqueness.

### Frontend

The React application provides:

- CSV upload
- Preview summary
- Row-level preview
- Action filtering
- Pagination
- Apply action
- Import history
- Rejected-row CSV download

## 4. Requirements

Install:

- Docker Desktop
- Git
- PHP 8.4 and Composer (optional when running PHP through Docker)
- Node.js 22 and npm (optional when using the web container)

## 5. Setup

Clone the repository:

```bash
git clone https://github.com/mohanlalcoder/enrolment-sync.git
cd enrolment-sync
```

Create the environment file:

```bash
cp .env.example .env
```

Start services:

```bash
docker compose up --build -d
```

Install PHP dependencies:

```bash
docker compose exec api composer install
```

Create the database schema:

```bash
docker compose exec api php bin/sync create-schema
```

Install frontend dependencies:

```bash
cd web
npm install
npm run build
cd ..
```

## 6. CLI usage

Preview without changing enrolment data:

```bash
php bin/sync import --file sample/enrolments_sample.csv --dry-run --format=json
```

Text preview:

```bash
php bin/sync import --file sample/enrolments_sample.csv --dry-run --format=text
```

Apply an import:

```bash
php bin/sync import --file sample/enrolments_sample.csv --format=text
```

Create the database schema:

```bash
php bin/sync create-schema
```

The JSON dry-run output uses this structure:

```json
{
  "rows": [
    {
      "line": 1,
      "action": "create",
      "reason": "ok"
    }
  ]
}
```

## 7. HTTP API

| Method | Endpoint                    | Purpose                               |
|--------|-----------------------------|---------------------------------------|
| GET    | `/api/health`               | Health check                          |
| POST   | `/api/imports/preview`      | Upload and preview CSV                |
| GET    | `/api/imports`              | List import batches                   |
| GET    | `/api/imports/{id}`         | View batch and rows                   |
| POST   | `/api/imports/{id}/apply`   | Apply a previewed import              |
| GET    | `/api/imports/{id}/rejects` | Download skipped and conflicting rows |

For preview upload, send a multipart form request with a `file` field.

## 8. CSV format

Required headers:

```text
email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at
```

Additional CSV columns are accepted.

Timestamps are interpreted as local `Pacific/Auckland` time and stored as UTC.

The accepted roles are:

- student
- teacher
- assistant

The accepted statuses are:

- active
- suspended

## 9. Import rules

- Email addresses are trimmed and lowercased.
- Course codes are trimmed and uppercased.
- Display names have whitespace normalized.
- Invalid rows do not participate in duplicate or role-conflict checks.
- Duplicate key: normalized email + course code + role.
- The first valid row wins for a duplicate key.
- Different roles for the same email and course cause a conflict for all affected valid rows.
- Incoming source timestamps must be newer to update an existing enrolment.
- Missing rows in a CSV are not deleted from the database.
- Re-importing identical source data should not create duplicate enrolments or unnecessary updates.

## 10. Testing

Run unit tests:

```bash
docker compose exec api composer test
```

Run PHP syntax checks:

```bash
docker compose exec api php -l bin/sync
```

Run the sample preview with the required memory limit:

```bash
docker compose exec api php -d memory_limit=128M bin/sync import --file sample/enrolments_sample.csv --dry-run --format=json
```

See `tests/Integration/README.md` for PostgreSQL integration and large-file test scenarios.

## 11. Performance

The import reader yields rows incrementally. The diff engine stages rows in PostgreSQL and retrieves preview results in batches rather than building a PHP array containing the complete CSV.

The target workload is 2,00,000 CSV rows under a PHP memory limit of 128 MB. Runtime and memory usage should be measured on the target environment.

## 12. Assumptions and limitations

- The source CSV is authoritative for records included in that import.
- Records absent from the CSV are not automatically deleted.
- Source timestamps are used to prevent stale enrolment updates.
- Invalid role or status values are rejected using the available validation reason vocabulary.
- The development frontend uses a Vite API proxy.
- Production deployment requires authentication, authorization, CSRF protection where applicable, secure upload retention and production CORS configuration.
- Import batches and original files require a retention policy for long-term operation.

See `DECISIONS.md` for the reasoning behind important implementation choices.

## 13. AI-assisted development

AI assistance was used during implementation and review. The actual prompts and the developer's verification steps should be recorded in `AI_USAGE.md`.
