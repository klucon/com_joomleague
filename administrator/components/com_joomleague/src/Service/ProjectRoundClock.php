<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Domain\Service;

defined('_JEXEC') or die;

use DateTimeImmutable;
use DateTimeZone;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

final class ProjectRoundClock
{
	public function __construct(private readonly DatabaseInterface $database)
	{
	}

	/** @return list<object> */
	public function rounds(int $projectId, ?int $stageId = null): array
	{
		$db = $this->database;
		$query = $db->getQuery(true)->select(['round.id', 'round.name', 'round.stage_id', 'round.sequence_number', 'round.start_date', 'round.end_date', 'stage.name AS stage_name'])
			->from($db->quoteName('#__joomleague_project_round', 'round'))
			->innerJoin($db->quoteName('#__joomleague_project_stage', 'stage') . ' ON stage.id = round.stage_id AND stage.project_id = round.project_id')
			->where('round.project_id = :project')->where('round.published = 1')->where('stage.published = 1')
			->bind(':project', $projectId, ParameterType::INTEGER)
			->order(['stage.sequence_number ASC', 'stage.id ASC', 'round.sequence_number ASC']);
		if ($stageId !== null) $query->where('round.stage_id = :stage')->bind(':stage', $stageId, ParameterType::INTEGER);
		return $db->setQuery($query)->loadObjectList();
	}

	public function containsPublishedRound(int $projectId, int $roundId): bool
	{
		$db = $this->database;
		$query = $db->getQuery(true)->select('round.id')
			->from($db->quoteName('#__joomleague_project_round', 'round'))
			->innerJoin($db->quoteName('#__joomleague_project_stage', 'stage') . ' ON stage.id = round.stage_id AND stage.project_id = round.project_id')
			->where('round.id = :round')->where('round.project_id = :project')->where('round.published = 1')->where('stage.published = 1')
			->bind(':round', $roundId, ParameterType::INTEGER)->bind(':project', $projectId, ParameterType::INTEGER);
		return (int) $db->setQuery($query)->loadResult() > 0;
	}

	/** @return list<object> */
	public function scheduledMatches(int $projectId, int $stageId): array
	{
		$db = $this->database;
		$query = $db->getQuery(true)->select(['round_id', 'scheduled_start', 'timezone'])
			->from($db->quoteName('#__joomleague_project_match'))
			->where('project_id = :project')->where('stage_id = :stage')->where('published = 1')
			->where("status_code <> 'cancelled'")->where('scheduled_start IS NOT NULL')
			->bind(':project', $projectId, ParameterType::INTEGER)->bind(':stage', $stageId, ParameterType::INTEGER);
		return $db->setQuery($query)->loadObjectList();
	}

	public static function activeRoundId(array $rounds, array $matches, string $mode, ?int $manualRoundId, int $offset, DateTimeZone $zone, DateTimeImmutable $now): ?int
	{
		$roundsById = [];
		foreach ($rounds as $round) $roundsById[(int) $round->id] = $round;
		if ($mode === 'manual') return isset($roundsById[$manualRoundId]) ? $manualRoundId : null;
		if (!in_array($mode, ['start', 'end', 'first_match', 'last_match'], true)) return null;

		$useEnd = $mode === 'end' || $mode === 'last_match';
		$boundary = [];
		if ($mode === 'first_match' || $mode === 'last_match') {
			foreach ($matches as $match) {
				$id = (int) $match->round_id;
				if (!isset($roundsById[$id])) continue;
				$matchZone = $zone;
				if (!empty($match->timezone)) {
					try {
						$matchZone = new DateTimeZone((string) $match->timezone);
					} catch (\Exception $exception) {
						continue;
					}
				}
				$timestamp = self::timestamp($match->scheduled_start, 'Y-m-d H:i:s', $matchZone);
				if ($timestamp === null) continue;
				$boundary[$id] = !isset($boundary[$id]) ? $timestamp
					: ($useEnd ? max($boundary[$id], $timestamp) : min($boundary[$id], $timestamp));
			}
		} else {
			foreach ($roundsById as $id => $round) {
				$timestamp = self::timestamp($useEnd ? $round->end_date : $round->start_date, 'Y-m-d', $zone);
				if ($timestamp !== null) $boundary[$id] = $timestamp;
			}
		}
		if ($boundary === []) return null;
		$threshold = $now->getTimestamp() + ($useEnd ? -max(0, $offset) : max(0, $offset));
		$selected = $fallback = null;
		foreach ($boundary as $id => $timestamp) {
			$order = [$timestamp, (int) $roundsById[$id]->sequence_number, $id];
			if ($fallback === null || ($useEnd ? $order > $fallback : $order < $fallback)) $fallback = $order;
			if ($useEnd ? $timestamp >= $threshold : $timestamp <= $threshold) {
				if ($selected === null || ($useEnd ? $order < $selected : $order > $selected)) $selected = $order;
			}
		}
		return ($selected ?? $fallback)[2];
	}

	private static function timestamp(?string $value, string $format, DateTimeZone $zone): ?int
	{
		if ($value === null || $value === '') return null;
		$date = DateTimeImmutable::createFromFormat('!' . $format, $value, $zone);
		return $date !== false && $date->format($format) === $value ? $date->getTimestamp() : null;
	}
}
