<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Domain\Service;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/** Read-only sport-neutral programme projection shared by site views and modules. */
final class ProgrammeReader
{
	public function __construct(private readonly DatabaseInterface $database) {}

	/**
	 * @param list<int>|null $entryIds Null means all project entries.
	 * @param list<int> $viewLevels Joomla access levels authorised for the current visitor.
	 * @param array{\DateTimeImmutable,\DateTimeImmutable}|null $window Inclusive start and exclusive end.
	 * @return list<array<string,mixed>>
	 */
	public function forProject(int $projectId, ?array $entryIds, array $viewLevels, ?int $venueId = null, ?int $stageId = null, ?int $roundId = null, bool $finalsOnly = false, ?array $window = null): array
	{
		if ($projectId < 1) {
			throw new \InvalidArgumentException('Programme project is invalid.');
		}

		$viewLevels = array_values(array_unique(array_filter(array_map('intval', $viewLevels), static fn (int $id): bool => $id > 0)));
		$viewLevels = $viewLevels === [] ? [1] : $viewLevels;
		if ($entryIds !== null) {
			$entryIds = array_values(array_unique(array_filter(array_map('intval', $entryIds), static fn (int $id): bool => $id > 0)));
			if ($entryIds === []) {
				return [];
			}
		}

		$db = $this->database;
		$query = $db->getQuery(true)
			->select([
				'match.id', 'match.uuid', 'match.project_id', 'match.scheduled_start', 'match.timezone', 'match.duration_minutes', 'match.status_code',
				'match.match_number', 'match.attendance', 'match.meeting_time', 'project.timezone AS project_timezone',
				'match.created AS match_created', 'match.modified AS match_modified',
				'match.included_in_standings',
				'match.contest_type', 'project.season_id', 'project.sport_type_id', 'project.name AS project_name', 'competition.name AS competition_name', 'season.name AS season_name', 'sport_type.name AS sport_name',
				'round.id AS round_id', 'round.stage_id', 'stage.name AS stage_name', 'round.name AS round_name', 'venue.id AS venue_id', 'venue.name AS venue_name', 'venue.owner_club_id AS venue_owner_club_id',
				'result.status_code AS result_status', 'result.created AS result_created', 'result.modified AS result_modified', 'result.finalized_at',
			])
			->from($db->quoteName('#__joomleague_project_match', 'match'))
			->innerJoin($db->quoteName('#__joomleague_project', 'project') . ' ON project.id = match.project_id AND project.published = 1 AND project.access IN (' . implode(',', $viewLevels) . ')')
			->innerJoin($db->quoteName('#__joomleague_competition', 'competition') . ' ON competition.id = project.competition_id AND competition.published = 1 AND competition.access IN (' . implode(',', $viewLevels) . ')')
			->innerJoin($db->quoteName('#__joomleague_season', 'season') . ' ON season.id = project.season_id AND season.published = 1 AND season.access IN (' . implode(',', $viewLevels) . ')')
			->innerJoin($db->quoteName('#__joomleague_sport_type', 'sport_type') . ' ON sport_type.id = project.sport_type_id AND sport_type.published = 1')
			->innerJoin($db->quoteName('#__joomleague_project_round', 'round') . ' ON round.id = match.round_id AND round.published = 1')
			->innerJoin($db->quoteName('#__joomleague_project_stage', 'stage') . ' ON stage.id = round.stage_id AND stage.project_id = match.project_id AND stage.published = 1')
			->leftJoin($db->quoteName('#__joomleague_venue', 'venue') . ' ON venue.id = match.venue_id AND venue.published = 1 AND venue.access IN (' . implode(',', $viewLevels) . ')')
			->leftJoin($db->quoteName('#__joomleague_match_result', 'result') . " ON result.match_id = match.id AND result.status_code = 'final' AND match.status_code <> 'cancelled'")
			->where('match.project_id = :projectId')
			->where('match.published = 1')
			->bind(':projectId', $projectId, ParameterType::INTEGER)
			->order('match.scheduled_start ASC, match.id ASC');

		if ($venueId !== null) {
			$query->where('match.venue_id = :venueId')->bind(':venueId', $venueId, ParameterType::INTEGER);
		}
		if ($stageId !== null) {
			$query->where('round.stage_id = :stageId')->bind(':stageId', $stageId, ParameterType::INTEGER);
		}
		if ($roundId !== null) {
			$query->where('round.id = :roundId')->bind(':roundId', $roundId, ParameterType::INTEGER);
		}
		if ($finalsOnly) {
			$query->where("result.status_code = 'final'")->where('match.included_in_standings = 1');
		}
		if ($window !== null) {
			$utc = new \DateTimeZone('UTC');
			$windowStart = $window[0]->setTimezone($utc)->format('Y-m-d H:i:s');
			$windowEnd = $window[1]->setTimezone($utc)->format('Y-m-d H:i:s');
			$query->where('match.scheduled_start >= :windowStart')->where('match.scheduled_start < :windowEnd')
				->bind(':windowStart', $windowStart)->bind(':windowEnd', $windowEnd);
		}

		if ($entryIds !== null) {
			$query->innerJoin($db->quoteName('#__joomleague_match_participant', 'scope_participant') . ' ON scope_participant.match_id = match.id AND scope_participant.published = 1')
				->whereIn('scope_participant.project_entry_id', $entryIds, ParameterType::INTEGER)
				->group('match.id, match.uuid, match.project_id, match.scheduled_start, match.timezone, match.duration_minutes, match.status_code, match.match_number, match.attendance, match.meeting_time, match.created, match.modified, match.included_in_standings, match.contest_type, project.timezone, project.season_id, project.sport_type_id, project.name, competition.name, season.name, sport_type.name, round.id, round.stage_id, stage.name, round.name, venue.id, venue.name, venue.owner_club_id, result.status_code, result.created, result.modified, result.finalized_at');
		}

		$items = $db->setQuery($query)->loadObjectList();
		if ($items === []) {
			return [];
		}

		$eventIds = array_map(static fn (object $item): int => (int) $item->id, $items);
		$participants = $db->setQuery(
			$db->getQuery(true)
				->select([
					'participant.id AS participant_id', 'participant.match_id', 'participant.slot_number', 'participant.project_entry_id',
					'entry.is_favorite',
					'COALESCE(team.club_id, person.club_id) AS club_id',
					'COALESCE(NULLIF(entry.display_name, \'\'), team.name, NULLIF(TRIM(CONCAT(person.first_name, \' \', person.last_name)), \'\'), CONCAT(\'ID \', entry.id)) AS display_name',
					'COALESCE(NULLIF(team.logo, \'\'), NULLIF(team.picture, \'\'), NULLIF(person.picture, \'\')) AS image',
					'entry.entry_kind', 'team.id AS team_id', 'team.logo AS team_logo', 'team.picture AS team_picture', 'person.picture AS person_picture', 'club.logo AS club_logo',
				])
				->from($db->quoteName('#__joomleague_match_participant', 'participant'))
				->innerJoin($db->quoteName('#__joomleague_project_entry', 'entry') . ' ON entry.id = participant.project_entry_id AND entry.published = 1')
				->leftJoin($db->quoteName('#__joomleague_team', 'team') . ' ON team.id = entry.team_id AND team.published = 1 AND team.access IN (' . implode(',', $viewLevels) . ')')
				->leftJoin($db->quoteName('#__joomleague_club', 'club') . ' ON club.id = team.club_id AND club.published = 1 AND club.access IN (' . implode(',', $viewLevels) . ')')
				->leftJoin($db->quoteName('#__joomleague_person', 'person') . ' ON person.id = entry.person_id AND person.published = 1 AND person.access IN (' . implode(',', $viewLevels) . ')')
				->whereIn('participant.match_id', $eventIds, ParameterType::INTEGER)
				->where('participant.published = 1')
				->where("((entry.entry_kind = 'team' AND team.id IS NOT NULL) OR (entry.entry_kind = 'person' AND person.id IS NOT NULL) OR entry.entry_kind = 'group')")
				->order('participant.match_id ASC, participant.slot_number ASC, participant.id ASC')
		)->loadObjectList();

		$participantIds = array_map(static fn (object $participant): int => (int) $participant->participant_id, $participants);
		$scores = [];
		$deciders = [];
		if ($participantIds !== []) {
			$scoreRows = $db->setQuery(
				$db->getQuery(true)
					->select(['segment.match_id', 'value.participant_id', 'value.numeric_value', 'value.text_value', 'value.result_rank', 'value.status_code'])
					->from($db->quoteName('#__joomleague_match_score_segment', 'segment'))
					->innerJoin($db->quoteName('#__joomleague_match_score_value', 'value') . ' ON value.segment_id = segment.id')
					->innerJoin($db->quoteName('#__joomleague_match_result', 'result') . " ON result.match_id = segment.match_id AND result.status_code = 'final'")
					->innerJoin($db->quoteName('#__joomleague_project_match', 'scored_match') . " ON scored_match.id = segment.match_id AND scored_match.status_code <> 'cancelled'")
					->whereIn('segment.match_id', $eventIds, ParameterType::INTEGER)
					->where('segment.level_code = ' . $db->quote('result'))
			)->loadObjectList();
			foreach ($scoreRows as $score) {
				$scores[(int) $score->match_id][(int) $score->participant_id] = [
					'value' => $score->numeric_value !== null ? self::formatNumericScore((string) $score->numeric_value) : $score->text_value,
					'rank' => $score->result_rank === null ? null : (int) $score->result_rank,
					'root_value' => $score->numeric_value === null ? null : (string) $score->numeric_value,
					'status' => (string) ($score->status_code ?? ''),
				];
			}
			$deciderRows = $db->setQuery(
				$db->getQuery(true)
					->select(['segment.match_id', 'segment.level_code', 'segment.metadata_json', 'value.participant_id', 'value.numeric_value', 'value.text_value'])
					->from($db->quoteName('#__joomleague_match_score_segment', 'segment'))
					->innerJoin($db->quoteName('#__joomleague_match_score_value', 'value') . ' ON value.segment_id = segment.id AND value.match_id = segment.match_id')
					->whereIn('segment.match_id', $eventIds, ParameterType::INTEGER)
					->where('segment.parent_id IS NOT NULL')
					->order('segment.match_id ASC, segment.segment_type_ordinal ASC, segment.sequence_number ASC, value.participant_id ASC')
			)->loadObjectList();
			foreach ($deciderRows as $row) {
				$metadata = json_decode((string) ($row->metadata_json ?? ''), true);
				if (!MatchOutcomeResolver::isDecider((string) $row->level_code, $metadata)) continue;
				$matchId = (int) $row->match_id;
				$deciders[$matchId] ??= ['level_code' => (string) $row->level_code, 'values' => []];
				$deciders[$matchId]['values'][(int) $row->participant_id] = $row->numeric_value !== null
					? self::formatNumericScore((string) $row->numeric_value)
					: $row->text_value;
			}
		}

		$participantsByEvent = [];
		foreach ($participants as $participant) {
			$participantsByEvent[(int) $participant->match_id][] = [
				'participant_id' => (int) $participant->participant_id,
				'entry_id' => (int) $participant->project_entry_id,
				'is_favorite' => (int) $participant->is_favorite,
				'club_id' => (int) $participant->club_id,
				'team_id' => $participant->team_id === null ? 0 : (int) $participant->team_id,
				'slot' => (int) $participant->slot_number,
				'name' => (string) $participant->display_name,
				'image' => $participant->image === null ? null : (string) $participant->image,
				'entry_kind' => (string) $participant->entry_kind,
				'team_logo' => $participant->team_logo,
				'team_picture' => $participant->team_picture,
				'person_picture' => $participant->person_picture,
				'club_logo' => $participant->club_logo,
				'score' => $scores[(int) $participant->match_id][(int) $participant->participant_id]['value'] ?? null,
				'rank' => $scores[(int) $participant->match_id][(int) $participant->participant_id]['rank'] ?? null,
				'root_value' => $scores[(int) $participant->match_id][(int) $participant->participant_id]['root_value'] ?? null,
				'status' => $scores[(int) $participant->match_id][(int) $participant->participant_id]['status'] ?? '',
			];
		}

		return array_map(static fn (object $item): array => [
			'id' => (int) $item->id,
			'uuid' => (string) $item->uuid,
			'created' => $item->match_created,
			'modified' => self::latestDateTime([$item->match_modified, $item->result_created, $item->result_modified, $item->finalized_at, $item->match_created]),
			'project_id' => (int) $item->project_id,
			'season_id' => (int) $item->season_id,
			'sport_type_id' => (int) $item->sport_type_id,
			'scheduled_start' => $item->scheduled_start,
			'timezone' => $item->timezone,
			'project_timezone' => $item->project_timezone,
			'match_number' => $item->match_number,
			'attendance' => $item->attendance === null ? null : (int) $item->attendance,
			'meeting_time' => self::meetingTime($item->meeting_time ?? null),
			'duration_minutes' => $item->duration_minutes === null ? null : (int) $item->duration_minutes,
			'status_code' => (string) $item->status_code,
			'contest_type' => (string) $item->contest_type,
			'project_name' => (string) $item->project_name,
			'competition_name' => (string) $item->competition_name,
			'season_name' => (string) $item->season_name,
			'sport_name' => (string) $item->sport_name,
			'round_id' => (int) $item->round_id,
			'stage_id' => (int) $item->stage_id,
			'stage_name' => (string) $item->stage_name,
			'round_name' => (string) $item->round_name,
			'venue_name' => $item->venue_name,
			'venue_id' => $item->venue_id === null ? null : (int) $item->venue_id,
			'venue_owner_club_id' => $item->venue_owner_club_id === null ? null : (int) $item->venue_owner_club_id,
			'played' => $item->result_status === 'final',
			'included_in_standings' => (int) $item->included_in_standings === 1,
			'participants' => $participantsByEvent[(int) $item->id] ?? [],
			'decider' => $item->status_code === 'cancelled' ? null : ($deciders[(int) $item->id] ?? null),
		], $items);
	}

