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

/**
 * Person and team details of event and statistic ranking rows (JL3 eventsranking and statsranking columns).
 *
 * Person rows get their names, picture, country and their team in the project; team rows their own entry.
 */
final class RankingRowPresentation
{
	public function __construct(private readonly DatabaseInterface $db) {}

	/** @param list<object> $rows @param array<string,mixed> $config @return list<object> */
	public function apply(array $rows, int $projectId, array $config): array
	{
		$db = $this->db;
		$personIds = []; $entryIds = []; $teamIds = [];
		foreach ($rows as $row) {
			$kind = (string) ($row->target_kind ?? 'person');
			if ($kind === 'person') $personIds[] = (int) $row->target_id;
			elseif ($kind === 'team') $teamIds[] = (int) $row->target_id;
			else $entryIds[] = (int) $row->target_id;
		}
		$people = []; $memberEntries = [];
		if ($personIds !== []) {
			foreach ($db->setQuery($db->getQuery(true)->select(['person.id', 'person.first_name', 'person.last_name', 'person.nickname', 'person.picture', 'person.country_code'])
				->from($db->quoteName('#__joomleague_person', 'person'))->whereIn('person.id', array_values(array_unique($personIds)), ParameterType::INTEGER)
				->where('person.published = 1')->where(PublicAccess::condition($db, 'person')))->loadObjectList() as $person) $people[(int) $person->id] = $person;
			foreach ($db->setQuery($db->getQuery(true)->select(['member.person_id', 'member.entry_id'])
				->from($db->quoteName('#__joomleague_project_entry_member', 'member'))
				->innerJoin($db->quoteName('#__joomleague_project_entry', 'entry') . ' ON entry.id = member.entry_id AND entry.published = 1')
				->where('entry.project_id = :project')->where('member.published = 1')->whereIn('member.person_id', array_values(array_unique($personIds)), ParameterType::INTEGER)
				->bind(':project', $projectId, ParameterType::INTEGER)->order('member.id ASC'))->loadObjectList() as $member) {
				$memberEntries[(int) $member->person_id] ??= (int) $member->entry_id;
			}
			$entryIds = array_merge($entryIds, array_values($memberEntries));
		}
		$entries = []; $teamEntries = [];
		$query = $db->getQuery(true)->select(['entry.id', 'entry.display_name', 'entry.is_favorite', 'team.id AS team_id', 'team.name AS team_name', 'team.middle_name', 'team.short_name', 'club.id AS club_id'])
			->from($db->quoteName('#__joomleague_project_entry', 'entry'))
			->leftJoin($db->quoteName('#__joomleague_team', 'team') . ' ON team.id = entry.team_id AND team.published = 1 AND ' . PublicAccess::condition($db, 'team'))
			->leftJoin($db->quoteName('#__joomleague_club', 'club') . ' ON club.id = team.club_id AND club.published = 1 AND ' . PublicAccess::condition($db, 'club'))
			->where('entry.project_id = :project')->where('entry.published = 1')->bind(':project', $projectId, ParameterType::INTEGER);
		if ($entryIds !== [] || $teamIds !== []) {
			$conditions = [];
			if ($entryIds !== []) $conditions[] = 'entry.id IN (' . implode(',', array_map('intval', array_unique($entryIds))) . ')';
			if ($teamIds !== []) $conditions[] = 'entry.team_id IN (' . implode(',', array_map('intval', array_unique($teamIds))) . ')';
			foreach ($db->setQuery($query->where('(' . implode(' OR ', $conditions) . ')'))->loadObjectList() as $entry) {
				$entries[(int) $entry->id] = $entry;
				if ((int) $entry->team_id > 0) $teamEntries[(int) $entry->team_id] ??= $entry;
			}
		}
		$format = (string) ($config['participant_name_format'] ?? 'team_full');
		foreach ($rows as $row) {
			$kind = (string) ($row->target_kind ?? 'person');
			$row->person = $kind === 'person' ? ($people[(int) $row->target_id] ?? null) : null;
			$entry = match ($kind) {
				'person' => $entries[$memberEntries[(int) $row->target_id] ?? 0] ?? null,
				'team' => $teamEntries[(int) $row->target_id] ?? null,
				default => $entries[(int) $row->target_id] ?? null,
			};
			$row->entry_id = $entry ? (int) $entry->id : 0;
			$row->team_id = $entry ? (int) $entry->team_id : 0;
			$row->club_id = $entry ? (int) $entry->club_id : 0;
			$row->favorite = $entry !== null && (int) $entry->is_favorite === 1;
			$row->team_label = $entry === null ? '' : match ($format) {
				'snapshot' => (string) $entry->display_name,
				'middle' => (string) ($entry->middle_name ?: $entry->team_name ?: $entry->display_name),
				'short' => (string) ($entry->short_name ?: $entry->team_name ?: $entry->display_name),
				default => (string) ($entry->team_name ?: $entry->display_name),
			};
		}
		return $rows;
	}
}
