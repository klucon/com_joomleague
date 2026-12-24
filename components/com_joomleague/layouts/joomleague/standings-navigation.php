<?php
declare(strict_types=1);

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

defined('_JEXEC') or die;

$config = $displayData['config'] ?? [];
$scope = $config['participant_navigation_scope'] ?? 'none';
if ($scope !== 'all' && !($scope === 'favorites' && ($displayData['favorite'] ?? false) === true)) return;
$projectId = (int) ($displayData['project_id'] ?? 0);
$entryId = (int) ($displayData['entry_id'] ?? 0);
if ($projectId < 1 || $entryId < 1) return;
$links = [];
foreach ([
	'roster' => ['participant', 'users', 'COM_JOOMLEAGUE_STANDINGS_LINK_ROSTER', '#jl-participant-members'],
	'programme' => ['teamplan', 'calendar', 'COM_JOOMLEAGUE_PARTICIPANT_OPEN_PROGRAM', ''],
	'statistics' => ['participantstats', 'chart', 'COM_JOOMLEAGUE_PARTICIPANT_OPEN_STATISTICS', ''],
] as $code => [$view, $icon, $label, $anchor]) {
	if (($config['participant_link_' . $code] ?? false) !== true) continue;
	$links[] = ['url' => Route::_('index.php?option=com_joomleague&view=' . $view . '&project_id=' . $projectId . '&entry_id=' . $entryId) . $anchor, 'icon'=>$icon, 'label'=>$label];
}
$teamId = (int) ($displayData['presentation']['team_id'] ?? 0);
$clubId = (int) ($displayData['presentation']['club_id'] ?? 0);
$stageId = (int) ($displayData['stage_id'] ?? 0);
$groupId = (int) ($displayData['group_id'] ?? 0);
if (($config['participant_link_progression'] ?? false) === true) {
	$route = 'index.php?option=com_joomleague&view=standingprogression&project_id=' . $projectId . '&entry_id=' . $entryId
		. ($stageId > 0 ? '&stage_id=' . $stageId : '') . ($groupId > 0 && $stageId > 0 ? '&group_id=' . $groupId : '')
		. (!empty($displayData['scope']) ? '&scope=' . rawurlencode((string) $displayData['scope']) : '');
	$links[] = ['url' => Route::_($route), 'icon' => 'chart', 'label' => 'COM_JOOMLEAGUE_PROGRESSION_VIEW_TITLE'];
}
if (($config['participant_link_rivals'] ?? false) === true && $teamId > 0 && $clubId > 0) {
	$links[] = ['url' => Route::_('index.php?option=com_joomleague&view=clubrivals&club_id=' . $clubId . '&filter_team_id=' . $teamId . '&project_id=' . $projectId),
		'icon' => 'users', 'label' => 'COM_JOOMLEAGUE_STANDINGS_LINK_RIVALS'];
}
foreach ([
	'team' => ['team', 'users', 'COM_JOOMLEAGUE_STANDINGS_LINK_TEAM', 'team_id', $teamId, ''],
	'club' => ['club', 'home', 'COM_JOOMLEAGUE_STANDINGS_LINK_CLUB', 'club_id', $clubId, ''],
	'club_programme' => ['clubplan', 'calendar', 'COM_JOOMLEAGUE_CLUBPLAN_VIEW_TITLE', 'club_id', $clubId, '&project_id=' . $projectId],
] as $key => [$view, $icon, $label, $parameter, $id, $suffix]) {
	if ($id > 0 && ($config['participant_link_' . $key] ?? false) === true) {
		$links[] = ['url' => Route::_('index.php?option=com_joomleague&view=' . $view . '&' . $parameter . '=' . $id . $suffix), 'icon'=>$icon, 'label'=>$label];
	}
}
if ($links === []) return;
?>
<details class="small mt-1" data-jl-participant-navigation>
	<summary><?php echo Text::_('COM_JOOMLEAGUE_STANDINGS_PARTICIPANT_LINKS'); ?></summary>
	<ul class="list-unstyled mb-0 mt-1">
		<?php foreach ($links as $link) : ?><li><a href="<?php echo $link['url']; ?>"><span class="icon-<?php echo $link['icon']; ?> me-1" aria-hidden="true"></span><?php echo Text::_($link['label']); ?></a></li><?php endforeach; ?>
	</ul>
</details>
