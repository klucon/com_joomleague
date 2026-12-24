<?php

declare(strict_types=1);

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomleague\Component\Joomleague\Domain\Service\ProgrammeReader;
use Joomleague\Component\Joomleague\Domain\Service\PublicHtmlSanitizer;
use Joomleague\Component\Joomleague\Site\Service\EventReportScoreVisibility;
use Joomleague\Component\Joomleague\Site\Service\PairedScoreSeparator;

defined('_JEXEC') or die;

/** @var Joomleague\Component\Joomleague\Site\View\Eventreport\HtmlView $this */
$data = $this->programItem;
$config = $this->templateConfig;
$timeFormat = $this->overallConfig['time_format'];
$scoreSeparator = PairedScoreSeparator::symbol($this->overallConfig['paired_score_separator'] ?? null);
$valueTypes = ['result' => ''];
$profile = json_decode((string) ($data['item']->profile_payload_json ?? '{}'), true) ?: [];
$eventIcon = static fn (string $code): string => \Joomleague\Component\Joomleague\Site\Service\EventPresentationIcon::forEvent($profile, $code);
$valueTypes['result'] = (string) ($profile['match']['score']['value_type'] ?? '');
foreach ($profile['match']['score']['segment_types'] ?? [] as $type) $valueTypes[$type['code']] = (string) ($type['value_type'] ?? '');
$formatNumber = static fn ($value): string => \Joomleague\Component\Joomleague\Domain\Service\DecimalDisplayFormatter::format($value);

$formatValue = static function (object $value, string $level = 'result') use ($formatNumber, $valueTypes): string {
	if ($value->numeric_value !== null) {
		return ($valueTypes[$level] ?? '') === 'duration'
			? \Joomleague\Component\Joomleague\Administrator\Service\MatchResultDuration::format((string) $value->numeric_value)
			: $formatNumber($value->numeric_value);
	}
	if ($value->text_value !== null && $value->text_value !== '') return (string) $value->text_value;
	if ($value->status_code !== null && $value->status_code !== '') return Text::_('COM_JOOMLEAGUE_RESULT_CODE_' . strtoupper((string) $value->status_code));
	return $value->result_rank !== null ? '#' . (int) $value->result_rank : Text::_('JNONE');
};

$statusLabel = static function (?string $status): string {
	$key = match ($status) {
		'scheduled' => 'COM_JOOMLEAGUE_EVENTREPORT_STATUS_SCHEDULED',
		'in_progress' => 'COM_JOOMLEAGUE_EVENTREPORT_STATUS_IN_PROGRESS',
		'finished', 'final', 'completed' => 'COM_JOOMLEAGUE_EVENTREPORT_STATUS_FINISHED',
		'postponed' => 'COM_JOOMLEAGUE_EVENTREPORT_STATUS_POSTPONED',
		'cancelled' => 'COM_JOOMLEAGUE_EVENTREPORT_STATUS_CANCELLED',
		'abandoned' => 'COM_JOOMLEAGUE_EVENTREPORT_STATUS_ABANDONED',
		default => 'COM_JOOMLEAGUE_EVENTREPORT_STATUS_UNKNOWN',
	};

	return Text::_($key);
};
$participantStatusLabel = static function (string $status) use ($statusLabel): string {
	if (in_array($status, ['scheduled', 'in_progress', 'finished', 'final', 'completed', 'postponed', 'cancelled', 'abandoned'], true)) {
		return $statusLabel($status);
	}
	$key = 'COM_JOOMLEAGUE_RESULT_CODE_' . strtoupper($status);
	$label = Text::_($key);
	return $label !== $key ? $label : Text::_('COM_JOOMLEAGUE_EVENTREPORT_STATUS_UNKNOWN');
};
$formatClock = static fn (mixed $value, ?string $unit): string => \Joomleague\Component\Joomleague\Domain\Service\EventClockFormatter::format($value, $unit, (string) ($config['event_clock_format'] ?? 'unit_value'));

