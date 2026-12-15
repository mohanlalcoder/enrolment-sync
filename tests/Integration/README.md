# PostgreSQL Integration Tests

Run these checks against a dedicated test database. Do not run destructive
tests against a database containing production or personal data.

## Required scenarios

1. Empty database:
   - Import the sample CSV.
   - Expect 32 creates, 2 skips and 2 conflicts.

2. Repeated import:
   - Import the exact same CSV again.
   - Expect 0 creates and 0 updates.
   - Expect 32 unchanged rows, 2 skips and 2 conflicts.

3. Stale source:
   - Import a row with a source timestamp newer than the existing record.
   - Verify that the record updates.
   - Import a row with an older timestamp.
   - Verify that it is skipped with `stale_source`.

4. Duplicate within one CSV:
   - Add two valid rows with the same email, course and role.
   - Verify that the first row wins.
   - Verify that the second row is skipped with `duplicate_in_file`.

5. Role conflict:
   - Add two valid rows with the same email and course but different roles.
   - Verify that both rows are marked `conflict`.

6. Invalid rows:
   - Add an invalid email and a row with a missing required field.
   - Verify that invalid rows do not participate in duplicate checks.

7. Transaction rollback:
   - Cause an apply failure.
   - Verify that no partial enrolment changes remain.

8. Concurrency:
   - Run two imports with overlapping enrolment keys.
   - Verify that the database has no duplicate enrolments and stale source
     records are not allowed to overwrite newer records.

9. Large file:
   - Generate a CSV containing 200,000 data rows.
   - Run preview with memory_limit=128M.
   - Confirm that the command completes without an out-of-memory error.
