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

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomleague\Component\Joomleague\Domain\Service\ProjectRoundClock;
use Joomleague\Component\Joomleague\Site\Model\TeamplanModel;

/**
 * Results page template (JL3 results): one round at a time, participants without a match, officials, events, groups,
 * participant names and pictures, unusual venues and running matches.
 */
final class ResultsPagePresentation
{
	public function __construct(private readonly DatabaseInterface $db) {}

	/**
	 * @param array<string,mixed> $results ResultsModel::getResults() with rounds in display order
	 * @param array<string,mixed> $config resolved results template
	 * @return array<string,mixed> results with the shown rounds and the round navigation
	 */
	public function apply(array $results, array $config, int $requestedRoundId, \DateTimeImmutable $now): array
	{
		$projectId = (int) $results['project']->id;
		$rounds = $results['rounds'] ?? [];
		$results['round_options'] = [];
		$results['selected_round_id'] = 0;
		$results['previous_round_id'] = 0;
		$results['next_round_id'] = 0;
		if (($config['results_round_mode'] ?? 'all') === 'single' && $rounds !== []) {
			$ids = array_map(static fn (array $round): int => (int) $round['id'], $rounds);
			$selected = in_array($requestedRoundId, $ids, true) ? $requestedRoundId : $this->currentRoundId($projectId, $rounds, $now);
			$index = (int) array_search($selected, $ids, true);
			$results['round_options'] = array_map(static fn (array $round): array => ['id' => (int) $round['id'], 'name' => (string) $round['name'],
				'number' => (int) $round['number'], 'stage_name' => (string) $round['stage_name']], $rounds);
			$results['selected_round_id'] = $ids[$index];
			$results['previous_round_id'] = $ids[$index - 1] ?? 0;
			$results['next_round_id'] = $ids[$index + 1] ?? 0;
			$rounds = [$rounds[$index]];
		}

		$profile = [];
		if (($config['results_show_officials'] ?? false) || ($config['results_show_events'] ?? false) || ($config['results_mark_live'] ?? false)) {
			$profileProjectId = $projectId; // bound by reference; the PostgreSQL driver may turn it into a string
			$payload = (string) $this->db->setQuery($this->db->getQuery(true)->select('profile_version.payload_json')
				->from($this->db->quoteName('#__joomleague_project', 'project'))
				->innerJoin($this->db->quoteName('#__joomleague_sport_profile_version', 'profile_version') . ' ON profile_version.id = project.profile_version_id')
				->where('project.id = :projectId')->bind(':projectId', $profileProjectId, ParameterType::INTEGER))->loadResult();
			$profile = json_decode($payload, true) ?: [];
			$results['profile_payload'] = $payload;
		}
		$results['profile'] = $profile;

		$items = [];
		foreach ($rounds as $round) {
			foreach ($round['items'] as $item) {
				$items[(int) $item->id] = $item;
			}
		}
		$matches = array_map(static fn (object $item): array => ['match_id' => (int) $item->id, 'stage_id' => (int) $item->stage_id,
			'played' => $item->result_status === 'final',
			'entry_ids' => array_values(array_filter(array_map(static fn (object $p): int => (int) $p->project_entry_id, $item->participants)))], array_values($items));

		$officials = ($config['results_show_officials'] ?? false) && $items !== []
			? (new MatchOfficials($this->db))->forMatches(array_keys($items), MatchOfficials::roleLabels((string) ($results['profile_payload'] ?? ''))) : [];
		$events = [];
		if (($config['results_show_events'] ?? false) && $matches !== []) {
			foreach (TeamplanModel::attachEvents($this->db, $matches) as $match) {
				$events[$match['match_id']] = $match['events'] ?? [];
			}
		}
		$groups = [];
		if (($config['results_show_group'] ?? false) && $matches !== []) {
			foreach (TeamplanModel::attachGroups($this->db, $projectId, $matches) as $match) {
				$groups[$match['match_id']] = $match['groups'] ?? [];
			}
		}

		$clubIds = [];
		foreach ($items as $item) {
			foreach ($item->participants as $participant) {
				if ((int) $participant->club_id > 0) $clubIds[] = (int) $participant->club_id;
			}
		}
		$freeByRound = ($config['results_show_free_participants'] ?? false) ? $this->freeParticipants($projectId, $rounds, $results['group'] ?? null, $results['group_member_ids'] ?? []) : [];
		foreach ($freeByRound as $free) {
			foreach ($free as $entry) {
				if ((int) $entry->club_id > 0) $clubIds[] = (int) $entry->club_id;
			}
		}
		$clubs = $this->clubs($clubIds);

		$format = (string) ($config['participant_name_format'] ?? 'snapshot');
		$structure = $profile['match']['structure'] ?? ($profile['match_structure'] ?? []);
		foreach ($rounds as &$round) {
			foreach ($round['items'] as $item) {
				$id = (int) $item->id;
				$item->officials = $officials[$id] ?? [];
				$item->events = $events[$id] ?? [];
				$item->groups = $groups[$id] ?? [];
				$item->favorite = false;
				$homeClub = 0;
				foreach ($item->participants as $participant) {
					$participant->name = self::name($participant, $format);
					$participant->club_logo = (string) ($clubs[(int) $participant->club_id]->logo_small ?? '');
					$participant->country_code = (string) ($participant->person_country_code ?: ($clubs[(int) $participant->club_id]->country_code ?? ''));
					$participant->favorite = (int) $participant->is_favorite === 1;
					$item->favorite = $item->favorite || $participant->favorite;
					if ((int) $participant->slot_number === 1) $homeClub = (int) $participant->club_id;
				}
				$owner = (int) ($item->venue_owner_club_id ?? 0);
				$item->venue_unusual = $owner > 0 && $homeClub > 0 && $homeClub !== $owner;
				$item->live = ($config['results_mark_live'] ?? false) && $item->result_status !== 'final'
					&& !in_array((string) $item->status_code, ['cancelled', 'postponed', 'abandoned'], true)
					? LiveMatchClock::state($item->scheduled_start, is_array($structure) ? $structure : [], $item->duration_minutes === null ? null : (int) $item->duration_minutes, $now) : null;
			}
			$round['free_participants'] = array_map(static function (object $entry) use ($clubs, $format): object {
				$entry->name = self::name($entry, $format);
				$entry->club_logo = (string) ($clubs[(int) $entry->club_id]->logo_small ?? '');
				return $entry;
			}, $freeByRound[(int) $round['id']] ?? []);
		}
		unset($round);
		$results['rounds'] = $rounds;

		return $results;
	}

