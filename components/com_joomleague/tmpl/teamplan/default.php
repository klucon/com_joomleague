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
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomleague\Component\Joomleague\Domain\Service\DecimalDisplayFormatter;
use Joomleague\Component\Joomleague\Domain\Service\EventClockFormatter;
use Joomleague\Component\Joomleague\Site\Service\EventPresentationIcon;
use Joomleague\Component\Joomleague\Site\Service\PairedScoreSeparator;
use Joomleague\Component\Joomleague\Site\Service\MediaResolver;
use Joomleague\Component\Joomleague\Site\Service\ProgrammePresentation;

defined('_JEXEC') or die;

/** @var Joomleague\Component\Joomleague\Site\View\Teamplan\HtmlView $this */
$plan = $this->plan;
$config = $this->programmeConfig;
$scoreSeparator = PairedScoreSeparator::symbol($this->overallConfig['paired_score_separator'] ?? null);

$formatScore = static function ($own, $opponent) use ($scoreSeparator): string {
    if ($own === null || $opponent === null) {
        return Text::_('JNONE');
    }
    return DecimalDisplayFormatter::format($own) . $scoreSeparator . DecimalDisplayFormatter::format($opponent);
};

// win/draw/loss from the entry's own point of view — used purely to colour
// each played card's left border (Bootstrap border-color utilities), a
// sports-page convention readers scan for before reading a single number.
$outcome = static function (array $match): string {
    if ($match['own_score'] === null || $match['opponent_score'] === null) {
        return 'secondary';
    }
    if ((float) $match['own_score'] > (float) $match['opponent_score']) {
        return 'success';
    }
    return (float) $match['own_score'] < (float) $match['opponent_score'] ? 'danger' : 'secondary';
};

$siteZone = Factory::getApplication()->get('offset', 'UTC');
$timeFormat = $this->overallConfig['time_format'] ?? 'H:i';
$formatDateTime = static function (array $match) use ($config, $siteZone, $timeFormat): string {
    $zone = ProgrammePresentation::timezone($match['timezone'], $match['project_timezone'], $siteZone);
    return ProgrammePresentation::date($match['scheduled_start'], $zone, $config, $timeFormat)['text'];
};
$escape = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$segmentsMarkup = static function (array $match, bool $ownFirst) use ($config, $escape, $scoreSeparator): string {
    if (!($config['programme_show_period_scores'] ?? false) || ($match['segments'] ?? []) === []) {
        return '';
    }
    $parts = [];
    foreach ($match['segments'] as $segment) {
        $own = $segment['values'][$match['own_participant_id']] ?? '';
        $opponent = $segment['values'][$match['opponent_participant_id']] ?? '';
        if ($own === '' && $opponent === '') {
            continue;
        }
        $key = 'COM_JOOMLEAGUE_SCORE_SEGMENT_' . strtoupper($segment['level_code']);
        $label = Text::_($key) === $key ? $segment['level_code'] : Text::_($key);
        $pair = $ownFirst ? [$own, $opponent] : [$opponent, $own];
        $parts[] = '<span class="text-nowrap">' . $escape($label) . ' ' . (int) $segment['sequence_number'] . ': ' . $escape(implode($scoreSeparator, $pair)) . '</span>';
    }
    return $parts === [] ? '' : '<div class="small text-body-secondary" data-jl-programme-segments>' . implode('<span class="mx-1" aria-hidden="true">&middot;</span>', $parts) . '</div>';
};
$favoriteClass = static fn (array $match): string => ($config['programme_highlight_favorite'] ?? false) && $match['favorite'] ? ' bg-warning-subtle' : '';
$favoriteAttribute = static fn (array $match): string => ($config['programme_highlight_favorite'] ?? false) && $match['favorite'] ? ' data-jl-programme-favorite' : '';
// Opponent navigation reuses the standings links; rendered outside the card because the card itself can be a link.
$opponentNavigation = static function (array $match) use ($config, $plan): string {
    if ($match['opponent_entry_id'] < 1) {
        return '';
    }
    return LayoutHelper::render('joomleague.standings-navigation', ['config' => $config, 'project_id' => (int) $plan['project_id'],
        'entry_id' => $match['opponent_entry_id'], 'favorite' => $match['opponent_favorite'],
        'presentation' => ['team_id' => $match['opponent_team_id'], 'club_id' => $match['opponent_club_id']]], JPATH_ROOT . '/components/com_joomleague/layouts');
};
// Group (division) names sit outside the card as well, so their standings links never nest inside a card link.
$groupMarkup = static function (array $match) use ($config, $escape, $plan): void {
    if (($config['programme_show_group'] ?? false) && ($match['groups'] ?? []) !== []) {
        $names = [];
        foreach ($match['groups'] as $group) {
            $names[] = ($config['programme_link_group'] ?? false)
                ? '<a href="' . Route::_('index.php?option=com_joomleague&view=standings&project_id=' . (int) $plan['project_id'] . '&stage_id=' . (int) $match['stage_id'] . '&group_id=' . (int) $group['id']) . '">' . $escape($group['name']) . '</a>'
                : $escape($group['name']);
        }
        echo '<div class="small text-body-secondary mt-1" data-jl-programme-group-name>' . implode(', ', $names) . '</div>';
    }
};
$venueAlert = static fn (array $match): string => ($config['programme_venue_alert'] ?? false) && ($match['venue_unusual'] ?? false)
    ? ' <span class="badge text-bg-warning" data-jl-programme-venue-alert>' . htmlspecialchars(Text::_('COM_JOOMLEAGUE_TEAMPLAN_VENUE_ALERT'), ENT_QUOTES, 'UTF-8') . '</span>' : '';
