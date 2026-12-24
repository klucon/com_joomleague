<?php

/**
 * @package     Klucon.JoomLeague
 * @author      Ondřej Klučka <info@klucon.cz>
 * @copyright   (C) 2026 Ondřej Klučka
 * @license     GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Service;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomleague\Component\Joomleague\Domain\Service\StandingsDecimal;
use Joomleague\Component\Joomleague\Domain\Service\StatisticFormula;

/**
 * Statistic columns and position totals of the position-grouped roster (JL3 show_stats / show_totals, #49).
 *
 * Columns are the published statistics linked to the roster position whose public views include the roster.
 * An entered statistic sums its own values; a calculated statistic evaluates its formula (#181). Like JL3, the
 * values count every published programme item of the project, with or without a final result.
 */
final class RosterStatisticReader
{
	public function __construct(private readonly DatabaseInterface $db) {}

	/**
	 * @param list<object> $members roster members with id, person_id, member_person_type and roster_position_id
	 * @return array{columns:array<int,array<int,object>>,values:array<int,array<int,?string>>,totals:array<int,array<int,string>>,totals_positive:array<int,array<int,bool>>}
	 */
	public function read(int $projectId, int $entryId, int $sportId, array $members): array
	{
		$result = ['columns' => [], 'values' => [], 'totals' => [], 'totals_positive' => []];
		$owners = [];
		foreach ($members as $member) {
			$position = (int) ($member->roster_position_id ?? 0);
			if ($position > 0 && in_array($member->member_person_type, ['player', 'participant'], true)) $owners[(int) $member->id] = $position;
		}
		if ($owners === [] || min($projectId, $entryId, $sportId) < 1) return $result;
		$db = $this->db;
		$query = $db->getQuery(true)
			->select(['link.position_id', 'statistic.id', 'statistic.code', 'statistic.name', 'statistic.name_key', 'statistic.abbreviation_key',
				'statistic.calculation_source', 'statistic.formula_json', 'statistic.display_precision', 'statistic.public_views', 'statistic.metadata_json'])
			->from('#__joomleague_position_statistic AS link')
			->innerJoin('#__joomleague_statistic AS statistic ON statistic.id=link.statistic_id AND statistic.sport_type_id=link.sport_type_id AND statistic.published=1')
			->where('link.sport_type_id=:sport')->bind(':sport', $sportId, ParameterType::INTEGER)
			->whereIn('link.position_id', array_values(array_unique($owners)), ParameterType::INTEGER)
			->order('link.ordering, statistic.ordering, statistic.id');
		$needs = ['statistics' => [], 'events' => [], 'games' => false, 'wins' => false];
		$owned = [];
		foreach ($db->setQuery($query)->loadObjectList() as $row) {
			$views = trim((string) ($row->public_views ?? ''));
			if ($views !== '' && !in_array('roster', explode(',', $views), true)) continue;
			$row->formula = self::formula($row);
			if ($row->formula === null) continue;
			$row->precision = $row->display_precision === null || $row->display_precision === '' ? null : (int) $row->display_precision;
			if (isset($row->formula['event_codes'])) $owned[(string) $row->code] = $row->formula['event_codes'];
			$inputs = StatisticFormula::inputs($row->formula);
			foreach ($inputs['statistics'] as $code) $needs['statistics'][$code] = true;
			foreach ($inputs['events'] as $code) $needs['events'][$code] = true;
			$needs['games'] = $needs['games'] || $inputs['games'];
			$needs['wins'] = $needs['wins'] || $inputs['wins'];
			$result['columns'][(int) $row->position_id][(int) $row->id] = $row;
		}
		if ($result['columns'] === []) return $result;

		$plain = array_diff(array_keys($needs['statistics']), array_keys($owned));
		$statistics = $plain === [] ? [] : $this->statisticSums($projectId, $entryId, array_keys($owners), array_values($plain));
		if ($owned !== []) {
			foreach ($this->eventOwnedSums($projectId, $entryId, array_keys($owners), $owned) as $member => $values) {
				$statistics[$member] = ($statistics[$member] ?? []) + $values;
			}
		}
		$events = $needs['events'] === [] ? [] : $this->eventSums($projectId, $entryId, array_keys($owners), array_keys($needs['events']));
		$games = $wins = [];
		$teamGames = 0;
		if ($needs['games'] || $needs['wins']) {
			// JL3 counted a game when the player started or came on, in every published match.
			$participation = new RosterParticipationReader($db);
			$participation->read($projectId, $entryId, $members, false, 'published_lineups');
			$teamMatches = [];
			foreach ($participation->playedMatches() as $member => $matches) {
				$games[$member] = count($matches);
				foreach ($matches as $match) $teamMatches[$match] = true;
			}
			$teamGames = count($teamMatches);
			if ($needs['wins']) $wins = $this->wins($participation->listedMatches());
		}

		$positionInputs = [];
		foreach ($owners as $member => $position) {
			if (!isset($result['columns'][$position])) continue;
			$input = ['statistics' => $statistics[$member] ?? [], 'events' => $events[$member] ?? [], 'games' => $games[$member] ?? 0, 'wins' => $wins[$member] ?? 0];
			foreach ($result['columns'][$position] as $id => $column) {
				// JL3: a person without values shows the empty value, or a dash for a percentage without a denominator.
				$result['values'][$member][$id] = self::present($column->formula, $input)
					? StatisticFormula::format(StatisticFormula::evaluate($column->formula, $input), $column->precision, $column->formula)
					: ($column->formula['type'] === 'percentage' ? '-' : null);
			}
			$sum = $positionInputs[$position] ?? ['statistics' => [], 'events' => [], 'wins' => '0'];
			foreach (['statistics', 'events'] as $source) foreach ($input[$source] as $code => $value) $sum[$source][$code] = StandingsDecimal::add($sum[$source][$code] ?? '0', $value);
			$sum['wins'] = StandingsDecimal::add($sum['wins'], (string) $input['wins']);
			$positionInputs[$position] = $sum;
		}
		// JL3 totals: the same formula on the position sums; per-game types divide by the games of the whole team
		// and the wins total adds up the player wins (com_joomleague #49).
		foreach ($positionInputs as $position => $sum) {
			foreach ($result['columns'][$position] as $id => $column) {
				$value = StatisticFormula::evaluate($column->formula, $sum + ['games' => $teamGames]);
				$result['totals'][$position][$id] = StatisticFormula::format($value, $column->precision, $column->formula);
				$result['totals_positive'][$position][$id] = StandingsDecimal::compare($value, '0') > 0;
			}
		}
		return $result;
	}

