<?php
declare(strict_types=1);
namespace Joomleague\Component\Joomleague\Site\Model;
defined('_JEXEC') or die;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\DatabaseInterface;
use Joomleague\Component\Joomleague\Domain\Service\ClubSummaryReader;
use Joomleague\Component\Joomleague\Site\Service\ProjectTemplateProvider;
use Joomleague\Component\Joomleague\Site\Service\PublicAccess;
final class ClubModel extends BaseDatabaseModel
{
	protected function populateState($ordering=null,$direction=null):void{$input=Factory::getApplication()->getInput();$this->setState('club_id',$input->getInt('club_id',0));$this->setState('template_project_id',$input->getInt('project_id',0));}
	/** @return array<string,mixed> */
	public function getClub():array{$app=Factory::getApplication();$app->bootComponent('com_joomleague');$db=Factory::getContainer()->get(DatabaseInterface::class);$data=(new ClubSummaryReader($db))->read((int)$this->getState('club_id'),$app->getIdentity()->getAuthorisedViewLevels());if(isset($data['error'])){$data['error']=$data['error']==='club_required'?'COM_JOOMLEAGUE_CLUB_NOT_CONFIGURED':'COM_JOOMLEAGUE_CLUB_UNAVAILABLE';return$data;}$data['template_project_id']=(int)$this->getState('template_project_id');$data['presentation']=$this->presentation($db,$data['template_project_id']);return$data;}

	/**
	 * Club page options from the project the visitor came from; the template defaults apply without one.
	 *
	 * @return array<string,mixed>
	 */
	private function presentation(DatabaseInterface $db,int $projectId):array
	{
		$provider=new ProjectTemplateProvider($db);
		if($projectId>0&&PublicAccess::projectAllowed($db,$projectId))return$provider->resolve($projectId,'club');
		return$provider->definitionDefaults('club');
	}
}
