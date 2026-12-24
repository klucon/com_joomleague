<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Administrator\Service;

defined('_JEXEC') or die;

final class StandingsZoneRanges
{
	/** @return list<array{from:int,to:int,color:string,label:string}> */
	public static function parse(string $text): array
	{
		$ranges = [];
		$previousEnd = 0;
		foreach (preg_split('/\R/', trim($text)) ?: [] as $line) {
			if (trim($line) === '') continue;
			$parts = array_map('trim', explode(',', $line, 4));
			if (count($ranges) >= 64 || count($parts) !== 4
				|| !preg_match('/^[1-9][0-9]{0,4}$/D', $parts[0])
				|| !preg_match('/^[1-9][0-9]{0,4}$/D', $parts[1])
				|| !self::validColor($parts[2]) || strlen($parts[3]) > 240
				|| preg_match('/[\x00-\x1F\x7F]/', $parts[3])) {
				throw new \InvalidArgumentException('COM_JOOMLEAGUE_STANDINGS_ZONE_RANGES_INVALID');
			}
			$from = (int) $parts[0];
			$to = (int) $parts[1];
			if ($from <= $previousEnd || $to < $from || $to > 10000) {
				throw new \InvalidArgumentException('COM_JOOMLEAGUE_STANDINGS_ZONE_RANGES_INVALID');
			}
			$ranges[] = ['from' => $from, 'to' => $to, 'color' => strtolower($parts[2]), 'label' => $parts[3]];
			$previousEnd = $to;
		}

		return $ranges;
	}

	public static function validColor(string $color): bool
	{
		return preg_match('/^#[0-9a-f]{6}$/iD', $color) === 1;
	}

	/** @param list<object> $rows */
	public static function annotate(array $rows, array $ranges): void
	{
		$total = count($rows);
		$zone = 0;
		foreach ($rows as $index => $row) {
			$position = $index + 1;
			while (isset($ranges[$zone]) && $ranges[$zone]['to'] < $position) {
				$zone++;
			}
			$range = $ranges[$zone] ?? null;
			if ($range === null || $range['from'] > $position) continue;
			$row->position_zone = $range;
			if ($position === $range['to'] && ($range['from'] === 1 || $range['from'] === $range['to'] || $range['to'] !== $total)) {
				$row->position_zone_edge = 'bottom';
			} elseif ($position === $range['from'] && $range['to'] === $total) {
				$row->position_zone_edge = 'top';
			}
		}
	}

	public static function contrastText(string $color): string
	{
		$channels = array_map(static function (string $channel): float {
			$value = hexdec($channel) / 255;
			return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
		}, str_split(substr($color, 1), 2));
		$luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
		return $luminance > 0.179 ? '#000000' : '#ffffff';
	}
}