// Officials sit outside the card too: their person links must not nest inside a card link.
$officialsMarkup = static function (array $match) use ($config, $escape): void {
    if (!($config['programme_show_officials'] ?? false) || ($match['officials'] ?? []) === []) {
        return;
    }
    $items = [];
    foreach ($match['officials'] as $official) {
        $name = $escape($official->display_name_snapshot);
        if (($config['programme_link_officials'] ?? false) && (string) $official->actor_kind === 'person' && (int) $official->person_id > 0) {
            $name = '<a href="' . Route::_('index.php?option=com_joomleague&view=person&person_id=' . (int) $official->person_id . '&project_id=' . (int) $plan['project_id']) . '">' . $name . '</a>';
        }
        $role = $official->role_name_key ? Text::_((string) $official->role_name_key) : (string) $official->role_code;
        $items[] = '<span class="text-nowrap" data-jl-programme-official>' . $escape($role) . ': ' . $name . '</span>';
    }
    echo '<div class="small text-body-secondary mt-1" data-jl-programme-officials>' . implode('<span class="mx-1" aria-hidden="true">&middot;</span>', $items) . '</div>';
};
// Match events from the sport profile: a list, or one summary entry per event type with its count.
$profile = $plan['profile'] ?? [];
$eventsMarkup = static function (array $match) use ($config, $escape, $profile): string {
    if (!($config['programme_show_events'] ?? false) || ($match['events'] ?? []) === []) {
        return '';
    }
    $icon = static fn (string $code): string => ($config['programme_event_icons'] ?? true)
        ? '<span class="fa-solid ' . EventPresentationIcon::forEvent($profile, $code) . ' fa-fw me-1" aria-hidden="true" data-jl-event-icon></span>' : '';
    $items = [];
    if (($config['programme_events_layout'] ?? 'list') === 'summary') {
        $counts = [];
        foreach ($match['events'] as $event) {
            $counts[(string) $event->event_code] ??= ['key' => (string) $event->event_name_key, 'count' => 0];
            $counts[(string) $event->event_code]['count']++;
        }
        foreach ($counts as $code => $entry) {
            $items[] = '<span class="text-nowrap">' . $icon((string) $code) . $escape(Text::_($entry['key'])) . ' ' . (int) $entry['count'] . '&times;</span>';
        }
    } else {
        foreach ($match['events'] as $event) {
            $text = $icon((string) $event->event_code) . $escape(Text::_((string) $event->event_name_key));
            if (($config['programme_event_clock'] ?? true) && $event->clock_value !== null) {
                $text = '<span class="badge text-bg-light border me-1">' . $escape(EventClockFormatter::format($event->clock_value, $event->clock_unit)) . '</span>' . $text;
            }
            if ((string) $event->primary_name_snapshot !== '') {
                $text .= ' ' . $escape($event->primary_name_snapshot);
            }
            if ($config['programme_event_notes'] ?? false) {
                foreach ([$event->text_value, $event->notes] as $note) {
                    if ($note !== null && $note !== '') {
                        $text .= ' <span class="text-body-secondary">(' . $escape($note) . ')</span>';
                    }
                }
            }
            // Events of the followed team stand out; the opponent's stay in normal weight.
            $own = (int) $event->match_participant_id === (int) $match['own_participant_id'];
            $items[] = '<li' . ($own ? ' class="fw-semibold" data-jl-programme-own-event' : '') . '>' . $text . '</li>';
        }
        return '<ul class="list-unstyled small mb-0 mt-2" data-jl-programme-events>' . implode('', $items) . '</ul>';
    }
    return '<div class="small mt-2" data-jl-programme-events>' . implode('<span class="mx-1" aria-hidden="true">&middot;</span>', $items) . '</div>';
};
$metadata = static function (array $match) use ($config, $escape): void {
    if ($config['programme_show_match_number'] && $match['match_number'] !== null && $match['match_number'] !== '') {
        echo '<span data-jl-programme-number>' . $escape(Text::_('COM_JOOMLEAGUE_RESULTS_NUMBER_LABEL')) . ' ' . $escape($match['match_number']) . '</span>';
    }
    if ($config['programme_show_meeting_time'] && ($match['meeting_time'] ?? null) !== null) {
        echo '<span data-jl-programme-meeting-time>' . $escape(Text::sprintf('COM_JOOMLEAGUE_PROGRAMME_MEETING_TIME', $match['meeting_time'])) . '</span>';
    }
    if ($config['programme_show_attendance'] && $match['attendance'] !== null) {
        echo '<span data-jl-programme-attendance>' . $escape(Text::sprintf('COM_JOOMLEAGUE_PROGRAMME_ATTENDANCE', $match['attendance'])) . '</span>';
    }
};

