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
use Joomleague\Component\Joomleague\Domain\Service\CountryPresentation;

/**
 * Bracket template: team names, club logos or flags and the level headers of bracket trees (JL3 tree).
 *
 * The first level is the column of the starting participants; the levels after it are the winners of the rounds.
 */
final class BracketPresentation
{
	/** @var array<int,object> */
	private array $entries = [];

	public function __construct(private readonly DatabaseInterface $db, private readonly array $config) {}

	public static function forProject(DatabaseInterface $db, int $projectId): self
	{
		$provider = new ProjectTemplateProvider($db);
		return new self($db, $projectId > 0 ? $provider->resolve($projectId, 'bracket') : $provider->definitionDefaults('bracket'));
	}

	public function config(): array
	{
		return $this->config;
	}

	/** @param list<int> $entryIds */
	public function load(int $projectId, array $entryIds): void
	{
		$entryIds = array_values(array_unique(array_filter(array_map('intval', $entryIds))));
		if ($entryIds === []) return;
		$db = $this->db;
		$query = $db->getQuery(true)->select(['entry.id', 'team.name AS team_name', 'team.middle_name', 'team.short_name', 'club.logo_small', 'club.country_code'])
			->from($db->quoteName('#__joomleague_project_entry', 'entry'))
			->innerJoin($db->quoteName('#__joomleague_team', 'team') . ' ON team.id = entry.team_id AND team.published = 1 AND ' . PublicAccess::condition($db, 'team'))
			->leftJoin($db->quoteName('#__joomleague_club', 'club') . ' ON club.id = team.club_id AND club.published = 1 AND ' . PublicAccess::condition($db, 'club'))
			->where('entry.project_id = :project')->whereIn('entry.id', $entryIds, ParameterType::INTEGER)->bind(':project', $projectId, ParameterType::INTEGER);
		foreach ($db->setQuery($query)->loadObjectList() as $entry) $this->entries[(int) $entry->id] = $entry;
	}

	/** Team name in the configured format; other participants keep their name. */
	public function name(int $entryId, string $fallback, bool $firstLevel): string
	{
		$entry = $this->entries[$entryId] ?? null;
		if ($entry === null) return $fallback;
		$format = (string) ($this->config[$firstLevel ? 'first_level_participant_name_format' : 'participant_name_format'] ?? 'team_full');
		$name = match ($format) { 'short' => (string) $entry->short_name, 'middle' => (string) $entry->middle_name, default => '' };
		return $name !== '' ? $name : ((string) $entry->team_name ?: $fallback);
	}

	public function icon(int $entryId, bool $firstLevel): string
	{
		$entry = $this->entries[$entryId] ?? null;
		if ($entry === null) return '';
		$mode = (string) ($this->config[$firstLevel ? 'first_level_participant_icon' : 'participant_icon'] ?? 'none');
		if ($mode === 'logo') {
			$logo = MediaResolver::image('', (string) ($entry->logo_small ?? ''));
			return $logo === '' ? '' : '<img src="' . htmlspecialchars($logo, ENT_QUOTES, 'UTF-8') . '" alt="" class="me-1" style="max-height:1.25em;width:auto" loading="lazy" data-jl-bracket-logo>';
		}
		if ($mode === 'flag' && (string) ($entry->country_code ?? '') !== '') {
			return '<span class="me-1" data-jl-bracket-flag>' . CountryPresentation::html((string) $entry->country_code) . '</span>';
		}
		return '';
	}

	/**
	 * Headers of the levels from the first one: none for the starting participants, then the project rounds of the stage
	 * (with their dates) or the configured names separated by "|".
	 *
	 * @return list<array{name:string,dates:string}>
	 */
	public function levelHeaders(int $projectId, int $stageId, int $levelCount): array
	{
		if (($this->config['show_level_headers'] ?? false) !== true || $levelCount < 1) return [];
		$headers = [['name' => '', 'dates' => '']];
		if (($this->config['level_header_source'] ?? 'rounds') === 'custom') {
			$names = array_map('trim', explode('|', (string) ($this->config['level_custom_names'] ?? '')));
			for ($level = 1; $level < $levelCount; $level++) $headers[] = ['name' => $names[$level - 1] ?? '', 'dates' => ''];
			return $headers;
		}
		$db = $this->db;
		$rounds = $db->setQuery($db->getQuery(true)->select(['id', 'name', 'start_date', 'end_date'])->from($db->quoteName('#__joomleague_project_round'))
			->where('project_id = :project')->where('stage_id = :stage')->where('published = 1')
			->bind(':project', $projectId, ParameterType::INTEGER)->bind(':stage', $stageId, ParameterType::INTEGER)
			->order(['sequence_number ASC', 'id ASC']))->loadObjectList();
		$withDates = ($this->config['show_level_dates'] ?? false) === true;
		for ($level = 1; $level < $levelCount; $level++) {
			$round = $rounds[$level - 1] ?? null;
			$dates = '';
			if ($withDates && $round !== null && (string) $round->start_date !== '') {
				$first = substr((string) $round->start_date, 0, 10);
				$last = substr((string) ($round->end_date ?: $round->start_date), 0, 10);
				$dates = \Joomla\CMS\HTML\HTMLHelper::_('date', $first, 'DATE_FORMAT_LC4', null)
					. ($last !== $first ? ' – ' . \Joomla\CMS\HTML\HTMLHelper::_('date', $last, 'DATE_FORMAT_LC4', null) : '');
			}
			$headers[] = ['name' => $round === null ? '' : (string) $round->name, 'dates' => $dates];
		}
		return $headers;
	}
}
