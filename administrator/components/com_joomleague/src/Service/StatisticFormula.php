<?php

/**
 * @package     Klucon.JoomLeague
 * @author      Ondřej Klučka <info@klucon.cz>
 * @copyright   (C) 2026 Ondřej Klučka
 * @license     GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Domain\Service;

use Joomleague\Component\Joomleague\Administrator\Service\ExactDecimal;

defined('_JEXEC') or die;

/**
 * Calculated statistics: the nine JL3 formula types (com_joomleague #181).
 *
 * Operands are statistic codes or event codes of the same sport. Inputs are exact decimal strings:
 * per-code statistic sums, per-code event sums, games played and wins. Division by zero and a zero
 * numerator give 0, as in JL3. Values are exact up to nine decimals; rounding happens only in format().
 */
final class StatisticFormula
{
	/** Operand lists each type needs: statistics, events, factors (same length as statistics). */
	public const TYPES = [
		'sumstats' => ['statistics'],
		'complexsum' => ['statistics', 'factors'],
		'difference' => ['add', 'subtract'],
		'percentage' => ['numerator', 'denominator'],
		'pergame' => ['statistics'],
		'complexsumpergame' => ['statistics', 'factors'],
		'eventpergame' => ['events'],
		'sumevents' => ['events'],
		'winpergame' => [],
	];
	public const VIEWS = ['roster', 'player', 'matchreport'];
	private const STATISTIC_LISTS = ['statistics', 'add', 'subtract', 'numerator', 'denominator'];

	/**
	 * Validates and normalises a formula; throws InvalidArgumentException with a language key.
	 *
	 * @param array<string,mixed> $formula
	 * @param list<string>|null $statisticCodes codes allowed as statistic operands, null to skip the check
	 * @param list<string>|null $eventCodes codes allowed as event operands, null to skip the check
	 * @return array<string,mixed>
	 */
	public static function normalize(array $formula, ?array $statisticCodes = null, ?array $eventCodes = null): array
	{
		$type = $formula['type'] ?? null;
		if (!is_string($type) || !isset(self::TYPES[$type])) throw new \InvalidArgumentException('COM_JOOMLEAGUE_ERROR_STATISTIC_FORMULA_TYPE');
		$result = ['type' => $type];
		foreach (self::TYPES[$type] as $key) {
			$values = $formula[$key] ?? null;
			if (!is_array($values) || $values === [] || count($values) > 50 || !array_is_list($values)) {
				throw new \InvalidArgumentException('COM_JOOMLEAGUE_ERROR_STATISTIC_FORMULA_OPERANDS');
			}
			if ($key === 'factors') {
				$result[$key] = array_map(static function (mixed $value): string {
					$value = is_int($value) || is_float($value) ? ExactDecimal::fromNumber($value) : trim((string) $value);
					if (preg_match('/^-?\d{1,12}(?:\.\d{1,9})?$/D', $value) !== 1) throw new \InvalidArgumentException('COM_JOOMLEAGUE_ERROR_STATISTIC_FORMULA_FACTORS');
					return StandingsDecimal::normalize($value);
				}, $values);
				continue;
			}
			$allowed = $key === 'events' ? $eventCodes : $statisticCodes;
			$result[$key] = array_map(static function (mixed $code) use ($allowed): string {
				if (!is_string($code) || preg_match('/^[a-z][a-z0-9_]{0,99}$/D', $code) !== 1 || ($allowed !== null && !in_array($code, $allowed, true))) {
					throw new \InvalidArgumentException('COM_JOOMLEAGUE_ERROR_STATISTIC_FORMULA_OPERANDS');
				}
				return $code;
			}, $values);
		}
		if (isset($result['factors']) && count($result['factors']) !== count($result['statistics'])) {
			throw new \InvalidArgumentException('COM_JOOMLEAGUE_ERROR_STATISTIC_FORMULA_FACTORS');
		}
		if ($type === 'percentage') $result['percent_symbol'] = ($formula['percent_symbol'] ?? true) !== false;
		return $result;
	}

