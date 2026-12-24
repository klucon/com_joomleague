<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Pagination\Pagination;
use Joomla\Database\DatabaseInterface;
use Joomleague\Component\Joomleague\Domain\Service\ClubRivalHistoryReader;
use Joomleague\Component\Joomleague\Domain\Service\StandingsDecimal;

final class ClubrivalsModel extends BaseDatabaseModel
{
	private const SWITCHES = ['rival_link_team', 'rival_link_club', 'rival_link_rivals', 'rival_link_programme',
		'rival_link_club_programme', 'rival_link_progression', 'rival_link_statistics', 'rival_highlight_favorite'];
	protected function populateState($ordering = null, $direction = null): void
	{
		$input = Factory::getApplication()->getInput();
		$this->setState('club_id', $input->getInt('club_id', 0));
		$this->setState('team_id', $input->getInt('filter_team_id', $input->getInt('team_id', 0)));
		foreach (['project_id', 'season_id', 'opponent_club_id'] as $key) $this->setState($key, $input->getInt('filter_' . $key, 0));
		$this->setState('opponent_team_id', $input->getInt('filter_opponent_team_id', 0));
		// Project the link came from; it only selects the team balance template, it does not filter matches.
		$this->setState('template_project_id', $input->getInt('project_id', 0));
		$this->setState('project_type', $input->getCmd('filter_project_type', ''));
		$this->setState('filter_search', trim($input->getString('filter_search', '')));
		$this->setState('list.ordering', $input->getCmd('sort', 'opponent'));
		$this->setState('list.direction', strtolower($input->getCmd('direction', 'asc')) === 'desc' ? 'desc' : 'asc');
		$limit = $input->getInt('limit', 25);
		$this->setState('list.limit', in_array($limit, [0, 10, 25, 50, 100], true) ? $limit : 25);
		$this->setState('list.start', max(0, $input->getInt('limitstart', $input->getInt('start', 0))));
	}

