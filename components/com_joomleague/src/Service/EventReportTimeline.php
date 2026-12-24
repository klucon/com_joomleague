<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Service;

defined('_JEXEC') or die;

use Joomleague\Component\Joomleague\Administrator\Service\ExactDecimal;

/** Merge public records only where phase and clock values are comparable. */
final class EventReportTimeline
{
	/** @return list<array<string,mixed>> */
	public static function groups(array $events, array $changes, bool $descending = false): array
	{
		$groups = [];
		$factors = ['hour' => '3600', 'minute' => '60', 'second' => '1', 'millisecond' => '0.001'];
		foreach (['event' => $events, 'change' => $changes] as $kind => $records) {
			foreach ($records as $record) {
				$unit = (string) ($record->clock_unit ?? '');
				$value = $record->clock_value ?? null;
				$clock = null;
				$basis = 'unplaced';
				if ($value !== null && preg_match('/^\d{1,30}(?:\.\d{1,9})?$/D', (string) $value) === 1 && $unit !== '') {
					$clock = isset($factors[$unit]) ? ExactDecimal::multiply((string) $value, $factors[$unit]) : (string) $value;
					$basis = isset($factors[$unit]) ? 'duration' : 'unit:' . $unit;
				}
				$phase = (string) ($record->phase_code ?? '');
				$sequence = (int) ($record->phase_sequence ?? 0);
				$key = json_encode([$phase, $sequence, $basis], JSON_THROW_ON_ERROR);
				$groups[$key] ??= ['phase_code' => $phase, 'phase_sequence' => $sequence, 'basis' => $basis, 'items' => []];
				$groups[$key]['items'][] = ['kind' => $kind, 'record' => $record, 'clock' => $clock];
			}
		}
		foreach ($groups as &$group) {
			// Equal or missing clocks retain input order; independent source sequences
			// cannot prove which of two simultaneous records happened first.
			usort($group['items'], static fn (array $a, array $b): int => $a['clock'] === null || $b['clock'] === null
				? 0 : ($descending ? -1 : 1) * ExactDecimal::compare($a['clock'], $b['clock']));
		}
		unset($group);
		// Phase groups retain first appearance; no sport-specific phase order is guessed.
		return array_values($groups);
	}
}
