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

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomleague\Component\Joomleague\Domain\Service\ProjectRoundClock;
use Joomleague\Component\Joomleague\Domain\Service\ProgrammeReader;

/**
 * Statistics computed from the final results of two-sided matches (JL3 stats and teamstats).
 *
 * Slot 1 is the home side and slot 2 the away side; matches without two numeric scores count as matches but not
 * as results.
 */
final class ResultStatistics
{
	public function __construct(private readonly DatabaseInterface $db) {}

	/** @param list<array<string,mixed>>|null $events programme events (ProgrammeReader shape); read when null @return array<string,mixed> */
	public function forProject(int $projectId, array $viewLevels, ?array $events = null): array
	{
		$items = $this->items($projectId, $viewLevels, $events);
		$rounds = (new ProjectRoundClock($this->db))->rounds($projectId);
		$played = array_values(array_filter($items, static fn(array $item): bool => $item['result'] !== null));
		$home = $away = $draws = $homeGoals = $awayGoals = 0;
		$highestHome = $highestAway = null;
		foreach ($played as $item) {
			[$h, $a] = $item['result'];
			$homeGoals += $h; $awayGoals += $a;
			if ($h > $a) { $home++; if ($highestHome === null || self::margin($item) > self::margin($highestHome) || (self::margin($item) === self::margin($highestHome) && $h > $highestHome['result'][0])) $highestHome = $item; }
			elseif ($a > $h) { $away++; if ($highestAway === null || self::margin($item) > self::margin($highestAway) || (self::margin($item) === self::margin($highestAway) && $a > $highestAway['result'][1])) $highestAway = $item; }
			else $draws++;
		}
		$highest = $highestHome;
		if ($highestAway !== null && ($highest === null || self::margin($highestAway) > self::margin($highest))) $highest = $highestAway;
		$total = count($items); $playedCount = count($played); $roundCount = count($rounds);
		$perRound = static fn(float $goals): float => $playedCount > 0 && $roundCount > 0 ? round($goals / $playedCount * ($total / $roundCount), 2) : 0.0;
		$perMatch = static fn(float $goals): float => $playedCount > 0 ? round($goals / $playedCount, 2) : 0.0;
		$ranking = $this->attendanceRanking($items);
		$attended = array_filter($items, static fn(array $item): bool => $item['attendance'] !== null && $item['attendance'] > 0);
		$attendanceTotal = array_sum(array_column($attended, 'attendance'));
		$byAverage = $ranking;
		usort($byAverage, static fn(array $a, array $b): int => $b['average'] <=> $a['average']);
		return [
			'rounds' => $roundCount,
			'current_round' => $this->currentRound($projectId, $rounds),
			'matches' => $total,
			'played' => $playedCount,
			'matches_per_round' => $roundCount > 0 ? round($total / $roundCount, 2) : 0.0,
			'home_wins' => $home, 'draws' => $draws, 'away_wins' => $away,
			'highest_home' => $highestHome, 'highest_away' => $highestAway, 'highest' => $highest,
			'goals' => [
				'total' => $homeGoals + $awayGoals, 'total_per_match' => $perMatch($homeGoals + $awayGoals), 'total_per_round' => $perRound($homeGoals + $awayGoals),
				'home' => $homeGoals, 'home_per_match' => $perMatch($homeGoals), 'home_per_round' => $perRound($homeGoals),
				'away' => $awayGoals, 'away_per_match' => $perMatch($awayGoals), 'away_per_round' => $perRound($awayGoals),
			],
			'attendance' => [
				'total' => $attendanceTotal, 'matches' => count($attended),
				'average' => $attended === [] ? 0.0 : round($attendanceTotal / count($attended), 2),
				'best' => $byAverage[0] ?? null, 'worst' => $byAverage === [] ? null : $byAverage[count($byAverage) - 1],
			],
			'attendance_ranking' => $ranking,
			'goals_by_round' => $this->goalsByRound($played, null),
			'club_logos' => $this->clubLogos(array_merge(
				...array_map(static fn(?array $item): array => $item === null ? [] : [$item['home']['club_id'], $item['away']['club_id']], [$highestHome, $highestAway]),
				...[array_map(static fn(array $row): int => (int) $row['participant']['club_id'], $ranking)])),
		];
	}