	/** @return array<string,mixed> */
	public function getRivals(): array
	{
		$app = Factory::getApplication();
		$clubId = (int) $this->getState('club_id');
		// A team balance (JL3 "rivals") may be opened by team alone: its own club is the scope, not the site club.
		if ($clubId < 1 && (int) $this->getState('team_id') > 0) $clubId = $this->teamClub((int) $this->getState('team_id'));
		if ($clubId < 1) $clubId = (int) ComponentHelper::getParams('com_joomleague')->get('site_club_id', 0);
		if ($clubId < 1) return ['error' => 'COM_JOOMLEAGUE_CLUBRIVALS_NO_CLUB'];
		$app->bootComponent('com_joomleague');
		$menuParams = $app->getParams();
		$data = (new ClubRivalHistoryReader(Factory::getContainer()->get(DatabaseInterface::class)))->read($clubId, ['team_id' => (int) $this->getState('team_id'),
			'grouping' => $menuParams->get('rival_grouping', 'team'),
			'detail_start' => max(0, $app->getInput()->getInt('detail_limitstart', 0)),
			'opponent_team_id' => (int) $this->getState('opponent_team_id'), 'project_id' => (int) $this->getState('project_id'), 'season_id' => (int) $this->getState('season_id'),
			'project_type' => (string) $this->getState('project_type'), 'opponent_club_id' => (int) $this->getState('opponent_club_id'),
		], $app->getIdentity()->getAuthorisedViewLevels());
		if (isset($data['error'])) $data['error'] = $data['error'] === 'club_required' ? 'COM_JOOMLEAGUE_CLUBRIVALS_NO_CLUB' : 'COM_JOOMLEAGUE_CLUBRIVALS_UNAVAILABLE';
		if (isset($data['error'])) return $data;
		// JL3 rivals team name format: middle or short team name when the team has one, else the full name.
		$presentation = $this->presentation($menuParams);
		$nameFormat = $presentation['rival_name_format'];
		if (in_array($nameFormat, ['middle', 'short'], true)) {
			foreach ($data['opponents'] as &$row) {
				$preferred = trim((string) ($row['opponent_' . $nameFormat . '_name'] ?? ''));
				if ($preferred !== '') $row['opponent_name'] = $preferred;
			}
			unset($row);
		}
		$data['links'] = ['team' => $presentation['rival_link_team'], 'club' => $presentation['rival_link_club'], 'rivals' => $presentation['rival_link_rivals'],
			'programme' => $presentation['rival_link_programme'], 'club_programme' => $presentation['rival_link_club_programme'],
			'progression' => $presentation['rival_link_progression'], 'statistics' => $presentation['rival_link_statistics']];
		$data['link_scope'] = $presentation['rival_link_scope'];
		$data['highlight_favorite'] = $presentation['rival_highlight_favorite'];
		$data['template_project_id'] = (int) $this->getState('template_project_id');
		// Project context of JL3 rivals: favourite teams and the opponents' entries in the linking project.
		$data['favorite_team_ids'] = [];
		$data['project_entries'] = [];
		if ($data['template_project_id'] > 0 && \Joomleague\Component\Joomleague\Site\Service\PublicAccess::projectAllowed(Factory::getContainer()->get(DatabaseInterface::class), $data['template_project_id'])) {
			$db = Factory::getContainer()->get(DatabaseInterface::class);
			$levels = $app->getIdentity()->getAuthorisedViewLevels();
			$data['favorite_team_ids'] = (new \Joomleague\Component\Joomleague\Domain\Service\ProjectFavoriteTeamReader($db))->publicIds($data['template_project_id'], $levels);
			$teamIds = array_values(array_unique(array_filter(array_map(static fn (array $row): int => (int) ($row['opponent_team_id'] ?? 0), $data['opponents']))));
			if ($teamIds !== [] && array_filter(array_slice(self::SWITCHES, 3, 4), static fn (string $key): bool => $presentation[$key]) !== []) {
				$templateProject = $data['template_project_id'];
				$query = $db->getQuery(true)->select(['entry.id', 'entry.team_id'])->from($db->quoteName('#__joomleague_project_entry', 'entry'))
					->where('entry.project_id = :project')->where('entry.published = 1')->whereIn('entry.team_id', $teamIds)
					->bind(':project', $templateProject, \Joomla\Database\ParameterType::INTEGER)->order('entry.id ASC');
				foreach ($db->setQuery($query)->loadObjectList() as $entry) $data['project_entries'][(int) $entry->team_id] ??= (int) $entry->id;
			}
		}
		$search = (string) $this->getState('filter_search');
		if ($search !== '') $data['opponents'] = array_values(array_filter($data['opponents'], static fn (array $row): bool => mb_stripos(implode(' ', [$row['club_name'], $row['opponent_name'], $row['own_team_name']]), $search) !== false));
		$sortingEnabled = (bool) $app->getParams()->get('enable_column_sorting', 1);
		$sort = $sortingEnabled ? (string) $this->getState('list.ordering') : 'opponent';
		$direction = $sortingEnabled ? (string) $this->getState('list.direction') : 'asc';
		if (!in_array($sort, ['opponent', 'played', 'wins', 'draws', 'losses', 'score', 'period'], true)) $sort = 'opponent';
		$this->sortRivals($data['opponents'], $sort, $direction);
		$total = count($data['opponents']);
		$requestedLimit = (int) $this->getState('list.limit');
		$limit = $requestedLimit === 0 ? max(1, min(1000, $total)) : $requestedLimit;
		$start = min((int) $this->getState('list.start'), max(0, (int) (floor(max(0, $total - 1) / $limit) * $limit)));
		$data['opponents'] = array_slice($data['opponents'], $start, $limit);
		$pagination = new Pagination($total, $start, $limit);
		$data['menu_id'] = max(0, $app->getInput()->getInt('Itemid', 0));
		$params = ['option' => 'com_joomleague', 'view' => 'clubrivals', 'club_id' => $clubId, 'filter_team_id' => (int) $this->getState('team_id'), 'filter_opponent_team_id' => (int) $this->getState('opponent_team_id'), 'filter_opponent_club_id' => (int) $this->getState('opponent_club_id'), 'filter_project_id' => (int) $this->getState('project_id'), 'filter_season_id' => (int) $this->getState('season_id'), 'filter_project_type' => (string) $this->getState('project_type'), 'project_id' => (int) $this->getState('template_project_id') ?: null, 'filter_search' => $search, 'limit' => $requestedLimit, 'sort' => $sort, 'direction' => $direction];
		if ($data['menu_id'] > 0) $params['Itemid'] = $data['menu_id'];
		foreach ($params as $key => $value) $pagination->setAdditionalUrlParam($key, $value);
		$data['pagination'] = $pagination;
		$data['pagination_state'] = ['total' => $total, 'start' => $start, 'limit' => $limit, 'requested_limit' => $requestedLimit, 'search' => $search, 'all_capped' => $requestedLimit === 0 && $total > 1000];
		$data['sorting'] = ['enabled' => $sortingEnabled, 'column' => $sort, 'direction' => $direction];
		$dateFormats = ['compact' => 'd.m.Y', 'iso' => 'Y-m-d', 'locale' => ''];
		$dateMode = (string) $menuParams->get('rival_date_format', 'compact');
		$data['date_format'] = $dateFormats[$dateMode] ?? $dateFormats['compact'];
		$data['show_breakdowns'] = (bool) $menuParams->get('show_rival_breakdowns', 1);
		$detail = $data['detail_state'];
		$data['detail_pagination'] = new Pagination($detail['total'], $detail['start'], $detail['limit'], 'detail_');
		foreach ($params + ['start' => $start] as $key => $value) $data['detail_pagination']->setAdditionalUrlParam($key, $value);
		return $data;
	}

