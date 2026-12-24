ALTER TABLE "#__joomleague_project" ADD COLUMN "template_master_project_id" BIGINT NULL;
CREATE INDEX "idx_jl_project_template_master" ON "#__joomleague_project" ("template_master_project_id");
ALTER TABLE "#__joomleague_project" ADD CONSTRAINT "fk_jl_project_template_master" FOREIGN KEY ("template_master_project_id") REFERENCES "#__joomleague_project" ("id") ON DELETE RESTRICT;
