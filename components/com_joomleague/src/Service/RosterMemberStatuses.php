<?php
declare(strict_types=1);
namespace Joomleague\Component\Joomleague\Site\Service;
defined('_JEXEC') or die;
use Joomla\Database\DatabaseInterface;

/** Public output is constructed here; raw status records never enter view data. */
final class RosterMemberStatuses
{
    private const LEVELS = ['hidden'=>0, 'indicator'=>1, 'period'=>2, 'details'=>3];
    public function __construct(private readonly DatabaseInterface $db) {}

    public function apply(array $members, int $projectId, int $entryId, array $config, string $globalMode): array
    {
        $levels = []; $byId = [];
        foreach ($members as $index=>$member) {
            $member = clone $member; $member->statuses = []; $members[$index] = $member;
            $prefix = match ((string) $member->member_person_type) { 'player','participant'=>'participant', 'staff'=>'staff', default=>'' };
            $local = self::LEVELS[$config[$prefix . '_member_status_mode'] ?? 'hidden'] ?? 0;
            $level = ($config['show_personal_data'] ?? true) && $prefix !== '' ? min(self::LEVELS[$globalMode] ?? 0, $local) : 0;
            if ($level > 0) { $byId[(int) $member->id] = $member; $levels[(int) $member->id] = $level; }
        }
        if ($byId === []) return $members;
        $max = max($levels);
        $query = $this->db->getQuery(true)->select(['status.member_id','status.status_code'])
            ->from('#__joomleague_entry_member_status AS status')
            ->innerJoin('#__joomleague_project_entry_member AS member ON member.id=status.member_id')
            ->innerJoin('#__joomleague_project_entry AS entry ON entry.id=member.entry_id')
            ->leftJoin('#__joomleague_project_round AS first_round ON first_round.id=status.start_round_id AND first_round.project_id=entry.project_id AND first_round.published=1')
            ->leftJoin('#__joomleague_project_round AS last_round ON last_round.id=status.end_round_id AND last_round.project_id=entry.project_id AND last_round.published=1')
            ->leftJoin('#__joomleague_project_stage AS first_stage ON first_stage.id=first_round.stage_id AND first_stage.project_id=entry.project_id AND first_stage.published=1')
            ->leftJoin('#__joomleague_project_stage AS last_stage ON last_stage.id=last_round.stage_id AND last_stage.project_id=entry.project_id AND last_stage.published=1')
            ->where('entry.id=' . $entryId)->where('entry.project_id=' . $projectId)->where('status.is_active=1')
            ->where('status.member_id IN (' . implode(',', array_keys($byId)) . ')')
            ->where('(status.start_round_id IS NULL OR (first_round.id IS NOT NULL AND first_stage.id IS NOT NULL))')
            ->where('(status.end_round_id IS NULL OR (last_round.id IS NOT NULL AND last_stage.id IS NOT NULL))')->order('status.id');
        if ($max >= 2) $query->select(['first_round.name AS start_name','first_round.start_date AS start_date','last_round.name AS end_name','last_round.end_date AS end_date']);
        if ($max >= 3) $query->select('status.detail');
        foreach ($this->db->setQuery($query)->loadObjectList() as $row) {
            $id = (int) $row->member_id;
            if (!isset($byId[$id]) || !in_array($row->status_code, ['injury','suspension','absence'], true)) continue;
            $visible = ['code'=>(string) $row->status_code];
            if ($levels[$id] >= 2) foreach (['start','end'] as $edge) $visible[$edge] = ['name'=>(string) ($row->{$edge . '_name'} ?? ''), 'date'=>(string) ($row->{$edge . '_date'} ?? '')];
            if ($levels[$id] >= 3) $visible['detail'] = (string) ($row->detail ?? '');
            $byId[$id]->statuses[] = $visible;
        }
        return $members;
    }
}
