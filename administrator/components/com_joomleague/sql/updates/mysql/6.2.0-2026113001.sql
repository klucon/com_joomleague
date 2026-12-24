ALTER TABLE `#__joomleague_match_lineup_change` MODIFY `incoming_lineup_member_id` BIGINT UNSIGNED NULL DEFAULT NULL;
ALTER TABLE `#__joomleague_match_lineup_change` ADD CONSTRAINT `chk_jl_lineup_change_departure` CHECK ((`change_type` = 'departure' AND `incoming_lineup_member_id` IS NULL) OR (`change_type` <> 'departure' AND `incoming_lineup_member_id` IS NOT NULL));
