<?php
declare(strict_types=1);
namespace Joomleague\Component\Joomleague\Site\Model;
defined('_JEXEC') or die;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\DatabaseInterface;
use Joomleague\Component\Joomleague\Domain\Service\VenueSummaryReader;
use Joomleague\Component\Joomleague\Site\Service\ProjectTemplateProvider;
use Joomleague\Component\Joomleague\Site\Service\PublicAccess;
final class VenueModel extends BaseDatabaseModel
{
	protected function populateState($ordering=null,$direction=null):void{$input=Factory::getApplication()->getInput();$this->setState('venue_id',$input->getInt('venue_id',0));$this->setState('template_project_id',$input->getInt('project_id',0));}
	/** @return array<string,mixed> */
	public function getVenue():array
	{
		$app=Factory::getApplication();$app->bootComponent('com_joomleague');$db=Factory::getContainer()->get(DatabaseInterface::class);
		$d=(new VenueSummaryReader($db))->read((int)$this->getState('venue_id'),$app->getIdentity()->getAuthorisedViewLevels());
		if(isset($d['error'])){$d['error']=$d['error']==='venue_required'?'COM_JOOMLEAGUE_VENUE_NOT_CONFIGURED':'COM_JOOMLEAGUE_VENUE_UNAVAILABLE';return$d;}
		// Venue page options from the project the visitor came from; the template defaults apply without one.
		$projectId=(int)$this->getState('template_project_id');
		if($projectId>0&&!PublicAccess::projectAllowed($db,$projectId))$projectId=0;
		$provider=new ProjectTemplateProvider($db);
		$d['template_project_id']=$projectId;
		$d['presentation']=$projectId>0?$provider->resolve($projectId,'venue'):$provider->definitionDefaults('venue');
		return$d;
	}
}
