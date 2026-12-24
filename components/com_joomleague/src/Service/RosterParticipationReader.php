<?php
declare(strict_types=1);
namespace Joomleague\Component\Joomleague\Site\Service;
defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomleague\Component\Joomleague\Domain\Service\PlayerParticipation;
use Joomleague\Component\Joomleague\Domain\Service\StandingsDecimal;

/** Competition-wide counts for the already authorized roster, keyed by membership. */
final class RosterParticipationReader
{
	/** @var array<int,array<int,bool>> member id => match ids where the member played (filled by read()) */
	private array $played = [];
	/** @var array<int,array<int,int>> member id => match id => match participant id of every lineup row (filled by read()) */
	private array $listed = [];

	public function __construct(private readonly DatabaseInterface $db) {}

	/** Match ids per member where the member played, from the last read(). @return array<int,list<int>> */
	public function playedMatches(): array
	{
		return array_map(static fn (array $matches): array => array_keys($matches), $this->played);
	}

	/** Match id => match participant id per member for every lineup row (any status), from the last read(). @return array<int,array<int,int>> */
	public function listedMatches(): array
	{
		return $this->listed;
	}

	public function read(int $projectId, int $entryId, array $members, bool $includeMinutes = false, string $scope = 'final_results', bool $useCredits = false): array
	{
		$this->played = $this->listed = [];
		$owners = [];
		foreach ($members as $member) {
			if (in_array($member->member_person_type, ['player', 'participant'], true)) $owners[(int) $member->id] = $member;
		}
		if ($owners === [] || $projectId < 1 || $entryId < 1) return [];
		$db = $this->db;
		$q = $db->getQuery(true)->select(['lineup.id', 'lineup.match_id', 'lineup.match_participant_id', 'lineup.source_entry_member_id',
			'lineup.person_id', 'lineup.member_person_type', 'lineup.lineup_status', 'lineup.metadata_json'])
			->from('#__joomleague_match_participant AS participant')
			->innerJoin('#__joomleague_project_match AS item ON item.id=participant.match_id AND item.project_id=participant.project_id AND item.published=1')
			->innerJoin('#__joomleague_project_stage AS phase ON phase.id=item.stage_id AND phase.project_id=item.project_id AND phase.published=1')
			->innerJoin('#__joomleague_project_round AS fixture_round ON fixture_round.id=item.round_id AND fixture_round.project_id=item.project_id AND fixture_round.published=1')
			->innerJoin('#__joomleague_match_lineup_member AS lineup ON lineup.match_participant_id=participant.id AND lineup.match_id=item.id AND lineup.published=1')
			->where('participant.project_id=:project')->where('participant.project_entry_id=:entry')
			->where("participant.published=1 AND lineup.member_person_type IN ('player','participant')")
			->bind(':project', $projectId, ParameterType::INTEGER)->bind(':entry', $entryId, ParameterType::INTEGER);
		if ($scope !== 'published_lineups') {
			$q->innerJoin('#__joomleague_match_result AS result ON result.match_id=item.id AND result.status_code=' . $db->quote('final'))
				->where("item.status_code<>'cancelled'");
		}
		$lineups = []; $targets = [];
		foreach ($db->setQuery($q)->loadObjectList() as $row) {
			$participant = (int) $row->match_participant_id;
			$lineups[$participant][(int) $row->id] = $row;
			$owner = $owners[(int) $row->source_entry_member_id] ?? null;
			if ($owner && (int) $row->person_id === (int) $owner->person_id && $row->member_person_type === $owner->member_person_type) {
				$targets[$participant][] = $row;
				$this->listed[(int) $row->source_entry_member_id][(int) $row->match_id] = $participant;
			}
		}
		$changes = []; $recorded = [];
		foreach (array_chunk(array_keys($targets), 300) as $ids) {
			$q = $db->getQuery(true)->select(['match_participant_id', 'incoming_lineup_member_id', 'outgoing_lineup_member_id', 'clock_value', 'clock_unit', 'phase_sequence'])
				->from('#__joomleague_match_lineup_change')->whereIn('match_participant_id', $ids, ParameterType::INTEGER)
				->where("change_type IN ('substitution', 'departure')")->order('sequence_number ASC');
			foreach ($db->setQuery($q)->loadObjectList() as $row) {
				$id = (int) $row->match_participant_id;
				if (isset($lineups[$id][(int) $row->outgoing_lineup_member_id]) && ($row->incoming_lineup_member_id === null
					|| isset($lineups[$id][(int) $row->incoming_lineup_member_id]))) $changes[$id][] = $row;
			}
			if (!$includeMinutes) continue;
			$q = $db->getQuery(true)->select(['match_id', 'match_participant_id', 'lineup_member_id', 'person_id', 'numeric_value'])
				->from('#__joomleague_match_statistic_value')->whereIn('match_participant_id', $ids, ParameterType::INTEGER)
				->where('project_id=:project')->bind(':project', $projectId, ParameterType::INTEGER)
				->where("statistic_code='minutes_played' AND scope_code='player' AND target_kind='person' AND segment_key=0 AND published=1");
			foreach ($db->setQuery($q)->loadObjectList() as $row) {
				$lineup = $lineups[(int) $row->match_participant_id][(int) $row->lineup_member_id] ?? null;
				$value = (string) $row->numeric_value;
				if (!$lineup || (int) $row->match_id !== (int) $lineup->match_id || (int) $row->person_id !== (int) $lineup->person_id
					|| !preg_match('/^\d+(?:\.\d+)?$/D', $value)) continue;
				$id = (int) $lineup->id;
				$recorded[$id] = array_key_exists($id, $recorded) ? null : $value;
			}
		}
		$totals = []; $minutes = []; $incomplete = [];
		foreach ($targets as $id => $rows) foreach ($rows as $row) {
			$counts = PlayerParticipation::calculate($row, $lineups[$id], $changes[$id] ?? [], null);
			$key = (int) $row->source_entry_member_id;
			if ($counts['played']) $this->played[$key][(int) $row->match_id] = true;
			$totals[$key] ??= ['played' => 0, 'started' => 0, 'in' => 0, 'out' => 0];
			foreach ($totals[$key] as $metric => $value) $totals[$key][$metric] = $value + (int) $counts[$metric];
			if (!$includeMinutes) continue;
			$value = $recorded[(int) $row->id] ?? null;
			if ($useCredits && $counts['played'] && !array_key_exists((int) $row->id, $recorded)) {
				$metadata = json_decode((string) $row->metadata_json, true);
				$credit = $metadata['roster_minute_credit'] ?? null;
				if (is_int($credit) && abs($credit) <= 32767) $value = (string) $credit;
			}
			if ($value !== null) $minutes[$key] = StandingsDecimal::add($minutes[$key] ?? '0', $value);
			elseif ($counts['played']) $incomplete[$key] = true;
		}
		foreach ($minutes as $key => $value) if (!isset($incomplete[$key])) $totals[$key]['minutes'] = $value;
		return $totals;
	}
}
