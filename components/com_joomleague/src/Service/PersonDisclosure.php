<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Service;

defined('_JEXEC') or die;

/** Redacts public model data before layouts or structured data can consume it. */
final class PersonDisclosure
{
	/** Project policies can restrict, but never widen, the global disclosure. */
	public static function restrict(mixed $birthMode, mixed $height, mixed $weight, array $projects): array
	{
		$modes = ['hidden', 'year', 'age', 'full', 'full_age'];
		$mode = in_array($birthMode, $modes, true) ? $birthMode : 'hidden';
		$showHeight = in_array($height, [true, 1, '1'], true);
		$showWeight = in_array($weight, [true, 1, '1'], true);
		foreach ($projects as $project) {
			$next = $project['person_birth_mode'] ?? 'inherit';
			if ($next !== 'inherit') {
				if (!in_array($next, $modes, true) || $next === 'hidden' || $mode === 'hidden') $mode = 'hidden';
				elseif (in_array($mode, ['full', 'full_age'], true)) {
					$mode = in_array($next, ['full', 'full_age'], true)
						? (($mode === 'full_age' || $next === 'full_age') ? 'full_age' : 'full') : $next;
				} elseif (!in_array($next, ['full', 'full_age'], true) && $next !== $mode) $mode = 'hidden';
			}
			$showHeight = $showHeight && in_array($project['person_height'] ?? 'inherit', ['inherit', 'show'], true);
			$showWeight = $showWeight && in_array($project['person_weight'] ?? 'inherit', ['inherit', 'show'], true);
		}
		return [$mode, $showHeight, $showWeight];
	}

	public static function apply(object $person, mixed $birthMode, mixed $height, mixed $weight, ?\DateTimeImmutable $today = null): object
	{
		$public = clone $person;
		$public->birth_year = null;
		$public->birth_age = null;
		$birth = self::date($person->birth_date ?? null);
		if ($birthMode === 'year' && $birth !== null) {
			$public->birth_year = $birth->format('Y');
		}
		if (in_array($birthMode, ['age', 'full_age'], true) && $birth !== null) {
			$death = $person->death_date ?? null;
			$reference = ($death === null || $death === '' || $death === '0000-00-00')
				? self::date(($today ?? new \DateTimeImmutable('today', new \DateTimeZone('UTC')))->format('Y-m-d'))
				: self::date($death);
			if ($reference !== null && $reference >= $birth) {
				$public->birth_age = $birth->diff($reference)->y;
			}
		}
		if ($birth === null || !in_array($birthMode, ['full', 'full_age'], true)) $public->birth_date = null;
		if (!in_array($height, [true, 1, '1'], true)) $public->height_cm = null;
		if (!in_array($weight, [true, 1, '1'], true)) $public->weight_kg = null;
		return $public;
	}

	private static function date(mixed $value): ?\DateTimeImmutable
	{
		if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
			|| !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) return null;
		return \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC')) ?: null;
	}
}
