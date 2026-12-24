<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Administrator\View\Groups;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

final class HtmlView extends BaseHtmlView
{
	public array $context = [];

	public function display($tpl = null): void
	{
		$input = Factory::getApplication()->getInput();
		$this->context = $this->getModel()->page($input->getInt('stage_id'), max(0, $input->getInt('group_id')), $input->getInt('project_id'));
		ToolbarHelper::title(Text::_('COM_JOOMLEAGUE_GROUPS_TITLE'), 'users');
		ToolbarHelper::apply('groups.save');
		ToolbarHelper::link('index.php?option=com_joomleague&view=stages&project_id=' . $this->context['projectId'], 'JTOOLBAR_CLOSE', 'cancel');
		parent::display($tpl);
	}
}
