<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomleague\Component\Joomleague\Domain\Service\ProgrammeReader;
use Joomleague\Component\Joomleague\Domain\Service\ProgrammeScopeResolver;
use Joomleague\Component\Joomleague\Domain\Service\StandingsReader;
use Joomleague\Component\Joomleague\Site\Service\MatchOfficials;
use Joomleague\Component\Joomleague\Site\Service\ProjectTemplateProvider;
use Joomleague\Component\Joomleague\Site\Service\PublicAccess;

/**
 * Reads the nearest future programme event without assuming a participant count, optionally for one entry,
 * plus the sections enabled in the project "Next match" template settings.
 */
final class NextmatchModel extends BaseDatabaseModel
{
	protected function populateState($ordering = null, $direction = null): void
	{
		$input = Factory::getApplication()->getInput();
		$this->setState('project_id', $input->getInt('project_id', 0));
		$this->setState('entry_id', $input->getInt('entry_id', 0));
	}

	/** @return array<string,mixed> */
	public function getEvent(): array
	{
		$projectId = (int) $this->getState('project_id');
		$entryId = (int) $this->getState('entry_id');
		if ($projectId < 1) {
			return ['error' => 'COM_JOOMLEAGUE_NEXTMATCH_NO_PROJECT'];
		}

		$db = Factory::getContainer()->get(DatabaseInterface::class);
		if (!PublicAccess::projectAllowed($db, $projectId)) {
			return ['error' => 'COM_JOOMLEAGUE_NEXTMATCH_UNAVAILABLE'];
		}
		// bind() takes a reference and the PostgreSQL driver turns the bound variable into a string; bind a copy.
		$boundProjectId = $projectId;
		$project = $db->setQuery(
			$db->getQuery(true)
				->select(['id', 'name'])
				->from($db->quoteName('#__joomleague_project'))
				->where('id = :id')
				->bind(':id', $boundProjectId, ParameterType::INTEGER)
		)->loadObject();
		if (!$project) {
			return ['error' => 'COM_JOOMLEAGUE_NEXTMATCH_UNAVAILABLE'];
		}

		Factory::getApplication()->bootComponent('com_joomleague');
		$viewLevels = Factory::getApplication()->getIdentity()->getAuthorisedViewLevels();
		$entryIds = null;
		if ($entryId > 0) {
			$entryIds = (new ProgrammeScopeResolver($db))->resolve($projectId, 'entry', $entryId, $viewLevels);
			if ($entryIds === null || $entryIds === []) {
				return ['project' => $project, 'error' => 'COM_JOOMLEAGUE_NEXTMATCH_UNAVAILABLE'];
			}
		}
		$reader = new ProgrammeReader($db);
		$events = $reader->forProject($projectId, $entryIds, $viewLevels);
		$now = Factory::getDate()->toUnix();
		$item = null;

		foreach ($events as $event) {
			if (!$event['played'] && $event['status_code'] !== 'cancelled' && $event['scheduled_start'] !== null
				&& Factory::getDate($event['scheduled_start'], 'UTC')->toUnix() >= $now) {
				$item = $event;
				break;
			}
		}

		if (!$item) {
			return ['project' => $project, 'error' => 'COM_JOOMLEAGUE_NEXTMATCH_EMPTY'];
		}

		$config = (new ProjectTemplateProvider($db))->resolve($projectId, 'nextmatch');
		$participants = array_map(static fn (array $participant): object => (object) [
			'slot_number' => $participant['slot'],
			'display_name' => $participant['name'],
			'entry_id' => (int) $participant['entry_id'],
			'team_id' => (int) ($participant['team_id'] ?? 0),
		], $item['participants']);
		$paired = count($participants) === 2;

		$result = ['project' => $project, 'item' => (object) $item, 'participants' => $participants, 'config' => $config,
			'officials' => [], 'description' => '', 'history' => [], 'standings' => null, 'extremes' => []];

		if ($config['nextmatch_show_preview']) {
			$matchId = (int) $item['id'];
			$result['description'] = trim((string) $db->setQuery($db->getQuery(true)->select('description')
				->from($db->quoteName('#__joomleague_project_match'))->where('id = :id')
				->bind(':id', $matchId, ParameterType::INTEGER))->loadResult());
		}
		if ($config['nextmatch_show_officials']) {
			// bind() takes a reference and the PostgreSQL driver turns the bound variable into a string; bind a copy.
			$profileProjectId = $projectId;
			$payload = (string) $db->setQuery($db->getQuery(true)->select('profile_version.payload_json')
				->from($db->quoteName('#__joomleague_project', 'project'))
				->innerJoin($db->quoteName('#__joomleague_sport_profile_version', 'profile_version') . ' ON profile_version.id = project.profile_version_id')
				->where('project.id = :projectId')->bind(':projectId', $profileProjectId, ParameterType::INTEGER))->loadResult();
			$result['officials'] = (new MatchOfficials($db))->forMatches([$item['id']], MatchOfficials::roleLabels($payload))[$item['id']] ?? [];
		}
		if ($paired && $config['nextmatch_show_history'] && (int) $config['nextmatch_history_count'] > 0) {
			$result['history'] = self::history($db, $reader, $viewLevels, $projectId, $item, $participants, (int) $config['nextmatch_history_count']);
		}
		if ($config['nextmatch_show_standings']) {
			$result['standings'] = self::standings($db, $projectId, array_map(static fn (object $p): int => $p->entry_id, $participants));
		}
		$result += ['recent' => [], 'chances' => null, 'records' => []];
		$needsAll = $paired && ($config['nextmatch_show_extremes'] || $config['nextmatch_show_chances']
			|| $config['nextmatch_show_home_record'] || $config['nextmatch_show_away_record'] || $config['nextmatch_show_recent']);
		$all = $needsAll ? ($entryIds === null ? $events : $reader->forProject($projectId, null, $viewLevels)) : [];
		if ($paired && $config['nextmatch_show_extremes']) {
			foreach ($participants as $participant) {
				$result['extremes'][$participant->entry_id] = $config['nextmatch_extremes_split']
					? ['home' => self::extremes($all, $participant->entry_id, 1), 'away' => self::extremes($all, $participant->entry_id, 2)]
					: self::extremes($all, $participant->entry_id);
			}
		}
		if ($paired && $config['nextmatch_show_recent']) {
			foreach ($participants as $participant) {
				$result['recent'][$participant->entry_id] = self::recent($all, $participant->entry_id, (string) $item['scheduled_start'], (int) $item['id'], (int) $config['nextmatch_recent_count']);
			}
		}
		if ($paired && ($config['nextmatch_show_home_record'] || $config['nextmatch_show_away_record'])) {
			foreach ($participants as $participant) {
				$result['records'][$participant->entry_id] = ['home' => self::record($all, $participant->entry_id, 1), 'away' => self::record($all, $participant->entry_id, 2)];
			}
		}
		if ($paired && $config['nextmatch_show_chances']) {
			$result['chances'] = self::chances(self::record($all, $participants[0]->entry_id), self::record($all, $participants[1]->entry_id));
		}

		return $result;
	}

