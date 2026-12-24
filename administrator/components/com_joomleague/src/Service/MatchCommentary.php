<?php
declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Domain\Service;

defined('_JEXEC') or die;

/** Sport-independent annotations, never an inferred sporting/scoring event. */
final class MatchCommentary
{
	public const CODE = 'joomleague_commentary';

	public static function definition(): array
	{
		return ['code'=>self::CODE, 'name_key'=>'COM_JOOMLEAGUE_MATCH_COMMENTARY', 'timeline'=>true,
			'affects_score'=>false, 'direction'=>0, 'requires_second_person'=>false, 'system_event'=>false];
	}
}
