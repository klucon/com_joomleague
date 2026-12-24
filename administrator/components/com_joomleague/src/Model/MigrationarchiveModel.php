<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\ParameterType;
use RuntimeException;

/**
 * Migration archive: every source row kept verbatim by a migration and the tasks the operator skipped.
 *
 * Nothing here changes converted data; resolving a task only records that an administrator finished it.
 */
final class MigrationarchiveModel extends BaseDatabaseModel
{
	public const PAGE_SIZE = 50;

	public const STATES = ['open', 'resolved'];

	/** @return list<object> */
	public function getIssues(string $state): array
	{
		if (!in_array($state, self::STATES, true)) {
			$state = 'open';
		}

		$db = $this->getDatabase();
		$query = $db->getQuery(true)
			->select([
				'i.id', 'i.record_id', 'i.severity', 'i.issue_code', 'i.message', 'i.context_json', 'i.state',
				'i.resolution_json', 'i.created', 'i.resolved', 'i.resolved_by',
				'r.source_table', 'r.source_identity_json', 'r.source_payload_json', 'u.name AS resolved_by_name',
			])
			->from($db->quoteName('#__joomleague_migration_issue', 'i'))
			->join('LEFT', $db->quoteName('#__joomleague_migration_record', 'r'), 'r.id = i.record_id')
			->join('LEFT', $db->quoteName('#__users', 'u'), 'u.id = i.resolved_by')
			->where('i.state = :state')
			->bind(':state', $state)
			->order('i.id ASC');
		$issues = $db->setQuery($query)->loadObjectList();

		foreach ($issues as $issue) {
			$issue->context = $this->decode($issue->context_json);
			$issue->resolution = $this->decode($issue->resolution_json);
			$issue->match_url = $this->matchExists((int) ($issue->context['target_match_id'] ?? 0))
				? 'index.php?option=com_joomleague&view=matchlineup&match_id=' . (int) $issue->context['target_match_id']
				: null;
			$issue->round_url = $this->roundExists((int) ($issue->context['target_round_id'] ?? 0))
				? 'index.php?option=com_joomleague&view=matches&round_id=' . (int) $issue->context['target_round_id']
				: null;
		}

		return $issues;
	}

	/** @return array<string, int> */
	public function getIssueCounts(): array
	{
		$db = $this->getDatabase();
		$query = $db->getQuery(true)
			->select(['state', 'COUNT(*) AS total'])
			->from($db->quoteName('#__joomleague_migration_issue'))
			->group('state');
		$counts = ['open' => 0, 'resolved' => 0];

		foreach ($db->setQuery($query)->loadObjectList() as $row) {
			if (isset($counts[$row->state])) {
				$counts[$row->state] = (int) $row->total;
			}
		}

		return $counts;
	}

	/**
	 * Archived source rows: rows kept verbatim in the migration audit instead of becoming native records.
	 *
	 * @return array{items: list<object>, total: int}
	 */
	public function getRecords(string $table, string $reason, string $search, int $start): array
	{
		$db = $this->getDatabase();
		$query = $db->getQuery(true)
			->from($db->quoteName('#__joomleague_migration_record'))
			->where('(' . $db->quoteName('outcome') . " = 'archived' OR " . $db->quoteName('target_entity') . " = 'migration_batch')");

		if ($table !== '') {
			$query->where($db->quoteName('source_table') . ' = :table')->bind(':table', $table);
		}

		if ($reason !== '') {
			$query->where($db->quoteName('message_code') . ' = :reason')->bind(':reason', $reason);
		}

		if ($search !== '') {
			$like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
			$query->where('(' . $db->quoteName('source_payload_json') . ' LIKE :search OR '
				. $db->quoteName('source_identity_json') . ' LIKE :search2)')
				->bind(':search', $like)
				->bind(':search2', $like);
		}

		$count = clone $query;
		$total = (int) $db->setQuery($count->select('COUNT(*)'))->loadResult();
		$query->select(['id', 'source_table', 'source_identity_json', 'source_payload_json', 'target_entity', 'target_identity', 'outcome', 'message_code'])
			->order('id ASC');
		$items = $db->setQuery($query, max(0, $start), self::PAGE_SIZE)->loadObjectList();

		return ['items' => $items, 'total' => $total];
	}

