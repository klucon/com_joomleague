<?php

declare(strict_types=1);

/**
 * @package     Joomleague.Site
 * @subpackage  com_joomleague
 *
 * @copyright   (C) 2026 Ondřej Klučka (https://klucon.cz). All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomleague\Component\Joomleague\Site\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomleague\Component\Joomleague\Administrator\Service\ProjectGroupRepository;
use Joomleague\Component\Joomleague\Domain\Service\DecimalDisplayFormatter;
use Joomleague\Component\Joomleague\Domain\Service\GroupMatchPolicy;
use Joomleague\Component\Joomleague\Domain\Service\ProgrammeReader;
use Joomleague\Component\Joomleague\Domain\Service\ProgrammeScopeResolver;
use Joomleague\Component\Joomleague\Domain\Service\StandingsReader;
use Joomleague\Component\Joomleague\Site\Service\MatchOfficials;
use Joomleague\Component\Joomleague\Site\Service\ProjectTemplateProvider;
use Joomleague\Component\Joomleague\Site\Service\StandingsParticipantLabels;

/**
 * Reads one project entry's own fixture list (past + future matches) for
 * the site "teamplan" view — third real site page, after "standings" and
 * "results". Read-only: reuses the same MatchesReader a future
 * mod_joomleague_matches module and the "clubplan"/"nextmatch" views will
 * share, per the shared domain layer rule (see docs/FRONTEND_MODULE_ROADMAP.md).
 */
final class TeamplanModel extends BaseDatabaseModel
{
    protected function populateState($ordering = null, $direction = null)
    {
        $input = Factory::getApplication()->getInput();

        // project_id/entry_id are "request" menu-item fields (part of the
        // menu item's own link query string), not "params".
        $this->setState('project_id', $input->getInt('project_id', 0));
        $this->setState('entry_id', $input->getInt('entry_id', 0));
        $this->setState('outcome', $input->getCmd('outcome', ''));
    }