	/** @param list<mixed> $values */
	private static function latestDateTime(array $values): ?string
	{
		$dates = array_values(array_filter(array_map(static fn (mixed $value): string => trim((string) ($value ?? '')), $values)));

		return $dates === [] ? null : max($dates);
	}

	/** @param list<int> $viewLevels @return list<array<string,mixed>> */
	public function forVenue(int $venueId, array $viewLevels): array
	{
		if ($venueId < 1) return [];
		$levels = array_values(array_unique(array_filter(array_map('intval', $viewLevels), static fn (int $id): bool => $id > 0)));
		$levels = $levels === [] ? [1] : $levels;
		$query = $this->database->getQuery(true)->select('DISTINCT match.project_id')->from($this->database->quoteName('#__joomleague_project_match', 'match'))
			->innerJoin($this->database->quoteName('#__joomleague_project', 'project') . ' ON project.id = match.project_id AND project.published = 1 AND project.access IN (' . implode(',', $levels) . ')')
			->where('match.venue_id = :venueId')->where('match.published = 1')->bind(':venueId', $venueId, ParameterType::INTEGER)->order('match.project_id ASC');
		$items = [];
		foreach (array_map('intval', $this->database->setQuery($query)->loadColumn()) as $projectId) {
			array_push($items, ...$this->forProject($projectId, null, $levels, $venueId));
		}
		usort($items, static fn (array $a, array $b): int => strcmp((string) $a['scheduled_start'], (string) $b['scheduled_start']) ?: $a['id'] <=> $b['id']);
		return $items;
	}

	private static function formatNumericScore(string $value): string
	{
		$formatted = str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;

		return $formatted === '-0' || $formatted === '' ? '0' : $formatted;
	}

	/** Local wall-clock meeting time as HH:MM, or HH:MM:SS when the stored seconds are not zero. */
	public static function meetingTime(mixed $value): ?string
	{
		$text = trim((string) ($value ?? ''));
		if (preg_match('/^([0-9]{2}:[0-9]{2})(?::([0-9]{2}))?/', $text, $parts) !== 1) return null;
		return isset($parts[2]) && $parts[2] !== '00' ? $parts[1] . ':' . $parts[2] : $parts[1];
	}
}
