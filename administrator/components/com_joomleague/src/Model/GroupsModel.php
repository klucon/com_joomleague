<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomleague\Component\Joomleague\Administrator\Service\MatchProjectResolver;
use Joomleague\Component\Joomleague\Administrator\Service\ProjectGroupRepository;

final class GroupsModel extends BaseDatabaseModel
{
	public function authorisedProject(int $stageId, int $requestedProjectId = 0): int
	{
		$projectId = (new MatchProjectResolver($this->getDatabase()))->resolveProjectIdFromStage($stageId);
		if ($projectId < 1 || ($requestedProjectId !== 0 && $requestedProjectId !== $projectId)
			|| !Factory::getApplication()->getIdentity()->authorise('joomleague.project.edit.schedule', 'com_joomleague.project.' . $projectId)) {
			throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}
		return $projectId;
	}

	public function page(int $stageId, int $groupId, int $requestedProjectId = 0): array
	{
		$projectId = $this->authorisedProject($stageId, $requestedProjectId);
		$repository = new ProjectGroupRepository($this->getDatabase());
		try {
			$stage = $repository->stage($projectId, $stageId);
			$group = $groupId > 0 ? $repository->get($projectId, $stageId, $groupId) : (object) [
				'id' => 0, 'parent_id' => null, 'name' => '', 'alias' => '', 'code' => '',
				'picture' => '', 'description' => '', 'short_name' => '', 'match_policy' => 'within_group', 'membership_policy' => 'include_descendants', 'results_policy' => null, 'results_membership_policy' => null, 'published' => 1, 'ordering' => 0,
			];
			return [
				'projectId' => $projectId, 'stage' => $stage, 'group' => $group,
				'groups' => $repository->all($projectId, $stageId, false),
				'entries' => $repository->eligibleEntries($projectId, $stageId),
				'memberIds' => $groupId > 0 ? $repository->memberIds($projectId, $stageId, $groupId) : [],
			];
		} catch (\Throwable $error) {
			throw new \RuntimeException(Text::_('COM_JOOMLEAGUE_GROUPS_LOAD_FAILED'), 404);
		}
	}

	public function saveGroup(int $stageId, array $data, int $requestedProjectId = 0): int
	{
		$projectId = $this->authorisedProject($stageId, $requestedProjectId);
		$repository = new ProjectGroupRepository($this->getDatabase());
		if ((int) ($data['id'] ?? 0) > 0) {
			$repository->get($projectId, $stageId, (int) $data['id']);
		}
		return $repository->save($projectId, $stageId, $data, (int) Factory::getApplication()->getIdentity()->id);
	}
}
