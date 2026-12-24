<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Administrator\Table;

use Joomla\CMS\Language\Text;
use Joomleague\Component\Joomleague\Administrator\Service\PrivateContactEmail;

defined('_JEXEC') or die;

trait PrivateContactEmailStorage
{
	private bool $clearContactEmail = false;

	public function bind($data, $ignore = [])
	{
		$previous = $this->contact_email ?? null;
		$bound = parent::bind($data, $ignore);
		$this->clearContactEmail = $bound && $previous !== null
			&& in_array($this->contact_email ?? null, ['', null], true);
		return $bound;
	}

	public function store($updateNulls = false)
	{
		// Joomla skips NULL updates unless explicitly requested.
		$stored = parent::store($updateNulls || $this->clearContactEmail);
		if ($stored) $this->clearContactEmail = false;
		return $stored;
	}

	private function checkPrivateContactEmail(): bool
	{
		try {
			$this->contact_email = PrivateContactEmail::validated($this->contact_email ?? null);
		} catch (\InvalidArgumentException $error) {
			$this->setError(Text::_($error->getMessage()));
			return false;
		}
		return true;
	}
}
