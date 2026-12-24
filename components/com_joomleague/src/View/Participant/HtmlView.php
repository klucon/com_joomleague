<?php

declare(strict_types=1);

/**
 * @package     Joomleague.Site
 * @subpackage  com_joomleague
 *
 * @copyright   (C) 2026 Ondrej Klucka (https://klucon.cz). All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomleague\Component\Joomleague\Site\View\Participant;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomleague\Component\Joomleague\Site\Service\ProjectTemplateProvider;
use Joomleague\Component\Joomleague\Site\Service\PublicViewGuard;
use Joomleague\Component\Joomleague\Site\Service\SeoMetadata;

final class HtmlView extends BaseHtmlView
{
	/** @var array<string,mixed> */
	public array $participant = [];
	/** @var array<string,mixed> */
	public array $templateConfig = [];

	public function display($tpl = null): void
	{
		$this->participant = $this->getModel()->getParticipant();
		PublicViewGuard::requireItem($this->participant, 'participant');
		foreach ($this->participant['members'] ?? [] as $member) {
			if (($member->statuses ?? []) !== []) {
				$this->getDocument()->getWebAssetManager()->registerAndUseStyle('com_joomleague.member-status-icons', 'system/joomla-fontawesome.min.css');
				break;
			}
		}
		if (isset($this->participant['participant'])) {
			$item = $this->participant['participant'];
			\Joomleague\Component\Joomleague\Site\Service\MediaResolver::participant($item);
			$item->club_logo = \Joomleague\Component\Joomleague\Site\Service\MediaResolver::image('', $item->club_logo ?? null);
			foreach (['project_entry_picture', 'club_logo_small', 'club_logo_middle', 'club_logo_big'] as $field) {
				$item->$field = \Joomleague\Component\Joomleague\Site\Service\MediaResolver::image('', $item->$field ?? null);
			}
			foreach ($this->participant['members'] as $member) $member->picture = \Joomleague\Component\Joomleague\Site\Service\MediaResolver::image('person', $member->picture);
			$provider = new ProjectTemplateProvider(Factory::getContainer()->get(DatabaseInterface::class));
			$projectId = (int) $this->participant['participant']->project_id;
			$this->templateConfig = $provider->supports($projectId, 'participant') ? $provider->resolve($projectId, 'participant') : [];
			$this->participant['number_image'] = ($this->templateConfig['use_participant_number_image'] ?? false)
				? \Joomleague\Component\Joomleague\Site\Service\MediaResolver::image('', $this->templateConfig['participant_number_image'] ?? '') : '';
		}
		$title = isset($this->participant['participant'])
			? \Joomleague\Component\Joomleague\Site\Service\RosterPresentation::title($this->participant['participant'], $this->templateConfig['roster_title_format'] ?? 'participant', $this->templateConfig['roster_show_team_short_name'] ?? false, $this->templateConfig['roster_show_group_in_title'] ?? false)
			: Text::_('COM_JOOMLEAGUE_PARTICIPANT_VIEW_TITLE');
		$item = $this->participant['participant'];
		(new SeoMetadata())->applyView($this->getDocument(), 'participant', [
			'project_id' => (int) $item->project_id,
			'entry_id' => (int) $item->id,
			'stage_id' => (int) ($this->participant['stage_id'] ?? 0),
			'group_id' => (int) ($this->participant['group']->id ?? 0),
		], $title, Text::sprintf('COM_JOOMLEAGUE_SEO_ENTITY_DESCRIPTION', Text::_('COM_JOOMLEAGUE_PARTICIPANT_VIEW_TITLE'), $title));
		parent::display($tpl);
	}
}
