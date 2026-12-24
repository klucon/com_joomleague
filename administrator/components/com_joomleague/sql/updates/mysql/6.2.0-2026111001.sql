ALTER TABLE `#__joomleague_project`
 ADD COLUMN `template_master_project_id` BIGINT UNSIGNED NULL DEFAULT NULL,
 ADD KEY `idx_jl_project_template_master` (`template_master_project_id`),
 ADD CONSTRAINT `fk_jl_project_template_master` FOREIGN KEY (`template_master_project_id`) REFERENCES `#__joomleague_project` (`id`) ON DELETE RESTRICT;
