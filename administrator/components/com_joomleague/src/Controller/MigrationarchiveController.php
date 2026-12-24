<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Administrator\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use RuntimeException;

/** Resolve or reopen migration tasks; converted data are never changed here. */
final class MigrationarchiveController extends BaseController
{
	public function resolve(): void
	{
		$this->change('resolved', 'COM_JOOMLEAGUE_MIGRATIONARCHIVE_RESOLVED_OK');
	}

	public function reopen(): void
	{
		$this->change('open', 'COM_JOOMLEAGUE_MIGRATIONARCHIVE_REOPENED_OK');
	}

	private function change(string $state, string $message): void
	{
		Session::checkToken() or jexit(Text::_('JINVALID_TOKEN'));

		if (!$this->app->getIdentity()->authorise('core.edit', 'com_joomleague')) {
			throw new RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		$tab = $this->input->post->getCmd('tab', 'open');
		$tab = in_array($tab, ['open', 'resolved'], true) ? $tab : 'open';

		try {
			$this->getModel('Migrationarchive')->setIssueState(
				$this->input->post->getInt('id', 0),
				$state,
				(string) $this->input->post->getString('note', '')
			);
			$this->app->enqueueMessage(Text::_($message));
		} catch (RuntimeException $exception) {
			$this->app->enqueueMessage(Text::_($exception->getMessage()), 'error');
		}

		$this->setRedirect(Route::_('index.php?option=com_joomleague&view=migrationarchive&tab=' . $tab, false));
	}
}
