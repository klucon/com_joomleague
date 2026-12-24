<?php

declare(strict_types=1);

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomleague\Component\Joomleague\Domain\Service\DecimalDisplayFormatter;
use Joomleague\Component\Joomleague\Site\Service\PairedScoreSeparator;
use Joomleague\Component\Joomleague\Site\Service\ProgrammePresentation;

defined('_JEXEC') or die;

/** @var Joomleague\Component\Joomleague\Site\View\Clubplan\HtmlView $this */
$plan = $this->plan;
$config = $plan['programme_config'] ?? [];
$siteZone = Factory::getApplication()->get('offset', 'UTC');
$timeFormat = $this->overallConfig['time_format'] ?? 'H:i';
$formatScore = static fn ($value): string => $value === null ? '' : DecimalDisplayFormatter::format($value);
$pairedSeparator = ' ' . PairedScoreSeparator::symbol($this->overallConfig['paired_score_separator'] ?? null) . ' ';
$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$projectId = (int) ($plan['project_id'] ?? 0);
// Participant mark (club logo or country flag) and display name; the snapshot name is the fallback.
// JL3 linked the team name to the team details or the team statistics.
$participantMarkup = static function (array $participant) use ($config, $escape, $projectId): string {
	$mark = $participant['mark'] ?? null;
	$image = '';
	if (is_array($mark) && $mark['url'] !== '') {
		$size = ($mark['width'] > 0 ? ' width="' . (int) $mark['width'] . '"' : '') . ($mark['height'] > 0 ? ' height="' . (int) $mark['height'] . '"' : '');
		$image = '<img class="me-1 align-text-bottom" src="' . $escape($mark['url']) . '" alt="' . $escape($mark['label']) . '"' . $size . ' loading="lazy" data-jl-programme-mark> ';
	}
	$name = $escape($participant['label'] ?? $participant['name']);
	$link = $config['programme_participant_link'] ?? 'no_link';
	if ($link === 'team' && (int) ($participant['team_id'] ?? 0) > 0) {
		$name = '<a class="position-relative z-2" href="' . Route::_('index.php?option=com_joomleague&view=team&team_id=' . (int) $participant['team_id'] . '&project_id=' . $projectId) . '" data-jl-programme-participant-link>' . $name . '</a>';
	} elseif ($link === 'statistics' && (int) $participant['entry_id'] > 0) {
		$name = '<a class="position-relative z-2" href="' . Route::_('index.php?option=com_joomleague&view=participantstats&project_id=' . $projectId . '&entry_id=' . (int) $participant['entry_id']) . '" data-jl-programme-participant-link>' . $name . '</a>';
	}
	return $image . $name;
};
// JL3 linked the round code to the results of the round or to the preview of the match.
$roundMarkup = static function (array $event) use ($config, $escape, $projectId): string {
	$name = $escape($event['round_name']);
	$link = $config['programme_round_link'] ?? 'no_link';
	if ($link === 'stage_results') {
		$url = Route::_('index.php?option=com_joomleague&view=results&project_id=' . $projectId . '&stage_id=' . (int) $event['stage_id']) . '#jl-round-' . (int) $event['round_id'];
	} elseif ($link === 'match_page') {
		// JL3 opened the preview of this very match; the native match page is the event report.
		$url = Route::_('index.php?option=com_joomleague&view=eventreport&event_id=' . (int) $event['id']);
	} else {
		return $name;
	}
	return '<a class="position-relative z-2" href="' . $url . '" data-jl-programme-round-link>' . $name . '</a>';
};
$officialsMarkup = static function (array $event) use ($config, $escape): string {
	if (!($config['programme_show_officials'] ?? false) || ($event['officials'] ?? []) === []) {
		return '';
	}
	$items = [];
	foreach ($event['officials'] as $official) {
		$name = $escape($official->display_name_snapshot);
		if (($config['programme_link_officials'] ?? false) && (string) $official->actor_kind === 'person' && (int) $official->person_id > 0) {
			$name = '<a class="position-relative z-2" href="' . Route::_('index.php?option=com_joomleague&view=person&person_id=' . (int) $official->person_id . '&project_id=' . $projectId) . '">' . $name . '</a>';
		}
		$role = $official->role_name_key ? Text::_((string) $official->role_name_key) : (string) $official->role_code;
		$items[] = '<span class="text-nowrap" data-jl-programme-official>' . $escape($role) . ': ' . $name . '</span>';
	}
	return '<div class="small text-body-secondary mt-1" data-jl-programme-officials>' . implode('<span class="mx-1" aria-hidden="true">&middot;</span>', $items) . '</div>';
};
// Team navigation (standings links) for every participant; the layout applies the scope and favourites.
$navigationMarkup = static function (array $event) use ($config, $projectId): string {
	$html = '';
	foreach ($event['participants'] as $participant) {
		$html .= LayoutHelper::render('joomleague.standings-navigation', ['config' => $config, 'project_id' => $projectId,
			'entry_id' => (int) $participant['entry_id'], 'favorite' => (int) ($participant['is_favorite'] ?? 0) === 1,
			'presentation' => ['team_id' => (int) ($participant['team_id'] ?? 0), 'club_id' => (int) ($participant['club_id'] ?? 0)]], JPATH_ROOT . '/components/com_joomleague/layouts');
	}
	return $html === '' ? '' : '<div class="position-relative z-2 d-flex flex-wrap gap-3">' . $html . '</div>';
};
?>
<div class="com-joomleague-clubplan">
	<?php if (isset($plan['error'])) : ?>
		<div class="alert alert-warning"><?php echo Text::_($plan['error']); ?></div>
	<?php else : ?>
		<?php if ($config['programme_show_heading']) : ?>
			<h1 class="mb-2"><?php echo htmlspecialchars((string) $plan['club']->name, ENT_QUOTES, 'UTF-8'); ?></h1>
			<p class="text-body-secondary mb-4"><?php echo htmlspecialchars((string) $plan['project_name'], ENT_QUOTES, 'UTF-8'); ?></p>
		<?php endif; ?>

		<form class="card card-body mb-4" action="<?php echo Route::_('index.php'); ?>" method="get">
			<div class="row g-3 align-items-end">
				<div class="col-12 col-md-5">
					<label class="form-label" for="clubplan-entry"><?php echo Text::_('COM_JOOMLEAGUE_CLUBPLAN_FILTER_ENTRY_LABEL'); ?></label>
					<select class="form-select" id="clubplan-entry" name="entry_id">
						<option value="0"><?php echo Text::_('COM_JOOMLEAGUE_CLUBPLAN_FILTER_ENTRY_ALL'); ?></option>
						<?php foreach ($plan['entries'] as $entry) : ?>
							<option value="<?php echo (int) $entry->id; ?>"<?php echo (int) $plan['selected_entry_id'] === (int) $entry->id ? ' selected' : ''; ?>><?php echo htmlspecialchars((string) $entry->display_name, ENT_QUOTES, 'UTF-8'); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="col-12 col-md-4">
					<label class="form-label" for="clubplan-period"><?php echo Text::_('COM_JOOMLEAGUE_CLUBPLAN_FILTER_PERIOD_LABEL'); ?></label>
					<select class="form-select" id="clubplan-period" name="period">
						<?php foreach (['all', 'upcoming', 'played'] as $period) : ?>
							<option value="<?php echo $period; ?>"<?php echo $plan['period'] === $period ? ' selected' : ''; ?>><?php echo Text::_('COM_JOOMLEAGUE_TEAMPLAN_PARAMS_SCOPE_' . strtoupper($period)); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="col-12 col-md-3 d-flex gap-2">
					<button class="btn btn-primary" type="submit"><span class="icon-search" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_CLUBPLAN_FILTER_APPLY'); ?></button>
					<a class="btn btn-outline-secondary" href="<?php echo Route::_('index.php?option=com_joomleague&view=clubplan&project_id=' . (int) $plan['project_id'] . '&club_id=' . (int) $plan['club']->id); ?>"><span class="icon-refresh" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_CLUBPLAN_FILTER_RESET'); ?></a>
				</div>
			</div>
			<input type="hidden" name="option" value="com_joomleague">
			<input type="hidden" name="view" value="clubplan">
			<input type="hidden" name="project_id" value="<?php echo (int) $plan['project_id']; ?>">
			<input type="hidden" name="club_id" value="<?php echo (int) $plan['club']->id; ?>">
		</form>

		<?php if ($plan['events'] === []) : ?>
			<div class="alert alert-info"><?php echo Text::_('COM_JOOMLEAGUE_CLUBPLAN_VIEW_EMPTY'); ?></div>
		<?php else : ?>
			<?php foreach ($plan['programme_groups'] as $side => $events) : if ($events === []) continue; ?>
			<?php if ($side !== 'all') : ?><h2 class="h5 mt-4"><?php echo Text::_($side === 'home' ? 'COM_JOOMLEAGUE_PROGRAMME_HOME_ITEMS' : 'COM_JOOMLEAGUE_PROGRAMME_AWAY_ITEMS'); ?></h2><?php endif; ?>
			<div class="list-group shadow-sm" data-jl-programme-scope="<?php echo $side; ?>">
				<?php $currentDay = null;
				foreach ($events as $event) :
					$zone = ProgrammePresentation::timezone($event['timezone'], $event['project_timezone'], $siteZone);
					$groupDates = $config['programme_group_date'] && $config['programme_show_date'];
					$start = ProgrammePresentation::date($event['scheduled_start'], $zone,
						array_replace($config, ['programme_show_date' => $config['programme_show_date'] && !$groupDates]), $timeFormat);
					$favorite = ($config['programme_highlight_favorite'] ?? false) && ($event['favorite'] ?? false);
					$scoreSeparator = count($event['participants']) === 2 ? $pairedSeparator : ' : ';
				?>
					<?php if ($groupDates && $start['key'] !== $currentDay) : $currentDay = $start['key']; ?>
						<div class="list-group-item fw-semibold text-body-secondary" data-jl-programme-day><?php echo htmlspecialchars($start['label'] ?: Text::_('COM_JOOMLEAGUE_RESULTS_DATE_PENDING'), ENT_QUOTES, 'UTF-8'); ?></div>
					<?php endif; ?>
					<div class="list-group-item list-group-item-action position-relative<?php echo $favorite ? ' bg-warning-subtle' : ''; ?>"<?php echo $favorite ? ' data-jl-programme-favorite' : ''; ?>>
						<div class="d-flex flex-wrap justify-content-between gap-2">
							<a class="stretched-link fw-bold text-body text-decoration-none" href="<?php echo Route::_('index.php?option=com_joomleague&view=eventreport&event_id=' . (int) $event['id']); ?>"><?php echo implode(' – ', array_map($participantMarkup, $event['participants'])); ?></a>
							<?php if ($start['text'] !== '') : ?><span data-jl-programme-date><?php echo htmlspecialchars($start['text'], ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
						</div>
						<div class="d-flex flex-wrap gap-3 small text-body-secondary mt-1">
							<?php if ($plan['show_round'] && $config['programme_show_round']) : ?><span><?php echo $roundMarkup($event); ?></span><?php endif; ?>
							<?php if ($plan['show_venue'] && $config['programme_show_venue'] && $event['venue_name']) : ?><span><?php echo htmlspecialchars((string) $event['venue_name'], ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
							<?php if ($config['programme_show_match_number'] && $event['match_number'] !== null && $event['match_number'] !== '') : ?><span data-jl-programme-number><?php echo Text::_('COM_JOOMLEAGUE_RESULTS_NUMBER_LABEL') . ' ' . htmlspecialchars((string) $event['match_number'], ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
							<?php if ($config['programme_show_meeting_time'] && ($event['meeting_time'] ?? null) !== null) : ?><span data-jl-programme-meeting-time><?php echo htmlspecialchars(Text::sprintf('COM_JOOMLEAGUE_PROGRAMME_MEETING_TIME', $event['meeting_time']), ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
							<?php if ($config['programme_show_competition']) : ?><span><?php echo htmlspecialchars((string) $event['competition_name'], ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
							<?php if ($event['played']) : ?><span class="fw-semibold text-body"><?php echo htmlspecialchars(implode($scoreSeparator, array_map(static fn (array $participant): string => $formatScore($participant['score']), $event['participants'])), ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
						</div>
						<?php echo $officialsMarkup($event); ?>
						<?php echo $navigationMarkup($event); ?>
					</div>
				<?php endforeach; ?>
			</div>
			<?php endforeach; ?>
		<?php endif; ?>

		<?php if ($plan['show_calendar'] && $config['programme_show_calendar']) :
			$calendarPath = 'index.php?option=com_joomleague&task=ical.download&project_id=' . (int) $plan['project_id'] . '&scope=club&club_id=' . (int) $plan['club']->id;
			$calendarHttpUrl = rtrim(Uri::root(), '/') . '/' . ltrim(Route::_($calendarPath, false), '/');
			$calendarWebcalUrl = preg_replace('#^https?://#i', 'webcal://', $calendarHttpUrl);
			$calendarName = (string) $plan['club']->name . ' - ' . (string) $plan['project_name'];
			$googleUrl = 'https://calendar.google.com/calendar/r?cid=' . rawurlencode($calendarWebcalUrl);
			$outlookParams = 'name=' . rawurlencode($calendarName) . '&url=' . rawurlencode($calendarWebcalUrl);
		?>
			<section class="card mt-4">
				<div class="card-body">
					<h2 class="h5 card-title"><span class="icon-calendar" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_TEAMPLAN_CALENDAR_TITLE'); ?></h2>
					<p class="card-text text-body-secondary small"><?php echo Text::_('COM_JOOMLEAGUE_CLUBPLAN_CALENDAR_DESC'); ?></p>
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
	<?php endif; ?>
</div>
