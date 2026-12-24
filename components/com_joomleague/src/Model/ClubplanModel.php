<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomleague\Component\Joomleague\Domain\Service\ProgrammeReader;
use Joomleague\Component\Joomleague\Domain\Service\ProgrammeDateWindow;
use Joomleague\Component\Joomleague\Domain\Service\ProgrammeScopeResolver;
use Joomleague\Component\Joomleague\Site\Service\MatchOfficials;
use Joomleague\Component\Joomleague\Site\Service\ProgrammePresentation;
use Joomleague\Component\Joomleague\Site\Service\ProjectTemplateProvider;
use Joomleague\Component\Joomleague\Site\Service\PublicAccess;
use Joomleague\Component\Joomleague\Site\Service\StandingsParticipantLabels;
use Joomleague\Component\Joomleague\Site\Service\StandingsParticipantMarks;

/** Read-only programme for all project entries belonging to one club. */
final class ClubplanModel extends BaseDatabaseModel
{
	protected function populateState($ordering = null, $direction = null): void
	{
		$input = Factory::getApplication()->getInput();
		$this->setState('project_id', $input->getInt('project_id', 0));
		$this->setState('club_id', $input->getInt('club_id', 0));
		$this->setState('entry_id', $input->getInt('entry_id', 0));
		$this->setState('period', $input->getCmd('period', ''));
	}

	/** @return array<string,mixed> */
	public function getPlan(): array
	{
		$projectId = (int) $this->getState('project_id');
		$clubId = (int) $this->getState('club_id');
		if ($projectId < 1) {
			return ['error' => 'COM_JOOMLEAGUE_CLUBPLAN_NO_PROJECT'];
		}
		if ($clubId < 1) {
			return ['error' => 'COM_JOOMLEAGUE_CLUBPLAN_NO_CLUB'];
		}

		$app = Factory::getApplication();
		$db = Factory::getContainer()->get(DatabaseInterface::class);
		if (!PublicAccess::projectAllowed($db, $projectId)) {
			return ['error' => 'COM_JOOMLEAGUE_CLUBPLAN_UNAVAILABLE'];
		}

		$viewLevels = $app->getIdentity()->getAuthorisedViewLevels();
		$viewLevels = array_values(array_unique(array_filter(array_map('intval', $viewLevels), static fn (int $id): bool => $id > 0)));
		$viewLevels = $viewLevels === [] ? [1] : $viewLevels;
		$club = $db->setQuery(
			$db->getQuery(true)
				->select(['club.id', 'club.name'])
				->from($db->quoteName('#__joomleague_club', 'club'))
				->where('club.id = :clubId')
				->where('club.published = 1')
				->where(PublicAccess::condition($db, 'club'))
				->bind(':clubId', $clubId, ParameterType::INTEGER)
		)->loadObject();
		if (!$club) {
			return ['error' => 'COM_JOOMLEAGUE_CLUBPLAN_UNAVAILABLE'];
		}

		$entryIds = (new ProgrammeScopeResolver($db))->resolve($projectId, 'club', $clubId, $viewLevels) ?? [];
		$entries = $this->loadEntries($db, $projectId, $entryIds, $viewLevels);
		$requestedEntryId = (int) $this->getState('entry_id');
		$selectedEntryId = in_array($requestedEntryId, $entryIds, true) ? $requestedEntryId : 0;
		$config = (new ProjectTemplateProvider($db))->resolve($projectId, 'clubplan');
		// bind() takes a reference and the PostgreSQL driver turns the bound variable into a string; bind a copy.
		$boundProjectId = $projectId;
		$project = $db->setQuery($db->getQuery(true)->select(['name', 'start_date', 'timezone'])
			->from($db->quoteName('#__joomleague_project'))->where('id = :id')->bind(':id', $boundProjectId, ParameterType::INTEGER))->loadObject();
		$zone = ProgrammePresentation::timezone($project->timezone, $app->get('offset', 'UTC'));
		$window = ProgrammeDateWindow::bounds($config, new \DateTimeImmutable('now', $zone), $project->start_date);
		$selectedEntries = $selectedEntryId > 0 ? [$selectedEntryId] : $entryIds;
		$events = (new ProgrammeReader($db))->forProject($projectId, $selectedEntries, $viewLevels, window: $window);

		$params = $app->getParams();
		$period = (string) $this->getState('period');
		if (!in_array($period, ['all', 'upcoming', 'played'], true)) {
			$period = (string) $params->get('scope', 'all');
		}
		if (!in_array($period, ['all', 'upcoming', 'played'], true)) {
			$period = 'all';
		}
		$now = Factory::getDate()->toSql();
		$events = array_values(array_filter($events, static function (array $event) use ($period, $now): bool {
			if ($period === 'played') {
				return (bool) $event['played'];
			}
			if ($period === 'upcoming') {
				return !$event['played'] && $event['scheduled_start'] !== null && $event['scheduled_start'] >= $now;
			}
			return true;
		}));

		$events = self::presentParticipants($db, $projectId, $events, $config);

		$side = $config['programme_club_scope'];
		$sides = ['home' => [], 'away' => []];
		if ($side !== 'both_sides') {
			$selectedSet = array_fill_keys($selectedEntries, true);
			foreach ($events as $event) {
				if ($event['contest_type'] !== 'head_to_head' || count($event['participants']) !== 2) continue;
				foreach ($event['participants'] as $participant) {
					if (isset($selectedSet[$participant['entry_id']])) {
						$sides[(int) $participant['slot'] === 1 ? 'home' : 'away'][] = $event;
					}
				}
			}
		}
		$groups = match ($side) {
			'separate_sides' => $sides,
			'home', 'away' => [$side => $sides[$side]],
			default => ['all' => $events],
		};
		$limit = max(0, (int) $params->get('limit', 0));
		foreach ($groups as &$items) {
			if ($config['programme_sort'] === 'descending') $items = array_reverse($items);
			if ($limit > 0) $items = array_slice($items, 0, $limit);
		}
		unset($items);

		return [
			'project_id' => $projectId,
			'project_name' => (string) $project->name,
			'club' => $club,
			'entries' => $entries,
			'events' => array_merge(...array_values($groups)),
			'programme_groups' => $groups,
			'programme_config' => $config,
			'selected_entry_id' => $selectedEntryId,
			'period' => $period,
			'show_round' => (int) $params->get('show_round', 1) === 1,
			'show_venue' => (int) $params->get('show_venue', 1) === 1,
			'show_calendar' => (int) $params->get('show_calendar', 1) === 1,
		];
	}

