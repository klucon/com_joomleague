<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Service;

defined('_JEXEC') or die;

final class PairedScoreSeparator
{
	public static function symbol(mixed $setting): string
	{
		return match ($setting) {
			'hyphen' => '-',
			'en_dash' => "\u{2013}",
			default => ':',
		};
	}
}
