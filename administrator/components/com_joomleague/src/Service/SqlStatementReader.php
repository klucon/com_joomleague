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

use RuntimeException;

/**
 * Reads SQL statements from a file in slices, so a large migration package never has to fit into memory.
 * Statements end with a semicolon outside quotes; quotes may contain backslash escapes and doubled quotes.
 * Comment lines starting with "--" or "#" outside quotes are skipped.
 */
final class SqlStatementReader
{
	private const SLICE = 1048576;
	private const MAX_STATEMENT = 67108864;

	/**
	 * @param callable(string): void $statement called for every complete, trimmed statement
	 * @return array{offset: int, done: bool}
	 */
	public static function read(string $file, int $offset, string $carryFile, callable $statement, float $deadline): array
	{
		$size = filesize($file);
		if ($size === false) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
		$handle = fopen($file, 'rb');
		if ($handle === false || fseek($handle, $offset) !== 0) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
		$buffer = is_file($carryFile) ? (string) file_get_contents($carryFile) : '';
		try {
			while ($offset < $size) {
				$chunk = fread($handle, self::SLICE);
				if ($chunk === false || $chunk === '') throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
				$offset += strlen($chunk);
				$buffer .= $chunk;
				$buffer = self::emit($buffer, $statement);
				if (strlen($buffer) > self::MAX_STATEMENT) throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
				if (microtime(true) >= $deadline) break;
			}
		} finally {
			fclose($handle);
		}
		$done = $offset >= $size;
		if ($done) {
			if (trim(self::stripComments($buffer)) !== '') throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
			$buffer = '';
		}
		if ($buffer === '') {
			if (is_file($carryFile)) unlink($carryFile);
		} elseif (file_put_contents($carryFile, $buffer) === false) {
			throw new RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
		}
		return ['offset' => $offset, 'done' => $done];
	}

	/** Emits every complete statement in $buffer and returns the unfinished rest. */
	private static function emit(string $buffer, callable $statement): string
	{
		$length = strlen($buffer);
		$start = 0;
		$position = 0;
		while ($position < $length) {
			$position += strcspn($buffer, "'\"`;-#", $position);
			if ($position >= $length) break;
			$character = $buffer[$position];
			if ($character === ';') {
				$text = trim(self::stripComments(substr($buffer, $start, $position - $start + 1)));
				if ($text !== '' && $text !== ';') $statement($text);
				$start = ++$position;
				continue;
			}
			if ($character === '-' || $character === '#') {
				$lineStart = $position === 0 || $buffer[$position - 1] === "\n" || trim(substr($buffer, $start, $position - $start)) === '';
				$isComment = $character === '#' || ($position + 1 < $length && $buffer[$position + 1] === '-');
				if ($character === '-' && $position + 1 >= $length) break;
				if ($isComment && $lineStart) {
					$end = strpos($buffer, "\n", $position);
					if ($end === false) break;
					$position = $end + 1;
					continue;
				}
				$position++;
				continue;
			}
			// Quoted text: find the closing quote, honouring backslash escapes.
			$cursor = $position + 1;
			$closed = false;
			while ($cursor < $length) {
				$cursor += strcspn($buffer, $character . '\\', $cursor);
				if ($cursor >= $length) break;
				if ($buffer[$cursor] === '\\') { $cursor += 2; continue; }
				$closed = true;
				break;
			}
			if (!$closed) break;
			$position = $cursor + 1;
		}
		return substr($buffer, $start);
	}

	/** Removes whole comment lines between statements; quoted text is never inside such a line. */
	private static function stripComments(string $text): string
	{
		$lines = explode("\n", $text);
		while ($lines !== [] && (str_starts_with(ltrim($lines[0]), '--') || str_starts_with(ltrim($lines[0]), '#') || trim($lines[0]) === '')) array_shift($lines);
		return implode("\n", $lines);
	}
}
