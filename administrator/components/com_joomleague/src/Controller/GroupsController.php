<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Administrator\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

final class GroupsController extends BaseController
{
	public function save(): void
	{
		if (strtoupper($this->input->getMethod()) !== 'POST') {
			throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 405);
		}
		Session::checkToken('post') or jexit(Text::_('JINVALID_TOKEN'));
		$post = $this->input->post;
		$stageId = $post->getInt('stage_id');
		$model = $this->getModel('Groups');
		$projectId = $model->authorisedProject($stageId, $post->getInt('project_id'));
		$data = ['id' => $post->get('id', 0, 'RAW'), 'parent_id' => $post->get('parent_id', null, 'RAW')];
		foreach (['name', 'short_name', 'alias', 'code', 'picture', 'description', 'match_policy', 'membership_policy', 'results_policy', 'results_membership_policy'] as $field) {
			$data[$field] = $post->get($field, '', 'RAW');
		}
		$data['published'] = $post->get('published', 0, 'RAW');
		$data['ordering'] = $post->get('ordering', 0, 'RAW');
		$data['entry_ids'] = $post->get('entry_ids', [], 'array');
		$groupId = max(0, (int) $data['id']);
		try {
			$groupId = $model->saveGroup($stageId, $data, $projectId);
			$this->setMessage(Text::_('COM_JOOMLEAGUE_GROUPS_SAVED'));
		} catch (\Throwable $error) {
			$this->setMessage(Text::_('COM_JOOMLEAGUE_GROUPS_SAVE_FAILED'), 'error');
		}
		$this->setRedirect(Route::_('index.php?option=com_joomleague&view=groups&stage_id=' . $stageId . '&project_id=' . $projectId . '&group_id=' . $groupId, false));
	}
}
