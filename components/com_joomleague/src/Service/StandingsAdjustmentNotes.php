<?php
/**
 * @package     Klucon.JoomLeague
 * @author      Ondřej Klučka <info@klucon.cz>
 * @copyright   (C) 2026 Ondřej Klučka
 * @license     GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Service;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/** Published standing adjustments of the displayed entries, with their reasons, for public notes. */
final class StandingsAdjustmentNotes
{
	public function __construct(private readonly DatabaseInterface $database)
	{
	}

	/**
	 * Same selection as the standings calculation: project, stage, scope or "all", published and effective today.
	 *
	 * @param  list<int>  $entryIds
	 * @return array<int, list<array{metric:string,value:string,reason:string}>>
	 */
	public function forEntries(int $projectId, ?int $stageId, string $scope, array $entryIds): array
	{
		$entryIds = array_values(array_unique(array_filter(array_map('intval', $entryIds))));
		if ($entryIds === []) {
			return [];
		}
		$stageKey = $stageId ?? 0;
		$today = gmdate('Y-m-d');
		$query = $this->database->getQuery(true)
			->select(['project_entry_id', 'metric_code', 'adjustment_value', 'reason'])
			->from($this->database->quoteName('#__joomleague_standing_adjustment'))
			->where('project_id = :project')
			->where('stage_key = :stage')
			->where('(scope_code = :scope OR scope_code = ' . $this->database->quote('all') . ')')
			->where('published = 1')
			->where('(effective_date IS NULL OR effective_date <= :today)')
			->whereIn('project_entry_id', $entryIds)
			->bind(':project', $projectId, ParameterType::INTEGER)
			->bind(':stage', $stageKey, ParameterType::INTEGER)
			->bind(':scope', $scope)
			->bind(':today', $today)
			->order(['ordering ASC', 'id ASC']);
		$notes = [];
		foreach ($this->database->setQuery($query)->loadObjectList() as $row) {
			$notes[(int) $row->project_entry_id][] = [
				'metric' => (string) $row->metric_code,
				'value' => self::signed((string) $row->adjustment_value),
				'reason' => (string) $row->reason,
			];
		}
		return $notes;
	}

	/** Decimal without trailing zeros and with an explicit sign, for example "+3" or "-1.5". */
	public static function signed(string $value): string
	{
		$negative = str_starts_with($value, '-');
		$value = ltrim($value, '+-');
		if (str_contains($value, '.')) {
			$value = rtrim(rtrim($value, '0'), '.');
		}
		$value = ltrim($value, '0');
		if ($value === '' || str_starts_with($value, '.')) {
			$value = '0' . $value;
		}
		return ($negative && $value !== '0' ? '-' : '+') . $value;
	}
}
