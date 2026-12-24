<?php
declare(strict_types=1);
namespace Joomleague\Component\Joomleague\Site\View\Standingprogression;
defined('_JEXEC') or die;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\Database\DatabaseInterface;
use Joomleague\Component\Joomleague\Administrator\Service\StandingsZoneRanges;
use Joomleague\Component\Joomleague\Site\Service\ProjectTemplateProvider;
use Joomleague\Component\Joomleague\Site\Service\PublicViewGuard;
use Joomleague\Component\Joomleague\Site\Service\SeoMetadata;
final class HtmlView extends BaseHtmlView
{
	/** @var array<string,mixed> */ public array $progression = [];
	public array $chartConfig = [];
	public array $zones = [];
	public function display($tpl = null): void
	{
		$this->progression = $this->getModel()->getProgression();
		PublicViewGuard::requireItem($this->progression, 'project');
		$project = $this->progression['project'];
		$provider = new ProjectTemplateProvider(Factory::getContainer()->get(DatabaseInterface::class));
		$id = (int) $project->id;
		$scope = $provider->supports($id, 'ranking') ? 'ranking' : ($provider->supports($id, 'race_results') ? 'race_results' : null);
		if ($scope !== null) {
			$this->chartConfig = $provider->resolve($id, 'progression');
			if ($this->chartConfig['show_chart'] || $this->chartConfig['show_zone_legend']) {
				$this->zones = StandingsZoneRanges::parse((string) ($provider->resolve($id, $scope)['position_zones'] ?? ''));
			}
		}
		$title = Text::sprintf('COM_JOOMLEAGUE_PROGRESSION_PAGE_TITLE', $project->name);
		$input = Factory::getApplication()->getInput();
		(new SeoMetadata())->applyView($this->getDocument(), 'standingprogression', ['project_id' => (int) $project->id, 'stage_id' => $input->getInt('stage_id', 0),
			'group_id' => $this->progression['group_id'], 'entry_id' => $this->progression['entry_id'], 'scope' => $input->getCmd('scope', '')], $title,
			Text::sprintf('COM_JOOMLEAGUE_SEO_PROJECT_DESCRIPTION', Text::_('COM_JOOMLEAGUE_PROGRESSION_VIEW_TITLE'), $project->name));
		parent::display($tpl);
	}
}