	/**
	 * Team balance presentation: the "clubrivals" template of the linking project (JL3 "rivals" settings),
	 * or the template defaults; a menu item choice other than "use project setting" wins.
	 *
	 * @return array<string,string|bool>
	 */
	private function presentation(\Joomla\Registry\Registry $menuParams): array
	{
		$db = Factory::getContainer()->get(DatabaseInterface::class);
		$projectId = (int) $this->getState('template_project_id');
		// Without a public linking project the template defaults apply (full name, no links).
		$config = $projectId > 0 && \Joomleague\Component\Joomleague\Site\Service\PublicAccess::projectAllowed($db, $projectId)
			? (new \Joomleague\Component\Joomleague\Site\Service\ProjectTemplateProvider($db))->resolve($projectId, 'clubrivals') : [];
		$result = [
			'rival_name_format' => in_array($config['rival_name_format'] ?? 'full', ['full', 'middle', 'short'], true) ? (string) $config['rival_name_format'] : 'full',
			'rival_link_scope' => ($config['rival_link_scope'] ?? 'all') === 'favorites' ? 'favorites' : 'all',
		];
		foreach (self::SWITCHES as $key) $result[$key] = (bool) ($config[$key] ?? false);
		$name = (string) $menuParams->get('rival_name_format', '');
		if (in_array($name, ['full', 'middle', 'short'], true)) $result['rival_name_format'] = $name;
		$scope = (string) $menuParams->get('rival_link_scope', '');
		if ($scope === 'all' || $scope === 'favorites') $result['rival_link_scope'] = $scope;
		foreach (self::SWITCHES as $key) {
			$value = (string) $menuParams->get($key, '');
			if ($value === '0' || $value === '1') $result[$key] = $value === '1';
		}

		return $result;
	}

	/** Club of a published team the visitor may see; 0 when there is none. */
	private function teamClub(int $teamId): int
	{
		$db = Factory::getContainer()->get(DatabaseInterface::class);
		$query = $db->getQuery(true)->select('team.club_id')->from($db->quoteName('#__joomleague_team', 'team'))
			->where('team.id = :team')->where('team.published = 1')
			->where(\Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'team'))
			->bind(':team', $teamId, \Joomla\Database\ParameterType::INTEGER);

		return (int) $db->setQuery($query)->loadResult();
	}

	/** @param list<array<string,mixed>> $rivals */
	private function sortRivals(array &$rivals, string $sort, string $direction): void
	{
		usort($rivals, static function (array $left, array $right) use ($sort, $direction): int {
			$comparison = match ($sort) {
				'played', 'wins', 'draws', 'losses' => (int) $left[$sort] <=> (int) $right[$sort],
				'score' => StandingsDecimal::compare(StandingsDecimal::subtract((string) $left['scored'], (string) $left['conceded']), StandingsDecimal::subtract((string) $right['scored'], (string) $right['conceded'])),
				'period' => strcmp((string) ($left['first_match'] ?? ''), (string) ($right['first_match'] ?? '')),
				default => strnatcasecmp((string) ($left['opponent_name'] ?? $left['club_name']), (string) ($right['opponent_name'] ?? $right['club_name'])),
			};
			if ($direction === 'desc') $comparison *= -1;
			return $comparison ?: strnatcasecmp((string) ($left['opponent_name'] ?? $left['club_name']), (string) ($right['opponent_name'] ?? $right['club_name']))
				?: ((int) $left['team_id'] <=> (int) $right['team_id'])
				?: ((int) $left['opponent_team_id'] <=> (int) $right['opponent_team_id'])
				?: ((int) $left['club_id'] <=> (int) $right['club_id']);
		});
	}
}
