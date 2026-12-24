<?php

/**
 * @package     Klucon.JoomLeague
 * @author      Ondřej Klučka <info@klucon.cz>
 * @copyright   (C) 2026 Ondřej Klučka
 * @license     GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Administrator\Service;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * Imports a migration package (the ZIP or its migration.sql) in steps, so packages of large sites fit into the
 * upload, memory and time limits of ordinary hosting.
 *
 * The package is uploaded in chunks, checked completely (same rules as the SQL import) and only then written in
 * batches, one transaction per request. A package is imported this way only into an installation without
 * JoomLeague data: if a step fails after data were written, all JoomLeague data are reset to the empty state.
 */
final class MigrationPackageImport
{
	public const MAX_PACKAGE = 4294967296;
	private const ID = '/^[a-f0-9]{32}$/D';
	private const HEADER = '/\A(?:\xEF\xBB\xBF)?\s*-- Canonical JoomLeague 6\.2 migration package(?:\r?\n|$)/';
	private const STALE = 7200;

	private SqlDataExchangeService $exchange;

	public function __construct(
		private readonly DatabaseInterface $database,
		string $componentRoot,
		private readonly string $workRoot,
	) {
		$this->exchange = new SqlDataExchangeService($database, $componentRoot);
	}

	/** Starts an import for a package of $size bytes named $name. Returns the import ID. */
	public function start(string $name, int $size, bool $allowPrivateContacts): string
	{
		$extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
		if (!in_array($extension, ['zip', 'sql'], true) || $size < 1) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
		if ($size > self::MAX_PACKAGE) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_ERROR_TOO_LARGE');
		$this->removeStale();
		if ($this->active() !== null) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_ERROR_BUSY');
		if (!(new RuntimeDataResetter($this->database))->isEmpty()) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_ERROR_NOT_EMPTY');
		$id = bin2hex(random_bytes(16));
		$dir = $this->dir($id);
		if (!is_dir($dir . '/spool') && !mkdir($dir . '/spool', 0700, true)) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
		// Joomla's temporary folder may lie inside the web root: the work files must never be served.
		file_put_contents($this->workRoot . '/index.html', '<!DOCTYPE html><title></title>');
		file_put_contents($dir . '/index.html', '<!DOCTYPE html><title></title>');
		file_put_contents($this->workRoot . '/.htaccess', "Require all denied\n");
		file_put_contents($this->workRoot . '/web.config', '<?xml version="1.0"?><configuration><system.webServer><security><requestFiltering><fileExtensions allowUnlisted="false" /></requestFiltering></security></system.webServer></configuration>' . "\n");
		$this->save($id, [
			'id' => $id, 'phase' => 'upload', 'type' => $extension, 'size' => $size, 'received' => 0, 'chunks' => 0,
			'private_contacts' => $allowPrivateContacts, 'offset' => 0, 'package_size' => 0, 'statements' => 0,
			'tables' => [], 'cursor' => ['table' => 0, 'offset' => 0], 'rows' => 0, 'written' => 0,
			'executed' => 0, 'skipped' => 0, 'touched' => false, 'scan' => [], 'error' => null, 'updated' => time(),
		]);
		return $id;
	}

	/** Appends chunk $index (zero-based) to the upload. */
	public function upload(string $id, int $index, string $chunkFile): array
	{
		return $this->exclusive($id, fn (): array => $this->doUpload($id, $index, $chunkFile));
	}

	private function doUpload(string $id, int $index, string $chunkFile): array
	{
		$state = $this->load($id);
		if ($state['phase'] !== 'upload' || $index !== $state['chunks']) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
		$length = filesize($chunkFile);
		if ($length === false || $length < 1 || $state['received'] + $length > $state['size']) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
		$in = fopen($chunkFile, 'rb');
		$out = fopen($this->dir($id) . '/upload.bin', 'ab');
		if ($in === false || $out === false) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
		try {
			if (stream_copy_to_stream($in, $out) !== $length) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
		} finally {
			fclose($in);
			fclose($out);
		}
		$state['received'] += $length;
		$state['chunks']++;
		if ($state['received'] === $state['size']) $state['phase'] = 'extract';
		$this->save($id, $state);
		return $this->progress($state);
	}

	/** Runs the next step for at most $seconds. Never throws: errors end the import and are reported in the result. */
	public function step(string $id, float $seconds): array
	{
		return $this->exclusive($id, fn (): array => $this->doStep($id, $seconds));
	}

