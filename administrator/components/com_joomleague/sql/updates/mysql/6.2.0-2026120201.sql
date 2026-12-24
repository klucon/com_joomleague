CREATE TABLE IF NOT EXISTS `#__joomleague_match_score_observation` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid` CHAR(36) NOT NULL,
  `match_id` BIGINT UNSIGNED NOT NULL,
  `participant_id` BIGINT UNSIGNED NOT NULL,
  `period_number` INT UNSIGNED NOT NULL,
  `score_basis` VARCHAR(24) NOT NULL,
  `numeric_value` DECIMAL(30,9) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_jl_score_observation_uuid` (`uuid`),
  UNIQUE KEY `uq_jl_score_observation_scope` (`match_id`, `period_number`, `participant_id`),
  KEY `idx_jl_score_observation_participant` (`participant_id`, `match_id`),
  CONSTRAINT `fk_jl_score_observation_participant` FOREIGN KEY (`participant_id`, `match_id`) REFERENCES `#__joomleague_match_participant` (`id`, `match_id`) ON DELETE CASCADE,
  CONSTRAINT `chk_jl_score_observation_period` CHECK (`period_number` > 0),
  CONSTRAINT `chk_jl_score_observation_basis` CHECK (`score_basis` IN ('period_score', 'unspecified'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
