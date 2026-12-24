<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Service;

defined('_JEXEC') or die;

use Joomleague\Component\Joomleague\Domain\Service\StandingsDecimal;

final class StandingsPresentationSort
{
	public static function columnKey(array $column): string
	{
		return $column['type'] === 'combined' ? 'pair-' . $column['for'] : 'metric-' . $column['code'];
	}

	public function apply(array $rows, array $columns, array $labels, string $key, string $direction): array
	{
		$metrics = [];
		foreach ($columns as $column) {
			$metrics[self::columnKey($column)] = $column;
		}

		if (!in_array($direction, ['asc', 'desc'], true) || (!in_array($key, ['rank', 'entry'], true) && !isset($metrics[$key]))) {
			return ['rows' => $rows, 'key' => 'rank', 'direction' => 'asc'];
		}

		usort($rows, static function (object $a, object $b) use ($key, $direction, $metrics, $labels): int {
			$numeric = $key !== 'entry';
			if ($key === 'rank') {
				$left = (int) $a->rank_number;
				$right = (int) $b->rank_number;
			} elseif ($key === 'entry') {
				$left = (string) ($labels[(int) $a->project_entry_id] ?? $a->entry_name_snapshot);
				$right = (string) ($labels[(int) $b->project_entry_id] ?? $b->entry_name_snapshot);
			} else {
				$left = self::metric($a, $metrics[$key]);
				$right = self::metric($b, $metrics[$key]);
			}

			// Missing metrics come last in both directions; equal values keep official row order.
			if ($left === null || $right === null) {
				return ($left === null) <=> ($right === null);
			}

			$result = $numeric ? StandingsDecimal::compare($left, $right) : strcasecmp($left, $right);

			return $direction === 'asc' ? $result : -$result;
		});

		return ['rows' => $rows, 'key' => $key, 'direction' => $direction];
	}

	private static function metric(object $row, array $column): string|int|null
	{
		if ($column['type'] === 'combined' && !isset($row->metrics[$column['against']])) {
			return null;
		}

		return $row->metrics[$column['for'] ?? $column['code']] ?? null;
	}
}
