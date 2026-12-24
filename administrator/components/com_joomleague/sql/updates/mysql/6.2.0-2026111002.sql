ALTER TABLE `#__joomleague_project_entry` ADD COLUMN `is_favorite` TINYINT NOT NULL DEFAULT -1 CHECK (`is_favorite` IN (-1,0,1));
