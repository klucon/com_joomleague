<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\DatabaseInterface;
use Joomleague\Component\Joomleague\Domain\Service\ProjectFavoriteTeamReader;
use Joomleague\Component\Joomleague\Domain\Service\ResultMatrixReader;
use Joomleague\Component\Joomleague\Site\Service\ProjectTemplateProvider;
use Joomleague\Component\Joomleague\Site\Service\PublicAccess;

final class ResultmatrixModel extends BaseDatabaseModel
{
	protected function populateState($ordering = null, $direction = null): void
	{
		$input = Factory::getApplication()->getInput();
		$this->setState('project_id', $input->getInt('project_id', 0));
		$stageId = $input->getInt('stage_id', 0);
		$this->setState('stage_id', $stageId > 0 ? $stageId : null);
	}

	/** @return array<string,mixed> */
	public function getMatrix(): array
	{
		$projectId = (int) $this->getState('project_id');
		if ($projectId < 1) return ['error' => 'COM_JOOMLEAGUE_RESULTMATRIX_NO_PROJECT'];
		Factory::getApplication()->bootComponent('com_joomleague');
		try {
			$db = Factory::getContainer()->get(DatabaseInterface::class);
			if (!PublicAccess::projectAllowed($db, $projectId)) return ['error' => 'COM_JOOMLEAGUE_RESULTMATRIX_UNAVAILABLE'];
			try {
				$presentation = (new ProjectTemplateProvider($db))->resolve($projectId, 'resultmatrix');
			} catch (\InvalidArgumentException) {
				// Classification projects have no matrix presentation contract.
				$presentation = [];
			}
			$viewLevels = Factory::getApplication()->getIdentity()->getAuthorisedViewLevels();
			$favorites = ($presentation['matrix_highlight_favorite'] ?? 'none') !== 'none'
				? (new ProjectFavoriteTeamReader($db))->publicIds($projectId, $viewLevels) : [];
			return (new ResultMatrixReader($db))->forProject(
				$projectId,
				$this->getState('stage_id'),
				$viewLevels,
				$presentation['matrix_show_programme'] ?? false
			) + ['presentation' => $presentation, 'favorite_team_ids' => $favorites];
		} catch (\Throwable) {
			return ['error' => 'COM_JOOMLEAGUE_RESULTMATRIX_UNAVAILABLE'];
		}
	}
}
