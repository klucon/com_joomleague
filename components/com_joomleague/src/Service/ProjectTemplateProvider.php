<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Service;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;

/** Resolves the canonical five-layer frontend presentation contract. */
final class ProjectTemplateProvider
{
	/** @var array<string,array<string,mixed>>|null */
	private ?array $definitions = null;

	public function __construct(private readonly DatabaseInterface $database)
	{
	}

	/** @param array<string,mixed> $presentationOverrides @return array<string,mixed> */
	public function resolve(int $projectId, string $templateCode, array $presentationOverrides = []): array
	{
		if ($projectId < 1) {
			throw new \InvalidArgumentException(Text::_('COM_JOOMLEAGUE_TEMPLATE_ERROR_PROJECT_REQUIRED'));
		}

		$code = $templateCode;
		$query = $this->configurationQuery($code)
			->where('project.id = :projectId')
			->bind(':projectId', $projectId, \Joomla\Database\ParameterType::INTEGER);
		$row = $this->database->setQuery($query)->loadObject();
		if ($row === null) throw new \RuntimeException(Text::_('COM_JOOMLEAGUE_TEMPLATE_ERROR_PROJECT_NOT_FOUND'));
		return $this->resolveRecord($row, $templateCode, $presentationOverrides);
	}

	/** Shared config/media in one query; caller has already enforced public access. */
	public function overallContext(int $projectId): array
	{
		if ($projectId < 1) throw new \InvalidArgumentException(Text::_('COM_JOOMLEAGUE_TEMPLATE_ERROR_PROJECT_REQUIRED'));
		// The JL3 heading showed the country of the league; the native counterpart is the project's competition.
		$query = $this->configurationQuery('overall')->select(['project.name AS heading_name', 'project.picture AS heading_picture', 'heading_competition.country_code AS heading_country'])
			->leftJoin($this->database->quoteName('#__joomleague_competition', 'heading_competition') . ' ON heading_competition.id = project.competition_id')
			->where('project.id = :projectId')->bind(':projectId', $projectId, \Joomla\Database\ParameterType::INTEGER);
		$row = $this->database->setQuery($query)->loadObject();
		if ($row === null) throw new \RuntimeException(Text::_('COM_JOOMLEAGUE_TEMPLATE_ERROR_PROJECT_NOT_FOUND'));
		return ['config' => $this->resolveRecord($row, 'overall', []), 'name' => (string) $row->heading_name, 'picture' => $row->heading_picture,
			'country' => (string) ($row->heading_country ?? '')];
	}

	/** @param list<int> $projectIds Already authorized project IDs. @return array<int,array<string,mixed>> */
	public function overallForProjects(array $projectIds): array
	{
		$ids = array_values(array_unique(array_filter(array_map('intval', $projectIds), static fn (int $id): bool => $id > 0)));
		$result = [];
		foreach (array_chunk($ids, 100) as $chunk) {
			$query = $this->configurationQuery('overall')->select('project.id AS presentation_project_id')
				->whereIn('project.id', $chunk, \Joomla\Database\ParameterType::INTEGER);
			foreach ($this->database->setQuery($query)->loadObjectList() as $row) {
				$result[(int) $row->presentation_project_id] = $this->resolveRecord($row, 'overall', []);
			}
		}
		return $result;
	}

	/** Resolve all associated projects in one query, without URL or publication filters. */
	public function forPerson(int $personId): array
	{
		if ($personId < 1) throw new \InvalidArgumentException('Invalid person identifier.');
		return $this->forPeople([$personId])[$personId];
	}

