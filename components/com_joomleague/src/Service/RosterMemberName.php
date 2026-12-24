<?php
declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Service;

defined('_JEXEC') or die;

/** Plain presentation text only; callers escape it before generating markup. */
final class RosterMemberName
{
	public static function format(object $person, string $mode = 'first_last'): string
	{
		$first = (string) ($person->first_name ?? '');
		$last = (string) ($person->last_name ?? '');
		$nick = (string) ($person->nickname ?? '');
		$quoted = $nick !== '' ? "'" . $nick . "'" : '';
		$comma = $last !== '' ? $last . ',' : '';
		$initial = static fn(string $value): string => $value !== '' ? mb_substr($value, 0, 1, 'UTF-8') . '.' : '';
		$parts = match ($mode) {
			'first_last' => [$first, $last],
			'first_nick_last' => [$first, $quoted, $last],
			'last_nick_first' => [$comma, $quoted, $first],
			'last_first_nick' => [$comma, $first, $quoted],
			'last_first' => [$comma, $first],
			'nick_first_last' => [$quoted !== '' ? $quoted . ' -' : '', $first, $last],
			'nick_last_first' => [$quoted !== '' ? $quoted . ' -' : '', $comma, $first],
			'first_last_nick_parentheses' => [$first, $last, $nick !== '' ? '(' . $nick . ')' : ''],
			'first_initial_last' => [$initial($first), $last],
			'last_first_initial_comma' => [$comma, $initial($first)],
			'last' => [$last],
			'first_nick_last_initial' => [$first, $quoted, $initial($last)],
			'nickname' => [$nick],
			'first_last_initial' => [$first, $initial($last)],
			'last_first_plain', 'last_first_lines' => [$last, $first],
			'first_last_lines' => [$first, $last],
			'last_first_nick_plain' => [$last, $first, $nick],
			'last_first_initial' => [$last, $initial($first)],
			default => throw new \InvalidArgumentException('Unknown roster member name format.'),
		};
		$separator = in_array($mode, ['last_first_lines', 'first_last_lines'], true) ? "\n" : ' ';
		return trim(implode($separator, array_filter($parts, static fn(string $value): bool => $value !== '')));
	}
}
