<?php
declare(strict_types=1);
namespace Joomleague\Component\Joomleague\Administrator\Service;
defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

/** A replay may skip identical rows, never another owner or changed group data. */
final class ImportGroupGuard
{
    public function __construct(private readonly DatabaseInterface $db) {}

    public static function protects(string $table): bool
    {
        return in_array($table, ['#__joomleague_project_group', '#__joomleague_group_entry', '#__joomleague_project_bracket', '#__joomleague_bracket_node', '#__joomleague_bracket_match'], true);
    }

    public function existing(string $table, array $row): bool
    {
        if (!self::protects($table)) throw new \LogicException('Unsupported group table.');
        $conditions = [];
        if ($table !== '#__joomleague_group_entry') {
            foreach (['id', 'uuid'] as $key) if (isset($row[$key])) $conditions[] = $this->condition($key, $row[$key]);
            if ($table === '#__joomleague_project_group' && isset($row['code'], $row['project_id'], $row['stage_id'])) $conditions[] = '(' . $this->condition('code', $row['code']) . ' AND ' . $this->condition('project_id', $row['project_id']) . ' AND ' . $this->condition('stage_id', $row['stage_id']) . ')';
            foreach ($table === '#__joomleague_bracket_node' ? [['bracket_id','position']] : ($table === '#__joomleague_bracket_match' ? [['node_id','match_id']] : []) as $keys) {
                if (isset($row[$keys[0]],$row[$keys[1]])) $conditions[]='('.$this->condition($keys[0],$row[$keys[0]]).' AND '.$this->condition($keys[1],$row[$keys[1]]).')';
            }
        } elseif (isset($row['group_id'], $row['entry_id'])) {
            $conditions[] = '(' . $this->condition('group_id', $row['group_id']) . ' AND ' . $this->condition('entry_id', $row['entry_id']) . ')';
        }
        if ($conditions === []) return false;
        $query = $this->db->getQuery(true)->select('*')->from($this->db->quoteName($table))->where('(' . implode(' OR ', $conditions) . ')');
        $matches = $this->db->setQuery((string) $query . ' FOR UPDATE')->loadAssocList();
        if ($matches === []) return false;
        if (count($matches) !== 1) throw new \RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
        foreach ($row as $key => $value) {
            if (!array_key_exists($key, $matches[0]) || ($value !== null && !is_scalar($value))
                || ($value === null ? $matches[0][$key] !== null : (string) $value !== (string) $matches[0][$key])) {
                throw new \RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
            }
        }
        return true;
    }

    private function condition(string $column, mixed $value): string
    {
        if (!is_string($value) && !is_int($value)) throw new \RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT');
        return $this->db->quoteName($column) . '=' . $this->db->quote((string) $value);
    }
}
