CREATE TABLE IF NOT EXISTS `#__joomleague_prediction_game` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid` CHAR(36) NOT NULL,
  `name` VARCHAR(255) NOT NULL,
  `alias` VARCHAR(255) NOT NULL DEFAULT '',
  `published` SMALLINT NOT NULL DEFAULT 0,
  `enabled` SMALLINT NOT NULL DEFAULT 0,
  `settings_json` LONGTEXT NOT NULL,
  `legacy_payload_json` LONGTEXT NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE (`uuid`),
  CHECK (`published` IN (0,1)),
  CHECK (`enabled` IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__joomleague_prediction_member` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid` CHAR(36) NOT NULL,
  `game_id` BIGINT UNSIGNED NOT NULL,
  `legacy_user_id` BIGINT UNSIGNED NOT NULL,
  `user_id` BIGINT UNSIGNED NULL,
  `approved` SMALLINT NOT NULL DEFAULT 0,
  `show_profile` SMALLINT NOT NULL DEFAULT 0,
  `alias_name` VARCHAR(255) NOT NULL DEFAULT '',
  `preferences_json` LONGTEXT NOT NULL,
  `legacy_payload_json` LONGTEXT NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE (`uuid`),
  FOREIGN KEY (`game_id`) REFERENCES `#__joomleague_prediction_game` (`id`) ON DELETE RESTRICT,
  CHECK (`approved` IN (0,1)),
  CHECK (`show_profile` IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__joomleague_prediction_project` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid` CHAR(36) NOT NULL,
  `game_id` BIGINT UNSIGNED NOT NULL,
  `project_id` BIGINT UNSIGNED NULL,
  `legacy_project_id` BIGINT UNSIGNED NOT NULL,
  `rules_json` LONGTEXT NOT NULL,
  `published` SMALLINT NOT NULL DEFAULT 0,
  `link_state` VARCHAR(20) NOT NULL,
  `legacy_payload_json` LONGTEXT NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE (`uuid`),
  FOREIGN KEY (`game_id`) REFERENCES `#__joomleague_prediction_game` (`id`) ON DELETE RESTRICT,
  FOREIGN KEY (`project_id`) REFERENCES `#__joomleague_project` (`id`) ON DELETE RESTRICT,
  CHECK (`published` IN (0,1)),
  CHECK (`link_state` IN ('resolved','needs_review'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__joomleague_prediction_result` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid` CHAR(36) NOT NULL,
  `game_id` BIGINT UNSIGNED NOT NULL,
  `member_id` BIGINT UNSIGNED NULL,
  `project_id` BIGINT UNSIGNED NULL,
  `match_id` BIGINT UNSIGNED NULL,
  `legacy_user_id` BIGINT UNSIGNED NOT NULL,
  `legacy_project_id` BIGINT UNSIGNED NOT NULL,
  `legacy_match_id` BIGINT UNSIGNED NOT NULL,
  `home_value` DECIMAL(30,9) NULL,
  `away_value` DECIMAL(30,9) NULL,
  `points_value` DECIMAL(30,9) NULL,
  `tip_json` LONGTEXT NOT NULL,
  `link_state` VARCHAR(20) NOT NULL,
  `legacy_payload_json` LONGTEXT NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE (`uuid`),
  FOREIGN KEY (`game_id`) REFERENCES `#__joomleague_prediction_game` (`id`) ON DELETE RESTRICT,
  FOREIGN KEY (`member_id`) REFERENCES `#__joomleague_prediction_member` (`id`) ON DELETE RESTRICT,
  FOREIGN KEY (`project_id`) REFERENCES `#__joomleague_project` (`id`) ON DELETE RESTRICT,
  FOREIGN KEY (`match_id`) REFERENCES `#__joomleague_project_match` (`id`) ON DELETE RESTRICT,
  CHECK (`link_state` IN ('resolved','needs_review'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__joomleague_prediction_template` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid` CHAR(36) NOT NULL,
  `game_id` BIGINT UNSIGNED NOT NULL,
  `title` VARCHAR(255) NOT NULL DEFAULT '',
  `template_code` VARCHAR(100) NOT NULL,
  `params_text` LONGTEXT NOT NULL,
  `published` SMALLINT NOT NULL DEFAULT 0,
  `legacy_payload_json` LONGTEXT NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE (`uuid`),
  FOREIGN KEY (`game_id`) REFERENCES `#__joomleague_prediction_game` (`id`) ON DELETE RESTRICT,
  CHECK (`published` IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__joomleague_prediction_admin` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid` CHAR(36) NOT NULL,
  `game_id` BIGINT UNSIGNED NOT NULL,
  `legacy_user_id` BIGINT UNSIGNED NOT NULL,
  `user_id` BIGINT UNSIGNED NULL,
  `enabled` SMALLINT NOT NULL DEFAULT 0,
  `legacy_payload_json` LONGTEXT NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE (`uuid`),
  FOREIGN KEY (`game_id`) REFERENCES `#__joomleague_prediction_game` (`id`) ON DELETE RESTRICT,
  CHECK (`enabled` IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
