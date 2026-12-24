<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Domain\Service;

defined('_JEXEC') or die;

/** Presentation policy only; event-report ACL remains a separate concern. */
final class MatchDetailVisibility
{
	public static function allows(array $config, iterable $participants, int $siteClubId = 0): bool
	{
		if (($config['show_match_detail_button'] ?? true) !== true) return false;
		$scope = $config['match_detail_scope'] ?? 'all';
		if ($scope === 'all') return true;
		if ($scope !== 'favorites') return false;
		foreach ($participants as $participant) {
			$favorite = is_array($participant)
				? (array_key_exists('is_favorite', $participant) ? $participant['is_favorite'] : -1)
				: (property_exists($participant, 'is_favorite') ? $participant->is_favorite : -1);
			$club = is_array($participant) ? ($participant['club_id'] ?? 0) : ($participant->club_id ?? 0);
			if (in_array($favorite, [true, 1, '1'], true)) return true;
			if (in_array($favorite, [-1, '-1'], true) && $siteClubId > 0 && (int) $club === $siteClubId) return true;
		}
		return false;
	}
}