	/** Display name by the template's name format; the entry name (snapshot) stays the fallback. */
	private static function name(object $participant, string $format): string
	{
		$fallback = (string) ($participant->display_name ?? '') ?: (string) ($participant->name ?? '');
		$team = (string) ($participant->team_name ?? '');
		return match ($format) {
			'team_full' => $team ?: $fallback,
			'middle' => (string) ($participant->middle_name ?? '') ?: ($team ?: $fallback),
			'short' => (string) ($participant->short_name ?? '') ?: ($team ?: $fallback),
			default => (string) ($participant->name ?? '') ?: $fallback,
		};
	}

	/** @param list<array<string,mixed>> $rounds */
	private function currentRoundId(int $projectId, array $rounds, \DateTimeImmutable $now): int
	{
		$ids = array_map(static fn (array $round): int => (int) $round['id'], $rounds);
		$db = $this->db;
		$projectParam = $projectId;
		$project = $db->setQuery($db->getQuery(true)->select(['current_round_mode', 'manual_round_id', 'auto_advance_seconds', 'timezone'])
			->from($db->quoteName('#__joomleague_project'))->where('id = :project')->bind(':project', $projectParam, ParameterType::INTEGER))->loadObject();
		if ($project !== null) {
			$clock = new ProjectRoundClock($db);
			$clockRounds = array_values(array_filter($clock->rounds($projectId), static fn (object $round): bool => in_array((int) $round->id, $ids, true)));
			$matches = [];
			if (in_array((string) $project->current_round_mode, ['first_match', 'last_match'], true)) {
				foreach (array_unique(array_map(static fn (object $round): int => (int) $round->stage_id, $clockRounds)) as $stageId) {
					$matches = array_merge($matches, $clock->scheduledMatches($projectId, $stageId));
				}
			}
			try {
				$zone = new \DateTimeZone((string) ($project->timezone ?: 'UTC'));
				$selected = $clockRounds === [] ? null : ProjectRoundClock::activeRoundId($clockRounds, $matches, (string) $project->current_round_mode,
					(int) ($project->manual_round_id ?? 0) ?: null, (int) ($project->auto_advance_seconds ?? 0), $zone, $now);
				if ($selected !== null && in_array((int) $selected, $ids, true)) {
					return (int) $selected;
				}
			} catch (\Exception) {
			}
		}
		// Without a current round: the first round that is not complete, otherwise the last one.
		foreach ($rounds as $round) {
			foreach ($round['items'] as $item) {
				if ($item->result_status !== 'final' && (string) $item->status_code !== 'cancelled') {
					return (int) $round['id'];
				}
			}
		}
		return $ids[count($ids) - 1];
	}

