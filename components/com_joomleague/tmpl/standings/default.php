<?php

declare(strict_types=1);

/**
 * @package     Joomleague.Site
 * @subpackage  com_joomleague
 *
 * @copyright   (C) 2026 Ondřej Klučka (https://klucon.cz). All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomleague\Component\Joomleague\Administrator\Service\StandingsZoneRanges;
use Joomleague\Component\Joomleague\Site\Service\StandingsPresentationSort;

defined('_JEXEC') or die;

/** @var Joomleague\Component\Joomleague\Site\View\Standings\HtmlView $this */
$standings = $this->standings;
$translateCode = static function (string $prefix, string $code): string {
	$key = $prefix . strtoupper($code);
	$translated = Text::_($key);

	return $translated === $key ? ucwords(str_replace('_', ' ', $code)) : $translated;
};
?>
<div class="com-joomleague-standings">
	<?php if (isset($standings['error'])) : ?>
		<div class="alert alert-warning"><?php echo Text::_($standings['error']); ?></div>
	<?php else : ?>
		<?php
		$fromRound = (int) ($standings['from_round_id'] ?? 0);
		$throughRound = (int) ($standings['through_round_id'] ?? 0);
		$showPrevious = (bool) ($standings['show_previous_position'] ?? false);
		$roundQuery = $throughRound > 0 ? '&from_round_id=' . $fromRound . '&through_round_id=' . $throughRound : '';
		?>
		<?php echo \Joomla\CMS\Layout\LayoutHelper::render('joomleague.projectheading', ['project' => $standings['project'], 'view' => 'standings', 'group' => $standings['group'] ?? null, 'stage_id' => $standings['stage']->id ?? 0], JPATH_ROOT . '/components/com_joomleague/layouts'); ?>
		<?php if ($this->templateConfig['show_standings_heading'] ?? true) : ?>
			<h1 class="com-joomleague-standings__title"><?php echo htmlspecialchars((string) ($standings['page_heading'] ?? $standings['project']->name), ENT_QUOTES, 'UTF-8'); ?></h1>
		<?php endif; ?>
		<p class="text-body-secondary mb-3">
			<?php echo htmlspecialchars($translateCode('COM_JOOMLEAGUE_STANDINGS_TYPE_', (string) $standings['standings_type']), ENT_QUOTES, 'UTF-8'); ?>
			<?php if ($standings['stage'] !== null) : ?>
				<span aria-hidden="true"> · </span><?php echo htmlspecialchars((string) $standings['stage']->name, ENT_QUOTES, 'UTF-8'); ?>
			<?php endif; ?>
		</p>
		<?php if (!empty($standings['available_groups'])) : ?>
			<nav class="nav nav-pills flex-wrap gap-2 mb-3" aria-label="<?php echo htmlspecialchars(Text::_('COM_JOOMLEAGUE_PUBLIC_GROUP_LABEL'), ENT_QUOTES, 'UTF-8'); ?>">
				<?php foreach (array_merge([(object) ['id' => 0, 'name' => Text::_('COM_JOOMLEAGUE_PUBLIC_GROUP_ALL')]], $standings['available_groups']) as $availableGroup) : ?>
					<?php $selectedGroup = (int) $availableGroup->id === (int) ($standings['group']->id ?? 0); ?>
					<a class="nav-link<?php echo $selectedGroup ? ' active' : ''; ?>" href="<?php echo Route::_('index.php?option=com_joomleague&view=standings&project_id=' . (int) $standings['project']->id . '&stage_id=' . (int) $standings['stage']->id . '&group_id=' . (int) $availableGroup->id . '&scope=' . rawurlencode((string) $standings['scope']) . $roundQuery); ?>"<?php echo $selectedGroup ? ' aria-current="page"' : ''; ?>><?php echo htmlspecialchars((string) $availableGroup->name, ENT_QUOTES, 'UTF-8'); ?></a>
				<?php endforeach; ?>
			</nav>
		<?php endif; ?>
		<?php if (($this->templateConfig['show_filters'] ?? true) && ($this->templateConfig['show_scope_navigation'] ?? true) && \count($standings['available_scopes']) > 1) : ?>
			<nav class="nav nav-tabs mb-3" aria-label="<?php echo htmlspecialchars(Text::_('COM_JOOMLEAGUE_STANDINGS_SCOPE_NAV_LABEL'), ENT_QUOTES, 'UTF-8'); ?>">
				<?php foreach ($standings['available_scopes'] as $availableScope) : ?>
					<a class="nav-link<?php echo $availableScope === $standings['scope'] ? ' active' : ''; ?>"
						href="<?php echo Route::_('index.php?option=com_joomleague&view=standings&project_id=' . (int) $standings['project']->id . ($standings['stage'] !== null ? '&stage_id=' . (int) $standings['stage']->id : '') . (!empty($standings['group']) ? '&group_id=' . (int) $standings['group']->id : '') . '&scope=' . rawurlencode((string) $availableScope) . $roundQuery); ?>"
						<?php echo $availableScope === $standings['scope'] ? ' aria-current="page"' : ''; ?>><?php echo htmlspecialchars($translateCode('COM_JOOMLEAGUE_STANDINGS_SCOPE_', (string) $availableScope), ENT_QUOTES, 'UTF-8'); ?></a>
				<?php endforeach; ?>
			</nav>
		<?php endif; ?>
		<?php
		$columns = $standings['columns'];
		$columnCount = \count($columns);
		$shortLabels = (bool) ($standings['short_labels'] ?? false);
		$shortLabelTooltips = $shortLabels && (bool) ($standings['short_label_tooltips'] ?? true);
		$responsiveColumns = (bool) ($standings['responsive_columns'] ?? false);
		$formEnabled = (bool) ($standings['form_enabled'] ?? false);
		$form = $standings['form'] ?? [];
		$sort = $standings['table_sort'] ?? null;
		$sortAttribute = static fn (string $key): string => ($sort['key'] ?? null) === $key
			? ' aria-sort="' . ($sort['direction'] === 'asc' ? 'ascending' : 'descending') . '"' : '';
		$sortLabel = static function (string $label, string $key, string $firstDirection = 'asc') use ($sort, $standings, $roundQuery): string {
			$text = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
			if ($sort === null) {
				return $text;
			}

			$active = $sort['key'] === $key;
			$direction = $active ? ($sort['direction'] === 'asc' ? 'desc' : 'asc') : $firstDirection;
			$link = 'index.php?option=com_joomleague&view=standings&project_id=' . (int) $standings['project']->id
				. ($standings['stage'] !== null ? '&stage_id=' . (int) $standings['stage']->id : '')
				. (!empty($standings['group']) ? '&group_id=' . (int) $standings['group']->id : '')
				. '&scope=' . rawurlencode((string) $standings['scope'])
				. ($sort['item_id'] > 0 ? '&Itemid=' . $sort['item_id'] : '')
				. '&table_sort=' . rawurlencode($key) . '&table_direction=' . $direction . $roundQuery;
			$arrow = $active ? ($sort['direction'] === 'asc' ? ' &#8593;' : ' &#8595;') : '';

			return '<a class="link-body-emphasis" href="' . Route::_($link) . '">' . $text . '<span aria-hidden="true">' . $arrow . '</span></a>';
		};

		// Text::_() returns the key unchanged when it isn't defined — used
		// here to fall back from a "_SHORT"/"_COMBINED" variant to the base
		// metric label instead of ever printing a raw, untranslated key.
		$resolveLabel = static function (string $key): ?string {
			$text = Text::_($key);
			return $text === $key ? null : $text;
		};
		$columnBaseKey = static fn (array $column): string => 'COM_JOOMLEAGUE_STANDING_METRIC_' . strtoupper($column['type'] === 'combined' ? $column['prefix'] . '_combined' : $column['code']);
		$columnFullLabel = static function (array $column) use ($resolveLabel, $columnBaseKey): string {
			if (isset($column['custom_label'])) return (string) $column['custom_label'];
			if ($column['type'] === 'recent_results') return Text::_('COM_JOOMLEAGUE_STANDINGS_COLUMN_FORM');
			if (isset($column['default_label']) && $resolveLabel($columnBaseKey($column)) === null) return (string) $column['default_label'];
			$base = $columnBaseKey($column);
			return $resolveLabel($base) ?? $base;
		};
		$columnLabel = static function (array $column) use ($shortLabels, $resolveLabel, $columnBaseKey, $columnFullLabel): string {
			if (isset($column['custom_label'])) return (string) $column['custom_label'];
			if ($shortLabels) {
				$short = $resolveLabel($columnBaseKey($column) . '_SHORT');
				if ($short !== null) {
					return $short;
				}
			}
			return $columnFullLabel($column);
		};
		// Only worth a tooltip when the short form actually differs from the
		// full label — no point hovering "Hráno" to learn it means "Hráno".
		$columnTooltipAttr = static function (array $column) use ($shortLabelTooltips, $columnLabel, $columnFullLabel): string {
			if (!$shortLabelTooltips) {
				return '';
			}
			$short = $columnLabel($column);
			$full = $columnFullLabel($column);
			return $short !== $full ? ' title="' . htmlspecialchars($full, ENT_QUOTES, 'UTF-8') . '"' : '';
		};

		$formHeaderFull = Text::_('COM_JOOMLEAGUE_STANDINGS_COLUMN_FORM');
		$formHeaderLabel = $shortLabels ? ($resolveLabel('COM_JOOMLEAGUE_STANDINGS_COLUMN_FORM_SHORT') ?? $formHeaderFull) : $formHeaderFull;
		$formHeaderTooltip = ($shortLabelTooltips && $formHeaderLabel !== $formHeaderFull) ? ' title="' . htmlspecialchars($formHeaderFull, ENT_QUOTES, 'UTF-8') . '"' : '';

		// Responsive mode keeps rank, entry, form and only the LAST column
		// always visible; earlier columns collapse below the "md" breakpoint
		// instead of forcing the table to scroll sideways.
		$responsiveClass = static fn (int $columnIndex): string => $responsiveColumns && $columnIndex < $columnCount - 1 ? ' d-none d-md-table-cell' : '';
		$formatValue = static function (mixed $value, array $column): string {
			if ($value === null) {
				return Text::_('JNONE');
			}

			$code = (string) ($column['code'] ?? '');
			if ($code === 'elapsed' && is_numeric($value)) {
				$seconds = max(0, (int) round((float) $value));
				$hours = intdiv($seconds, 3600);
				return sprintf('%d:%02d:%02d', $hours, intdiv($seconds % 3600, 60), $seconds % 60);
			}

			return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
		};
		?>
		<?php if (!empty($standings['available_rounds'])) : ?>
			<?php
			$historyRoute = 'index.php?option=com_joomleague&view=standings&project_id=' . (int) $standings['project']->id
				. ($standings['stage'] !== null ? '&stage_id=' . (int) $standings['stage']->id : '')
				. '&group_id=' . (int) ($standings['group']->id ?? 0) . '&scope=' . rawurlencode((string) $standings['scope'])
				. (($standings['menu_item_id'] ?? 0) > 0 ? '&Itemid=' . (int) $standings['menu_item_id'] : '');
			?>
			<?php if (!empty($standings['round_halves'])) : ?>
				<nav class="nav nav-pills flex-wrap gap-2 mb-3" aria-label="<?php echo htmlspecialchars(Text::_('COM_JOOMLEAGUE_STANDINGS_HISTORY_HALVES'), ENT_QUOTES, 'UTF-8'); ?>">
					<?php foreach (['first' => 'COM_JOOMLEAGUE_STANDINGS_HISTORY_FIRST_HALF', 'second' => 'COM_JOOMLEAGUE_STANDINGS_HISTORY_SECOND_HALF'] as $half => $label) : ?>
						<?php
						[$halfFrom, $halfThrough] = $standings['round_halves'][$half];
						$selected = $throughRound === $halfThrough && ($fromRound ?: (int) $standings['available_rounds'][0]->id) === $halfFrom;
						?>
						<a class="nav-link<?php echo $selected ? ' active' : ''; ?>" href="<?php echo Route::_($historyRoute . '&from_round_id=' . $halfFrom . '&through_round_id=' . $halfThrough); ?>"<?php echo $selected ? ' aria-current="page"' : ''; ?>><?php echo Text::_($label); ?></a>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>
			<form method="get" action="<?php echo Route::_('index.php'); ?>" class="d-flex flex-wrap align-items-end gap-2 mb-3">
				<input type="hidden" name="option" value="com_joomleague">
				<input type="hidden" name="view" value="standings">
				<input type="hidden" name="project_id" value="<?php echo (int) $standings['project']->id; ?>">
				<?php if ($standings['stage'] !== null) : ?>
					<input type="hidden" name="stage_id" value="<?php echo (int) $standings['stage']->id; ?>">
				<?php endif; ?>
				<input type="hidden" name="group_id" value="<?php echo (int) ($standings['group']->id ?? 0); ?>">
				<input type="hidden" name="scope" value="<?php echo htmlspecialchars((string) $standings['scope'], ENT_QUOTES, 'UTF-8'); ?>">
				<?php if (($standings['menu_item_id'] ?? 0) > 0) : ?>
					<input type="hidden" name="Itemid" value="<?php echo (int) $standings['menu_item_id']; ?>">
				<?php endif; ?>
				<label>
					<?php echo Text::_('COM_JOOMLEAGUE_STANDINGS_HISTORY_FROM'); ?>
					<select name="from_round_id" class="form-select">
						<option value="0"><?php echo Text::_('COM_JOOMLEAGUE_STANDINGS_HISTORY_START'); ?></option>
						<?php foreach ($standings['available_rounds'] as $round) : ?>
							<option value="<?php echo (int) $round->id; ?>"<?php echo $fromRound === (int) $round->id ? ' selected' : ''; ?>><?php echo htmlspecialchars((string) $round->name, ENT_QUOTES, 'UTF-8'); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label>
					<?php echo Text::_('COM_JOOMLEAGUE_STANDINGS_HISTORY_THROUGH'); ?>
					<select name="through_round_id" class="form-select">
						<?php foreach ($standings['available_rounds'] as $round) : ?>
							<option value="<?php echo (int) $round->id; ?>"<?php echo $throughRound === (int) $round->id ? ' selected' : ''; ?>><?php echo htmlspecialchars((string) $round->name, ENT_QUOTES, 'UTF-8'); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<button type="submit" class="btn btn-primary"><?php echo Text::_('JAPPLY'); ?></button>
				<?php if ($throughRound > 0) : ?>
					<a class="btn btn-outline-secondary" href="<?php echo Route::_($historyRoute); ?>"><?php echo Text::_('COM_JOOMLEAGUE_STANDINGS_HISTORY_CURRENT'); ?></a>
				<?php endif; ?>
			</form>
		<?php endif; ?>
		<?php if ($this->templateConfig['show_table'] ?? true) : ?>
		<?php $showParticipantMark = ($this->templateConfig['participant_mark_source'] ?? 'none') !== 'none'; ?>
		<div class="table-responsive" data-jl-standings-table>
			<table class="table table-sm table-striped align-middle mb-1">
				<thead>
					<tr>
						<th scope="col"<?php echo $sortAttribute('rank'); ?>><?php echo $sortLabel(Text::_('COM_JOOMLEAGUE_STANDINGS_COLUMN_RANK'), 'rank'); ?></th>
						<?php if ($showPrevious) : ?>
							<th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_STANDINGS_HISTORY_PREVIOUS'); ?></th>
						<?php endif; ?>
						<?php if ($showParticipantMark) : ?>
							<th scope="col"><span class="visually-hidden"><?php echo Text::_('COM_JOOMLEAGUE_STANDINGS_MARK'); ?></span></th>
						<?php endif; ?>
						<th scope="col"<?php echo $sortAttribute('entry'); ?>><?php echo $sortLabel(Text::_('COM_JOOMLEAGUE_STANDINGS_COLUMN_ENTRY'), 'entry'); ?></th>
						<?php foreach ($columns as $i => $column) : ?>
							<?php if ($column['type'] === 'recent_results') : ?>
								<th scope="col" class="text-center" data-jl-recent-results><?php echo htmlspecialchars($columnLabel($column), ENT_QUOTES, 'UTF-8'); ?></th>
							<?php else : ?>
								<?php $key = StandingsPresentationSort::columnKey($column); ?>
								<th scope="col" class="text-center<?php echo $responsiveClass($i); ?>"<?php echo $columnTooltipAttr($column), $sortAttribute($key); ?>><?php echo $sortLabel($columnLabel($column), $key, 'desc'); ?></th>
							<?php endif; ?>
						<?php endforeach; ?>
						<?php if ($formEnabled) : ?>
							<th class="text-center"<?php echo $formHeaderTooltip; ?>><?php echo htmlspecialchars($formHeaderLabel, ENT_QUOTES, 'UTF-8'); ?></th>
						<?php endif; ?>
					</tr>
				</thead>
				<tbody>
					<?php
					$highlightEntryId = (int) ($standings['highlight_entry_id'] ?? 0);
					$highlightStyle = (string) ($standings['highlight_style'] ?? 'row');
					$highlightColorRow = htmlspecialchars((string) ($standings['highlight_color_row'] ?? '#ffc107'), ENT_QUOTES, 'UTF-8');
					$highlightColorText = htmlspecialchars((string) ($standings['highlight_color_text'] ?? '#000000'), ENT_QUOTES, 'UTF-8');
					$highlightBold = (bool) ($standings['highlight_bold'] ?? false);
					$highlightItalic = (bool) ($standings['highlight_italic'] ?? false);
					$highlightUnderline = (bool) ($standings['highlight_underline'] ?? false);
					$formLabels = ['win' => Text::_('COM_JOOMLEAGUE_STANDINGS_FORM_WIN'), 'draw' => Text::_('COM_JOOMLEAGUE_STANDINGS_FORM_DRAW'), 'loss' => Text::_('COM_JOOMLEAGUE_STANDINGS_FORM_LOSS')];
					$formColor = ['win' => '#198754', 'draw' => '#6c757d', 'loss' => '#dc3545'];
					$zonePlacement = $this->templateConfig['position_zone_placement'] ?? 'row';
					$zoneLine = $this->templateConfig['position_zone_line'] ?? 'none';
					$zoneBorder = preg_match('/^(solid|dashed|dotted)_([1-3])$/D', $zoneLine, $zoneLineParts)
						? $zoneLineParts[2] . 'px ' . $zoneLineParts[1] : null;
					$zoneLineColor = $this->templateConfig['position_zone_line_color'] ?? '#000000';
					$projectFavoriteStyle = $standings['favorite_style'] ?? null;
					?>
					<?php foreach ($standings['rows'] as $row) :
						$isHighlighted = in_array((int) $row->project_entry_id, $standings['highlight_entry_ids'] ?? ($highlightEntryId > 0 ? [$highlightEntryId] : []), true);
						$favoriteStyle = $isHighlighted ? $projectFavoriteStyle : null;
						$active = $favoriteStyle === null && $isHighlighted && $highlightStyle !== 'none';
						// Row background and text colour are independent, simultaneous choices —
						// not two alternate modes. "Whole row" adds a background on top of
						// whatever text colour is set; "Bold text only" never adds a background.
						// Both colours, plus italics/underline, are inherited CSS properties in
						// principle, but table-striped sets background directly on each <td>/<th>
						// (not the <tr>), so everything is applied per-cell explicitly rather
						// than relying on inheritance — see
						// mod_joomleague_standings/tmpl/default.php for the full explanation.
						$parts = [];
						$positionZone = $row->position_zone ?? null;
						$zoneColor = $positionZone['color'] ?? null;
						if (($favoriteStyle['placement'] ?? '') === 'zone' && $favoriteStyle['background'] !== '') {
							$zoneColor = $favoriteStyle['background'];
						}
						$zoneText = null;
						if ($zoneColor !== null && $zonePlacement === 'row' && !($active && $highlightStyle === 'row')) {
							$zoneText = StandingsZoneRanges::contrastText($zoneColor);
							$parts[] = 'background-color:' . $zoneColor;
							$parts[] = 'color:' . $zoneText;
						}
						if ($active && $highlightStyle === 'row') {
							$parts[] = 'background-color:' . $highlightColorRow;
						}
						if ($active) {
							$parts[] = 'color:' . $highlightColorText;
						}
						if ($active && $highlightBold) $parts[] = 'font-weight:bold';
						if ($active && $highlightItalic) $parts[] = 'font-style:italic';
						if ($active && $highlightUnderline) $parts[] = 'text-decoration:underline';
						if (($favoriteStyle['placement'] ?? '') === 'zone') {
							if ($favoriteStyle['text'] !== '') $parts[] = 'color:' . $favoriteStyle['text'];
							if ($favoriteStyle['bold']) $parts[] = 'font-weight:bold';
						}
						// Zone boundary lines are a border, not a background, and — like the
						// highlight background — table-striped only respects styles set
						// directly on each <td>/<th>, not on the <tr>, so they join the same
						// per-cell style string rather than being set on the row element.
						if (!empty($row->zone_top)) $parts[] = 'border-bottom:4px solid ' . htmlspecialchars((string) $row->zone_top, ENT_QUOTES, 'UTF-8');
						if (!empty($row->zone_bottom)) $parts[] = 'border-top:4px solid ' . htmlspecialchars((string) $row->zone_bottom, ENT_QUOTES, 'UTF-8');
						if (isset($row->position_zone_edge) && $zoneBorder !== null) {
							$parts[] = 'border-' . $row->position_zone_edge . ':' . $zoneBorder . ' ' . $zoneLineColor;
						}
						$cellStyle = $parts !== [] ? implode(';', $parts) . ';' : '';
						$rankStyle = $cellStyle;
						if ($zoneColor !== null && $zonePlacement === 'position') {
							$rankStyle .= 'border-inline-start:5px solid ' . $zoneColor . ';';
						}
						// <th> is bold by browser default regardless of any class/style the row
						// carries, so its weight must always be stated explicitly in both
						// directions, not just when the "Bold" decoration is on.
						$entryStyle = 'font-weight:' . (($active && $highlightBold) ? 'bold' : 'normal') . ';' . $cellStyle;
						$linkStyle = $active ? 'color:' . $highlightColorText . '!important;' : ($zoneText !== null ? 'color:' . $zoneText . '!important;' : '');
						if ($favoriteStyle !== null) {
							if ($favoriteStyle['background'] !== '') $linkStyle .= 'background-color:' . $favoriteStyle['background'] . ';padding:2px;';
							$favoriteText = $favoriteStyle['text'] !== '' ? $favoriteStyle['text']
								: ($favoriteStyle['background'] !== '' ? StandingsZoneRanges::contrastText($favoriteStyle['background']) : '');
							if ($favoriteText !== '') $linkStyle .= 'color:' . $favoriteText . '!important;';
							if ($favoriteStyle['bold']) $linkStyle .= 'font-weight:bold;';
						}
					?>
						<?php $presentation = $standings['participant_presentation'][(int) $row->project_entry_id] ?? []; ?>
						<tr>
							<td<?php echo $rankStyle !== '' ? ' style="' . $rankStyle . '"' : ''; ?>><?php echo (int) $row->rank_number; ?><?php if (!empty($positionZone['label'])) : ?><span class="visually-hidden"> <?php echo htmlspecialchars($positionZone['label'], ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?></td>
							<?php if ($showPrevious) : ?>
								<td<?php echo $cellStyle !== '' ? ' style="' . $cellStyle . '"' : ''; ?>><?php echo isset($standings['previous_ranks'][(int) $row->project_entry_id]) ? (int) $standings['previous_ranks'][(int) $row->project_entry_id] : Text::_('JNONE'); ?></td>
							<?php endif; ?>
							<?php if ($showParticipantMark) : ?>
								<?php $mark = $presentation['mark'] ?? null; ?>
								<td class="text-center" data-jl-standings-mark-cell<?php echo $cellStyle !== '' ? ' style="' . $cellStyle . '"' : ''; ?>>
									<?php if ($mark !== null && $mark['url'] !== '') : ?>
									<img data-jl-standings-mark src="<?php echo htmlspecialchars($mark['url'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($mark['label'], ENT_QUOTES, 'UTF-8'); ?>" loading="lazy" style="object-fit: contain; max-width: 100%;<?php if ($mark['height'] > 0) echo ' height:' . $mark['height'] . 'px;'; ?>"<?php if ($mark['width'] > 0) : ?> width="<?php echo $mark['width']; ?>"<?php endif; ?><?php if ($mark['height'] > 0) : ?> height="<?php echo $mark['height']; ?>"<?php endif; ?>>
									<?php elseif ($mark !== null) : ?>
										<?php echo htmlspecialchars($mark['label'], ENT_QUOTES, 'UTF-8'); ?>
									<?php endif; ?>
								</td>
							<?php endif; ?>
							<th scope="row" style="<?php echo $entryStyle; ?>"><a class="link-body-emphasis"<?php echo $linkStyle !== '' ? ' style="' . $linkStyle . '"' : ''; ?> href="<?php echo Route::_('index.php?option=com_joomleague&view=participant&project_id=' . (int) $standings['project']->id . '&entry_id=' . (int) $row->project_entry_id); ?>"><?php echo htmlspecialchars((string) ($standings['participant_labels'][(int) $row->project_entry_id] ?? $row->entry_name_snapshot), ENT_QUOTES, 'UTF-8'); ?></a><?php if (!empty($standings['adjustment_notes'][(int) $row->project_entry_id])) : ?><sup data-jl-adjustment-mark><a href="#jl-adjustment-<?php echo (int) $row->project_entry_id; ?>" class="text-decoration-none" aria-label="<?php echo htmlspecialchars(Text::_('COM_JOOMLEAGUE_STANDINGS_ADJUSTED_ENTRY'), ENT_QUOTES, 'UTF-8'); ?>">*</a></sup><?php endif; ?>
							<?php echo \Joomla\CMS\Layout\LayoutHelper::render('joomleague.standings-navigation', ['config'=>$this->templateConfig, 'project_id'=>(int)$standings['project']->id, 'entry_id'=>(int)$row->project_entry_id, 'presentation'=>$presentation,
								'stage_id'=>(int)($standings['stage']->id??0), 'group_id'=>(int)($standings['group']->id??0), 'scope'=>$standings['scope'], 'favorite'=>in_array((int)$row->project_entry_id,$standings['navigation_favorite_entry_ids']??[],true)], JPATH_ROOT . '/components/com_joomleague/layouts'); ?>
							</th>
							<?php foreach ($columns as $i => $column) :
								if ($column['type'] === 'recent_results') :
							?>
								<td class="text-center" data-jl-recent-results<?php echo $cellStyle !== '' ? ' style="' . $cellStyle . '"' : ''; ?>>
									<?php foreach ($standings['recent_results'][(int) $row->project_entry_id] ?? [] as $result) :
										[$a, $b] = $result['participants'];
										[$scoreA, $scoreB] = $result['scores'];
										$description = $scoreA !== null && $scoreB !== null
											? Text::sprintf('COM_JOOMLEAGUE_STANDINGS_RECENT_RESULT_DESCRIPTION', $a, $b, $scoreA . ' - ' . $scoreB)
											: Text::sprintf('COM_JOOMLEAGUE_STANDINGS_RECENT_RESULT_NO_SCORE', $a, $b);
										$title = htmlspecialchars($description, ENT_QUOTES, 'UTF-8');
										$outcome = $result['outcome'];
										$badge = '<span class="badge mx-1" style="color:#fff;background-color:' . $formColor[$outcome] . ';">'
											. htmlspecialchars($formLabels[$outcome], ENT_QUOTES, 'UTF-8') . '</span>';
										if ($result['show_detail']) {
											echo '<a href="' . Route::_('index.php?option=com_joomleague&view=eventreport&event_id=' . (int) $result['event_id'])
												. '" title="' . $title . '" aria-label="' . $title . '">' . $badge . '</a>';
										} else {
											echo '<span title="' . $title . '">' . $badge . '<span class="visually-hidden"> ' . $title . '</span></span>';
										}
									endforeach; ?>
								</td>
							<?php continue; endif;
								if ($column['type'] === 'combined') {
									$forValue = $row->metrics[$column['for']] ?? null;
									$againstValue = $row->metrics[$column['against']] ?? null;
									$cellText = ($forValue === null || $againstValue === null)
										? Text::_('JNONE')
										: htmlspecialchars((string) $forValue, ENT_QUOTES, 'UTF-8') . ':' . htmlspecialchars((string) $againstValue, ENT_QUOTES, 'UTF-8');
								} else {
									$value = $row->metrics[$column['code']] ?? null;
									$cellText = $formatValue($value, $column);
									$metric = $column['definition'] ?? [];
									$outcome = $metric['outcome'] ?? '';
									if ($value !== null && !empty($this->templateConfig['link_outcome_counts']) && !empty($standings['outcome_links_supported'])
										&& ($metric['operation'] ?? '') === 'count_outcome'
										&& ($metric['when'] ?? ['type' => 'always']) === ['type' => 'always']
										&& in_array($outcome, ['win', 'draw', 'loss'], true)) {
										$url = Route::_('index.php?option=com_joomleague&view=teamplan&project_id=' . (int) $standings['project']->id
											. '&entry_id=' . (int) $row->project_entry_id . '&outcome=' . $outcome);
										$cellText = '<a class="text-reset" href="' . $url . '">' . $cellText . '</a>';
									}
								}
							?>
								<td class="text-center<?php echo $responsiveClass($i); ?>"<?php echo $cellStyle !== '' ? ' style="' . $cellStyle . '"' : ''; ?>><?php echo $cellText; ?></td>
							<?php endforeach; ?>
							<?php if ($formEnabled) : ?>
								<td class="text-center"<?php echo $cellStyle !== '' ? ' style="' . $cellStyle . '"' : ''; ?>>
									<?php foreach ($form[(int) $row->project_entry_id] ?? [] as $outcome) : ?>
										<span style="display:inline-block;min-width:1.4em;margin:0 1px;border-radius:3px;color:#fff;font-size:0.75em;font-weight:bold;background-color:<?php echo $formColor[$outcome]; ?>;"><?php echo $formLabels[$outcome]; ?></span>
									<?php endforeach; ?>
								</td>
							<?php endif; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php endif; ?>
		<?php if (!empty($standings['adjustment_notes'])) : ?>
			<div class="mt-3" data-jl-adjustment-notes>
				<h2 class="h5"><?php echo Text::_('COM_JOOMLEAGUE_STANDINGS_ADJUSTMENTS'); ?></h2>
				<ul class="list-unstyled">
					<?php foreach ($standings['rows'] as $row) :
						$entryId = (int) $row->project_entry_id;
						if (empty($standings['adjustment_notes'][$entryId])) continue;
						$name = (string) ($standings['participant_labels'][$entryId] ?? $row->entry_name_snapshot);
					?>
						<li id="jl-adjustment-<?php echo $entryId; ?>">* <strong><?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?></strong>:
							<?php echo implode('; ', array_map(static fn (array $note): string => htmlspecialchars(
								$note['reason'] . ' (' . $translateCode('COM_JOOMLEAGUE_STANDING_METRIC_', $note['metric']) . ' ' . $note['value'] . ')',
								ENT_QUOTES, 'UTF-8'
							), $standings['adjustment_notes'][$entryId])); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>
		<?php $favoriteLegend = $standings['favorite_legend_color'] ?? null; ?>
		<?php if ((!empty($this->templateConfig['position_zone_legend']) && !empty($standings['position_zones'])) || $favoriteLegend !== null) : ?>
			<div class="mt-3" data-jl-zone-legend>
				<h2 class="h5"><?php echo Text::_('COM_JOOMLEAGUE_STANDINGS_ZONE_LEGEND'); ?></h2>
				<ul class="list-unstyled">
					<?php foreach (!empty($this->templateConfig['position_zone_legend']) ? ($standings['position_zones'] ?? []) : [] as $zone) : ?>
						<?php if ($zone['label'] !== '') : ?>
							<li class="ps-2" style="border-inline-start:5px solid <?php echo $zone['color']; ?>"><?php echo htmlspecialchars($zone['label'], ENT_QUOTES, 'UTF-8'); ?></li>
						<?php endif; ?>
					<?php endforeach; ?>
					<?php if ($favoriteLegend !== null) : ?>
						<li class="ps-2"<?php if ($favoriteLegend !== '') : ?> style="border-inline-start:5px solid <?php echo $favoriteLegend; ?>"<?php endif; ?>><?php echo Text::_('COM_JOOMLEAGUE_STANDINGS_ZONE_LEGEND_FAVORITES'); ?></li>
					<?php endif; ?>
				</ul>
			</div>
		<?php endif; ?>
		<?php if (!empty($this->templateConfig['show_metric_legend']) && $columns !== []) : ?>
			<div class="mt-3" data-jl-metric-legend>
				<h2 class="h5"><?php echo Text::_('COM_JOOMLEAGUE_STANDINGS_METRIC_LEGEND'); ?></h2>
				<dl class="row mb-0">
					<?php foreach ($columns as $column) :
						$codes = $column['type'] === 'combined' ? [$column['for'], $column['against']] : [$column['code']];
						$meaning = implode(' / ', array_map(
							static fn (string $code): string => $translateCode('COM_JOOMLEAGUE_STANDING_METRIC_', $code),
							$codes,
						));
						if ($column['type'] === 'recent_results') $meaning = Text::_('COM_JOOMLEAGUE_STANDINGS_COLUMN_FORM');
					?>
						<dt class="col-sm-4"><?php echo htmlspecialchars($columnLabel($column), ENT_QUOTES, 'UTF-8'); ?></dt>
						<dd class="col-sm-8"><?php echo htmlspecialchars($meaning, ENT_QUOTES, 'UTF-8'); ?></dd>
					<?php endforeach; ?>
				</dl>
			</div>
		<?php endif; ?>
		<?php if (!empty($standings['pagination_rounds'])) : ?>
			<?php echo \Joomla\CMS\Layout\LayoutHelper::render('joomleague.standings-round-pagination', $standings, JPATH_ROOT . '/components/com_joomleague/layouts'); ?>
		<?php endif; ?>
		<?php if (!empty($this->templateConfig['show_participant_navigation_hint'])) : ?>
			<p class="text-body-secondary mt-3" data-jl-standings-navigation-hint><?php echo Text::_('COM_JOOMLEAGUE_STANDINGS_NAVIGATION_HINT'); ?></p>
		<?php endif; ?>
	<?php endif; ?>
</div>
