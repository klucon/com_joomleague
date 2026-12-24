<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Service;

use Joomleague\Component\Joomleague\Domain\Service\DecimalDisplayFormatter;

defined('_JEXEC') or die;

final class PlayerHistoryMetricDisplay
{
	/** @return array<string,string> */
	public static function visibleValues(array $metrics, bool $showZero): array
	{
		$result = [];
		foreach ($metrics as $code => $value) {
			if (!is_string($value) && !is_int($value) && !is_float($value)) continue;
			$formatted = DecimalDisplayFormatter::format($value);
			if ($formatted !== '' && ($showZero || $formatted !== '0')) $result[$code] = $formatted;
		}
		return $result;
	}
}
