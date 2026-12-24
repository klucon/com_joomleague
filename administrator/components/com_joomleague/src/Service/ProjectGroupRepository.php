<?php
declare(strict_types=1);
namespace Joomleague\Component\Joomleague\Administrator\Service;
defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\CMS\Filter\OutputFilter;
use Joomleague\Component\Joomleague\Domain\Service\StandingsFreshnessState;
use Joomleague\Component\Joomleague\Domain\Service\UuidFactory;

/** Scoped group storage; callers enforce Joomla access before reading/writing. */
final class ProjectGroupRepository
{
    public function __construct(private readonly DatabaseInterface $database) {}

    public function stage(int $projectId, int $stageId): object
    {
        if ($projectId < 1 || $stageId < 1) throw new \InvalidArgumentException('COM_JOOMLEAGUE_GROUPS_SCOPE_INVALID');
        $q=$this->database->getQuery(true)->select('*')->from('#__joomleague_project_stage')->where('project_id=:project')->where('id=:stage')->bind(':project',$projectId,ParameterType::INTEGER)->bind(':stage',$stageId,ParameterType::INTEGER);
        return $this->database->setQuery($q)->loadObject() ?? throw new \InvalidArgumentException('COM_JOOMLEAGUE_GROUPS_SCOPE_INVALID');
    }

    public function get(int $projectId, int $stageId, int $groupId, bool $publicOnly=false): object
    {
        $groups=$this->all($projectId,$stageId);
        $byId=[];foreach($groups as $group)$byId[(int)$group->id]=$group;
        if(!isset($byId[$groupId]))throw new \InvalidArgumentException('COM_JOOMLEAGUE_GROUPS_SCOPE_INVALID');
        $q=$this->database->getQuery(true)->select('*')->from('#__joomleague_project_group')->where('project_id=:project')->where('stage_id=:stage')->where('id=:group')->bind(':project',$projectId,ParameterType::INTEGER)->bind(':stage',$stageId,ParameterType::INTEGER)->bind(':group',$groupId,ParameterType::INTEGER);
        $group=$this->database->setQuery($q)->loadObject()??throw new \InvalidArgumentException('COM_JOOMLEAGUE_GROUPS_SCOPE_INVALID');
        $seen=[];$cursor=$group;
        while($cursor!==null){
            $id=(int)$cursor->id;
            if(isset($seen[$id]))throw new \InvalidArgumentException('COM_JOOMLEAGUE_GROUPS_PARENT_INVALID');
            $seen[$id]=true;
            if($publicOnly&&(int)$cursor->published!==1)throw new \InvalidArgumentException('COM_JOOMLEAGUE_GROUPS_SCOPE_INVALID');
            $cursor=$cursor->parent_id===null?null:($byId[(int)$cursor->parent_id]??throw new \InvalidArgumentException('COM_JOOMLEAGUE_GROUPS_PARENT_INVALID'));
        }
        return $group;
    }

    public function all(int $projectId,int $stageId,bool $publicOnly=false): array
    {
        $this->stage($projectId,$stageId);
        $q=$this->database->getQuery(true)->select(['id','project_id','stage_id','parent_id','name','short_name','alias','code','picture','match_policy','membership_policy','results_policy','results_membership_policy','published','ordering'])->from('#__joomleague_project_group')->where('project_id=:project')->where('stage_id=:stage')->order('ordering ASC,id ASC')->bind(':project',$projectId,ParameterType::INTEGER)->bind(':stage',$stageId,ParameterType::INTEGER);
        $groups=$this->database->setQuery($q)->loadObjectList();
        if(!$publicOnly)return $groups;
        $byId=[];foreach($groups as $group)$byId[(int)$group->id]=$group;
        return array_values(array_filter($groups,static function(object $group)use($byId):bool{
            $seen=[];
            while($group!==null){$id=(int)$group->id;if(isset($seen[$id])||(int)$group->published!==1)return false;$seen[$id]=true;if($group->parent_id===null)return true;$group=$byId[(int)$group->parent_id]??null;if($group===null)return false;}
            return false;
        }));
    }

    public function eligibleEntries(int $projectId,int $stageId): array
    {
        $stage=$this->stage($projectId,$stageId);$db=$this->database;
        $q=$db->getQuery(true)->select(['entry.id','entry.published','entry.display_name','entry.entry_kind','team.name AS team_name','person.first_name','person.last_name'])->from($db->quoteName('#__joomleague_project_entry','entry'))->leftJoin($db->quoteName('#__joomleague_team','team').' ON team.id=entry.team_id')->leftJoin($db->quoteName('#__joomleague_person','person').' ON person.id=entry.person_id')->where('entry.project_id=:project')->bind(':project',$projectId,ParameterType::INTEGER)->order('entry.ordering ASC,entry.id ASC');
        if($stage->entry_selection_mode==='explicit')$q->innerJoin($db->quoteName('#__joomleague_stage_entry','link').' ON link.entry_id=entry.id AND link.project_id=entry.project_id')->where('link.stage_id=:stage')->bind(':stage',$stageId,ParameterType::INTEGER);
        $entries=$db->setQuery($q)->loadObjectList();
        foreach($entries as $entry)$entry->name=match($entry->entry_kind){'team'=>(string)$entry->team_name,'person'=>trim($entry->first_name.' '.$entry->last_name),default=>(string)$entry->display_name};
        return $entries;
    }

