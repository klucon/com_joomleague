<?php
declare(strict_types=1);
namespace Joomleague\Component\Joomleague\Site\Service;
defined('_JEXEC') or die;
use Joomla\CMS\Language\Text;

/** Text-only presentation; templates escape every result. */
final class RosterPresentation
{
	public static function role(object $member, string $mode, string $generic): string
	{
		$name = (string) ($member->role_name ?? '');
		$key = (string) ($member->role_name_key ?? '');
		if ($key !== '' && Text::_($key) !== $key) $name = Text::_($key);
		$parent = (string) ($member->parent_role_name ?? '');
		$parentKey = (string) ($member->parent_role_name_key ?? '');
		if ($parentKey !== '' && Text::_($parentKey) !== $parentKey) $parent = Text::_($parentKey);
		return match ($mode) {
			'generic' => $generic,
			'position' => $name,
			'parent' => $parent,
			'member_text' => $parent !== '' ? Text::sprintf('COM_JOOMLEAGUE_ROSTER_MEMBER_OF', $parent) : '',
			'function_text' => $name !== '' ? Text::sprintf('COM_JOOMLEAGUE_ROSTER_FUNCTION_IS', $name) : '',
			'parent_function' => implode("\n", array_filter([
				$parent !== '' ? Text::sprintf('COM_JOOMLEAGUE_ROSTER_MEMBER_OF', $parent) : '',
				$name !== '' ? Text::sprintf('COM_JOOMLEAGUE_ROSTER_FUNCTION_IS', $name) : '',
			], static fn(string $value): bool => $value !== '')),
			default => throw new \InvalidArgumentException('Invalid roster position format.'),
		};
	}

	public static function title(object $entry, string $mode, bool $shortName, bool $includeGroup = false): string
	{
		$name = (string) $entry->display_name;
		if ($shortName && (string) ($entry->team_short_name ?? '') !== '') $name .= ' [' . $entry->team_short_name . ']';
		if ($mode === 'participant') return $name;
		$project = (string) ($entry->project_name ?? '');
		if ($includeGroup && (string) ($entry->roster_group_name ?? '') !== '') $project .= ' - ' . $entry->roster_group_name;
		$competition = (string) ($entry->competition_name ?? '');
		$season = (string) ($entry->season_name ?? '');
		$parts = match ($mode) {
			'project' => [$project], 'project_competition' => [$project, $competition],
			'project_competition_season' => [$project, $competition, $season], 'project_season' => [$project, $season],
			'competition' => [$competition], 'competition_season' => [$competition, $season], 'season' => [$season], 'roster_only' => [],
			default => throw new \InvalidArgumentException('Invalid roster title format.'),
		};
		return Text::sprintf('COM_JOOMLEAGUE_ROSTER_PAGE_TITLE', implode(' | ', array_filter([$name, ...$parts], static fn(string $value): bool => $value !== '')));
	}
}