	/** Entered statistics sum their own values; calculated ones need a valid stored formula. */
	private static function formula(object $row): ?array
	{
		if ((string) $row->calculation_source === 'event') {
			$metadata = json_decode((string) ($row->metadata_json ?? ''), true);
			$codes = array_values(array_filter(array_map('strval', is_array($metadata) ? (array) ($metadata['event_codes'] ?? []) : []), static fn (string $code): bool => $code !== ''));
			return ['type' => 'sumstats', 'statistics' => [(string) $row->code], 'entered' => true, 'event_codes' => $codes];
		}
		if ((string) $row->calculation_source !== 'formula') return ['type' => 'sumstats', 'statistics' => [(string) $row->code], 'entered' => true];
		$formula = json_decode((string) ($row->formula_json ?? ''), true);
		try {
			return is_array($formula) ? StatisticFormula::normalize($formula) : null;
		} catch (\InvalidArgumentException) {
			return null;
		}
	}

	/**
	 * Whether JL3 listed the person for this statistic: with recorded values of the operands, with games for the
	 * per-game types, and always for event sums (JL3 joined events to every roster player).
	 */
	private static function present(array $formula, array $input): bool
	{
		$inputs = StatisticFormula::inputs($formula);
		foreach ($inputs['statistics'] as $code) if (array_key_exists($code, $input['statistics'])) return true;
		if (in_array($formula['type'], ['sumevents', 'eventpergame'], true)) return true;
		return $inputs['games'] && (int) $input['games'] > 0;
	}

	/** Adds a per-match total to the member sums, or keeps it per match. */
	private static function collect(array &$sums, int $member, string $code, int $match, string $total, bool $byMatch): void
	{
		if ($byMatch) {
			$sums[$member][$code][$match] = StandingsDecimal::normalize($total);
			return;
		}
		$sums[$member][$code] = StandingsDecimal::add($sums[$member][$code] ?? '0', StandingsDecimal::normalize($total));
	}