    public function memberIds(int $projectId,int $stageId,int $groupId): array
    {
        $this->get($projectId,$stageId,$groupId);
        $q=$this->database->getQuery(true)->select('entry_id')->from('#__joomleague_group_entry')->where('group_id=:group')->where('project_id=:project')->where('stage_id=:stage')->bind(':group',$groupId,ParameterType::INTEGER)->bind(':project',$projectId,ParameterType::INTEGER)->bind(':stage',$stageId,ParameterType::INTEGER)->order('ordering ASC,entry_id ASC');
        return array_map('intval',$this->database->setQuery($q)->loadColumn());
    }

    /** Descendants contribute membership once; publication controls navigation, not historical membership. */
    public function effectiveMemberIds(int $projectId,int $stageId,int $groupId,bool $publicOnly=false): array
    {
        return $this->selectedMemberIds($projectId,$stageId,$groupId,$publicOnly,false);
    }

    public function resultsMemberIds(int $projectId,int $stageId,int $groupId,bool $publicOnly=false): array
    {
        return $this->selectedMemberIds($projectId,$stageId,$groupId,$publicOnly,true);
    }

    private function selectedMemberIds(int $projectId,int $stageId,int $groupId,bool $publicOnly,bool $results): array
    {
        $selected=$this->get($projectId,$stageId,$groupId,$publicOnly);$groups=$this->all($projectId,$stageId);
        $policy=$results?($selected->results_membership_policy??$selected->membership_policy):$selected->membership_policy;
        $allowed=$results?['direct','include_children','include_descendants']:['direct','include_descendants'];
        if(!in_array($policy,$allowed,true))throw new \InvalidArgumentException('COM_JOOMLEAGUE_GROUPS_INVALID');
        $children=[];foreach($groups as $group)$children[(int)($group->parent_id??0)][]=(int)$group->id;
        $queue=[$groupId];$included=[];
        for($i=0;$i<count($queue);$i++){ $id=$queue[$i];if(isset($included[$id]))throw new \InvalidArgumentException('COM_JOOMLEAGUE_GROUPS_PARENT_INVALID');$included[$id]=true;if($policy==='include_descendants'||($policy==='include_children'&&$id===$groupId))foreach($children[$id]??[]as$child)$queue[]=$child; }
        $q=$this->database->getQuery(true)->select('DISTINCT entry_id')->from('#__joomleague_group_entry')->where('project_id=:project')->where('stage_id=:stage')->whereIn('group_id',array_keys($included),ParameterType::INTEGER)->bind(':project',$projectId,ParameterType::INTEGER)->bind(':stage',$stageId,ParameterType::INTEGER)->order('entry_id ASC');
        $members=array_map('intval',$this->database->setQuery($q)->loadColumn());
        $eligible=array_map(static fn(object $entry):int=>(int)$entry->id,$this->eligibleEntries((int)$projectId,(int)$stageId));
        return array_values(array_intersect($members,$eligible));
    }

