<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Administrator\Service;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

/** Self-references are data, never uploaded UPDATE statements or SQL expressions. */
final class ImportTemplateMasterGuard
{
	private array $projects = [];

	public function __construct(private readonly DatabaseInterface $database) {}

	public function prepare(array $inserts): array
	{
		foreach ($inserts as &$insert) $insert = $this->collect($insert);
		unset($insert);
		$this->validate();
		return $inserts;
	}

	/** Records the template master of every project row and imports the row without it (bound later by apply()). */
	public function collect(array $insert): array
	{
		if ($insert['table'] !== '#__joomleague_project') return $insert;
		$column = array_search('template_master_project_id', $insert['columns'], true);
		if ($column === false) return $insert;
		foreach ($insert['rows'] as &$values) {
			$row = array_combine($insert['columns'], $values);
			$id = $this->identifier($row['id'] ?? null);
			$master = $row['template_master_project_id'] === null ? null : $this->identifier($row['template_master_project_id']);
			if (!is_string($row['uuid'] ?? null) || isset($this->projects[$id]) || $master === $id) throw new \RuntimeException('COM_JOOMLEAGUE_TEMPLATE_MASTER_INVALID');
			$this->projects[$id] = ['uuid' => $row['uuid'], 'master' => $master];
			$values[$column] = null;
		}
		unset($values);
		return $insert;
	}

	/** Every master must be an imported project that has no master itself. */
	public function validate(): void
	{
		foreach ($this->projects as $row) {
			if ($row['master'] !== null && (!isset($this->projects[$row['master']]) || $this->projects[$row['master']]['master'] !== null)) throw new \RuntimeException('COM_JOOMLEAGUE_TEMPLATE_MASTER_INVALID');
		}
	}

	/** State for an import that continues in later requests. */
	public function export(): array
	{
		return $this->projects;
	}

	public static function restore(DatabaseInterface $database, array $projects): self
	{
		$guard = new self($database);
		foreach ($projects as $id => $row) $guard->projects[(int) $id] = ['uuid' => (string) $row['uuid'], 'master' => $row['master'] === null ? null : (int) $row['master']];
		return $guard;
	}

	/** Called inside the import transaction, after all data inserts. */
	public function apply(): void
	{
		$db = $this->database;
		$pending = [];
		foreach ($this->projects as $id => $expected) {
			$query = $db->getQuery(true)->select(['uuid', 'template_master_project_id'])->from($db->quoteName('#__joomleague_project'))->where('id = :id')->bind(':id', $id);
			$row = $db->setQuery($query)->loadObject();
			if ($row === null || !hash_equals($expected['uuid'], (string) $row->uuid)
				|| ($row->template_master_project_id !== null && (int) $row->template_master_project_id !== $expected['master'])) throw new \RuntimeException('COM_JOOMLEAGUE_TEMPLATE_MASTER_INVALID');
			if ($row->template_master_project_id === null && $expected['master'] !== null) $pending[$id] = $expected['master'];
		}
		$repository = new ProjectTemplateConfigRepository($db);
		foreach ($pending as $id => $master) {
			$repository->bindMasterInTransaction((int) $id, $master);
		}
	}

	private function identifier(mixed $value): int
	{
		if (!is_int($value) && !is_string($value)) throw new \RuntimeException('COM_JOOMLEAGUE_TEMPLATE_MASTER_INVALID');
		$number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
		if ($number === false) throw new \RuntimeException('COM_JOOMLEAGUE_TEMPLATE_MASTER_INVALID');
		return (int) $number;
	}
}
