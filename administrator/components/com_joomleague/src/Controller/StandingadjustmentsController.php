<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Administrator\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\MVC\Controller\AdminController;

final class StandingadjustmentsController extends AdminController
{
	use ListScopeRedirect;

	protected const LIST_SCOPE = ['project_id', 'stage_id'];

	protected $text_prefix = 'COM_JOOMLEAGUE_STANDING_ADJUSTMENTS';
	public function getModel($name = 'Standingadjustment', $prefix = 'Administrator', $config = ['ignore_request' => true]) { return parent::getModel($name, $prefix, $config); }
}
