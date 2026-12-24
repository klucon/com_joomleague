CREATE TABLE IF NOT EXISTS `#__joomleague_project_legacy_template` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `source_row_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `source_project_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `source_template` VARCHAR(100) NOT NULL,
  `target_template` VARCHAR(100) NULL DEFAULT NULL,
  `source_params` LONGTEXT NOT NULL,
  `source_checksum` CHAR(64) NOT NULL,
  `created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_jl_project_legacy_template_project` (`project_id`),
  CONSTRAINT `fk_jl_project_legacy_template_project`
    FOREIGN KEY (`project_id`) REFERENCES `#__joomleague_project` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
