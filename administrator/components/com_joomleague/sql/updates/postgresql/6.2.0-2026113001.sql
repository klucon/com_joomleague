ALTER TABLE "#__joomleague_match_lineup_change" ALTER COLUMN "incoming_lineup_member_id" DROP NOT NULL;
ALTER TABLE "#__joomleague_match_lineup_change" ADD CONSTRAINT "chk_jl_lineup_change_departure" CHECK (("change_type" = 'departure' AND "incoming_lineup_member_id" IS NULL) OR ("change_type" <> 'departure' AND "incoming_lineup_member_id" IS NOT NULL));
