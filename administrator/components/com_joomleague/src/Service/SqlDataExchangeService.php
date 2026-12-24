<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Administrator\Service;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\CMS\Utility\Utility;
use RuntimeException;
use Throwable;

final class SqlDataExchangeService
{
	// Formats 2 through 5 require native awards, match bonuses, matrix settings and roster zero display.
	private const IMPORT_FORMATS = [1, '1', 2, '2', 3, '3', 4, '4', 5, '5', 6, '6', 7, '7'];
	private ?array $trustedImportDdl = null;
	private ?array $trustedImportTables = null;
	private array $importColumns = [];
	private array $importProfileVersions = [];
	private array $importCatalogueReferences = [];
	private ?PostgresqlStatementGuard $batchStatementGuard = null;
	private bool $batchTransaction = false;
	private const ASSOCIATION_TABLES = ['#__joomleague_position_event_type', '#__joomleague_position_statistic'];
	public function __construct(private readonly DatabaseInterface $database, private readonly string $componentRoot)
	{
	}

	/** @param list<string> $requestedTables */
	public function export(array $requestedTables, bool $includePrivateContacts = false): string
	{
		$installed = ComponentTableCatalog::installed($this->database);
		$tables = array_values(array_intersect(array_keys($this->schemaTables()), $installed, array_unique($requestedTables)));

		if ($tables === []) {
			throw new RuntimeException('COM_JOOMLEAGUE_DATAEXCHANGE_ERROR_NO_TABLES');
		}

		$driver = $this->database->getName() === 'pgsql' ? 'postgresql' : 'mysql';
		$schemaFile = $this->componentRoot . '/sql/install.' . ($driver === 'mysql' ? 'mysql.utf8' : 'postgresql') . '.sql';
		$schema = (string) file_get_contents($schemaFile);
		$statements = $this->splitSql($schema);
		$output = [
			'-- JoomLeague 6.2 table export',
			'-- Database driver: ' . $driver,
			'-- Generated: ' . gmdate('Y-m-d H:i:s') . ' UTC',
			'-- Contains structure and data for ' . count($tables) . ' selected tables.',
			($includePrivateContacts ? '-- May include private native contact emails.' : '-- Private native contact email values are omitted.'),
			'',
		];

		foreach ($tables as $table) {
			$output[] = '-- Table: ' . $table;
			foreach ($statements as $statement) {
				if ($this->statementBelongsToTable($statement, $table)) {
					$output[] = rtrim($statement, "; \t\r\n") . ';';
				}
			}
			$output[] = '';
			$this->appendRows($output, $table, $includePrivateContacts);
			$output[] = '';
		}

		return implode("\n", $output);
	}

