<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\View\Eventreport;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomleague\Component\Joomleague\Site\Service\EventSchemaBuilder;
use Joomleague\Component\Joomleague\Site\Service\ProjectTemplateProvider;
use Joomleague\Component\Joomleague\Site\Service\SeoMetadata;
use Joomleague\Component\Joomleague\Site\Service\PublicViewGuard;

class HtmlView extends BaseHtmlView
{
	/** @var array<string,mixed> */
	public array $programItem = [];
	/** @var array<string,mixed> */
	public array $templateConfig = [];
	public array $overallConfig = [];

	public function display($tpl = null): void
	{
		$this->programItem = $this->getModel()->getItem();
		PublicViewGuard::requireItem($this->programItem, 'item');
		$this->getDocument()->getWebAssetManager()->registerAndUseStyle('com_joomleague.event-icons', 'system/joomla-fontawesome.min.css');
		$title = Text::_('COM_JOOMLEAGUE_EVENTREPORT_VIEW_TITLE');
		if (isset($this->programItem['item'], $this->programItem['participants'])) {
			$provider = new ProjectTemplateProvider(Factory::getContainer()->get(DatabaseInterface::class));
			$projectId = (int) $this->programItem['item']->project_id;
			$this->overallConfig = $provider->resolve($projectId, 'overall');
			$this->templateConfig = $provider->supports($projectId, 'eventreport') ? $provider->resolve($projectId, 'eventreport') : [];
			if ($this->templateConfig['show_timeline'] ?? true) {
				$this->getDocument()->getWebAssetManager()->useStyle('com_joomleague.event-timeline');
			}
			$names = array_values(array_filter(array_map(static fn (object $participant): string => trim((string) ($participant->name ?? '')), $this->programItem['participants'])));
			$eventName = count($names) >= 2 && count($names) <= 4 ? implode(' - ', $names) : (string) $this->programItem['item']->round_name;
			$context = (string) ($this->programItem['item']->round_name ?: $this->programItem['item']->scheduled_start ?: $this->programItem['item']->id);
			if ($this->programItem['item']->scheduled_start) {
				$context .= ' - ' . Factory::getDate($this->programItem['item']->scheduled_start, 'UTC')->format('Y-m-d');
			}
			$title = Text::sprintf('COM_JOOMLEAGUE_EVENTREPORT_PAGE_TITLE', $eventName, $context, $this->programItem['item']->project_name);
			$eventUrl = Route::_('index.php?option=com_joomleague&view=eventreport&event_id=' . (int) $this->programItem['item']->id, false, Route::TLS_IGNORE, true);
			// Optional current team names (JL3 names: full, middle, short); stored snapshot names are never changed.
			$teamLabels = (new \Joomleague\Component\Joomleague\Site\Service\StandingsParticipantLabels(Factory::getContainer()->get(DatabaseInterface::class)))->labels($projectId,
				array_map(static fn (object $participant): object => (object) ['project_entry_id' => (int) ($participant->entry_id ?? 0), 'entry_name_snapshot' => (string) $participant->name], $this->programItem['participants']),
				(string) ($this->templateConfig['participant_name_format'] ?? 'snapshot'));
			foreach ($this->programItem['participants'] as $participant) {
				if (isset($teamLabels[(int) ($participant->entry_id ?? 0)])) $participant->name = $teamLabels[(int) $participant->entry_id];
			}
			// Person name format of the report (JL3 name_format); the default keeps first and last name.
			$nameFormat = (string) ($this->templateConfig['person_name_format'] ?? 'first_last');
			if ($nameFormat !== 'first_last') {
				$format = static fn (?string $first, ?string $last, ?string $nick): string => \Joomleague\Component\Joomleague\Site\Service\RosterMemberName::format(
					(object) ['first_name' => $first, 'last_name' => $last, 'nickname' => $nick], $nameFormat);
				foreach ($this->programItem['lineup'] ?? [] as $member) {
					if ((int) ($member->person_id ?? 0) > 0) $member->name = $format($member->first_name, $member->last_name, $member->nickname ?? null) ?: $member->name;
				}
				foreach ($this->programItem['substitutions'] ?? [] as $change) {
					$change->outgoing_name = $format($change->outgoing_first_name, $change->outgoing_last_name, $change->outgoing_nickname ?? null) ?: $change->outgoing_name;
					if ($change->incoming_public_id) $change->incoming_name = $format($change->incoming_first_name, $change->incoming_last_name, $change->incoming_nickname ?? null) ?: $change->incoming_name;
				}
				// Events keep their recorded name snapshot unless the person is public and a format is chosen.
				foreach ($this->programItem['events'] ?? [] as $record) {
					foreach (['primary', 'secondary'] as $side) {
						if ((int) ($record->{$side . '_public_person_id'} ?? 0) > 0) {
							$record->{$side . '_name_snapshot'} = $format($record->{$side . '_first_name'}, $record->{$side . '_last_name'}, $record->{$side . '_nickname'}) ?: $record->{$side . '_name_snapshot'};
						}
					}
				}
			}
			foreach ($this->programItem['lineup'] ?? [] as $member) {
				$option = $member->member_person_type === 'staff' ? 'show_staff_member_pictures' : 'show_participant_member_pictures';
				$member->report_picture = ($this->templateConfig[$option] ?? false)
					? \Joomleague\Component\Joomleague\Site\Service\MediaResolver::image('person', $member->report_picture ?? null) : '';
			}
			foreach ($this->programItem['participants'] as $participant) {
				$participant->report_club_mark = ($this->templateConfig['show_report_club_mark'] ?? false)
					? \Joomleague\Component\Joomleague\Site\Service\MediaResolver::image('', $participant->report_club_mark ?? null) : '';
				if ((int) ($participant->team_id ?? 0) > 0) {
					$participant->schema_url = Route::_('index.php?option=com_joomleague&view=team&team_id=' . (int) $participant->team_id, false, Route::TLS_IGNORE, true);
				} elseif ((int) ($participant->person_id ?? 0) > 0) {
					$participant->schema_url = Route::_('index.php?option=com_joomleague&view=person&person_id=' . (int) $participant->person_id, false, Route::TLS_IGNORE, true);
				}
			}
			if ((int) ($this->programItem['item']->venue_id ?? 0) > 0) {
				$this->programItem['item']->venue_url = Route::_('index.php?option=com_joomleague&view=venue&venue_id=' . (int) $this->programItem['item']->venue_id, false, Route::TLS_IGNORE, true);
			}
			$seo = new SeoMetadata();
			$description = trim((string) ($this->programItem['item']->description ?? ''));
			if ($description === '') {
				$description = Text::sprintf('COM_JOOMLEAGUE_EVENTREPORT_META_DESCRIPTION', $eventName, $this->programItem['item']->project_name, $context);
			}
			$seo->apply($this->getDocument(), $title, $eventUrl, $description);
			$schema = ($this->templateConfig['show_schema_org'] ?? true) ? (new EventSchemaBuilder())->build($this->programItem, $eventUrl) : [];
			$seo->addStructuredData($this->getDocument(), $schema);
		} else {
			$this->getDocument()->setTitle($title);
		}
		parent::display($tpl);
	}
}
