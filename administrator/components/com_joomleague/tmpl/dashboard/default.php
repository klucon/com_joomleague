<?php

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/**
 * JoomLeague dashboard: a calm, neutral overview of what is in the system,
 * an explanation of what each area is called, and (if a home club is
 * configured) a plain shortcut back to that club's own schedule. Nothing
 * here is red or urgent - if the admin wants a work queue of open issues,
 * that is a deliberately separate concern, not something this page also
 * tries to be. The schedule shortcut deliberately avoids sport-specific
 * words like "match": a JoomLeague installation might just as well be
 * tracking a cycling race or a chess tournament.
 */
// Main actions: the areas used every week, with their counts.
$actions = [
	['projects', 'COM_JOOMLEAGUE_PROJECTS_TITLE', 'COM_JOOMLEAGUE_DASHBOARD_ACTION_PROJECTS_DESC', 'folder-open', 'projects', 'matches'],
	['clubs', 'COM_JOOMLEAGUE_DASHBOARD_ACTION_CLUBS', 'COM_JOOMLEAGUE_DASHBOARD_ACTION_CLUBS_DESC', 'shield', 'clubs', 'teams'],
	['persons', 'COM_JOOMLEAGUE_PERSONS_TITLE', 'COM_JOOMLEAGUE_DASHBOARD_ACTION_PERSONS_DESC', 'user', 'persons', null],
	['migrations', 'COM_JOOMLEAGUE_MIGRATIONS_TITLE', 'COM_JOOMLEAGUE_DASHBOARD_DESC_DATA_MIGRATION', 'refresh', null, null],
];
$secondaryCount = ['matches' => 'COM_JOOMLEAGUE_DASHBOARD_OVERVIEW_MATCHES', 'teams' => 'COM_JOOMLEAGUE_DASHBOARD_OVERVIEW_TEAMS'];
// Complete index of every area, in three columns of similar height.
$explore = [
	'COM_JOOMLEAGUE_DASHBOARD_GROUP_COMPETITIONS_ORGANISATIONS' => [
		['projects', 'COM_JOOMLEAGUE_PROJECTS_TITLE', 'COM_JOOMLEAGUE_DASHBOARD_DESC_PROJECTS', 'folder-open'],
		['competitions', 'COM_JOOMLEAGUE_COMPETITIONS_TITLE', 'COM_JOOMLEAGUE_DASHBOARD_DESC_COMPETITIONS', 'flag'],
		['seasons', 'COM_JOOMLEAGUE_SEASONS_TITLE', 'COM_JOOMLEAGUE_DASHBOARD_DESC_SEASONS', 'calendar'],
		['clubs', 'COM_JOOMLEAGUE_CLUBS_TITLE', 'COM_JOOMLEAGUE_DASHBOARD_DESC_CLUBS', 'shield'],
		['teams', 'COM_JOOMLEAGUE_TEAMS_TITLE', 'COM_JOOMLEAGUE_DASHBOARD_DESC_TEAMS', 'users'],
		['persons', 'COM_JOOMLEAGUE_PERSONS_TITLE', 'COM_JOOMLEAGUE_DASHBOARD_DESC_PERSONS', 'user'],
		['venues', 'COM_JOOMLEAGUE_VENUES_TITLE', 'COM_JOOMLEAGUE_DASHBOARD_DESC_VENUES', 'location'],
	],
	'COM_JOOMLEAGUE_DASHBOARD_GROUP_SPORT' => [
		['sporttypes', 'COM_JOOMLEAGUE_SPORTTYPES_TITLE', 'COM_JOOMLEAGUE_DASHBOARD_DESC_SPORTTYPES', 'options'],
		['sportprofiles', 'COM_JOOMLEAGUE_SPORTPROFILES_TITLE', 'COM_JOOMLEAGUE_DASHBOARD_DESC_SPORTPROFILES', 'puzzle-piece'],
		['sportcategories', 'COM_JOOMLEAGUE_SPORTCATEGORIES_TITLE', 'COM_JOOMLEAGUE_SPORTCATEGORIES_DESC', 'folder'],
		['positions', 'COM_JOOMLEAGUE_POSITIONS_TITLE', 'COM_JOOMLEAGUE_DASHBOARD_DESC_POSITIONS', 'address'],
		['events', 'COM_JOOMLEAGUE_EVENTS_TITLE', 'COM_JOOMLEAGUE_DASHBOARD_DESC_EVENTS', 'bolt'],
		['statistics', 'COM_JOOMLEAGUE_STATISTICS_TITLE', 'COM_JOOMLEAGUE_DASHBOARD_DESC_STATISTICS', 'chart'],
	],
	'COM_JOOMLEAGUE_DASHBOARD_GROUP_DISPLAY_SYSTEM' => [
		['templates', 'COM_JOOMLEAGUE_TEMPLATES_TITLE', 'COM_JOOMLEAGUE_DASHBOARD_DESC_TEMPLATES', 'palette'],
		['index.php?option=com_fields&view=fields&context=com_joomleague.project', 'COM_JOOMLEAGUE_DASHBOARD_CUSTOM_FIELDS_TITLE', 'COM_JOOMLEAGUE_DASHBOARD_DESC_CUSTOM_FIELDS', 'list'],
		['tools', 'COM_JOOMLEAGUE_TOOLS_TITLE', 'COM_JOOMLEAGUE_DASHBOARD_DESC_TOOLS_IMPORT', 'wrench'],
		['migrations', 'COM_JOOMLEAGUE_MIGRATIONS_TITLE', 'COM_JOOMLEAGUE_DASHBOARD_DESC_DATA_MIGRATION', 'refresh'],
	],
];
$isEmpty = array_sum(array_map('intval', $this->overview)) === 0;
$firstSteps = [
	['sporttypes', 'COM_JOOMLEAGUE_DASHBOARD_FIRST_STEP_SPORT'],
	['projects', 'COM_JOOMLEAGUE_DASHBOARD_FIRST_STEP_PROJECT'],
	['clubs', 'COM_JOOMLEAGUE_DASHBOARD_FIRST_STEP_CLUBS'],
];
$link = static fn (string $view): string => Route::_(str_starts_with($view, 'index.php?') ? $view : 'index.php?option=com_joomleague&view=' . $view);
$tasksBadge = function () : string {
	return $this->openMigrationTasks > 0
		? ' <span class="badge text-bg-warning ms-1" data-dashboard-migration-tasks>' . Text::sprintf('COM_JOOMLEAGUE_DASHBOARD_MIGRATION_OPEN_TASKS', $this->openMigrationTasks) . '</span>'
		: '';
};
$formatMatchDate = static function (?string $utc): string {
	if (!$utc) {
		return '';
	}

	$timezone = (string) Factory::getApplication()->get('offset', 'UTC');

	return Factory::getDate($utc, 'UTC')->setTimezone(new \DateTimeZone($timezone))->format(Text::_('COM_JOOMLEAGUE_DATETIME_FORMAT'));
};
$clubMatchHref = static function (array $match, string $target): string {
	return match ($target) {
		'round' => Route::_('index.php?option=com_joomleague&view=matches&round_id=' . $match['round_id']),
		'project' => Route::_('index.php?option=com_joomleague&view=projectpanel&project_id=' . $match['project_id']),
		default => Route::_('index.php?option=com_joomleague&task=match.edit&id=' . $match['id'] . '&round_id=' . $match['round_id']),
	};
};
$clubMatchTile = function (array $match) use ($formatMatchDate, $clubMatchHref): string {
	$dateLine = $this->escape($formatMatchDate($match['scheduled_start']) ?: Text::_('JNONE'));
	if ($match['played_without_result']) {
		$dateLine .= ' &middot; <span class="badge text-bg-light border">' . Text::_('COM_JOOMLEAGUE_DASHBOARD_CLUB_MATCH_NO_RESULT') . '</span>';
	}
	$homeClass = $match['our_slot'] === 1 ? ' class="fw-semibold"' : '';
	$awayClass = $match['our_slot'] === 2 ? ' class="fw-semibold"' : '';

	return '<a class="text-decoration-none text-body d-block h-100" data-club-match-id="' . (int) $match['id'] . '" href="' . $clubMatchHref($match, $this->clubMatchLinkTarget) . '">'
		. '<div class="border rounded p-2 h-100 text-center">'
		. '<div class="small text-body-secondary text-truncate mb-1">' . $dateLine . '</div>'
		. '<div class="text-truncate mb-1"><span' . $homeClass . '>' . $this->escape($match['home'] ?: Text::_('JNONE')) . '</span> &ndash; <span' . $awayClass . '>' . $this->escape($match['away'] ?: Text::_('JNONE')) . '</span></div>'
		. '<div class="small text-body-secondary text-truncate">' . $this->escape($match['project_name']) . '</div>'
		. '</div></a>';
};
?>
<style>
	.jl-dash { --jl-accent: var(--bs-link-color, #2a69b8); --jl-fill: var(--bs-primary, #2a69b8); --jl-line: var(--bs-border-color-translucent, rgba(0, 0, 0, .175)); --jl-muted: var(--bs-body-color); }
	[data-color-scheme="dark"] .jl-dash, [data-bs-theme="dark"] .jl-dash { --jl-accent: #8bb9fe; }
	.jl-dash .jl-muted { color: var(--jl-muted); opacity: .87; }
	.jl-dash a:focus-visible { outline: 3px solid var(--jl-accent); outline-offset: 2px; border-radius: .375rem; }
	.jl-dash-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: 1.25rem; }
	.jl-dash-version { font-size: .875rem; border: 1px solid var(--jl-line); border-radius: 2rem; padding: .2rem .8rem; }
	.jl-dash-steps { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem 1.5rem; padding: .75rem 1rem; margin-bottom: 1.25rem; border: 1px solid var(--jl-line); border-radius: .5rem; }
	.jl-dash-steps a { display: inline-flex; align-items: center; gap: .5rem; font-weight: 600; color: inherit; text-decoration: none; }
	.jl-dash-steps a:hover .jl-dash-step-label { text-decoration: underline; }
	.jl-dash-num { display: inline-flex; align-items: center; justify-content: center; width: 1.6rem; height: 1.6rem; border-radius: 50%; background: var(--jl-fill); color: #fff; font-size: .875rem; font-weight: 700; }
	.jl-dash-steps .jl-dash-migrate { margin-inline-start: auto; }
	.jl-dash-steps .jl-dash-migrate a { font-weight: 600; text-decoration: underline; }
	.jl-dash-actions { display: grid; grid-template-columns: repeat(auto-fit, minmax(15rem, 1fr)); gap: 1rem; margin-bottom: 1.5rem; }
	.jl-dash-action { display: flex; flex-direction: column; gap: .5rem; padding: 1.25rem; border: 1px solid var(--jl-line); border-top: 4px solid var(--jl-fill); border-radius: .5rem; background: var(--bs-tertiary-bg, var(--bs-body-bg)); color: inherit; text-decoration: none; transition: transform .15s, box-shadow .15s; }
	.jl-dash-action:hover { transform: translateY(-2px); box-shadow: 0 .5rem 1.25rem rgba(0, 0, 0, .25); color: inherit; }
	@media (prefers-reduced-motion: reduce) { .jl-dash-action, .jl-dash-action:hover { transition: none; transform: none; } }
	.jl-dash-action-top { display: flex; align-items: center; gap: .875rem; }
	.jl-dash-icon { display: inline-flex; align-items: center; justify-content: center; flex: none; width: 3rem; height: 3rem; border-radius: 50%; background: rgba(var(--bs-primary-rgb, 42, 105, 184), .18); color: var(--jl-accent); font-size: 1.35rem; }
	.jl-dash-action-title { font-size: 1.125rem; font-weight: 700; margin: 0; }
	.jl-dash-count { margin-inline-start: auto; font-size: 2rem; font-weight: 700; line-height: 1; }
	.jl-dash-action p { font-size: .9375rem; margin: 0; }
	.jl-dash-open { margin-top: auto; padding-top: .25rem; font-weight: 600; color: var(--jl-accent); }
	.jl-dash-action:hover .jl-dash-open { text-decoration: underline; }
	.jl-dash-index { display: grid; grid-template-columns: repeat(auto-fit, minmax(19rem, 1fr)); gap: 1.5rem; margin-bottom: 1.5rem; align-items: start; }
	.jl-dash-group h2 { font-size: .9375rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; margin: 0 0 .5rem; padding: 0 .75rem .5rem; border-bottom: 2px solid var(--jl-fill); }
	.jl-dash-group ul { list-style: none; margin: 0; padding: 0; }
	.jl-dash-group li + li { border-top: 1px solid var(--jl-line); }
	.jl-dash-group a { display: flex; gap: .875rem; align-items: flex-start; padding: .625rem .75rem; color: inherit; text-decoration: none; border-radius: .375rem; }
	.jl-dash-group a:hover { background: rgba(var(--bs-primary-rgb, 42, 105, 184), .12); }
	.jl-dash-group a:hover .jl-dash-item-title { text-decoration: underline; }
	.jl-dash-group [class^="icon-"] { flex: none; width: 1.25rem; margin-top: .2rem; text-align: center; color: var(--jl-accent); }
	.jl-dash-item-title { display: block; font-weight: 600; font-size: 1rem; }
	.jl-dash-item-desc { display: block; font-size: .875rem; line-height: 1.45; }
	.jl-dash .badge { font-size: .8125rem; }
</style>
<div class="container-fluid jl-dash">
	<div class="jl-dash-head">
		<?php echo HTMLHelper::_('image', Uri::root(true) . '/media/com_joomleague/brand/joomleague-logo.png', 'JoomLeague', ['class' => 'img-fluid', 'width' => 256, 'height' => 80, 'decoding' => 'async'], false, -1); ?>
		<span class="jl-dash-version" data-installed-version>
			<?php echo Text::sprintf(
				'COM_JOOMLEAGUE_DASHBOARD_INSTALLED_VERSION',
				$this->escape($this->installedVersion !== '' ? $this->installedVersion : Text::_('JUNKNOWN'))
			); ?>
		</span>
	</div>
	<?php // ---- First steps: a slim bar while the installation holds no data yet ----- ?>
	<?php if ($isEmpty) : ?>
		<nav class="jl-dash-steps" aria-label="<?php echo $this->escape(Text::_('COM_JOOMLEAGUE_DASHBOARD_FIRST_STEPS_TITLE')); ?>" data-dashboard-first-steps>
			<strong><?php echo Text::_('COM_JOOMLEAGUE_DASHBOARD_FIRST_STEPS_TITLE'); ?></strong>
			<?php foreach ($firstSteps as $number => [$view, $title]) : ?>
				<a href="<?php echo $link($view); ?>"><span class="jl-dash-num" aria-hidden="true"><?php echo $number + 1; ?></span><span class="jl-dash-step-label"><?php echo Text::_($title); ?></span></a>
			<?php endforeach; ?>
			<span class="jl-dash-migrate jl-muted"><?php echo Text::_('COM_JOOMLEAGUE_DASHBOARD_FIRST_STEPS_MIGRATION'); ?>
				<a href="<?php echo $link('migrations'); ?>"><?php echo Text::_('COM_JOOMLEAGUE_MIGRATIONS_TITLE'); ?></a></span>
		</nav>
	<?php endif; ?>
	<?php // ---- Main actions: the weekly work, with a calm count ------------------------ ?>
	<div class="jl-dash-actions" data-dashboard-actions>
		<?php foreach ($actions as [$view, $title, $desc, $icon, $countKey, $secondKey]) : ?>
			<a class="jl-dash-action" href="<?php echo $link($view); ?>">
				<span class="jl-dash-action-top">
					<span class="jl-dash-icon"><span class="icon-<?php echo $icon; ?>" aria-hidden="true"></span></span>
					<span class="jl-dash-action-title"><?php echo Text::_($title); ?></span>
					<?php if ($countKey !== null && !$isEmpty) : ?>
						<span class="jl-dash-count"><?php echo (int) ($this->overview[$countKey] ?? 0); ?></span>
					<?php endif; ?>
				</span>
				<?php echo $view === 'migrations' ? '<span>' . $tasksBadge() . '</span>' : ''; ?>
				<p class="jl-muted"><?php echo Text::_($desc); ?>
					<?php if ($secondKey !== null && !$isEmpty) : ?>
						<br><?php echo (int) ($this->overview[$secondKey] ?? 0) . ' ' . $this->escape(Text::_($secondaryCount[$secondKey])); ?>
					<?php endif; ?>
				</p>
				<span class="jl-dash-open"><?php echo Text::_('COM_JOOMLEAGUE_DASHBOARD_OPEN'); ?> <span aria-hidden="true">&rarr;</span></span>
			</a>
		<?php endforeach; ?>
	</div>

	<?php // ---- Club schedule: a shortcut for the configured home club, nothing more ---- ?>
	<?php if ($this->siteClub !== null && $this->clubScheduleDisplay !== 'hide' && $this->clubMatches !== []) : ?>
		<div class="card mb-4" data-club-schedule>
			<div class="card-header"><h2 class="h5 mb-0"><?php echo Text::sprintf('COM_JOOMLEAGUE_DASHBOARD_CLUB_MATCHES_TITLE', $this->escape($this->siteClub['name'])); ?></h2></div>
			<div class="card-body">
				<?php if ($this->clubScheduleDisplay === 'collapse') : ?>
					<?php $firstRow = array_slice($this->clubMatches, 0, 5); $rest = array_slice($this->clubMatches, 5); ?>
					<div class="row row-cols-2 row-cols-md-3 row-cols-lg-4 row-cols-xl-5 g-3">
						<?php foreach ($firstRow as $match) : ?>
							<div class="col"><?php echo $clubMatchTile($match); ?></div>
						<?php endforeach; ?>
					</div>
					<?php if ($rest !== []) : ?>
						<div class="collapse mt-3" id="club-schedule-more">
							<div class="row row-cols-2 row-cols-md-3 row-cols-lg-4 row-cols-xl-5 g-3">
								<?php foreach ($rest as $match) : ?>
									<div class="col"><?php echo $clubMatchTile($match); ?></div>
								<?php endforeach; ?>
							</div>
						</div>
						<div class="text-center mt-3">
							<a id="club-schedule-toggle" class="btn btn-sm btn-outline-secondary" href="#club-schedule-more" role="button" data-bs-toggle="collapse" aria-expanded="false" aria-controls="club-schedule-more">
								<span class="icon-chevron-down club-schedule-toggle-collapsed" aria-hidden="true"></span><span class="icon-chevron-down club-schedule-toggle-collapsed" aria-hidden="true"></span>
								<span class="icon-chevron-up club-schedule-toggle-expanded" aria-hidden="true"></span><span class="icon-chevron-up club-schedule-toggle-expanded" aria-hidden="true"></span>
								<span class="visually-hidden"><?php echo Text::_('COM_JOOMLEAGUE_DASHBOARD_CLUB_MATCHES_SHOW_MORE'); ?></span>
							</a>
						</div>
						<style>
							#club-schedule-toggle .club-schedule-toggle-expanded { display: none; }
							#club-schedule-toggle[aria-expanded="true"] .club-schedule-toggle-collapsed { display: none; }
							#club-schedule-toggle[aria-expanded="true"] .club-schedule-toggle-expanded { display: inline-block; }
						</style>
					<?php endif; ?>
				<?php else : ?>
					<div class="row row-cols-2 row-cols-md-3 row-cols-lg-4 row-cols-xl-5 g-3">
						<?php foreach ($this->clubMatches as $match) : ?>
							<div class="col"><?php echo $clubMatchTile($match); ?></div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
	<?php endif; ?>

	<?php // ---- Index: every area, one compact entry each -------------------------------- ?>
	<div class="jl-dash-index">
		<?php foreach ($explore as $groupLabel => $items) : ?>
			<section class="jl-dash-group">
				<h2><?php echo Text::_($groupLabel); ?></h2>
				<ul>
					<?php foreach ($items as [$view, $label, $desc, $icon]) : ?>
						<li>
							<a href="<?php echo $link($view); ?>">
								<span class="icon-<?php echo $icon; ?>" aria-hidden="true"></span>
								<span><span class="jl-dash-item-title"><?php echo Text::_($label); ?><?php echo $view === 'migrations' ? $tasksBadge() : ''; ?></span><span class="jl-dash-item-desc jl-muted"><?php echo Text::_($desc); ?></span></span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endforeach; ?>
	</div>
</div>
