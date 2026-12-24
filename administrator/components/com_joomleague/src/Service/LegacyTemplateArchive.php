<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Administrator\Service;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use RuntimeException;

/**
 * Verbatim archive of legacy template settings that have no native equivalent.
 * The archive is read-only evidence: it is never applied by the frontend.
 */
final class LegacyTemplateArchive
{
	public const TABLE = '#__joomleague_project_legacy_template';
	public const MAX_PARAMS_BYTES = 1048576;

	public function __construct(private readonly DatabaseInterface $db) {}

	/** @return list<array{source_template: string, target_template: ?string, source_params: string, source_checksum: string}> */
	public function forProject(int $projectId): array
	{
		if ($projectId < 1) return [];
		$db = $this->db;
		$query = $db->getQuery(true)
			->select($db->quoteName(['source_template', 'target_template', 'source_params', 'source_checksum']))
			->from($db->quoteName(self::TABLE))
			->where($db->quoteName('project_id') . ' = :projectId')
			->bind(':projectId', $projectId, ParameterType::INTEGER)
			->order($db->quoteName('source_template') . ' ASC, ' . $db->quoteName('id') . ' ASC');
		$rows = [];
		foreach ($db->setQuery($query)->loadAssocList() as $row) {
			$rows[] = [
				'source_template' => (string) $row['source_template'],
				'target_template' => $row['target_template'] === null ? null : (string) $row['target_template'],
				'source_params' => (string) $row['source_params'],
				'source_checksum' => trim((string) $row['source_checksum']),
			];
		}

		return $rows;
	}

	/** Copies the archive with the project so that a clone keeps every legacy setting. */
	public function cloneProject(int $sourceProjectId, int $newProjectId): void
	{
		$db = $this->db;
		$columns = ['source_row_id', 'source_project_id', 'source_template', 'target_template', 'source_params', 'source_checksum'];
		$query = $db->getQuery(true)->select($db->quoteName($columns))->from($db->quoteName(self::TABLE))
			->where($db->quoteName('project_id') . ' = :projectId')->bind(':projectId', $sourceProjectId, ParameterType::INTEGER)
			->order($db->quoteName('id') . ' ASC');
		foreach ($db->setQuery($query)->loadObjectList() as $row) {
			$row->project_id = $newProjectId;
			$db->insertObject(self::TABLE, $row);
		}
	}

	/** SHA-256 of the exact stored bytes. */
	public static function checksum(string $params): string
	{
		return hash('sha256', $params);
	}

	/**
	 * Import contract: codes are plain identifiers, the text is bounded valid UTF-8 and the checksum proves that
	 * not a single character changed between the converter and the database.
	 *
	 * @param array<string, mixed> $row
	 */
	public static function validateRow(array $row): void
	{
		$source = $row['source_template'] ?? null;
		$target = $row['target_template'] ?? null;
		$params = $row['source_params'] ?? null;
		$checksum = $row['source_checksum'] ?? null;
		$code = '/\A[a-z][a-z0-9_]{0,99}\z/D';
		if (!is_string($source) || preg_match($code, $source) !== 1
			|| ($target !== null && (!is_string($target) || preg_match($code, $target) !== 1))
			|| !is_string($params) || strlen($params) > self::MAX_PARAMS_BYTES || preg_match('//u', $params) !== 1
			|| !is_string($checksum) || preg_match('/\A[0-9a-f]{64}\z/D', $checksum) !== 1
			|| !hash_equals(self::checksum($params), $checksum)) {
			throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
		}
	}
}
