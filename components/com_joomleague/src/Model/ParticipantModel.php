<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomleague\Component\Joomleague\Administrator\Service\ProjectGroupRepository;
use Joomleague\Component\Joomleague\Domain\Service\ParticipantSummaryReader;
use Joomleague\Component\Joomleague\Site\Service\RosterEventReader;
use Joomleague\Component\Joomleague\Site\Service\RosterStatisticReader;
use Joomleague\Component\Joomleague\Site\Service\RosterParticipationReader;

final class ParticipantModel extends BaseDatabaseModel
{
	protected function populateState($ordering = null, $direction = null): void
	{
		$input = Factory::getApplication()->getInput();
		$this->setState('project_id', $input->getInt('project_id', 0));
		$this->setState('entry_id', $input->getInt('entry_id', 0));
		$this->setState('stage_id', $input->getInt('stage_id', 0));
		$this->setState('group_id', $input->getInt('group_id', $input->getInt('division', 0)));
	}

	/** @return array<string,mixed> */
	public function getParticipant(): array
	{
		$app = Factory::getApplication();
		$app->bootComponent('com_joomleague');
		$database = Factory::getContainer()->get(DatabaseInterface::class);
		$data = (new ParticipantSummaryReader($database))->read(
			(int) $this->getState('project_id'),
			(int) $this->getState('entry_id'),
			$app->getIdentity()->getAuthorisedViewLevels(),
			Factory::getDate()->format('Y-m-d'),
			true
		);
		if (!isset($data['error'])) $data = $this->withGroupContext($data, $database);
		// Season picture of the membership first, then the person picture; legacy JL3 paths resolve like on the other pages.
		foreach ($data['members'] ?? [] as $member) {
			$member->picture = \Joomleague\Component\Joomleague\Site\Service\MediaResolver::image('', $member->season_picture ?? null, $member->picture ?? null);
		}

		if (isset($data['error'])) {
			$data['error'] = $data['error'] === 'participant_required'
				? 'COM_JOOMLEAGUE_PARTICIPANT_NOT_CONFIGURED'
				: 'COM_JOOMLEAGUE_PARTICIPANT_UNAVAILABLE';
		} else {
			$provider = new \Joomleague\Component\Joomleague\Site\Service\ProjectTemplateProvider(Factory::getContainer()->get(DatabaseInterface::class));
			$config = $provider->resolve((int) $data['participant']->project_id, 'participant');
			$includeMinutes = $config['show_roster_minutes'] ?? false;
			$showRosterTable = ($config['show_personal_data'] ?? true) && ($config['show_participant_members'] ?? true) && ($config['participant_members_layout'] ?? 'cards') === 'table';
			if ($showRosterTable && ($includeMinutes || ($config['show_roster_appearances'] ?? false) || ($config['show_roster_substitutions'] ?? false))) {
				$data['roster_participation'] = (new RosterParticipationReader($database))->read(
					(int) $data['participant']->project_id, (int) $data['participant']->id, $data['members'], $includeMinutes,
					$config['roster_participation_scope'] ?? 'final_results', ($config['use_roster_minute_credits'] ?? false) === true);
			}
			if ($showRosterTable && ($config['show_roster_events'] ?? false) && ($config['group_participant_members_by_position'] ?? false)) {
				$data['roster_events'] = (new RosterEventReader($database))->read((int) $data['participant']->project_id,
					(int) $data['participant']->id, (int) $data['participant']->sport_type_id, $data['members']);
			}
			if ($showRosterTable && ($config['show_roster_statistics'] ?? false) && ($config['group_participant_members_by_position'] ?? false)) {
				$data['roster_statistics'] = (new RosterStatisticReader($database))->read((int) $data['participant']->project_id,
					(int) $data['participant']->id, (int) $data['participant']->sport_type_id, $data['members']);
			}
			$ids = array_map(static fn(object $member): int => (int) $member->person_id, $data['members']);
			$needsBirthData = ($config['show_personal_data'] ?? true) && (($config['participant_member_birth_mode'] ?? 'hidden') !== 'hidden' || ($config['staff_member_birth_mode'] ?? 'hidden') !== 'hidden');
			$policies = $needsBirthData ? $provider->forPeople($ids) : [];
			$data['members'] = \Joomleague\Component\Joomleague\Site\Service\RosterMemberDisclosure::apply($data['members'], $config,
				ComponentHelper::getParams('com_joomleague')->get('public_person_birth_mode', 'full'), $policies,
				new \DateTimeImmutable(Factory::getDate('now', (string) $app->get('offset', 'UTC'))->format('Y-m-d', true), new \DateTimeZone('UTC')));
			$data['members'] = (new \Joomleague\Component\Joomleague\Site\Service\RosterMemberStatuses($database))->apply(
				$data['members'], (int) $data['participant']->project_id, (int) $data['participant']->id, $config,
				(string) ComponentHelper::getParams('com_joomleague')->get('public_roster_status_mode', 'hidden'));
		}

		return $data;
	}

	/** Use only an explicit public selection; membership never picks a group. */
	private function withGroupContext(array $data, DatabaseInterface $database): array
	{
		$projectId = (int) $data['participant']->project_id;
		$stageId = (int) $this->getState('stage_id');
		$groupId = (int) $this->getState('group_id');
		if ($stageId < 0 || $groupId < 0) return ['error' => 'participant_unavailable'];
		$group = null;
		try {
			if ($groupId > 0 && $stageId === 0) {
				// Drivers may normalize bound variables in place; retain typed IDs.
				$lookupProjectId = $projectId;
				$lookupGroupId = $groupId;
				$query = $database->getQuery(true)->select('stage_id')->from('#__joomleague_project_group')
					->where('project_id = :project')->where('id = :group')
					->bind(':project', $lookupProjectId, ParameterType::INTEGER)->bind(':group', $lookupGroupId, ParameterType::INTEGER);
				$stageId = (int) $database->setQuery($query)->loadResult();
				if ($stageId < 1) throw new \InvalidArgumentException('Invalid group owner.');
			}
			if ($stageId > 0) {
				$repository = new ProjectGroupRepository($database);
				$stage = $repository->stage($projectId, $stageId);
				if ((int) $stage->published !== 1) throw new \InvalidArgumentException('Unpublished stage.');
				if ($groupId > 0) $group = $repository->get($projectId, $stageId, $groupId, true);
			}
		} catch (\InvalidArgumentException) {
			return ['error' => 'participant_unavailable'];
		}
		$data['group'] = $group;
		$data['stage_id'] = $stageId;
		$data['participant']->roster_group_name = $group->name ?? '';
		return $data;
	}
}
