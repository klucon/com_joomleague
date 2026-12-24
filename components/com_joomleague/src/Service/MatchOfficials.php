<?php

declare(strict_types=1);

/**
 * @package     Klucon.Site
 * @subpackage  com_joomleague
 *
 * @copyright   (C) 2026 Ondřej Klučka (https://klucon.cz). All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomleague\Component\Joomleague\Site\Service;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * Effective match officials: published assignments, then recorded role changes, labelled by the sport profile.
 * Shared by the match report and the team programme so both show the same people for the same role.
 */
final class MatchOfficials
{
	public function __construct(private readonly DatabaseInterface $database) {}

	/**
	 * @param  list<int>  $matchIds
	 * @param  array<string,string>  $roleLabels  profile position code => language key
	 * @return array<int,list<object>>  match id => effective officials in assignment order
	 */
	public function forMatches(array $matchIds, array $roleLabels): array
	{
		$matchIds = array_values(array_unique(array_filter(array_map('intval', $matchIds), static fn (int $id): bool => $id > 0)));
		if ($matchIds === []) {
			return [];
		}
		$db = $this->database;
		$assignments = $db->setQuery(
			$db->getQuery(true)
				->select(['role.id', 'role.match_id', 'role.actor_kind', 'role.person_id', 'role.team_id', 'role.role_code', 'role.role_domain', 'role.delegation_status', 'role.display_name_snapshot', 'role.notes'])
				->from($db->quoteName('#__joomleague_match_actor_role', 'role'))
				->whereIn('role.match_id', $matchIds, ParameterType::INTEGER)->where('role.published = 1')
				->order('role.match_id ASC, role.ordering ASC, role.id ASC')
		)->loadObjectList();
		$changes = $db->setQuery(
			$db->getQuery(true)
				->select(['match_id', 'role_code', 'incoming_match_actor_role_id'])
				->from($db->quoteName('#__joomleague_match_actor_role_change'))
				->whereIn('match_id', $matchIds, ParameterType::INTEGER)
				->order('match_id ASC, sequence_number ASC, id ASC')
		)->loadObjectList();

		$byId = [];
		$effective = [];
		foreach ($assignments as $assignment) {
			$byId[(int) $assignment->match_id][(int) $assignment->id] = $assignment;
			$effective[(int) $assignment->match_id][(string) $assignment->role_code] ??= (int) $assignment->id;
		}
		foreach ($changes as $change) {
			$effective[(int) $change->match_id][(string) $change->role_code] = (int) $change->incoming_match_actor_role_id;
		}
		$officials = [];
		foreach ($effective as $matchId => $roles) {
			foreach ($roles as $roleCode => $assignmentId) {
				if (!isset($byId[$matchId][$assignmentId])) {
					continue;
				}
				$official = clone $byId[$matchId][$assignmentId];
				$official->role_code = (string) $roleCode;
				$official->role_name_key = $roleLabels[(string) $roleCode] ?? null;
				$officials[$matchId][] = $official;
			}
		}

		return $officials;
	}

	/** @return array<string,string> profile position code => language key */
	public static function roleLabels(?string $profilePayloadJson): array
	{
		$labels = [];
		$profile = json_decode((string) $profilePayloadJson, true);
		foreach (is_array($profile) ? ($profile['positions'] ?? []) : [] as $position) {
			if (is_array($position) && is_string($position['code'] ?? null) && is_string($position['name_key'] ?? null)) {
				$labels[$position['code']] = $position['name_key'];
			}
		}

		return $labels;
	}
}
