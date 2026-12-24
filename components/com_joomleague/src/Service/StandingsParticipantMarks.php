<?php
declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Service;

defined('_JEXEC') or die;

use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomleague\Component\Joomleague\Domain\Service\CountryPresentation;

final class StandingsParticipantMarks
{
	public function __construct(private DatabaseInterface $database) {}

	public function forEntries(int $projectId, array $rows, array $config): array
	{
		$source = $config['participant_mark_source'] ?? 'none';
		$withLinks = in_array($config['participant_navigation_scope'] ?? 'none', ['all', 'favorites'], true)
			&& (!empty($config['participant_link_team']) || !empty($config['participant_link_club']) || !empty($config['participant_link_club_programme']) || !empty($config['participant_link_rivals']));
		if ($source === 'none' && !$withLinks) return [];
		$ids = array_values(array_unique(array_map(static fn ($row): int => (int) $row->project_entry_id, $rows)));
		if ($ids === []) return [];

		$db = $this->database;
		$query = $db->getQuery(true)->select(['entry.id', 'team.id AS team_id', 'club.id AS club_id', 'club.logo_small', 'club.logo_middle', 'club.logo_big', 'club.country_code'])
			->from($db->quoteName('#__joomleague_project_entry', 'entry'))
			->innerJoin($db->quoteName('#__joomleague_team', 'team') . ' ON team.id = entry.team_id AND team.published = 1 AND ' . PublicAccess::condition($db, 'team'))
			->leftJoin($db->quoteName('#__joomleague_club', 'club') . ' ON club.id = team.club_id AND club.published = 1 AND ' . PublicAccess::condition($db, 'club'))
			->where('entry.project_id = :project')->where('entry.published = 1')->where("entry.entry_kind = 'team'")
			->whereIn('entry.id', $ids, ParameterType::INTEGER)->bind(':project', $projectId, ParameterType::INTEGER);
		$entries = [];
		foreach ($db->setQuery($query)->loadObjectList() as $row) {
			$entries[(int) $row->id] = ['team_id' => (int) $row->team_id, 'club_id' => (int) $row->club_id,
				'mark' => self::mark($row, $source, $config)];
		}
		return $entries;
	}

	private static function mark(object $row, string $source, array $config): ?array
	{
		$width = max(0, min(8192, (int) ($config['participant_mark_width'] ?? 21)));
		$height = max(0, min(8192, (int) ($config['participant_mark_height'] ?? 21)));
		$logo = ['club_logo_small' => 'logo_small', 'club_logo_middle' => 'logo_middle', 'club_logo_big' => 'logo_big'][$source] ?? null;
		if ($logo !== null) {
			$url = MediaResolver::image('', $row->$logo ?? null);
			return $url === '' ? null : ['url' => $url, 'label' => '', 'width' => $width, 'height' => $height];
		}
		if (!in_array($source, ['country_flag_small', 'country_flag_large'], true) || empty($row->country_code)) return null;
		$country = CountryPresentation::resolve((string) $row->country_code);
		return ['url' => $country['flag'] === null ? '' : Uri::root(true) . '/' . $country['flag'], 'label' => $country['name'],
			'width' => 0, 'height' => $source === 'country_flag_small' ? 11 : 50];
	}
}
