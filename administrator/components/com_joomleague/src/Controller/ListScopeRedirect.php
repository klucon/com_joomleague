<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Administrator\Controller;

defined('_JEXEC') or die;

/**
 * Keeps the parent record (project, stage, round, participant) in the URL after
 * list actions such as publish, unpublish, check-in and reorder. Without it Joomla
 * returns to the bare list view and project-specific lists lose their context.
 *
 * The using controller declares the request keys in LIST_SCOPE.
 */
trait ListScopeRedirect
{
	protected function getRedirectToListAppend()
	{
		$append = (string) parent::getRedirectToListAppend();

		foreach (static::LIST_SCOPE as $key)
		{
			$value = $this->input->getInt($key);

			if ($value > 0)
			{
				$append .= '&' . $key . '=' . $value;
			}
		}

		return $append;
	}
}