    /** @return array<string,mixed> */
    public function getPlan(): array
    {
        $projectId = (int) $this->getState('project_id');
        $entryId = (int) $this->getState('entry_id');

        if ($projectId < 1) {
            return ['error' => 'COM_JOOMLEAGUE_TEAMPLAN_NO_PROJECT'];
        }

        if ($entryId < 1) {
            return ['error' => 'COM_JOOMLEAGUE_TEAMPLAN_NO_ENTRY'];
        }

        Factory::getApplication()->bootComponent('com_joomleague');

		$database = Factory::getContainer()->get(DatabaseInterface::class);
		if (!\Joomleague\Component\Joomleague\Site\Service\PublicAccess::projectAllowed($database, $projectId)) {
			return ['error' => 'COM_JOOMLEAGUE_TEAMPLAN_UNAVAILABLE'];
		}
		$viewLevels = Factory::getApplication()->getIdentity()->getAuthorisedViewLevels();
		$entryIds = (new ProgrammeScopeResolver($database))->resolve($projectId, 'entry', $entryId, $viewLevels);
		if ($entryIds === []) {
            return ['error' => 'COM_JOOMLEAGUE_TEAMPLAN_UNAVAILABLE'];
        }

		// PDO may normalize a bound integer to a string; preserve the domain ID for strict comparisons.
		$entryQueryId = $entryId;
		$entry = $database->setQuery(
			$database->getQuery(true)
				->select([
					'entry.id', 'entry.entry_kind', 'entry.picture', 'entry.notes',
					'COALESCE(NULLIF(entry.display_name, \'\'), team.name, NULLIF(TRIM(CONCAT(person.first_name, \' \', person.last_name)), \'\'), CONCAT(\'ID \', entry.id)) AS display_name',
				])
				->from($database->quoteName('#__joomleague_project_entry', 'entry'))
				->leftJoin($database->quoteName('#__joomleague_team', 'team') . ' ON team.id = entry.team_id')
				->leftJoin($database->quoteName('#__joomleague_person', 'person') . ' ON person.id = entry.person_id')
				->where('entry.id = :entryId')
				->bind(':entryId', $entryQueryId, ParameterType::INTEGER)
		)->loadObject();
		$events = (new ProgrammeReader($database))->forProject($projectId, $entryIds, $viewLevels);
		$projectName = $events === [] ? '' : (string) $events[0]['project_name'];
		$outcome = (string) $this->getState('outcome');
		if ($outcome !== '') {
			if (!in_array($outcome, ['win', 'draw', 'loss'], true)) {
				return ['error' => 'COM_JOOMLEAGUE_TEAMPLAN_UNAVAILABLE'];
			}
			try {
				$contract = (new StandingsReader($database))->describe($projectId, null)['contract'];
			} catch (\Throwable $exception) {
				return ['error' => 'COM_JOOMLEAGUE_TEAMPLAN_UNAVAILABLE'];
			}
			if (($contract['mode'] ?? '') !== 'head_to_head' || ($contract['included_result_statuses'] ?? []) !== ['final']) {
				return ['error' => 'COM_JOOMLEAGUE_TEAMPLAN_UNAVAILABLE'];
			}
			$outcomeSource = (string) ($contract['outcome_source'] ?? 'root_numeric');
			$events = array_values(array_filter($events, static function (array $event) use ($entryId, $outcome, $outcomeSource): bool {
				if (!$event['played'] || !$event['included_in_standings'] || count($event['participants']) !== 2 || $event['status_code'] === 'cancelled') {
					return false;
				}
				[$left, $right] = $event['participants'];
				return (StandingsReader::matchOutcomes($left, $right, $outcomeSource)[$entryId] ?? null) === $outcome;
			}));
		}
		// Optional current team names (full, middle, short); stored snapshot names are never changed.
		$templateConfig = (new ProjectTemplateProvider($database))->resolve($projectId, 'teamplan');
		$nameFormat = (string) ($templateConfig['participant_name_format'] ?? 'snapshot');
		$labelRows = [];
		foreach ($events as $event) {
			foreach ($event['participants'] as $participant) {
				$labelRows[(int) $participant['entry_id']] = (object) ['project_entry_id' => (int) $participant['entry_id'], 'entry_name_snapshot' => (string) $participant['name']];
			}
		}
		if ($entry !== null) {
			$labelRows[(int) $entry->id] ??= (object) ['project_entry_id' => (int) $entry->id, 'entry_name_snapshot' => (string) $entry->display_name];
		}
		$labels = (new StandingsParticipantLabels($database))->labels($projectId, array_values($labelRows), $nameFormat);
		if ($entry !== null && isset($labels[(int) $entry->id])) {
			$entry->display_name = $labels[(int) $entry->id];
		}
		$matches = [];
		foreach ($events as $event) {
			$own = null;
			$opponents = [];
			foreach ($event['participants'] as $participant) {
				if ((int) $participant['entry_id'] === $entryId) {
					$own = $participant;
				} else {
					$opponents[] = $participant;
				}
			}
			if ($own === null) {
				continue;
			}
			$opponentScore = count($opponents) === 1 ? $opponents[0]['score'] : null;
			$favorite = (int) $own['is_favorite'] === 1;
			foreach ($opponents as $opponent) {
				$favorite = $favorite || (int) $opponent['is_favorite'] === 1;
			}
			$matches[] = [
				'match_id' => (int) $event['id'],
				'round_name' => (string) $event['round_name'],
				'scheduled_start' => $event['scheduled_start'],
				'venue' => $event['venue_name'],
				'attendance' => $event['attendance'],
				'meeting_time' => $event['meeting_time'],
				'match_number' => $event['match_number'],
				'timezone' => $event['timezone'],
				'project_timezone' => $event['project_timezone'],
				'paired' => $event['contest_type'] === 'head_to_head' && count($event['participants']) === 2,
				'is_home' => (int) $own['slot'] === 1,
				'opponent' => implode(', ', array_map(static fn (array $o): string => $labels[(int) $o['entry_id']] ?? (string) $o['name'], $opponents)),
				'own_score' => $own['score'],
				'opponent_score' => $opponentScore,
				'played' => (bool) $event['played'],
				'status_code' => (string) $event['status_code'],
				'own_participant_id' => (int) $own['participant_id'],
				'opponent_participant_id' => count($opponents) === 1 ? (int) $opponents[0]['participant_id'] : null,
				'favorite' => $favorite,
				'stage_id' => (int) $event['stage_id'],
				// JL3 venue alert: the venue belongs to a known club that is not the home side's club.
				'venue_unusual' => self::venueUnusual($event),
				'entry_ids' => array_map(static fn (array $p): int => (int) $p['entry_id'], $event['participants']),
				'groups' => [],
				'officials' => [],
				'events' => [],
				'opponent_entry_id' => count($opponents) === 1 ? (int) $opponents[0]['entry_id'] : 0,
				'opponent_team_id' => count($opponents) === 1 ? (int) $opponents[0]['team_id'] : 0,
				'opponent_club_id' => count($opponents) === 1 ? (int) $opponents[0]['club_id'] : 0,
				'opponent_favorite' => count($opponents) === 1 && (int) $opponents[0]['is_favorite'] === 1,
				'segments' => [],
			];
		}

        $params = Factory::getApplication()->getParams();
        $scope = (string) $params->get('scope', 'all');
        // Menu items saved before the project default existed keep their explicit choice (0 or 1);
        // an empty value follows the project template setting.
        $orderOverride = (string) $params->get('order_desc', '');
        $orderDesc = $orderOverride === ''
            ? $templateConfig['programme_sort'] === 'descending'
            : $orderOverride === '1';
        $payload = null;
        if (($templateConfig['programme_show_officials'] ?? false) || ($templateConfig['programme_show_events'] ?? false)) {
            // bind() takes a reference and the PostgreSQL driver turns the bound variable into a string; bind a copy.
            $profileProjectId = $projectId;
            $payload = (string) $database->setQuery($database->getQuery(true)->select('profile_version.payload_json')
                ->from($database->quoteName('#__joomleague_project', 'project'))
                ->innerJoin($database->quoteName('#__joomleague_sport_profile_version', 'profile_version') . ' ON profile_version.id = project.profile_version_id')
                ->where('project.id = :projectId')->bind(':projectId', $profileProjectId, ParameterType::INTEGER))->loadResult();
        }
        if ($templateConfig['programme_show_events'] ?? false) {
            $matches = self::attachEvents($database, $matches);
        }
        if ($templateConfig['programme_show_officials'] ?? false) {
            $officials = (new MatchOfficials($database))->forMatches(array_column($matches, 'match_id'), MatchOfficials::roleLabels((string) $payload));
            foreach ($matches as &$match) {
                $match['officials'] = $officials[$match['match_id']] ?? [];
            }
            unset($match);
        }
        if ($templateConfig['programme_show_group'] ?? false) {
            $matches = self::attachGroups($database, $projectId, $matches);
        }
        if ($templateConfig['programme_show_period_scores'] ?? false) {
            $matches = self::attachSegments($database, $matches);
        }
        $limit = (int) $params->get('limit', 0);
        $highlightNext = (int) $params->get('highlight_next', 1) === 1;

        // "Upcoming" means an unplayed match that is actually ahead of us in
        // time — not just any match without a recorded score. Historical
        // imports can contain old matches that were simply never entered
        // (no result), which the plain !played check alone would wrongly
        // treat as "upcoming"/"next" even though their date is years in the
        // past (found live while testing: a 2021 match was picked as "the
        // next match" on a 2026 page). "Played" stays purely score-based —
        // that fact is unambiguous regardless of date.
        $now = Factory::getDate()->toSql();
        $isFuture = static fn (array $m): bool => !$m['played'] && $m['status_code'] !== 'cancelled' && $m['scheduled_start'] !== null && $m['scheduled_start'] >= $now;

        // Resolved against the full, chronologically-ascending list — before
        // scope filtering or the display limit slice it below — since "the
        // next match" is an absolute fact about the schedule, not something
        // that should shift depending on how the page happens to be filtered.
        $nextMatchId = null;
        foreach ($matches as $match) {
            if ($isFuture($match)) {
                $nextMatchId = $match['match_id'];
                break;
            }
        }

        if ($outcome === '' && $scope === 'upcoming') {
            $matches = array_values(array_filter($matches, $isFuture));
        } elseif ($outcome === '' && $scope === 'played') {
            $matches = array_values(array_filter($matches, static fn (array $m): bool => $m['played']));
        }

        if ($orderDesc) {
            $matches = array_reverse($matches);
        }

        if ($limit > 0) {
            $matches = array_slice($matches, 0, $limit);
        }

        return [
			'project_id' => $projectId,
			'project_name' => $projectName,
            'entry' => $entry,
            'matches' => $matches,
            'show_venue' => (int) $params->get('show_venue', 1) === 1,
            'show_round' => (int) $params->get('show_round', 1) === 1,
            'highlight_next' => $highlightNext,
			'show_calendar' => (int) $params->get('show_calendar', 1) === 1,
            'next_match_id' => $nextMatchId,
            'order_desc' => $orderDesc,
            'profile' => is_array($decoded = json_decode((string) $payload, true)) ? $decoded : [],
            'outcome' => $outcome,
        ];
    }

