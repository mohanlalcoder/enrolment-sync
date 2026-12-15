
CREATE TABLE IF NOT EXISTS people (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    email VARCHAR(320) NOT NULL UNIQUE,
    first_name VARCHAR(150) NOT NULL,
    last_name VARCHAR(150) NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS courses (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    course_code VARCHAR(100) NOT NULL UNIQUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS enrolments (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,

    person_id BIGINT NOT NULL
        REFERENCES people(id),

    course_id BIGINT NOT NULL
        REFERENCES courses(id),

    role VARCHAR(20) NOT NULL
        CHECK (role IN ('student', 'teacher', 'assistant')),

    starts_at TIMESTAMPTZ NOT NULL,
    ends_at TIMESTAMPTZ NOT NULL,

    status VARCHAR(20) NOT NULL
        CHECK (status IN ('active', 'suspended')),

    source_updated_at TIMESTAMPTZ NOT NULL,

    sync_rev TEXT NOT NULL DEFAULT '80bf0e70',

    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),

    CONSTRAINT unique_enrolment
        UNIQUE (person_id, course_id, role),

    CONSTRAINT valid_enrolment_dates
        CHECK (ends_at > starts_at)
);

CREATE INDEX IF NOT EXISTS idx_enrolments_person
    ON enrolments(person_id);

CREATE INDEX IF NOT EXISTS idx_enrolments_course
    ON enrolments(course_id);

CREATE INDEX IF NOT EXISTS idx_enrolments_source_updated
    ON enrolments(source_updated_at);

CREATE TABLE IF NOT EXISTS import_batches (
    id UUID PRIMARY KEY,

    filename VARCHAR(255) NOT NULL,

    file_sha256 CHAR(64) NOT NULL,

    status VARCHAR(30) NOT NULL
        CHECK (status IN (
            'previewed',
            'applying',
            'completed',
            'failed',
            'expired'
        )),

    confirmation_token_hash VARCHAR(255),

    total_rows INTEGER NOT NULL DEFAULT 0,

    created_count INTEGER NOT NULL DEFAULT 0,
    updated_count INTEGER NOT NULL DEFAULT 0,
    unchanged_count INTEGER NOT NULL DEFAULT 0,
    skipped_count INTEGER NOT NULL DEFAULT 0,
    conflict_count INTEGER NOT NULL DEFAULT 0,

    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ,
    applied_at TIMESTAMPTZ
);

CREATE INDEX IF NOT EXISTS idx_import_batches_created
    ON import_batches(created_at DESC);

CREATE TABLE IF NOT EXISTS import_rows (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,

    batch_id UUID NOT NULL
        REFERENCES import_batches(id)
        ON DELETE CASCADE,

    line_number INTEGER NOT NULL,

    action VARCHAR(20) NOT NULL
        CHECK (action IN (
            'create',
            'update',
            'unchanged',
            'skip',
            'conflict'
        )),

    reason VARCHAR(40) NOT NULL
        CHECK (reason IN (
            'ok',
            'invalid_email',
            'missing_field',
            'bad_date',
            'ends_before_start',
            'role_conflict_in_file',
            'stale_source',
            'duplicate_in_file'
        )),

    row_data JSONB,

    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),

    CONSTRAINT unique_batch_line
        UNIQUE (batch_id, line_number)
);

CREATE INDEX IF NOT EXISTS idx_import_rows_batch
    ON import_rows(batch_id);

CREATE INDEX IF NOT EXISTS idx_import_rows_action
    ON import_rows(batch_id, action);

CREATE INDEX IF NOT EXISTS idx_import_rows_reason
    ON import_rows(batch_id, reason);
