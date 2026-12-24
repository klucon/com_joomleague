<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Domain\Service;

defined('_JEXEC') or die;

use DateTimeImmutable;

final class ProgrammeDateWindow
{
	/** @return array{DateTimeImmutable,DateTimeImmutable}|null */
	public static function bounds(array $config, DateTimeImmutable $now, ?string $projectStart): ?array
	{
		$mode = $config['programme_date_window'];
		if ($mode === 'unlimited') return null;

		$today = $now->setTime(0, 0);
		$upper = $today->modify('+' . ((int) $config['programme_days_after'] + 1) . ' days');
		if ($mode === 'project_start' && $projectStart === null) return [$upper, $upper];
		$lower = $mode === 'project_start'
			? new DateTimeImmutable($projectStart, $today->getTimezone())
			: $today->modify('-' . (int) $config['programme_days_before'] . ' days');

		return [$lower, $upper];
	}
}
