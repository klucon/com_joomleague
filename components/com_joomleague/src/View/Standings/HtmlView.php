<?php

declare(strict_types=1);

/**
 * @package     Joomleague.Site
 * @subpackage  com_joomleague
 *
 * @copyright   (C) 2026 Ondřej Klučka (https://klucon.cz). All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomleague\Component\Joomleague\Site\View\Standings;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomleague\Component\Joomleague\Site\Service\ProjectTemplateProvider;
use Joomleague\Component\Joomleague\Site\Service\RankingColumnFilter;
use Joomleague\Component\Joomleague\Site\Service\StandingsPresentationSort;
use Joomleague\Component\Joomleague\Site\Service\SeoMetadata;
use Joomleague\Component\Joomleague\Site\Service\PublicViewGuard;

final class HtmlView extends BaseHtmlView
{
	/** @var array<string,mixed> */
	public array $standings = [];
	/** @var array<string,mixed> */
	public array $templateConfig = [];

	public function display($tpl = null): void
	{
		$this->standings = $this->getModel()->getStandings();
		PublicViewGuard::requireItem($this->standings, 'project');
		if (isset($this->standings['rows'])) {
			$provider = new ProjectTemplateProvider(Factory::getContainer()->get(DatabaseInterface::class));
			$projectId = (int) $this->standings['project']->id;
			$code = $provider->supports($projectId, 'ranking') ? 'ranking' : ($provider->supports($projectId, 'race_results') ? 'race_results' : null);
			$this->templateConfig = $code === null ? [] : $provider->resolve($projectId, $code);
			if (($this->templateConfig['participant_navigation_scope'] ?? 'none') !== 'none') {
				$this->getDocument()->getWebAssetManager()->registerAndUseStyle('com_joomleague.participant-navigation-icons', 'system/joomla-fontawesome.min.css');
			}
			if ($code !== null) {
				$menuMetrics = Factory::getApplication()->getParams()->get('metric_codes', []);
				if ($menuMetrics !== [] && $menuMetrics !== '') {
					// The model already applied the more specific menu selection.
					$this->templateConfig['ordered_metric_codes'] = '';
					$this->templateConfig['ordered_metric_labels'] = '';
				}
				$this->standings['columns'] = (new RankingColumnFilter())->apply($this->standings['columns'], $this->templateConfig, $this->standings['metric_definitions'] ?? []);
				if (!empty($this->templateConfig['sort_columns']) && ($this->templateConfig['show_table'] ?? true)) {
					$input = Factory::getApplication()->getInput();
					$sort = (new StandingsPresentationSort())->apply(
						$this->standings['rows'],
						$this->standings['columns'],
						$this->standings['participant_labels'],
						$input->getCmd('table_sort', 'rank'),
						$input->getCmd('table_direction', 'asc'),
					);
					$this->standings['rows'] = $sort['rows'];
					$this->standings['table_sort'] = ['key' => $sort['key'], 'direction' => $sort['direction'], 'item_id' => $input->getInt('Itemid', 0)];
				}
				if (($this->standings['recent_results_position'] ?? 0) > 0) {
					$label = (string) ($this->templateConfig['recent_results_label'] ?? '');
					$column = ['type' => 'recent_results', 'code' => 'recent_results'];
					if ($label !== '') $column['custom_label'] = $label;
					array_splice($this->standings['columns'], $this->standings['recent_results_position'] - 1, 0, [$column]);
				}
			}
			if ($code === 'race_results') {
				$scopes = $this->standings['available_scopes'];
				if (!($this->templateConfig['show_categories'] ?? true)) {
					$scopes = array_values(array_diff($scopes, ['category']));
				}
				if (!($this->templateConfig['show_team'] ?? true)) {
					$scopes = array_values(array_diff($scopes, ['team']));
				}
				$this->standings['available_scopes'] = $scopes;
			}
		}

		$title = isset($this->standings['project'])
			? Text::sprintf('COM_JOOMLEAGUE_STANDINGS_PAGE_TITLE', $this->standings['project']->name)
			: Text::_('COM_JOOMLEAGUE_STANDINGS_VIEW_TITLE');

		if (isset($this->standings['project'])) {
			$project = $this->standings['project'];
			$this->standings['page_heading'] = (string) $project->name;
			$format = $this->templateConfig['standings_heading_format'] ?? 'standings_native';
			if ($format !== 'standings_native') {
				$projectLabel = (string) $project->name;
				if (!empty($this->standings['group']->name)) {
					$projectLabel .= ' - ' . $this->standings['group']->name;
				}
				$competition = (string) ($project->competition_name ?? '');
				$season = (string) ($project->season_name ?? '');
				$parts = match ($format) {
					'standings_project' => [$projectLabel],
					'standings_project_competition' => [$projectLabel, $competition],
					'standings_project_competition_season' => [$projectLabel, $competition, $season],
					'standings_project_season' => [$projectLabel, $season],
					'standings_competition' => [$competition],
					'standings_competition_season' => [$competition, $season],
					'standings_season' => [$season],
					default => [],
				};
				$context = implode(' | ', array_filter($parts, static fn (string $part): bool => $part !== ''));
				$title = Text::_('COM_JOOMLEAGUE_STANDINGS_VIEW_TITLE') . ($context !== '' ? ': ' . $context : '');
				$this->standings['page_heading'] = $title;
			}
			$input = Factory::getApplication()->getInput();
			$route = 'index.php?option=com_joomleague&view=standings&project_id=' . (int) $project->id;
			$stageId = $input->getInt('stage_id', 0);
			$scope = $input->getCmd('scope', '');
			if ($stageId > 0) $route .= '&stage_id=' . $stageId;
			if (!empty($this->standings['group'])) $route .= '&group_id=' . (int) $this->standings['group']->id;
			if ($scope !== '') $route .= '&scope=' . rawurlencode($scope);
			if (($this->standings['through_round_id'] ?? 0) > 0) {
				$route .= '&through_round_id=' . (int) $this->standings['through_round_id'];
				if ($this->standings['from_round_id'] > 0) $route .= '&from_round_id=' . (int) $this->standings['from_round_id'];
			}
			(new SeoMetadata())->apply($this->getDocument(), $title, Route::_($route, false, Route::TLS_IGNORE, true), Text::sprintf('COM_JOOMLEAGUE_STANDINGS_META_DESCRIPTION', $project->name));
		} else {
			$this->getDocument()->setTitle($title);
		}

		parent::display($tpl);
	}

}
