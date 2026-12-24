<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Service;

defined('_JEXEC') or die;

use DateTimeZone;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

final class ProgrammePresentation
{
	public static function timezone(?string ...$candidates): DateTimeZone
	{
		foreach ($candidates as $candidate) {
			if ($candidate === null || $candidate === '') continue;
			try {
				return new DateTimeZone($candidate);
			} catch (\Exception) {
				// Old or invalid identifiers must not make the entire schedule unavailable.
			}
		}

		return new DateTimeZone('UTC');
	}

	/** @return array{key:string,label:string,text:string} */
	public static function date(?string $utc, DateTimeZone $zone, array $config, string $timeFormat): array
	{
		if ($utc === null || $utc === '') {
			return ['key' => '', 'label' => '', 'text' => ($config['programme_show_date'] || $config['programme_show_time'])
				? Text::_('COM_JOOMLEAGUE_RESULTS_DATE_PENDING') : ''];
		}

		$date = Factory::getDate($utc, 'UTC');
		$date->setTimezone($zone);
		$label = $date->format(Text::_('DATE_FORMAT_LC4'), true);
		$time = $config['programme_show_time'] ? $date->format($timeFormat, true) : '';

		return ['key' => $date->format('Y-m-d', true, false), 'label' => $label,
			'text' => implode(' ', array_filter([$config['programme_show_date'] ? $label : '', $time], 'strlen'))];
	}
}
