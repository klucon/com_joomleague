ALTER TABLE `#__joomleague_project_group`
  ADD COLUMN `results_membership_policy` VARCHAR(30) NULL DEFAULT NULL,
  ADD CONSTRAINT `chk_jl_group_results_membership` CHECK (`results_membership_policy` IS NULL OR `results_membership_policy` IN ('direct', 'include_children', 'include_descendants'));
