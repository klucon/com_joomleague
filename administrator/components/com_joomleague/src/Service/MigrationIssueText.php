<?php
/**
 * @package     Klucon.JoomLeague
 * @subpackage  com_joomleague
 * @author      Ondřej Klučka <info@klucon.cz>
 * @copyright   (C) 2026 Ondřej Klučka
 * @license     GNU General Public License version 2 or later
 */
declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Administrator\Service;

defined('_JEXEC') or die;

/**
 * Language-dependent texts of Migration archive tasks and records.
 *
 * The migration package stores codes and structured details; every sentence is built from
 * language strings here, so the archive follows the administrator language.
 */
final class MigrationIssueText
{
	/**
	 * @param \Closure(string): bool $has            Whether a language key exists.
	 * @param \Closure(string, mixed...): string $text Translates a key, formatting optional arguments.
	 */
	public function __construct(private readonly \Closure $has, private readonly \Closure $text)
	{
	}

	public static function key(string $prefix, string $code): string
	{
		return $prefix . strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '_', $code));
	}

	public function reason(?string $code): string
	{
		$code = (string) $code;
		$key = self::key('COM_JOOMLEAGUE_MIGRATION_REASON_', $code);

		return ($this->has)($key) ? ($this->text)($key) : ($this->text)('COM_JOOMLEAGUE_MIGRATION_REASON_CODE', $code);
	}

	public function table(?string $table): string
	{
		$table = (string) preg_replace('/^joomleague_/', '', (string) $table);
		$key = self::key('COM_JOOMLEAGUE_MIGRATION_TABLE_', $table);

		return ($this->has)($key) ? ($this->text)($key) : $table;
	}

	public function title(?string $issueCode): string
	{
		$key = self::key('COM_JOOMLEAGUE_MIGRATIONARCHIVE_ISSUE_', (string) $issueCode);

		return ($this->has)($key) ? ($this->text)($key) : ucfirst(str_replace('_', ' ', (string) $issueCode));
	}

	/** What to do; packages store an English fallback in the message column. */
	public function todo(?string $issueCode, ?string $fallback): string
	{
		$key = self::key('COM_JOOMLEAGUE_MIGRATIONARCHIVE_TODO_', (string) $issueCode);

		return ($this->has)($key) ? ($this->text)($key) : (string) $fallback;
	}

	/** @param array<string, mixed> $context */
	public function details(?string $issueCode, array $context): string
	{
		$detail = $context['detail'] ?? null;
		$fallback = is_scalar($context['details'] ?? null) ? (string) $context['details'] : '';
		if (!is_array($detail)) {
			return $fallback;
		}
		$t = $this->text;
		$value = static fn (string $name): string => is_scalar($detail[$name] ?? null) ? (string) $detail[$name] : '';

		switch ((string) $issueCode) {
			case 'operator_skipped_duplicate_lineup':
				$rows = [];
				foreach (is_array($detail['rows'] ?? null) ? $detail['rows'] : [] as $row) {
					if (!is_array($row)) {
						continue;
					}
					$inFor = is_scalar($row['in_for'] ?? null) ? (string) $row['in_for'] : '';
					$text = !empty($row['started']) ? $t('COM_JOOMLEAGUE_MIGRATIONARCHIVE_DETAIL_LINEUP_STARTED')
						: ($inFor !== '' ? $t('COM_JOOMLEAGUE_MIGRATIONARCHIVE_DETAIL_LINEUP_SUBSTITUTE_FOR', $inFor)
							: $t('COM_JOOMLEAGUE_MIGRATIONARCHIVE_DETAIL_LINEUP_SUBSTITUTE'));
					if (empty($row['started']) && is_scalar($row['minute'] ?? null) && (string) $row['minute'] !== '') {
						$text .= ' ' . $t('COM_JOOMLEAGUE_MIGRATIONARCHIVE_DETAIL_LINEUP_MINUTE', (string) $row['minute']);
					}
					if (is_scalar($row['position'] ?? null) && (string) $row['position'] !== '') {
						$text .= ' (' . $row['position'] . ')';
					}
					$rows[] = $text;
				}

				return $rows === [] ? $fallback : $t('COM_JOOMLEAGUE_MIGRATIONARCHIVE_DETAIL_LINEUP', implode(' / ', $rows));
			case 'operator_skipped_orphan_match':
				return $t('COM_JOOMLEAGUE_MIGRATIONARCHIVE_DETAIL_ORPHAN');
			case 'operator_skipped_round_order':
				$items = [];
				foreach (is_array($detail['rounds'] ?? null) ? $detail['rounds'] : [] as $round) {
					if (!is_array($round)) {
						continue;
					}
					$date = is_scalar($round['date'] ?? null) && (string) $round['date'] !== '' ? (string) $round['date']
						: $t('COM_JOOMLEAGUE_MIGRATIONARCHIVE_DETAIL_NO_DATE');
					$items[] = $t('COM_JOOMLEAGUE_MIGRATIONARCHIVE_DETAIL_ROUND_ITEM', (string) ($round['name'] ?? ''), $date,
						(string) ($round['sequence'] ?? ''));
				}

				return $items === [] ? $fallback : $t('COM_JOOMLEAGUE_MIGRATIONARCHIVE_DETAIL_ROUND_ORDER', implode('; ', $items));
			case 'operator_skipped_result_review':
				return $t('COM_JOOMLEAGUE_MIGRATIONARCHIVE_DETAIL_RESULT', $this->reason($value('reason')));
			case 'operator_skipped_project_rule':
				return $t('COM_JOOMLEAGUE_MIGRATIONARCHIVE_DETAIL_RULE', $value('field'), $this->reason($value('reason')));
			case 'operator_skipped_conversion_group':
				return $t('COM_JOOMLEAGUE_MIGRATIONARCHIVE_DETAIL_GROUP', $value('count'), $this->table($value('table')),
					$this->reason($value('reason')));
		}

		return $fallback;
	}
}
