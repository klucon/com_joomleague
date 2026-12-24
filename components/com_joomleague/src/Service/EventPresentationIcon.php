<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Service;

defined('_JEXEC') or die;

/** Presentation only: never infer sporting meaning from names or legacy images. */
final class EventPresentationIcon
{
	public static function forEvent(array $profile, string $eventCode): string
	{
		foreach ($profile['event_types'] ?? [] as $event) {
			if (!is_array($event) || ($event['code'] ?? null) !== $eventCode) continue;
			if (in_array($event['leads_to_suspension'] ?? null, [true, 1], true)) return 'fa-triangle-exclamation';
			if (($event['affects_score'] ?? false) === true) return 'fa-bullseye';
			if (in_array($event['requires_second_person'] ?? null, [true, 1], true)) return 'fa-user-group';
			return 'fa-circle-info';
		}
		return 'fa-circle-info';
	}
}
