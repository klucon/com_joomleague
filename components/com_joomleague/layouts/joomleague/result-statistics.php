<?php

/**
 * @package     Klucon.JoomLeague
 * @author      Ondřej Klučka <info@klucon.cz>
 * @copyright   (C) 2026 Ondřej Klučka
 * @license     GNU General Public License version 2 or later
 */

declare(strict_types=1);

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomleague\Component\Joomleague\Site\Service\DirectoryPresentation;
use Joomleague\Component\Joomleague\Site\Service\MediaResolver;

defined('_JEXEC') or die;

/** Result statistics of a project (mode project) or of one participant (mode entry), JL3 stats and teamstats. */
$r = $displayData['results'];
$config = $displayData['config'];
$projectId = (int) $displayData['project_id'];
$entryMode = ($displayData['mode'] ?? 'project') === 'entry';
$show = static fn(string $key): bool => ($config[$key] ?? false) === true;
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$number = static fn(float|int $value): string => rtrim(rtrim(number_format((float) $value, 2, '.', ' '), '0'), '.') ?: '0';
$team = static function (array $participant) use ($config, $show, $escape, $projectId, $r): string {
	$label = $escape($participant['name']);
	$source = (string) ($config['team_picture_source'] ?? 'none');
	$path = match ($source) {
		'team_picture' => (string) ($participant['team_picture'] ?? ''),
		'club_logo_small', 'club_logo_middle', 'club_logo_big' => (string) (($r['club_logos'][(int) $participant['club_id']] ?? null)?->{substr($source, 5)} ?? ''),
		default => '',
	};
	$picture = $path === '' ? '' : DirectoryPresentation::image(MediaResolver::image('', $path), $config, 'team_picture');
	$html = ($picture !== '' ? $picture . ' ' : '') . $label;
	return $show('link_teams') && (int) $participant['entry_id'] > 0
		? '<a href="' . Route::_('index.php?option=com_joomleague&view=participant&project_id=' . $projectId . '&entry_id=' . (int) $participant['entry_id']) . '" data-jl-stats-team-link>' . $html . '</a>'
		: $html;
};
$match = static function (?array $item) use ($team, $escape): array {
	if ($item === null) return ['', ''];
	return [$team($item['home']) . ' – ' . $team($item['away']), $escape($item['result'][0] . ':' . $item['result'][1])];
};
$table = static function (string $title, array $rows, string $marker) use ($escape): string {
	$html = '<section class="col" data-jl-stats-section="' . $marker . '"><h2 class="h5">' . $escape(Text::_($title)) . '</h2><table class="table table-sm"><tbody>';
	foreach ($rows as [$label, $value]) $html .= '<tr><th scope="row" class="fw-normal">' . $label . '</th><td class="text-end fw-semibold">' . $value . '</td></tr>';
	return $html . '</tbody></table></section>';
};
$sections = [];
if (!$entryMode) {
	if ($show('show_general_stats')) {
		$rows = [[Text::_('COM_JOOMLEAGUE_STATS_ROUNDS'), (int) $r['rounds']], [Text::_('COM_JOOMLEAGUE_STATS_CURRENT_ROUND'), $escape($r['current_round'])],
			[Text::_('COM_JOOMLEAGUE_STATS_MATCHES_PER_ROUND'), $number($r['matches_per_round'])], [Text::_('COM_JOOMLEAGUE_STATS_MATCHES'), (int) $r['matches']],
			[Text::_('COM_JOOMLEAGUE_STATS_PLAYED'), (int) $r['played']]];
		if ($show('show_home_away')) {
			$rows[] = [Text::_('COM_JOOMLEAGUE_STATS_HOME_WINS'), (int) $r['home_wins']];
			$rows[] = [Text::_('COM_JOOMLEAGUE_STATS_DRAWS'), (int) $r['draws']];
			$rows[] = [Text::_('COM_JOOMLEAGUE_STATS_AWAY_WINS'), (int) $r['away_wins']];
			foreach (['highest_home' => 'COM_JOOMLEAGUE_STATS_HIGHEST_HOME_WIN', 'highest_away' => 'COM_JOOMLEAGUE_STATS_HIGHEST_AWAY_WIN'] as $key => $label) {
				[$teams, $score] = $match($r[$key]);
				$rows[] = [Text::_($label) . ($teams !== '' ? '<br>' . $teams : ''), $score];
			}
		}
		[$teams, $score] = $match($r['highest']);
		$rows[] = [Text::_('COM_JOOMLEAGUE_STATS_HIGHEST_WIN') . ($teams !== '' ? '<br>' . $teams : ''), $score];
		$sections[] = $table('COM_JOOMLEAGUE_STATS_GENERAL', $rows, 'general');
	}
	if ($show('show_goals_stats')) {
		$g = $r['goals'];
		$rows = [[Text::_('COM_JOOMLEAGUE_STATS_GOALS_TOTAL'), (int) $g['total']], [Text::_('COM_JOOMLEAGUE_STATS_GOALS_PER_ROUND'), $number($g['total_per_round'])],
			[Text::_('COM_JOOMLEAGUE_STATS_GOALS_PER_MATCH'), $number($g['total_per_match'])]];
		if ($show('show_home_away')) {
			foreach (['home' => 'HOME', 'away' => 'AWAY'] as $side => $key) {
				$rows[] = [Text::_('COM_JOOMLEAGUE_STATS_GOALS_' . $key), (int) $g[$side]];
				$rows[] = [Text::_('COM_JOOMLEAGUE_STATS_GOALS_' . $key . '_PER_ROUND'), $number($g[$side . '_per_round'])];
				$rows[] = [Text::_('COM_JOOMLEAGUE_STATS_GOALS_' . $key . '_PER_MATCH'), $number($g[$side . '_per_match'])];
			}
		}
		$sections[] = $table('COM_JOOMLEAGUE_STATS_GOALS', $rows, 'goals');
	}
	$a = $r['attendance'];
	if ($show('show_attendance_stats') && $a['matches'] > 0) {
		$rows = [[Text::_('COM_JOOMLEAGUE_STATS_ATTENDANCE_TOTAL'), $number($a['total'])], [Text::_('COM_JOOMLEAGUE_STATS_ATTENDANCE_PER_MATCH'), $number($a['average'])]];
		foreach (['best' => 'BEST', 'worst' => 'WORST'] as $key => $label) {
			if ($a[$key] !== null) $rows[] = [Text::_('COM_JOOMLEAGUE_STATS_ATTENDANCE_' . $label . '_AVERAGE') . '<br>' . $team($a[$key]['participant']), $number($a[$key]['average'])];
		}
		$sections[] = $table('COM_JOOMLEAGUE_STATS_ATTENDANCE', $rows, 'attendance');
	}
} else {
	$sides = ['home' => 'COM_JOOMLEAGUE_STATS_HOME', 'away' => 'COM_JOOMLEAGUE_STATS_AWAY', 'total' => 'COM_JOOMLEAGUE_STATS_TOTAL'];
	$columns = $show('show_home_away') ? $sides : ['total' => 'COM_JOOMLEAGUE_STATS_TOTAL'];
	$grid = static function (string $title, array $lines, string $marker) use ($columns, $r, $escape): string {
		$html = '<section class="col-12" data-jl-stats-section="' . $marker . '"><h2 class="h5">' . $escape(Text::_($title)) . '</h2><div class="table-responsive"><table class="table table-sm"><thead><tr><th scope="col"></th>';
		foreach ($columns as $label) $html .= '<th scope="col" class="text-end">' . $escape(Text::_($label)) . '</th>';
		$html .= '</tr></thead><tbody>';
		foreach ($lines as [$label, $value]) {
			$html .= '<tr><th scope="row" class="fw-normal">' . $escape(Text::_($label)) . '</th>';
			foreach (array_keys($columns) as $side) $html .= '<td class="text-end">' . $escape($value($r[$side], $side)) . '</td>';
			$html .= '</tr>';
		}
		return $html . '</tbody></table></div></section>';
	};
	$perMatch = static fn(array $side, string $key): string => $side['played'] > 0 ? (string) round($side[$key] / $side['played'], 2) : '0';
	if ($show('show_general_stats')) {
		$lines = [['COM_JOOMLEAGUE_STATS_MATCHES', static fn(array $s): int => $s['matches']], ['COM_JOOMLEAGUE_STATS_PLAYED', static fn(array $s): int => $s['played']],
			['COM_JOOMLEAGUE_STATS_WON', static fn(array $s): int => $s['won']], ['COM_JOOMLEAGUE_STATS_DRAWN', static fn(array $s): int => $s['drawn']],
			['COM_JOOMLEAGUE_STATS_LOST', static fn(array $s): int => $s['lost']]];
		if ($show('show_home_away')) $lines[] = ['COM_JOOMLEAGUE_STATS_SHARE', static fn(array $s, string $side): string => $side === 'total' ? '100 %' : $s['share'] . ' %'];
		$sections[] = $grid('COM_JOOMLEAGUE_STATS_GENERAL', $lines, 'general');
		$rows = [];
		foreach (['highest_win' => 'COM_JOOMLEAGUE_STATS_HIGHEST_WIN', 'highest_loss' => 'COM_JOOMLEAGUE_STATS_HIGHEST_LOSS'] as $key => $label) {
			[$teams, $score] = $match($r[$key]);
			$rows[] = [Text::_($label) . ($teams !== '' ? '<br>' . $teams : ''), $score];
		}
		$rows[] = [Text::_('COM_JOOMLEAGUE_STATS_CLEAN_SHEETS'), (int) $r['clean_sheets']];
		$sections[] = $table('COM_JOOMLEAGUE_STATS_RECORDS', $rows, 'records');
	}
	if ($show('show_goals_stats')) {
		$sections[] = $grid('COM_JOOMLEAGUE_STATS_GOALS', [
			['COM_JOOMLEAGUE_STATS_GOALS_FOR', static fn(array $s): int => $s['for']], ['COM_JOOMLEAGUE_STATS_GOALS_FOR_PER_MATCH', static fn(array $s): string => $perMatch($s, 'for')],
			['COM_JOOMLEAGUE_STATS_GOALS_AGAINST', static fn(array $s): int => $s['against']], ['COM_JOOMLEAGUE_STATS_GOALS_AGAINST_PER_MATCH', static fn(array $s): string => $perMatch($s, 'against')],
			['COM_JOOMLEAGUE_STATS_GOALS_TOTAL', static fn(array $s): int => $s['for'] + $s['against']],
		], 'goals');
	}
	$a = $r['attendance'];
	if ($show('show_attendance_stats') && $a['matches'] > 0) {
		$rows = [[Text::_('COM_JOOMLEAGUE_STATS_ATTENDANCE_TOTAL'), $number($a['total'])], [Text::_('COM_JOOMLEAGUE_STATS_ATTENDANCE_PER_MATCH'), $number($a['average'])]];
		foreach (['best' => 'BEST', 'worst' => 'WORST'] as $key => $label) {
			[$teams] = $match($a[$key]);
			$rows[] = [Text::_('COM_JOOMLEAGUE_STATS_ATTENDANCE_' . $label) . '<br>' . $teams, $number($a[$key]['attendance'])];
		}
		$sections[] = $table('COM_JOOMLEAGUE_STATS_ATTENDANCE', $rows, 'attendance');
	}
}
?>
<?php if ($sections !== []) : ?><div class="row row-cols-1 row-cols-lg-2 g-4 mb-5" data-jl-result-statistics><?php echo implode('', $sections); ?></div><?php endif; ?>
<?php if ($show('show_goals_chart') && $r['goals_by_round'] !== []) :
	$max = max(1, ...array_map(static fn(array $round): int => max($round['for'], $round['against']), $r['goals_by_round'])); ?>
	<section class="mb-5" data-jl-stats-section="goals-chart">
		<h2 class="h5"><?php echo Text::_('COM_JOOMLEAGUE_STATS_GOALS_CHART'); ?></h2>
		<table class="table table-sm align-middle">
			<thead><tr><th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_STATS_ROUND'); ?></th><th scope="col"><?php echo Text::_($entryMode ? 'COM_JOOMLEAGUE_STATS_GOALS_FOR' : 'COM_JOOMLEAGUE_STATS_GOALS'); ?></th><?php if ($entryMode) : ?><th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_STATS_GOALS_AGAINST'); ?></th><?php endif; ?></tr></thead>
			<tbody><?php foreach ($r['goals_by_round'] as $round) : ?><tr>
				<th scope="row" class="fw-normal text-nowrap"><?php echo $escape($round['round']); ?></th>
				<?php foreach ($entryMode ? ['for' => 'bg-primary', 'against' => 'bg-secondary'] : ['for' => 'bg-primary'] as $key => $colour) : ?>
					<td class="w-50"><div class="d-flex align-items-center gap-2"><div class="<?php echo $colour; ?> rounded" style="height:.75rem;width:<?php echo round($round[$key] / $max * 100, 2); ?>%"></div><span><?php echo (int) $round[$key]; ?></span></div></td>
				<?php endforeach; ?>
			</tr><?php endforeach; ?></tbody>
		</table>
	</section>
