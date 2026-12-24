<?php
declare(strict_types=1);
namespace Joomleague\Component\Joomleague\Administrator\Service;
defined('_JEXEC') or die;

/** Local catalogue entries extend, but never replace, immutable profile events. */
final class LocalMatchEventDefinitions
{
	/** @param array<string,array<string,mixed>> $definitions @param list<array<string,mixed>> $rows */
	public static function merge(array $definitions, array $rows, int $sportTypeId): array
	{
		if ($sportTypeId <= 0) throw new \InvalidArgumentException('Invalid event catalogue owner.');
		foreach ($rows as $row) {
			if ((string) ($row['sport_type_id'] ?? '') !== (string) $sportTypeId || ($row['source'] ?? null) !== 'local') {
				throw new \UnexpectedValueException('Event catalogue owner/source mismatch.');
			}
			if (self::flag($row['published'] ?? null) !== true) continue;
			$code = $row['code'] ?? null;
			$nameKey = $row['name_key'] ?? null;
			$name = ($nameKey === null || $nameKey === '') ? ($row['name'] ?? null) : $nameKey;
			if (!is_string($code) || preg_match('/^[a-z][a-z0-9_]{0,99}$/D', $code) !== 1 || !is_string($name) || trim($name) === '' || mb_strlen($name) > 255) {
				throw new \UnexpectedValueException('Invalid local event identity.');
			}
			if (isset($definitions[$code])) throw new \UnexpectedValueException('Local event conflicts with a reserved/profile event.');
			$direction = $row['direction'] ?? null;
			if (!in_array($direction, [-1, 0, 1, '-1', '0', '1'], true)) throw new \UnexpectedValueException('Invalid local event direction.');
			$personType = $row['person_type'] ?? null;
			if ($personType !== null && (!is_string($personType) || preg_match('/^[a-z][a-z0-9_]{0,99}$/D', $personType) !== 1)) throw new \UnexpectedValueException('Invalid local event person type.');
			$affectsScore = self::flag($row['affects_score'] ?? null);
			$delta = $row['score_delta'] ?? null;
			$target = $row['score_target'] ?? null;
			if ($delta !== null && ((!is_string($delta) && !is_int($delta)) || preg_match('/^-?[0-9]{1,8}(?:\.[0-9]{1,4})?$/D', (string) $delta) !== 1)) throw new \UnexpectedValueException('Invalid local event score value.');
			if ($target !== null && (!is_string($target) || preg_match('/^[a-z][a-z0-9_]{0,29}$/D', $target) !== 1)) throw new \UnexpectedValueException('Invalid local event score target.');
			$definitions[$code] = [
				'code' => $code, 'name_key' => $name, 'person_type' => $personType,
				'timeline' => self::flag($row['timeline'] ?? null), 'direction' => (int) $direction,
				'affects_score' => $affectsScore, 'score_delta' => $delta, 'score_target' => $target,
				'requires_second_person' => self::flag($row['requires_second_person'] ?? null),
				'leads_to_suspension' => self::flag($row['leads_to_suspension'] ?? null),
				'system_event' => self::flag($row['system_event'] ?? null),
			];
		}
		return $definitions;
	}

	private static function flag(mixed $value): bool
	{
		if (!in_array($value, [0, 1, '0', '1', false, true], true)) throw new \UnexpectedValueException('Invalid local event flag.');
		return $value === 1 || $value === '1' || $value === true;
	}
}
