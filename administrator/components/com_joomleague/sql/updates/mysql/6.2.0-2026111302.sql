ALTER TABLE `#__joomleague_project_group`
  ADD COLUMN `short_name` VARCHAR(100) NOT NULL DEFAULT '',
  ADD COLUMN `membership_policy` VARCHAR(30) NOT NULL DEFAULT 'include_descendants',
  ADD COLUMN `results_policy` VARCHAR(30) NULL DEFAULT NULL,
  ADD CONSTRAINT `chk_jl_group_membership_policy` CHECK (`membership_policy` IN ('direct', 'include_descendants')),
  ADD CONSTRAINT `chk_jl_group_results_policy` CHECK (`results_policy` IS NULL OR `results_policy` IN ('within_group', 'phase_results'));
