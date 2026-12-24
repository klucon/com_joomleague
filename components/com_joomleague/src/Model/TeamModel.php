<?php

declare(strict_types=1);

/**
 * @package     Joomleague.Site
 * @subpackage  com_joomleague
 *
 * @copyright   (C) 2026 Ondrej Klucka (https://klucon.cz). All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomleague\Component\Joomleague\Site\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

final class TeamModel extends BaseDatabaseModel
{
	protected function populateState($ordering = null, $direction = null): void
	{
		$input = Factory::getApplication()->getInput();
		$this->setState('team_id', $input->getInt('team_id', 0));
		$this->setState('template_project_id', $input->getInt('project_id', 0));
	}

	/** @return array<string,mixed> */
	public function getTeam(): array
	{
		$teamId = (int) $this->getState('team_id');

		if ($teamId < 1) {
			return ['error' => 'COM_JOOMLEAGUE_TEAM_NOT_CONFIGURED'];
		}

		$db = Factory::getContainer()->get(DatabaseInterface::class);
		$templateProject = (int) $this->getState('template_project_id');
		$provider = new \Joomleague\Component\Joomleague\Site\Service\ProjectTemplateProvider($db);
		// Team page options from the project the visitor came from; the template defaults apply without one.
		if ($templateProject > 0 && !\Joomleague\Component\Joomleague\Site\Service\PublicAccess::projectAllowed($db, $templateProject)) $templateProject = 0;
		$presentation = $templateProject > 0 ? $provider->resolve($templateProject, 'team') : $provider->definitionDefaults('team');
		$team = $db->setQuery(
			$db->getQuery(true)
				->select([
					'team.id', 'team.name', 'team.middle_name', 'team.short_name', 'team.website',
					'team.logo', 'team.picture', 'team.description', 'team.notes',
					$db->quoteName('club.id', 'club_id'), $db->quoteName('club.name', 'club_name'),
					$db->quoteName('club.logo', 'club_logo'), $db->quoteName('club.logo_small', 'club_logo_small'),
					$db->quoteName('club.logo_middle', 'club_logo_middle'), $db->quoteName('club.logo_big', 'club_logo_big'),
					$db->quoteName('club.website', 'club_website'), $db->quoteName('club.metadata_json', 'club_metadata'),
				])
				->from($db->quoteName('#__joomleague_team', 'team'))
				->leftJoin($db->quoteName('#__joomleague_club', 'club') . ' ON club.id = team.club_id AND club.published = 1 AND ' . \Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'club'))
				->where('team.id = :teamId')
				->where('team.published = 1')
				->where(\Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'team'))
				->bind(':teamId', $teamId, ParameterType::INTEGER)
		)->loadObject();

		if (!$team) {
			return ['error' => 'COM_JOOMLEAGUE_TEAM_UNAVAILABLE'];
		}

		$sources = ['team_picture' => $team->picture, 'club_logo_small' => $team->club_logo_small, 'club_logo_middle' => $team->club_logo_middle, 'club_logo_big' => $team->club_logo_big];
		$team->logo = \Joomleague\Component\Joomleague\Site\Service\MediaResolver::image('team', $team->logo, $team->club_logo, $team->picture);
		$team->picture = \Joomleague\Component\Joomleague\Site\Service\MediaResolver::image('', $team->picture);

		$projects = $db->setQuery(
			$db->getQuery(true)
				->select([
					'entry.id', 'entry.picture', $db->quoteName('project.id', 'project_id'),
					$db->quoteName('project.name', 'project_name'),
					$db->quoteName('competition.name', 'competition_name'),
					$db->quoteName('season.name', 'season_name'),
					$db->quoteName('sport_type.name', 'sport_type_name'),
				])
				->from($db->quoteName('#__joomleague_project_entry', 'entry'))
				->innerJoin($db->quoteName('#__joomleague_project', 'project') . ' ON project.id = entry.project_id AND project.published = 1')
				->innerJoin($db->quoteName('#__joomleague_competition', 'competition') . ' ON competition.id = project.competition_id AND competition.published = 1')
				->innerJoin($db->quoteName('#__joomleague_season', 'season') . ' ON season.id = project.season_id AND season.published = 1')
				->innerJoin($db->quoteName('#__joomleague_sport_type', 'sport_type') . ' ON sport_type.id = project.sport_type_id AND sport_type.published = 1')
				->where('entry.team_id = :teamId')
				->where('entry.entry_kind = ' . $db->quote('team'))
				->where('entry.published = 1')
				->where(\Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'project'))
				->where(\Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'competition'))
				->where(\Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'season'))
				->bind(':teamId', $teamId, ParameterType::INTEGER)
				->order('season.name ' . ($presentation['history_order'] === 'ascending' ? 'ASC' : 'DESC') . ', project.name ASC, entry.id ASC')
		)->loadObjectList();

		// JL3 picture choice; the native choice keeps team logo, club logo and team picture in this order.
		$source = (string) $presentation['team_picture_source'];
		if ($source === 'entry_picture') {
			$entry = array_values(array_filter($projects, static fn(object $project): bool => (int) $project->project_id === $templateProject))[0] ?? null;
			$team->page_picture = \Joomleague\Component\Joomleague\Site\Service\MediaResolver::image('', $entry->picture ?? null);
		} elseif (isset($sources[$source])) {
			$team->page_picture = \Joomleague\Component\Joomleague\Site\Service\MediaResolver::image('', $sources[$source]);
		} else {
			$team->page_picture = (string) ($team->logo ?: $team->picture);
		}

		return ['team' => $team, 'projects' => $projects, 'presentation' => $presentation, 'template_project_id' => $templateProject];
	}
}
