CREATE SCHEMA IF NOT EXISTS openapi_diff_guard;

CREATE TABLE IF NOT EXISTS openapi_diff_guard.diff_audits (
    id SERIAL PRIMARY KEY,
    preset_id TEXT NOT NULL,
    api_title TEXT NOT NULL,
    baseline_version TEXT NOT NULL,
    candidate_version TEXT NOT NULL,
    verdict TEXT NOT NULL,
    semver_bump TEXT NOT NULL,
    breaking_count INTEGER NOT NULL DEFAULT 0,
    caution_count INTEGER NOT NULL DEFAULT 0,
    safe_count INTEGER NOT NULL DEFAULT 0,
    summary_json JSONB NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_odg_audits_created_at
    ON openapi_diff_guard.diff_audits (created_at DESC);
