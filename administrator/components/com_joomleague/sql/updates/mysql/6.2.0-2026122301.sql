-- Season pictures of roster members and project officials (JL3 team_player, team_staff and project_referee pictures, joomleague/migration-tool).
ALTER TABLE `#__joomleague_project_entry_member` ADD COLUMN `picture` VARCHAR(255) NULL DEFAULT NULL AFTER `shirt_number`;
ALTER TABLE `#__joomleague_project_actor_role` ADD COLUMN `picture` VARCHAR(255) NULL DEFAULT NULL AFTER `lifecycle_state`;
