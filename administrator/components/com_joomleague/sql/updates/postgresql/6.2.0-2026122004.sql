-- Calculated statistics: formula (JL3 formula types), display precision and public views (#181).
ALTER TABLE "#__joomleague_statistic" ADD COLUMN "formula_json" TEXT NULL;
ALTER TABLE "#__joomleague_statistic" ADD COLUMN "display_precision" SMALLINT NULL;
ALTER TABLE "#__joomleague_statistic" ADD COLUMN "public_views" VARCHAR(100) NULL;
