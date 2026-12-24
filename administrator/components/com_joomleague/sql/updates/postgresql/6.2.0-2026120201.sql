CREATE TABLE IF NOT EXISTS "#__joomleague_match_score_observation" (
  "id" BIGSERIAL PRIMARY KEY,
  "uuid" CHAR(36) NOT NULL,
  "match_id" BIGINT NOT NULL,
  "participant_id" BIGINT NOT NULL,
  "period_number" INTEGER NOT NULL,
  "score_basis" VARCHAR(24) NOT NULL,
  "numeric_value" NUMERIC(30,9) NOT NULL,
  CONSTRAINT "uq_jl_score_observation_uuid" UNIQUE ("uuid"),
  CONSTRAINT "uq_jl_score_observation_scope" UNIQUE ("match_id", "period_number", "participant_id"),
  CONSTRAINT "fk_jl_score_observation_participant" FOREIGN KEY ("participant_id", "match_id") REFERENCES "#__joomleague_match_participant" ("id", "match_id") ON DELETE CASCADE,
  CONSTRAINT "chk_jl_score_observation_period" CHECK ("period_number" > 0),
  CONSTRAINT "chk_jl_score_observation_basis" CHECK ("score_basis" IN ('period_score', 'unspecified'))
);
CREATE INDEX "idx_jl_score_observation_participant" ON "#__joomleague_match_score_observation" ("participant_id", "match_id");
