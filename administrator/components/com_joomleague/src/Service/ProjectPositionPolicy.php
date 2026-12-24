<?php
declare(strict_types=1);
namespace Joomleague\Component\Joomleague\Administrator\Service;
defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/** NULL inherits the profile; [] explicitly permits no named positions. */
final class ProjectPositionPolicy
{
    public function __construct(private readonly DatabaseInterface $db) {}

    public static function decode(?string $json): ?array
    {
        if ($json === null) return null;
        if (strlen($json) > 65535) throw new \UnexpectedValueException('Project position selection is too large.');
        if (!str_starts_with(ltrim($json), '[')) throw new \UnexpectedValueException('Project positions must be a JSON array.');
        $codes = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($codes) || !array_is_list($codes) || count($codes) > 1000) throw new \UnexpectedValueException('Project positions must be a list.');
        foreach ($codes as $code) if (!is_string($code) || preg_match('/^[a-z][a-z0-9_]{0,99}$/D', $code) !== 1) throw new \UnexpectedValueException('Invalid project position code.');
        if (count(array_unique($codes)) !== count($codes)) throw new \UnexpectedValueException('Duplicate project positions.');
        return $codes;
    }

    public static function encode(array $codes, array $available): string
    {
        $json = json_encode($codes, JSON_THROW_ON_ERROR);
        $codes = self::decode($json);
        if (array_diff($codes, array_column($available, 'code'))) throw new \UnexpectedValueException('Project position is not available in this sport.');
        return $json;
    }

    public function available(int $projectId, ?array $profile = null): array
    {
        return $this->definitions($this->project($projectId), $profile);
    }

    public function positions(int $projectId, ?array $profile = null): array
    {
        $project = $this->project($projectId);
        $available = $this->definitions($project, $profile);
        $codes = self::decode($project->position_codes_json);
        if ($codes === null) return $available;
        self::encode($codes, $available);
        return array_values(array_filter($available, static fn(array $position): bool => in_array($position['code'], $codes, true)));
    }

    private function project(int $projectId): object
    {
        if ($projectId < 1) throw new \InvalidArgumentException('Positive project ID required.');
        $query = $this->db->getQuery(true)->select(['project.sport_type_id', 'project.position_codes_json', 'version.payload_json'])
            ->from($this->db->quoteName('#__joomleague_project', 'project'))
            ->innerJoin($this->db->quoteName('#__joomleague_sport_profile_version', 'version') . ' ON version.id=project.profile_version_id')
            ->where('project.id=:project')->bind(':project', $projectId, ParameterType::INTEGER);
        $row = $this->db->setQuery($query)->loadObject();
        if (!$row) throw new \RuntimeException('Project not found.');
        return $row;
    }

    private function definitions(object $project, ?array $profile): array
    {
        $profile ??= json_decode($project->payload_json, true, 512, JSON_THROW_ON_ERROR);
        $positions = $profile['positions'] ?? [];
        $known = array_column($positions, 'code');
        $owner = (int) $project->sport_type_id;
        $query = $this->db->getQuery(true)->select(['code', 'name', 'name_key', 'person_type', 'role_domain', 'lineup_group'])
            ->from($this->db->quoteName('#__joomleague_sport_position'))->where('sport_type_id=:owner')
            ->where('source=' . $this->db->quote('local'))->order('ordering ASC,id ASC')->bind(':owner', $owner, ParameterType::INTEGER);
        foreach ($this->db->setQuery($query)->loadAssocList() as $position) {
            if (in_array($position['code'], $known, true)) continue;
            $position['name_key'] = $position['name_key'] ?: $position['name'];
            $positions[] = $position;
            $known[] = $position['code'];
        }
        return $positions;
    }
}
