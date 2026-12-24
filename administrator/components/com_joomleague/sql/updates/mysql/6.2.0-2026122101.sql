-- Team notes shown next to the description (JL3 team notes, joomleague/migration-tool #111).
ALTER TABLE `#__joomleague_team` ADD COLUMN `notes` TEXT NULL AFTER `description`;