	/** @return array{tables: array<string, int>, reasons: array<string, int>} */
	public function getFacets(): array
	{
		$db = $this->getDatabase();
		$facets = ['tables' => [], 'reasons' => []];

		foreach (['tables' => 'source_table', 'reasons' => 'message_code'] as $key => $column) {
			$query = $db->getQuery(true)
				->select([$db->quoteName($column, 'value'), 'COUNT(*) AS total'])
				->from($db->quoteName('#__joomleague_migration_record'))
				->where('(' . $db->quoteName('outcome') . " = 'archived' OR " . $db->quoteName('target_entity') . " = 'migration_batch')")
				->group($db->quoteName($column))
				->order($db->quoteName($column));

			foreach ($db->setQuery($query)->loadObjectList() as $row) {
				$facets[$key][(string) $row->value] = (int) $row->total;
			}
		}

		return $facets;
	}

	/** Mark a task resolved or open again; the note and the user are kept with the task. */
	public function setIssueState(int $id, string $state, string $note): void
	{
		if ($id < 1 || !in_array($state, self::STATES, true)) {
			throw new RuntimeException('COM_JOOMLEAGUE_MIGRATIONARCHIVE_ERROR_ISSUE', 400);
		}

		$db = $this->getDatabase();
		$exists = (int) $db->setQuery(
			$db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__joomleague_migration_issue'))
				->where('id = :id')->bind(':id', $id, ParameterType::INTEGER)
		)->loadResult();

		if ($exists !== 1) {
			throw new RuntimeException('COM_JOOMLEAGUE_MIGRATIONARCHIVE_ERROR_ISSUE', 404);
		}

		$user = Factory::getApplication()->getIdentity();
		$userId = (int) $user->id;
		$resolved = $state === 'resolved' ? Factory::getDate()->toSql() : null;
		$resolution = $state === 'resolved'
			? json_encode(['note' => mb_substr(trim($note), 0, 2000), 'user_id' => $userId], JSON_UNESCAPED_UNICODE)
			: null;
		$resolvedBy = $state === 'resolved' ? $userId : 0;
		$query = $db->getQuery(true)
			->update($db->quoteName('#__joomleague_migration_issue'))
			->set($db->quoteName('state') . ' = :state')
			->set($db->quoteName('resolved') . ' = :resolved')
			->set($db->quoteName('resolved_by') . ' = :resolvedBy')
			->set($db->quoteName('resolution_json') . ' = :resolution')
			->where('id = :id')
			->bind(':state', $state)
			->bind(':resolved', $resolved, $resolved === null ? ParameterType::NULL : ParameterType::STRING)
			->bind(':resolvedBy', $resolvedBy, ParameterType::INTEGER)
			->bind(':resolution', $resolution, $resolution === null ? ParameterType::NULL : ParameterType::STRING)
			->bind(':id', $id, ParameterType::INTEGER);
		$db->setQuery($query)->execute();
	}

	/** @return array<string, mixed> */
	private function decode(?string $json): array
	{
		if ($json === null || $json === '') {
			return [];
		}

		$value = json_decode($json, true);

		return is_array($value) ? $value : [];
	}

	private function matchExists(int $id): bool
	{
		return $id > 0 && $this->exists('#__joomleague_project_match', $id);
	}

	private function roundExists(int $id): bool
	{
		return $id > 0 && $this->exists('#__joomleague_project_round', $id);
	}

	private function exists(string $table, int $id): bool
	{
		$db = $this->getDatabase();

		return (int) $db->setQuery(
			$db->getQuery(true)->select('COUNT(*)')->from($db->quoteName($table))
				->where('id = :id')->bind(':id', $id, ParameterType::INTEGER)
		)->loadResult() === 1;
	}
}