	/** @return array{executed: int, skipped: int} */
	public function import(string $sql, bool $allowPrivateContacts = false): array
	{
		$this->importColumns = [];
		$this->importProfileVersions = [];
		$this->importCatalogueReferences = [];
		if (strlen($sql) > (int) Utility::getMaxUploadSize()) {
			throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_SIZE');
		}

		$isCanonicalMigration = preg_match('/\A(?:\xEF\xBB\xBF)?\s*-- Canonical JoomLeague 6\.2 migration package(?:\r?\n|$)/', $sql) === 1;
		$statements = $this->splitSql($sql);
		$statements = array_values(array_filter(array_map('trim', $statements)));
		if ($statements === []) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
		foreach ($statements as $statement) {
			if (!$this->isAllowedImportStatement($statement)) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
		}

		$ddl = array_values(array_filter($statements, static fn (string $statement): bool => preg_match('/^CREATE\s/i', $statement) === 1));
		$inserts = array_values(array_filter($statements, static fn (string $statement): bool => preg_match('/^INSERT\s/i', $statement) === 1));
		$ddlOrder = array_flip($this->trustedDdl());
		usort($ddl, static fn (string $a, string $b): int => $ddlOrder[rtrim($a, ';')] <=> $ddlOrder[rtrim($b, ';')]);
		$preparedDdl = array_map(fn (string $statement): string => $this->prepareStatement($statement), $ddl);
		// Joomla SQL exports escape backslashes on both supported database drivers.
		$preparedInserts = array_map(fn (string $statement): array => (new SqlInsertDataParser())->parse($statement), $inserts);
		$this->validateImportFormat($preparedInserts, $isCanonicalMigration);
		$this->assertPrivateContacts($preparedInserts, $allowPrivateContacts);
		$this->validateNativePresentationInserts($preparedInserts);
		$preparedInserts = $this->orderInserts($preparedInserts);
		$templateMasters = new ImportTemplateMasterGuard($this->database);
		$preparedInserts = $templateMasters->prepare($preparedInserts);
		$executed = 0;
		$skipped = 0;
		$createdTables = [];
		$createdIndexes = [];
		$transactionStarted = false;
		$statementGuard = null;
		$this->acquireImportLock();

		try {
			foreach ($ddl as $index => $statement) {
				$object = $this->ddlObject($statement);
				$tableExisted = $this->tableExists($object['table']);
				$indexExisted = $object['index'] !== null && $tableExisted
					? $this->indexExists($object['table'], $object['index'])
					: false;
				if ($indexExisted) { $skipped++; continue; }

				$this->database->setQuery($preparedDdl[$index])->execute();
				$executed++;

				if (!$tableExisted && $this->tableExists($object['table'])) {
					$createdTables[] = $object['table'];
				}
				if ($object['index'] !== null && !$indexExisted && $this->indexExists($object['table'], $object['index'])) {
					$createdIndexes[] = $object;
				}
			}

			$this->database->transactionStart();
			$transactionStarted = true;
			$statementGuard = PostgresqlStatementGuard::attach($this->database);
			$this->lockPostgreSqlTables();
			$catalogue = new ImportCatalogueGuard($this->database);
			$groupGuard = new ImportGroupGuard($this->database);
			$bindings = [];
			$positionPolicyProjects = [];
			$bracketIds = [];
			$catalogueSkips = [];
			// Resolve identities before any data INSERT. The same source may be
			// imported again, but it must never silently inherit another owner.
			foreach ($preparedInserts as $index => $insert) {
				if (in_array($insert['table'], ['#__joomleague_project_bracket','#__joomleague_bracket_node','#__joomleague_bracket_match'], true)) {
					foreach ($insert['rows'] as $values) {
						$row = array_combine($insert['columns'], $values);
						$bracketId = $row[$insert['table'] === '#__joomleague_project_bracket' ? 'id' : 'bracket_id'] ?? null;
						if ((!is_int($bracketId) && !is_string($bracketId)) || !ctype_digit((string)$bracketId) || (int)$bracketId < 1) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
						$bracketIds[(int)$bracketId] = true;
					}
				}
				if ($insert['table'] === '#__joomleague_project' && in_array('position_codes_json', $insert['columns'], true)) {
					foreach ($insert['rows'] as $values) {
						$row = array_combine($insert['columns'], $values);
						if (!is_string($row['uuid'] ?? null)) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
						$positionPolicyProjects[$row['uuid']] = true;
					}
				}
				if (!ImportCatalogueGuard::protects($insert['table']) && !ImportGroupGuard::protects($insert['table'])) continue;
				foreach ($insert['rows'] as $offset => $values) {
					$row = array_combine($insert['columns'], array_map(fn($value) => is_array($value) ? $this->activeProfileVersionId($value['profile']) : $value, $values));
					$guard = ImportGroupGuard::protects($insert['table']) ? $groupGuard : $catalogue;
					if ($guard->existing($insert['table'], $row)) $catalogueSkips[$index][$offset] = true;
					if ($insert['table'] === '#__joomleague_sport_type' && isset($row['code'], $row['profile_version_id'])) $bindings[] = ['code'=>(string)$row['code'], 'version'=>(int)$row['profile_version_id'], 'id'=>isset($row['id'])?(int)$row['id']:null];
				}
			}
			$associationInserts = [];
			foreach ($preparedInserts as $index => $insert) {
				$protected = ImportCatalogueGuard::protects($insert['table']) || ImportGroupGuard::protects($insert['table']);
				if (in_array($insert['table'], ['#__joomleague_position_event_type', '#__joomleague_position_statistic'], true)) {
					$associationInserts[] = $insert;
					continue;
				}
				if ($protected) {
					$skipped += count($catalogueSkips[$index] ?? []);
					$insert['rows'] = array_values(array_filter($insert['rows'], static fn($offset) => !isset($catalogueSkips[$index][$offset]), ARRAY_FILTER_USE_KEY));
					if ($insert['rows'] === []) continue;
				}
				$query = $this->boundInsert($insert, !$protected);
				$this->database->setQuery($query)->execute();
				if ($this->database->getAffectedRows() === 0) $skipped++; else $executed++;
			}
			foreach (array_keys($bracketIds) as $bracketId) (new BracketRepository($this->database))->graph($bracketId);
			$templateMasters->apply();
			if ($isCanonicalMigration) {
				$executed += $this->materializeImportedSportTypes($bindings);
			}
			// Catalogue IDs exist only after profile materialization; resolve links by owner/code.
			foreach ($associationInserts as $insert) {
				$this->database->setQuery($this->boundInsert($insert))->execute();
				if ($this->database->getAffectedRows() === 0) $skipped++; else $executed++;
			}
			foreach (array_keys($positionPolicyProjects) as $uuid) {
				$query = $this->database->getQuery(true)->select('id')->from($this->database->quoteName('#__joomleague_project'))
					->where('uuid=:uuid')->bind(':uuid', $uuid);
				$projectId = (int) $this->database->setQuery($query)->loadResult();
				(new ProjectPositionPolicy($this->database))->positions($projectId);
			}
			$this->synchronizePostgreSqlIdentitySequences();
			// Imported rows bypass model cascade hooks. Removing these cheap
			// markers makes the next standings read rebuild every affected scope.
			if ($this->tableExists('#__joomleague_standing_freshness')) {
				$this->database->setQuery(
					$this->database->getQuery(true)->delete($this->database->quoteName('#__joomleague_standing_freshness'))
				)->execute();
			}
			$this->database->transactionCommit();
			$transactionStarted = false;
		} catch (Throwable $error) {
			if ($transactionStarted) {
				try {
					$this->database->transactionRollback();
				} catch (Throwable) {
					// Preserve the original import error when a driver already closed the transaction.
				}
			}

			if ($createdTables !== [] || $createdIndexes !== []) {
				$recovered = $this->recoverCreatedObjects($createdTables, $createdIndexes);
				throw new RuntimeException(
					$recovered
						? 'COM_JOOMLEAGUE_DATAIMPORT_ERROR_RECOVERED'
						: 'COM_JOOMLEAGUE_DATAIMPORT_ERROR_RECOVERY_INCOMPLETE',
					0,
					$error
				);
			}

			throw $error;
		} finally {
			$statementGuard?->detach($this->database);
			$this->releaseImportLock();
		}

		return compact('executed', 'skipped');
	}

