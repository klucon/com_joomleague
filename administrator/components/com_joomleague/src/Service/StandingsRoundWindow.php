<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Domain\Service;

defined('_JEXEC') or die;

/**
 * Computes a stage's historical standings without publishing a new snapshot.
 */
final class StandingsRoundWindow
{
	public function __construct(private readonly StandingsCalculator $calculator = new StandingsCalculator())
	{
	}

	/** @param list<object> $rounds Published rounds in stage sequence order */
	public static function halves(array $rounds): array
	{
		$count = count($rounds);
		if ($count < 2) return [];
		// An odd middle round belongs to the first half, without overlaps.
		$middle = intdiv($count + 1, 2);
		return [
			'first' => [(int) $rounds[0]->id, (int) $rounds[$middle - 1]->id],
			'second' => [(int) $rounds[$middle]->id, (int) $rounds[$count - 1]->id],
		];
	}

	/**
	 * @param list<object> $rounds All published rounds of the selected stage, in sequence order
	 * @param array{entries:array,matches:array,adjustments:array} $input Validated stage/group calculation input
	 * @return array{rows:list<array>,previous_ranks:array<int,int>}
	 */
	public function calculate(array $contract, string $scope, array $rounds, array $input, ?int $firstId, int $lastId, bool $compare): array
	{
		$indices = [];
		foreach ($rounds as $index => $round) {
			$indices[(int) $round->id] = $index;
		}

		$first = $firstId === null ? 0 : ($indices[$firstId] ?? null);
		$last = $indices[$lastId] ?? null;
		if ($first === null || $last === null || $first > $last) {
			throw new \InvalidArgumentException('The standings round range does not belong to this stage.');
		}

		$rows = $this->rowsThrough($contract, $scope, $rounds, $indices, $input, $first, $last);
		$previous = $compare
			? ($last > $first ? $this->rowsThrough($contract, $scope, $rounds, $indices, $input, $first, $last - 1) : $rows)
			: [];

		return ['rows' => $rows, 'previous_ranks' => array_column($previous, 'rank', 'id')];
	}

	/** The default table already holds current positions; calculate only its predecessor. */
	public function previousForCurrent(array $contract, string $scope, array $rounds, array $input): array
	{
		$previous = count($rounds) - 2;
		if ($previous < 0) {
			throw new \InvalidArgumentException('At least two published rounds are required.');
		}
		$indices = array_flip(array_map('intval', array_column($rounds, 'id')));
		return array_column($this->rowsThrough($contract, $scope, $rounds, $indices, $input, 0, $previous), 'rank', 'id');
	}

	private function rowsThrough(array $contract, string $scope, array $rounds, array $indices, array $input, int $first, int $last): array
	{
		$matches = array_values(array_filter($input['matches'], static function (array $match) use ($indices, $first, $last): bool {
			// They are part of the stage baseline, not of a later subrange.
			if ($match['carried_over'] ?? false) {
				return $first === 0;
			}
			$index = $indices[$match['round_id']] ?? null;
			return $index !== null && $index >= $first && $index <= $last;
		}));

		$end = $rounds[$last]->end_date;
		$adjustments = array_values(array_filter($input['adjustments'], static function (array $adjustment) use ($end): bool {
			$date = $adjustment['effective_date'] ?? null;
			if ($date === null) {
				return true;
			}
			if (!is_string($end) || $end === '') {
				throw new \DomainException('A dated standings adjustment requires a round end date.');
			}

			return $date <= $end;
		}));

		return $this->calculator->calculate($contract, $input['entries'], $matches, $scope, $adjustments);
	}
}
