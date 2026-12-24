<?php
declare(strict_types=1);
namespace Joomleague\Component\Joomleague\Site\Service;
defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomleague\Component\Joomleague\Domain\Service\StandingsDecimal;

/** Event columns for the authorized, position-grouped roster. */
final class RosterEventReader
{
	public function __construct(private readonly DatabaseInterface $db) {}

	public function read(int $projectId, int $entryId, int $sportId, array $members): array
	{
		$owners = [];
		foreach ($members as $member) {
			$position = (int) ($member->roster_position_id ?? 0);
			if ($position > 0 && in_array($member->member_person_type, ['player', 'participant'], true)) $owners[(int) $member->id] = $position;
		}
		$result = ['columns' => [], 'totals' => []];
		if ($owners === [] || min($projectId, $entryId, $sportId) < 1) return $result;
		$db = $this->db;
		$q = $db->getQuery(true)->select(['link.position_id', 'kind.id', 'kind.code', 'kind.name', 'kind.name_key'])
			->from('#__joomleague_position_event_type AS link')
			->innerJoin('#__joomleague_event_type AS kind ON kind.id=link.event_type_id AND kind.sport_type_id=link.sport_type_id AND kind.published=1')
			->where('link.sport_type_id=:sport')->bind(':sport', $sportId, ParameterType::INTEGER)
			->whereIn('link.position_id', array_values(array_unique($owners)), ParameterType::INTEGER)
			->order('link.ordering, kind.ordering, kind.id');
		$types = [];
		foreach ($db->setQuery($q)->loadObjectList() as $row) {
			$types[(int) $row->id] = (int) $row->id;
			$result['columns'][(int) $row->position_id][(int) $row->id] = $row;
		}
		if ($types === []) return $result;

		foreach (array_chunk(array_keys($owners), 300) as $ownerIds) {
			$q = $db->getQuery(true)->select(['member.id AS member_id', 'kind.id AS event_type_id',
				'SUM(COALESCE(item_event.numeric_value, 1)) AS event_total'])
				->from('#__joomleague_match_participant AS participant')
				->innerJoin('#__joomleague_project_match AS item ON item.id=participant.match_id AND item.project_id=participant.project_id AND item.published=1')
				->innerJoin('#__joomleague_project_stage AS phase ON phase.id=item.stage_id AND phase.project_id=item.project_id AND phase.published=1')
				->innerJoin('#__joomleague_project_round AS fixture_round ON fixture_round.id=item.round_id AND fixture_round.project_id=item.project_id AND fixture_round.published=1')
				->innerJoin('#__joomleague_match_event AS item_event ON item_event.match_id=item.id AND item_event.project_id=item.project_id AND item_event.match_participant_id=participant.id AND item_event.published=1')
				->leftJoin('#__joomleague_match_lineup_member AS lineup ON lineup.id=item_event.primary_lineup_member_id AND lineup.match_participant_id=participant.id AND lineup.match_id=item.id AND lineup.person_id=item_event.primary_person_id AND lineup.published=1')
				->innerJoin('#__joomleague_project_entry_member AS member ON member.id=COALESCE(item_event.primary_entry_member_id, lineup.source_entry_member_id) AND member.entry_id=participant.project_entry_id AND member.person_id=item_event.primary_person_id AND member.published=1')
				->innerJoin('#__joomleague_event_type AS kind ON kind.sport_type_id=:eventSport AND kind.code=item_event.event_code AND kind.published=1 AND (item_event.source_event_type_id IS NULL OR item_event.source_event_type_id=kind.id)')
				->where('participant.project_id=:project AND participant.project_entry_id=:entry AND participant.published=1')
				->where('(item_event.primary_lineup_member_id IS NULL OR (lineup.source_entry_member_id=member.id AND lineup.member_person_type=member.member_person_type))')
				->whereIn('member.id', $ownerIds, ParameterType::INTEGER)
				->whereIn('kind.id', array_values($types), ParameterType::INTEGER)
				->bind(':project', $projectId, ParameterType::INTEGER)->bind(':entry', $entryId, ParameterType::INTEGER)
				->bind(':eventSport', $sportId, ParameterType::INTEGER)->group(['member.id', 'kind.id']);
			foreach ($db->setQuery($q)->loadObjectList() as $row) {
				$member = (int) $row->member_id;
				$type = (int) $row->event_type_id;
				if (isset($result['columns'][$owners[$member]][$type])) $result['totals'][$member][$type] = StandingsDecimal::normalize((string) $row->event_total);
			}
		}
		return $result;
	}
}
