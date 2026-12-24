<?php

/**
 * @package     Klucon.JoomLeague
 * @author      Ondřej Klučka <info@klucon.cz>
 * @copyright   (C) 2026 Ondřej Klučka
 * @license     GNU General Public License version 2 or later
 */

declare(strict_types=1);

use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomleague\Component\Joomleague\Domain\Service\CountryPresentation;
use Joomleague\Component\Joomleague\Site\Service\DirectoryPresentation;
use Joomleague\Component\Joomleague\Site\Service\RosterMemberName;

defined('_JEXEC') or die;

/** One event or statistic ranking table with the template columns of the JL3 rankings. */
$rows = $displayData['rows'];
$config = $displayData['config'];
$projectId = (int) $displayData['project_id'];
$prefix = (string) $displayData['prefix'];
$formatValue = $displayData['format_value'];
$show = static fn(string $key): bool => ($config[$key] ?? false) === true;
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
$nameFormat = (string) ($config['person_name_format'] ?? 'snapshot');
?>
<div class="table-responsive"><table class="table table-striped align-middle">
	<thead><tr>
		<th scope="col" class="text-center"><?php echo Text::_($prefix . '_RANK'); ?></th>
		<?php if ($show('show_person_picture')) : ?><th scope="col"><span class="visually-hidden"><?php echo Text::_('COM_JOOMLEAGUE_RANKING_PICTURE'); ?></span></th><?php endif; ?>
		<th scope="col"><?php echo Text::_($prefix . '_PARTICIPANT'); ?></th>
		<?php if ($show('show_nationality')) : ?><th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_RANKING_NATIONALITY'); ?></th><?php endif; ?>
		<?php if ($show('show_team')) : ?><th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_RANKING_TEAM'); ?></th><?php endif; ?>
		<th scope="col" class="text-center"><?php echo Text::_($prefix . '_APPEARANCES'); ?></th>
		<th scope="col" class="text-end"><?php echo Text::_($prefix . '_VALUE'); ?></th>
	</tr></thead>
	<tbody>
	<?php foreach ($rows as $row) :
		$kind = (string) $row->target_kind;
		$person = $row->person ?? null;
		$name = (string) $row->display_name;
		if ($person !== null && $nameFormat !== 'snapshot') {
			try { $name = RosterMemberName::format($person, $nameFormat) ?: $name; } catch (\InvalidArgumentException) {}
		}
		$url = match (true) {
			$kind === 'person' => $show('link_person') ? Route::_('index.php?option=com_joomleague&view=person&person_id=' . (int) $row->target_id . '&project_id=' . $projectId) : '',
			(int) ($row->entry_id ?? 0) > 0 => Route::_('index.php?option=com_joomleague&view=participant&project_id=' . $projectId . '&entry_id=' . (int) $row->entry_id),
			$kind === 'participant' => Route::_('index.php?option=com_joomleague&view=participant&project_id=' . $projectId . '&entry_id=' . (int) $row->target_id),
			default => '',
		};
		$favorite = $show('highlight_favorite') && ($row->favorite ?? false) === true;
		?>
		<tr<?php echo $favorite ? ' class="table-primary" data-jl-ranking-favorite' : ''; ?>>
			<td class="text-center fw-semibold"><?php echo (int) $row->rank; ?></td>
			<?php if ($show('show_person_picture')) : ?><td data-jl-ranking-picture><?php echo $person !== null ? DirectoryPresentation::image((string) ($person->picture ?? ''), $config, 'person_picture') : ''; ?></td><?php endif; ?>
			<th scope="row"><?php echo $url !== '' ? '<a href="' . $url . '">' . $escape($name) . '</a>' : $escape($name); ?></th>
			<?php if ($show('show_nationality')) : ?><td data-jl-ranking-nationality><?php echo $person !== null && ($person->country_code ?? '') !== '' ? CountryPresentation::html((string) $person->country_code) : ''; ?></td><?php endif; ?>
			<?php if ($show('show_team')) : ?><td data-jl-ranking-team><?php
				if ($row->team_label !== '') {
					$teamUrl = $show('link_team') && (int) $row->team_id > 0 ? Route::_('index.php?option=com_joomleague&view=team&team_id=' . (int) $row->team_id . '&project_id=' . $projectId) : '';
					echo $teamUrl !== '' ? '<a href="' . $teamUrl . '" data-jl-ranking-team-link>' . $escape($row->team_label) . '</a>' : $escape($row->team_label);
				}
				echo LayoutHelper::render('joomleague.standings-navigation', ['config' => $config, 'project_id' => $projectId, 'entry_id' => (int) ($row->entry_id ?? 0),
					'favorite' => ($row->favorite ?? false) === true, 'presentation' => ['team_id' => (int) $row->team_id, 'club_id' => (int) $row->club_id]]);
			?></td><?php endif; ?>
			<td class="text-center"><?php echo (int) $row->appearances; ?></td>
			<td class="text-end fw-semibold"><?php echo $escape($formatValue($row->total_value)); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table></div>