	/**
	 * Profile statistics owned by events (com_joomleague #183, owner decision): per match the stored value when the
	 * match and person have one (migrated JL3 data), otherwise the sum of the statistic's events. Never both.
	 *
	 * @param array<string,list<string>> $owned statistic code => event codes
	 * @return array<int,array<string,string>>
	 */
	private function eventOwnedSums(int $projectId, int $entryId, array $members, array $owned): array
	{
		$stored = $this->statisticSums($projectId, $entryId, $members, array_keys($owned), true);
		$eventCodes = array_values(array_unique(array_merge(...array_values($owned))));
		$events = $eventCodes === [] ? [] : $this->eventSums($projectId, $entryId, $members, $eventCodes, true);
		$sums = [];
		foreach ($members as $member) {
			foreach ($owned as $code => $codes) {
				$perMatch = $stored[$member][$code] ?? [];
				foreach ($codes as $eventCode) {
					foreach ($events[$member][$eventCode] ?? [] as $match => $total) {
						if (array_key_exists($match, $stored[$member][$code] ?? [])) continue;
						$perMatch[$match] = StandingsDecimal::add($perMatch[$match] ?? '0', $total);
					}
				}
				if ($perMatch !== []) {
					$sums[$member][$code] = array_reduce($perMatch, static fn (string $carry, string $value): string => StandingsDecimal::add($carry, $value), '0');
				}
			}
		}
		return $sums;
	}

	/** @param list<int> $members @param list<string> $codes @return array<int,array<string,string>> */
	private function statisticSums(int $projectId, int $entryId, array $members, array $codes, bool $byMatch = false): array
	{
		$db = $this->db;
		$sums = [];
		foreach (array_chunk($members, 300) as $ids) {
			$query = $db->getQuery(true)->select(['member.id AS member_id', 'item.id AS match_id', 'value.statistic_code', 'SUM(value.numeric_value) AS total'])
				->from('#__joomleague_match_participant AS participant')
				->innerJoin('#__joomleague_project_match AS item ON item.id=participant.match_id AND item.project_id=participant.project_id AND item.published=1')
				->innerJoin('#__joomleague_project_stage AS phase ON phase.id=item.stage_id AND phase.project_id=item.project_id AND phase.published=1')
				->innerJoin('#__joomleague_project_round AS fixture_round ON fixture_round.id=item.round_id AND fixture_round.project_id=item.project_id AND fixture_round.published=1')
				->innerJoin('#__joomleague_match_statistic_value AS value ON value.match_id=item.id AND value.project_id=item.project_id AND value.match_participant_id=participant.id'
					. " AND value.published=1 AND value.target_kind='person' AND value.segment_key=0 AND value.numeric_value IS NOT NULL")
				->leftJoin('#__joomleague_match_lineup_member AS lineup ON lineup.id=value.lineup_member_id AND lineup.match_participant_id=participant.id AND lineup.match_id=item.id AND lineup.published=1')
				->innerJoin('#__joomleague_project_entry_member AS member ON member.entry_id=participant.project_entry_id AND member.person_id=value.person_id AND member.published=1')
				->where('participant.project_id=:project AND participant.project_entry_id=:entry AND participant.published=1')
				->where('(value.lineup_member_id IS NULL OR (lineup.source_entry_member_id=member.id AND lineup.member_person_type=member.member_person_type))')
				->whereIn('member.id', $ids, ParameterType::INTEGER)
				->whereIn('value.statistic_code', $codes, ParameterType::STRING)
				->bind(':project', $projectId, ParameterType::INTEGER)->bind(':entry', $entryId, ParameterType::INTEGER)
				->group(['member.id', 'item.id', 'value.statistic_code']);
			foreach ($db->setQuery($query)->loadObjectList() as $row) {
				self::collect($sums, (int) $row->member_id, (string) $row->statistic_code, (int) $row->match_id, (string) $row->total, $byMatch);
			}
		}
		return $sums;
	}