    /**
     * Period and set scores of played paired matches, in segment order. Race splits are not programme content.
     *
     * @param  list<array<string,mixed>>  $matches
     * @return list<array<string,mixed>>
     */
    private static function attachSegments(DatabaseInterface $database, array $matches): array
    {
        $ids = array_values(array_map(static fn (array $m): int => $m['match_id'],
            array_filter($matches, static fn (array $m): bool => $m['played'] && $m['opponent_participant_id'] !== null)));
        if ($ids === []) {
            return $matches;
        }
        $rows = $database->setQuery(
            $database->getQuery(true)
                ->select(['segment.id AS segment_id', 'segment.match_id', 'segment.level_code', 'segment.sequence_number',
                    'value.participant_id', 'value.numeric_value', 'value.text_value'])
                ->from($database->quoteName('#__joomleague_match_score_segment', 'segment'))
                ->innerJoin($database->quoteName('#__joomleague_match_score_value', 'value') . ' ON value.segment_id = segment.id')
                ->where('segment.parent_id IS NOT NULL')
                ->whereIn('segment.match_id', $ids, ParameterType::INTEGER)
                ->order('segment.match_id ASC, segment.sequence_number ASC, segment.id ASC')
        )->loadObjectList();
        $segments = [];
        foreach ($rows as $row) {
            if (in_array((string) $row->level_code, ['split', 'lap'], true)) {
                continue;
            }
            $segments[(int) $row->match_id][(int) $row->segment_id] ??= ['level_code' => (string) $row->level_code, 'sequence_number' => (int) $row->sequence_number, 'values' => []];
            $segments[(int) $row->match_id][(int) $row->segment_id]['values'][(int) $row->participant_id] = $row->numeric_value !== null
                ? DecimalDisplayFormatter::format((string) $row->numeric_value) : (string) $row->text_value;
        }
        foreach ($matches as &$match) {
            $match['segments'] = $match['played'] && $match['opponent_participant_id'] !== null ? array_values($segments[$match['match_id']] ?? []) : [];
        }
        unset($match);

        return $matches;
    }