$matches = $plan['matches'] ?? [];
$nextMatch = null;
if ($plan['highlight_next'] ?? false) {
    foreach ($matches as $match) {
        if ($match['match_id'] === $plan['next_match_id']) {
            $nextMatch = $match;
            break;
        }
    }
}

// Grouped, not just filtered — a fixtures page reads far better as two
// distinct blocks than one long interleaved wall. The hero card above
// already covers the next match on its own, so it's left out of the
// "Nadcházející" grid to avoid showing the same fixture twice.
$upcoming = [];
$played = [];
foreach ($matches as $match) {
    if ($nextMatch !== null && $match['match_id'] === $nextMatch['match_id']) {
        continue;
    }
    if ($match['played']) {
        $played[] = $match;
    } else {
        $upcoming[] = $match;
    }
}

$entryName = isset($plan['entry']) ? (string) $plan['entry']->display_name : '';
$teamEntry = ($plan['entry']->entry_kind ?? '') === 'team';
$entryPicture = $teamEntry && $config['programme_entry_picture'] ? MediaResolver::image('', $plan['entry']->picture) : '';
$entryNotes = $teamEntry && $config['programme_entry_notes'] ? trim((string) $plan['entry']->notes) : '';
$pictureWidth = (int) ($config['programme_entry_picture_width'] ?? 0);
$pictureHeight = (int) ($config['programme_entry_picture_height'] ?? 0);
$card = $config['programme_link_details'] ?? true ? 'a' : 'div';
$detailAttribute = static fn (int $id): string => $card === 'a'
    ? ' href="' . Route::_('index.php?option=com_joomleague&view=eventreport&event_id=' . $id) . '"' : '';

// "Followed team always first" (legacy switch_home_guest): the followed team and its score lead even away;
// the home/away badge keeps the real side visible.
$followedFirst = (bool) ($config['programme_followed_first'] ?? false);
$ownFirst = static fn (array $match): bool => $followedFirst || $match['is_home'];
$teamsMarkup = static function (array $match) use ($entryName, $ownFirst): string {
    $own = '<span class="fw-bold">' . htmlspecialchars($entryName, ENT_QUOTES, 'UTF-8') . '</span>';
    $opp = htmlspecialchars($match['opponent'], ENT_QUOTES, 'UTF-8');
    return $ownFirst($match) ? ($own . ' &ndash; ' . $opp) : ($opp . ' &ndash; ' . $own);
};

