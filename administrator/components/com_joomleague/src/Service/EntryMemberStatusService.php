<?php
declare(strict_types=1);
namespace Joomleague\Component\Joomleague\Administrator\Service;
defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomleague\Component\Joomleague\Domain\Service\UuidFactory;

/** Owner ACL belongs to the member model; all round references are rechecked here. */
final class EntryMemberStatusService
{
    public const KINDS = ['injury', 'suspension', 'absence'];
    public function __construct(private readonly DatabaseInterface $db) {}

    public function load(int $memberId): array
    {
        if ($memberId < 1) return [];
        return $this->db->setQuery($this->db->getQuery(true)->select('*')
            ->from('#__joomleague_entry_member_status')->where('member_id=' . $memberId))->loadAssocList('status_code');
    }

    public function save(int $memberId, int $projectId, array $data): void
    {
        $owner = (int) $this->db->setQuery('SELECT entry.project_id FROM #__joomleague_project_entry_member AS member INNER JOIN #__joomleague_project_entry AS entry ON entry.id=member.entry_id WHERE member.id=' . $memberId)->loadResult();
        if ($memberId < 1 || $projectId < 1 || $owner !== $projectId) throw new \InvalidArgumentException('Invalid status owner.');
        $existing = $this->load($memberId);
        $pending = [];
        foreach (self::KINDS as $kind) {
            if (!array_key_exists('status_' . $kind, $data)) continue;
            if (!in_array($data['status_' . $kind], [0,1,'0','1'], true)) throw new \InvalidArgumentException('Invalid status flag.');
            $row = ['id'=>(int) ($existing[$kind]['id'] ?? 0), 'uuid'=>$existing[$kind]['uuid'] ?? UuidFactory::v4(),
                'member_id'=>$memberId, 'status_code'=>$kind, 'is_active'=>(int) $data['status_' . $kind]];
            foreach (['start', 'end'] as $edge) {
                $value = $data[$kind . '_' . $edge . '_round_id'] ?? null;
                if ($value === null || $value === '' || $value === '0' || $value === 0) $value = null;
                elseif ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]{0,14}$/', (string) $value)) throw new \InvalidArgumentException('Invalid status round.');
                else $value = (int) $value;
                if ($value !== null && (int) $this->db->setQuery('SELECT COUNT(*) FROM #__joomleague_project_round WHERE project_id=' . $projectId . ' AND id=' . $value)->loadResult() !== 1) throw new \InvalidArgumentException('Foreign status round.');
                $row[$edge . '_round_id'] = $value;
            }
            $detail = $data[$kind . '_detail'] ?? '';
            if (!is_string($detail) || strlen($detail) > 8192 || str_contains($detail, "\0")) throw new \InvalidArgumentException('Invalid status detail.');
            $row['detail'] = $detail;
            if (!$row['is_active'] && $row['start_round_id'] === null && $row['end_round_id'] === null && $detail === '' && !isset($existing[$kind])) continue;
            $pending[] = (object) $row;
        }
        foreach ($pending as $row) {
            if ($row->id > 0) $this->db->updateObject('#__joomleague_entry_member_status', $row, 'id', true);
            else { unset($row->id); $this->db->insertObject('#__joomleague_entry_member_status', $row); }
        }
    }
}