	/*
	 * Batch import of a canonical migration package into a JoomLeague installation without data
	 * (MigrationPackageImport). The checks and the insert order are the same as import(); the work is split over
	 * several requests, so a large package fits into the memory and time limits of ordinary hosting.
	 */

	/**
	 * Checks one statement of the package. Returns the parsed INSERT (ready for the spool) or null for trusted DDL.
	 *
	 * @param array<string, mixed> $state shared scan state, stored between requests
	 */
	public function batchInspect(string $statement, array &$state, bool $allowPrivateContacts): ?array
	{
		if (preg_match('/^CREATE\s/i', $statement) === 1) {
			if (!$this->isAllowedImportStatement($statement)) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
			$state['ddl'][] = $statement;
			return null;
		}
		if (preg_match('/^INSERT\s/i', $statement) !== 1) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
		try {
			$insert = (new SqlInsertDataParser())->parse($statement);
		} catch (RuntimeException) {
			throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
		}
		$schema = $this->schemaTables()[$insert['table']] ?? null;
		if ($schema === null || array_diff($insert['columns'], $schema['columns']) !== []) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
		$state['format'] ??= ['declared' => false, 'needs_declaration' => false];
		$this->collectImportFormat($insert, true, $state['format']);
		$this->assertPrivateContacts([$insert], $allowPrivateContacts);
		$this->validateNativePresentationInserts([$insert]);
		if (in_array($insert['table'], ['#__joomleague_project_bracket','#__joomleague_bracket_node','#__joomleague_bracket_match'], true)) {
			foreach ($insert['rows'] as $values) {
				$row = array_combine($insert['columns'], $values);
				$bracketId = $row[$insert['table'] === '#__joomleague_project_bracket' ? 'id' : 'bracket_id'] ?? null;
				if ((!is_int($bracketId) && !is_string($bracketId)) || !ctype_digit((string) $bracketId) || (int) $bracketId < 1) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
				$state['brackets'][(string) (int) $bracketId] = true;
			}
		}
		if ($insert['table'] === '#__joomleague_project' && in_array('position_codes_json', $insert['columns'], true)) {
			foreach ($insert['rows'] as $values) {
				$row = array_combine($insert['columns'], $values);
				if (!is_string($row['uuid'] ?? null)) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
				$state['position_projects'][$row['uuid']] = true;
			}
		}
		if ($insert['table'] === '#__joomleague_sport_type') {
			foreach ($insert['rows'] as $values) {
				$row = array_combine($insert['columns'], array_map(fn ($value) => is_array($value) ? $this->activeProfileVersionId($value['profile']) : $value, $values));
				if (isset($row['code'], $row['profile_version_id'])) $state['bindings'][] = ['code' => (string) $row['code'], 'version' => (int) $row['profile_version_id'], 'id' => isset($row['id']) ? (int) $row['id'] : null];
			}
		}
		if ($insert['table'] === '#__joomleague_project') {
			$guard = ImportTemplateMasterGuard::restore($this->database, $state['template_masters'] ?? []);
			$insert = $guard->collect($insert);
			$state['template_masters'] = $guard->export();
		}
		return $insert;
	}

	/** Checks that need the whole package, after the last statement. */
	public function batchCompleteScan(array $state): void
	{
		$this->assertImportFormat($state['format'] ?? ['declared' => false, 'needs_declaration' => false]);
		ImportTemplateMasterGuard::restore($this->database, $state['template_masters'] ?? [])->validate();
	}

	/** Tables in insert order; true when rows of the table reference other rows of the same table. */
	public function batchTables(): array
	{
		$tables = [];
		foreach ($this->schemaTables() as $table => $schema) $tables[$table] = $schema['parents'] !== [];
		return $tables;
	}

	public function batchIsDeferred(string $table): bool
	{
		return in_array($table, self::ASSOCIATION_TABLES, true);
	}

	/** Orders the rows of one self-referencing table so that parents come first. */
	public function batchOrder(array $inserts): array
	{
		return $this->orderInserts($inserts);
	}

	public function batchBegin(): void
	{
		$this->acquireImportLock();
		try {
			$this->database->transactionStart();
			$this->batchTransaction = true;
			$this->batchStatementGuard = PostgresqlStatementGuard::attach($this->database);
			$this->lockPostgreSqlTables();
		} catch (Throwable $error) {
			$this->batchAbort();
			throw $error;
		}
	}

	public function batchCommit(): void
	{
		$this->database->transactionCommit();
		$this->batchTransaction = false;
		$this->batchStatementGuard?->detach($this->database);
		$this->batchStatementGuard = null;
		$this->releaseImportLock();
	}

	public function batchAbort(): void
	{
		if ($this->batchTransaction) {
			try {
				$this->database->transactionRollback();
			} catch (Throwable) {
				// The driver may already have closed the transaction.
			}
		}
		$this->batchTransaction = false;
		$this->batchStatementGuard?->detach($this->database);
		$this->batchStatementGuard = null;
		$this->releaseImportLock();
	}

	/** Trusted CREATE statements of the package, in schema order. Returns the number executed. */
	public function batchDdl(array $ddl): int
	{
		$order = array_flip($this->trustedDdl());
		usort($ddl, static fn (string $a, string $b): int => $order[rtrim($a, ';')] <=> $order[rtrim($b, ';')]);
		$executed = 0;
		foreach ($ddl as $statement) {
			$object = $this->ddlObject($statement);
			if ($object['index'] !== null && $this->tableExists($object['table']) && $this->indexExists($object['table'], $object['index'])) continue;
			$this->database->setQuery($this->prepareStatement($statement))->execute();
			$executed++;
		}
		return $executed;
	}

