<?php

/**
 * @package     Klucon.JoomLeague
 * @author      Ondřej Klučka <info@klucon.cz>
 * @copyright   (C) 2026 Ondřej Klučka
 * @license     GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Service;

defined('_JEXEC') or die;

/**
 * Whether a match is running now, computed from its start and the match structure of the sport (JL3 mark_now_playing).
 *
 * Timed periods give the period or break and the match minute; other structures only tell that the match runs, using
 * the match or default duration. Stoppage time is not known in advance and is not added, as in JL3.
 */
final class LiveMatchClock
{
	/**
	 * @param array<string,mixed> $structure profile match structure
	 * @return array{phase:string,part:int,minute:int}|null
	 */
	public static function state(?string $startUtc, array $structure, ?int $durationMinutes, \DateTimeImmutable $now): ?array
	{
		if ($startUtc === null || $startUtc === '') {
			return null;
		}
		try {
			$start = new \DateTimeImmutable($startUtc, new \DateTimeZone('UTC'));
		} catch (\Exception) {
			return null;
		}
		$elapsed = intdiv($now->getTimestamp() - $start->getTimestamp(), 60);
		if ($now < $start) {
			return null;
		}
		$count = (int) ($structure['period_count'] ?? 0);
		$length = (int) ($structure['period_length_minutes'] ?? 0);
		if (($structure['type'] ?? 'timed_periods') === 'timed_periods' && $count > 0 && $length > 0) {
			$breaks = [];
			foreach ($structure['breaks'] ?? [] as $break) {
				$after = (int) ($break['after_period'] ?? 0);
				if ($after > 0 && $after < $count) {
					$breaks[$after] = ($breaks[$after] ?? 0) + max(0, (int) ($break['length_minutes'] ?? 0));
				}
			}
			$partStart = 0;
			$breaksBefore = 0;
			for ($part = 1; $part <= $count; $part++) {
				$partEnd = $partStart + $length;
				if ($elapsed <= $partEnd) {
					return ['phase' => 'period', 'part' => $part, 'minute' => $elapsed + 1 - $breaksBefore];
				}
				$pause = $breaks[$part] ?? 0;
				if ($part < $count && $elapsed < $partEnd + $pause) {
					return ['phase' => 'break', 'part' => $part, 'minute' => 0];
				}
				$breaksBefore += $pause;
				$partStart = $partEnd + $pause;
			}
			return null;
		}
		$total = (int) ($durationMinutes ?: ($structure['default_match_duration_minutes'] ?? 0));
		return $total > 0 && $elapsed <= $total ? ['phase' => 'running', 'part' => 0, 'minute' => $elapsed + 1] : null;
	}
}