$segmentLabel = static function (object $segment): string {
	$key = (string) ($segment->name_key ?? '');
	if (($segment->metadata['legacy_phase_aggregate'] ?? false) === true && $segment->level_code !== 'shootout') {
		$label = $key !== '' ? Text::_($key) : ucwords(str_replace('_', ' ', (string) $segment->level_code));
		return $label . ' (' . Text::_('COM_JOOMLEAGUE_STANDINGS_SCOPE_TOTAL') . ')';
	}
	if ($key !== '' && Factory::getApplication()->getLanguage()->hasKey($key)) {
		return Text::_($key);
	}

	return ucwords(str_replace('_', ' ', (string) $segment->level_code));
};
$sectionOrders = [
	'standard' => ['lineup' => 1, 'substitutions' => 2, 'events' => 3, 'statistics' => 4, 'officials' => 5],
	'activity_first' => ['events' => 1, 'substitutions' => 2, 'lineup' => 3, 'statistics' => 4, 'officials' => 5],
	'statistics_first' => ['statistics' => 1, 'events' => 2, 'lineup' => 3, 'substitutions' => 4, 'officials' => 5],
];
$sectionOrderCode = (string) ($config['section_order'] ?? 'standard');
$sectionOrder = $sectionOrders[$sectionOrderCode] ?? $sectionOrders['standard'];
?>
<div class="com-joomleague-eventreport">
	<?php if (isset($data['error'])) : ?>
		<div class="alert alert-warning"><?php echo Text::_($data['error']); ?></div>
	<?php else : ?>
		<?php
		$item = $data['item'];
		echo \Joomla\CMS\Layout\LayoutHelper::render('joomleague.projectheading', ['project' => (object) ['id' => $item->project_id, 'name' => $item->project_name], 'view' => 'eventreport', 'event_id' => (int) $item->id], JPATH_ROOT . '/components/com_joomleague/layouts');
		$participants = $data['participants'];
		$eventLinkParticipantIds = [];
		$siteClubId = (int) \Joomla\CMS\Component\ComponentHelper::getParams('com_joomleague')->get('site_club_id', 0);
		foreach ($participants as $participant) {
			if (\Joomleague\Component\Joomleague\Domain\Service\MatchDetailVisibility::allows(['match_detail_scope' => 'favorites'], [$participant], $siteClubId)) {
				$eventLinkParticipantIds[(int) $participant->id] = true;
			}
		}
		$participantLabels = [];
		foreach ($participants as $participant) $participantLabels[(int) $participant->id] = (string) $participant->name;
		$eventsByType = [];
		foreach ($data['events'] as $event) $eventsByType[(string) $event->event_code][] = $event;
		$reportPicture = static function (?string $src, string $prefix) use ($config): string {
			if (!$src) return '';
			$attrs = '';
			foreach (['width', 'height'] as $axis) {
				$size = (int) ($config[$prefix . '_picture_' . $axis] ?? 0);
				if ($size > 0) $attrs .= ' ' . $axis . '="' . $size . '"';
			}
			return '<img loading="lazy" class="me-2 mw-100 object-fit-contain" alt="" src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '"' . $attrs . '>';
		};
		$reportPerson = static function (string $name, int $id, bool $link): string {
			$label = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
			if (!$link || $id <= 0) return $label;
			return '<a href="' . Route::_('index.php?option=com_joomleague&view=person&person_id=' . $id . '&project_id=' . (int) $item->project_id) . '">' . $label . '</a>';
		};
		$eventsLayout = in_array($config['events_layout'] ?? '', ['list', 'tabs', 'ticker'], true) ? $config['events_layout'] : 'list';
		$tickerGroups = \Joomleague\Component\Joomleague\Site\Service\EventReportTimeline::groups($data['events'], ($config['ticker_include_changes'] ?? true) ? $data['substitutions'] : [], ($config['event_order'] ?? 'ascending') === 'descending');
		$eventsTabSet = 'jl-report-events-' . (int) $item->id;
		$timelineGroups = \Joomleague\Component\Joomleague\Site\Service\EventReportTimeline::groups($data['events'], $data['substitutions']);
		$timelineLayout = in_array($config['timeline_layout'] ?? '', ['vertical', 'compact'], true) ? $config['timeline_layout'] : 'vertical';
		$participantNames = array_map(static fn (object $participant): string => (string) $participant->name, $participants);
		$showResult = $config['show_result'] ?? true;
		$visibleSegments = EventReportScoreVisibility::segments($data['segments'], $config);
		$data['valuesBySegment'] = EventReportScoreVisibility::displayValues(
			$visibleSegments,
			$data['valuesBySegment'],
			($config['period_score_basis'] ?? 'increments') === 'running'
		);
		$reportTitle = count($participantNames) >= 2 && count($participantNames) <= 4
			? implode(' – ', $participantNames)
			: (string) ($item->round_name ?: $item->project_name);
		$rootSegment = null;
		foreach ($visibleSegments as $segment) {
			if ($segment->parent_id === null) {
				$rootSegment = $segment;
				break;
			}
		}
		$lineupByParticipant = [];
		$visibleLineupCount = 0;
		foreach ($data['lineup'] as $member) {
			$group = $member->member_person_type === 'staff' ? 'staff' : 'players';
			if (($group === 'staff' && !($config['show_staff'] ?? true))
				|| ($group === 'players' && !($config['show_lineups'] ?? true))) {
				continue;
			}
			$lineupByParticipant[(int) $member->match_participant_id][$group][] = $member;
			$visibleLineupCount++;
		}
		if ($visibleLineupCount === 0) {
			$data['lineup'] = [];
		}
		$changesByParticipant = [];
		foreach ($data['substitutions'] as $change) {
			$changesByParticipant[(int) $change->match_participant_id][] = $change;
		}
		$comparisonStatistics = [];
		$otherStatistics = [];
		$comparisonParticipantIds = count($participants) === 2
			? array_map(static fn (object $participant): int => (int) $participant->id, $participants)
			: [];
		foreach ($data['statistics'] as $statistic) {
			$participantId = (int) $statistic->match_participant_id;
			$isParticipantTotal = $comparisonParticipantIds !== []
				&& (string) $statistic->target_kind === 'participant'
				&& $statistic->person_id === null
				&& $statistic->lineup_member_id === null
				&& (int) $statistic->segment_key === 0
				&& in_array($participantId, $comparisonParticipantIds, true);

			if (!$isParticipantTotal) {
				$otherStatistics[] = $statistic;
				continue;
			}

			$code = (string) $statistic->statistic_code;
			$comparisonStatistics[$code] ??= [
				'name_key' => (string) $statistic->statistic_name_key,
				'values' => [],
			];
			$comparisonStatistics[$code]['values'][$participantId] = $statistic;
		}
		$timezone = (string) ($item->timezone ?: $item->project_timezone ?: Factory::getApplication()->get('offset', 'UTC'));
		$showDetails = $config['show_details'] ?? true;
		$showDate = $config['show_date'] ?? true;
		$showTime = $config['show_time'] ?? true;
		$meetingTime = ($config['show_meeting_time'] ?? true) ? ProgrammeReader::meetingTime($item->meeting_time ?? null) : null;
		$date = null;
		if ($showDetails && ($showDate || $showTime) && $item->scheduled_start) {
			try {
				$date = Factory::getDate((string) $item->scheduled_start, 'UTC');
				$date->setTimezone(new DateTimeZone($timezone));
			} catch (Throwable) {
				$date = null;
			}
		}
		?>
		<header class="border-bottom pb-3 mb-4">
			<nav aria-label="<?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_CONTEXT'); ?>" class="mb-2">
				<a href="<?php echo Route::_('index.php?option=com_joomleague&view=project&project_id=' . (int) $item->project_id); ?>"><?php echo htmlspecialchars((string) $item->project_name, ENT_QUOTES, 'UTF-8'); ?></a>
				<span class="text-body-secondary mx-2" aria-hidden="true">/</span>
				<span><?php echo htmlspecialchars((string) $item->round_name, ENT_QUOTES, 'UTF-8'); ?></span>
			</nav>
			<h1 class="mb-2"><?php echo htmlspecialchars($reportTitle, ENT_QUOTES, 'UTF-8'); ?><?php if ($showDetails && ($config['show_event_number'] ?? true) && $item->match_number) : ?> <span class="text-body-secondary" data-jl-event-number>#<?php echo htmlspecialchars((string) $item->match_number, ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?></h1>
			<div class="d-flex flex-wrap gap-2">
				<span class="badge text-bg-primary"><?php echo htmlspecialchars((string) $item->sport_name, ENT_QUOTES, 'UTF-8'); ?></span>
				<span class="badge text-bg-secondary"><?php echo htmlspecialchars((string) $item->competition_name, ENT_QUOTES, 'UTF-8'); ?></span>
				<span class="badge text-bg-light border"><?php echo htmlspecialchars((string) $item->season_name, ENT_QUOTES, 'UTF-8'); ?></span>
			</div>
		</header>
		<?php echo LayoutHelper::render('joomleague.fields', ['context' => 'com_joomleague.match', 'item' => $item], JPATH_ROOT . '/components/com_joomleague/layouts'); ?>

		<?php if ($showDetails) : ?>
		<div class="row g-3 mb-4" data-jl-report-section="details">
			<?php if ($date) : ?>
			<div class="col-12 col-md-4"><div class="border rounded p-3 h-100">
				<div class="text-body-secondary small"><?php echo Text::_($showDate && $showTime ? 'COM_JOOMLEAGUE_EVENTREPORT_DATE_TIME' : ($showDate ? 'COM_JOOMLEAGUE_EVENTREPORT_DATE' : 'COM_JOOMLEAGUE_EVENTREPORT_TIME')); ?></div>
				<strong><?php if ($showDate) : ?><span data-jl-start-date><?php echo htmlspecialchars($date->format(Text::_('DATE_FORMAT_LC1'), true), ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?><?php if ($showDate && $showTime) echo ' '; ?><?php if ($showTime) : ?><span data-jl-start-time><?php echo htmlspecialchars($date->format($timeFormat, true), ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?></strong>
				<div class="small text-body-secondary"><?php echo htmlspecialchars($timezone, ENT_QUOTES, 'UTF-8'); ?></div>
				<?php if ($meetingTime !== null) : ?><div class="small" data-jl-event-meeting-time><?php echo htmlspecialchars(Text::sprintf('COM_JOOMLEAGUE_PROGRAMME_MEETING_TIME', $meetingTime), ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
			</div></div>
			<?php endif; ?>
			<?php if (($config['show_venue'] ?? true) && $item->venue_name) : ?><div class="col-12 col-md-4" data-jl-event-venue><div class="border rounded p-3 h-100"><div class="text-body-secondary small"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_VENUE'); ?></div><a href="<?php echo Route::_('index.php?option=com_joomleague&view=venue&venue_id=' . (int) $item->venue_id . '&project_id=' . (int) $item->project_id); ?>"><strong><?php echo htmlspecialchars((string) $item->venue_name, ENT_QUOTES, 'UTF-8'); ?></strong></a></div></div><?php endif; ?>
			<div class="col-12 col-md-4"><div class="border rounded p-3 h-100"><div class="text-body-secondary small"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_STATUS'); ?></div><strong><?php echo htmlspecialchars($statusLabel((string) $item->status_code), ENT_QUOTES, 'UTF-8'); ?></strong><?php if ($item->duration_minutes) : ?><div class="small text-body-secondary"><?php echo Text::sprintf('COM_JOOMLEAGUE_EVENTREPORT_DURATION', (int) $item->duration_minutes); ?></div><?php endif; ?><?php if (($config['show_attendance'] ?? true) && $item->attendance !== null) : ?><div class="small text-body-secondary" data-jl-event-attendance><?php echo Text::sprintf('COM_JOOMLEAGUE_EVENTREPORT_ATTENDANCE', (int) $item->attendance); ?></div><?php endif; ?></div></div>
		</div>
		<?php endif; ?>

		<section class="mb-4">
			<h2 class="h4"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_PARTICIPANTS'); ?></h2>
			<?php if ($participants === []) : ?><div class="alert alert-info"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_NO_PARTICIPANTS'); ?></div><?php else : ?>
				<div class="row row-cols-1 row-cols-md-2 g-3">
					<?php foreach ($participants as $participant) :
						$resultValue = $rootSegment ? ($data['valuesBySegment'][(int) $rootSegment->id][(int) $participant->id] ?? null) : null;
					?>
						<div class="col"><div class="card h-100"><div class="card-body d-flex align-items-center justify-content-between gap-3">
							<div><?php if ($showResult) echo $reportPicture($participant->report_club_mark ?? null, 'participant'); ?><a class="fw-semibold" href="<?php echo Route::_('index.php?option=com_joomleague&view=participant&project_id=' . (int) $item->project_id . '&entry_id=' . (int) $participant->entry_id); ?>"><?php echo htmlspecialchars((string) $participant->name, ENT_QUOTES, 'UTF-8'); ?></a><?php if ($showResult && $participant->result_status) : ?><div class="small text-body-secondary mt-1"><?php echo htmlspecialchars($participantStatusLabel((string) $participant->result_status), ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?></div>
							<?php if ($showResult) : ?><div class="text-end" data-jl-result-summary><?php if ($resultValue) : ?><div class="fs-3 fw-bold"><?php echo htmlspecialchars($formatValue($resultValue), ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?><?php if ($participant->result_rank) : ?><span class="badge text-bg-primary">#<?php echo (int) $participant->result_rank; ?></span><?php endif; ?></div><?php endif; ?>
						</div></div></div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</section>

		<?php if ($visibleSegments !== []) : ?><section class="mb-4" data-jl-report-section="result"><h2 class="h4"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_RESULT'); ?></h2><?php if (($data['isTeamEncounter'] ?? false) && count($participants) === 2) : require __DIR__ . '/encounter.php'; else : ?><div class="table-responsive"><table class="table table-striped align-middle"><thead><tr><th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_SEGMENT'); ?></th><?php foreach ($participants as $participant) : ?><th scope="col" class="text-end"><?php echo htmlspecialchars((string) $participant->name, ENT_QUOTES, 'UTF-8'); ?></th><?php endforeach; ?></tr></thead><tbody><?php foreach ($visibleSegments as $segment) : ?><tr data-jl-score-level="<?php echo htmlspecialchars((string) $segment->level_code, ENT_QUOTES, 'UTF-8'); ?>"><th scope="row"><?php echo htmlspecialchars($segmentLabel($segment), ENT_QUOTES, 'UTF-8'); ?><?php if ($segment->parent_id !== null && ($segment->metadata['legacy_phase_aggregate'] ?? false) !== true) : ?> <?php echo (int) $segment->sequence_number; ?><?php endif; ?></th><?php foreach ($participants as $participant) : $value = $data['valuesBySegment'][(int) $segment->id][(int) $participant->id] ?? null; ?><td class="text-end fw-semibold"><?php echo $value ? htmlspecialchars($formatValue($value, (string) $segment->level_code), ENT_QUOTES, 'UTF-8') : Text::_('JNONE'); ?><?php if ($segment->level_code === 'duel') : ?><div class="fw-normal"><?php foreach ($data['encounterMembers'][(int) $segment->sequence_number][(int) $participant->id] ?? [] as $member) : ?><?php if ($member->person_id) : ?><div><a href="<?php echo Route::_('index.php?option=com_joomleague&view=person&person_id=' . (int) $member->person_id . '&project_id=' . (int) $item->project_id); ?>"><?php echo htmlspecialchars(trim($member->first_name . ' ' . $member->last_name), ENT_QUOTES, 'UTF-8'); ?></a></div><?php else : ?><div><?php echo Text::_('COM_JOOMLEAGUE_ENCOUNTER_PRIVATE_PLAYER'); ?></div><?php endif; ?><?php endforeach; ?></div><?php endif; ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div><?php endif; ?><?php if ($item->result_notes) : ?><p class="text-body-secondary"><?php echo nl2br(htmlspecialchars((string) $item->result_notes, ENT_QUOTES, 'UTF-8')); ?></p><?php endif; ?></section><?php endif; ?>

		<?php if ($showResult && !empty($data['observedScores'])) require __DIR__ . '/observations.php'; ?>

		<?php if ($showResult && ($item->outcome_code ?? '') === 'forfeit') : ?>
			<?php foreach ($visibleSegments as $segment) :
				$decision = $segment->metadata['legacy_awarded_result'] ?? null;
				if ($segment->parent_id !== null || !is_array($decision)) continue;
				$played = $decision['played_final'] ?? null;
				$reason = $decision['decision_reason'] ?? '';
			?>
			<div class="mb-4 border-start border-3 ps-3">
				<strong><?php echo Text::_('COM_JOOMLEAGUE_RESULT_CODE_FORFEIT'); ?></strong>
				<?php if (is_array($played) && count($played) === 2 && is_string($played[0] ?? null) && is_string($played[1] ?? null) && preg_match('/^[0-9]{1,21}$/D', $played[0]) && preg_match('/^[0-9]{1,21}$/D', $played[1])) : ?>
					<p class="mb-1"><?php echo htmlspecialchars(Text::sprintf('COM_JOOMLEAGUE_EVENTREPORT_PLAYED_SCORE', $played[0], $played[1]), ENT_QUOTES, 'UTF-8'); ?></p>
				<?php endif; ?>
				<?php if (is_string($reason) && $reason !== '') : ?><p class="mb-0"><?php echo htmlspecialchars(Text::_('COM_JOOMLEAGUE_RESULT_CODE_DECISION') . ': ' . $reason, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
			</div>
			<?php endforeach; ?>
		<?php endif; ?>

		<div class="d-flex flex-column">
		<?php if ($data['lineup'] !== []) : ?>
		<section class="mb-4 order-<?php echo (int) $sectionOrder['lineup']; ?>">
			<h2 class="h4"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_LINEUP'); ?></h2>
			<div class="row row-cols-1 row-cols-lg-2 g-3">
				<?php foreach ($participants as $participant) :
					$participantLineup = $lineupByParticipant[(int) $participant->id] ?? [];
					if ($participantLineup === []) continue;
				?>
					<div class="col"><div class="card h-100">
						<div class="card-header fw-semibold"><?php echo htmlspecialchars((string) $participant->name, ENT_QUOTES, 'UTF-8'); ?></div>
						<?php foreach (['players' => 'COM_JOOMLEAGUE_EVENTREPORT_LINEUP_PLAYERS', 'staff' => 'COM_JOOMLEAGUE_EVENTREPORT_LINEUP_STAFF'] as $group => $groupLabel) :
							$members = $participantLineup[$group] ?? [];
							if ($members === []) continue;
						?>
							<div class="px-3 pt-3 pb-2 small fw-semibold text-body-secondary text-uppercase<?php echo $group === 'staff' ? ' border-top' : ''; ?>"><?php echo Text::_($groupLabel); ?></div>
							<ul class="list-group list-group-flush">
								<?php foreach ($members as $member) : ?><li class="list-group-item d-flex justify-content-between align-items-center gap-3"><span class="d-flex align-items-center flex-grow-1 min-width-0"><?php if ($group === 'players') : ?><span class="jl-lineup-shirt-number badge text-bg-light border me-2 d-inline-flex align-items-center justify-content-end flex-shrink-0" style="width: 2.75rem"><?php echo $member->shirt_number ? htmlspecialchars((string) $member->shirt_number, ENT_QUOTES, 'UTF-8') : '&nbsp;'; ?></span><?php endif; ?><?php echo $reportPicture($member->report_picture ?? null, $group === 'staff' ? 'staff_member' : 'participant_member'); ?><span><a href="<?php echo Route::_('index.php?option=com_joomleague&view=person&person_id=' . (int) $member->person_id . '&project_id=' . (int) $item->project_id); ?>"><?php echo htmlspecialchars((string) $member->name, ENT_QUOTES, 'UTF-8'); ?></a><?php if ($member->is_captain) : ?> <span class="badge text-bg-secondary"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_CAPTAIN'); ?></span><?php endif; ?></span></span><small class="text-body-secondary text-end"><?php echo htmlspecialchars((string) ($member->role_name_key ? Text::_((string) $member->role_name_key) : ($member->role_name ?: $member->role_code ?: $member->lineup_status)), ENT_QUOTES, 'UTF-8'); ?></small></li><?php endforeach; ?>
							</ul>
						<?php endforeach; ?>
					</div></div>
				<?php endforeach; ?>
			</div>
		</section><?php endif; ?>

		<?php if ($data['substitutions'] !== [] && ($config['show_changes'] ?? true)) : ?>
		<section class="mb-4 order-<?php echo (int) $sectionOrder['substitutions']; ?>" data-jl-report-section="changes">
			<h2 class="h4"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_CHANGES'); ?></h2>
			<div class="list-group">
			<?php foreach ($participants as $participant) : foreach ($changesByParticipant[(int) $participant->id] ?? [] as $change) : ?>
				<div class="list-group-item">
					<div class="d-flex flex-wrap justify-content-between gap-2">
						<strong><?php echo htmlspecialchars((string) $participant->name, ENT_QUOTES, 'UTF-8'); ?></strong>
						<?php if ($change->clock_value !== null) : ?><span class="badge text-bg-light border"><?php echo htmlspecialchars($formatClock($change->clock_value, $change->clock_unit), ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
					</div>
					<div class="mt-1"><span class="text-danger"><span class="icon-arrow-down" aria-hidden="true"></span> <?php echo $reportPerson((string) $change->outgoing_name, (int) ($change->outgoing_public_id ?? 0), $config['link_change_people'] ?? false); ?></span><?php if (($change->change_type ?? '') === 'departure') : ?> <span class="text-body-secondary"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_DEPARTURE'); ?></span><?php else : ?><span class="mx-2" aria-hidden="true">/</span><span class="text-success"><span class="icon-arrow-up" aria-hidden="true"></span> <?php echo $reportPerson((string) $change->incoming_name, (int) ($change->incoming_public_id ?? 0), $config['link_change_people'] ?? false); ?></span><?php endif; ?></div>
					<?php if ($change->notes) : ?><small class="text-body-secondary"><?php echo htmlspecialchars((string) $change->notes, ENT_QUOTES, 'UTF-8'); ?></small><?php endif; ?>
				</div>
			<?php endforeach; endforeach; ?>
			</div>
		</section>
		<?php endif; ?>

		<?php if (($eventsByType !== [] || ($eventsLayout === 'ticker' && $tickerGroups !== [])) && ($config['show_events'] ?? false)) : ?>
			<section class="mb-4 order-<?php echo (int) $sectionOrder['events']; ?>" data-jl-report-section="events">
				<h2 class="h4"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_EVENTS'); ?></h2>
				<?php if ($eventsLayout === 'ticker') : require __DIR__ . '/ticker.php'; else : ?>
				<?php if ($eventsLayout === 'tabs') echo HTMLHelper::_('uitab.startTabSet', $eventsTabSet, ['active' => 'event-0', 'recall' => false, 'breakpoint' => 768]); ?>
				<?php $eventGroupIndex = 0; foreach ($eventsByType as $group) : ?>
					<?php if ($eventsLayout === 'tabs') echo HTMLHelper::_('uitab.addTab', $eventsTabSet, 'event-' . $eventGroupIndex, htmlspecialchars(Text::_((string) $group[0]->event_name_key), ENT_QUOTES, 'UTF-8')); ?>
					<h3 class="h5"><span class="fa-solid <?php echo $eventIcon((string) $group[0]->event_code); ?> fa-fw me-2" aria-hidden="true" data-jl-event-icon></span><?php echo htmlspecialchars(Text::_((string) $group[0]->event_name_key), ENT_QUOTES, 'UTF-8'); ?></h3>
					<ul class="list-group mb-3">
					<?php foreach ((($config['event_order'] ?? 'ascending') === 'descending' ? array_reverse($group) : $group) as $event) : ?>
						<li class="list-group-item">
							<?php if (isset($participantLabels[(int) $event->match_participant_id])) : ?><strong><?php echo htmlspecialchars($participantLabels[(int) $event->match_participant_id], ENT_QUOTES, 'UTF-8'); ?></strong><?php endif; ?>
							<?php $linkPeople = ($config['link_event_people'] ?? false) && (($config['event_people_link_scope'] ?? 'all') === 'all'
								|| isset($eventLinkParticipantIds[(int) $event->match_participant_id])); ?>
							<?php foreach (['primary', 'secondary'] as $actor) : $name = $event->{$actor . '_name_snapshot'}; if ($name) : ?>
								<div><?php echo $reportPerson((string) $name, (int) ($event->{$actor . '_public_person_id'} ?? 0), $linkPeople); ?></div>
							<?php endif; endforeach; ?>
							<?php if (($config['show_event_clock'] ?? true) && $event->clock_value !== null) : ?><span class="badge text-bg-light border"><?php echo htmlspecialchars($formatClock($event->clock_value, $event->clock_unit), ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
							<?php if (($config['show_event_value'] ?? true) && $event->numeric_value !== null) : ?><span><?php echo htmlspecialchars($formatNumber($event->numeric_value), ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
							<?php if ($config['show_event_notes'] ?? true) : ?>
								<?php foreach ([$event->text_value, $event->notes] as $text) : if ($text !== null && $text !== '') : ?><div><?php echo htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; endforeach; ?>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
					</ul>
					<?php if ($eventsLayout === 'tabs') echo HTMLHelper::_('uitab.endTab'); $eventGroupIndex++; ?>
				<?php endforeach; ?>
				<?php if ($eventsLayout === 'tabs') echo HTMLHelper::_('uitab.endTabSet'); ?>
				<?php endif; ?>
			</section>
		<?php endif; ?>
		<?php if ($timelineGroups !== [] && ($config['show_timeline'] ?? true)) : ?>
			<section class="mb-4 jl-activity jl-activity--<?php echo $timelineLayout; ?> order-<?php echo (int) $sectionOrder['events']; ?>" data-jl-report-section="timeline" data-jl-timeline-layout="<?php echo $timelineLayout; ?>">
				<h2 class="h4"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_TIMELINE'); ?></h2>
				<?php foreach ($timelineGroups as $group) : ?>
					<h3 class="jl-activity__phase">
						<?php echo htmlspecialchars($group['phase_code'] !== '' ? $group['phase_code'] : Text::_('COM_JOOMLEAGUE_TIMELINE_PHASE_UNSPECIFIED'), ENT_QUOTES, 'UTF-8'); ?>
						<?php if ($group['phase_sequence'] > 0) echo ' #' . (int) $group['phase_sequence']; ?>
						<?php if ($group['basis'] === 'unplaced') echo ' / ' . Text::_('COM_JOOMLEAGUE_TIMELINE_UNPLACED'); ?>
						<?php if (str_starts_with($group['basis'], 'unit:')) echo ' / ' . htmlspecialchars(substr($group['basis'], 5), ENT_QUOTES, 'UTF-8'); ?>
					</h3>
					<ol class="jl-activity__list" role="list">
					<?php foreach ($group['items'] as $activity) : $record = $activity['record']; ?>
						<li class="jl-activity__item" data-jl-activity="<?php echo $activity['kind']; ?>">
							<div class="jl-activity__time"><span class="jl-activity__clock"><?php echo $record->clock_value !== null ? htmlspecialchars($formatClock($record->clock_value, $record->clock_unit), ENT_QUOTES, 'UTF-8') : Text::_('COM_JOOMLEAGUE_TIMELINE_UNPLACED'); ?></span></div>
							<div class="jl-activity__body">
							<?php if (isset($participantLabels[(int) $record->match_participant_id])) : ?><div class="jl-activity__participant"><?php echo htmlspecialchars($participantLabels[(int) $record->match_participant_id], ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
							<?php if ($activity['kind'] === 'event') : ?>
								<strong class="jl-activity__title"><span class="fa-solid <?php echo $eventIcon((string) $record->event_code); ?> fa-fw me-2" aria-hidden="true" data-jl-event-icon></span><?php echo htmlspecialchars(Text::_((string) $record->event_name_key), ENT_QUOTES, 'UTF-8'); ?></strong>
								<?php if ($record->primary_name_snapshot) : ?><div><?php echo htmlspecialchars((string) $record->primary_name_snapshot, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
								<?php if ($record->event_code === \Joomleague\Component\Joomleague\Domain\Service\MatchCommentary::CODE) : ?>
									<?php foreach ([$record->text_value, $record->notes] as $comment) : if ($comment !== null && $comment !== '') : ?><div><?php echo nl2br(htmlspecialchars((string) $comment, ENT_QUOTES, 'UTF-8')); ?></div><?php endif; endforeach; ?>
								<?php endif; ?>
							<?php else : ?>
								<?php $departure = ($record->change_type ?? '') === 'departure'; ?>
								<strong class="jl-activity__title"><?php echo Text::_($departure ? 'COM_JOOMLEAGUE_EVENTREPORT_DEPARTURE' : 'COM_JOOMLEAGUE_EVENTREPORT_CHANGES'); ?></strong>
								<div class="jl-activity__people">
									<div class="jl-activity__person jl-activity__person--out"><span class="icon-arrow-down" aria-hidden="true"></span><span><span class="visually-hidden"><?php echo Text::_('COM_JOOMLEAGUE_TIMELINE_OUTGOING'); ?>: </span><?php echo htmlspecialchars((string) $record->outgoing_name, ENT_QUOTES, 'UTF-8'); ?></span></div>
									<?php if (!$departure) : ?><div class="jl-activity__person jl-activity__person--in"><span class="icon-arrow-up" aria-hidden="true"></span><span><span class="visually-hidden"><?php echo Text::_('COM_JOOMLEAGUE_TIMELINE_INCOMING'); ?>: </span><?php echo htmlspecialchars((string) $record->incoming_name, ENT_QUOTES, 'UTF-8'); ?></span></div><?php endif; ?>
								</div>
							<?php endif; ?>
							</div>
						</li>
					<?php endforeach; ?>
					</ol>
				<?php endforeach; ?>
			</section>
		<?php endif; ?>

		<?php if ($data['statistics'] !== [] && ($config['show_statistics'] ?? true)) : ?>
			<section class="mb-4 order-<?php echo (int) $sectionOrder['statistics']; ?>">
				<h2 class="h4"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_STATISTICS'); ?></h2>
				<?php if ($comparisonStatistics !== []) : ?>
					<div class="table-responsive mb-3">
						<table class="table table-striped align-middle text-center">
							<thead><tr><th scope="col" class="w-25"><?php echo htmlspecialchars((string) $participants[0]->name, ENT_QUOTES, 'UTF-8'); ?></th><th scope="col" class="w-50"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_STATISTIC'); ?></th><th scope="col" class="w-25"><?php echo htmlspecialchars((string) $participants[1]->name, ENT_QUOTES, 'UTF-8'); ?></th></tr></thead>
							<tbody><?php foreach ($comparisonStatistics as $row) : ?><tr><?php foreach ([$comparisonParticipantIds[0], $comparisonParticipantIds[1]] as $column => $participantId) : $statistic = $row['values'][$participantId] ?? null; if ($column === 1) : ?><th scope="row" class="fw-semibold"><?php echo htmlspecialchars(Text::_($row['name_key']), ENT_QUOTES, 'UTF-8'); ?></th><?php endif; ?><td class="fs-5 fw-bold"><?php echo $statistic ? htmlspecialchars($statistic->numeric_value !== null ? $formatNumber($statistic->numeric_value) : (string) $statistic->text_value, ENT_QUOTES, 'UTF-8') : '&ndash;'; ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
						</table>
					</div>
				<?php endif; ?>
				<?php if ($otherStatistics !== []) : ?>
					<div class="table-responsive"><table class="table table-striped align-middle"><thead><tr><th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_STATISTIC'); ?></th><th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_TARGET'); ?></th><th scope="col" class="text-end"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_VALUE'); ?></th></tr></thead><tbody><?php foreach ($otherStatistics as $statistic) : ?><tr><th scope="row"><?php echo htmlspecialchars(Text::_((string) $statistic->statistic_name_key), ENT_QUOTES, 'UTF-8'); ?></th><td><?php echo htmlspecialchars((string) $statistic->target_name_snapshot, ENT_QUOTES, 'UTF-8'); ?></td><td class="text-end fw-semibold"><?php echo htmlspecialchars($statistic->numeric_value !== null ? $formatNumber($statistic->numeric_value) : (string) $statistic->text_value, ENT_QUOTES, 'UTF-8'); ?></td></tr><?php endforeach; ?></tbody></table></div>
				<?php endif; ?>
			</section>
		<?php endif; ?>

		<?php if ($data['officials'] !== [] && ($config['show_officials'] ?? true)) : ?>
		<section class="mb-4 order-<?php echo (int) $sectionOrder['officials']; ?>" data-jl-officials>
			<h2 class="h4"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_OFFICIALS'); ?></h2>
			<ul class="list-unstyled mb-0">
			<?php foreach ($data['officials'] as $official) : ?>
				<li class="row mb-2" data-jl-official>
					<?php if ($config['show_official_roles'] ?? true) : ?><strong class="col-sm-4" data-jl-official-role><?php echo htmlspecialchars($official->role_name_key ? Text::_((string) $official->role_name_key) : (string) $official->role_code, ENT_QUOTES, 'UTF-8'); ?></strong><?php endif; ?>
					<span class="<?php echo ($config['show_official_roles'] ?? true) ? 'col-sm-8' : 'col-12'; ?>">
					<?php if ((string) $official->actor_kind === 'person' && (int) $official->person_id > 0) : ?><a href="<?php echo Route::_('index.php?option=com_joomleague&view=person&person_id=' . (int) $official->person_id . '&project_id=' . (int) $item->project_id); ?>"><?php echo htmlspecialchars((string) $official->display_name_snapshot, ENT_QUOTES, 'UTF-8'); ?></a><?php else : ?><?php echo htmlspecialchars((string) $official->display_name_snapshot, ENT_QUOTES, 'UTF-8'); ?><?php endif; ?>
					<?php if ($official->delegation_status === 'non_delegated') : ?> <span class="badge text-bg-warning"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_NON_DELEGATED'); ?></span><?php endif; ?>
					</span>
				</li>
			<?php endforeach; ?>
			</ul>
		</section>
		<?php endif; ?>

		</div>

		<?php if ($item->description && ($config['show_description'] ?? true)) : ?><section><h2 class="h4"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_DESCRIPTION'); ?></h2><div><?php echo PublicHtmlSanitizer::clean($item->description); ?></div></section><?php endif; ?>

		<?php
		if (!in_array((string) $item->status_code, ['completed', 'finished', 'final', 'cancelled', 'abandoned'], true) && (string) $item->result_status !== 'final') :
		$calendarPath = 'index.php?option=com_joomleague&task=ical.download&project_id=' . (int) $item->project_id . '&scope=event&event_id=' . (int) $item->id;
		$calendarHttpUrl = rtrim(Uri::root(), '/') . '/' . ltrim(Route::_($calendarPath, false), '/');
		$calendarWebcalUrl = preg_replace('#^https?://#i', 'webcal://', $calendarHttpUrl);
		$calendarName = $reportTitle . ($item->match_number ? ' #' . (string) $item->match_number : '');
		$googleUrl = 'https://calendar.google.com/calendar/r?cid=' . rawurlencode($calendarWebcalUrl);
		$outlookParams = 'name=' . rawurlencode($calendarName) . '&url=' . rawurlencode($calendarWebcalUrl);
		?>
		<section class="card mt-4">
			<div class="card-body">
				<h2 class="h5 card-title"><span class="icon-calendar" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_CALENDAR_TITLE'); ?></h2>
				<p class="card-text text-body-secondary small"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_CALENDAR_DESC'); ?></p>
				<div class="d-flex flex-wrap gap-2">
					<a class="btn btn-outline-secondary" href="<?php echo htmlspecialchars($calendarHttpUrl, ENT_QUOTES, 'UTF-8'); ?>"><span class="icon-download" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_TEAMPLAN_CALENDAR_ICS'); ?></a>
					<a class="btn btn-outline-primary" href="<?php echo htmlspecialchars($googleUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer"><?php echo Text::_('COM_JOOMLEAGUE_TEAMPLAN_CALENDAR_GOOGLE'); ?></a>
					<a class="btn btn-outline-primary" href="<?php echo htmlspecialchars($calendarWebcalUrl, ENT_QUOTES, 'UTF-8'); ?>"><?php echo Text::_('COM_JOOMLEAGUE_TEAMPLAN_CALENDAR_APPLE'); ?></a>
					<a class="btn btn-outline-primary" href="https://outlook.live.com/calendar/addcalendar?<?php echo htmlspecialchars($outlookParams, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer"><?php echo Text::_('COM_JOOMLEAGUE_TEAMPLAN_CALENDAR_OUTLOOK'); ?></a>
					<a class="btn btn-outline-primary" href="https://outlook.office.com/calendar/addcalendar?<?php echo htmlspecialchars($outlookParams, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer"><?php echo Text::_('COM_JOOMLEAGUE_TEAMPLAN_CALENDAR_OFFICE'); ?></a>
				</div>
			</div>
		</section>
		<?php endif; ?>

		<nav class="d-flex justify-content-between gap-3 mt-4" aria-label="<?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_NAVIGATION'); ?>">
			<?php if ($data['navigation']['previous_id']) : ?><a class="btn btn-outline-secondary" href="<?php echo Route::_('index.php?option=com_joomleague&view=eventreport&event_id=' . (int) $data['navigation']['previous_id']); ?>"><span class="icon-chevron-left" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_PREVIOUS'); ?></a><?php else : ?><span></span><?php endif; ?>
			<?php if ($data['navigation']['next_id']) : ?><a class="btn btn-outline-secondary" href="<?php echo Route::_('index.php?option=com_joomleague&view=eventreport&event_id=' . (int) $data['navigation']['next_id']); ?>"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_NEXT'); ?> <span class="icon-chevron-right" aria-hidden="true"></span></a><?php endif; ?>
		</nav>
	<?php endif; ?>
</div>
