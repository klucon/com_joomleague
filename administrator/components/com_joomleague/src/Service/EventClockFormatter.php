<?php
declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Domain\Service;

defined('_JEXEC') or die;

use Joomleague\Component\Joomleague\Administrator\Service\ExactDecimal;

/** Presentation only: source clocks and their ordering remain unchanged. */
final class EventClockFormatter
{
	public static function format(mixed $value, ?string $unit, string $format = 'unit_value'): string
	{
		$number = DecimalDisplayFormatter::format($value);
		if ($number === '') return '';
		$factors = ['hour' => '3600000', 'minute' => '60000', 'second' => '1000', 'millisecond' => '1'];
		if ($format === 'match_minute' && isset($factors[$unit ?? '']) && preg_match('/^\d+(?:\.\d{1,9})?$/D', $number) === 1) {
			$milliseconds = ExactDecimal::multiply($number, $factors[$unit]);
			[$integer, $fraction] = array_pad(explode('.', $milliseconds, 2), 2, '');
			$quotient = ''; $remainder = 0;
			foreach (str_split($integer) as $digit) {
				$remainder = $remainder * 10 + (int) $digit;
				$quotient .= (string) intdiv($remainder, 60000);
				$remainder %= 60000;
			}
			$minutes = ltrim($quotient, '0') ?: '0';
			if ($remainder > 0 || trim($fraction, '0') !== '') $minutes = ExactDecimal::add($minutes, '1');
			return $minutes . "\u{2032}";
		}
		$symbol = match ($unit) { 'minute' => 'min', 'second' => 's', 'millisecond' => 'ms', 'hour' => 'h', default => (string) $unit };
		return trim($number . ' ' . $symbol);
	}
}