	private function doStep(string $id, float $seconds): array
	{
		$state = $this->load($id);
		$deadline = microtime(true) + $seconds;
		try {
			switch ($state['phase']) {
				case 'upload': throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_ERROR_INTERRUPTED');
				case 'extract': $this->extract($state); break;
				case 'scan': $this->scan($state, $deadline); break;
				case 'order': $this->order($state); break;
				case 'insert': $this->insert($state, $deadline); break;
				case 'finish': $this->finish($state); break;
				default: break;
			}
		} catch (Throwable $error) {
			$this->exchange->batchAbort();
			$state = $this->fail($state, $error);
		}
		$state['updated'] = time();
		$this->save($id, $state);
		if (in_array($state['phase'], ['done', 'failed'], true)) $this->clean($id, true);
		return $this->progress($state);
	}

	/** Stops an import on request of the user. Written data are reset to the empty state. */
	public function cancel(string $id): array
	{
		return $this->exclusive($id, fn (): array => $this->doCancel($id));
	}

	private function doCancel(string $id): array
	{
		$state = $this->load($id);
		if (!in_array($state['phase'], ['done', 'failed'], true)) {
			$state = $this->fail($state, new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_CANCELLED'));
			$this->save($id, $state);
		}
		$this->clean($id, true);
		return $this->progress($state);
	}

	private function extract(array &$state): void
	{
		$dir = $this->dir($state['id']);
		$upload = $dir . '/upload.bin';
		$package = $dir . '/package.sql';
		if ($state['type'] === 'zip') {
			if (!class_exists(\ZipArchive::class)) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_ERROR_ZIP');
			$zip = new \ZipArchive();
			if ($zip->open($upload, \ZipArchive::RDONLY) !== true) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_ERROR_ZIP');
			try {
				$manifest = $zip->getFromName('manifest.json');
				$manifest = is_string($manifest) && strlen($manifest) < 16777216 ? json_decode($manifest, true) : null;
				if (!is_array($manifest) || ($manifest['format'] ?? null) !== 'joomleague-canonical-migration'
					|| ($manifest['reconciliation']['all_source_rows_accounted'] ?? null) !== true) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_ERROR_NOT_PACKAGE');
				$source = $zip->getStream('migration.sql');
				if ($source === false) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_ERROR_NOT_PACKAGE');
				$target = fopen($package, 'wb');
				if ($target === false) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
				try {
					if (stream_copy_to_stream($source, $target) === false) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_ERROR_ZIP');
				} finally {
					fclose($source);
					fclose($target);
				}
			} finally {
				$zip->close();
			}
			unlink($upload);
		} elseif (!rename($upload, $package)) {
			throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
		}
		$head = (string) file_get_contents($package, false, null, 0, 256);
		if (preg_match(self::HEADER, $head) !== 1) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_ERROR_NOT_PACKAGE');
		$state['package_size'] = (int) filesize($package);
		$state['phase'] = 'scan';
	}

	private function scan(array &$state, float $deadline): void
	{
		$dir = $this->dir($state['id']);
		$handles = [];
		try {
			$result = SqlStatementReader::read($dir . '/package.sql', $state['offset'], $dir . '/carry.sql', function (string $statement) use (&$state, &$handles, $dir): void {
				$insert = $this->exchange->batchInspect($statement, $state['scan'], (bool) $state['private_contacts']);
				$state['statements']++;
				if ($insert === null) return;
				$file = $this->spool($insert['table']);
				$handles[$file] ??= fopen($dir . '/spool/' . $file, 'ab');
				if ($handles[$file] === false) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
				fwrite($handles[$file], json_encode(['t' => $insert['table'], 'c' => $insert['columns'], 'r' => $insert['rows']], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION) . "\n");
				$state['rows'] += count($insert['rows']);
			}, $deadline);
		} finally {
			foreach ($handles as $handle) if ($handle !== false) fclose($handle);
		}
		$state['offset'] = $result['offset'];
		if (!$result['done']) return;
		if ($state['statements'] === 0) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
		$this->exchange->batchCompleteScan($state['scan']);
		unlink($dir . '/package.sql');
		$state['phase'] = 'order';
	}

	private function order(array &$state): void
	{
		$dir = $this->dir($state['id']) . '/spool/';
		$tables = [];
		$deferred = [];
		foreach ($this->exchange->batchTables() as $table => $selfReferencing) {
			$file = $this->spool($table);
			if (!is_file($dir . $file)) continue;
			if ($selfReferencing) {
				$inserts = [];
				foreach ($this->lines($dir . $file) as $line) $inserts[] = $this->decode($line);
				$ordered = $this->exchange->batchOrder($inserts);
				$out = fopen($dir . $file . '.ordered', 'wb');
				if ($out === false) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
				foreach ($ordered as $insert) fwrite($out, json_encode(['t' => $insert['table'], 'c' => $insert['columns'], 'r' => $insert['rows']], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION) . "\n");
				fclose($out);
				if (!rename($dir . $file . '.ordered', $dir . $file)) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
			}
			if ($this->exchange->batchIsDeferred($table)) $deferred[] = $file; else $tables[] = $file;
		}
		$known = array_merge($tables, $deferred);
		foreach (scandir($dir) ?: [] as $file) {
			if ($file !== '.' && $file !== '..' && !in_array($file, $known, true)) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
		}
		$state['tables'] = $tables;
		$state['deferred'] = $deferred;
		if (($state['scan']['ddl'] ?? []) !== []) {
			$this->exchange->batchBegin();
			$state['executed'] += $this->exchange->batchDdl($state['scan']['ddl']);
			$this->exchange->batchCommit();
		}
		$state['phase'] = 'insert';
	}

	private function insert(array &$state, float $deadline): void
	{
		$dir = $this->dir($state['id']) . '/spool/';
		// Checked again right before the first write: nothing may have been added since the upload started.
		if (!$state['touched'] && !(new RuntimeDataResetter($this->database))->isEmpty()) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_ERROR_NOT_EMPTY');
		$this->exchange->batchBegin();
		$state['touched'] = true;
		$cursor = $state['cursor'];
		while ($cursor['table'] < count($state['tables'])) {
			$file = $dir . $state['tables'][$cursor['table']];
			$handle = fopen($file, 'rb');
			if ($handle === false || fseek($handle, $cursor['offset']) !== 0) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
			try {
				while (($line = fgets($handle)) !== false) {
					$insert = $this->decode($line);
					$counts = $this->exchange->batchInsert($insert);
					$state['executed'] += $counts['executed'];
					$state['skipped'] += $counts['skipped'];
					$state['written'] += count($insert['rows']);
					$cursor['offset'] = (int) ftell($handle);
					if (microtime(true) >= $deadline) break 2;
				}
			} finally {
				fclose($handle);
			}
			$cursor = ['table' => $cursor['table'] + 1, 'offset' => 0];
		}
		$this->exchange->batchCommit();
		$state['cursor'] = $cursor;
		if ($cursor['table'] >= count($state['tables'])) $state['phase'] = 'finish';
	}

	private function finish(array &$state): void
	{
		$dir = $this->dir($state['id']) . '/spool/';
		$this->exchange->batchBegin();
		$state['executed'] += $this->exchange->batchFinishData($state['scan']);
		foreach ($state['deferred'] ?? [] as $file) {
			foreach ($this->lines($dir . $file) as $line) {
				$insert = $this->decode($line);
				$counts = $this->exchange->batchInsert($insert);
				$state['executed'] += $counts['executed'];
				$state['skipped'] += $counts['skipped'];
				$state['written'] += count($insert['rows']);
			}
		}
		$this->exchange->batchFinishProjects($state['scan']);
		$this->exchange->batchCommit();
		$state['phase'] = 'done';
	}

	private function fail(array $state, Throwable $error): array
	{
		$message = $error->getMessage();
		$state['error'] = str_starts_with($message, 'COM_JOOMLEAGUE_') ? $message : 'COM_JOOMLEAGUE_DATAIMPORT_ERROR_FAILED';
		if ($error instanceof ImportCatalogueConflict) $state['error'] = 'COM_JOOMLEAGUE_DATAIMPORT_ERROR_FAILED';
		if ($state['error'] === 'COM_JOOMLEAGUE_DATAIMPORT_ERROR_FAILED') {
			\Joomla\CMS\Log\Log::add('Migration package import failed (' . get_class($error) . ', code ' . $error->getCode() . ').', \Joomla\CMS\Log\Log::ERROR, 'com_joomleague.import');
		}
		if ($state['touched']) {
			try {
				(new RuntimeDataResetter($this->database))->reset();
				$state['reset'] = true;
			} catch (Throwable) {
				$state['reset'] = false;
			}
		}
		$state['phase'] = 'failed';
		return $state;
	}

	public function progress(array $state): array
	{
		$percent = match ($state['phase']) {
			'upload' => $state['size'] > 0 ? 30 * $state['received'] / $state['size'] : 0,
			'extract' => 30,
			'scan' => 30 + ($state['package_size'] > 0 ? 20 * $state['offset'] / $state['package_size'] : 0),
			'order' => 50,
			'insert' => 50 + ($state['rows'] > 0 ? 48 * $state['written'] / $state['rows'] : 0),
			'finish' => 98,
			'done', 'failed' => 100,
			default => 0,
		};
		return ['id' => $state['id'], 'phase' => $state['phase'], 'percent' => (int) floor($percent), 'executed' => $state['executed'],
			'skipped' => $state['skipped'], 'written' => $state['written'] ?? 0, 'rows' => $state['rows'] ?? 0,
			'error' => $state['error'], 'reset' => $state['reset'] ?? null];
	}

	/** One request at a time per import; a parallel request waits until the previous step has finished. */
	private function exclusive(string $id, callable $work): array
	{
		$lock = fopen($this->dir($id) . '/lock', 'c');
		if ($lock === false) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_ERROR_EXPIRED');
		try {
			if (!flock($lock, LOCK_EX)) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_ERROR_BUSY');
			return $work();
		} finally {
			flock($lock, LOCK_UN);
			fclose($lock);
		}
	}

	private function decode(string $line): array
	{
		$data = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
		return ['table' => $data['t'], 'columns' => $data['c'], 'rows' => $data['r']];
	}

	/** @return \Generator<string> */
	private function lines(string $file): \Generator
	{
		$handle = fopen($file, 'rb');
		if ($handle === false) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
		try {
			while (($line = fgets($handle)) !== false) yield $line;
		} finally {
			fclose($handle);
		}
	}

	private function spool(string $table): string
	{
		if (preg_match('/^#__joomleague_[a-z0-9_]+$/D', $table) !== 1) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
		return substr($table, 3) . '.jsonl';
	}

	private function dir(string $id): string
	{
		if (preg_match(self::ID, $id) !== 1) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
		return $this->workRoot . '/' . $id;
	}

	private function load(string $id): array
	{
		$file = $this->dir($id) . '/state.json';
		$state = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
		if (!is_array($state) || ($state['id'] ?? null) !== $id) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_ERROR_EXPIRED');
		return $state;
	}

	private function save(string $id, array $state): void
	{
		$file = $this->dir($id) . '/state.json';
		if (file_put_contents($file . '.tmp', json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) === false || !rename($file . '.tmp', $file)) {
			throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
		}
	}

	/** ID of an import that is still running, if any. */
	private function active(): ?string
	{
		foreach (glob($this->workRoot . '/*/state.json') ?: [] as $file) {
			$state = json_decode((string) file_get_contents($file), true);
			if (is_array($state) && !in_array($state['phase'] ?? '', ['done', 'failed'], true)) return (string) $state['id'];
		}
		return null;
	}

	/** Removes imports without progress for two hours; written data of an abandoned import are reset. */
	private function removeStale(): void
	{
		foreach (glob($this->workRoot . '/*/state.json') ?: [] as $file) {
			$state = json_decode((string) file_get_contents($file), true);
			$id = is_array($state) ? (string) ($state['id'] ?? '') : '';
			if (preg_match(self::ID, $id) !== 1) continue;
			if (in_array($state['phase'] ?? '', ['done', 'failed'], true) || (int) ($state['updated'] ?? 0) < time() - self::STALE) {
				if (!in_array($state['phase'] ?? '', ['done', 'failed'], true)) $this->save($id, $this->fail($state, new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_ERROR_EXPIRED')));
				$this->clean($id, false);
			}
		}
	}

	/** Deletes the work files; the state file stays when the result has still to be shown. */
	private function clean(string $id, bool $keepState): void
	{
		$dir = $this->dir($id);
		foreach (['upload.bin', 'package.sql', 'carry.sql'] as $file) if (is_file($dir . '/' . $file)) unlink($dir . '/' . $file);
		foreach (glob($dir . '/spool/*') ?: [] as $file) unlink($file);
		if (is_dir($dir . '/spool')) rmdir($dir . '/spool');
		if ($keepState) return;
		foreach (['state.json', 'state.json.tmp', 'lock', 'index.html'] as $file) if (is_file($dir . '/' . $file)) unlink($dir . '/' . $file);
		if (is_dir($dir)) rmdir($dir);
	}
}
