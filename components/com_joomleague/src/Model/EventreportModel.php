<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

class EventreportModel extends BaseDatabaseModel
{
	protected function populateState($ordering = null, $direction = null): void
	{
		$this->setState('event_id', Factory::getApplication()->getInput()->getInt('event_id', 0));
	}

	/** @return array<string,mixed> */
	public function getItem(): array
	{
		$matchId = (int) $this->getState('event_id');

		if ($matchId < 1) {
			return ['error' => 'COM_JOOMLEAGUE_EVENTREPORT_NOT_CONFIGURED'];
		}

		$db = Factory::getContainer()->get(DatabaseInterface::class);
		$item = $db->setQuery(
			$db->getQuery(true)
				->select([
					'match.id', 'match.match_number', 'match.contest_type', 'match.scheduled_start',
					'match.timezone', 'match.duration_minutes', 'match.attendance', 'match.meeting_time', 'match.status_code',
					'match.description', 'project.id AS project_id', 'project.name AS project_name', 'project.sport_type_id', 'project.timezone AS project_timezone',
					'profile_version.payload_json AS profile_payload_json',
					'stage.name AS stage_name', 'round.name AS round_name',
					'venue.id AS venue_id', 'venue.name AS venue_name',
					'sporttype.name AS sport_name', 'competition.name AS competition_name', 'season.name AS season_name',
					'result.result_type', 'result.status_code AS result_status', 'result.outcome_code',
					'result.finalized_at', 'result.notes AS result_notes',
				])
				->from($db->quoteName('#__joomleague_project_match', 'match'))
				->innerJoin($db->quoteName('#__joomleague_project', 'project') . ' ON project.id = match.project_id AND project.published = 1')
				->innerJoin($db->quoteName('#__joomleague_sport_profile_version', 'profile_version') . ' ON profile_version.id = project.profile_version_id')
				->innerJoin($db->quoteName('#__joomleague_competition', 'competition') . ' ON competition.id = project.competition_id AND competition.published = 1')
				->innerJoin($db->quoteName('#__joomleague_season', 'season') . ' ON season.id = project.season_id AND season.published = 1')
				->innerJoin($db->quoteName('#__joomleague_sport_type', 'sporttype') . ' ON sporttype.id = project.sport_type_id AND sporttype.published = 1')
				->innerJoin($db->quoteName('#__joomleague_project_stage', 'stage') . ' ON stage.id = match.stage_id AND stage.published = 1')
				->innerJoin($db->quoteName('#__joomleague_project_round', 'round') . ' ON round.id = match.round_id AND round.published = 1')
				->leftJoin($db->quoteName('#__joomleague_venue', 'venue') . ' ON venue.id = match.venue_id AND venue.published = 1 AND ' . \Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'venue'))
				->leftJoin($db->quoteName('#__joomleague_match_result', 'result') . ' ON result.match_id = match.id')
				->where('match.id = :eventId')
				->where('match.published = 1')
				->where(\Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'project'))
				->where(\Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'competition'))
				->where(\Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'season'))
				->bind(':eventId', $matchId, ParameterType::INTEGER)
		)->loadObject();

		if (!$item) {
			return ['error' => 'COM_JOOMLEAGUE_EVENTREPORT_UNAVAILABLE'];
		}
		$profile = json_decode((string) $item->profile_payload_json, true);
		$profilePositionOrder = [];
		foreach (is_array($profile) ? ($profile['positions'] ?? []) : [] as $positionIndex => $positionDefinition) {
			if (is_array($positionDefinition) && is_string($positionDefinition['code'] ?? null)) {
				$profilePositionOrder[$positionDefinition['code']] = (int) $positionIndex;
			}
		}

		$participants = $db->setQuery(
			$db->getQuery(true)
				->select([
					'participant.id', 'participant.slot_number', 'participant.role_code',
					'participant.participation_status', 'participant.result_status', 'participant.result_rank',
					'entry.id AS entry_id', 'entry.display_name', 'entry.team_id', 'entry.person_id',
					'entry.is_favorite', 'COALESCE(team.club_id, person.club_id) AS club_id',
					'team.name AS team_name', 'club.logo_big AS report_club_mark', 'person.first_name', 'person.last_name',
				])
				->from($db->quoteName('#__joomleague_match_participant', 'participant'))
				->innerJoin($db->quoteName('#__joomleague_project_entry', 'entry') . ' ON entry.id = participant.project_entry_id AND entry.published = 1')
				->leftJoin($db->quoteName('#__joomleague_team', 'team') . ' ON team.id = entry.team_id AND team.published = 1 AND ' . \Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'team'))
				->leftJoin($db->quoteName('#__joomleague_club', 'club') . ' ON club.id = team.club_id AND club.published = 1 AND ' . \Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'club'))
				->leftJoin($db->quoteName('#__joomleague_person', 'person') . ' ON person.id = entry.person_id AND person.published = 1 AND ' . \Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'person'))
				->where('participant.match_id = :eventId')
				->where('participant.published = 1')
				->where("((entry.entry_kind = 'team' AND team.id IS NOT NULL) OR (entry.entry_kind = 'person' AND person.id IS NOT NULL) OR entry.entry_kind = 'group')")
				->bind(':eventId', $matchId, ParameterType::INTEGER)
				->order('participant.slot_number ASC, participant.id ASC')
		)->loadObjectList();

		foreach ($participants as $participant) {
			$personName = trim((string) $participant->first_name . ' ' . (string) $participant->last_name);
			$participant->name = (string) ($participant->display_name ?: $participant->team_name ?: $personName ?: ('ID ' . $participant->entry_id));
		}

		$segments = [];
		$valuesBySegment = [];
		$observedScores = [];
		if (($item->result_status === 'final' || $item->result_status === null) && $item->status_code !== 'cancelled') {
			$visibleParticipantIds = array_map(static fn (object $participant): int => (int) $participant->id, $participants);
			if ($visibleParticipantIds !== []) {
				$query = $db->getQuery(true)
					->select(['period_number', 'participant_id', 'score_basis', 'numeric_value'])
					->from('#__joomleague_match_score_observation')
					->where('match_id = :observationMatch')->bind(':observationMatch', $matchId, ParameterType::INTEGER)
					->whereIn('participant_id', $visibleParticipantIds, ParameterType::INTEGER)
					->order('period_number ASC, participant_id ASC');
				foreach ($db->setQuery($query)->loadObjectList() as $observation) {
					$observedScores[(int) $observation->period_number][(int) $observation->participant_id] = $observation;
				}
			}
		}
		if ($item->result_status === 'final') {
			$segmentLabels = [];
			foreach (is_array($profile) ? ($profile['match']['score']['segment_types'] ?? []) : [] as $segmentType) {
				if (is_array($segmentType) && is_string($segmentType['code'] ?? null) && is_string($segmentType['name_key'] ?? null)) {
					$segmentLabels[$segmentType['code']] = $segmentType['name_key'];
				}
			}
			$segments = $db->setQuery(
			$db->getQuery(true)
				->select(['segment.id', 'segment.parent_id', 'segment.level_code', 'segment.sequence_number', 'segment.status_code', 'segment.metadata_json'])
				->from($db->quoteName('#__joomleague_match_score_segment', 'segment'))
				->where('segment.match_id = :eventId')
				->bind(':eventId', $matchId, ParameterType::INTEGER)
				->order('segment.parent_id ASC, segment.sequence_number ASC, segment.id ASC')
			)->loadObjectList();

			foreach ($segments as $segment) {
				$segment->metadata = json_decode((string) $segment->metadata_json, true) ?: [];
				$segment->name_key = $segment->level_code === 'result'
					? 'COM_JOOMLEAGUE_EVENTREPORT_RESULT'
					: ($segmentLabels[(string) $segment->level_code] ?? null);
			}
			if (isset($profile['match']['encounter'])) {
				$byParent = [];
				foreach ($segments as $segment) $byParent[(int) ($segment->parent_id ?? 0)][] = $segment;
				$ordered = []; $visited = [];
				$walk = function (int $parent) use (&$walk, &$ordered, &$visited, $byParent): void {
					foreach ($byParent[$parent] ?? [] as $segment) {
						$id = (int) $segment->id;
						if (isset($visited[$id])) throw new \UnexpectedValueException('Cyclic encounter result.');
						$visited[$id] = true; $ordered[] = $segment; $walk($id);
					}
				};
				$walk(0); $segments = $ordered;
			}

			$values = $db->setQuery(
			$db->getQuery(true)
				->select(['value.segment_id', 'value.participant_id', 'value.numeric_value', 'value.text_value', 'value.status_code', 'value.result_rank', 'value.metadata_json'])
				->from($db->quoteName('#__joomleague_match_score_value', 'value'))
				->where('value.match_id = :eventId')
				->bind(':eventId', $matchId, ParameterType::INTEGER)
			)->loadObjectList();

			foreach ($values as $value) {
				$value->metadata = json_decode((string) $value->metadata_json, true) ?: [];
				$valuesBySegment[(int) $value->segment_id][(int) $value->participant_id] = $value;
			}
		}

		$encounterMembers = [];
		if (isset($profile['match']['encounter']) && $item->result_status === 'final') {
			$q = $db->getQuery(true)->select(['duel.sequence_number', 'nomination.match_participant_id', 'person.id AS person_id', 'person.first_name', 'person.last_name'])
				->from($db->quoteName('#__joomleague_match_duel', 'duel'))
				->innerJoin($db->quoteName('#__joomleague_match_duel_member', 'nomination') . ' ON nomination.duel_id = duel.id')
				->innerJoin($db->quoteName('#__joomleague_match_lineup_member', 'member') . ' ON member.id = nomination.lineup_member_id AND member.published = 1')
				->leftJoin($db->quoteName('#__joomleague_person', 'person') . ' ON person.id = member.person_id AND person.published = 1 AND ' . \Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'person'))
				->where('duel.match_id = :match')->order('duel.sequence_number, nomination.match_participant_id, nomination.ordering')->bind(':match', $matchId, ParameterType::INTEGER);
			foreach ($db->setQuery($q)->loadObjectList() as $member) $encounterMembers[(int) $member->sequence_number][(int) $member->match_participant_id][] = $member;
		}
		$events = $db->setQuery(
			$db->getQuery(true)
				->select(['event.event_code', 'event.match_participant_id', 'event.phase_code', 'event.phase_sequence', 'event.event_name_key', 'event.primary_name_snapshot', 'event.secondary_name_snapshot', 'event.clock_value', 'event.clock_unit', 'event.numeric_value', 'event.text_value', 'event.notes'])
				->select(['event_primary.id AS primary_public_person_id', 'event_secondary.id AS secondary_public_person_id',
					'event_primary.first_name AS primary_first_name', 'event_primary.last_name AS primary_last_name', 'event_primary.nickname AS primary_nickname',
					'event_secondary.first_name AS secondary_first_name', 'event_secondary.last_name AS secondary_last_name', 'event_secondary.nickname AS secondary_nickname'])
				->from($db->quoteName('#__joomleague_match_event', 'event'))
				->leftJoin($db->quoteName('#__joomleague_person', 'event_primary') . ' ON event_primary.id = event.primary_person_id AND event_primary.published = 1 AND ' . \Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'event_primary'))
				->leftJoin($db->quoteName('#__joomleague_person', 'event_secondary') . ' ON event_secondary.id = event.secondary_person_id AND event_secondary.published = 1 AND ' . \Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'event_secondary'))
				->where('event.match_id = :eventId')->where('event.published = 1')
				->bind(':eventId', $matchId, ParameterType::INTEGER)
				->order([
					'COALESCE(event.phase_sequence, 0) ASC',
					'CASE WHEN event.clock_value IS NULL THEN 1 ELSE 0 END ASC',
					'event.clock_value ASC',
					'event.sequence_number ASC, event.id ASC',
				])
		)->loadObjectList();

		$roleLabels = \Joomleague\Component\Joomleague\Site\Service\MatchOfficials::roleLabels((string) $item->profile_payload_json);
		$officials = (new \Joomleague\Component\Joomleague\Site\Service\MatchOfficials($db))->forMatches([$matchId], $roleLabels)[$matchId] ?? [];
		$roleChanges = $db->setQuery($db->getQuery(true)->select(['role_code', 'incoming_match_actor_role_id', 'sequence_number', 'reason_code'])->from($db->quoteName('#__joomleague_match_actor_role_change'))->where('match_id = :eventId')->bind(':eventId', $matchId, ParameterType::INTEGER)->order('sequence_number ASC, id ASC'))->loadObjectList();

		$lineup = $db->setQuery(
			$db->getQuery(true)
				->select([
					'member.id', 'member.match_participant_id', 'member.member_person_type', 'member.role_code', 'member.shirt_number',
					'member.lineup_status', 'member.is_captain', 'member.ordering', 'person.id AS person_id', 'person.first_name', 'person.last_name', 'person.nickname',
					'person.picture AS report_picture',
					'position.name AS role_name', 'position.name_key AS role_name_key', 'position.lineup_group', 'position.ordering AS position_ordering',
				])
				->from($db->quoteName('#__joomleague_match_lineup_member', 'member'))
				->innerJoin($db->quoteName('#__joomleague_person', 'person') . ' ON person.id = member.person_id AND person.published = 1 AND ' . \Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'person'))
				->leftJoin($db->quoteName('#__joomleague_sport_position', 'position') . ' ON position.sport_type_id = ' . (int) $item->sport_type_id . ' AND position.code = member.role_code AND position.published = 1')
				->where('member.match_id = :eventId')->where('member.published = 1')
				->bind(':eventId', $matchId, ParameterType::INTEGER)
				->order([
					'member.match_participant_id ASC',
					"CASE member.member_person_type WHEN 'player' THEN 0 WHEN 'participant' THEN 1 WHEN 'staff' THEN 2 ELSE 3 END ASC",
					"CASE member.lineup_status WHEN 'starter' THEN 0 WHEN 'started' THEN 0 WHEN 'substitute' THEN 1 WHEN 'available' THEN 2 ELSE 3 END ASC",
					'COALESCE(position.ordering, 2147483647) ASC',
					'member.ordering ASC', 'person.last_name ASC', 'person.first_name ASC', 'member.id ASC',
				])
		)->loadObjectList();
		$typeOrder = ['player' => 0, 'participant' => 1, 'staff' => 2];
		$statusOrder = ['starter' => 0, 'started' => 0, 'substitute' => 1, 'available' => 2];
		usort($lineup, static function (object $left, object $right) use ($profilePositionOrder, $typeOrder, $statusOrder): int {
			$leftPosition = $profilePositionOrder[(string) $left->role_code] ?? ($left->position_ordering !== null ? (int) $left->position_ordering : PHP_INT_MAX);
			$rightPosition = $profilePositionOrder[(string) $right->role_code] ?? ($right->position_ordering !== null ? (int) $right->position_ordering : PHP_INT_MAX);
			$comparison = [
				[(int) $left->match_participant_id, (int) $right->match_participant_id],
				[$typeOrder[(string) $left->member_person_type] ?? 3, $typeOrder[(string) $right->member_person_type] ?? 3],
				[$statusOrder[(string) $left->lineup_status] ?? 3, $statusOrder[(string) $right->lineup_status] ?? 3],
				[$leftPosition, $rightPosition],
				[(int) $left->ordering, (int) $right->ordering],
				[strnatcasecmp((string) $left->last_name, (string) $right->last_name), 0],
				[strnatcasecmp((string) $left->first_name, (string) $right->first_name), 0],
				[(int) $left->id, (int) $right->id],
			];
			foreach ($comparison as [$leftValue, $rightValue]) {
				$result = $leftValue <=> $rightValue;
				if ($result !== 0) return $result;
			}
			return 0;
		});

		foreach ($lineup as $member) {
			$member->name = trim((string) $member->first_name . ' ' . (string) $member->last_name);
		}

		$substitutions = $db->setQuery(
			$db->getQuery(true)
				->select([
					'lineup_change.match_participant_id', 'lineup_change.change_type', 'lineup_change.sequence_number', 'lineup_change.phase_code',
					'outgoing_person.id AS outgoing_public_id', 'incoming_person.id AS incoming_public_id',
					'lineup_change.phase_sequence', 'lineup_change.clock_value', 'lineup_change.clock_unit', 'lineup_change.notes',
					'outgoing_person.first_name AS outgoing_first_name', 'outgoing_person.last_name AS outgoing_last_name',
					'incoming_person.first_name AS incoming_first_name', 'incoming_person.last_name AS incoming_last_name',
					'outgoing_person.nickname AS outgoing_nickname', 'incoming_person.nickname AS incoming_nickname',
				])
				->from($db->quoteName('#__joomleague_match_lineup_change', 'lineup_change'))
				->innerJoin($db->quoteName('#__joomleague_match_lineup_member', 'outgoing') . ' ON outgoing.id = lineup_change.outgoing_lineup_member_id AND outgoing.published = 1')
				->innerJoin($db->quoteName('#__joomleague_person', 'outgoing_person') . ' ON outgoing_person.id = outgoing.person_id AND outgoing_person.published = 1 AND ' . \Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'outgoing_person'))
				->leftJoin($db->quoteName('#__joomleague_match_lineup_member', 'incoming') . ' ON incoming.id = lineup_change.incoming_lineup_member_id AND incoming.published = 1')
				->leftJoin($db->quoteName('#__joomleague_person', 'incoming_person') . ' ON incoming_person.id = incoming.person_id AND incoming_person.published = 1 AND ' . \Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'incoming_person'))
				->where('lineup_change.match_id = :eventId')
				->where("(lineup_change.change_type = 'departure' OR incoming_person.id IS NOT NULL)")
				->bind(':eventId', $matchId, ParameterType::INTEGER)
				->order('lineup_change.match_participant_id ASC, lineup_change.sequence_number ASC, lineup_change.id ASC')
		)->loadObjectList();

		foreach ($substitutions as $substitution) {
			$substitution->outgoing_name = trim((string) $substitution->outgoing_first_name . ' ' . (string) $substitution->outgoing_last_name);
			$substitution->incoming_name = trim((string) $substitution->incoming_first_name . ' ' . (string) $substitution->incoming_last_name);
		}

		$statistics = $db->setQuery(
			$db->getQuery(true)
				->select([
					'statistic.statistic_code', 'statistic.statistic_name_key', 'statistic.abbreviation_key',
					'statistic.scope_code', 'statistic.target_kind', 'statistic.match_participant_id',
					'statistic.lineup_member_id', 'statistic.person_id', 'statistic.segment_key',
					'statistic.target_name_snapshot', 'statistic.numeric_value', 'statistic.text_value', 'statistic.notes',
				])
				->from($db->quoteName('#__joomleague_match_statistic_value', 'statistic'))
				->where('statistic.match_id = :eventId')->where('statistic.published = 1')
				->bind(':eventId', $matchId, ParameterType::INTEGER)
				->order('statistic.ordering ASC, statistic.id ASC')
		)->loadObjectList();

		$navigationProjectId = (int) $item->project_id;
		$programmeIds = array_map('intval', $db->setQuery(
			$db->getQuery(true)
				->select('programme.id')
				->from($db->quoteName('#__joomleague_project_match', 'programme'))
				->innerJoin($db->quoteName('#__joomleague_project_stage', 'programme_stage') . ' ON programme_stage.id = programme.stage_id AND programme_stage.published = 1')
				->innerJoin($db->quoteName('#__joomleague_project_round', 'programme_round') . ' ON programme_round.id = programme.round_id AND programme_round.published = 1')
				->where('programme.project_id = :projectId')
				->where('programme.published = 1')
				->bind(':projectId', $navigationProjectId, ParameterType::INTEGER)
				->order('programme.scheduled_start ASC, programme.id ASC')
		)->loadColumn());
		$currentIndex = array_search($matchId, $programmeIds, true);
		$navigation = [
			'previous_id' => is_int($currentIndex) && $currentIndex > 0 ? $programmeIds[$currentIndex - 1] : null,
			'next_id' => is_int($currentIndex) && isset($programmeIds[$currentIndex + 1]) ? $programmeIds[$currentIndex + 1] : null,
		];

		$isTeamEncounter = isset($profile['match']['encounter']);
		$caromSummary = ($profile['code'] ?? '') === 'carom'
			? (new \Joomleague\Component\Joomleague\Administrator\Service\CaromEncounterSummary())->summarize($segments, $valuesBySegment, array_map(static fn ($participant): int => (int) $participant->id, $participants))
			: [];
		$caromPlayers = ($profile['code'] ?? '') === 'carom'
			? (new \Joomleague\Component\Joomleague\Administrator\Service\CaromEncounterSummary())->players($segments, $valuesBySegment, $encounterMembers)
			: [];
		return compact('item', 'participants', 'segments', 'valuesBySegment', 'observedScores', 'events', 'officials', 'roleChanges', 'lineup', 'substitutions', 'statistics', 'navigation', 'encounterMembers', 'isTeamEncounter', 'caromSummary', 'caromPlayers');
	}
}
