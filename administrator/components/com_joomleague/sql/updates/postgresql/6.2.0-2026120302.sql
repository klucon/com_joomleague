CREATE TABLE IF NOT EXISTS "#__joomleague_project_favorite_team" (
  "project_id" BIGINT NOT NULL,
  "team_id" BIGINT NOT NULL,
  "ordering" INTEGER NOT NULL,
  PRIMARY KEY ("project_id", "team_id"),
  CONSTRAINT "uq_jl_project_favorite_team_order" UNIQUE ("project_id", "ordering"),
  CONSTRAINT "fk_jl_project_favorite_team_project" FOREIGN KEY ("project_id") REFERENCES "#__joomleague_project" ("id") ON DELETE CASCADE,
  CONSTRAINT "fk_jl_project_favorite_team_team" FOREIGN KEY ("team_id") REFERENCES "#__joomleague_team" ("id") ON DELETE CASCADE,
  CONSTRAINT "chk_jl_project_favorite_team_order" CHECK ("ordering" > 0)
);
CREATE INDEX "idx_jl_project_favorite_team_team" ON "#__joomleague_project_favorite_team" ("team_id");
