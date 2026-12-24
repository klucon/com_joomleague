<?php

declare(strict_types=1);

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomleague\Component\Joomleague\Domain\Service\StandingsDecimal;
use Joomleague\Component\Joomleague\Site\Service\MediaResolver;
use Joomleague\Component\Joomleague\Site\Service\PairedScoreSeparator;

defined('_JEXEC') or die;

$data = $this->matrix;
$config = $this->matrixConfig;
$scoreSeparator = PairedScoreSeparator::symbol($this->overallConfig['paired_score_separator'] ?? null);
$escape = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$header = static function (object $entry, bool $column) use ($config, $data, $escape): string {
	$label = $escape($column ? $entry->short_name : $entry->display_name);
	if ($config[$column ? 'matrix_column_images' : 'matrix_row_images']) {
		$image = MediaResolver::image('', $entry->{$config['matrix_image_source']} ?? null);
		if ($image !== '') {
			$width = (int) $config['matrix_image_width'];
			$height = (int) $config['matrix_image_height'];
			$label = '<img src="' . $escape($image) . '" alt="' . $escape($entry->display_name) . '"'
				. ($width > 0 ? ' width="' . $width . '"' : '') . ($height > 0 ? ' height="' . $height . '"' : '') . '>';
		}
	}
	if (!$config['matrix_link_participants'] || ($column && !(int) $entry->club_id)) return $label;
	$target = $column ? 'view=club&club_id=' . (int) $entry->club_id . '&project_id=' . (int) $data['project']->id
		: 'view=participant&project_id=' . (int) $data['project']->id . '&entry_id=' . (int) $entry->id;
	return '<a href="' . Route::_('index.php?option=com_joomleague&' . $target) . '">' . $label . '</a>';
};
// Favourite teams (JL3 highlight_fav_team): "row_column" marks every cell of their row and column, "results" only their results.
$favoriteMode = $config['matrix_highlight_favorite'] ?? 'none';
$favoriteTeams = array_flip(array_map('intval', $data['favorite_team_ids'] ?? []));
$isFavorite = static fn (object $entry): bool => (int) ($entry->team_id ?? 0) > 0 && isset($favoriteTeams[(int) $entry->team_id]);
$favoriteCell = static fn (object $row, object $column): string => $favoriteMode === 'row_column' && ($isFavorite($row) || $isFavorite($column))
	? ' class="bg-warning-subtle" data-jl-matrix-favorite' : '';
