<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Administrator\Service;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\CMS\Language\Text;
use Joomleague\Component\Joomleague\Domain\Service\CanonicalJson;
use Joomleague\Component\Joomleague\Domain\Service\MatchOutcomeResolver;
use Joomleague\Component\Joomleague\Domain\Service\StandingsReader;
use Joomleague\Component\Joomleague\Domain\Service\StandingsRecalculator;
use Joomleague\Component\Joomleague\Domain\Service\UuidFactory;

final class StageProgressionService
{
	public function __construct(private readonly DatabaseInterface $database) {}

	/** @return array{transition:object,entries:list<array{id:int,name:string,rank:?int,seed:?int}>,checksum:string,executable:bool,last_run:?object} */
	public function preview(int $transitionId): array
	{
		$transition = $this->transition($transitionId);
		$config = json_decode((string) ($transition->selector_config_json ?? '{}'), true, 32, JSON_THROW_ON_ERROR) ?: [];
		if ((string) $transition->selector_type === 'standing_rank_range') {
			$this->refreshSourceStandings($transition, $config);
		}
		$entries = match ((string) $transition->selector_type) {
			'all_entries' => $this->sourceEntries($transition),
			'standing_rank_range' => $this->standingEntries($transition, $config),
			'match_outcome' => $this->outcomeEntries($transition, $config),
			'manual' => [],
			default => throw new \UnexpectedValueException('Unsupported stage transition selector.'),
		};
		$checksum = CanonicalJson::checksum([
			'transition_id' => (int) $transition->id,
			'source_stage_id' => (int) $transition->source_stage_id,
			'target_stage_id' => (int) $transition->target_stage_id,
			'selector_type' => (string) $transition->selector_type,
			'selector_config' => $config,
			'carry_over_mode' => (string) $transition->carry_over_mode,
			'target_seed_start' => $transition->target_seed_start === null ? null : (int) $transition->target_seed_start,
			'entries' => $entries,
		]);

		$query = $this->database->getQuery(true)->select('*')->from($this->database->quoteName('#__joomleague_stage_transition_run'))
			->where('transition_id = :transition')->order('id DESC')->bind(':transition', $transitionId, ParameterType::INTEGER);
		$lastRun = $this->database->setQuery($query, 0, 1)->loadObject();

		return ['transition' => $transition, 'entries' => $entries, 'checksum' => $checksum, 'executable' => $transition->selector_type !== 'manual', 'last_run' => $lastRun ?: null];
	}

	/** @param array<string,mixed> $config */
	private function refreshSourceStandings(object $transition, array $config): void
	{
		$scope = $config['scope'] ?? null;

		if (!is_string($scope) || preg_match('/^[a-z][a-z0-9_]*$/', $scope) !== 1) {
			throw new \DomainException(Text::_('COM_JOOMLEAGUE_ERROR_STAGE_PROGRESSION_STANDINGS_REFRESH'));
		}

		try {
			$reader = new StandingsReader($this->database);
			$recalculator = new StandingsRecalculator($this->database, $reader);
			$snapshotId = $recalculator->recalculate(
				(int) $transition->project_id,
				(int) $transition->source_stage_id,
				$scope,
				0
			);
			$current = $reader->current((int) $transition->project_id, (int) $transition->source_stage_id, $scope);

			if ($snapshotId < 1 || (int) ($current['snapshot']->id ?? 0) !== $snapshotId) {
				throw new \RuntimeException('The recalculated standings snapshot was not published.');
			}
		} catch (\Throwable $error) {
			throw new \DomainException(Text::_('COM_JOOMLEAGUE_ERROR_STAGE_PROGRESSION_STANDINGS_REFRESH'), 0, $error);
		}
	}