	/**
	 * Published entries of each round's stage that have no match in the round (JL3 free teams).
	 *
	 * @param list<array<string,mixed>> $rounds
	 * @param list<int> $groupMemberIds
	 * @return array<int,list<object>>
	 */
	private function freeParticipants(int $projectId, array $rounds, ?object $group, array $groupMemberIds): array
	{
		$db = $this->db;
		$free = [];
		foreach ($rounds as $round) {
			$projectParam = $projectId;
			$query = $db->getQuery(true)
				->select(['entry.id', 'entry.id AS project_entry_id', 'entry.display_name', 'entry.is_favorite', 'team.name AS team_name', 'team.middle_name',
					'team.short_name', 'person.first_name', 'person.last_name', 'COALESCE(team.club_id, person.club_id) AS club_id'])
				->from($db->quoteName('#__joomleague_project_entry', 'entry'))
				->leftJoin($db->quoteName('#__joomleague_team', 'team') . ' ON team.id = entry.team_id AND team.published = 1 AND ' . PublicAccess::condition($db, 'team'))
				->leftJoin($db->quoteName('#__joomleague_person', 'person') . ' ON person.id = entry.person_id AND person.published = 1 AND ' . PublicAccess::condition($db, 'person'))
				->where('entry.project_id = :project')->where('entry.published = 1')
				->where("((entry.entry_kind = 'team' AND team.id IS NOT NULL) OR (entry.entry_kind = 'person' AND person.id IS NOT NULL))")
				->bind(':project', $projectParam, ParameterType::INTEGER)
				->order('entry.display_name ASC, entry.id ASC');
			if ($round['entry_selection_mode'] === 'explicit') {
				$stageParam = (int) $round['stage_id'];
				$query->innerJoin($db->quoteName('#__joomleague_stage_entry', 'stage_entry') . ' ON stage_entry.entry_id = entry.id')
					->where('stage_entry.stage_id = :stage')->bind(':stage', $stageParam, ParameterType::INTEGER);
			}
			if ($group !== null) {
				if ($groupMemberIds === []) {
					continue;
				}
				$query->whereIn('entry.id', array_map('intval', $groupMemberIds), ParameterType::INTEGER);
			}
			$playing = [];
			foreach ($round['items'] as $item) {
				foreach ($item->participants as $participant) {
					$playing[(int) $participant->project_entry_id] = true;
				}
			}
			foreach ($db->setQuery($query)->loadObjectList() as $entry) {
				if (isset($playing[(int) $entry->id])) continue;
				$person = trim((string) $entry->first_name . ' ' . (string) $entry->last_name);
				$entry->name = (string) ($entry->display_name ?: $entry->team_name ?: $person);
				$free[(int) $round['id']][] = $entry;
			}
		}
		return $free;
	}

	/** @param list<int> $ids @return array<int,object> */
	private function clubs(array $ids): array
	{
		$ids = array_values(array_unique(array_filter($ids)));
		if ($ids === []) return [];
		$db = $this->db;
		$clubs = [];
		foreach ($db->setQuery($db->getQuery(true)->select(['club.id', 'club.logo_small', 'club.country_code'])
			->from($db->quoteName('#__joomleague_club', 'club'))->whereIn('club.id', $ids, ParameterType::INTEGER)
			->where('club.published = 1')->where(PublicAccess::condition($db, 'club')))->loadObjectList() as $club) {
			$clubs[(int) $club->id] = $club;
		}
		return $clubs;
	}
}
