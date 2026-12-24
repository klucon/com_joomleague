<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\DatabaseInterface;
use Joomleague\Component\Joomleague\Domain\Service\ParticipantStatisticReader;

final class ParticipantstatsModel extends BaseDatabaseModel
{
	protected function populateState($ordering = null, $direction = null): void
	{
		$input = Factory::getApplication()->getInput();
		$this->setState('project_id', $input->getInt('project_id', 0));
		$this->setState('entry_id', $input->getInt('entry_id', 0));
	}

	/** @return array<string,mixed> */
	public function getStatistics(): array
	{
		$projectId = (int) $this->getState('project_id'); $entryId = (int) $this->getState('entry_id');
		if ($projectId < 1 || $entryId < 1) return ['error' => 'COM_JOOMLEAGUE_PARTICIPANTSTATS_NOT_CONFIGURED'];
		Factory::getApplication()->bootComponent('com_joomleague');
		try {
			$db = Factory::getContainer()->get(DatabaseInterface::class);
			$levels = Factory::getApplication()->getIdentity()->getAuthorisedViewLevels();
			$data = (new ParticipantStatisticReader($db))->forEntry($projectId, $entryId, $levels);
			if (isset($data['error'])) return $data;
			return $data + ['presentation' => (new \Joomleague\Component\Joomleague\Site\Service\ProjectTemplateProvider($db))->resolve($projectId, 'participantstats'),
				'results' => (new \Joomleague\Component\Joomleague\Site\Service\ResultStatistics($db))->forEntry($projectId, $entryId, $levels)];
		} catch (\Throwable) {
			return ['error' => 'COM_JOOMLEAGUE_PARTICIPANTSTATS_UNAVAILABLE'];
		}
	}
}
