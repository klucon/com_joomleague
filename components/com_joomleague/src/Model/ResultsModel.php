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
use Joomleague\Component\Joomleague\Domain\Service\GroupMatchPolicy;

/** Published programme items and finalized results for one project. */
final class ResultsModel extends BaseDatabaseModel
{
	protected function populateState($ordering = null, $direction = null): void
	{
		$input = Factory::getApplication()->getInput();
		$this->setState('project_id', $input->getInt('project_id', 0));
		$stageId = $input->getInt('stage_id', 0);
		$this->setState('stage_id', $stageId > 0 ? $stageId : null);
		$this->setState('group_id', $input->getInt('group_id', 0));
		$this->setState('round_id', $input->getInt('round_id', 0));
	}

	/** @return array<string,mixed> */
	public function getResults(): array
	{
		$projectId = (int) $this->getState('project_id');
		if ($projectId < 1) {
			return ['error' => 'COM_JOOMLEAGUE_RESULTS_NO_PROJECT'];
		}

		$db = Factory::getContainer()->get(DatabaseInterface::class);
		$project = $db->setQuery(
			$db->getQuery(true)
				->select(['project.id', 'project.name', 'project.timezone', 'sporttype.name AS sport_name'])
				->from($db->quoteName('#__joomleague_project', 'project'))
				->innerJoin($db->quoteName('#__joomleague_competition', 'competition') . ' ON competition.id = project.competition_id AND competition.published = 1')
				->innerJoin($db->quoteName('#__joomleague_season', 'season') . ' ON season.id = project.season_id AND season.published = 1')
				->innerJoin($db->quoteName('#__joomleague_sport_type', 'sporttype') . ' ON sporttype.id = project.sport_type_id AND sporttype.published = 1')
				->where('project.id = :projectId')->where('project.published = 1')
				->where(\Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'project'))
				->where(\Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'competition'))
				->where(\Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'season'))
				->bind(':projectId', $projectId, ParameterType::INTEGER)
		)->loadObject();

		if (!$project) {
			return ['error' => 'COM_JOOMLEAGUE_RESULTS_UNAVAILABLE'];
		}

		$stageId = $this->getState('stage_id');
		$groupId = (int) $this->getState('group_id');
		$stage = null;
		$group = null;
		$groups = [];
		$memberIds = [];
		try {
			if ($groupId < 0 || ($groupId > 0 && $stageId === null)) {
				throw new \InvalidArgumentException('A group requires a selected stage.');
			}
			if ($stageId !== null) {
				$stage = $db->setQuery($db->getQuery(true)
					->select(['id', 'name', 'entry_selection_mode'])
					->from($db->quoteName('#__joomleague_project_stage'))
					->where('id = :stage')->where('project_id = :project')->where('published = 1')
					->bind(':stage', $stageId, ParameterType::INTEGER)
					->bind(':project', $projectId, ParameterType::INTEGER))->loadObject();
				if (!$stage) throw new \InvalidArgumentException('Stage unavailable.');
				Factory::getApplication()->bootComponent('com_joomleague');
				$repository = new ProjectGroupRepository($db);
				$groups = $repository->all((int) $projectId, (int) $stageId, true);
				if ($groupId > 0) {
					$group = $repository->get((int) $projectId, (int) $stageId, $groupId, true);
					if (!is_object($group) || !in_array($group->match_policy, ['within_group', 'phase_results'], true)) {
						throw new \InvalidArgumentException('Group unavailable.');
					}
					// Publication gates selection, not historical descendant membership.
					$aggregatedIds = $repository->resultsMemberIds((int) $projectId, (int) $stageId, $groupId, false);
					if ($aggregatedIds !== []) {
						$eligible = $db->getQuery(true)->select('entry.id')
							->from($db->quoteName('#__joomleague_project_entry', 'entry'))
							->where('entry.project_id = :project')->where('entry.published = 1')
							->whereIn('entry.id', $aggregatedIds, ParameterType::INTEGER)
							->bind(':project', $projectId, ParameterType::INTEGER);
						if ($stage->entry_selection_mode === 'explicit') {
							$eligible->innerJoin($db->quoteName('#__joomleague_stage_entry', 'stage_entry') . ' ON stage_entry.entry_id = entry.id')
								->where('stage_entry.stage_id = :stage')->bind(':stage', $stageId, ParameterType::INTEGER);
						}
						$memberIds = array_values(array_unique(array_map('intval', $db->setQuery($eligible)->loadColumn())));
					}
				}
			}
		} catch (\Throwable $exception) {
			return ['error' => 'COM_JOOMLEAGUE_RESULTS_UNAVAILABLE'];
		}

		$query = $db->getQuery(true)
			->select([
				'item.id', 'item.round_id', 'item.match_number', 'item.scheduled_start', 'item.timezone',
				'item.attendance', 'item.status_code', 'item.duration_minutes', 'venue.name AS venue_name', 'venue.owner_club_id AS venue_owner_club_id',
				'round.name AS round_name', 'round.sequence_number AS round_number', 'round.start_date AS round_start_date', 'round.end_date AS round_end_date',
				'stage.id AS stage_id', 'stage.name AS stage_name', 'stage.stage_type', 'stage.entry_selection_mode',
				'result.status_code AS result_status', 'result.notes AS result_notes',
			])
			->from($db->quoteName('#__joomleague_project_match', 'item'))
			->innerJoin($db->quoteName('#__joomleague_project_stage', 'stage') . ' ON stage.id = item.stage_id AND stage.published = 1')
			->innerJoin($db->quoteName('#__joomleague_project_round', 'round') . ' ON round.id = item.round_id AND round.published = 1')
				->leftJoin($db->quoteName('#__joomleague_venue', 'venue') . ' ON venue.id = item.venue_id AND venue.published = 1 AND ' . \Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'venue'))
			->leftJoin($db->quoteName('#__joomleague_match_result', 'result') . " ON result.match_id = item.id AND result.status_code = 'final' AND item.status_code <> 'cancelled'")
			->where('item.project_id = :projectId')->where('item.published = 1')
			->bind(':projectId', $projectId, ParameterType::INTEGER)
			->order('stage.sequence_number ASC, stage.id ASC, round.sequence_number ASC, round.id ASC, item.scheduled_start ASC, item.id ASC');

		if ($stageId !== null) {
			$query->where('stage.id = :stageId')->bind(':stageId', $stageId, ParameterType::INTEGER);
		}

		$items = $db->setQuery($query)->loadObjectList();
		if ($items === []) {
			if ($groups !== []) {
				return ['project' => $project, 'stage' => $stage, 'group' => $group, 'available_groups' => $groups,
					'rounds' => [], 'show_venue' => (int) Factory::getApplication()->getParams()->get('show_venue', 1) === 1];
			}
			return ['error' => 'COM_JOOMLEAGUE_RESULTS_VIEW_EMPTY', 'project' => $project];
		}

		$itemIds = array_map(static fn (object $item): int => (int) $item->id, $items);
		$groupMatchIds = [];
		if ($group !== null) {
			$actualParticipants = $db->setQuery($db->getQuery(true)
				->select(['match_id', 'project_entry_id'])
				->from($db->quoteName('#__joomleague_match_participant'))
				->whereIn('match_id', $itemIds, ParameterType::INTEGER)
				->where('published = 1'))->loadObjectList();
			$entriesByMatch = [];
			foreach ($actualParticipants as $participant) {
				if ((int) $participant->project_entry_id > 0) {
					$entriesByMatch[(int) $participant->match_id][] = (int) $participant->project_entry_id;
				}
			}
			$matcher = GroupMatchPolicy::matcher((string) ($group->results_policy ?? $group->match_policy), $memberIds);
			foreach ($entriesByMatch as $matchId => $entryIds) {
				if ($matcher($entryIds)) $groupMatchIds[$matchId] = true;
			}
		}
		$participants = $db->setQuery(
			$db->getQuery(true)
				->select([
					'participant.id', 'participant.match_id', 'participant.project_entry_id', 'participant.slot_number', 'participant.role_code',
					'participant.result_status', 'participant.result_rank', 'entry.id AS entry_id',
					'entry.display_name', 'team.name AS team_name', 'person.first_name', 'person.last_name',
					'entry.is_favorite', 'entry.entry_kind', 'team.id AS team_id', 'team.middle_name', 'team.short_name', 'person.country_code AS person_country_code',
					'COALESCE(team.club_id, person.club_id) AS club_id',
				])
				->from($db->quoteName('#__joomleague_match_participant', 'participant'))
				->innerJoin($db->quoteName('#__joomleague_project_entry', 'entry') . ' ON entry.id = participant.project_entry_id AND entry.published = 1')
				->leftJoin($db->quoteName('#__joomleague_team', 'team') . ' ON team.id = entry.team_id AND team.published = 1 AND ' . \Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'team'))
				->leftJoin($db->quoteName('#__joomleague_person', 'person') . ' ON person.id = entry.person_id AND person.published = 1 AND ' . \Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'person'))
				->whereIn('participant.match_id', $itemIds, ParameterType::INTEGER)->where('participant.published = 1')
				->where("((entry.entry_kind = 'team' AND team.id IS NOT NULL) OR (entry.entry_kind = 'person' AND person.id IS NOT NULL) OR entry.entry_kind = 'group')")
				->order('participant.match_id ASC, participant.slot_number ASC, participant.id ASC')
		)->loadObjectList();

		$participantsByItem = [];
		$participantById = [];
		foreach ($participants as $participant) {
			$personName = trim((string) $participant->first_name . ' ' . (string) $participant->last_name);
			$participant->name = (string) ($participant->display_name ?: $participant->team_name ?: $personName ?: ('ID ' . $participant->entry_id));
			$participant->result_value = null;
			$participant->winner = false;
			$participant->resolved = true;
			$participantsByItem[(int) $participant->match_id][] = $participant;
			$participantById[(int) $participant->id] = $participant;
		}

		$finalItemIds = array_values(array_map(
			static fn (object $item): int => (int) $item->id,
			array_filter($items, static fn (object $item): bool => $item->result_status === 'final')
		));
		$scoreSegmentsByItem = [];
		if ($finalItemIds !== []) {
			$values = $db->setQuery(
				$db->getQuery(true)
					->select(['value.participant_id', 'value.numeric_value', 'value.text_value', 'value.status_code', 'value.result_rank'])
					->from($db->quoteName('#__joomleague_match_score_value', 'value'))
					->innerJoin($db->quoteName('#__joomleague_match_score_segment', 'segment') . ' ON segment.id = value.segment_id AND segment.parent_id IS NULL')
					->whereIn('value.match_id', $finalItemIds, ParameterType::INTEGER)
			)->loadObjectList();
			foreach ($values as $value) {
				if (isset($participantById[(int) $value->participant_id])) {
					$participantById[(int) $value->participant_id]->result_value = $value;
					$participantById[(int) $value->participant_id]->winner = $value->status_code === 'winner' || (int) $value->result_rank === 1;
				}
			}

			$segmentValues = $db->setQuery(
				$db->getQuery(true)
					->select([
						'segment.id AS segment_id', 'segment.match_id', 'segment.level_code',
						'segment.sequence_number', 'value.participant_id', 'value.numeric_value',
						'value.text_value', 'value.status_code', 'value.result_rank',
					])
					->from($db->quoteName('#__joomleague_match_score_segment', 'segment'))
					->leftJoin($db->quoteName('#__joomleague_match_score_value', 'value') . ' ON value.segment_id = segment.id')
					->where('segment.parent_id IS NOT NULL')
					->whereIn('segment.match_id', $finalItemIds, ParameterType::INTEGER)
					->order('segment.match_id ASC, segment.sequence_number ASC, segment.id ASC, value.participant_id ASC')
			)->loadObjectList();

			foreach ($segmentValues as $value) {
				$matchId = (int) $value->match_id;
				$segmentId = (int) $value->segment_id;
				$scoreSegmentsByItem[$matchId][$segmentId] ??= (object) [
					'level_code' => (string) $value->level_code,
					'sequence_number' => (int) $value->sequence_number,
					'values' => [],
				];
				if ($value->participant_id !== null) {
					$scoreSegmentsByItem[$matchId][$segmentId]->values[(int) $value->participant_id] = $value;
				}
			}
		}

		$params = Factory::getApplication()->getParams();
		$showVenue = (int) $params->get('show_venue', 1) === 1;

		$progressionStageId = null;
		$progressionRoundId = null;
		$progressionRoundIndex = -1;
		$previousRoundEntries = [];
		$currentRoundEntries = [];
		foreach ($items as $item) {
			if ((string) $item->stage_type !== 'knockout') {
				continue;
			}
			if ($progressionStageId !== (int) $item->stage_id) {
				$progressionStageId = (int) $item->stage_id;
				$progressionRoundId = null;
				$progressionRoundIndex = -1;
				$previousRoundEntries = [];
				$currentRoundEntries = [];
			}
			if ($progressionRoundId !== (int) $item->round_id) {
				$previousRoundEntries = $currentRoundEntries;
				$currentRoundEntries = [];
				$progressionRoundId = (int) $item->round_id;
				$progressionRoundIndex++;
			}
			foreach ($participantsByItem[(int) $item->id] ?? [] as $participant) {
				$entryId = (int) $participant->project_entry_id;
				$source = $previousRoundEntries[$entryId] ?? null;
				$participant->resolved = $progressionRoundIndex === 0
					|| $source === null
					|| ($source['status'] === 'final' && $source['participant']->winner);
				$currentRoundEntries[$entryId] = ['status' => $item->result_status, 'participant' => $participant];
			}
		}

		$rounds = [];
		foreach ($items as $item) {
			if ($group !== null && !isset($groupMatchIds[(int) $item->id])) continue;
			$item->participants = $participantsByItem[(int) $item->id] ?? [];
			$item->score_segments = array_values($scoreSegmentsByItem[(int) $item->id] ?? []);
			if (!$showVenue) {
				$item->venue_name = null;
				$item->attendance = null;
			}
			$key = (int) $item->round_id;
			$rounds[$key] ??= ['id' => (int) $item->round_id, 'stage_id' => (int) $item->stage_id, 'stage_name' => (string) $item->stage_name,
				'entry_selection_mode' => (string) $item->entry_selection_mode, 'name' => (string) $item->round_name, 'number' => (int) $item->round_number,
				'start_date' => $item->round_start_date, 'end_date' => $item->round_end_date, 'items' => []];
			$rounds[$key]['items'][] = $item;
		}

		return ['project' => $project, 'stage' => $stage, 'group' => $group, 'available_groups' => $groups,
			'rounds' => array_values($rounds), 'show_venue' => $showVenue, 'group_member_ids' => $memberIds];
	}
}
