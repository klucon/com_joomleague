<?php
declare(strict_types=1);
namespace Joomleague\Component\Joomleague\Site\Service;
defined('_JEXEC') or die;

/** Restrict each membership before a public model returns it to any layout. */
final class RosterMemberDisclosure
{
	public static function apply(array $members, array $config, mixed $globalMode, array $policies, \DateTimeImmutable $today): array
	{
		$allowed = []; $public = [];
		foreach ($members as $member) {
			$id = (int) $member->person_id;
			if (!array_key_exists($id, $allowed)) {
				$allowed[$id] = !empty($policies[$id]) ? PersonDisclosure::restrict($globalMode, false, false, $policies[$id])[0] : 'hidden';
			}
			$requested = match ((string) $member->member_person_type) {
				'player', 'participant' => $config['participant_member_birth_mode'] ?? 'hidden',
				'staff' => $config['staff_member_birth_mode'] ?? 'hidden',
				default => 'hidden',
			};
			if (!in_array($requested, ['hidden', 'year', 'age', 'full', 'full_age'], true)) $requested = 'hidden';
			$mode = PersonDisclosure::restrict($allowed[$id], false, false, [['person_birth_mode' => $requested]])[0];
			if ($requested === 'full' && $mode === 'full_age') $mode = 'full';
			if (!($config['show_personal_data'] ?? true)) $mode = 'hidden';
			$person = PersonDisclosure::apply($member, $mode, false, false, $today);
			unset($person->death_date);
			$public[] = $person;
		}
		return $public;
	}
}