	/** @param list<int> $personIds @return array<int,list<array<string,mixed>>> */
	public function forPeople(array $personIds): array
	{
		$personIds = array_values(array_unique(array_filter(array_map('intval', $personIds), static fn(int $id): bool => $id > 0)));
		$policies = array_fill_keys($personIds, []);
		$db = $this->database;
		foreach (array_chunk($personIds, 100) as $chunk) {
		$bindings = []; $lists = [];
		foreach (['entryPerson', 'memberPerson', 'projectActorPerson', 'matchActorPerson', 'lineupPerson'] as $prefix) {
			$holders = [];
			foreach ($chunk as $index => $id) { $key = $prefix . $index; $bindings[$key] = $id; $holders[] = ':' . $key; }
			$lists[$prefix] = implode(',', $holders);
		}
		$relations = [
			'SELECT entry.person_id AS policy_person_id, entry.project_id FROM ' . $db->quoteName('#__joomleague_project_entry', 'entry') . ' WHERE entry.person_id IN (' . $lists['entryPerson'] . ')',
			'SELECT member.person_id AS policy_person_id, entry.project_id FROM ' . $db->quoteName('#__joomleague_project_entry_member', 'member') . ' INNER JOIN ' . $db->quoteName('#__joomleague_project_entry', 'entry') . ' ON entry.id = member.entry_id WHERE member.person_id IN (' . $lists['memberPerson'] . ')',
			'SELECT actor.person_id AS policy_person_id, actor.project_id FROM ' . $db->quoteName('#__joomleague_project_actor_role', 'actor') . ' WHERE actor.person_id IN (' . $lists['projectActorPerson'] . ')',
			'SELECT actor.person_id AS policy_person_id, actor.project_id FROM ' . $db->quoteName('#__joomleague_match_actor_role', 'actor') . ' WHERE actor.person_id IN (' . $lists['matchActorPerson'] . ')',
			'SELECT lineup.person_id AS policy_person_id, event.project_id FROM ' . $db->quoteName('#__joomleague_match_lineup_member', 'lineup') . ' INNER JOIN ' . $db->quoteName('#__joomleague_project_match', 'event') . ' ON event.id = lineup.match_id WHERE lineup.person_id IN (' . $lists['lineupPerson'] . ')',
		];
		$query = $this->configurationQuery('project')->select('person_projects.policy_person_id')
			->innerJoin('(' . implode(' UNION ', $relations) . ') AS person_projects ON person_projects.project_id = project.id');
		foreach (array_keys($bindings) as $parameter) $query->bind(':' . $parameter, $bindings[$parameter], \Joomla\Database\ParameterType::INTEGER);
		foreach ($db->setQuery($query)->loadObjectList() as $row) $policies[(int) $row->policy_person_id][] = $this->resolveRecord($row, 'project', []);
		}
		return $policies;
	}

	private function configurationQuery(string $code): \Joomla\Database\QueryInterface
	{
		return $this->database->getQuery(true)
			->select(['version.payload_json', 'profile_config.params_json AS profile_params_json', 'COALESCE(project_config.params_json, master_config.params_json) AS project_params_json',
				'project.sport_type_id', 'project.template_master_project_id', 'master_project.id AS master_id', 'master_project.sport_type_id AS master_sport_type_id', 'master_project.template_master_project_id AS parent_master_id'])
			->from($this->database->quoteName('#__joomleague_project', 'project'))
			->innerJoin($this->database->quoteName('#__joomleague_sport_profile_version', 'version') . ' ON version.id = project.profile_version_id')
			->leftJoin($this->database->quoteName('#__joomleague_project', 'master_project') . ' ON master_project.id = project.template_master_project_id')
			->leftJoin($this->database->quoteName('#__joomleague_profile_template_config', 'profile_config') . ' ON profile_config.profile_version_id = project.profile_version_id AND profile_config.template_code = :profileCode AND profile_config.published = 1')
			->leftJoin($this->database->quoteName('#__joomleague_project_template_config', 'project_config') . ' ON project_config.project_id = project.id AND project_config.template_code = :projectCode')
			->leftJoin($this->database->quoteName('#__joomleague_project_template_config', 'master_config') . ' ON master_config.project_id = project.template_master_project_id AND master_config.template_code = :masterCode')
			->bind(':profileCode', $code)
			->bind(':masterCode', $code)
			->bind(':projectCode', $code);
	}

