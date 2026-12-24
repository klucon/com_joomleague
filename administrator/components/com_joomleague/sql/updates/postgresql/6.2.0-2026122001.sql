CREATE TABLE IF NOT EXISTS "#__joomleague_project_legacy_template" (
  "id" BIGSERIAL PRIMARY KEY,
  "project_id" BIGINT NULL,
  "source_row_id" BIGINT NULL,
  "source_project_id" BIGINT NULL,
  "source_template" VARCHAR(100) NOT NULL,
  "target_template" VARCHAR(100) NULL,
  "source_params" TEXT NOT NULL,
  "source_checksum" CHAR(64) NOT NULL,
  "created" TIMESTAMP WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT "fk_jl_project_legacy_template_project"
    FOREIGN KEY ("project_id") REFERENCES "#__joomleague_project" ("id") ON DELETE CASCADE
);
CREATE INDEX "idx_jl_project_legacy_template_project" ON "#__joomleague_project_legacy_template" ("project_id");
