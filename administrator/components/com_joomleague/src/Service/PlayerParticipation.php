<?php
declare(strict_types=1);
namespace Joomleague\Component\Joomleague\Domain\Service;
defined('_JEXEC') or die;

/** Participation timing, including a read-only bridge for preserved JL3 imports. */
final class PlayerParticipation
{
	public static function calculate(object $member, array $lineups, array $changes, ?float $duration, ?float $dismissal = null, ?array $legacyEvents = null): array
	{
		$metadata = json_decode((string) ($member->metadata_json ?? ''), true) ?: [];
		if (($metadata['legacy_source_table'] ?? '') === 'match_player' && isset($metadata['legacy']['teamplayer_id'])) {
			return self::legacy($metadata, $lineups, $duration, $dismissal, $legacyEvents);
		}
		if ($dismissal !== null && $duration !== null) $duration = min($duration, $dismissal);
		$started = (string) $member->lineup_status === 'starter';
		$observed = (string) $member->lineup_status === 'observed';
		$active = $started; $from = 0.0; $minutes = 0.0; $incoming = 0; $outgoing = 0; $known = $duration !== null;
		foreach ($changes as $change) {
			$isIn = (int) $change->incoming_lineup_member_id === (int) $member->id;
			$isOut = (int) $change->outgoing_lineup_member_id === (int) $member->id;
			if (!$isIn && !$isOut) continue;
			$time = self::clock($change->clock_value, $change->clock_unit);
			if ($change->phase_sequence !== null && (int) $change->phase_sequence > 1) $known = false;
			if ($time === null || $time < $from || ($duration !== null && $time > $duration)) $known = false;
			if ($isIn) { $incoming++; if ($active) $known = false; $active = true; $from = $time ?? 0.0; }
			if ($isOut) { $outgoing++; if (!$active) $known = false; $minutes += max(0.0, ($time ?? 0.0) - $from); $active = false; }
		}
		if ($active && $duration !== null) $minutes += max(0.0, $duration - $from);
		$played = $started || $incoming > 0 || ($observed && $outgoing > 0);
		return ['played' => $played, 'started' => (int) $started, 'in' => $incoming, 'out' => $outgoing, 'minutes' => $played && $known && !$observed ? $minutes : null, 'timing_source' => 'native', 'timing_warning' => false];
	}

	/** A migrated re-entry bundle replaces the representative row; it does not add to it. */
	private static function legacyRows(array $metadata): array
	{
		if (($metadata['legacy_source_table'] ?? null) !== 'match_player' || !is_array($metadata['legacy'] ?? null)) return [];
		$rows = $metadata['legacy_lineup_occurrences'] ?? [];
		return is_array($rows) && $rows !== [] ? $rows : [$metadata['legacy']];
	}

	private static function legacy(array $metadata, array $lineups, ?float $duration, ?float $dismissal, ?array $events): array
	{
		$rosterId = (int) $metadata['legacy']['teamplayer_id'];
		$started = $incoming = $outgoing = 0;
		$minutes = $duration === null ? null : 0.0;
		foreach (self::legacyRows($metadata) as $own) {
			$cameIn = (int) ($own['came_in'] ?? 0);
			$started += (int) ($cameIn === 0);
			$incoming += (int) ($cameIn === 1);
			$outgoing += (int) ((int) ($own['out'] ?? 0) === 1);
			if ($minutes === null) continue;
			if ($cameIn === 0) $minutes += $duration;
			if ($cameIn === 1) {
				$time = (int) ($own['in_for'] ?? 0) > 0 ? self::legacyClock($own['in_out_time'] ?? null) : null;
				$minutes = $time === null ? null : $minutes + $duration - $time;
			}
		}
		$replaced = false;
		foreach ($lineups as $other) {
			$otherMetadata = json_decode((string) ($other->metadata_json ?? ''), true);
			foreach (self::legacyRows(is_array($otherMetadata) ? $otherMetadata : []) as $legacy) {
				if ($rosterId < 1 || (int) ($legacy['in_for'] ?? 0) !== $rosterId) continue;
				$replaced = true;
				$outgoing++;
				if ((int) ($legacy['came_in'] ?? 0) !== 1) continue;
				$time = self::legacyClock($legacy['in_out_time'] ?? null);
				$minutes = $minutes !== null && $time !== null ? $minutes + $time - $duration : null;
			}
		}
		if ($events !== null && $minutes !== null) {
			foreach ($events as $event) {
				$source = json_decode((string) ($event->metadata_json ?? ''), true);
				if ($rosterId < 1 || (int) ($source['legacy']['teamplayer_id'] ?? 0) !== $rosterId) continue;
				$suspension = $source['legacy_event_suspension'] ?? null;
				if ($suspension === false) continue;
				$clock = $suspension === true ? self::legacyClock($source['legacy']['event_time'] ?? null) : null;
				if ($clock === null) { $minutes = null; break; }
				$minutes -= $duration - $clock;
			}
		} elseif ($dismissal !== null && $duration !== null && $minutes !== null) {
			$minutes -= $duration - $dismissal;
		}
		$played = $started > 0 || $incoming > 0 || $replaced;
		return ['played' => $played, 'started' => $started, 'in' => $incoming, 'out' => $outgoing, 'minutes' => $played ? $minutes : null, 'timing_source' => 'legacy', 'timing_warning' => $played && $minutes !== null && ($minutes < 0 || ($duration !== null && $minutes > $duration))];
	}

	public static function clock(mixed $value, ?string $unit): ?float
	{
		if (!is_numeric($value) || (float) $value < 0 || (float) $value > 86400000) return null;
		return match ($unit) { 'minute' => (float) $value, 'second' => (float) $value / 60, 'millisecond' => (float) $value / 60000, default => null };
	}

	public static function legacyDuration(mixed $value): ?float
	{
		// The source field is a positive whole-minute SMALLINT, not a profile default.
		if ((!is_int($value) && !is_string($value)) || !preg_match('/^[0-9]{1,5}$/D', (string) $value)) return null;
		$minutes = (int) $value;
		return $minutes > 0 && $minutes <= 32767 ? (float) $minutes : null;
	}

	private static function legacyClock(mixed $value): ?float
	{
		if (!is_string($value) && !is_int($value) && !is_float($value)) return null;
		// JL3 SQL SUM used the numeric prefix of valid stoppage/decimal strings.
		// Missing or unrecognized clocks are unknown, not an inferred kickoff.
		return preg_match("~^([0-9]{1,21})(?:(\\.[0-9]{1,9})|,[0-9]{1,9})?(?:\\s*\\+\\s*[0-9]{1,21}(?:[.,][0-9]{1,9})?)?'?$~D", trim((string) $value), $matches)
			? (float) ($matches[1] . ($matches[2] ?? '')) : null;
	}
}