	private function resolveRecord(object $row, string $templateCode, array $presentationOverrides): array
	{
		if ((int) $row->template_master_project_id > 0 && ((int) $row->master_id < 1
			|| (int) $row->master_sport_type_id !== (int) $row->sport_type_id || (int) $row->parent_master_id > 0)) {
			throw new \UnexpectedValueException(Text::_('COM_JOOMLEAGUE_TEMPLATE_MASTER_INVALID'));
		}
		$payload = $this->object((string) $row->payload_json);
		$profileDefaults = $payload['template_defaults'][$templateCode] ?? null;
		$coreTemplate = in_array($templateCode, ['overall', 'participant', 'teamplan', 'clubplan', 'participants', 'projectclubs', 'personnel', 'nextmatch', 'clubrivals', 'club', 'team', 'venue', 'staff', 'official', 'eventranking', 'statranking', 'bracket', 'statisticsoverview', 'participantstats'], true)
			|| ($templateCode === 'resultmatrix' && ($payload['contest']['type'] ?? null) === 'head_to_head');
		if ($templateCode === 'progression' && (isset($payload['template_defaults']['ranking']) || isset($payload['template_defaults']['race_results']))) {
			$coreTemplate = true;
		}
		if ($coreTemplate && $profileDefaults === null) $profileDefaults = [];
		if (!is_array($profileDefaults) || (array_is_list($profileDefaults) && !($coreTemplate && $profileDefaults === []))) {
			throw new \InvalidArgumentException(Text::_('COM_JOOMLEAGUE_TEMPLATE_ERROR_PROJECT_TEMPLATE_UNSUPPORTED'));
		}

		$definition = $this->definition($templateCode);
		$profileDefaults = array_replace($definition['profile_defaults'][$payload['code'] ?? ''] ?? [], $profileDefaults);
		$result = $definition['defaults'];
		foreach ([$profileDefaults, $this->nullableObject($row->profile_params_json), $this->nullableObject($row->project_params_json), $presentationOverrides] as $layer) {
			if (in_array($templateCode, ['ranking', 'race_results'], true) && array_key_exists('ordered_metric_codes', $layer)) $layer['ordered_metric_labels'] ??= '';
			$this->validate($templateCode, $definition, $layer);
			$result = array_replace($result, $layer);
		}

		return $result;
	}

	public function supports(int $projectId, string $templateCode): bool
	{
		try {
			$this->resolve($projectId, $templateCode);
			return true;
		} catch (\InvalidArgumentException) {
			return false;
		}
	}

	/** Template defaults for pages opened without a project context. @return array<string,mixed> */
	public function definitionDefaults(string $templateCode): array
	{
		return $this->definition($templateCode)['defaults'];
	}

	/** @return array<string,mixed> */
	private function definition(string $code): array
	{
		if ($this->definitions === null) {
			$file = JPATH_ADMINISTRATOR . '/components/com_joomleague/resources/template-definitions/templates.json';
			$data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
				if (($data['schema_version'] ?? null) !== '1.0.0' || !is_array($data['definitions'] ?? null)) throw new \UnexpectedValueException(Text::_('COM_JOOMLEAGUE_TEMPLATE_ERROR_DEFINITION_SCHEMA'));
			$this->definitions = $data['definitions'];
		}
		return $this->definitions[$code] ?? throw new \InvalidArgumentException(Text::_('COM_JOOMLEAGUE_TEMPLATE_ERROR_DEFINITION_UNKNOWN'));
	}

	/** @param array<string,mixed> $definition @param array<string,mixed> $values */
	private function validate(string $code, array $definition, array $values): void
	{
		foreach ($values as $name => $value) {
			$field = $definition['fields'][$name] ?? throw new \InvalidArgumentException(Text::_('COM_JOOMLEAGUE_TEMPLATE_ERROR_FIELD_UNKNOWN'));
			$valid = match ($field['type'] ?? null) { 'boolean' => is_bool($value), 'integer' => is_int($value), 'string' => is_string($value), default => false };
			if (!$valid || (isset($field['enum']) && !in_array($value, $field['enum'], true))
				|| ($valid && $field['type'] === 'string' && isset($field['max_length']) && strlen($value) > $field['max_length'])
				|| ($valid && $field['type'] === 'integer' && ((isset($field['min']) && $value < $field['min']) || (isset($field['max']) && $value > $field['max'])))) throw new \InvalidArgumentException(Text::_('COM_JOOMLEAGUE_TEMPLATE_ERROR_VALUE_INVALID'));
		}
	}

	/** @return array<string,mixed> */
	private function object(string $json): array
	{
		$value = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
		if (!is_array($value) || (array_is_list($value) && $value !== []) || !str_starts_with(ltrim($json), '{')) throw new \UnexpectedValueException(Text::_('COM_JOOMLEAGUE_TEMPLATE_ERROR_CONFIG_INVALID'));
		return $value;
	}

	/** @return array<string,mixed> */
	private function nullableObject(mixed $json): array
	{
		return $json === null ? [] : $this->object((string) $json);
	}
}