	/** @param array<string,mixed> $formula @return array{statistics:list<string>,events:list<string>,games:bool,wins:bool} */
	public static function inputs(array $formula): array
	{
		$statistics = [];
		foreach (self::STATISTIC_LISTS as $key) foreach ($formula[$key] ?? [] as $code) $statistics[$code] = true;
		$type = (string) ($formula['type'] ?? '');
		return ['statistics' => array_keys($statistics), 'events' => array_values(array_unique($formula['events'] ?? [])),
			'games' => in_array($type, ['pergame', 'complexsumpergame', 'eventpergame', 'winpergame'], true), 'wins' => $type === 'winpergame'];
	}

	/**
	 * @param array<string,mixed> $formula normalised formula
	 * @param array{statistics?:array<string,string>,events?:array<string,string>,games?:int|string,wins?:int|string} $input
	 */
	public static function evaluate(array $formula, array $input): string
	{
		$sum = static function (array $codes, string $source) use ($input): string {
			$total = '0';
			foreach ($codes as $code) $total = StandingsDecimal::add($total, (string) ($input[$source][$code] ?? '0'));
			return $total;
		};
		$weighted = static function () use ($formula, $input): string {
			$total = '0';
			foreach ($formula['statistics'] as $index => $code) {
				$total = ExactDecimal::add($total, ExactDecimal::multiply((string) ($input['statistics'][$code] ?? '0'), (string) $formula['factors'][$index]));
			}
			return StandingsDecimal::normalize($total);
		};
		$games = (string) ($input['games'] ?? '0');
		return match ($formula['type']) {
			'sumstats' => $sum($formula['statistics'], 'statistics'),
			'complexsum' => $weighted(),
			'difference' => StandingsDecimal::subtract($sum($formula['add'], 'statistics'), $sum($formula['subtract'], 'statistics')),
			'percentage' => self::quotient($sum($formula['numerator'], 'statistics'), $sum($formula['denominator'], 'statistics')),
			'pergame' => self::quotient($sum($formula['statistics'], 'statistics'), $games),
			'complexsumpergame' => self::quotient($weighted(), $games),
			'eventpergame' => self::quotient($sum($formula['events'], 'events'), $games),
			'sumevents' => $sum($formula['events'], 'events'),
			'winpergame' => self::quotient((string) ($input['wins'] ?? '0'), $games),
		};
	}

	/**
	 * Display value with fixed decimals (half away from zero, like PHP number_format). A null precision keeps the
	 * exact value; a percentage formula with the symbol shows the value × 100 followed by "%".
	 *
	 * @param array<string,mixed>|null $formula
	 */
	public static function format(string $value, ?int $precision, ?array $formula = null): string
	{
		$percent = ($formula['type'] ?? null) === 'percentage' && ($formula['percent_symbol'] ?? true) === true;
		if ($percent) $value = StandingsDecimal::normalize(ExactDecimal::multiply($value, '100'));
		$text = $precision === null ? DecimalDisplayFormatter::format($value) : self::round($value, max(0, min(9, $precision)));
		return $percent ? $text . '%' : $text;
	}

	private static function quotient(string $numerator, string $denominator): string
	{
		if (StandingsDecimal::compare($numerator, '0') === 0 || StandingsDecimal::compare($denominator, '0') === 0) return '0';
		return StandingsDecimal::divide($numerator, $denominator, 9) ?? '0';
	}

	private static function round(string $value, int $precision): string
	{
		$value = StandingsDecimal::normalize($value);
		$negative = str_starts_with($value, '-');
		[$integer, $fraction] = array_pad(explode('.', ltrim($value, '-'), 2), 2, '');
		$fraction = str_pad($fraction, $precision + 1, '0');
		$kept = $integer . substr($fraction, 0, $precision);
		if ((int) $fraction[$precision] >= 5) {
			$digits = str_split($kept);
			for ($index = count($digits) - 1; $index >= 0; $index--) {
				if ($digits[$index] !== '9') { $digits[$index] = (string) ((int) $digits[$index] + 1); break; }
				$digits[$index] = '0';
				if ($index === 0) array_unshift($digits, '1');
			}
			$kept = implode('', $digits);
		}
		$integerPart = substr($kept, 0, strlen($kept) - $precision) ?: '0';
		$result = $precision > 0 ? $integerPart . '.' . substr($kept, -$precision) : $integerPart;
		return $negative && trim($result, '0.') !== '' ? '-' . $result : $result;
	}
}
