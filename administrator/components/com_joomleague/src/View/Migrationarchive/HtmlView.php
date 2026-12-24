<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Administrator\View\Migrationarchive;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

final class HtmlView extends BaseHtmlView
{
	public string $tab = 'open';
	/** @var list<object> */
	public array $issues = [];
	/** @var array<string, int> */
	public array $issueCounts = [];
	/** @var array{items: list<object>, total: int} */
	public array $records = ['items' => [], 'total' => 0];
	/** @var array{tables: array<string, int>, reasons: array<string, int>} */
	public array $facets = ['tables' => [], 'reasons' => []];
	/** @var array{table: string, reason: string, search: string, start: int} */
	public array $filters = ['table' => '', 'reason' => '', 'search' => '', 'start' => 0];
	public bool $canResolve = false;

	public function display($tpl = null): void
	{
		$app = Factory::getApplication();
		$user = $app->getIdentity();

		if (!$user->authorise('core.manage', 'com_joomleague')) {
			throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		$input = $app->getInput();
		$tab = $input->getCmd('tab', 'open');
		$this->tab = in_array($tab, ['open', 'resolved', 'records'], true) ? $tab : 'open';
		$this->canResolve = $user->authorise('core.edit', 'com_joomleague');
		$model = $this->getModel();
		$this->issueCounts = $model->getIssueCounts();

		if ($this->tab === 'records') {
			$this->filters = [
				'table' => mb_substr($input->getString('source_table', ''), 0, 191),
				'reason' => mb_substr($input->getString('reason', ''), 0, 191),
				'search' => mb_substr(trim($input->getString('search', '')), 0, 200),
				'start' => max(0, $input->getInt('limitstart', 0)),
			];
			$this->facets = $model->getFacets();
			$this->records = $model->getRecords($this->filters['table'], $this->filters['reason'], $this->filters['search'], $this->filters['start']);
		} else {
			$this->issues = $model->getIssues($this->tab);
		}

		ToolbarHelper::title(Text::_('COM_JOOMLEAGUE_MIGRATIONARCHIVE_TITLE'), 'archive');
		ToolbarHelper::link('index.php?option=com_joomleague&view=migrations', 'JTOOLBAR_CLOSE', 'cancel');
		parent::display($tpl);
	}
}
