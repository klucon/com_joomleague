<?php
declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Service;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/** Optional current team labels; never modify stored snapshot names. */
final class StandingsParticipantLabels
{
	public function __construct(private DatabaseInterface $database) {}

	public static function choose(object $team, string $mode, string $fallback): string
	{
		$column = ['team_full'=>'name', 'middle'=>'middle_name', 'short'=>'short_name'][$mode] ?? null;
		if ($column === null) return $fallback;
		$value = trim((string) ($team->{$column} ?? ''));
		if ($value !== '') return $value;
		$name = trim((string) ($team->name ?? ''));
		return $name !== '' ? $name : $fallback;
	}

	/** @return array<int,string> */
	public function labels(int $projectId, array $rows, string $mode): array
	{
		if (!in_array($mode, ['team_full','middle','short'], true)) return [];
		$ids = array_values(array_unique(array_filter(array_map(static fn ($row): int => (int) $row->project_entry_id, $rows), static fn (int $id): bool => $id > 0)));
		if ($ids === []) return [];
		$db = $this->database;
		$query = $db->getQuery(true)->select(['entry.id', 'team.name', 'team.middle_name', 'team.short_name'])
			->from($db->quoteName('#__joomleague_project_entry', 'entry'))
			->innerJoin($db->quoteName('#__joomleague_team', 'team') . ' ON team.id = entry.team_id AND team.published = 1 AND ' . PublicAccess::condition($db, 'team'))
			->where('entry.project_id = :project')->where('entry.published = 1')
			->where("entry.entry_kind = 'team'")->whereIn('entry.id', $ids, ParameterType::INTEGER)
			->bind(':project', $projectId, ParameterType::INTEGER);
		$teams = $db->setQuery($query)->loadObjectList('id');
		$labels = [];
		foreach ($rows as $row) {
			$id = (int) $row->project_entry_id;
			if (isset($teams[$id])) $labels[$id] = self::choose($teams[$id], $mode, (string) $row->entry_name_snapshot);
		}
		return $labels;
	}
}