$resultColor = static function (array $values) use ($config): string {
	if (($values[0]['type'] ?? null) !== 'numeric' || ($values[1]['type'] ?? null) !== 'numeric') return '';
	$color = match (StandingsDecimal::compare($values[0]['value'], $values[1]['value']) <=> 0) {
		1 => $config['matrix_first_win_color'],
		0 => $config['matrix_tie_color'],
		-1 => $config['matrix_second_win_color'],
	};
	return preg_match('/^#[a-f0-9]{6}$/iD', $color) === 1 ? ' style="color:' . $color . '"' : '';
};
?>
<div class="com-joomleague-resultmatrix">
	<?php if (isset($data['error'])) : ?>
		<div class="alert alert-warning"><?php echo Text::_($data['error']); ?></div>
	<?php elseif (!$data['supported']) : ?>
		<div class="alert alert-info"><?php echo Text::_('COM_JOOMLEAGUE_RESULTMATRIX_UNSUPPORTED'); ?></div>
	<?php else : ?>
		<?php if ($config['matrix_heading'] !== 'hidden' || $config['matrix_show_help']) : ?>
		<header class="mb-4">
			<?php if ($config['matrix_heading'] !== 'hidden') : ?>
			<h1><?php echo $config['matrix_heading'] === 'project_name' ? $escape($data['project']->name) : Text::sprintf('COM_JOOMLEAGUE_RESULTMATRIX_PAGE_TITLE', $escape($data['project']->name)); ?></h1>
			<?php if ($data['stage']) : ?><p class="h5 text-body-secondary"><?php echo $escape($data['stage']->name); ?></p><?php endif; ?>
			<?php endif; ?>
			<?php if ($config['matrix_show_help']) : ?><p class="text-body-secondary mb-0"><?php echo Text::_($config['matrix_show_programme'] ? 'COM_JOOMLEAGUE_RESULTMATRIX_PROGRAMME_INTRO' : 'COM_JOOMLEAGUE_RESULTMATRIX_INTRO'); ?></p><?php endif; ?>
		</header>
		<?php endif; ?>
		<?php if ($config['matrix_visible']) : ?>
		<?php if (count($data['stages']) > 1) : ?>
			<nav class="nav nav-pills gap-2 mb-4" aria-label="<?php echo Text::_('COM_JOOMLEAGUE_RESULTMATRIX_STAGE_LABEL'); ?>">
				<a class="nav-link<?php echo $data['stage'] === null ? ' active' : ''; ?>" href="<?php echo Route::_('index.php?option=com_joomleague&view=resultmatrix&project_id=' . (int) $data['project']->id); ?>"><?php echo Text::_('COM_JOOMLEAGUE_RESULTMATRIX_ALL_STAGES'); ?></a>
				<?php foreach ($data['stages'] as $stage) : ?><a class="nav-link<?php echo $data['stage'] && (int) $data['stage']->id === (int) $stage->id ? ' active' : ''; ?>" href="<?php echo Route::_('index.php?option=com_joomleague&view=resultmatrix&project_id=' . (int) $data['project']->id . '&stage_id=' . (int) $stage->id); ?>"><?php echo $escape($stage->name); ?></a><?php endforeach; ?>
			</nav>
		<?php endif; ?>
		<?php if ($data['entries'] === [] || $data['cells'] === []) : ?>
			<div class="alert alert-info"><?php echo Text::_('COM_JOOMLEAGUE_RESULTMATRIX_EMPTY'); ?></div>
		<?php else : ?>
			<div class="table-responsive">
				<table class="table table-bordered table-hover align-middle text-center<?php echo $config['matrix_striped'] ? ' table-striped' : ''; ?>">
					<caption class="visually-hidden"><?php echo Text::sprintf('COM_JOOMLEAGUE_RESULTMATRIX_PAGE_TITLE', $escape($data['project']->name)); ?></caption>
					<thead><tr><th class="text-start" scope="col"><?php echo Text::_('COM_JOOMLEAGUE_RESULTMATRIX_PARTICIPANT'); ?></th><?php foreach ($data['entries'] as $entry) : ?><th scope="col" title="<?php echo $escape($entry->display_name); ?>"><?php echo $header($entry, true); ?></th><?php endforeach; ?></tr></thead>
					<tbody>
					<?php foreach ($data['entries'] as $row) : ?><tr><th class="text-start" scope="row"><?php echo $header($row, false); ?></th>
						<?php foreach ($data['entries'] as $column) : ?>
							<?php if ((int) $row->id === (int) $column->id) : ?><td class="table-secondary<?php echo $favoriteMode === 'row_column' && $isFavorite($row) ? ' bg-warning-subtle" data-jl-matrix-favorite="' : ''; ?>" aria-label="<?php echo Text::_('COM_JOOMLEAGUE_RESULTMATRIX_SAME_PARTICIPANT'); ?>">&mdash;</td>
							<?php else : $results = $data['cells'][(int) $row->id][(int) $column->id] ?? []; $favoriteResult = $favoriteMode === 'results' && ($isFavorite($row) || $isFavorite($column)); ?><td<?php echo $favoriteCell($row, $column); ?>>
								<?php if ($results === []) : ?><span class="text-body-secondary">&ndash;</span><?php else : ?>
					<div class="d-flex flex-column gap-1">
						<?php foreach ($results as $result) :
							$first = $result['values'][0]['value'] ?? '?';
							$second = $result['values'][1]['value'] ?? '?';
							$color = $resultColor($result['values']);
							$class = ($color === '' ? 'badge text-bg-secondary' : 'fw-semibold') . ($favoriteResult ? ' bg-warning-subtle px-1 rounded' : '');
							if ($favoriteResult) $color .= ' data-jl-matrix-favorite-result';
							$title = $escape($result['round_name']);
							$score = $result['official'] ? $escape($first . $scoreSeparator . $second) : $escape(Text::_(match ($result['status']) {
								'cancelled' => 'COM_JOOMLEAGUE_EVENTREPORT_STATUS_CANCELLED',
								'postponed' => 'COM_JOOMLEAGUE_EVENTREPORT_STATUS_POSTPONED',
								'in_progress' => 'COM_JOOMLEAGUE_EVENTREPORT_STATUS_IN_PROGRESS',
								'scheduled' => 'COM_JOOMLEAGUE_EVENTREPORT_STATUS_SCHEDULED',
								default => 'COM_JOOMLEAGUE_RESULTMATRIX_NO_OFFICIAL_RESULT',
							}));
							if ($config['matrix_link_results']) : ?>
								<a class="<?php echo $class; ?> text-decoration-none" title="<?php echo $title; ?>"<?php echo $color; ?> href="<?php echo Route::_('index.php?option=com_joomleague&view=eventreport&event_id=' . (int) $result['match_id']); ?>"><?php echo $score; ?></a>
							<?php else : ?>
								<span class="<?php echo $class; ?>" title="<?php echo $title; ?>"<?php echo $color; ?>><?php echo $score; ?></span>
							<?php endif; ?>
						<?php endforeach; ?>
					</div>
								<?php endif; ?></td><?php endif; ?>
						<?php endforeach; ?>
					</tr><?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
		<?php endif; ?>
	<?php endif; ?>
</div>