	/** @param list<int> $members @param list<string> $codes @return array<int,array<string,string>> */
	private function eventSums(int $projectId, int $entryId, array $members, array $codes, bool $byMatch = false): array
	{
		$db = $this->db;
		$sums = [];
		foreach (array_chunk($members, 300) as $ids) {
			$query = $db->getQuery(true)->select(['member.id AS member_id', 'item.id AS match_id', 'item_event.event_code', 'SUM(COALESCE(item_event.numeric_value, 1)) AS total'])
				->from('#__joomleague_match_participant AS participant')
				->innerJoin('#__joomleague_project_match AS item ON item.id=participant.match_id AND item.project_id=participant.project_id AND item.published=1')
				->innerJoin('#__joomleague_project_stage AS phase ON phase.id=item.stage_id AND phase.project_id=item.project_id AND phase.published=1')
				->innerJoin('#__joomleague_project_round AS fixture_round ON fixture_round.id=item.round_id AND fixture_round.project_id=item.project_id AND fixture_round.published=1')
				->innerJoin('#__joomleague_match_event AS item_event ON item_event.match_id=item.id AND item_event.project_id=item.project_id AND item_event.match_participant_id=participant.id AND item_event.published=1')
				->leftJoin('#__joomleague_match_lineup_member AS lineup ON lineup.id=item_event.primary_lineup_member_id AND lineup.match_participant_id=participant.id AND lineup.match_id=item.id AND lineup.person_id=item_event.primary_person_id AND lineup.published=1')
				->innerJoin('#__joomleague_project_entry_member AS member ON member.id=COALESCE(item_event.primary_entry_member_id, lineup.source_entry_member_id) AND member.entry_id=participant.project_entry_id AND member.person_id=item_event.primary_person_id AND member.published=1')
				->where('participant.project_id=:project AND participant.project_entry_id=:entry AND participant.published=1')
				->where('(item_event.primary_lineup_member_id IS NULL OR (lineup.source_entry_member_id=member.id AND lineup.member_person_type=member.member_person_type))')
				->whereIn('member.id', $ids, ParameterType::INTEGER)
				->whereIn('item_event.event_code', $codes, ParameterType::STRING)
				->bind(':project', $projectId, ParameterType::INTEGER)->bind(':entry', $entryId, ParameterType::INTEGER)
				->group(['member.id', 'item.id', 'item_event.event_code']);
			foreach ($db->setQuery($query)->loadObjectList() as $row) {
				self::collect($sums, (int) $row->member_id, (string) $row->event_code, (int) $row->match_id, (string) $row->total, $byMatch);
			}
		}
		return $sums;
	}

	/**
	 * JL3 wins per game counted the published matches of every lineup row of the player that the team won.
	 *
	 * @param array<int,array<int,int>> $listed member id => match id => match participant id
	 * @return array<int,int>
	 */
	private function wins(array $listed): array
	{
		$participants = [];
		foreach ($listed as $matches) foreach ($matches as $participant) $participants[$participant] = true;
		if ($participants === []) return [];
		$db = $this->db;
		$won = [];
		foreach (array_chunk(array_keys($participants), 300) as $ids) {
			// A win: a ranked result that no other published participant of the match equals or beats.
			$query = $db->getQuery(true)->select('own.id')
				->from('#__joomleague_match_participant AS own')
				->whereIn('own.id', $ids, ParameterType::INTEGER)->where('own.result_rank IS NOT NULL')
				->where('EXISTS (SELECT 1 FROM #__joomleague_match_participant AS rival WHERE rival.match_id=own.match_id AND rival.id<>own.id AND rival.published=1)')
				->where('NOT EXISTS (SELECT 1 FROM #__joomleague_match_participant AS rival WHERE rival.match_id=own.match_id AND rival.id<>own.id AND rival.published=1'
					. ' AND (rival.result_rank IS NULL OR rival.result_rank<=own.result_rank))');
			foreach ($db->setQuery($query)->loadColumn() as $id) $won[(int) $id] = true;
		}
		$wins = [];
		foreach ($listed as $member => $matches) {
			$count = 0;
			foreach ($matches as $participant) $count += (int) isset($won[$participant]);
			if ($count > 0) $wins[$member] = $count;
		}
		return $wins;
	}
}
