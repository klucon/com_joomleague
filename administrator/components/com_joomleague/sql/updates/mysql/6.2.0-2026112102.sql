CREATE TABLE IF NOT EXISTS `#__joomleague_entry_member_status` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid` CHAR(36) NOT NULL,
  `member_id` BIGINT UNSIGNED NOT NULL,
  `status_code` VARCHAR(30) NOT NULL,
  `is_active` TINYINT NOT NULL DEFAULT 0,
  `start_round_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `end_round_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `detail` TEXT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_jl_member_status_uuid` (`uuid`),
  UNIQUE KEY `uq_jl_member_status_kind` (`member_id`, `status_code`),
  CONSTRAINT `fk_jl_member_status_member` FOREIGN KEY (`member_id`) REFERENCES `#__joomleague_project_entry_member` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_jl_member_status_start` FOREIGN KEY (`start_round_id`) REFERENCES `#__joomleague_project_round` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_jl_member_status_end` FOREIGN KEY (`end_round_id`) REFERENCES `#__joomleague_project_round` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `chk_jl_member_status_kind` CHECK (`status_code` IN ('injury','suspension','absence')),
  CONSTRAINT `chk_jl_member_status_active` CHECK (`is_active` IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
