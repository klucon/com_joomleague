-- Project switches for the match event and substitution editors; existing data is kept.
ALTER TABLE `#__joomleague_project` ADD COLUMN `match_events_editor` TINYINT NOT NULL DEFAULT 1 AFTER `auto_advance_seconds`, ADD COLUMN `substitutions_editor` TINYINT NOT NULL DEFAULT 1 AFTER `match_events_editor`;
