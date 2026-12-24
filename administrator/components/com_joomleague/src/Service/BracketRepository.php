<?php
declare(strict_types=1);
namespace Joomleague\Component\Joomleague\Administrator\Service;
defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/** Explicit binary slot graph. Match scores remain in the existing match tables. */
final class BracketRepository
{
    public function __construct(private readonly DatabaseInterface $db) {}

    public function graph(int $id): array
    {
        if ($id < 1) throw new \InvalidArgumentException('COM_JOOMLEAGUE_BRACKET_UNAVAILABLE');
        $q=$this->db->getQuery(true)->select('*')->from('#__joomleague_project_bracket')->where('id=:id')->bind(':id',$id,ParameterType::INTEGER);
        $bracket=$this->db->setQuery($q)->loadObject()??throw new \InvalidArgumentException('COM_JOOMLEAGUE_BRACKET_UNAVAILABLE');
        $q=$this->db->getQuery(true)->select('*')->from('#__joomleague_bracket_node')->where('bracket_id=:id')->bind(':id',$id,ParameterType::INTEGER)->order('position ASC');
        $nodes=$this->db->setQuery($q,0,20001)->loadObjectList();
        if(count($nodes)>20000)throw new \LengthException('COM_JOOMLEAGUE_BRACKET_UNAVAILABLE');
        $positions=[];
        foreach($nodes as $node){
            $position=(int)$node->position;
            if((int)$node->id<1||$position<1||strlen(decbin($position))-1>(int)$bracket->depth)throw new \InvalidArgumentException('COM_JOOMLEAGUE_BRACKET_UNAVAILABLE');
            $positions[$position]=$node;
        }
        foreach($positions as $position=>$node){
            if($position>1&&!isset($positions[intdiv($position,2)]))throw new \InvalidArgumentException('COM_JOOMLEAGUE_BRACKET_UNAVAILABLE');
            $node->parent_id=$position>1?(int)$positions[intdiv($position,2)]->id:null;
        }
        $q=$this->db->getQuery(true)->select('link.*')->from($this->db->quoteName('#__joomleague_bracket_match','link'))
            ->innerJoin($this->db->quoteName('#__joomleague_project_match','item').' ON item.id=link.match_id')
            ->where('link.bracket_id=:id')->where('item.stage_id<>link.stage_id')->bind(':id',$id,ParameterType::INTEGER);
        if($this->db->setQuery($q,0,1)->loadResult()!==null)throw new \InvalidArgumentException('COM_JOOMLEAGUE_BRACKET_UNAVAILABLE');
        $q=$this->db->getQuery(true)->select('*')->from('#__joomleague_bracket_match')->where('bracket_id=:id')->bind(':id',$id,ParameterType::INTEGER)->order('id ASC');
        $links=$this->db->setQuery($q,0,100001)->loadObjectList();
        if(count($links)>100000)throw new \LengthException('COM_JOOMLEAGUE_BRACKET_UNAVAILABLE');
        foreach($links as$link)if((int)$link->id<1)throw new \InvalidArgumentException('COM_JOOMLEAGUE_BRACKET_UNAVAILABLE');
        return compact('bracket','nodes','links');
    }
}
