-- Calculated statistics: formula (JL3 formula types), display precision and public views (#181).
ALTER TABLE `#__joomleague_statistic` ADD COLUMN `formula_json` LONGTEXT NULL AFTER `metadata_json`;
ALTER TABLE `#__joomleague_statistic` ADD COLUMN `display_precision` SMALLINT NULL DEFAULT NULL AFTER `formula_json`;
ALTER TABLE `#__joomleague_statistic` ADD COLUMN `public_views` VARCHAR(100) NULL DEFAULT NULL AFTER `display_precision`;
