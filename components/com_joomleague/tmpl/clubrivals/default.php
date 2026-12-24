<?php

declare(strict_types=1);

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomleague\Component\Joomleague\Site\Service\PairedScoreSeparator;

defined('_JEXEC') or die;

/** @var Joomleague\Component\Joomleague\Site\View\Clubrivals\HtmlView $this */
$data = $this->rivals;
$menuQuery = !empty($data['menu_id']) ? ['Itemid' => (int) $data['menu_id']] : [];
// Links inside the balance keep the project whose template applies.
if ((int) ($data['template_project_id'] ?? 0) > 0) $menuQuery['project_id'] = (int) $data['template_project_id'];
$dateFormat = ($data['date_format'] ?? 'd.m.Y') ?: Text::_('DATE_FORMAT_LC3');
$projectTypeLabel = static function (string $code): string {
	$key = 'COM_JOOMLEAGUE_PROJECT_TYPE_' . strtoupper(str_replace('-', '_', $code));
	$value = Text::_($key);
	return $value === $key ? ($code !== '' ? ucwords(str_replace('_', ' ', $code)) : Text::_('COM_JOOMLEAGUE_CLUBRIVALS_UNSPECIFIED')) : $value;
};
$paginationState = $data['pagination_state'] ?? ['total' => 0, 'start' => 0, 'limit' => 25, 'requested_limit' => 25, 'search' => '', 'all_capped' => false];
$rangeFrom = $paginationState['total'] > 0 ? $paginationState['start'] + 1 : 0;
$rangeTo = min($paginationState['total'], $paginationState['start'] + $paginationState['limit']);
$sorting = $data['sorting'] ?? ['enabled' => false, 'column' => 'opponent', 'direction' => 'asc'];
$sortUrl = static function (string $column) use ($data, $paginationState, $sorting, $menuQuery): string {
	$direction = $sorting['column'] === $column && $sorting['direction'] === 'asc' ? 'desc' : 'asc';
	return Route::_('index.php?' . http_build_query([
		'option' => 'com_joomleague', 'view' => 'clubrivals', 'club_id' => (int) $data['club']->id,
		'filter_team_id' => (int) ($data['filters']['team_id'] ?? 0), 'filter_project_id' => (int) $data['filters']['project_id'], 'filter_season_id' => (int) $data['filters']['season_id'],
		'filter_project_type' => (string) $data['filters']['project_type'], 'filter_opponent_team_id' => (int) ($data['filters']['opponent_team_id'] ?? 0), 'filter_opponent_club_id' => (int) $data['filters']['opponent_club_id'],
		'filter_search' => (string) $paginationState['search'], 'limit' => (int) $paginationState['requested_limit'],
		'sort' => $column, 'direction' => $direction,
	] + $menuQuery));
};
$sortLabel = static function (string $label, string $column) use ($sorting, $sortUrl): string {
	if (!$sorting['enabled']) return htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
	$active = $sorting['column'] === $column;
	$icon = $active ? ($sorting['direction'] === 'asc' ? 'icon-arrow-up' : 'icon-arrow-down') : 'icon-sort';
	return '<a class="text-decoration-none text-body d-inline-flex align-items-center gap-1" href="' . $sortUrl($column) . '"><span>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</span><span class="' . $icon . '" aria-hidden="true"></span></a>';
};
?>
<div class="com-joomleague-clubrivals">
	<?php if (isset($data['error'])) : ?>
		<div class="alert alert-warning"><?php echo Text::_($data['error']); ?></div>
	<?php else : ?>
		<header class="border-bottom pb-3 mb-4 d-flex flex-wrap gap-3 align-items-center">
			<?php if ($data['club']->logo) : ?><img src="<?php echo htmlspecialchars((string) $data['club']->logo, ENT_QUOTES, 'UTF-8'); ?>" alt="" width="72" height="72" class="img-fluid"><?php endif; ?>
			<div><h1 class="mb-1"><?php echo Text::sprintf('COM_JOOMLEAGUE_CLUBRIVALS_PAGE_TITLE', htmlspecialchars((string) $data['club']->name, ENT_QUOTES, 'UTF-8')); ?></h1><p class="text-body-secondary mb-0"><?php echo Text::_('COM_JOOMLEAGUE_CLUBRIVALS_PAGE_DESC'); ?></p></div>
		</header>

		<form class="row g-3 align-items-end mb-4" method="get" action="<?php echo Route::_('index.php'); ?>">
			<?php if ($menuQuery !== []) : ?><input type="hidden" name="Itemid" value="<?php echo (int) $data['menu_id']; ?>"><?php endif; ?>
			<?php foreach (['opponent_club_id', 'opponent_team_id'] as $key) : ?><input type="hidden" name="filter_<?php echo $key; ?>" value="<?php echo (int) ($data['filters'][$key] ?? 0); ?>"><?php endforeach; ?>
			<input type="hidden" name="option" value="com_joomleague"><input type="hidden" name="view" value="clubrivals"><input type="hidden" name="club_id" value="<?php echo (int) $data['club']->id; ?>"><input type="hidden" name="start" value="0"><input type="hidden" name="sort" value="<?php echo htmlspecialchars($sorting['column'], ENT_QUOTES, 'UTF-8'); ?>"><input type="hidden" name="direction" value="<?php echo htmlspecialchars($sorting['direction'], ENT_QUOTES, 'UTF-8'); ?>">
			<?php echo LayoutHelper::render('history.teamfilter', ['data' => $data, 'id' => 'clubrivals-team', 'all_label' => Text::_('COM_JOOMLEAGUE_CLUBRIVALS_ALL_TEAMS')], JPATH_COMPONENT . '/layouts'); ?>
			<div class="col-12 col-md-4"><label class="form-label" for="clubrivals-project"><?php echo Text::_('COM_JOOMLEAGUE_CLUBRIVALS_FILTER_PROJECT'); ?></label><select class="form-select" id="clubrivals-project" name="filter_project_id"><option value="0"><?php echo Text::_('JALL'); ?></option><?php foreach ($data['options']['projects'] as $id => $name) : ?><option value="<?php echo (int) $id; ?>"<?php echo (int) $data['filters']['project_id'] === (int) $id ? ' selected' : ''; ?>><?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?></option><?php endforeach; ?></select></div>
			<div class="col-12 col-md-3"><label class="form-label" for="clubrivals-season"><?php echo Text::_('COM_JOOMLEAGUE_CLUBRIVALS_FILTER_SEASON'); ?></label><select class="form-select" id="clubrivals-season" name="filter_season_id"><option value="0"><?php echo Text::_('JALL'); ?></option><?php foreach ($data['options']['seasons'] as $id => $name) : ?><option value="<?php echo (int) $id; ?>"<?php echo (int) $data['filters']['season_id'] === (int) $id ? ' selected' : ''; ?>><?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?></option><?php endforeach; ?></select></div>
			<div class="col-12 col-md-3"><label class="form-label" for="clubrivals-type"><?php echo Text::_('COM_JOOMLEAGUE_CLUBRIVALS_FILTER_PROJECT_TYPE'); ?></label><select class="form-select" id="clubrivals-type" name="filter_project_type"><option value=""><?php echo Text::_('JALL'); ?></option><?php foreach ($data['options']['project_types'] as $value => $name) : ?><option value="<?php echo htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $data['filters']['project_type'] === $value ? ' selected' : ''; ?>><?php echo htmlspecialchars($projectTypeLabel($value), ENT_QUOTES, 'UTF-8'); ?></option><?php endforeach; ?></select></div>
			<div class="col-12 col-md-2 d-flex gap-2"><button class="btn btn-primary flex-grow-1" type="submit"><?php echo Text::_('COM_JOOMLEAGUE_CLUBRIVALS_FILTER_APPLY'); ?></button><a class="btn btn-outline-secondary" href="<?php echo Route::_('index.php?' . http_build_query(['option' => 'com_joomleague', 'view' => 'clubrivals', 'club_id' => (int) $data['club']->id] + $menuQuery)); ?>" title="<?php echo htmlspecialchars(Text::_('COM_JOOMLEAGUE_CLUBRIVALS_FILTER_RESET'), ENT_QUOTES, 'UTF-8'); ?>"><span class="icon-refresh" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('COM_JOOMLEAGUE_CLUBRIVALS_FILTER_RESET'); ?></span></a></div>
			<div class="col-12 col-md-6"><label class="form-label" for="clubrivals-search"><?php echo Text::_('COM_JOOMLEAGUE_CLUBRIVALS_FILTER_SEARCH'); ?></label><input class="form-control" id="clubrivals-search" name="filter_search" type="search" value="<?php echo htmlspecialchars((string) $paginationState['search'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="<?php echo Text::_('COM_JOOMLEAGUE_CLUBRIVALS_FILTER_SEARCH_HINT'); ?>"></div>
			<div class="col-7 col-md-3"><label class="form-label" for="clubrivals-limit"><?php echo Text::_('COM_JOOMLEAGUE_CLUBRIVALS_PAGE_SIZE'); ?></label><select class="form-select" id="clubrivals-limit" name="limit" onchange="this.form.submit()"><?php foreach ([10, 25, 50, 100, 0] as $size) : ?><option value="<?php echo $size; ?>"<?php echo (int) $paginationState['requested_limit'] === $size ? ' selected' : ''; ?>><?php echo $size === 0 ? Text::_('JALL') : $size; ?></option><?php endforeach; ?></select></div>
			<div class="col-5 col-md-3 text-end text-body-secondary pb-2" aria-live="polite"><?php echo Text::sprintf('COM_JOOMLEAGUE_CLUBRIVALS_RANGE', $rangeFrom, $rangeTo, (int) $paginationState['total']); ?></div>
		</form>
		<?php if ($paginationState['all_capped']) : ?><div class="alert alert-info"><?php echo Text::sprintf('COM_JOOMLEAGUE_CLUBRIVALS_ALL_LIMIT', 1000); ?></div><?php endif; ?>

		<?php if ($data['opponents'] === []) : ?>
			<div class="alert alert-info"><?php echo Text::_('COM_JOOMLEAGUE_CLUBRIVALS_EMPTY'); ?></div>
		<?php else : ?>
			<div class="table-responsive"><table class="table table-striped align-middle">
				<thead><tr><th><?php echo $sortLabel(Text::_('COM_JOOMLEAGUE_CLUBRIVALS_OPPONENT'), 'opponent'); ?></th><th class="text-center"><?php echo $sortLabel(Text::_('COM_JOOMLEAGUE_CLUBRIVALS_PLAYED'), 'played'); ?></th><th class="text-center"><?php echo $sortLabel(Text::_('COM_JOOMLEAGUE_CLUBRIVALS_WINS'), 'wins'); ?></th><th class="text-center"><?php echo $sortLabel(Text::_('COM_JOOMLEAGUE_CLUBRIVALS_DRAWS'), 'draws'); ?></th><th class="text-center"><?php echo $sortLabel(Text::_('COM_JOOMLEAGUE_CLUBRIVALS_LOSSES'), 'losses'); ?></th><th class="text-center"><?php echo $sortLabel(Text::_('COM_JOOMLEAGUE_CLUBRIVALS_SCORE'), 'score'); ?></th><th class="text-nowrap"><?php echo $sortLabel(Text::_('COM_JOOMLEAGUE_CLUBRIVALS_PERIOD'), 'period'); ?></th></tr></thead>
				<tbody><?php foreach ($data['opponents'] as $rival) : $favoriteRow = !empty($data['highlight_favorite']) && in_array((int) $rival['opponent_team_id'], array_map('intval', $data['favorite_team_ids'] ?? []), true); ?><tr<?php echo $favoriteRow ? ' class="table-warning fw-semibold" data-jl-rival-favorite' : ''; ?>><th scope="row"><a href="<?php echo Route::_('index.php?' . http_build_query([
					'option' => 'com_joomleague', 'view' => 'clubrivals', 'club_id' => (int) $data['club']->id,
					'filter_opponent_club_id' => (int) $rival['club_id'], 'filter_opponent_team_id' => (int) $rival['opponent_team_id'],
					'filter_team_id' => (int) $rival['team_id'] ?: (int) $data['filters']['team_id'],
					'filter_project_id' => (int) $data['filters']['project_id'], 'filter_season_id' => (int) $data['filters']['season_id'],
					'filter_project_type' => $data['filters']['project_type'], 'limit' => $paginationState['requested_limit'],
					'sort' => $sorting['column'], 'direction' => $sorting['direction'],
				] + $menuQuery)); ?>"><?php echo htmlspecialchars($rival['opponent_name'] ?? $rival['club_name'], ENT_QUOTES, 'UTF-8'); ?></a><?php
					$rivalLinks = [];
					$projectContext = (int) ($data['template_project_id'] ?? 0);
					$isFavoriteRival = in_array((int) $rival['opponent_team_id'], array_map('intval', $data['favorite_team_ids'] ?? []), true);
					// JL3 show_info_link=2: opponent links only for the favourite teams of the project in the link.
					$links = ($data['link_scope'] ?? 'all') === 'favorites' && !$isFavoriteRival ? array_fill_keys(array_keys($data['links']), false) : $data['links'];
					$projectEntry = (int) ($data['project_entries'][(int) $rival['opponent_team_id']] ?? 0);
					if ($links['team'] && (int) $rival['opponent_team_id'] > 0) $rivalLinks[] = ['index.php?option=com_joomleague&view=team&team_id=' . (int) $rival['opponent_team_id'] . ($projectContext > 0 ? '&project_id=' . $projectContext : ''), 'COM_JOOMLEAGUE_STANDINGS_LINK_TEAM'];
					if ($links['club'] && (int) $rival['club_id'] > 0) $rivalLinks[] = ['index.php?option=com_joomleague&view=club&club_id=' . (int) $rival['club_id'], 'COM_JOOMLEAGUE_STANDINGS_LINK_CLUB'];
					if ($links['rivals'] && (int) $rival['club_id'] > 0 && (int) $rival['opponent_team_id'] > 0) $rivalLinks[] = ['index.php?option=com_joomleague&view=clubrivals&club_id=' . (int) $rival['club_id'] . '&filter_team_id=' . (int) $rival['opponent_team_id'] . ((int) ($data['template_project_id'] ?? 0) > 0 ? '&project_id=' . (int) $data['template_project_id'] : ''), 'COM_JOOMLEAGUE_STANDINGS_LINK_RIVALS'];
					if ($projectEntry > 0 && $links['programme']) $rivalLinks[] = ['index.php?option=com_joomleague&view=teamplan&project_id=' . $projectContext . '&entry_id=' . $projectEntry, 'COM_JOOMLEAGUE_PARTICIPANT_OPEN_PROGRAM'];
					if ($projectContext > 0 && $links['club_programme'] && (int) $rival['club_id'] > 0) $rivalLinks[] = ['index.php?option=com_joomleague&view=clubplan&club_id=' . (int) $rival['club_id'] . '&project_id=' . $projectContext, 'COM_JOOMLEAGUE_CLUBPLAN_VIEW_TITLE'];
					if ($projectEntry > 0 && $links['progression']) $rivalLinks[] = ['index.php?option=com_joomleague&view=standingprogression&project_id=' . $projectContext . '&entry_id=' . $projectEntry, 'COM_JOOMLEAGUE_PROGRESSION_VIEW_TITLE'];
					if ($projectEntry > 0 && $links['statistics']) $rivalLinks[] = ['index.php?option=com_joomleague&view=participantstats&project_id=' . $projectContext . '&entry_id=' . $projectEntry, 'COM_JOOMLEAGUE_PARTICIPANT_OPEN_STATISTICS'];
					if ($rivalLinks !== []) : ?><div class="small fw-normal" data-jl-rival-links><?php foreach ($rivalLinks as [$rivalUrl, $rivalLabel]) : ?><a class="me-2" href="<?php echo Route::_($rivalUrl); ?>"><?php echo Text::_($rivalLabel); ?></a><?php endforeach; ?></div><?php endif; ?><?php if ($data['grouping'] === 'team' && (int) $data['filters']['team_id'] === 0) : ?><div class="small fw-normal text-body-secondary"><?php echo htmlspecialchars($rival['own_team_name'], ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?></th><td class="text-center"><?php echo (int) $rival['played']; ?></td><td class="text-center text-success"><?php echo (int) $rival['wins']; ?></td><td class="text-center"><?php echo (int) $rival['draws']; ?></td><td class="text-center text-danger"><?php echo (int) $rival['losses']; ?></td><td class="text-center fw-semibold"><?php echo htmlspecialchars($rival['scored'] . ':' . $rival['conceded'], ENT_QUOTES, 'UTF-8'); ?></td><td class="text-nowrap"><?php echo $rival['first_match'] ? HTMLHelper::_('date', $rival['first_match'], $dateFormat, $rival['first_timezone'] ?? 'UTC') : ''; ?><?php if ($rival['last_match'] && $rival['last_match'] !== $rival['first_match']) : ?> &ndash; <?php echo HTMLHelper::_('date', $rival['last_match'], $dateFormat, $rival['last_timezone'] ?? 'UTC'); ?><?php endif; ?></td></tr><?php endforeach; ?></tbody>
			</table></div>
			<?php if (($data['pagination']->pagesTotal ?? 1) > 1) : ?><div class="d-flex justify-content-center mt-4"><?php echo $data['pagination']->getPagesLinks(); ?></div><?php endif; ?>
		<?php endif; ?>

		<?php if (((int) $data['filters']['opponent_club_id'] > 0 || (int) ($data['filters']['opponent_team_id'] ?? 0) > 0) && $data['matches'] !== []) : ?>
			<h2 class="h4 mt-5"><?php echo Text::_('COM_JOOMLEAGUE_CLUBRIVALS_MATCH_HISTORY'); ?></h2>
			<?php if ($data['show_breakdowns']) : ?><?php echo LayoutHelper::render('history.rivalbreakdown', ['data' => $data, 'project_type_label' => $projectTypeLabel], JPATH_COMPONENT . '/layouts'); ?><?php endif; ?>
			<div class="table-responsive"><table class="table table-hover align-middle" data-rival-events><thead><tr><th><?php echo Text::_('COM_JOOMLEAGUE_CLUBRIVALS_DATE'); ?></th><th><?php echo Text::_('COM_JOOMLEAGUE_CLUBRIVALS_EVENT'); ?></th><th><?php echo Text::_('COM_JOOMLEAGUE_CLUBRIVALS_PROJECT'); ?></th><th class="text-center"><?php echo Text::_('COM_JOOMLEAGUE_CLUBRIVALS_RESULT'); ?></th></tr></thead><tbody>
			<?php foreach ($data['matches'] as $match) : ?><tr><td class="text-nowrap"><?php echo $match['scheduled_start'] ? HTMLHelper::_('date', $match['scheduled_start'], $dateFormat, $match['timezone']) : Text::_('COM_JOOMLEAGUE_CLUBRIVALS_DATE_UNKNOWN'); ?></td><th scope="row"><a href="<?php echo Route::_('index.php?option=com_joomleague&view=eventreport&event_id=' . (int) $match['match_id']); ?>"><?php echo htmlspecialchars($match['first_team_name'] . ' - ' . $match['second_team_name'], ENT_QUOTES, 'UTF-8'); ?></a><div class="small fw-normal text-body-secondary"><?php echo htmlspecialchars($match['match_label'], ENT_QUOTES, 'UTF-8'); ?></div></th><td><?php echo htmlspecialchars($match['project_name'], ENT_QUOTES, 'UTF-8'); ?><div class="small text-body-secondary"><?php echo htmlspecialchars($match['competition_name'] . ' · ' . $match['season_name'], ENT_QUOTES, 'UTF-8'); ?></div></td><td class="text-center"><span class="badge text-bg-<?php echo $match['outcome'] === 'win' ? 'success' : ($match['outcome'] === 'loss' ? 'danger' : 'secondary'); ?>"><?php echo htmlspecialchars($match['first_score'] . PairedScoreSeparator::symbol($this->overallByProject[(int) $match['project_id']]['paired_score_separator'] ?? null) . $match['second_score'], ENT_QUOTES, 'UTF-8'); ?></span></td></tr><?php endforeach; ?>
			</tbody></table></div>
			<?php if (($data['detail_pagination']->pagesTotal ?? 1) > 1) : ?><div class="d-flex justify-content-center mt-4"><?php echo $data['detail_pagination']->getPagesLinks(); ?></div><?php endif; ?>
		<?php endif; ?>
	<?php endif; ?>
</div>
