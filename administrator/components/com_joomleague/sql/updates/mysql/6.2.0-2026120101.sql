ALTER TABLE `#__joomleague_match_event`
  ADD COLUMN `primary_entry_member_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  ADD CONSTRAINT `fk_jl_match_event_primary_entry_member` FOREIGN KEY (`primary_entry_member_id`) REFERENCES `#__joomleague_project_entry_member` (`id`) ON DELETE SET NULL;
