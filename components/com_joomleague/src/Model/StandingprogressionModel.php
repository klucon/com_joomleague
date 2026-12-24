<?php
declare(strict_types=1);
namespace Joomleague\Component\Joomleague\Site\Model;
defined('_JEXEC') or die;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomleague\Component\Joomleague\Administrator\Service\ProjectGroupRepository;
use Joomleague\Component\Joomleague\Domain\Service\StandingProgressionReader;
use Joomleague\Component\Joomleague\Site\Service\PublicAccess;

final class StandingprogressionModel extends BaseDatabaseModel
{
	protected function populateState($ordering = null, $direction = null): void
	{
		$input = Factory::getApplication()->getInput();
		foreach (['project_id', 'stage_id', 'group_id', 'entry_id'] as $name) {
			$this->setState($name, $input->getInt($name, 0));
		}
		$this->setState('scope', $input->getCmd('scope', '') ?: null);
	}

	public function getProgression(): array
	{
		$project = (int) $this->getState('project_id');
		$stage = (int) $this->getState('stage_id');
		$group = (int) $this->getState('group_id');
		$entry = (int) $this->getState('entry_id');
		if ($project < 1) return ['error' => 'COM_JOOMLEAGUE_PROGRESSION_NO_PROJECT'];
		$unavailable = ['error' => 'COM_JOOMLEAGUE_PROGRESSION_UNAVAILABLE'];
		if (min($stage, $group, $entry) < 0 || ($group > 0 && $stage === 0)) return $unavailable;
		Factory::getApplication()->bootComponent('com_joomleague');
		$db = Factory::getContainer()->get(DatabaseInterface::class);
		try {
			return $this->readProgression($db, $project, $stage, $group, $entry, $this->getState('scope'));
		} catch (\Throwable) {
			return $unavailable;
		}
	}

	private function readProgression(DatabaseInterface $db, int $project, int $stage, int $group, int $entry, ?string $scope): array
	{
		if (!PublicAccess::projectAllowed($db, $project)) throw new \DomainException('Progression project is not public.');
		if ($stage > 0) {
			// Joomla binds by reference; keep the typed context separate from driver conversions.
			$stageParameter = $stage;
			$projectParameter = $project;
			$query = $db->getQuery(true)->select('id')->from($db->quoteName('#__joomleague_project_stage'))
				->where('id = :stage')->where('project_id = :project')->where('published = 1')
				->bind(':stage', $stageParameter, ParameterType::INTEGER)->bind(':project', $projectParameter, ParameterType::INTEGER);
			if (!(int) $db->setQuery($query)->loadResult()) throw new \DomainException('Progression stage is not public.');
		}
		if ($group > 0) (new ProjectGroupRepository($db))->get($project, $stage, $group, true);
		if ($entry > 0 && $this->visibleEntries($db, $project, [$entry]) === []) throw new \DomainException('Progression entry is not public.');
		$data = (new StandingProgressionReader($db))->forProject($project, $stage ?: null, $scope, $group ?: null);
		$visible = array_fill_keys($entry > 0 ? [$entry] : $this->visibleEntries($db, $project, array_column($data['entries'], 'id')), true);
		// Filter presentation only: official ranks use the full competition scope.
		$data['entries'] = array_values(array_filter($data['entries'], static fn (array $row): bool => isset($visible[(int) $row['id']])));
		if ($entry > 0 && $data['entries'] === []) throw new \DomainException('Progression entry is outside the selected scope.');
		return $data + ['group_id' => $group, 'entry_id' => $entry];
	}

	private function visibleEntries(DatabaseInterface $db, int $project, array $entries): array
	{
		if ($entries === []) return [];
		$query = $db->getQuery(true)->select('entry.id')->from($db->quoteName('#__joomleague_project_entry', 'entry'))
			->leftJoin($db->quoteName('#__joomleague_team', 'team') . ' ON team.id = entry.team_id AND team.published = 1 AND ' . PublicAccess::condition($db, 'team'))
			->leftJoin($db->quoteName('#__joomleague_person', 'person') . ' ON person.id = entry.person_id AND person.published = 1 AND ' . PublicAccess::condition($db, 'person'))
			->whereIn('entry.id', array_map('intval', $entries), ParameterType::INTEGER)->where('entry.project_id = :project')->where('entry.published = 1')
			->where("(entry.entry_kind = 'group' OR (entry.entry_kind = 'team' AND team.id IS NOT NULL) OR (entry.entry_kind = 'person' AND person.id IS NOT NULL))")
			->bind(':project', $project, ParameterType::INTEGER);
		return array_map('intval', $db->setQuery($query)->loadColumn());
	}
}
