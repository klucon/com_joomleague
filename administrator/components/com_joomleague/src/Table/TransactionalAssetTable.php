<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Administrator\Table;

defined('_JEXEC') or die;

use Joomla\CMS\Table\Asset;

/** Asset writes inside a transaction owned by the caller, without implicit commits. */
final class TransactionalAssetTable extends Asset
{
	protected function _lock()
	{
		$db = $this->getDatabase();
		if ($db->getServerType() === 'postgresql') {
			$db->setQuery('LOCK TABLE ' . $db->quoteName($this->_tbl) . ' IN ACCESS EXCLUSIVE MODE')->execute();
		} else {
			$db->setQuery('SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName($this->_tbl)
				. ' ORDER BY ' . $db->quoteName('id') . ' FOR UPDATE')->loadColumn();
		}
		$this->_locked = true;
		return true;
	}

	protected function _unlock()
	{
		// Locks remain held until the caller commits or rolls back.
		$this->_locked = false;
		return true;
	}
}
