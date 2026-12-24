<?php
declare(strict_types=1);
namespace Joomleague\Component\Joomleague\Site\Service;
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomleague\Component\Joomleague\Administrator\Service\BracketRepository;
use Joomleague\Component\Joomleague\Administrator\Service\ProjectGroupRepository;
use Joomleague\Component\Joomleague\Domain\Service\ProgrammeReader;

/** Render saved qualification assignments, never derive or overwrite a winner. */
final class ExplicitBracketReader
{
    public function __construct(private readonly DatabaseInterface $db) {}

    public function read(int $projectId,int $stageId,int $requested): ?array
    {
        Factory::getApplication()->bootComponent('com_joomleague');
        if($projectId<1||$stageId<1||$requested<0||!PublicAccess::projectAllowed($this->db,$projectId))throw new \InvalidArgumentException('COM_JOOMLEAGUE_BRACKET_UNAVAILABLE');
        $q=$this->db->getQuery(true)->select('id')->from('#__joomleague_project_stage')->where('id=:stage')->where('project_id=:project')->where('published=1')
            ->bind(':stage',$stageId,ParameterType::INTEGER)->bind(':project',$projectId,ParameterType::INTEGER);
        if($this->db->setQuery($q)->loadResult()===null)throw new \InvalidArgumentException('COM_JOOMLEAGUE_BRACKET_UNAVAILABLE');
        $q=$this->db->getQuery(true)->select('*')->from('#__joomleague_project_bracket')
            ->where('project_id=:project')->where('stage_id=:stage')->order('id ASC')
            ->bind(':project',$projectId,ParameterType::INTEGER)->bind(':stage',$stageId,ParameterType::INTEGER);
        $all=$this->db->setQuery($q)->loadObjectList();
        if($all===[]&&$requested===0)return null;
        $available=[];
        foreach($all as $bracket){
            if((int)$bracket->published!==1)continue;
            if($bracket->group_id!==null){
                try{(new ProjectGroupRepository($this->db))->get((int)$projectId,(int)$stageId,(int)$bracket->group_id,true);}
                catch(\InvalidArgumentException){continue;}
            }
            $available[(int)$bracket->id]=$bracket;
        }
        $id=$requested?:array_key_first($available);
        if(!$id||!isset($available[$id]))throw new \InvalidArgumentException('COM_JOOMLEAGUE_BRACKET_UNAVAILABLE');
        $graph=(new BracketRepository($this->db))->graph((int)$id);
        $bracket=$graph['bracket'];
        $q=$this->db->getQuery(true)->select(['entry.id','entry.entry_kind','entry.display_name','team.name AS team_name','person.first_name','person.last_name'])
            ->from($this->db->quoteName('#__joomleague_project_entry','entry'))
            ->leftJoin($this->db->quoteName('#__joomleague_team','team').' ON team.id=entry.team_id AND team.published=1 AND '.PublicAccess::condition($this->db,'team'))
            ->leftJoin($this->db->quoteName('#__joomleague_person','person').' ON person.id=entry.person_id AND person.published=1 AND '.PublicAccess::condition($this->db,'person'))
            ->where('entry.project_id=:project')->where('entry.published=1')
            ->where("((entry.entry_kind='team' AND team.id IS NOT NULL) OR (entry.entry_kind='person' AND person.id IS NOT NULL) OR entry.entry_kind='group')")
            ->bind(':project',$projectId,ParameterType::INTEGER);
        $names=[];
        foreach($this->db->setQuery($q)->loadObjectList() as $entry)$names[(int)$entry->id]=match($entry->entry_kind){'team'=>(string)$entry->team_name,'person'=>trim($entry->first_name.' '.$entry->last_name),default=>(string)$entry->display_name};
        $byPosition=[];$nodes=[];
        foreach($graph['nodes'] as $node){
            $position=(int)$node->position;
            // Publication gates the whole branch; absent entry visibility never leaks an ID/name.
            $visible=(int)$node->published===1&&($position===1||isset($byPosition[intdiv($position,2)]));
            if(!$visible)continue;
            $byPosition[$position]=$node;
            $node->name=$names[(int)($node->entry_id??0)]??null;
            $node->matches=[];
            $node->level=strlen(decbin($position))-1;
            if($node->level<(int)$bracket->hide)continue;
            $nodes[(int)$node->id]=$node;
        }
        $programme=array_column((new ProgrammeReader($this->db))->forProject((int)$projectId,null,Factory::getApplication()->getIdentity()->getAuthorisedViewLevels(),null,(int)$stageId),null,'id');
        foreach($graph['links'] as $link){
            if(isset($nodes[(int)$link->node_id],$programme[(int)$link->match_id]))$nodes[(int)$link->node_id]->matches[]=$programme[(int)$link->match_id];
        }
        $levels=[];
        foreach($nodes as $node)$levels[$node->level][]=$node;
        krsort($levels);
        foreach($levels as &$level)usort($level,static fn($a,$b)=>[(int)$a->row_position,(int)$a->position]<=>[(int)$b->row_position,(int)$b->position]);
        unset($level);
        return ['explicit'=>true,'definition'=>$bracket,'levels'=>$levels,'available_brackets'=>array_values($available),
            'trophy'=>MediaResolver::image('', $bracket->trophy_picture),'nodes'=>$nodes];
    }
}