// Grouping: upcoming/played (default), one heading per round, per local date, or one list by match number.
$grouping = (string) ($config['programme_grouping'] ?? 'status');
$groups = [];
// The hero card already shows the next match, so every grouping leaves it out of the lists below.
$listed = array_values(array_filter($matches, static fn (array $m): bool => $nextMatch === null || $m['match_id'] !== $nextMatch['match_id']));
if ($grouping === 'round' || $grouping === 'date') {
    foreach ($listed as $match) {
        if ($grouping === 'round') {
            $title = $match['round_name'] !== '' ? $match['round_name'] : Text::_('COM_JOOMLEAGUE_TEAMPLAN_GROUP_NO_ROUND');
        } elseif ($match['scheduled_start'] === null) {
            $title = Text::_('COM_JOOMLEAGUE_TEAMPLAN_GROUP_NO_DATE');
        } else {
            $zone = ProgrammePresentation::timezone($match['timezone'], $match['project_timezone'], $siteZone);
            $title = HTMLHelper::_('date', $match['scheduled_start'], Text::_('DATE_FORMAT_LC1'), $zone->getName());
        }
        $groups[$title][] = $match;
    }
} elseif ($grouping === 'match_number') {
    $numbered = $listed;
    usort($numbered, static function (array $a, array $b) use ($plan): int {
        $left = (string) ($a['match_number'] ?? '');
        $right = (string) ($b['match_number'] ?? '');
        if ($left === '' || $right === '') return ($left === '') <=> ($right === '');
        return ($plan['order_desc'] ?? false) ? strnatcmp($right, $left) : strnatcmp($left, $right);
    });
    $groups[Text::_('COM_JOOMLEAGUE_TEMPLATE_OPTION_MATCH_NUMBER')] = $numbered;
}
?>
<div class="com-joomleague-teamplan">
	<?php if (isset($plan['error'])) : ?>
		<div class="alert alert-warning"><?php echo Text::_($plan['error']); ?></div>
	<?php else : ?>
		<?php if ($config['programme_show_heading']) : ?><h1 class="com-joomleague-teamplan__title mb-3"><?php echo $escape($entryName); ?></h1><?php endif; ?>
		<?php if ($entryPicture !== '') : ?>
			<img class="img-fluid mb-3 object-fit-contain" data-jl-programme-entry-picture src="<?php echo $escape($entryPicture); ?>" alt="<?php echo $escape($entryName); ?>"<?php if ($pictureWidth > 0) : ?> width="<?php echo $pictureWidth; ?>"<?php endif; ?><?php if ($pictureHeight > 0) : ?> height="<?php echo $pictureHeight; ?>"<?php endif; ?>>
		<?php endif; ?>
		<?php if ($entryNotes !== '') : ?><p data-jl-programme-entry-notes><?php echo nl2br($escape($entryNotes)); ?></p><?php endif; ?>

		<?php if (!empty($plan['outcome'])) : ?>
			<div class="d-flex flex-wrap align-items-center gap-2 mb-3" data-jl-programme-outcome>
				<strong><?php echo Text::_('COM_JOOMLEAGUE_TEAMPLAN_OUTCOME_' . strtoupper($plan['outcome'])); ?></strong>
				<a href="<?php echo Route::_('index.php?option=com_joomleague&view=teamplan&project_id=' . (int) $plan['project_id'] . '&entry_id=' . (int) $plan['entry']->id); ?>"><?php echo Text::_('COM_JOOMLEAGUE_TEAMPLAN_OUTCOME_RESET'); ?></a>
			</div>
		<?php endif; ?>

		<?php if ($matches === []) : ?>
			<div class="alert alert-info"><?php echo Text::_('COM_JOOMLEAGUE_TEAMPLAN_VIEW_EMPTY'); ?></div>
		<?php else : ?>

			<?php if ($nextMatch !== null) : ?>
					<<?php echo $card; ?> class="card text-bg-primary bg-gradient shadow-sm mb-4 text-decoration-none"<?php echo $detailAttribute((int) $nextMatch['match_id']); ?>>
					<div class="card-body">
						<div class="d-flex justify-content-between align-items-center mb-2">
							<span class="badge text-bg-light"><i class="fa-solid fa-star me-1"></i><?php echo Text::_('COM_JOOMLEAGUE_TEAMPLAN_NEXT_MATCH_BADGE'); ?></span>
							<?php if ($plan['show_round'] && $config['programme_show_round']) : ?>
								<span class="badge rounded-pill text-bg-light"><?php echo htmlspecialchars($nextMatch['round_name'], ENT_QUOTES, 'UTF-8'); ?></span>
							<?php endif; ?>
						</div>
						<h2 class="h4 mb-3" data-jl-programme-teams data-jl-programme-own-first="<?php echo (int) $ownFirst($nextMatch); ?>"><?php echo $teamsMarkup($nextMatch); ?></h2>
						<div class="d-flex flex-wrap gap-3 align-items-center">
							<?php if (($dateText = $formatDateTime($nextMatch)) !== '') : ?><span class="fs-5 fw-semibold" data-jl-programme-date>
								<i class="fa-regular fa-calendar-days me-2"></i>
								<?php echo $escape($dateText); ?>
							</span><?php endif; ?>
							<?php if ($plan['show_venue'] && $config['programme_show_venue'] && $nextMatch['venue'] !== null && $nextMatch['venue'] !== '') : ?>
								<span class="fs-6"><i class="fa-solid fa-location-dot me-2"></i><?php echo htmlspecialchars((string) $nextMatch['venue'], ENT_QUOTES, 'UTF-8'); ?><?php echo $venueAlert($nextMatch); ?></span>
							<?php endif; ?>
							<?php if ($config['programme_show_slots'] && $nextMatch['paired']) : ?><span class="badge text-bg-light"><?php echo Text::_($nextMatch['is_home'] ? 'COM_JOOMLEAGUE_TEAMPLAN_HOME_LABEL' : 'COM_JOOMLEAGUE_TEAMPLAN_AWAY_LABEL'); ?></span><?php endif; ?>
							<?php $metadata($nextMatch); ?>
						</div>
					</div>
				</<?php echo $card; ?>>
				<?php $groupMarkup($nextMatch); ?>
				<?php $officialsMarkup($nextMatch); ?>
				<?php echo $opponentNavigation($nextMatch); ?>
			<?php endif; ?>

			<?php
			$renderCards = function (array $rows, string $sectionTitle, string $sectionIcon) use ($teamsMarkup, $ownFirst, $formatScore, $formatDateTime, $outcome, $plan, $config, $metadata, $escape, $card, $detailAttribute, $grouping, $segmentsMarkup, $favoriteClass, $favoriteAttribute, $opponentNavigation, $groupMarkup, $venueAlert, $officialsMarkup, $eventsMarkup) {
				if ($rows === []) {
					return;
				}
				?>
				<h2 class="h6 text-uppercase text-muted mt-4 mb-2" data-jl-programme-group="<?php echo $escape($grouping); ?>"><i class="<?php echo $sectionIcon; ?> me-2"></i><?php echo $escape($sectionTitle); ?></h2>
				<div class="row row-cols-1 row-cols-md-2 g-3 mb-3">
					<?php foreach ($rows as $match) :
						$borderColor = $match['played'] ? $outcome($match) : 'secondary-subtle';
						?>
						<div class="col">
								<<?php echo $card; ?> class="card h-100 shadow-sm border-start border-4 border-<?php echo $borderColor; ?> text-decoration-none text-body<?php echo $favoriteClass($match); ?>"<?php echo $detailAttribute((int) $match['match_id']) . $favoriteAttribute($match); ?>>
								<div class="card-body">
									<div class="d-flex justify-content-between align-items-start mb-2">
										<?php if ($plan['show_round'] && $config['programme_show_round']) : ?>
											<span class="badge rounded-pill text-bg-light border"><?php echo htmlspecialchars($match['round_name'], ENT_QUOTES, 'UTF-8'); ?></span>
										<?php else : ?>
											<span></span>
										<?php endif; ?>
										<?php if ($config['programme_show_slots'] && $match['paired']) : ?><span class="badge rounded-pill text-bg-secondary"><?php echo Text::_($match['is_home'] ? 'COM_JOOMLEAGUE_TEAMPLAN_HOME_SHORT' : 'COM_JOOMLEAGUE_TEAMPLAN_AWAY_SHORT'); ?></span><?php endif; ?>
									</div>
									<p class="card-text mb-2" data-jl-programme-teams data-jl-programme-own-first="<?php echo (int) $ownFirst($match); ?>"><?php echo $teamsMarkup($match); ?></p>
									<div class="d-flex justify-content-between align-items-end">
										<div class="text-muted small">
											<?php if (($dateText = $formatDateTime($match)) !== '') : ?><div data-jl-programme-date><i class="fa-regular fa-calendar-days me-1"></i> <?php echo $escape($dateText); ?></div><?php endif; ?>
											<?php if ($plan['show_venue'] && $config['programme_show_venue'] && $match['venue'] !== null && $match['venue'] !== '') : ?>
												<div><i class="fa-solid fa-location-dot me-1"></i> <?php echo htmlspecialchars((string) $match['venue'], ENT_QUOTES, 'UTF-8') . $venueAlert($match); ?></div>
											<?php endif; ?>
											<?php $metadata($match); ?>
										</div>
										<?php if ($match['played']) : ?>
											<span class="fs-4 fw-bold">
												<?php echo $ownFirst($match)
													? htmlspecialchars($formatScore($match['own_score'], $match['opponent_score']), ENT_QUOTES, 'UTF-8')
													: htmlspecialchars($formatScore($match['opponent_score'], $match['own_score']), ENT_QUOTES, 'UTF-8'); ?>
											</span>
										<?php endif; ?>
									</div>
									<?php echo $segmentsMarkup($match, $ownFirst($match)); ?>
									<?php echo $eventsMarkup($match); ?>
								</div>
							</<?php echo $card; ?>>
							<?php $groupMarkup($match); ?>
							<?php $officialsMarkup($match); ?>
							<?php echo $opponentNavigation($match); ?>
						</div>
					<?php endforeach; ?>
				</div>
				<?php
			};

			if ($grouping === 'status') {
				$renderCards($upcoming, Text::_('COM_JOOMLEAGUE_TEAMPLAN_SECTION_UPCOMING'), 'fa-regular fa-calendar-check');
				$renderCards($played, Text::_('COM_JOOMLEAGUE_TEAMPLAN_SECTION_PLAYED'), 'fa-solid fa-clock-rotate-left');
			} else {
				foreach ($groups as $groupTitle => $groupRows) {
					$renderCards($groupRows, (string) $groupTitle, $grouping === 'date' ? 'fa-regular fa-calendar-days' : 'fa-solid fa-list-ol');
				}
			}
			?>
		<?php endif; ?>

		<?php if ($plan['show_calendar'] && $config['programme_show_calendar'] && isset($plan['entry'])) :
			$calendarPath = 'index.php?option=com_joomleague&task=ical.download&project_id=' . (int) $plan['project_id'] . '&scope=entry&entry_id=' . (int) $plan['entry']->id;
			$calendarHttpUrl = rtrim(Uri::root(), '/') . '/' . ltrim(Route::_($calendarPath, false), '/');
			$calendarWebcalUrl = preg_replace('#^https?://#i', 'webcal://', $calendarHttpUrl);
			$calendarName = $entryName . ' - ' . (string) ($plan['project_name'] ?? '');
			$googleUrl = 'https://calendar.google.com/calendar/r?cid=' . rawurlencode($calendarWebcalUrl);
			$outlookParams = 'name=' . rawurlencode($calendarName) . '&url=' . rawurlencode($calendarWebcalUrl);
		?>
			<section class="card mt-4">
				<div class="card-body">
					<h2 class="h5 card-title"><span class="icon-calendar" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_TEAMPLAN_CALENDAR_TITLE'); ?></h2>
					<p class="card-text text-body-secondary small"><?php echo Text::_('COM_JOOMLEAGUE_TEAMPLAN_CALENDAR_DESC'); ?></p>
					<div class="d-flex flex-wrap gap-2">
						<a class="btn btn-outline-secondary" href="<?php echo htmlspecialchars($calendarHttpUrl, ENT_QUOTES, 'UTF-8'); ?>">
							<span class="icon-download" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_TEAMPLAN_CALENDAR_ICS'); ?>
						</a>
						<a class="btn btn-outline-primary" href="<?php echo htmlspecialchars($googleUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer">
							<span class="icon-calendar" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_TEAMPLAN_CALENDAR_GOOGLE'); ?>
						</a>
						<a class="btn btn-outline-primary" href="<?php echo htmlspecialchars($calendarWebcalUrl, ENT_QUOTES, 'UTF-8'); ?>">
							<span class="icon-calendar" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_TEAMPLAN_CALENDAR_APPLE'); ?>
						</a>
						<a class="btn btn-outline-primary" href="https://outlook.live.com/calendar/addcalendar?<?php echo htmlspecialchars($outlookParams, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer">
							<span class="icon-calendar" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_TEAMPLAN_CALENDAR_OUTLOOK'); ?>
						</a>
						<a class="btn btn-outline-primary" href="https://outlook.office.com/calendar/addcalendar?<?php echo htmlspecialchars($outlookParams, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer">
							<span class="icon-calendar" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_TEAMPLAN_CALENDAR_OFFICE'); ?>
						</a>
					</div>
				</div>
			</section>
		<?php endif; ?>
	<?php endif; ?>
</div>
