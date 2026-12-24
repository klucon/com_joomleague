-- Project switches for the match event and substitution editors; existing data is kept.
ALTER TABLE "#__joomleague_project" ADD COLUMN "match_events_editor" SMALLINT NOT NULL DEFAULT 1, ADD COLUMN "substitutions_editor" SMALLINT NOT NULL DEFAULT 1;