<?php endif; ?>
<?php if (!$entryMode && $show('show_attendance_ranking') && $r['attendance_ranking'] !== []) : ?>
	<section class="mb-5" data-jl-stats-section="attendance-ranking">
		<h2 class="h5"><?php echo Text::_('COM_JOOMLEAGUE_STATS_ATTENDANCE_RANKING'); ?></h2>
		<div class="table-responsive"><table class="table table-sm table-striped align-middle">
			<thead><tr><th scope="col">#</th><th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_STATS_TEAM'); ?></th><th scope="col" class="text-end"><?php echo Text::_('COM_JOOMLEAGUE_STATS_MATCHES'); ?></th>
				<th scope="col" class="text-end"><?php echo Text::_('COM_JOOMLEAGUE_STATS_ATTENDANCE_TOTAL'); ?></th><th scope="col" class="text-end"><?php echo Text::_('COM_JOOMLEAGUE_STATS_ATTENDANCE_PER_MATCH'); ?></th>
				<th scope="col" class="text-end"><?php echo Text::_('COM_JOOMLEAGUE_STATS_CAPACITY'); ?></th><th scope="col" class="text-end"><?php echo Text::_('COM_JOOMLEAGUE_STATS_UTILISATION'); ?></th></tr></thead>
			<tbody><?php foreach ($r['attendance_ranking'] as $index => $row) : ?><tr>
				<td><?php echo $index + 1; ?></td><th scope="row"><?php echo $team($row['participant']); ?></th><td class="text-end"><?php echo (int) $row['matches']; ?></td>
				<td class="text-end"><?php echo $number($row['total']); ?></td><td class="text-end"><?php echo $number($row['average']); ?></td>
				<td class="text-end"><?php echo $row['capacity'] > 0 ? $number($row['capacity']) : ''; ?></td><td class="text-end"><?php echo $row['utilisation'] === null ? '' : $number($row['utilisation']) . ' %'; ?></td>
			</tr><?php endforeach; ?></tbody>
		</table></div>
	</section>
<?php endif; ?>