	/**
	 * Participant names, marks, favourites and officials of the programme (JL3 clubplan content, com_joomleague #163).
	 * Stored snapshot names are never changed; every addition is off by default.
	 *
	 * @param list<array<string,mixed>> $events
	 * @return list<array<string,mixed>>
	 */
	private static function presentParticipants(DatabaseInterface $db, int $projectId, array $events, array $config): array
	{
		$rows = [];
		foreach ($events as $event) {
			foreach ($event['participants'] as $participant) {
				$rows[(int) $participant['entry_id']] = (object) ['project_entry_id' => (int) $participant['entry_id'], 'entry_name_snapshot' => (string) $participant['name']];
			}
		}
		$rows = array_values($rows);
		$labels = (new StandingsParticipantLabels($db))->labels($projectId, $rows, (string) ($config['participant_name_format'] ?? 'snapshot'));
		$marks = ($config['participant_mark_source'] ?? 'none') === 'none' ? [] : (new StandingsParticipantMarks($db))->forEntries($projectId, $rows, $config);
		$officials = [];
		if ($config['programme_show_officials'] ?? false) {
			// bind() takes a reference and the PostgreSQL driver turns the bound variable into a string; bind a copy.
			$boundProjectId = $projectId;
			$payload = (string) $db->setQuery($db->getQuery(true)->select('profile_version.payload_json')
				->from($db->quoteName('#__joomleague_project', 'project'))
				->innerJoin($db->quoteName('#__joomleague_sport_profile_version', 'profile_version') . ' ON profile_version.id = project.profile_version_id')
				->where('project.id = :projectId')->bind(':projectId', $boundProjectId, ParameterType::INTEGER))->loadResult();
			$officials = (new MatchOfficials($db))->forMatches(array_map(static fn (array $event): int => (int) $event['id'], $events), MatchOfficials::roleLabels($payload));
		}
		foreach ($events as &$event) {
			$favorite = false;
			foreach ($event['participants'] as &$participant) {
				$entryId = (int) $participant['entry_id'];
				$participant['label'] = $labels[$entryId] ?? (string) $participant['name'];
				$participant['mark'] = $marks[$entryId]['mark'] ?? null;
				$favorite = $favorite || (int) ($participant['is_favorite'] ?? 0) === 1;
			}
			unset($participant);
			$event['favorite'] = $favorite;
			$event['officials'] = $officials[(int) $event['id']] ?? [];
		}
		unset($event);

		return $events;
	}

	/** @param list<int> $entryIds @param list<int> $viewLevels @return list<object> */
	private function loadEntries(DatabaseInterface $db, int $projectId, array $entryIds, array $viewLevels): array
	{
		if ($entryIds === []) {
			return [];
		}

		return $db->setQuery(
			$db->getQuery(true)
				->select(['entry.id', "COALESCE(NULLIF(entry.display_name, ''), team.name, CONCAT('ID ', entry.id)) AS display_name"])
				->from($db->quoteName('#__joomleague_project_entry', 'entry'))
				->innerJoin($db->quoteName('#__joomleague_team', 'team') . ' ON team.id = entry.team_id AND team.published = 1 AND team.access IN (' . implode(',', array_map('intval', $viewLevels)) . ')')
				->where('entry.project_id = :projectId')
				->whereIn('entry.id', $entryIds, ParameterType::INTEGER)
				->bind(':projectId', $projectId, ParameterType::INTEGER)
				->order('display_name ASC, entry.id ASC')
		)->loadObjectList();
	}
}
