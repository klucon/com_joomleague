-- Meeting (assembly) time of a match, local wall-clock time on the match day.
ALTER TABLE `#__joomleague_project_match` ADD COLUMN `meeting_time` TIME NULL DEFAULT NULL AFTER `attendance`;
