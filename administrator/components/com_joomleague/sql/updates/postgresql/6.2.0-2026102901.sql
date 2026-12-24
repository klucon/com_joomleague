ALTER TABLE "#__joomleague_project_match" ADD COLUMN "included_in_standings" SMALLINT NOT NULL DEFAULT 1;
ALTER TABLE "#__joomleague_project_match" ADD CONSTRAINT "chk_jl_match_in_standings" CHECK ("included_in_standings" IN (0,1));