    /**
     * Public groups (JL3 divisions) a match belongs to under each group's results policy. Only the most specific
     * matching groups are kept, so a parent that merely includes its children is not repeated.
     *
     * @param  list<array<string,mixed>>  $matches
     * @return list<array<string,mixed>>
     */
    public static function attachGroups(DatabaseInterface $database, int $projectId, array $matches): array
    {
        $repository = new ProjectGroupRepository($database);
        $byStage = [];
        foreach (array_unique(array_column($matches, 'stage_id')) as $stageId) {
            try {
                foreach ($repository->all($projectId, (int) $stageId, true) as $group) {
                    $members = $repository->resultsMemberIds($projectId, (int) $stageId, (int) $group->id, true);
                    $byStage[(int) $stageId][(int) $group->id] = ['id' => (int) $group->id, 'name' => (string) $group->name,
                        'parent_id' => $group->parent_id === null ? 0 : (int) $group->parent_id,
                        'matcher' => GroupMatchPolicy::matcher((string) ($group->results_policy ?? $group->match_policy), $members)];
                }
            } catch (\InvalidArgumentException) {
                $byStage[(int) $stageId] = [];
            }
        }
        foreach ($matches as &$match) {
            $hits = [];
            foreach ($byStage[$match['stage_id']] ?? [] as $id => $group) {
                if (($group['matcher'])($match['entry_ids'])) {
                    $hits[$id] = $group;
                }
            }
            foreach ($hits as $group) {
                unset($hits[$group['parent_id']]);
            }
            $match['groups'] = array_values(array_map(static fn (array $g): array => ['id' => $g['id'], 'name' => $g['name']], $hits));
        }
        unset($match);

        return $matches;
    }

    /** True only when both the venue owner and the home (slot 1) club are known and differ. */
    public static function venueUnusual(array $event): bool
    {
        $owner = $event['venue_owner_club_id'] ?? null;
        if ($owner === null || $owner < 1) {
            return false;
        }
        foreach ($event['participants'] as $participant) {
            if ((int) $participant['slot'] === 1) {
                return (int) $participant['club_id'] > 0 && (int) $participant['club_id'] !== $owner;
            }
        }
        return false;
    }

    /**
     * Published events of played matches in match order (phase, clock, sequence), like the match report.
     *
     * @param  list<array<string,mixed>>  $matches
     * @return list<array<string,mixed>>
     */
    public static function attachEvents(DatabaseInterface $database, array $matches): array
    {
        $ids = array_values(array_map(static fn (array $m): int => $m['match_id'], array_filter($matches, static fn (array $m): bool => $m['played'])));
        if ($ids === []) {
            return $matches;
        }
        $rows = $database->setQuery(
            $database->getQuery(true)
                ->select(['event.match_id', 'event.event_code', 'event.event_name_key', 'event.match_participant_id', 'event.primary_name_snapshot',
                    'event.clock_value', 'event.clock_unit', 'event.text_value', 'event.notes'])
                ->from($database->quoteName('#__joomleague_match_event', 'event'))
                ->whereIn('event.match_id', $ids, ParameterType::INTEGER)->where('event.published = 1')
                ->order(['event.match_id ASC', 'COALESCE(event.phase_sequence, 0) ASC', 'CASE WHEN event.clock_value IS NULL THEN 1 ELSE 0 END ASC',
                    'event.clock_value ASC', 'event.sequence_number ASC', 'event.id ASC'])
        )->loadObjectList();
        $events = [];
        foreach ($rows as $row) {
            $events[(int) $row->match_id][] = $row;
        }
        foreach ($matches as &$match) {
            $match['events'] = $match['played'] ? ($events[$match['match_id']] ?? []) : [];
        }
        unset($match);

        return $matches;
    }
}
