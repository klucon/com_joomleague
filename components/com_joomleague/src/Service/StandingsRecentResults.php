<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Service;

defined('_JEXEC') or die;

use Joomleague\Component\Joomleague\Domain\Service\GroupMatchPolicy;
use Joomleague\Component\Joomleague\Domain\Service\MatchDetailVisibility;
use Joomleague\Component\Joomleague\Domain\Service\StandingsReader;

final class StandingsRecentResults
{
	/** Collect from a ProgrammeReader list, already filtered by the visitor's access levels. */
	public function collect(array $events, array $entryIds, int $count, string $outcomeSource, array $detailConfig, int $siteClubId, ?array $roundIds = null, ?array $groupContext = null, bool $roundOrder = false): array
	{
		$wanted = array_fill_keys($entryIds, true);
		$rounds = $roundIds === null ? null : array_fill_keys($roundIds, true);
		$roundPositions = $roundOrder && $roundIds !== null ? array_flip($roundIds) : [];
		$memberFilter = ($groupContext['group'] ?? null) === null ? null
			: GroupMatchPolicy::matcher($groupContext['group']->match_policy, $groupContext['group_member_ids']);
		// Undated results come last when taking the latest N.
		usort($events, static function (array $a, array $b) use ($roundPositions): int {
			$round = ($roundPositions[$b['round_id']] ?? -1) <=> ($roundPositions[$a['round_id']] ?? -1);
			if ($round !== 0) return $round;
			return strcmp((string) $b['scheduled_start'], (string) $a['scheduled_start']) ?: ($b['id'] <=> $a['id']);
		});
		$results = [];
		foreach ($events as $event) {
			if (!$event['played'] || !$event['included_in_standings'] || $event['status_code'] === 'cancelled'
				|| count($event['participants']) !== 2 || ($rounds !== null && !isset($rounds[$event['round_id']]))) continue;
			[$left, $right] = $event['participants'];
			if ($memberFilter !== null && !$memberFilter([$left['entry_id'], $right['entry_id']])) continue;
			$outcomes = StandingsReader::matchOutcomes($left, $right, $outcomeSource);
			if ($outcomes === null) continue;
			$fixture = [
				'event_id' => $event['id'],
				'participants' => [$left['name'], $right['name']],
				'scores' => [$left['score'], $right['score']],
				'show_detail' => MatchDetailVisibility::allows($detailConfig, [$left, $right], $siteClubId),
			];
			foreach ($outcomes as $entryId => $outcome) {
				if (isset($wanted[$entryId]) && ($count === 0 || count($results[$entryId] ?? []) < $count)) {
					$results[$entryId][] = $fixture + ['outcome' => $outcome];
				}
			}
		}
		return array_map('array_reverse', $results);
	}
}
