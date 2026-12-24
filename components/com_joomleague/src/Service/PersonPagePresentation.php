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

/**
 * Person page settings of the project the visitor came from.
 *
 * The role of the person in that project picks the template: players use the project template, staff members the
 * staff template and officials the official template (JL3 player, staff and referee pages). Without a public
 * project the project template defaults apply.
 */
final class PersonPagePresentation
{
	public function __construct(private readonly DatabaseInterface $db) {}

	/** @return array{template_project_id:int,template_code:string,options:array<string,mixed>,shirt_number:string,statuses:list<array<string,mixed>>} */
	public function forPerson(int $personId, int $projectId, string $globalStatusMode): array
	{
		$provider = new ProjectTemplateProvider($this->db);
		if ($projectId < 1 || !PublicAccess::projectAllowed($this->db, $projectId)) {
			return ['template_project_id' => 0, 'template_code' => 'project', 'options' => $provider->definitionDefaults('project'), 'shirt_number' => '', 'statuses' => []];
		}
		$db = $this->db;
		// Bound by reference: the PostgreSQL driver may turn them into strings.
		$projectParam = $projectId; $personParam = $personId;
		$members = $db->setQuery($db->getQuery(true)
			->select(['member.id', 'member.entry_id', 'member.member_person_type', 'member.shirt_number'])
			->from($db->quoteName('#__joomleague_project_entry_member', 'member'))
			->innerJoin($db->quoteName('#__joomleague_project_entry', 'entry') . ' ON entry.id = member.entry_id')
			->where('entry.project_id = :projectId')->where('member.person_id = :personId')
			->where('member.published = 1')->where('entry.published = 1')
			->bind(':projectId', $projectParam, ParameterType::INTEGER)->bind(':personId', $personParam, ParameterType::INTEGER)
			->order('member.id ASC'))->loadObjectList();
		$players = array_values(array_filter($members, static fn(object $member): bool => in_array((string) $member->member_person_type, ['player', 'participant'], true)));
		$staff = array_values(array_filter($members, static fn(object $member): bool => (string) $member->member_person_type === 'staff'));
		$code = $players !== [] ? 'project' : ($staff !== [] ? 'staff' : ($this->isOfficial($personId, $projectId) ? 'official' : 'project'));
		$options = $provider->resolve($projectId, $code);
		$roleMembers = $code === 'staff' ? $staff : $players;

		$shirt = '';
		if (($options['person_show_shirt_number'] ?? false) && $code === 'project') {
			foreach ($players as $member) {
				if (trim((string) $member->shirt_number) !== '') { $shirt = trim((string) $member->shirt_number); break; }
			}
		}
		$statuses = [];
		if (($options['person_show_status'] ?? false) && $roleMembers !== []) {
			$entryId = (int) $roleMembers[0]->entry_id;
			$sameEntry = array_values(array_filter($roleMembers, static fn(object $member): bool => (int) $member->entry_id === $entryId));
			foreach ((new RosterMemberStatuses($db))->apply($sameEntry, $projectId, $entryId, $provider->resolve($projectId, 'participant'), $globalStatusMode) as $member) {
				array_push($statuses, ...($member->statuses ?? []));
			}
		}

		return ['template_project_id' => $projectId, 'template_code' => $code, 'options' => $options, 'shirt_number' => $shirt, 'statuses' => $statuses];
	}

	private function isOfficial(int $personId, int $projectId): bool
	{
		$db = $this->db;
		$project = (int) $db->setQuery($db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__joomleague_project_actor_role'))
			->where('project_id = :projectId')->where('person_id = :personId')
			->bind(':projectId', $projectId, ParameterType::INTEGER)->bind(':personId', $personId, ParameterType::INTEGER))->loadResult();
		if ($project > 0) return true;
		return (int) $db->setQuery($db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__joomleague_match_actor_role', 'actor'))
			->innerJoin($db->quoteName('#__joomleague_project_match', 'event') . ' ON event.id = actor.match_id')
			->where('event.project_id = :projectId')->where('actor.person_id = :personId')
			->bind(':projectId', $projectId, ParameterType::INTEGER)->bind(':personId', $personId, ParameterType::INTEGER))->loadResult() > 0;
	}
}
