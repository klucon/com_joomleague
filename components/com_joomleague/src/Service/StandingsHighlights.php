<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Service;

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomleague\Component\Joomleague\Domain\Service\MatchDetailVisibility;

/** Read presentation preferences only for already visible standings entries. */
final class StandingsHighlights
{
	public function __construct(private DatabaseInterface $database) {}

	/** @return list<int> */
	public function entries(int $projectId, array $rows, int $explicitEntryId, bool $projectFavoritesOnly = false): array
	{
		$ids = array_values(array_unique(array_filter(array_map(
			static fn ($row): int => (int) $row->project_entry_id, $rows
		), static fn (int $id): bool => $id > 0)));
		if ($explicitEntryId > 0) return in_array($explicitEntryId, $ids, true) ? [$explicitEntryId] : [];
		if ($ids === []) return [];
		$db = $this->database;
		$query = $db->getQuery(true)
			->select(['entry.id', 'entry.is_favorite', 'COALESCE(team.club_id, person.club_id) AS club_id'])
			->from($db->quoteName('#__joomleague_project_entry', 'entry'))
			->leftJoin($db->quoteName('#__joomleague_team', 'team') . ' ON team.id = entry.team_id AND team.published = 1 AND ' . PublicAccess::condition($db, 'team'))
			->leftJoin($db->quoteName('#__joomleague_person', 'person') . ' ON person.id = entry.person_id AND person.published = 1 AND ' . PublicAccess::condition($db, 'person'))
			->where('entry.project_id = :project')->where('entry.published = 1')
			->whereIn('entry.id', $ids, ParameterType::INTEGER)
			->bind(':project', $projectId, ParameterType::INTEGER);
		$siteClubId = $projectFavoritesOnly ? 0 : (int) ComponentHelper::getParams('com_joomleague')->get('site_club_id', 0);
		$result = [];
		foreach ($db->setQuery($query)->loadObjectList() as $entry) {
			if (MatchDetailVisibility::allows(['match_detail_scope' => 'favorites'], [$entry], $siteClubId)) {
				$result[] = (int) $entry->id;
			}
		}
		return $result;
	}

	public function hasProjectFavorite(int $projectId): bool
	{
		$db = $this->database;
		$query = $db->getQuery(true)->select('1')->from($db->quoteName('#__joomleague_project_entry'))
			->where('project_id = :project')->where('published = 1')->where('is_favorite = 1')
			->bind(':project', $projectId, ParameterType::INTEGER);
		return (bool) $db->setQuery($query, 0, 1)->loadResult();
	}

	public static function style(string $override, array $templateConfig): string
	{
		$style = $override !== '' ? $override : (string) ($templateConfig['favorite_highlight_mode']
			?? ComponentHelper::getParams('com_joomleague')->get('favorite_highlight_mode', 'row'));
		if ($style === 'name') return 'text';
		return in_array($style, ['row', 'text', 'none'], true) ? $style : 'none';
	}
}
