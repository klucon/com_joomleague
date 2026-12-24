ALTER TABLE `#__joomleague_match_lineup_member` DROP INDEX `uq_jl_match_lineup_person`, ADD UNIQUE KEY `uq_jl_match_lineup_person` (`match_participant_id`, `person_id`, `member_person_type`);
