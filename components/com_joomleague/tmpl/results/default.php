<?php

declare(strict_types=1);

/**
 * @package     Joomleague.Site
 * @subpackage  com_joomleague
 *
 * @copyright   (C) 2026 Ondřej Klučka (https://klucon.cz). All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomleague\Component\Joomleague\Domain\Service\CountryPresentation;
use Joomleague\Component\Joomleague\Domain\Service\DecimalDisplayFormatter;
use Joomleague\Component\Joomleague\Domain\Service\EventClockFormatter;
use Joomleague\Component\Joomleague\Site\Service\EventPresentationIcon;
use Joomleague\Component\Joomleague\Site\Service\MediaResolver;
use Joomleague\Component\Joomleague\Site\Service\PairedScoreSeparator;

defined('_JEXEC') or die;

/** @var Joomleague\Component\Joomleague\Site\View\Results\HtmlView $this */
$results = $this->results;
$config = $this->templateConfig;
$timeFormat = $this->overallConfig['time_format'];
$scoreSeparator = PairedScoreSeparator::symbol($this->overallConfig['paired_score_separator'] ?? null);
$groupByRound = (bool) ($config['group_by_round'] ?? true);
$showDetail = (bool) ($config['show_match_detail_button'] ?? true);
$showPeriodScores = (bool) ($config['show_period_scores'] ?? false);
$showSetScores = (bool) ($config['show_set_scores'] ?? false);
$showRaceSplits = !$this->raceResults || (bool) ($config['show_splits'] ?? true);
$showHeading = (bool) ($config['results_show_heading'] ?? true);
$numberedHeading = ($config['results_round_heading'] ?? 'stored_name') === 'numbered';
$showRoundDates = (bool) ($config['results_show_round_dates'] ?? false);
$groupByDate = (bool) ($config['results_group_by_date'] ?? false);
$dateHeaderRound = (bool) ($config['results_date_header_round'] ?? false);
$scoreBetween = ($config['results_score_layout'] ?? 'after_names') === 'between_names';
$switchSlots = (bool) ($config['results_switch_slots'] ?? false);
$showTime = (bool) ($config['results_show_time'] ?? true);
$showVenue = (bool) ($config['results_show_venue'] ?? true);
$showNumber = (bool) ($config['results_show_match_number'] ?? true);
$showAttendance = (bool) ($config['results_show_attendance'] ?? true);
$pictureMode = (string) ($config['results_participant_logo'] ?? 'none');
$highlightFavorite = (bool) ($config['results_highlight_favorite'] ?? false);
$pager = (string) ($config['results_round_pager'] ?? 'bottom');
$profile = $results['profile'] ?? [];
$siteClubId = (int) \Joomla\CMS\Component\ComponentHelper::getParams('com_joomleague')->get('site_club_id', 0);
$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$formatValue = static function (?object $value, ?int $fallbackRank = null) use ($escape): string {
	if ($value !== null) {
		if ($value->numeric_value !== null) {
			return $escape(DecimalDisplayFormatter::format($value->numeric_value));
		}
		if ($value->text_value !== null && $value->text_value !== '') {
			return $escape($value->text_value);
		}
		if ($value->status_code !== null && $value->status_code !== '') {
			return $escape($value->status_code);
		}
		if ($value->result_rank !== null) {
			return '#' . (int) $value->result_rank;
		}
	}

	return $fallbackRank !== null ? '#' . $fallbackRank : '';
};
$formatPair = static function (array $values, string $separator): string {
	$values = array_filter($values, static fn (string $value): bool => $value !== '');
	return $values === [] ? '&ndash;' : implode($separator, $values);
};
$formatSegments = static function (object $item, array $participants) use ($escape, $formatValue, $showPeriodScores, $showSetScores, $showRaceSplits, $scoreSeparator): string {
	$parts = [];
	foreach ($item->score_segments ?? [] as $segment) {
		$isSet = (string) $segment->level_code === 'set';
		$isRaceSplit = in_array((string) $segment->level_code, ['split', 'lap'], true);
		if ($isRaceSplit && !$showRaceSplits) {
			continue;
		}
		if (!$isRaceSplit && (($isSet && !$showSetScores) || (!$isSet && !$showPeriodScores))) {
			continue;
		}
		$values = [];
		foreach ($participants as $participant) {
			$values[] = $formatValue($segment->values[(int) $participant->id] ?? null);
		}
		$values = array_filter($values, static fn (string $value): bool => $value !== '');
		if ($values === []) {
			continue;
		}
		$key = 'COM_JOOMLEAGUE_SCORE_SEGMENT_' . strtoupper((string) $segment->level_code);
		$label = Text::_($key);
		if ($label === $key) {
			$label = (string) $segment->level_code;
		}
		$parts[] = '<span class="text-nowrap">' . $escape($label) . ' ' . (int) $segment->sequence_number . ': ' . implode(count($participants) === 2 && !$isRaceSplit ? $scoreSeparator : ':', $values) . '</span>';
	}

	return implode('<span class="mx-1" aria-hidden="true">&middot;</span>', $parts);
};
$roundUrl = static function (int $roundId) use ($results): string {
	$params = ['option' => 'com_joomleague', 'view' => 'results', 'project_id' => (int) $results['project']->id];
	if (!empty($results['stage']->id)) $params['stage_id'] = (int) $results['stage']->id;
	if (!empty($results['group']->id)) $params['group_id'] = (int) $results['group']->id;
	$params['round_id'] = $roundId;
	$itemId = Factory::getApplication()->getInput()->getInt('Itemid', 0);
	if ($itemId > 0) $params['Itemid'] = $itemId;
	return Route::_('index.php?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986), false);
};
$roundTitle = static fn (array $round): string => $numberedHeading && (int) $round['number'] > 0
	? Text::sprintf('COM_JOOMLEAGUE_RESULTS_ROUND_NUMBERED', (int) $round['number']) : (string) $round['name'];
$roundDates = static function (array $round) use ($escape): string {
	$dates = array_values(array_unique(array_filter([(string) ($round['start_date'] ?? ''), (string) ($round['end_date'] ?? '')])));
	if ($dates === []) return '';
	$labels = array_map(static fn (string $date): string => Factory::getDate($date)->format(Text::_('DATE_FORMAT_LC4')), $dates);
	return ' <small class="text-body-secondary fw-normal" data-jl-results-round-dates>' . $escape(implode(' – ', $labels)) . '</small>';
};
$localDate = static function (object $item) use ($results): ?\Joomla\CMS\Date\Date {
	if (!$item->scheduled_start) return null;
	$date = Factory::getDate($item->scheduled_start, 'UTC');
	$date->setTimezone(new DateTimeZone((string) ($item->timezone ?: $results['project']->timezone ?: Factory::getApplication()->get('offset', 'UTC'))));
	return $date;
};
$picture = static function (object $participant) use ($pictureMode, $escape): string {
	if ($pictureMode === 'club' && (string) ($participant->club_logo ?? '') !== '') {
		$logo = MediaResolver::image('', (string) $participant->club_logo);
		return $logo === '' ? '' : '<img src="' . $escape($logo) . '" alt="" class="me-1 jl-results-picture" loading="lazy" data-jl-results-logo>';
	}
	if ($pictureMode === 'flag' && (string) ($participant->country_code ?? '') !== '') {
		return '<span class="me-1" data-jl-results-flag>' . CountryPresentation::html((string) $participant->country_code) . '</span>';
	}
	return '';
};
$liveMarkup = static function (object $item, string $startTime) use ($config, $escape): string {
	$state = $item->live ?? null;
	if ($state === null) return '';
	$text = trim((string) ($config['results_live_text'] ?? '')) ?: Text::_('COM_JOOMLEAGUE_RESULTS_LIVE_TEXT');
	$actual = match ($state['phase']) {
		'period' => str_replace(['%PART%', '%MINUTE%'], [(string) $state['part'], (string) $state['minute']],
			trim((string) ($config['results_live_period_text'] ?? '')) ?: Text::_('COM_JOOMLEAGUE_RESULTS_LIVE_PERIOD_TEXT')),
		'break' => str_replace('%PART%', (string) $state['part'], trim((string) ($config['results_live_break_text'] ?? '')) ?: Text::_('COM_JOOMLEAGUE_RESULTS_LIVE_BREAK_TEXT')),
		default => '',
	};
	$title = str_replace(['%STARTTIME%', '%ACTUALTIME%'], [$startTime . ' ', $actual], trim((string) ($config['results_live_title'] ?? '')) ?: Text::_('COM_JOOMLEAGUE_RESULTS_LIVE_TITLE'));
	$blink = ($config['results_live_blink'] ?? false) ? ' jl-results-live--blink' : '';
	return '<strong class="jl-results-live text-danger' . $blink . '" title="' . $escape($title) . '" data-jl-results-live="' . $escape($state['phase']) . '">' . $escape($text) . '</strong>'
		. '<span class="visually-hidden"> ' . $escape($title) . '</span>';
};
$timeMarkup = static function (object $item, ?\Joomla\CMS\Date\Date $date) use ($escape, $timeFormat, $showTime, $liveMarkup): string {
	if (!$date || !$showTime) return '';
	$time = $escape($date->format($timeFormat, true));
	$live = $liveMarkup($item, $date->format($timeFormat, true));
	return $live !== '' ? $live : '<span data-jl-start-time>' . $time . '</span>';
};
$navigation = static function (object $participant, object $item) use ($config, $results): string {
	return LayoutHelper::render('joomleague.standings-navigation', ['config' => $config, 'project_id' => (int) $results['project']->id,
		'entry_id' => (int) $participant->project_entry_id, 'favorite' => (bool) ($participant->favorite ?? false), 'stage_id' => (int) $item->stage_id,
		'presentation' => ['team_id' => (int) ($participant->team_id ?? 0), 'club_id' => (int) ($participant->club_id ?? 0)]], JPATH_ROOT . '/components/com_joomleague/layouts');
};
$details = static function (object $item) use ($config, $escape, $results, $profile, $showNumber): string {
	$lines = [];
	if ($showNumber && $item->match_number) {
		$lines[] = '<div class="small text-body-secondary" data-jl-results-number>' . Text::_('COM_JOOMLEAGUE_RESULTS_NUMBER_LABEL') . ': ' . $escape($item->match_number) . '</div>';
	}
	if (($config['results_show_group'] ?? false) && ($item->groups ?? []) !== []) {
		$names = [];
		foreach ($item->groups as $group) {
			$names[] = ($config['results_link_group'] ?? false)
				? '<a href="' . Route::_('index.php?option=com_joomleague&view=standings&project_id=' . (int) $results['project']->id . '&stage_id=' . (int) $item->stage_id . '&group_id=' . (int) $group['id']) . '">' . $escape($group['name']) . '</a>'
				: $escape($group['name']);
		}
		$lines[] = '<div class="small text-body-secondary" data-jl-results-group>' . implode(', ', $names) . '</div>';
	}
	if (($config['results_show_officials'] ?? false) && ($item->officials ?? []) !== []) {
		$officials = [];
		foreach ($item->officials as $official) {
			$name = $escape($official->display_name_snapshot);
			if (($config['results_link_officials'] ?? false) && (string) $official->actor_kind === 'person' && (int) $official->person_id > 0) {
				$name = '<a href="' . Route::_('index.php?option=com_joomleague&view=person&person_id=' . (int) $official->person_id . '&project_id=' . (int) $results['project']->id) . '">' . $name . '</a>';
			}
			$role = $official->role_name_key ? Text::_((string) $official->role_name_key) : (string) $official->role_code;
			$officials[] = '<span class="text-nowrap" data-jl-results-official>' . $escape($role) . ': ' . $name . '</span>';
		}
		$lines[] = '<div class="small text-body-secondary" data-jl-results-officials>' . implode('<span class="mx-1" aria-hidden="true">&middot;</span>', $officials) . '</div>';
	}
	if (($config['results_show_events'] ?? false) && ($item->events ?? []) !== []) {
		$icon = static fn (string $code): string => ($config['results_event_icons'] ?? true)
			? '<span class="fa-solid ' . EventPresentationIcon::forEvent($profile, $code) . ' fa-fw me-1" aria-hidden="true" data-jl-event-icon></span>' : '';
		$entries = [];
		if (($config['results_events_layout'] ?? 'list') === 'summary') {
			$counts = [];
			foreach ($item->events as $event) {
				$counts[(string) $event->event_code] ??= ['key' => (string) $event->event_name_key, 'count' => 0];
				$counts[(string) $event->event_code]['count']++;
			}
			foreach ($counts as $code => $entry) {
				$entries[] = '<span class="text-nowrap">' . $icon((string) $code) . $escape(Text::_($entry['key'])) . ' ' . (int) $entry['count'] . '&times;</span>';
			}
			$lines[] = '<div class="small mt-1" data-jl-results-events>' . implode('<span class="mx-1" aria-hidden="true">&middot;</span>', $entries) . '</div>';
		} else {
			foreach ($item->events as $event) {
				$text = $icon((string) $event->event_code) . $escape(Text::_((string) $event->event_name_key));
				if (($config['results_event_clock'] ?? true) && $event->clock_value !== null) {
					$text = '<span class="badge text-bg-light border me-1">' . $escape(EventClockFormatter::format($event->clock_value, $event->clock_unit)) . '</span>' . $text;
				}
				if ((string) $event->primary_name_snapshot !== '') {
					$text .= ' ' . $escape($event->primary_name_snapshot);
				}
				if ($config['results_event_notes'] ?? false) {
					foreach ([$event->text_value, $event->notes] as $note) {
						if ($note !== null && $note !== '') {
							$text .= ' <span class="text-body-secondary">(' . $escape($note) . ')</span>';
						}
					}
				}
				$entries[] = '<li>' . $text . '</li>';
			}
			$lines[] = '<ul class="list-unstyled small mb-0 mt-1" data-jl-results-events>' . implode('', $entries) . '</ul>';
		}
	}
	return implode('', $lines);
};
$venueMarkup = static function (object $item) use ($config, $escape, $showVenue, $showAttendance): string {
	$parts = [];
	if ($showVenue && $item->venue_name) {
		$parts[] = $escape($item->venue_name) . (($config['results_venue_alert'] ?? false) && ($item->venue_unusual ?? false)
			? ' <span class="badge text-bg-warning" data-jl-results-venue-alert>' . $escape(Text::_('COM_JOOMLEAGUE_TEAMPLAN_VENUE_ALERT')) . '</span>' : '');
	}
	if ($showAttendance && $item->attendance !== null) {
		$parts[] = '<span class="text-body-secondary" data-jl-results-attendance>' . Text::_('COM_JOOMLEAGUE_RESULTS_ATTENDANCE_LABEL') . ': ' . (int) $item->attendance . '</span>';
	}
	return implode('<br>', $parts);
};
// Rows of one round, grouped by day when date headings are on.
$sections = static function (array $round) use ($groupByDate, $localDate): array {
	if (!$groupByDate) return [['date' => null, 'items' => $round['items']]];
	$sections = [];
	foreach ($round['items'] as $item) {
		$date = $localDate($item);
		$key = $date ? $date->format('Y-m-d', true) : '';
		$sections[$key] ??= ['date' => $date, 'items' => []];
		$sections[$key]['items'][] = $item;
	}
	return array_values($sections);
};
$singleRound = ($results['round_options'] ?? []) !== [];
$pagerMarkup = static function () use ($results, $roundUrl, $escape): string {
	$links = [];
	if ((int) $results['previous_round_id'] > 0) {
		$links[] = '<li class="page-item"><a class="page-link" href="' . $escape($roundUrl((int) $results['previous_round_id'])) . '" rel="prev" data-jl-results-previous-round>&lsaquo; ' . Text::_('COM_JOOMLEAGUE_RESULTS_PREVIOUS_ROUND') . '</a></li>';
	}
	if ((int) $results['next_round_id'] > 0) {
		$links[] = '<li class="page-item"><a class="page-link" href="' . $escape($roundUrl((int) $results['next_round_id'])) . '" rel="next" data-jl-results-next-round>' . Text::_('COM_JOOMLEAGUE_RESULTS_NEXT_ROUND') . ' &rsaquo;</a></li>';
	}
	return $links === [] ? '' : '<nav aria-label="' . $escape(Text::_('COM_JOOMLEAGUE_RESULTS_ROUND_NAVIGATION')) . '"><ul class="pagination justify-content-between my-3">' . implode('', $links) . '</ul></nav>';
};
?>
<div class="com-joomleague-results">
	<?php if (isset($results['error'])) : ?>
		<div class="alert alert-warning"><?php echo Text::_($results['error']); ?></div>
	<?php else : ?>
		<?php echo LayoutHelper::render('joomleague.projectheading', ['project' => $results['project'], 'view' => 'results', 'group' => $results['group'] ?? null, 'stage_id' => $results['stage']->id ?? 0], JPATH_ROOT . '/components/com_joomleague/layouts'); ?>
		<header class="mb-4">
			<h1><?php echo Text::_('COM_JOOMLEAGUE_RESULTS_VIEW_TITLE'); ?></h1>
			<p class="h4"><?php echo $escape($results['project']->name); ?></p>
			<p class="text-body-secondary mb-0"><?php echo Text::_('COM_JOOMLEAGUE_RESULTS_VIEW_INTRO'); ?></p>
		</header>
		<?php if (!empty($results['available_groups'])) : ?>
			<nav class="nav nav-pills flex-wrap gap-2 mb-3" aria-label="<?php echo $escape(Text::_('COM_JOOMLEAGUE_PUBLIC_GROUP_LABEL')); ?>">
				<?php foreach (array_merge([(object) ['id' => 0, 'name' => Text::_('COM_JOOMLEAGUE_PUBLIC_GROUP_ALL')]], $results['available_groups']) as $availableGroup) : ?>
					<?php
					$params = ['option' => 'com_joomleague', 'view' => 'results', 'project_id' => (int) $results['project']->id,
						'stage_id' => (int) $results['stage']->id, 'group_id' => (int) $availableGroup->id];
					$itemId = Factory::getApplication()->getInput()->getInt('Itemid', 0);
					if ($itemId > 0) $params['Itemid'] = $itemId;
					$url = Route::_('index.php?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986), false);
					$selectedGroup = (int) $availableGroup->id === (int) ($results['group']->id ?? 0);
					?>
					<a class="nav-link<?php echo $selectedGroup ? ' active' : ''; ?>" href="<?php echo $escape($url); ?>"<?php echo $selectedGroup ? ' aria-current="page"' : ''; ?>><?php echo $escape($availableGroup->name); ?></a>
				<?php endforeach; ?>
			</nav>
		<?php endif; ?>
		<?php if ($singleRound && ($config['results_round_selector'] ?? true)) : ?>
			<form class="d-flex flex-wrap align-items-end gap-2 mb-3" method="get" action="<?php echo $escape(Route::_('index.php')); ?>" data-jl-results-round-selector>
				<input type="hidden" name="option" value="com_joomleague"><input type="hidden" name="view" value="results">
				<input type="hidden" name="project_id" value="<?php echo (int) $results['project']->id; ?>">
				<?php if (!empty($results['stage']->id)) : ?><input type="hidden" name="stage_id" value="<?php echo (int) $results['stage']->id; ?>"><?php endif; ?>
				<?php if (!empty($results['group']->id)) : ?><input type="hidden" name="group_id" value="<?php echo (int) $results['group']->id; ?>"><?php endif; ?>
				<?php if (Factory::getApplication()->getInput()->getInt('Itemid', 0) > 0) : ?><input type="hidden" name="Itemid" value="<?php echo Factory::getApplication()->getInput()->getInt('Itemid', 0); ?>"><?php endif; ?>
				<div>
					<label class="form-label small mb-1" for="jl-results-round"><?php echo Text::_('COM_JOOMLEAGUE_RESULTS_ROUND_SELECT'); ?></label>
					<select class="form-select" id="jl-results-round" name="round_id">
						<?php foreach ($results['round_options'] as $option) : ?>
							<option value="<?php echo (int) $option['id']; ?>"<?php echo (int) $option['id'] === (int) $results['selected_round_id'] ? ' selected' : ''; ?>><?php echo $escape($roundTitle($option)); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<button class="btn btn-outline-secondary" type="submit"><?php echo Text::_('COM_JOOMLEAGUE_RESULTS_ROUND_SHOW'); ?></button>
			</form>
		<?php endif; ?>
		<?php if ($singleRound && in_array($pager, ['top', 'both'], true)) echo $pagerMarkup(); ?>
		<?php if (empty($results['rounds'])) : ?>
			<div class="alert alert-warning"><?php echo Text::_('COM_JOOMLEAGUE_RESULTS_VIEW_EMPTY'); ?></div>
		<?php endif; ?>

		<?php $previousStage = null; ?>
		<?php foreach ($results['rounds'] as $round) : ?>
			<?php if ($groupByRound && $previousStage !== $round['stage_name']) : ?>
				<h2 class="h4 mt-4"><?php echo $escape($round['stage_name']); ?></h2>
				<?php $previousStage = $round['stage_name']; ?>
			<?php endif; ?>
			<?php if ($groupByRound && $showHeading) : ?><h3 class="h5 mt-3 mb-2"<?php echo !empty($round['id']) ? ' id="jl-round-' . (int) $round['id'] . '"' : ''; ?> data-jl-results-round-heading><?php echo $escape($roundTitle($round)); ?><?php echo $showRoundDates ? $roundDates($round) : ''; ?></h3><?php endif; ?>
			<?php foreach ($sections($round) as $section) : ?>
				<?php if ($groupByDate) : ?>
					<h4 class="h6 mt-3 mb-2 text-body-secondary" data-jl-results-date-heading><?php echo $section['date'] ? $escape($section['date']->format(Text::_('DATE_FORMAT_LC1'), true)) : Text::_('COM_JOOMLEAGUE_RESULTS_DATE_PENDING'); ?><?php echo $dateHeaderRound ? ' &ndash; ' . $escape($roundTitle($round)) : ''; ?></h4>
				<?php endif; ?>
				<?php
				$rows = [];
				foreach ($section['items'] as $item) {
					$participants = $item->participants;
					if ($switchSlots && count($participants) === 2) $participants = array_reverse($participants);
					$values = [];
					foreach ($participants as $participant) {
						$values[] = $participant->resolved ? $formatValue($participant->result_value, $item->result_status === 'final' && $participant->result_rank !== null ? (int) $participant->result_rank : null) : '';
					}
					$names = array_map(static fn (object $participant): string => $participant->resolved ? $picture($participant) . $escape($participant->name) : Text::_('COM_JOOMLEAGUE_RESULTS_PARTICIPANT_PENDING'), $participants);
					$nav = implode('', array_map(static fn (object $participant): string => $participant->resolved ? $navigation($participant, $item) : '', $participants));
					$rows[] = ['item' => $item, 'participants' => $participants, 'values' => $values, 'names' => $names, 'nav' => $nav, 'date' => $localDate($item),
						'detail' => $showDetail && \Joomleague\Component\Joomleague\Domain\Service\MatchDetailVisibility::allows($config, $item->participants, $siteClubId),
						'favorite' => $highlightFavorite && ($item->favorite ?? false)];
				}
				$namesMarkup = static function (array $row, string $separator) use ($scoreBetween, $formatPair, $scoreSeparator): string {
					if ($row['item']->participants === []) return Text::_('COM_JOOMLEAGUE_RESULTS_NO_PARTICIPANTS');
					if (count($row['names']) > 2) return implode('', array_map(static fn (string $name): string => '<span class="d-block">' . $name . '</span>', $row['names']));
					if ($scoreBetween && count($row['names']) === 2) {
						return $row['names'][0] . ' <span class="fw-bold text-nowrap mx-1" data-jl-results-score-between>' . $formatPair($row['values'], ' ' . $scoreSeparator . ' ') . '</span> ' . $row['names'][1];
					}
					return implode($separator, $row['names']);
				};
				?>
				<div class="table-responsive mb-4 d-none d-md-block">
					<table class="table table-hover align-middle mb-0">
						<thead><tr><th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_RESULTS_DATE_LABEL'); ?></th><th scope="col" class="w-50"><?php echo Text::_('COM_JOOMLEAGUE_RESULTS_PROGRAMME_ITEM_LABEL'); ?></th><?php if (!$scoreBetween) : ?><th scope="col" class="text-center"><?php echo Text::_('COM_JOOMLEAGUE_RESULTS_RESULT_LABEL'); ?></th><?php endif; ?><?php if ($showVenue || $showAttendance) : ?><th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_RESULTS_VENUE_LABEL'); ?></th><?php endif; ?></tr></thead>
						<tbody>
						<?php foreach ($rows as $row) : $item = $row['item']; $date = $row['date']; ?>
							<tr<?php echo $row['favorite'] ? ' class="table-warning" data-jl-results-favorite' : ''; ?>>
								<td class="text-nowrap small"><?php if ($date) : ?><?php if (!$groupByDate) : ?><span class="fw-semibold"><?php echo $escape($date->format(Text::_('DATE_FORMAT_LC4'), true)); ?></span><br><?php endif; ?><span class="text-body-secondary"><?php echo $timeMarkup($item, $date); ?></span><?php else : ?><?php echo Text::_('COM_JOOMLEAGUE_RESULTS_DATE_PENDING'); ?><?php endif; ?></td>
								<td><?php echo $row['detail'] ? '<a class="fw-semibold text-decoration-none" href="' . Route::_('index.php?option=com_joomleague&view=eventreport&event_id=' . (int) $item->id) . '">' : '<span class="fw-semibold">'; ?><?php echo $namesMarkup($row, ' <span class="text-body-secondary fw-normal">&ndash;</span> '); ?><?php echo $row['detail'] ? '</a>' : '</span>'; ?><?php echo $row['nav']; ?><?php echo $details($item); ?><?php if ($scoreBetween) : $segments = $formatSegments($item, $row['participants']); if ($segments !== '') : ?><div class="small text-body-secondary mt-1"><?php echo $segments; ?></div><?php endif; endif; ?></td>
								<?php if (!$scoreBetween) : ?><td class="text-center fw-bold"><?php if (count($row['participants']) <= 2) : ?><?php echo $formatPair($row['values'], ' <span class="text-body-secondary fw-normal">' . $scoreSeparator . '</span> '); ?><?php else : ?><?php foreach ($row['values'] as $value) : ?><span class="d-block text-nowrap"><?php echo $value !== '' ? $value : '&ndash;'; ?></span><?php endforeach; ?><?php endif; ?><?php $segments = $formatSegments($item, $row['participants']); if ($segments !== '') : ?><div class="small text-body-secondary fw-normal mt-1"><?php echo $segments; ?></div><?php endif; ?></td><?php endif; ?>
								<?php if ($showVenue || $showAttendance) : ?><td class="small"><?php $venue = $venueMarkup($item); echo $venue !== '' ? $venue : '&ndash;'; ?></td><?php endif; ?>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<div class="list-group list-group-flush mb-4 d-md-none">
					<?php foreach ($rows as $row) : $item = $row['item']; $date = $row['date']; ?>
						<div class="list-group-item px-0 py-3<?php echo $row['favorite'] ? ' bg-warning-subtle' : ''; ?>">
							<?php echo $row['detail'] ? '<a class="d-block text-reset text-decoration-none" href="' . Route::_('index.php?option=com_joomleague&view=eventreport&event_id=' . (int) $item->id) . '">' : '<div>'; ?>
								<?php if ($scoreBetween || count($row['participants']) <= 2) : ?><div class="d-flex align-items-start justify-content-between gap-3"><span class="fw-semibold"><?php echo $namesMarkup($row, ' &ndash; '); ?></span><?php if (!$scoreBetween) : ?><span class="fw-bold text-nowrap"><?php echo $formatPair($row['values'], ' ' . $scoreSeparator . ' '); ?></span><?php endif; ?></div><?php else : ?><div><?php foreach ($row['names'] as $index => $participantName) : ?><div class="d-flex justify-content-between gap-3"><span class="fw-semibold"><?php echo $participantName; ?></span><span class="fw-bold text-nowrap"><?php echo ($row['values'][$index] ?? '') !== '' ? $row['values'][$index] : '&ndash;'; ?></span></div><?php endforeach; ?></div><?php endif; ?>
								<div class="small text-body-secondary mt-1"><?php if ($date) : ?><?php if (!$groupByDate) echo $escape($date->format(Text::_('DATE_FORMAT_LC4'), true)) . ' '; ?><?php echo $timeMarkup($item, $date); ?><?php else : ?><?php echo Text::_('COM_JOOMLEAGUE_RESULTS_DATE_PENDING'); ?><?php endif; ?><?php $venue = $venueMarkup($item); if ($venue !== '') : ?> &middot; <?php echo str_replace('<br>', ' &middot; ', $venue); ?><?php endif; ?></div>
								<?php $segments = $formatSegments($item, $row['participants']); if ($segments !== '') : ?><div class="small text-body-secondary mt-1"><?php echo $segments; ?></div><?php endif; ?>
							<?php echo $row['detail'] ? '</a>' : '</div>'; ?>
							<?php echo $row['nav']; ?><?php echo $details($item); ?>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
			<?php if (($round['free_participants'] ?? []) !== []) : ?>
				<p class="small mb-4" data-jl-results-free-participants><span class="fw-semibold"><?php echo Text::_('COM_JOOMLEAGUE_RESULTS_FREE_PARTICIPANTS'); ?>:</span>
					<?php echo implode(', ', array_map(static function (object $entry) use ($config, $escape): string {
						$logo = ($config['results_free_participant_logos'] ?? false) && (string) $entry->club_logo !== '' ? MediaResolver::image('', (string) $entry->club_logo) : '';
						return ($logo !== '' ? '<img src="' . $escape($logo) . '" alt="" class="me-1 jl-results-picture" loading="lazy" data-jl-results-free-logo>' : '') . $escape($entry->name);
					}, $round['free_participants'])); ?>
				</p>
			<?php endif; ?>
		<?php endforeach; ?>
		<?php if ($singleRound && in_array($pager, ['bottom', 'both'], true)) echo $pagerMarkup(); ?>
	<?php endif; ?>
</div>
