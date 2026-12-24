<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\View\Personnel;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomleague\Component\Joomleague\Site\Service\ProjectTemplateProvider;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomleague\Component\Joomleague\Site\Service\PublicViewGuard;
use Joomleague\Component\Joomleague\Site\Service\SeoMetadata;

final class HtmlView extends BaseHtmlView
{
	/** @var array<string,mixed> */
	public array $personnel = [];
	public array $directory = [];

	public function display($tpl = null): void
	{
		$this->personnel = $this->getModel()->getPersonnel();
		PublicViewGuard::requireItem($this->personnel, 'project');
		$db = Factory::getContainer()->get(DatabaseInterface::class);
		$provider = new ProjectTemplateProvider($db);
		$this->directory = $provider->resolve((int) $this->personnel['project']->id, 'personnel');
		if (($this->directory['show_officials'] ?? true) && ($this->directory['show_official_birth_year'] ?? false)) {
			$officials = $this->personnel['groups']['adjudicator'] ?? [];
			$ids = array_unique(array_map(static fn ($person) => (int) $person->person_id, $officials));
			$policies = $provider->forPeople($ids);
			$mode = \Joomla\CMS\Component\ComponentHelper::getParams('com_joomleague')->get('public_person_birth_mode', 'full');
			$years = [];
			foreach (array_chunk($ids, 100) as $chunk) {
				$query = $db->getQuery(true)->select(['person.id', 'person.birth_date'])
					->from('#__joomleague_person AS person')->where('person.published = 1')
					->where(\Joomleague\Component\Joomleague\Site\Service\PublicAccess::condition($db, 'person'))
					->whereIn('person.id', $chunk, \Joomla\Database\ParameterType::INTEGER);
				foreach ($db->setQuery($query)->loadObjectList() as $row) {
					$years[$row->id] = \Joomleague\Component\Joomleague\Site\Service\DirectoryPresentation::birthYear(
						$row, $mode, $policies[$row->id] ?? []);
				}
			}
			foreach ($officials as $person) $person->birth_year = $years[$person->person_id] ?? null;
		}
		foreach ($this->personnel['groups'] as $people) foreach ($people as $person) $person->picture = \Joomleague\Component\Joomleague\Site\Service\MediaResolver::image('person', $person->picture);
		$title = isset($this->personnel['project'])
			? Text::sprintf('COM_JOOMLEAGUE_PERSONNEL_PAGE_TITLE', $this->personnel['project']->name)
			: Text::_('COM_JOOMLEAGUE_PERSONNEL_VIEW_TITLE');
		$project = $this->personnel['project'];
		(new SeoMetadata())->applyView($this->getDocument(), 'personnel', ['project_id' => (int) $project->id], $title, Text::sprintf('COM_JOOMLEAGUE_SEO_PROJECT_DESCRIPTION', Text::_('COM_JOOMLEAGUE_PERSONNEL_VIEW_TITLE'), $project->name));
		parent::display($tpl);
	}
}