	/**
	 * Inserts one spooled INSERT like import(): identical catalogue and group rows that already exist are skipped,
	 * conflicting ones stop the import.
	 *
	 * @return array{executed: int, skipped: int}
	 */
	public function batchInsert(array $insert): array
	{
		$skipped = 0;
		$catalogue = ImportCatalogueGuard::protects($insert['table']);
		$group = ImportGroupGuard::protects($insert['table']);
		if ($catalogue || $group) {
			$guard = $group ? new ImportGroupGuard($this->database) : new ImportCatalogueGuard($this->database);
			$rows = [];
			foreach ($insert['rows'] as $values) {
				$row = array_combine($insert['columns'], array_map(fn ($value) => is_array($value) ? $this->activeProfileVersionId($value['profile']) : $value, $values));
				if ($guard->existing($insert['table'], $row)) $skipped++; else $rows[] = $values;
			}
			if ($rows === []) return ['executed' => 0, 'skipped' => $skipped];
			$insert['rows'] = $rows;
		}
		$this->database->setQuery($this->boundInsert($insert, !($catalogue || $group)))->execute();
		return $this->database->getAffectedRows() === 0 ? ['executed' => 0, 'skipped' => $skipped + 1] : ['executed' => 1, 'skipped' => $skipped];
	}

	/** After all data rows: brackets, template masters and the sport profile catalogues. Returns rows created. */
	public function batchFinishData(array $state): int
	{
		foreach (array_keys($state['brackets'] ?? []) as $bracketId) (new BracketRepository($this->database))->graph((int) $bracketId);
		ImportTemplateMasterGuard::restore($this->database, $state['template_masters'] ?? [])->apply();
		return $this->materializeImportedSportTypes($state['bindings'] ?? []);
	}

	/** After the catalogue links: project position policies, identity sequences and standings freshness. */
	public function batchFinishProjects(array $state): void
	{
		foreach (array_keys($state['position_projects'] ?? []) as $uuid) {
			$query = $this->database->getQuery(true)->select('id')->from($this->database->quoteName('#__joomleague_project'))
				->where('uuid=:uuid')->bind(':uuid', $uuid);
			$projectId = (int) $this->database->setQuery($query)->loadResult();
			(new ProjectPositionPolicy($this->database))->positions($projectId);
		}
		$this->synchronizePostgreSqlIdentitySequences();
		if ($this->tableExists('#__joomleague_standing_freshness')) {
			$this->database->setQuery(
				$this->database->getQuery(true)->delete($this->database->quoteName('#__joomleague_standing_freshness'))
			)->execute();
		}
	}

	private function acquireImportLock(): void
	{
		if ($this->database->getName() === 'pgsql') {
			$deadline = microtime(true) + 30;
			do {
				$locked = $this->database->setQuery("SELECT pg_try_advisory_lock(hashtext('com_joomleague.sql_import'))")->loadResult();
				if (in_array($locked, [true, 1, '1', 't'], true)) return;
				usleep(100000);
			} while (microtime(true) < $deadline);
			throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_LOCK');
		}

		$locked = (int) $this->database->setQuery("SELECT GET_LOCK('com_joomleague.sql_import', 30)")->loadResult();
		if ($locked !== 1) {
			throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_LOCK');
		}
	}

	private function releaseImportLock(): void
	{
		try {
			if ($this->database->getName() === 'pgsql') {
				$this->database->setQuery("SELECT pg_advisory_unlock(hashtext('com_joomleague.sql_import'))")->execute();
				return;
			}

			$this->database->setQuery("SELECT RELEASE_LOCK('com_joomleague.sql_import')")->execute();
		} catch (Throwable) {
			// The database connection also releases a session lock when it closes.
		}
	}

	/** @return array{table: string, index: ?string} */
	private function ddlObject(string $statement): array
	{
		if (preg_match('/^CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+[`"](#__joomleague_[a-z0-9_]+)[`"]\s*\(/i', $statement, $match) === 1) {
			return ['table' => $match[1], 'index' => null];
		}

		if (preg_match('/^CREATE\s+(?:UNIQUE\s+)?INDEX\s+(?:IF\s+NOT\s+EXISTS\s+)?[`"]([a-z0-9_]+)[`"]\s+ON\s+[`"](#__joomleague_[a-z0-9_]+)[`"]\s*\(/i', $statement, $match) === 1) {
			return ['table' => $match[2], 'index' => $match[1]];
		}

		throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
	}

	private function tableExists(string $table): bool
	{
		return in_array($this->database->replacePrefix($table), $this->database->getTableList(), true);
	}

