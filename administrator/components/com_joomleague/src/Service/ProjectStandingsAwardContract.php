<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Domain\Service;

defined('_JEXEC') or die;

use Joomleague\Component\Joomleague\Administrator\Service\ExactDecimal;

/** Compile declared project awards without modifying the pinned sport profile. */
final class ProjectStandingsAwardContract
{
	public static function supportsRegularAwards(array $profile): bool
	{
		$field = $profile['project_rule_schema']['fields']['/standings/points_regular'] ?? [];
		$contract = $profile['standings']['calculation'] ?? [];
		$awards = $contract['awards'] ?? [];
		$rules = $awards['rules'] ?? [];
		return ($field['type'] ?? null) === 'array' && ($field['min_items'] ?? null) === 3
			&& ($field['max_items'] ?? null) === 3 && ($field['items']['type'] ?? null) === 'number'
			&& ($contract['mode'] ?? null) === 'head_to_head'
			&& ($contract['outcome_source'] ?? 'root_numeric') === 'root_numeric'
			&& ($awards['mode'] ?? null) === 'outcome_rules' && ($awards['rule_strategy'] ?? null) === 'first_match'
			&& is_array($rules) && array_is_list($rules) && $rules !== []
			&& array_filter($rules, 'is_array') === $rules
			&& ($rules[array_key_last($rules)]['when'] ?? null) === ['type' => 'always']
			&& count(array_filter($rules, static fn (array $rule): bool => ($rule['when']['type'] ?? null) === 'always')) === 1;
	}

	public static function supportsMatchBonus(array $profile): bool
	{
		$contract = $profile['standings']['calculation'] ?? [];
		$operations = array_column($contract['metrics'] ?? [], 'operation', 'code');
		return self::supportsRegularAwards($profile)
			&& ($contract['awards']['bonus_rules'] ?? []) === []
			&& ($operations['points'] ?? null) === 'sum_awards'
			&& !isset($operations['match_bonus']);
	}

	/** Points against (the opponent's award) is available wherever regular outcome awards are. */
	public static function supportsPointsAgainst(array $profile): bool
	{
		$operations = array_column($profile['standings']['calculation']['metrics'] ?? [], 'operation', 'code');
		return self::supportsRegularAwards($profile) && ($operations['points'] ?? null) === 'sum_awards' && !isset($operations['points_against']);
	}

	public function resolve(array $profile): array
	{
		$contract = $profile['standings']['calculation'];
		if (!self::supportsRegularAwards($profile)) return $contract;
		$rules = $contract['awards']['rules'];
		$regular = array_key_last($rules);
		$rules[$regular]['values'] = $this->awards($profile['standings']['points_regular'] ?? null);
		$added = [];
		foreach (['points_after_shootout' => 'shootout', 'points_after_extra_time' => 'extra_time'] as $field => $segment) {
			if (!isset($profile['project_rule_schema']['fields']['/standings/' . $field])) continue;
			$condition = ['type' => 'decision_segment', 'operator' => 'present', 'code' => $segment];
			$values = $this->awards($profile['standings'][$field] ?? null);
			foreach ($rules as &$rule) {
				if ($rule['when'] == $condition) {
					$rule['values'] = $values;
					unset($rule);
					continue 2;
				}
			}
			unset($rule);
			$added[] = ['when' => $condition, 'values' => $values];
		}
		$contract['awards']['rules'] = [...$added, ...$rules];
		$pointsAgainst = self::supportsPointsAgainst($profile);
		if (self::supportsMatchBonus($profile)) {
			$contract['metrics'][] = ['code' => 'match_bonus', 'operation' => 'sum_match_bonus', 'value_type' => 'decimal'];
		}
		// Optional column: shown only when a template or menu item selects it.
		if ($pointsAgainst) {
			$contract['metrics'][] = ['code' => 'points_against', 'operation' => 'sum_awards', 'perspective' => 'opponent', 'value_type' => 'decimal', 'default_column' => false];
		}
		(new StandingsContractValidator())->validate($contract);
		return $contract;
	}

	private function awards(mixed $values): array
	{
		if (!is_array($values) || !array_is_list($values) || count($values) !== 3) throw new \UnexpectedValueException('Outcome awards require three declared values.');
		foreach ($values as &$value) {
			if ((!is_int($value) && !is_float($value)) || !is_finite((float) $value)) throw new \UnexpectedValueException('Invalid outcome award.');
			$value = ExactDecimal::fromNumber($value);
		}
		return array_combine(['winner', 'draw', 'loser'], $values);
	}
}
