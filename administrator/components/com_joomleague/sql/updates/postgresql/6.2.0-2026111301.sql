CREATE TABLE IF NOT EXISTS "#__joomleague_project_group" (
  "id" BIGSERIAL PRIMARY KEY,
  "uuid" CHAR(36) NOT NULL,
  "project_id" BIGINT NOT NULL,
  "stage_id" BIGINT NOT NULL,
  "parent_id" BIGINT NULL DEFAULT NULL,
  "name" VARCHAR(255) NOT NULL,
  "alias" VARCHAR(255) NOT NULL DEFAULT '',
  "code" VARCHAR(100) NULL DEFAULT NULL,
  "picture" VARCHAR(1024) NOT NULL DEFAULT '',
  "description" TEXT NULL,
  "match_policy" VARCHAR(30) NOT NULL DEFAULT 'within_group',
  "published" SMALLINT NOT NULL DEFAULT 1,
  "ordering" INTEGER NOT NULL DEFAULT 0,
  "created" TIMESTAMP WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
  "created_by" BIGINT NOT NULL DEFAULT 0,
  "modified" TIMESTAMP WITHOUT TIME ZONE NULL DEFAULT NULL,
  "modified_by" BIGINT NOT NULL DEFAULT 0,
  CONSTRAINT "uq_jl_project_group_uuid" UNIQUE ("uuid"),
  CONSTRAINT "uq_jl_project_group_scope" UNIQUE ("id", "project_id", "stage_id"),
  CONSTRAINT "uq_jl_project_group_code" UNIQUE ("project_id", "stage_id", "code"),
  CONSTRAINT "fk_jl_project_group_stage" FOREIGN KEY ("stage_id", "project_id") REFERENCES "#__joomleague_project_stage" ("id", "project_id") ON DELETE CASCADE,
  CONSTRAINT "fk_jl_project_group_parent" FOREIGN KEY ("parent_id", "project_id", "stage_id") REFERENCES "#__joomleague_project_group" ("id", "project_id", "stage_id") ON DELETE RESTRICT,
  CONSTRAINT "chk_jl_project_group_policy" CHECK ("match_policy" IN ('within_group', 'phase_results'))
);
CREATE INDEX "idx_jl_project_group_stage" ON "#__joomleague_project_group" ("stage_id", "project_id");
CREATE INDEX "idx_jl_project_group_parent" ON "#__joomleague_project_group" ("parent_id", "project_id", "stage_id");
CREATE INDEX "idx_jl_project_group_state" ON "#__joomleague_project_group" ("project_id", "stage_id", "published", "ordering");

-- Membership is M:N. Effective phase eligibility is validated by the application;
-- stage_entry links may be replaced without deleting group membership.
CREATE TABLE IF NOT EXISTS "#__joomleague_group_entry" (
  "group_id" BIGINT NOT NULL,
  "project_id" BIGINT NOT NULL,
  "stage_id" BIGINT NOT NULL,
  "entry_id" BIGINT NOT NULL,
  "ordering" INTEGER NOT NULL DEFAULT 0,
  CONSTRAINT "pk_jl_group_entry" PRIMARY KEY ("group_id", "entry_id"),
  CONSTRAINT "fk_jl_group_entry_group" FOREIGN KEY ("group_id", "project_id", "stage_id") REFERENCES "#__joomleague_project_group" ("id", "project_id", "stage_id") ON DELETE CASCADE,
  CONSTRAINT "fk_jl_group_entry_entry" FOREIGN KEY ("entry_id", "project_id") REFERENCES "#__joomleague_project_entry" ("id", "project_id") ON DELETE CASCADE
);
CREATE INDEX "idx_jl_group_entry_scope" ON "#__joomleague_group_entry" ("group_id", "project_id", "stage_id");
CREATE INDEX "idx_jl_group_entry_entry" ON "#__joomleague_group_entry" ("entry_id", "project_id");

-- Zero preserves the ungrouped context of every existing row. No group FK:
-- historical standings must survive removal of a group.
ALTER TABLE "#__joomleague_standing_snapshot" ADD COLUMN "group_key" BIGINT NOT NULL DEFAULT 0;
ALTER TABLE "#__joomleague_standing_snapshot" ADD CONSTRAINT "chk_jl_standing_snapshot_group" CHECK ("group_key" >= 0);
ALTER TABLE "#__joomleague_standing_current" ADD COLUMN "group_key" BIGINT NOT NULL DEFAULT 0;
ALTER TABLE "#__joomleague_standing_current" ADD CONSTRAINT "chk_jl_standing_current_group" CHECK ("group_key" >= 0);
ALTER TABLE "#__joomleague_standing_current" DROP CONSTRAINT "#__joomleague_standing_current_pkey", ADD PRIMARY KEY ("project_id", "stage_key", "group_key", "scope_code");
ALTER TABLE "#__joomleague_standing_freshness" ADD COLUMN "group_key" BIGINT NOT NULL DEFAULT 0;
ALTER TABLE "#__joomleague_standing_freshness" ADD CONSTRAINT "chk_jl_standing_freshness_group" CHECK ("group_key" >= 0);
ALTER TABLE "#__joomleague_standing_freshness" DROP CONSTRAINT "#__joomleague_standing_freshness_pkey", ADD PRIMARY KEY ("project_id", "stage_key", "group_key", "scope_code");