    public function save(int $projectId,int $stageId,array $data,int $actorId): int
    {
        if($actorId<0)throw new \InvalidArgumentException('COM_JOOMLEAGUE_GROUPS_INVALID');
        $db=$this->database;$db->transactionStart();
        try{
            (new StandingsFreshnessState($db))->lockProject($projectId);$this->stage($projectId,$stageId);
            $id=$this->id($data['id']??0);$existing=$id?$this->get($projectId,$stageId,$id):null;
            $parent=$this->id($data['parent_id']??0);
            if($parent){
                $byId=[];foreach($this->all($projectId,$stageId)as$node)$byId[(int)$node->id]=$node;
                $cursor=$parent;$seen=[$id=>true];
                while($cursor){if(isset($seen[$cursor])||!isset($byId[$cursor]))throw new \InvalidArgumentException('COM_JOOMLEAGUE_GROUPS_PARENT_INVALID');$seen[$cursor]=true;$cursor=(int)($byId[$cursor]->parent_id??0);}
            }
            $name=$this->text($data['name']??'',255);$code=$this->text($data['code']??'',100);$alias=$this->text($data['alias']??'',255);
            $picture=$this->text($data['picture']??'',1024);$description=$this->text($data['description']??'',65535);
            $shortName=$this->text($data['short_name']??($existing->short_name??''),100);
            $membershipPolicy=$data['membership_policy']??($existing->membership_policy??'include_descendants');
            $resultsPolicy=array_key_exists('results_policy',$data)?$data['results_policy']:($existing->results_policy??null);
            if($resultsPolicy==='')$resultsPolicy=null;
            $resultsMembership=array_key_exists('results_membership_policy',$data)?$data['results_membership_policy']:($existing->results_membership_policy??null);
            if($resultsMembership==='')$resultsMembership=null;
            if(!in_array($resultsMembership,[null,'direct','include_children','include_descendants'],true))throw new \InvalidArgumentException('COM_JOOMLEAGUE_GROUPS_INVALID');
            if(!in_array($membershipPolicy,['direct','include_descendants'],true)||!in_array($resultsPolicy,[null,'within_group','phase_results'],true))throw new \InvalidArgumentException('COM_JOOMLEAGUE_GROUPS_INVALID');
            $policy=$data['match_policy']??'within_group';$published=$data['published']??1;$ordering=$data['ordering']??0;
            if($name===''||preg_match('/^[a-z][a-z0-9_]{0,99}$/D',$code)!==1||!in_array($policy,['within_group','phase_results'],true)||!in_array($published,[0,1,'0','1'],true)||is_bool($ordering)||(!is_int($ordering)&&!is_string($ordering))||filter_var($ordering,FILTER_VALIDATE_INT)===false||(int)$ordering< -2147483648||(int)$ordering>2147483647)throw new \InvalidArgumentException('COM_JOOMLEAGUE_GROUPS_INVALID');
            // PDO may normalize bound integers by reference. Keep domain IDs intact.
            $boundProject=$projectId;$boundStage=$stageId;$boundId=$id;
            $q=$db->getQuery(true)->select('COUNT(*)')->from('#__joomleague_project_group')->where('project_id=:project')->where('stage_id=:stage')->where('code=:code')->where('id<>:id')->bind(':project',$boundProject,ParameterType::INTEGER)->bind(':stage',$boundStage,ParameterType::INTEGER)->bind(':code',$code)->bind(':id',$boundId,ParameterType::INTEGER);
            if((int)$db->setQuery($q)->loadResult())throw new \InvalidArgumentException('COM_JOOMLEAGUE_GROUPS_CODE_DUPLICATE');
            $entryIds=$data['entry_ids']??($id?$this->memberIds($projectId,$stageId,$id):[]);
            if(!is_array($entryIds))throw new \InvalidArgumentException('COM_JOOMLEAGUE_GROUPS_ENTRY_INVALID');
            $members=[];foreach($entryIds as $entry){$entry=$this->id($entry);if(!$entry)throw new \InvalidArgumentException('COM_JOOMLEAGUE_GROUPS_ENTRY_INVALID');$members[$entry]=true;}
            $eligible=array_map(static fn(object $entry):int=>(int)$entry->id,$this->eligibleEntries($projectId,$stageId));
            if(array_diff(array_keys($members),$eligible))throw new \InvalidArgumentException('COM_JOOMLEAGUE_GROUPS_ENTRY_INVALID');
            $row=(object)['id'=>$id,'project_id'=>$projectId,'stage_id'=>$stageId,'parent_id'=>$parent?:null,'name'=>$name,'short_name'=>$shortName,'code'=>$code,'alias'=>$alias!==''?$alias:OutputFilter::stringURLSafe($name),'picture'=>$picture,'description'=>$description,'match_policy'=>$policy,'membership_policy'=>$membershipPolicy,'results_policy'=>$resultsPolicy,'results_membership_policy'=>$resultsMembership,'published'=>(int)$published,'ordering'=>(int)$ordering,'modified'=>gmdate('Y-m-d H:i:s'),'modified_by'=>$actorId];
            if($existing)$db->updateObject('#__joomleague_project_group',$row,'id',true);else{unset($row->id);$row->uuid=UuidFactory::v4();$row->created_by=$actorId;$db->insertObject('#__joomleague_project_group',$row,'id');$id=(int)$row->id;}
            $boundGroupId=$id;
            $q=$db->getQuery(true)->delete('#__joomleague_group_entry')->where('group_id=:group')->bind(':group',$boundGroupId,ParameterType::INTEGER);$db->setQuery($q)->execute();
            foreach(array_keys($members)as$order=>$entry){$link=(object)['group_id'=>$id,'project_id'=>$projectId,'stage_id'=>$stageId,'entry_id'=>$entry,'ordering'=>$order];$db->insertObject('#__joomleague_group_entry',$link);}
            $q=$db->getQuery(true)->update('#__joomleague_standing_freshness')->set('is_dirty=1')->where('project_id=:project')->where('stage_key=:stage')->where('group_key>0')->bind(':project',$projectId,ParameterType::INTEGER)->bind(':stage',$stageId,ParameterType::INTEGER);$db->setQuery($q)->execute();
            $db->transactionCommit();return (int)$id;
        }catch(\Throwable $error){try{$db->transactionRollback();}catch(\Throwable){}throw $error;}
    }

    private function id(mixed $value): int
    {
        if(is_bool($value)||(!is_int($value)&&!is_string($value))||!preg_match('/^[0-9]{1,19}$/D',(string)$value)||filter_var($value,FILTER_VALIDATE_INT)===false||(int)$value<0)throw new \InvalidArgumentException('COM_JOOMLEAGUE_GROUPS_INVALID');
        return(int)$value;
    }
    private function text(mixed $value,int $max): string
    {
        if(!is_string($value)||strlen($value)>$max||str_contains($value,"\0"))throw new \InvalidArgumentException('COM_JOOMLEAGUE_GROUPS_INVALID');
        return trim($value);
    }
}
