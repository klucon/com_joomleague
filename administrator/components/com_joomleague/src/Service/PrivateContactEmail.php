<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Administrator\Service;

defined('_JEXEC') or die;

final class PrivateContactEmail
{
	public const TABLES = ['#__joomleague_club', '#__joomleague_person'];

	public static function validated(mixed $value): ?string
	{
		if ($value === null || $value === '') return null;
		if (!is_string($value) || strlen($value) > 254 || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
			throw new \InvalidArgumentException('COM_JOOMLEAGUE_ERROR_PRIVATE_CONTACT_EMAIL_INVALID');
		}
		return $value;
	}
}
