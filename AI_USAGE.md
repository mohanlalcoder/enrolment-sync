# AI Usage Log

## Tools used

ChatGPT was used as an AI-assisted development and review tool.

## Areas where AI assistance was used

- Planning the application architecture and implementation phases.
- Discussing PHP CSV parsing and validation.
- Reviewing data normalization and timezone conversion.
- Designing PostgreSQL staging and diff logic.
- Discussing idempotent database writes and stale-source protection.
- Drafting CLI and HTTP API implementation steps.
- Building the React upload and preview workflow.
- Preparing test scenarios.

## Developer verification

AI-generated suggestions were reviewed and adapted during implementation.

The developer is responsible for:

- Running the application locally.
- Reviewing and correcting generated code.
- Running PHPUnit tests.
- Running database integration checks.
- Verifying import idempotency.
- Verifying behaviour under the 128 MB memory limit.
- Reviewing the final Git repository before submission.

## Prompt evidence

The assessment requests of actual AI prompts.

1. Project setup
   - Prompt: Build an Enrolment Sync tool using PHP 8.4, PostgreSQL 16, React, TypeScript, Vite and Docker Compose.
2. Database schema
   - Prompt: Create the PostgreSQL schema for people, courses, enrolments, import batches and import rows.
3. CSV processing
   - Prompt: Implement a memory-efficient CSV reader and data normalisation for up to 200,000 rows.
4. Validation
   - Prompt: Implement email, required-field, date, role and status validation with clear rejection reasons.
5. Diff engine
   - Prompt: Implement preview logic for create, update, unchanged, skip and conflict actions.
6. Import application
   - Prompt: Implement transactional, idempotent imports with stale-source protection and concurrency handling.
7. API and React UI
   - Prompt: Build the HTTP API and React interface for uploading, previewing, applying and reviewing imports.
8. Testing
   - Prompt: Add PHPUnit tests, integration test scenarios, a 200,000-row CSV generator.

Only include prompts that were actually used. Do not create mock screenshots or represent generated examples as actual conversation evidence.
