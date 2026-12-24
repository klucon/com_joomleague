CREATE TABLE IF NOT EXISTS `#__joomleague_project_group` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid` CHAR(36) NOT NULL,
  `project_id` BIGINT UNSIGNED NOT NULL,
  `stage_id` BIGINT UNSIGNED NOT NULL,
  `parent_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `name` VARCHAR(255) NOT NULL,
  `alias` VARCHAR(255) NOT NULL DEFAULT '',
  `code` VARCHAR(100) NULL DEFAULT NULL,
  `picture` VARCHAR(1024) NOT NULL DEFAULT '',
  `description` TEXT NULL,
  `match_policy` VARCHAR(30) NOT NULL DEFAULT 'within_group',
  `published` TINYINT NOT NULL DEFAULT 1,
  `ordering` INT NOT NULL DEFAULT 0,
  `created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `modified` DATETIME NULL DEFAULT NULL,
  `modified_by` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_jl_project_group_uuid` (`uuid`),
  UNIQUE KEY `uq_jl_project_group_scope` (`id`, `project_id`, `stage_id`),
  UNIQUE KEY `uq_jl_project_group_code` (`project_id`, `stage_id`, `code`),
  KEY `idx_jl_project_group_stage` (`stage_id`, `project_id`),
  KEY `idx_jl_project_group_parent` (`parent_id`, `project_id`, `stage_id`),
  KEY `idx_jl_project_group_state` (`project_id`, `stage_id`, `published`, `ordering`),
  CONSTRAINT `fk_jl_project_group_stage` FOREIGN KEY (`stage_id`, `project_id`) REFERENCES `#__joomleague_project_stage` (`id`, `project_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_jl_project_group_parent` FOREIGN KEY (`parent_id`, `project_id`, `stage_id`) REFERENCES `#__joomleague_project_group` (`id`, `project_id`, `stage_id`) ON DELETE RESTRICT,
  CONSTRAINT `chk_jl_project_group_policy` CHECK (`match_policy` IN ('within_group', 'phase_results'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

-- Membership is M:N. Effective phase eligibility is validated by the application;
-- stage_entry links may be replaced without deleting group membership.
CREATE TABLE IF NOT EXISTS `#__joomleague_group_entry` (
  `group_id` BIGINT UNSIGNED NOT NULL,
  `project_id` BIGINT UNSIGNED NOT NULL,
  `stage_id` BIGINT UNSIGNED NOT NULL,
  `entry_id` BIGINT UNSIGNED NOT NULL,
  `ordering` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`group_id`, `entry_id`),
  KEY `idx_jl_group_entry_scope` (`group_id`, `project_id`, `stage_id`),
  KEY `idx_jl_group_entry_entry` (`entry_id`, `project_id`),
  CONSTRAINT `fk_jl_group_entry_group` FOREIGN KEY (`group_id`, `project_id`, `stage_id`) REFERENCES `#__joomleague_project_group` (`id`, `project_id`, `stage_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_jl_group_entry_entry` FOREIGN KEY (`entry_id`, `project_id`) REFERENCES `#__joomleague_project_entry` (`id`, `project_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

-- Zero preserves the ungrouped context of every existing row. No group FK:
-- historical standings must survive removal of a group.
ALTER TABLE `#__joomleague_standing_snapshot` ADD COLUMN `group_key` BIGINT NOT NULL DEFAULT 0;
ALTER TABLE `#__joomleague_standing_snapshot` ADD CONSTRAINT `chk_jl_standing_snapshot_group` CHECK (`group_key` >= 0);
ALTER TABLE `#__joomleague_standing_current` ADD COLUMN `group_key` BIGINT NOT NULL DEFAULT 0;
ALTER TABLE `#__joomleague_standing_current` ADD CONSTRAINT `chk_jl_standing_current_group` CHECK (`group_key` >= 0);
ALTER TABLE `#__joomleague_standing_current` DROP PRIMARY KEY, ADD PRIMARY KEY (`project_id`, `stage_key`, `group_key`, `scope_code`);
ALTER TABLE `#__joomleague_standing_freshness` ADD COLUMN `group_key` BIGINT NOT NULL DEFAULT 0;
ALTER TABLE `#__joomleague_standing_freshness` ADD CONSTRAINT `chk_jl_standing_freshness_group` CHECK (`group_key` >= 0);
ALTER TABLE `#__joomleague_standing_freshness` DROP PRIMARY KEY, ADD PRIMARY KEY (`project_id`, `stage_key`, `group_key`, `scope_code`);