	/**
	 * Played meetings of the two sides, newest first. Team entries meet across every public project in which both
	 * teams have an entry; other entries only within this project.
	 *
	 * @param  list<object>  $participants
	 * @return list<array<string,mixed>>
	 */
	private static function history(DatabaseInterface $db, ProgrammeReader $reader, array $viewLevels, int $projectId, array $item, array $participants, int $count): array
	{
		[$left, $right] = $participants;
		$scopes = [$projectId => [$left->entry_id, $right->entry_id]];
		if ($left->team_id > 0 && $right->team_id > 0) {
			$teams = [$left->team_id, $right->team_id];
			$rows = $db->setQuery($db->getQuery(true)->select(['id', 'project_id', 'team_id'])
				->from($db->quoteName('#__joomleague_project_entry'))->where('published = 1')->where("entry_kind = 'team'")
				->whereIn('team_id', $teams, ParameterType::INTEGER))->loadObjectList();
			$byProject = [];
			foreach ($rows as $row) {
				$byProject[(int) $row->project_id][(int) $row->team_id][] = (int) $row->id;
			}
			foreach ($byProject as $id => $teamEntries) {
				if (count($teamEntries) === 2 && $id !== $projectId && PublicAccess::projectAllowed($db, $id)) {
					$scopes[$id] = array_merge(...array_values($teamEntries));
				}
			}
		}
		$history = [];
		foreach ($scopes as $id => $entries) {
			foreach ($reader->forProject($id, $entries, $viewLevels) as $event) {
				if ($event['id'] === $item['id'] || !$event['played'] || $event['status_code'] === 'cancelled' || count($event['participants']) !== 2) {
					continue;
				}
				$sides = array_map(static fn (array $p): int => (int) $p['entry_id'], $event['participants']);
				if (count(array_intersect($sides, $entries)) !== 2) {
					continue;
				}
				$history[] = $event;
			}
		}
		usort($history, static fn (array $a, array $b): int => strcmp((string) $b['scheduled_start'], (string) $a['scheduled_start']) ?: $b['id'] <=> $a['id']);

		return array_slice($history, 0, $count);
	}

	/**
	 * Current standings rows of both sides in the default scope of the whole project, with the metric definitions
	 * of the profile contract. Null when the project has no current table.
	 *
	 * @param  list<int>  $entryIds
	 * @return array{metrics:list<array<string,mixed>>,rows:array<int,object>}|null
	 */
	private static function standings(DatabaseInterface $db, int $projectId, array $entryIds): ?array
	{
		try {
			$reader = new StandingsReader($db);
			$context = $reader->describe($projectId, null);
			$current = $reader->current($projectId, null, (string) $context['default_scope']);
		} catch (\Throwable) {
			return null;
		}
		$rows = [];
		foreach ($current['rows'] as $row) {
			if (in_array((int) $row->project_entry_id, $entryIds, true)) {
				$rows[(int) $row->project_entry_id] = $row;
			}
		}
		if ($rows === []) {
			return null;
		}
		$metrics = array_values(array_filter($context['contract']['metrics'] ?? [],
			static fn ($metric): bool => is_array($metric) && is_string($metric['code'] ?? null) && ($metric['operation'] ?? '') !== 'status_order'));

		return ['metrics' => $metrics, 'rows' => $rows];
	}

