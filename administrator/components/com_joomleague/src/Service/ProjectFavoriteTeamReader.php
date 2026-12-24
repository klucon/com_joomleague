<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Domain\Service;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

final class ProjectFavoriteTeamReader
{
	public function __construct(private readonly DatabaseInterface $db) {}

	/** @return list<int> */
	public function publicIds(int $projectId, array $viewLevels): array
	{
		$levels = array_values(array_filter(array_map('intval', $viewLevels), static fn (int $id): bool => $id > 0));
		if ($projectId < 1 || $levels === []) return [];

		$db = $this->db;
		$access = implode(',', $levels);
		$query = $db->getQuery(true)->select('team.id')->from('#__joomleague_project_favorite_team AS preference')
			->innerJoin('#__joomleague_project AS project ON project.id=preference.project_id AND project.published=1 AND project.access IN (' . $access . ')')
			->innerJoin('#__joomleague_competition AS competition ON competition.id=project.competition_id AND competition.published=1 AND competition.access IN (' . $access . ')')
			->innerJoin('#__joomleague_season AS season ON season.id=project.season_id AND season.published=1 AND season.access IN (' . $access . ')')
			->innerJoin('#__joomleague_team AS team ON team.id=preference.team_id AND team.published=1 AND team.access IN (' . $access . ')')
			->where('preference.project_id=:project')->bind(':project', $projectId, ParameterType::INTEGER)
			->order('preference.ordering ASC');
		return array_map('intval', $db->setQuery($query)->loadColumn());
	}
}