	/** @return array<int,object> */
	private function clubLogos(array $clubIds): array
	{
		$clubIds = array_values(array_unique(array_filter(array_map('intval', $clubIds))));
		if ($clubIds === []) return [];
		$db = $this->db;
		$logos = [];
		foreach ($db->setQuery($db->getQuery(true)->select(['club.id', 'club.logo_small', 'club.logo_middle', 'club.logo_big'])->from($db->quoteName('#__joomleague_club', 'club'))
			->whereIn('club.id', $clubIds, ParameterType::INTEGER)->where('club.published = 1')->where(PublicAccess::condition($db, 'club')))->loadObjectList() as $club) $logos[(int) $club->id] = $club;
		return $logos;
	}

	/** @param list<array<string,mixed>>|null $events programme events (ProgrammeReader shape); read when null @return array<string,mixed> */
	public function forEntry(int $projectId, int $entryId, array $viewLevels, ?array $events = null): array
	{
		$items = array_values(array_filter($this->items($projectId, $viewLevels, $events), static fn(array $item): bool => in_array($entryId, [$item['home']['entry_id'], $item['away']['entry_id']], true)));
		$sides = ['home' => self::emptySide(), 'away' => self::emptySide()];
		$highestWin = $highestLoss = null; $cleanSheets = 0;
		$attendance = [];
		foreach ($items as $item) {
			$side = $item['home']['entry_id'] === $entryId ? 'home' : 'away';
			$sides[$side]['matches']++;
			if ($side === 'home' && $item['attendance'] !== null && $item['attendance'] > 0) $attendance[] = $item;
			if ($item['result'] === null) continue;
			[$for, $against] = $side === 'home' ? $item['result'] : array_reverse($item['result']);
			$sides[$side]['played']++;
			$sides[$side]['for'] += $for; $sides[$side]['against'] += $against;
			$sides[$side][$for > $against ? 'won' : ($for < $against ? 'lost' : 'drawn')]++;
			if ($against === 0) $cleanSheets++;
			$margin = $for - $against;
			if ($margin > 0 && ($highestWin === null || $margin > $highestWin['margin'])) $highestWin = ['item' => $item, 'margin' => $margin];
			if ($margin < 0 && ($highestLoss === null || $margin < $highestLoss['margin'])) $highestLoss = ['item' => $item, 'margin' => $margin];
		}
		$total = self::emptySide();
		foreach ($sides as $values) foreach ($values as $key => $value) $total[$key] += $value;
		foreach (['home', 'away'] as $side) $sides[$side]['share'] = $total['played'] > 0 ? round($sides[$side]['played'] / $total['played'] * 100, 2) : 0.0;
		$values = array_column($attendance, 'attendance');
		$best = $worst = null;
		foreach ($attendance as $item) {
			if ($best === null || $item['attendance'] > $best['attendance']) $best = $item;
			if ($worst === null || $item['attendance'] < $worst['attendance']) $worst = $item;
		}
		return [
			'matches' => count($items), 'played' => $total['played'], 'home' => $sides['home'], 'away' => $sides['away'], 'total' => $total,
			'highest_win' => $highestWin['item'] ?? null, 'highest_loss' => $highestLoss['item'] ?? null, 'clean_sheets' => $cleanSheets,
			'attendance' => ['total' => array_sum($values), 'matches' => count($values), 'average' => $values === [] ? 0.0 : round(array_sum($values) / count($values), 2),
				'best' => $best, 'worst' => $worst],
			'goals_by_round' => $this->goalsByRound(array_values(array_filter($items, static fn(array $item): bool => $item['result'] !== null)), $entryId),
		];
	}

	/** @return array<string,int> */
	private static function emptySide(): array
	{
		return ['matches' => 0, 'played' => 0, 'won' => 0, 'drawn' => 0, 'lost' => 0, 'for' => 0, 'against' => 0];
	}

	private static function margin(array $item): int
	{
		return abs($item['result'][0] - $item['result'][1]);
	}

	/** @return list<array<string,mixed>> */
	private function items(int $projectId, array $viewLevels, ?array $events): array
	{
		$items = [];
		foreach ($events ?? (new ProgrammeReader($this->db))->forProject($projectId, null, $viewLevels) as $event) {
			if ($event['status_code'] === 'cancelled') continue;
			$sides = [];
			foreach ($event['participants'] as $participant) $sides[(int) $participant['slot']] = $participant;
			if (count($event['participants']) !== 2 || !isset($sides[1], $sides[2])) continue;
			$result = null;
			if ($event['played'] && is_numeric($sides[1]['score']) && is_numeric($sides[2]['score'])) {
				$result = [(int) round((float) $sides[1]['score']), (int) round((float) $sides[2]['score'])];
			}
			$items[] = ['id' => $event['id'], 'round_id' => $event['round_id'], 'round_name' => $event['round_name'], 'venue_id' => $event['venue_id'],
				'attendance' => $event['attendance'], 'home' => $sides[1], 'away' => $sides[2], 'result' => $result];
		}
		return $items;
	}

