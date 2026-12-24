<?php
declare(strict_types=1);
namespace Joomleague\Component\Joomleague\Site\Service;
defined('_JEXEC') or die;

final class EventReportScoreVisibility
{
	/**
	 * Running-score presentation computed from the stored increments; the official score tree is never changed.
	 * Applies to roots flagged as cumulative, or to every root when the template asks for running scores, which then
	 * also show extra time as the score after extra time.
	 */
	public static function displayValues(array $visible, array $values, bool $running = false): array
	{
		$roots = [];
		$children = [];
		foreach ($visible as $segment) {
			if ($segment->parent_id === null
				&& ($running || ($segment->metadata['period_display_basis'] ?? '') === 'cumulative')) {
				$roots[(int) $segment->id] = true;
			}
		}
		if (!$roots) return $values;
		foreach ($visible as $segment) {
			if ($segment->parent_id === null) continue;
			$children[(int) $segment->parent_id][$segment->level_code][] = $segment;
		}
		$display = $values;
		foreach (array_keys($roots) as $root) {
			$base = array_fill_keys(array_keys($values[$root] ?? []), '0');
			$totals = self::accumulate($children[$root]['period'] ?? [], $values, $base, $display);
			if ($totals === null) return $values;
			if (!$running) continue;
			$extra = $children[$root]['extra_time'] ?? [];
			usort($extra, static fn($a, $b) => (int) $a->sequence_number <=> (int) $b->sequence_number);
			foreach ($extra as $segment) {
				$id = (int) $segment->id;
				$after = self::add($totals, $values[$id] ?? [], $display, $id);
				if ($after === null || self::accumulate($children[$id]['period'] ?? [], $values, $totals, $display) === null) {
					return $values;
				}
				$totals = $after;
			}
		}
		return $display;
	}

	/** Adds the periods in sequence order (1..n without gaps) to the base; null when the data is incomplete. */
	private static function accumulate(array $periods, array $values, array $base, array &$display): ?array
	{
		$ordered = [];
		foreach ($periods as $segment) {
			$number = (int) $segment->sequence_number;
			if (isset($ordered[$number])) return null;
			$ordered[$number] = (int) $segment->id;
		}
		ksort($ordered);
		$expected = 1;
		foreach ($ordered as $number => $id) {
			if ($number !== $expected++) return null;
			$base = self::add($base, $values[$id] ?? [], $display, $id);
			if ($base === null) return null;
		}
		return $base;
	}

	private static function add(array $base, array $increments, array &$display, int $id): ?array
	{
		if (count($increments) !== count($base)) return null;
		foreach ($base as $participant => $previous) {
			$value = $increments[$participant] ?? null;
			if (!isset($value->numeric_value)) return null;
			try {
				$base[$participant] = \Joomleague\Component\Joomleague\Administrator\Service\MatchResultDecimal::sum(
					[$previous, (string) $value->numeric_value]
				);
			} catch (\InvalidArgumentException) {
				return null;
			}
			$copy = clone $value;
			$copy->numeric_value = $base[$participant];
			$display[$id][$participant] = $copy;
		}
		return $base;
	}

	/** Filter for presentation only; leave the score tree and official result intact. */
	public static function segments(array $segments, array $config): array
	{
		if (!($config['show_result'] ?? true)) return [];

		$hiddenLevels = [];
		if (!($config['show_extra_time_score'] ?? true)) $hiddenLevels['extra_time'] = true;
		if (!($config['show_shootout_score'] ?? true)) $hiddenLevels['shootout'] = true;
		$periodDisplay = $config['regulation_period_display'] ?? 'periods_all';
		$restrictPeriods = in_array($periodDisplay, ['periods_hidden', 'period_one'], true);
		if ($hiddenLevels === [] && !$restrictPeriods) return $segments;

		$roots = [];
		if ($restrictPeriods) {
			foreach ($segments as $segment) {
				if ($segment->parent_id === null) $roots[(int) $segment->id] = true;
			}
		}

		$children = [];
		$pending = [];
		foreach ($segments as $segment) {
			$id = (int) $segment->id;
			if (isset($hiddenLevels[$segment->level_code])) $pending[] = $id;
			if ($restrictPeriods && $segment->level_code === 'period' && isset($roots[(int) $segment->parent_id])
				&& ($periodDisplay === 'periods_hidden' || (int) $segment->sequence_number !== 1)) $pending[] = $id;
			if ($segment->parent_id !== null) $children[(int) $segment->parent_id][] = $id;
		}

		$hidden = [];
		while ($pending !== []) {
			$id = array_pop($pending);
			if (isset($hidden[$id])) continue;
			$hidden[$id] = true;
			foreach ($children[$id] ?? [] as $child) $pending[] = $child;
		}

		return array_values(array_filter($segments, static fn (object $segment): bool => !isset($hidden[(int) $segment->id])));
	}
}