	/**
	 * Highest win and highest loss of an entry by numeric score margin in played paired matches.
	 *
	 * @param  list<array<string,mixed>>  $events
	 * @return array{win:?array<string,mixed>,loss:?array<string,mixed>}
	 */
	public static function extremes(array $events, int $entryId, ?int $slot = null): array
	{
		$best = ['win' => null, 'loss' => null];
		$margins = ['win' => 0.0, 'loss' => 0.0];
		foreach ($events as $event) {
			if (!$event['played'] || $event['status_code'] === 'cancelled' || count($event['participants']) !== 2) {
				continue;
			}
			[$a, $b] = $event['participants'];
			[$own, $other] = (int) $a['entry_id'] === $entryId ? [$a, $b] : ((int) $b['entry_id'] === $entryId ? [$b, $a] : [null, null]);
			if ($own === null || !is_numeric($own['root_value'] ?? null) || !is_numeric($other['root_value'] ?? null)) {
				continue;
			}
			// JL3 also showed the highest results at home (slot 1) and away (slot 2) separately.
			if ($slot !== null && (int) $own['slot'] !== $slot) {
				continue;
			}
			$margin = (float) $own['root_value'] - (float) $other['root_value'];
			$kind = $margin > 0 ? 'win' : ($margin < 0 ? 'loss' : null);
			if ($kind !== null && abs($margin) > $margins[$kind]) {
				$margins[$kind] = abs($margin);
				$best[$kind] = $event;
			}
		}

		return $best;
	}

	/**
	 * Played matches of one entry with numeric root scores, optionally only at home (slot 1) or away (slot 2).
	 *
	 * @return array{played:int,wins:int,draws:int,losses:int,scored:float,conceded:float}
	 */
	public static function record(array $events, int $entryId, ?int $slot = null): array
	{
		$record = ['played' => 0, 'wins' => 0, 'draws' => 0, 'losses' => 0, 'scored' => 0.0, 'conceded' => 0.0];
		foreach ($events as $event) {
			if (!$event['played'] || $event['status_code'] === 'cancelled' || count($event['participants']) !== 2) continue;
			[$a, $b] = $event['participants'];
			[$own, $other] = (int) $a['entry_id'] === $entryId ? [$a, $b] : ((int) $b['entry_id'] === $entryId ? [$b, $a] : [null, null]);
			if ($own === null || ($slot !== null && (int) $own['slot'] !== $slot)
				|| !is_numeric($own['root_value'] ?? null) || !is_numeric($other['root_value'] ?? null)) continue;
			$for = (float) $own['root_value'];
			$against = (float) $other['root_value'];
			$record['played']++;
			$record[$for > $against ? 'wins' : ($for < $against ? 'losses' : 'draws')]++;
			$record['scored'] += $for;
			$record['conceded'] += $against;
		}

		return $record;
	}

	/**
	 * JL3 "chances" of the two sides in percent, from wins, losses, matches and scores; null without played matches.
	 *
	 * @return array{0:float,1:float}|null
	 */
	public static function chances(array $first, array $second): ?array
	{
		if ($first['played'] < 1 || $second['played'] < 1) return null;
		$a = 100 * $first['wins'] / $first['played'] + 100 * $second['losses'] / $second['played'];
		$b = 100 * $second['wins'] / $second['played'] + 100 * $first['losses'] / $first['played'];
		$c = $first['scored'] / $first['played'] + $second['conceded'] / $second['played'];
		$d = $second['scored'] / $second['played'] + $first['conceded'] / $first['played'];
		if ($a + $b <= 0 || $c + $d <= 0) return null;
		[$a, $b] = [round(10000 * $a / ($a + $b)), round(10000 * $b / ($a + $b))];
		[$c, $d] = [round(10000 * $c / ($c + $d)), round(10000 * $d / ($c + $d))];

		return [round(($a + $c) / 200, 2), round(($b + $d) / 200, 2)];
	}

	/** Matches of one entry scheduled before the next match, oldest first, at most $count. */
	public static function recent(array $events, int $entryId, string $before, int $nextId, int $count): array
	{
		$rows = array_values(array_filter($events, static fn (array $event): bool => (int) $event['id'] !== $nextId
			&& $event['scheduled_start'] !== null && strcmp((string) $event['scheduled_start'], $before) < 0
			&& in_array($entryId, array_map(static fn (array $p): int => (int) $p['entry_id'], $event['participants']), true)));
		usort($rows, static fn (array $x, array $y): int => strcmp((string) $y['scheduled_start'], (string) $x['scheduled_start']) ?: $y['id'] <=> $x['id']);

		return array_reverse(array_slice($rows, 0, max(0, $count)));
	}
}
