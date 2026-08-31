-- Runs against the default database (POSTGRES_DB) on first container
-- start. pgvector is a hard requirement from spec §3/§4 -- enabled here so
-- it's available from Phase 1 rather than bolted on when the AI engine
-- lands in Phase 7.
CREATE EXTENSION IF NOT EXISTS vector;
