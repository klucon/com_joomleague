<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Administrator\Service;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/** Internal cleanup only: the caller owns authorization, transaction and project lock. */
final class ProjectGroupLifecycle
{
    public function __construct(private readonly DatabaseInterface $database)
    {
    }

    public function deleteGroups(int $projectId, ?int $stageId = null): void
    {
        if ($projectId < 1 || ($stageId !== null && $stageId < 1)) {
            throw new \InvalidArgumentException('Invalid group deletion scope.');
        }
        $db = $this->database;
        $query = $db->getQuery(true)->select(['id', 'parent_id'])
            ->from($db->quoteName('#__joomleague_project_group'))
            ->where('project_id = :project')->bind(':project', $projectId, ParameterType::INTEGER);
        if ($stageId !== null) $query->where('stage_id = :stage')->bind(':stage', $stageId, ParameterType::INTEGER);
        $nodes = [];
        $childCounts = [];
        foreach ($db->setQuery($query)->loadObjectList() as $row) {
            $id = (int) $row->id;
            $parent = (int) ($row->parent_id ?? 0);
            $nodes[$id] = $parent;
            $childCounts[$parent] = ($childCounts[$parent] ?? 0) + 1;
        }
        $leaves = [];
        foreach ($nodes as $id => $parent) {
            if (!isset($childCounts[$id])) $leaves[] = $id;
        }
        $order = [];
        for ($i = 0; $i < count($leaves); $i++) {
            $id = $leaves[$i];
            $order[] = $id;
            $parent = $nodes[$id];
            if (isset($nodes[$parent]) && --$childCounts[$parent] === 0) $leaves[] = $parent;
        }
        // Fail before deleting anything if an imported hierarchy contains a cycle.
        if (count($order) !== count($nodes)) throw new \UnexpectedValueException('Cyclic group hierarchy.');
        $query = $db->getQuery(true)->delete('#__joomleague_project_bracket')->where('project_id=:project')->bind(':project',$projectId,ParameterType::INTEGER);
        if ($stageId !== null) $query->where('stage_id=:stage')->bind(':stage',$stageId,ParameterType::INTEGER);
        $db->setQuery($query)->execute();
        if ($order === []) return;
        // Inactive history has no group FK; remove only the live pointers/markers.
        foreach (['standing_current', 'standing_freshness'] as $table) {
            $query = $db->getQuery(true)->delete($db->quoteName('#__joomleague_' . $table))
                ->where('project_id = :project')->whereIn('group_key', $order, ParameterType::INTEGER)
                ->bind(':project', $projectId, ParameterType::INTEGER);
            $db->setQuery($query)->execute();
        }
        foreach ($order as $id) {
            $query = $db->getQuery(true)->delete($db->quoteName('#__joomleague_project_group'))
                ->where('id = :id')->where('project_id = :project')
                ->bind(':id', $id, ParameterType::INTEGER)->bind(':project', $projectId, ParameterType::INTEGER);
            if ($stageId !== null) $query->where('stage_id = :stage')->bind(':stage', $stageId, ParameterType::INTEGER);
            $db->setQuery($query)->execute();
        }
    }
}