	/** @return list<array<string,mixed>> */
	private function attendanceRanking(array $items): array
	{
		$teams = [];
		$venues = [];
		foreach ($items as $item) {
			if ($item['attendance'] === null || $item['attendance'] <= 0) continue;
			$entry = $item['home']['entry_id'];
			$teams[$entry] ??= ['participant' => $item['home'], 'matches' => 0, 'total' => 0];
			$teams[$entry]['matches']++;
			$teams[$entry]['total'] += $item['attendance'];
			if ($item['venue_id'] !== null) $venues[$entry][] = (int) $item['venue_id'];
		}
		$capacity = [];
		$venueIds = array_values(array_unique(array_merge([], ...array_values($venues))));
		if ($venueIds !== []) {
			$db = $this->db;
			foreach ($db->setQuery($db->getQuery(true)->select(['id', 'capacity'])->from($db->quoteName('#__joomleague_venue'))
				->whereIn('id', $venueIds, ParameterType::INTEGER))->loadObjectList() as $venue) $capacity[(int) $venue->id] = (int) $venue->capacity;
		}
		$ranking = [];
		foreach ($teams as $entry => $team) {
			$average = round($team['total'] / $team['matches'], 2);
			$seats = 0;
			foreach ($venues[$entry] ?? [] as $venueId) $seats += $capacity[$venueId] ?? 0;
			$seats = ($venues[$entry] ?? []) === [] ? 0 : (int) round($seats / count($venues[$entry]));
			$ranking[] = $team + ['average' => $average, 'capacity' => $seats, 'utilisation' => $seats > 0 ? round($average / $seats * 100, 2) : null];
		}
		usort($ranking, static fn(array $a, array $b): int => [$b['total'], $b['average']] <=> [$a['total'], $a['average']]);
		return $ranking;
	}

	/** @return list<array{round:string,for:int,against:int}> */
	private function goalsByRound(array $played, ?int $entryId): array
	{
		$rounds = [];
		foreach ($played as $item) {
			$key = $item['round_id'];
			$rounds[$key] ??= ['round' => (string) $item['round_name'], 'for' => 0, 'against' => 0];
			if ($entryId === null) { $rounds[$key]['for'] += $item['result'][0] + $item['result'][1]; continue; }
			[$for, $against] = $item['home']['entry_id'] === $entryId ? $item['result'] : array_reverse($item['result']);
			$rounds[$key]['for'] += $for; $rounds[$key]['against'] += $against;
		}
		return array_values($rounds);
	}

	private function currentRound(int $projectId, array $rounds): string
	{
		$db = $this->db;
		$projectParam = $projectId; // bound by reference; the PostgreSQL driver may turn it into a string
		$project = $db->setQuery($db->getQuery(true)->select(['current_round_mode', 'manual_round_id', 'auto_advance_seconds', 'timezone'])
			->from($db->quoteName('#__joomleague_project'))->where('id = :project')->bind(':project', $projectParam, ParameterType::INTEGER))->loadObject();
		if ($project === null || $rounds === []) return '';
		$clock = new ProjectRoundClock($db);
		$matches = [];
		if (in_array((string) $project->current_round_mode, ['first_match', 'last_match'], true)) {
			foreach (array_unique(array_map(static fn(object $round): int => (int) $round->stage_id, $rounds)) as $stageId) $matches = array_merge($matches, $clock->scheduledMatches($projectId, $stageId));
		}
		try {
			$zone = new \DateTimeZone((string) ($project->timezone ?: Factory::getApplication()->get('offset', 'UTC')));
		} catch (\Exception) {
			return '';
		}
		$selected = ProjectRoundClock::activeRoundId($rounds, $matches, (string) $project->current_round_mode, (int) ($project->manual_round_id ?? 0) ?: null,
			(int) ($project->auto_advance_seconds ?? 0), $zone, new \DateTimeImmutable('now'));
		foreach ($rounds as $round) if ((int) $round->id === $selected) return (string) $round->name;
		return '';
	}
}
