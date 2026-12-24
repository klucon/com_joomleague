<?php
declare(strict_types=1);
namespace Joomleague\Component\Joomleague\Domain\Service;
defined('_JEXEC') or die;

/** Select games without removing opponents or rewriting their results. */
final class GroupMatchPolicy
{
    public static function includes(string $policy, array $participantIds, array $memberIds): bool
    {
        return self::matcher($policy, $memberIds)($participantIds);
    }

    /** Build the membership index once for a complete programme/calculation. */
    public static function matcher(string $policy, array $memberIds): \Closure
    {
        if (!in_array($policy, ['within_group', 'phase_results'], true)) throw new \InvalidArgumentException('COM_JOOMLEAGUE_GROUPS_INVALID');
        foreach($memberIds as $id)if(!is_int($id)||$id<1)throw new \InvalidArgumentException('COM_JOOMLEAGUE_GROUPS_ENTRY_INVALID');
        $members = array_fill_keys($memberIds, true);
        return static function(array $participantIds)use($policy,$members):bool{
            if ($participantIds === []) return false;
            $inside = 0;
            foreach ($participantIds as $id) {
                if (!is_int($id) || $id < 1) throw new \InvalidArgumentException('COM_JOOMLEAGUE_GROUPS_ENTRY_INVALID');
                if (isset($members[$id])) $inside++;
            }
            return $policy === 'within_group' ? $inside === count($participantIds) : $inside > 0;
        };
    }

    public static function filter(array $input, array $members, string $policy): array
    {
        $ids = array_fill_keys($members, true);
        $includes=self::matcher($policy,$members);
        $input['entries'] = array_values(array_filter($input['entries'], static fn(array $entry): bool => isset($ids[$entry['id']])));
        $input['matches'] = array_values(array_filter($input['matches'], static fn(array $match): bool => $includes(array_column($match['participants'], 'entry_id'))));
        $input['adjustments'] = array_values(array_filter($input['adjustments'], static fn(array $adjustment): bool => isset($ids[$adjustment['entry_id']])));
        return $input;
    }
}
