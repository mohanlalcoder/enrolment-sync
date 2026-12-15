# Architecture Decisions

## 1. Shared import core

The CSV import logic is implemented in reusable PHP classes rather than inside the CLI or HTTP controller.

This keeps parsing, normalization, validation, diffing and applying consistent across entry points.

## 2. PostgreSQL staging

The application targets large CSV files, so it does not load the entire file into a PHP array.

Rows are read incrementally and staged in PostgreSQL. SQL queries perform duplicate detection, role-conflict detection and comparison with existing enrolments.

Preview rows are fetched in batches.

## 3. Duplicate handling

The duplicate key is normalized email + course code + role.

The first valid row wins. Later rows with the same key are skipped. If a later row has an older source timestamp than the first row, its reason is `stale_source`.

Rows with the same email and course but different roles are conflicts. All affected valid rows are marked as conflicts.

## 4. Validation order

Rows are validated before participating in duplicate and role-conflict detection.

This prevents malformed records from causing valid records to be incorrectly skipped or marked as conflicting.

The validation reason vocabulary is restricted by the assessment. Unsupported enum values are therefore reported using the available validation reason vocabulary, with more detailed information retained in validation errors.

## 5. Timestamp handling

Input timestamps represent local `Pacific/Auckland` wall-clock time.

The date parser explicitly handles daylight-saving transitions. Nonexistent and ambiguous local times are rejected rather than silently interpreted.

Accepted timestamps are converted to UTC before persistence.

## 6. Stale source protection

An existing enrolment is updated only when the incoming `source_updated_at` is strictly newer than the stored timestamp.

This protects newer source data from older imports.

## 7. Database uniqueness and concurrency

A unique constraint on person + course + role prevents duplicate enrolments.

A PostgreSQL transaction and advisory lock serialize apply operations from this application. Conditional upserts provide an additional stale-source safeguard.

## 8. Idempotency

Repeated imports of identical source data should not create duplicate records or change existing enrolments unnecessarily.

The diff engine classifies matching records as unchanged, and the database enforces enrolment uniqueness.

## 9. Deletion behaviour

Rows absent from a CSV are not deleted.

The assessment defines create, update, unchanged, skip and conflict outcomes but does not define a delete action. Automatically deleting absent records would therefore be unsafe.

## 10. Failed imports

Applying an import is transactional. A failure should roll back the enrolment changes rather than leave a partially applied batch.

Batch failure status is recorded separately after rollback.

## 11. API and frontend separation

The HTTP controller delegates to the same import core used by the CLI. React communicates through JSON endpoints and does not implement import business rules.

## 12. Trade-offs and future improvements

With more time, I would:

- Add authentication, authorization and CSRF protection.
- Add a durable job queue for very large imports.
- Add upload retention and cleanup policies.
- Add explicit import cancellation and expiry.
- Record actual affected-row counts during concurrent applies.
- Add PostgreSQL integration tests for concurrent imports and transaction rollback.
- Add observability for import duration, throughput, failures and memory use.
- Add a production deployment configuration with restricted CORS and secure file storage.
