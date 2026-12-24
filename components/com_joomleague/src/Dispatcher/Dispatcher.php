<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Dispatcher;

defined('_JEXEC') or die;

use Joomla\CMS\Dispatcher\ComponentDispatcher;

final class Dispatcher extends ComponentDispatcher
{
	public function dispatch()
	{
		if ($this->app->isClient('site')
			&& $this->app->get('offline')
			&& !$this->app->getIdentity()->authorise('core.login.offline')) {
			// Download controllers can close the application before Joomla renders its offline template.
			$this->app->setHeader('Cache-Control', 'private, no-store, max-age=0', true);
			$this->app->setHeader('Status', '503 Service Temporarily Unavailable', true);

			// Leave rendering to Joomla; no controller may read or emit component data.
			return;
		}

		parent::dispatch();
	}
}
