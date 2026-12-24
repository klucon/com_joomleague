CREATE TABLE IF NOT EXISTS `#__joomleague_project_favorite_team` (
  `project_id` BIGINT UNSIGNED NOT NULL,
  `team_id` BIGINT UNSIGNED NOT NULL,
  `ordering` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`project_id`, `team_id`),
  UNIQUE KEY `uq_jl_project_favorite_team_order` (`project_id`, `ordering`),
  KEY `idx_jl_project_favorite_team_team` (`team_id`),
  CONSTRAINT `fk_jl_project_favorite_team_project` FOREIGN KEY (`project_id`) REFERENCES `#__joomleague_project` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_jl_project_favorite_team_team` FOREIGN KEY (`team_id`) REFERENCES `#__joomleague_team` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_jl_project_favorite_team_order` CHECK (`ordering` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