	private function indexExists(string $table, string $index): bool
	{
		if (!$this->tableExists($table)) {
			return false;
		}
		if ($this->database->getName() === 'pgsql') {
			// Joomla's unscoped constraint lookup is ambiguous when another schema
			// uses the same named primary key. Inspect this schema/table only.
			$name = $this->database->replacePrefix($table);
			$query = $this->database->getQuery(true)
				->select('COUNT(*)')->from('pg_catalog.pg_index AS relation')
				->innerJoin('pg_catalog.pg_class AS target ON target.oid=relation.indrelid')
				->innerJoin('pg_catalog.pg_namespace AS scope ON scope.oid=target.relnamespace')
				->innerJoin('pg_catalog.pg_class AS idx ON idx.oid=relation.indexrelid')
				->where('scope.nspname=current_schema()')->where('target.relname=:table')->where('idx.relname=:index')
				->bind(':table',$name)->bind(':index',$index);
			return (int)$this->database->setQuery($query)->loadResult() > 0;
		}

		foreach ($this->database->getTableKeys($this->database->replacePrefix($table)) as $key) {
			$name = $key->Key_name ?? $key->idxName ?? null;
			if (is_string($name) && strcasecmp($name, $index) === 0) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param list<string> $tables
	 * @param list<array{table: string, index: ?string}> $indexes
	 */
	private function recoverCreatedObjects(array $tables, array $indexes): bool
	{
		$complete = true;

		foreach (array_reverse($indexes) as $object) {
			if ($object['index'] === null || !$this->indexExists($object['table'], $object['index'])) {
				continue;
			}

			try {
				$sql = $this->database->getName() === 'pgsql'
					? 'DROP INDEX ' . $this->database->quoteName($object['index'])
					: 'DROP INDEX ' . $this->database->quoteName($object['index']) . ' ON ' . $this->database->quoteName($object['table']);
				$this->database->setQuery($sql)->execute();
			} catch (Throwable) {
				$complete = false;
			}
		}

		foreach (array_reverse(array_unique($tables)) as $table) {
			if (!$this->tableExists($table)) {
				continue;
			}

			try {
				$count = (int) $this->database->setQuery(
					$this->database->getQuery(true)->select('COUNT(*)')->from($this->database->quoteName($table))
				)->loadResult();
				if ($count !== 0) {
					$complete = false;
					continue;
				}
				$this->database->setQuery('DROP TABLE ' . $this->database->quoteName($table))->execute();
			} catch (Throwable) {
				$complete = false;
			}
		}

		return $complete;
	}

	private function synchronizePostgreSqlIdentitySequences(): void
	{
		if ($this->database->getName() !== 'pgsql') {
			return;
		}

		foreach (array_intersect(array_keys($this->schemaTables()), ComponentTableCatalog::installed($this->database)) as $table) {
			if (!array_key_exists('id', $this->database->getTableColumns($table, false))) {
				continue;
			}

			$physicalTable = $this->database->replacePrefix($table);
			$query = $this->database->getQuery(true)
				->select('pg_get_serial_sequence(' . $this->database->quote($physicalTable) . ', ' . $this->database->quote('id') . ')');
			$sequence = (string) $this->database->setQuery($query)->loadResult();

			if ($sequence === '') {
				continue;
			}

			$query = $this->database->getQuery(true)
				->select('COALESCE(MAX(' . $this->database->quoteName('id') . '), 0)')
				->from($this->database->quoteName($table));
			$maximum = (int) $this->database->setQuery($query)->loadResult();
			$nameQuery = $this->database->getQuery(true)->select(['n.nspname', 'c.relname'])
				->from('pg_catalog.pg_class AS c')->innerJoin('pg_catalog.pg_namespace AS n ON n.oid = c.relnamespace')
				->where('c.oid = CAST(:sequence AS regclass)')->bind(':sequence', $sequence);
			$name = $this->database->setQuery($nameQuery)->loadAssoc();
			if (!$name) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
			$identifier = $this->database->quoteName($name['nspname']) . '.' . $this->database->quoteName($name['relname']);
			$state = $this->database->setQuery('SELECT last_value, is_called FROM ' . $identifier)->loadAssoc();
			$called = $maximum > 0 || in_array($state['is_called'], [true, 1, '1', 't'], true) ? 'TRUE' : 'FALSE';
			$nextValue = max(1, $maximum, (int) $state['last_value']);
			$this->database->setQuery(
				'SELECT setval(' . $this->database->quote($sequence) . ', ' . $nextValue . ', ' . $called . ')'
			)->execute();
		}
	}

	private function lockPostgreSqlTables(): void
	{
		if ($this->database->getName() !== 'pgsql') return;
		$this->database->setQuery("SET LOCAL lock_timeout = '30s'")->execute();
		$tables = array_intersect(array_keys($this->schemaTables()), ComponentTableCatalog::installed($this->database));
		if ($tables !== []) $this->database->setQuery('LOCK TABLE ' . implode(', ', $this->database->quoteName($tables)) . ' IN SHARE ROW EXCLUSIVE MODE')->execute();
	}

	/** @param list<array{code:string,version:int,id:?int}> $bindings */
	private function materializeImportedSportTypes(array $bindings): int
	{
		$created = 0;

		foreach ($bindings as $binding) {
			$query = $this->database->getQuery(true)
				->select([
					$this->database->quoteName('sport_type.id'),
					$this->database->quoteName('sport_type.profile_version_id'),
				])
				->from($this->database->quoteName('#__joomleague_sport_type', 'sport_type'))
				->innerJoin($this->database->quoteName('#__joomleague_sport_profile_version', 'version') . ' ON version.id = sport_type.profile_version_id')
				->innerJoin($this->database->quoteName('#__joomleague_sport_profile', 'profile') . ' ON profile.id = version.profile_id')
				->where($this->database->quoteName('sport_type.code') . ' = ' . $this->database->quote($binding['code']))
				->where('sport_type.profile_version_id=' . $binding['version']);
			if ($binding['id'] !== null) $query->where('sport_type.id=' . $binding['id']);

			foreach ($this->database->setQuery($query)->loadObjectList() as $sportType) {
				$counts = (new SportTypeProfileMaterializer($this->database))->materialize(
					(int) $sportType->id,
					(int) $sportType->profile_version_id,
					['positions' => true, 'event_types' => true, 'statistics' => true],
					0
				);
				$created += array_sum($counts);
			}
		}

		return $created;
	}

	/** @param list<string> $output */
	private function appendRows(array &$output, string $table, bool $includePrivateContacts): void
	{
		$columns = array_keys($this->database->getTableColumns($table, false));
		if (!$includePrivateContacts && in_array($table, PrivateContactEmail::TABLES, true)) {
			$columns = array_values(array_diff($columns, ['contact_email']));
		}
		if ($columns === []) return;
		$query = $this->database->getQuery(true)->select($this->database->quoteName($columns))->from($this->database->quoteName($table));
		if (in_array('id', $columns, true)) $query->order($this->database->quoteName('id') . ' ASC');
		$rows = $this->database->setQuery($query)->loadAssocList();
		$parents = $this->schemaTables()[$table]['parents'];
		if ($parents !== []) {
			$ordered = $this->orderInserts([['table' => $table, 'columns' => $columns, 'rows' => array_map('array_values', $rows)]]);
			$rows = [];
			foreach ($ordered as $insert) foreach ($insert['rows'] as $row) $rows[] = array_combine($columns, $row);
		}
		$columnSql = implode(', ', array_map([$this->database, 'quoteName'], $columns));

		foreach ($rows as $row) {
			$values = array_map(fn ($value): string => $value === null ? 'NULL' : $this->database->quote((string) $value), array_values($row));
			$output[] = 'INSERT INTO ' . $this->database->quoteName($table) . ' (' . $columnSql . ') VALUES (' . implode(', ', $values) . ');';
		}
	}

	/** @return list<string> */
	private function splitSql(string $sql): array
	{
		return array_values(array_filter(array_map('trim', $this->database->splitSql($sql))));
	}

	private function statementBelongsToTable(string $statement, string $table): bool
	{
		$quoted = preg_quote($table, '/');
		return preg_match('/^(?:CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+[`"]' . $quoted . '[`"]|CREATE\s+(?:UNIQUE\s+)?INDEX\b[\s\S]*?\sON\s+[`"]' . $quoted . '[`"])(?:\s|\()/i', trim($statement)) === 1;
	}

	private function isAllowedImportStatement(string $statement): bool
	{
		try {
			if (preg_match('/^INSERT\s/i', $statement) === 1) {
				$insert = (new SqlInsertDataParser())->parse($statement);
				$schema = $this->schemaTables()[$insert['table']] ?? null;
				return $schema !== null && array_diff($insert['columns'], $schema['columns']) === [];
			}
			return in_array(rtrim(trim($statement), ';'), $this->trustedDdl(), true)
				&& preg_match('/^CREATE\s/i', $statement) === 1;
		} catch (RuntimeException) { return false; }
	}

	private function trustedDdl(): array
	{
		if ($this->trustedImportDdl !== null) return $this->trustedImportDdl;
		$driver = $this->database->getName() === 'pgsql' ? 'postgresql' : 'mysql.utf8';
		$schema = $this->splitSql((string) file_get_contents($this->componentRoot . '/sql/install.' . $driver . '.sql'));
		return $this->trustedImportDdl = array_values(array_map(
			static fn ($item) => rtrim(trim($item), ';'),
			array_filter($schema, static fn ($item) => preg_match('/^CREATE\s/i', $item) === 1)
		));
	}

	/** Metadata comes exclusively from the packaged schema, never uploaded SQL. */
	private function schemaTables(): array
	{
		if ($this->trustedImportTables !== null) return $this->trustedImportTables;
		$tables = [];
		foreach ($this->trustedDdl() as $ddl) {
			if (preg_match('/^CREATE\s+TABLE\b/i', $ddl) !== 1) continue;
			$table = $this->ddlObject($ddl)['table'];
			preg_match_all('/(?:\(|,)\s*[`"]([a-z][a-z0-9_]*)[`"]\s+[a-z]/i', $ddl, $columns);
			preg_match_all('/FOREIGN\s+KEY\s*\(([^)]+)\)\s+REFERENCES\s+([`"])(#__joomleague_[a-z0-9_]+)\2\s*\(([^)]+)\)/i', $ddl, $references, PREG_SET_ORDER);
			$parents = [];
			foreach ($references as $reference) {
				if ($reference[3] !== $table) continue;
				preg_match_all('/[`"]([a-z0-9_]+)[`"]/i',$reference[1],$sourceColumns);
				preg_match_all('/[`"]([a-z0-9_]+)[`"]/i',$reference[4],$targetColumns);
				if (($targetColumns[1][0]??null)==='id' && count($sourceColumns[1])===count($targetColumns[1])) $parents[]=$sourceColumns[1][0];
			}
			$tables[$table] = ['columns' => $columns[1], 'parents' => $parents];
		}
		return $this->trustedImportTables = $tables;
	}

	/** Keep foreign keys enabled: parents and referenced tables precede their children. */
	private function orderInserts(array $inserts): array
	{
		$groups = [];
		foreach ($inserts as $insert) $groups[$insert['table']][] = $insert;
		$result = [];
		foreach ($this->schemaTables() as $table => $schema) {
			$group = $groups[$table] ?? [];
			if ($schema['parents'] === []) { array_push($result, ...$group); continue; }
			$rows = []; $ids = [];
			foreach ($group as $insert) foreach ($insert['rows'] as $row) {
				$values = array_combine($insert['columns'], $row);
				$index = count($rows);
				$rows[] = ['table' => $table, 'columns' => $insert['columns'], 'rows' => [$row], 'values' => $values];
				if (isset($values['id']) && !is_array($values['id'])) $ids[(string) $values['id']] ??= $index;
			}
			$degrees = array_fill(0, count($rows), 0); $children = [];
			foreach ($rows as $index => $row) foreach ($schema['parents'] as $parent) {
				$value = $row['values'][$parent] ?? null;
				if ($value === null || is_array($value) || !isset($ids[(string) $value])) continue;
				$degrees[$index]++; $children[$ids[(string) $value]][] = $index;
			}
			$queue = array_keys(array_filter($degrees, static fn (int $degree): bool => $degree === 0));
			for ($cursor = 0; $cursor < count($queue); $cursor++) {
				$index = $queue[$cursor]; $row = $rows[$index]; unset($row['values']); $result[] = $row;
				foreach ($children[$index] ?? [] as $child) if (--$degrees[$child] === 0) $queue[] = $child;
			}
			if (count($queue) !== count($rows)) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
		}
		return $result;
	}

	private function boundInsert(array $insert, bool $allowDuplicateSkip = true): \Joomla\Database\DatabaseQuery
	{
		if (!isset($this->importColumns[$insert['table']])) {
			if (!$this->tableExists($insert['table'])) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
			$this->importColumns[$insert['table']] = array_keys($this->database->getTableColumns($insert['table'], false));
		}
		$columns = $this->importColumns[$insert['table']];
		if (array_diff($insert['columns'], $columns) !== []) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
		$query = $this->database->getQuery(true);
		$rows = [];
		$values = [];
		foreach ($insert['rows'] as $row) {
			$holders = [];
			$namedRow = array_combine($insert['columns'], $row);
			foreach ($row as $columnIndex => $value) {
				$key = ':jl' . count($values);
				$value = $this->catalogueReference($insert['table'], $insert['columns'][$columnIndex], $value, $namedRow);
				$values[$key] = is_array($value) ? (string) $this->activeProfileVersionId($value['profile']) : $value;
				$holders[] = $key;
			}
			$rows[] = '(' . implode(',', $holders) . ')';
		}
		$sql = 'INSERT INTO ' . $this->database->quoteName($insert['table']) . ' (' . implode(',', $this->database->quoteName($insert['columns'])) . ') VALUES ' . implode(',', $rows);
		if ($allowDuplicateSkip) $sql .= $this->database->getName() === 'pgsql' ? ' ON CONFLICT DO NOTHING' : ' ON DUPLICATE KEY UPDATE ' . $this->database->quoteName($insert['columns'][0]) . '=' . $this->database->quoteName($insert['columns'][0]);
		$query->setQuery($sql);
		foreach ($values as $key => &$value) $query->bind($key, $value, $value === null ? ParameterType::NULL : ParameterType::STRING);
		return $query;
	}

	/** Validate the shared scope before any DDL/write or duplicate-row skip. */
	private function validateImportFormat(array $inserts, bool $canonical): void
	{
		$flags = ['declared' => false, 'needs_declaration' => false];
		foreach ($inserts as $insert) $this->collectImportFormat($insert, $canonical, $flags);
		$this->assertImportFormat($flags);
	}

	/** @param array{declared: bool, needs_declaration: bool} $flags */
	private function collectImportFormat(array $insert, bool $canonical, array &$flags): void
	{
		if ($insert['table'] === '#__joomleague_migration_batch') {
			$column = array_search('required_import_format', $insert['columns'], true);
			if ($column === false) return;
			foreach ($insert['rows'] as $row) {
				if ($row[$column] === null) continue;
				if (!in_array($row[$column], self::IMPORT_FORMATS, true)) {
					throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FORMAT');
				}
				$flags['declared'] = true;
			}
		} elseif ($canonical && $insert['table'] === '#__joomleague_match_result') {
			$column = array_search('standings_contributions_version', $insert['columns'], true);
			if ($column === false) return;
			foreach ($insert['rows'] as $row) {
				if ($row[$column] !== null && !is_string($row[$column]) && !is_int($row[$column])) {
					throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FORMAT');
				}
				$version = $row[$column] === null ? '1' : (string) $row[$column];
				if (!in_array($version, ['1', '2', '3'], true)) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FORMAT');
				if ($version === '3') $flags['needs_declaration'] = true;
			}
		}
	}

	/** @param array{declared: bool, needs_declaration: bool} $flags */
	private function assertImportFormat(array $flags): void
	{
		if ($flags['needs_declaration'] && !$flags['declared']) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FORMAT');
	}

	private function assertPrivateContacts(array $inserts, bool $allowPrivateContacts): void
	{
		foreach ($inserts as $insert) {
			if (!in_array($insert['table'], PrivateContactEmail::TABLES, true)) continue;
			$column = array_search('contact_email', $insert['columns'], true);
			if ($column === false) continue;
			foreach ($insert['rows'] as $values) {
				if ($values[$column] === null) continue;
				if (!$allowPrivateContacts) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_PRIVATE_CONTACT_PERMISSION');
				if (PrivateContactEmail::validated($values[$column]) === null) {
					throw new RuntimeException('COM_JOOMLEAGUE_ERROR_PRIVATE_CONTACT_EMAIL_INVALID');
				}
			}
		}
	}

	private function validateNativePresentationInserts(array $inserts): void
	{
		$registry = null;
		foreach ($inserts as $insert) {
			if ($insert['table'] === LegacyTemplateArchive::TABLE) {
				foreach ($insert['rows'] as $values) LegacyTemplateArchive::validateRow(array_combine($insert['columns'], $values));
				continue;
			}
			if (!in_array($insert['table'], ['#__joomleague_project_template_config', '#__joomleague_profile_template_config'], true)) continue;
			foreach ($insert['rows'] as $values) {
				$row = array_combine($insert['columns'], $values);
				$code = $row['template_code'] ?? null;
				if (!is_string($code) || !in_array(strtolower($code), ['overall', 'resultmatrix'], true)) continue;
				$json = $row['params_json'] ?? null;
				$checksum = $row['params_checksum'] ?? null;
				if ($code !== strtolower($code) || ($row['schema_version'] ?? null) !== TemplateDefinitionRegistry::SCHEMA_VERSION
					|| !is_string($json) || strlen($json) > 65535 || !str_starts_with(ltrim($json), '{')
					|| !is_string($checksum)) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
				$params = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
				if (!is_array($params) || (array_is_list($params) && $params !== [])) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
				$registry ??= new TemplateDefinitionRegistry($this->componentRoot . '/resources/template-definitions/templates.json');
				$registry->validateValues($code, $params);
				if (!hash_equals(\Joomleague\Component\Joomleague\Domain\Service\CanonicalJson::checksum($params), $checksum)) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
			}
		}
	}

	private function catalogueReference(string $table, string $column, mixed $value, array $row): mixed
	{
		if (!is_string($value) || !str_starts_with($value, '{{catalogue:')) return $value;
		$allowed = [
			'#__joomleague_position_event_type' => ['position_id' => 'sport_position', 'event_type_id' => 'event_type'],
			'#__joomleague_position_statistic' => ['position_id' => 'sport_position', 'statistic_id' => 'statistic'],
			'#__joomleague_match_event' => ['source_event_type_id' => 'event_type'],
		];
		if (!isset($allowed[$table][$column])) return $value;
		if (preg_match('/\A\{\{catalogue:(sport_position|event_type|statistic):([1-9][0-9]{0,18}):([a-z][a-z0-9_]{0,99})\}\}\z/D', $value, $match) !== 1
			|| $allowed[$table][$column] !== $match[1]) {
			throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
		}
		$ownerId = (string) ($row['sport_type_id'] ?? '');
		if ($table === '#__joomleague_match_event') {
			$projectId = $row['project_id'] ?? null;
			if ((!is_int($projectId) && !is_string($projectId)) || preg_match('/^[1-9][0-9]{0,18}$/D', (string) $projectId) !== 1) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
			$projectQuery = $this->database->getQuery(true)->select('sport_type_id')
				->from($this->database->quoteName('#__joomleague_project'))->where('id = :project')->bind(':project', $projectId);
			$ownerId = (string) $this->database->setQuery($projectQuery)->loadResult();
			if (($row['event_code'] ?? null) !== $match[3]) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
		}
		if ($ownerId !== $match[2]) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
		$key = $match[1] . ':' . $match[2] . ':' . $match[3];
		if (isset($this->importCatalogueReferences[$key])) return $this->importCatalogueReferences[$key];
		$owner = $match[2]; $code = $match[3];
		$query = $this->database->getQuery(true)->select($this->database->quoteName('id'))
			->from($this->database->quoteName('#__joomleague_' . $match[1]))
			->where($this->database->quoteName('sport_type_id') . ' = :owner')
			->where($this->database->quoteName('code') . ' = :code')
			->bind(':owner', $owner)->bind(':code', $code);
		$ids = $this->database->setQuery($query)->loadColumn();
		if (count($ids) !== 1 || (int) $ids[0] < 1) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
		return $this->importCatalogueReferences[$key] = (string) $ids[0];
	}

	private function prepareStatement(string $statement): string
	{
		$statement = preg_replace_callback(
			'/\{\{profile_version:([a-z][a-z0-9_]*)\}\}/',
			fn (array $match): string => (string) $this->activeProfileVersionId($match[1]),
			$statement
		);
		$statement = $this->database->replacePrefix($statement);

		if ($this->database->getName() === 'pgsql') {
			$statement = preg_replace('/`([A-Za-z0-9_]+)`/', '"$1"', $statement);
			if ($statement === null) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
		}

		return $statement;
	}

	private function activeProfileVersionId(string $code): int
	{
		if (isset($this->importProfileVersions[$code])) return $this->importProfileVersions[$code];
		$query = $this->database->getQuery(true)
			->select($this->database->quoteName('version.id'))
			->from($this->database->quoteName('#__joomleague_sport_profile_version', 'version'))
			->innerJoin($this->database->quoteName('#__joomleague_sport_profile', 'profile') . ' ON profile.id = version.profile_id')
			->where($this->database->quoteName('profile.code') . ' = :code')
			->where($this->database->quoteName('version.state') . ' = ' . $this->database->quote('active'))
			->bind(':code', $code)
			->order($this->database->quoteName('version.id') . ' DESC');
		$id = (int) $this->database->setQuery($query, 0, 1)->loadResult();
		if ($id < 1) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_PROFILE');
		return $this->importProfileVersions[$code] = $id;
	}
}