	/** @return array{run_id:int,reused:bool,resolved_count:int} */
	public function apply(int $transitionId, int $actorId): array
	{
		$preview = $this->preview($transitionId);
		if (!$preview['executable']) throw new \DomainException('Manual stage transitions cannot be applied automatically.');
		$transition = $preview['transition'];
		$query = $this->database->getQuery(true)->select('id')->from($this->database->quoteName('#__joomleague_stage_transition_run'))
			->where('transition_id = :transition')->where('input_checksum = :checksum')
			->bind(':transition', $transitionId, ParameterType::INTEGER)->bind(':checksum', $preview['checksum']);
		$existing = (int) $this->database->setQuery($query)->loadResult();
		if ($existing > 0) {
			$this->database->transactionStart();
			try { $this->synchronise($transition, $preview['entries'], $existing, $actorId); $this->database->transactionCommit(); }
			catch (\Throwable $error) { $this->database->transactionRollback(); throw $error; }
			$this->refreshTargetStandings($transition, $actorId);
			return ['run_id' => $existing, 'reused' => true, 'resolved_count' => count($preview['entries'])];
		}

		$this->database->transactionStart();
		try {
			$config = json_decode((string) ($transition->selector_config_json ?? '{}'), true) ?: [];
			$uuid = UuidFactory::v4();
			$selectorSnapshot = CanonicalJson::encodeObject(['type' => (string) $transition->selector_type, 'config' => $config]);
			$resolvedEntries = json_encode($preview['entries'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
			$resolvedCount = count($preview['entries']);
			$status = 'applied';
			$appliedBy = $actorId;
			$query = $this->database->getQuery(true)->insert($this->database->quoteName('#__joomleague_stage_transition_run'))
				->columns($this->database->quoteName(['uuid','transition_id','project_id','input_checksum','selector_snapshot_json','resolved_entries_json','resolved_count','status','created_by']))
				->values(':uuid,:transition,:project,:checksum,:selector,:entries,:count,:status,:actor')
				->bind(':uuid', $uuid)->bind(':transition', $transitionId, ParameterType::INTEGER)->bind(':project', $transition->project_id, ParameterType::INTEGER)
				->bind(':checksum', $preview['checksum'])->bind(':selector', $selectorSnapshot)->bind(':entries', $resolvedEntries)
				->bind(':count', $resolvedCount, ParameterType::INTEGER)->bind(':status', $status)->bind(':actor', $appliedBy, ParameterType::INTEGER);
			$this->database->setQuery($query)->execute();
			$runId = (int) $this->database->insertid();
			$this->synchronise($transition, $preview['entries'], $runId, $actorId);
			$this->database->transactionCommit();
		} catch (\Throwable $error) {
			$this->database->transactionRollback();
			throw $error;
		}

		$this->refreshTargetStandings($transition, $actorId);

		return ['run_id' => $runId, 'reused' => false, 'resolved_count' => count($preview['entries'])];
	}

	private function refreshTargetStandings(object $transition, int $actorId): void
	{
		(new StandingsCascadeTrigger($this->database))->triggerStage(
			(int) $transition->project_id,
			(int) $transition->target_stage_id,
			$actorId
		);
	}

	private function transition(int $id): object
	{
		$query = $this->database->getQuery(true)->select(['transition.*','project.name AS project_name','version.payload_json AS profile_payload_json','source.name AS source_name','target.name AS target_name'])
			->from($this->database->quoteName('#__joomleague_stage_transition','transition'))
			->innerJoin($this->database->quoteName('#__joomleague_project','project') . ' ON project.id = transition.project_id')
			->innerJoin($this->database->quoteName('#__joomleague_sport_profile_version','version') . ' ON version.id = project.profile_version_id')
			->innerJoin($this->database->quoteName('#__joomleague_project_stage','source') . ' ON source.id = transition.source_stage_id')
			->innerJoin($this->database->quoteName('#__joomleague_project_stage','target') . ' ON target.id = transition.target_stage_id')
			->where('transition.id = :id')->bind(':id', $id, ParameterType::INTEGER);
		$result = $this->database->setQuery($query)->loadObject();
		if (!$result || (int) $result->published !== 1) throw new \RuntimeException('Published stage transition does not exist.');
		return $result;
	}

	/** @return list<array{id:int,name:string,rank:?int,seed:?int}> */
	private function sourceEntries(object $transition): array
	{
		$query = $this->entryQuery((int) $transition->project_id);
		$query->leftJoin($this->database->quoteName('#__joomleague_stage_entry','stage_entry') . ' ON stage_entry.entry_id = entry.id AND stage_entry.stage_id = ' . (int) $transition->source_stage_id);
		$mode = (string) $this->database->setQuery($this->database->getQuery(true)->select('entry_selection_mode')->from($this->database->quoteName('#__joomleague_project_stage'))->where('id = ' . (int) $transition->source_stage_id))->loadResult();
		if ($mode === 'explicit') $query->where('stage_entry.entry_id IS NOT NULL');
		$query->order(['stage_entry.ordering ASC', 'entry.ordering ASC', 'entry.id ASC']);
		return $this->mapEntries($this->database->setQuery($query)->loadObjectList());
	}

	/** @param array<string,mixed> $config @return list<array{id:int,name:string,rank:?int,seed:?int}> */
	private function standingEntries(object $transition, array $config): array
	{
		$query = $this->database->getQuery(true)->select(['row.project_entry_id AS id','row.entry_name_snapshot AS name','row.rank_number AS rank','entry.seed_number AS seed'])
			->from($this->database->quoteName('#__joomleague_standing_current','current'))
			->innerJoin($this->database->quoteName('#__joomleague_standing_snapshot_row','row') . ' ON row.snapshot_id = current.snapshot_id')
			->innerJoin($this->database->quoteName('#__joomleague_project_entry','entry') . ' ON entry.id = row.project_entry_id')
			->where('current.project_id = :project')->where('current.stage_key = :stage')->where('current.scope_code = :scope')
			->where('current.group_key = 0')
			->where('row.rank_number >= :from')->where('row.rank_number <= :to')->order(['row.rank_number ASC','row.sequence_number ASC'])
			->bind(':project', $transition->project_id, ParameterType::INTEGER)->bind(':stage', $transition->source_stage_id, ParameterType::INTEGER)
			->bind(':scope', $config['scope'])->bind(':from', $config['from'], ParameterType::INTEGER)->bind(':to', $config['to'], ParameterType::INTEGER);
		return $this->mapEntries($this->database->setQuery($query)->loadObjectList());
	}

	/** @param array<string,mixed> $config @return list<array{id:int,name:string,rank:?int,seed:?int}> */
	private function outcomeEntries(object $transition, array $config): array
	{
		$profile = json_decode((string) $transition->profile_payload_json, true, 512, JSON_THROW_ON_ERROR);
		$eligibleStatuses = array_values(array_filter($profile['standings']['calculation']['included_result_statuses'] ?? ['final'], static fn(mixed $status): bool => is_string($status) && preg_match('/^[a-z][a-z0-9_]*$/', $status) === 1));
		if ($eligibleStatuses === []) throw new \UnexpectedValueException('The project profile has no eligible progression result status.');
		$query = $this->database->getQuery(true)->select(['match.id AS match_id','entry.id','entry.display_name','entry.entry_kind','entry.seed_number AS seed','team.name AS team_name','person.first_name','person.last_name','participant.id AS participant_id','value.numeric_value','value.result_rank','value.status_code'])
			->from($this->database->quoteName('#__joomleague_project_match','match'))
			->innerJoin($this->database->quoteName('#__joomleague_match_result','result') . ' ON result.match_id = match.id')
			->innerJoin($this->database->quoteName('#__joomleague_match_participant','participant') . ' ON participant.match_id = match.id')
			->innerJoin($this->database->quoteName('#__joomleague_project_entry','entry') . ' ON entry.id = participant.project_entry_id')
			->innerJoin($this->database->quoteName('#__joomleague_match_score_segment','segment') . ' ON segment.match_id = match.id AND segment.parent_id IS NULL')
			->leftJoin($this->database->quoteName('#__joomleague_match_score_value','value') . ' ON value.segment_id = segment.id AND value.participant_id = participant.id')
			->leftJoin($this->database->quoteName('#__joomleague_team','team') . ' ON team.id = entry.team_id')->leftJoin($this->database->quoteName('#__joomleague_person','person') . ' ON person.id = entry.person_id')
			->where('match.stage_id = :stage')->whereIn('result.status_code', $eligibleStatuses, ParameterType::STRING)->bind(':stage', $transition->source_stage_id, ParameterType::INTEGER)->order(['match.id ASC','participant.slot_number ASC']);
		if (isset($config['round_id'])) $query->where('match.round_id = :round')->bind(':round', $config['round_id'], ParameterType::INTEGER);
		$query->where("match.status_code <> 'cancelled'");
		$rows = $this->database->setQuery($query)->loadObjectList(); $grouped = [];
		foreach ($rows as $row) $grouped[(int) $row->match_id][] = $row;
		$selected = [];
		$higherIsBetter = ($profile['match']['score']['higher_is_better'] ?? true) !== false;
		$deciders = [];
		if ($grouped !== []) {
			$query = $this->database->getQuery(true)->select(['segment.match_id', 'segment.id AS segment_id', 'segment.level_code', 'segment.metadata_json', 'value.participant_id', 'value.numeric_value', 'value.status_code', 'value.result_rank'])
				->from($this->database->quoteName('#__joomleague_match_score_segment', 'segment'))
				->innerJoin($this->database->quoteName('#__joomleague_match_score_value', 'value') . ' ON value.segment_id = segment.id AND value.match_id = segment.match_id')
				->whereIn('segment.match_id', array_keys($grouped), ParameterType::INTEGER)
				->where('segment.parent_id IS NOT NULL');
			foreach ($this->database->setQuery($query)->loadObjectList() as $value) {
				if (MatchOutcomeResolver::isDecider((string) $value->level_code, json_decode((string) $value->metadata_json, true))) {
					$deciders[(int) $value->match_id][(int) $value->segment_id][] = $value;
				}
			}
		}
		foreach ($grouped as $matchId => $participants) {
			$segments = $deciders[$matchId] ?? [];
			$decider = count($segments) === 1 ? reset($segments) : [];
			$ids = MatchOutcomeResolver::resolve($participants, $decider, $higherIsBetter, $config['outcome']);
			foreach ($participants as $row) if (in_array((int) $row->participant_id, $ids, true)) $selected[(int) $row->id] = $row;
		}
		return $this->mapEntries(array_values($selected));
	}

	private function entryQuery(int $projectId)
	{
		return $this->database->getQuery(true)->select(['entry.id','entry.display_name','entry.entry_kind','entry.seed_number AS seed','team.name AS team_name','person.first_name','person.last_name'])
			->from($this->database->quoteName('#__joomleague_project_entry','entry'))->leftJoin($this->database->quoteName('#__joomleague_team','team') . ' ON team.id = entry.team_id')->leftJoin($this->database->quoteName('#__joomleague_person','person') . ' ON person.id = entry.person_id')
			->where('entry.project_id = :project')->where('entry.published = 1')->bind(':project', $projectId, ParameterType::INTEGER);
	}

	/** @return list<array{id:int,name:string,rank:?int,seed:?int}> */
	private function mapEntries(array $rows): array
	{
		$result = [];
		foreach ($rows as $row) {
			$name = isset($row->name) ? (string) $row->name : match ((string) $row->entry_kind) { 'team' => (string) $row->team_name, 'person' => trim((string) $row->first_name . ' ' . (string) $row->last_name), default => (string) $row->display_name };
			$result[] = ['id' => (int) $row->id, 'name' => $name, 'rank' => isset($row->rank) ? (int) $row->rank : null, 'seed' => isset($row->seed) ? (int) $row->seed : null];
		}
		return $result;
	}

	private function synchronise(object $transition, array $entries, int $runId, int $actorId): void
	{
		$ids = array_column($entries, 'id');
		$seedStart = $transition->target_seed_start === null ? null : (int) $transition->target_seed_start;
		$targetEntries = $this->targetStageEntries((int) $transition->target_stage_id);
		$this->assertNoManualConflicts($entries, $targetEntries, $seedStart);
		$query = $this->database->getQuery(true)->select('project_entry_id')->from($this->database->quoteName('#__joomleague_stage_transition_assignment'))->where('transition_id = :transition')->bind(':transition', $transition->id, ParameterType::INTEGER);
		$old = array_map('intval', $this->database->setQuery($query)->loadColumn());
		$query = $this->database->getQuery(true)->delete($this->database->quoteName('#__joomleague_stage_transition_assignment'))->where('transition_id = :transition')->bind(':transition', $transition->id, ParameterType::INTEGER);
		$this->database->setQuery($query)->execute();
		foreach ($entries as $index => $entry) {
			$id = (int) $entry['id']; $seed = $seedStart === null ? null : $seedStart + $index;
			$targetEntry = $targetEntries[$id] ?? null;
			if ($targetEntry === null) {
				$query = $this->database->getQuery(true)->insert($this->database->quoteName('#__joomleague_stage_entry'))->columns($this->database->quoteName(['stage_id','entry_id','project_id','ordering','seed_number','manual_assignment','created_by']))->values(':stage,:entry,:project,:ordering,:seed,0,:actor')->bind(':stage',$transition->target_stage_id,ParameterType::INTEGER)->bind(':entry',$id,ParameterType::INTEGER)->bind(':project',$transition->project_id,ParameterType::INTEGER)->bind(':ordering',$index,ParameterType::INTEGER)->bind(':seed',$seed,ParameterType::INTEGER)->bind(':actor',$actorId,ParameterType::INTEGER);
				$this->database->setQuery($query)->execute();
			} elseif ((int) $targetEntry->manual_assignment === 0) {
				$query = $this->database->getQuery(true)
					->update($this->database->quoteName('#__joomleague_stage_entry'))
					->set($this->database->quoteName('ordering') . ' = :ordering')
					->set($this->database->quoteName('seed_number') . ' = :seed')
					->where($this->database->quoteName('stage_id') . ' = :stage')
					->where($this->database->quoteName('entry_id') . ' = :entry')
					->where($this->database->quoteName('manual_assignment') . ' = 0')
					->bind(':ordering', $index, ParameterType::INTEGER)
					->bind(':seed', $seed, ParameterType::INTEGER)
					->bind(':stage', $transition->target_stage_id, ParameterType::INTEGER)
					->bind(':entry', $id, ParameterType::INTEGER);
				$this->database->setQuery($query)->execute();
			}
			$query = $this->database->getQuery(true)->insert($this->database->quoteName('#__joomleague_stage_transition_assignment'))->columns($this->database->quoteName(['transition_id','target_stage_id','project_entry_id','project_id','run_id','target_seed','created_by']))->values(':transition,:stage,:entry,:project,:run,:seed,:actor')->bind(':transition',$transition->id,ParameterType::INTEGER)->bind(':stage',$transition->target_stage_id,ParameterType::INTEGER)->bind(':entry',$id,ParameterType::INTEGER)->bind(':project',$transition->project_id,ParameterType::INTEGER)->bind(':run',$runId,ParameterType::INTEGER)->bind(':seed',$seed,ParameterType::INTEGER)->bind(':actor',$actorId,ParameterType::INTEGER);
			$this->database->setQuery($query)->execute();
		}
		$removed = array_values(array_diff($old, $ids));
		foreach ($removed as $id) {
			$query = $this->database->getQuery(true)->select('COUNT(*)')->from($this->database->quoteName('#__joomleague_stage_transition_assignment'))->where('target_stage_id = :stage')->where('project_entry_id = :entry')->bind(':stage',$transition->target_stage_id,ParameterType::INTEGER)->bind(':entry',$id,ParameterType::INTEGER);
			if ((int) $this->database->setQuery($query)->loadResult() === 0) { $query = $this->database->getQuery(true)->delete($this->database->quoteName('#__joomleague_stage_entry'))->where('stage_id = :stage')->where('entry_id = :entry')->where('manual_assignment = 0')->bind(':stage',$transition->target_stage_id,ParameterType::INTEGER)->bind(':entry',$id,ParameterType::INTEGER); $this->database->setQuery($query)->execute(); }
		}
		$query = $this->database->getQuery(true)->update($this->database->quoteName('#__joomleague_project_stage'))->set("entry_selection_mode = 'explicit'")->where('id = :stage')->bind(':stage',$transition->target_stage_id,ParameterType::INTEGER);
		$this->database->setQuery($query)->execute();
	}

	/** @return array<int,object> */
	private function targetStageEntries(int $stageId): array
	{
		$query = $this->database->getQuery(true)
			->select($this->database->quoteName(['entry_id', 'ordering', 'seed_number', 'manual_assignment']))
			->from($this->database->quoteName('#__joomleague_stage_entry'))
			->where($this->database->quoteName('stage_id') . ' = :stage')
			->bind(':stage', $stageId, ParameterType::INTEGER);
		$result = [];

		foreach ($this->database->setQuery($query)->loadObjectList() as $entry) {
			$result[(int) $entry->entry_id] = $entry;
		}

		return $result;
	}

	/** @param list<array{id:int}> $entries @param array<int,object> $targetEntries */
	private function assertNoManualConflicts(array $entries, array $targetEntries, ?int $seedStart): void
	{
		$manualEntries = array_filter(
			$targetEntries,
			static fn (object $entry): bool => (int) $entry->manual_assignment === 1
		);

		foreach ($entries as $index => $entry) {
			$entryId = (int) $entry['id'];
			$seed = $seedStart === null ? null : $seedStart + $index;
			$current = $manualEntries[$entryId] ?? null;

			if ($current !== null && ((int) $current->ordering !== $index || ($seed !== null && ($current->seed_number === null || (int) $current->seed_number !== $seed)))) {
				throw new \DomainException(Text::_('COM_JOOMLEAGUE_ERROR_STAGE_PROGRESSION_MANUAL_CONFLICT'));
			}

			foreach ($manualEntries as $manualEntryId => $manualEntry) {
				if ($manualEntryId === $entryId) {
					continue;
				}

				$orderConflict = (int) $manualEntry->ordering === $index;
				$seedConflict = $seed !== null && $manualEntry->seed_number !== null && (int) $manualEntry->seed_number === $seed;

				if ($orderConflict || $seedConflict) {
					throw new \DomainException(Text::_('COM_JOOMLEAGUE_ERROR_STAGE_PROGRESSION_MANUAL_CONFLICT'));
				}
			}
		}
	}
}
