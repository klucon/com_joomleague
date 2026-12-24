<?php
declare(strict_types=1);

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

defined('_JEXEC') or die;

$rounds = $displayData['pagination_rounds'];
$ids = array_map('intval', array_column($rounds, 'id'));
$last = count($ids) - 1;
$anchor = array_search((int) $displayData['pagination_anchor'], $ids, true);
$anchor = $anchor === false ? $last : $anchor;
$from = (int) $displayData['from_round_id'];
$through = (int) $displayData['through_round_id'];
$route = 'index.php?option=com_joomleague&view=standings&project_id=' . (int) $displayData['project']->id
	. (!empty($displayData['stage']) ? '&stage_id=' . (int) $displayData['stage']->id : '')
	. (!empty($displayData['group']) ? '&group_id=' . (int) $displayData['group']->id : '')
	. '&scope=' . rawurlencode((string) $displayData['scope'])
	. (!empty($displayData['menu_item_id']) ? '&Itemid=' . (int) $displayData['menu_item_id'] : '');
$sort = $displayData['table_sort'] ?? null;
if ($sort !== null) {
	$route .= '&table_sort=' . rawurlencode($sort['key']) . '&table_direction=' . rawurlencode($sort['direction']);
}
$controls = [];
if ($anchor > 0) {
	$controls[] = [$ids[0], Text::_('COM_JOOMLEAGUE_STANDINGS_PAGINATION_FIRST'), false];
	$controls[] = [$ids[$anchor - 1], Text::_('JPREV'), false];
}
foreach (array_slice($rounds, max(0, $anchor - 3), min($last, $anchor + 3) - max(0, $anchor - 3) + 1) as $round) {
	$id = (int) $round->id;
	$controls[] = [$id, (string) $round->name, $id === $through && ($from === 0 || $from === $ids[0])];
}
if ($anchor < $last) {
	$controls[] = [$ids[$anchor + 1], Text::_('JNEXT'), false];
	$controls[] = [$ids[$last], Text::_('COM_JOOMLEAGUE_STANDINGS_PAGINATION_LAST'), false];
}
?>
<nav class="nav nav-pills flex-wrap gap-2 mt-3" data-jl-round-pagination aria-label="<?php echo htmlspecialchars(Text::_('COM_JOOMLEAGUE_STANDINGS_ROUND_PAGINATION'), ENT_QUOTES, 'UTF-8'); ?>">
	<?php foreach ($controls as [$id, $label, $selected]) : ?>
		<a class="nav-link<?php echo $selected ? ' active' : ''; ?>" href="<?php echo Route::_($route . '&through_round_id=' . $id); ?>"<?php echo $selected ? ' aria-current="page"' : ''; ?>><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></a>
	<?php endforeach; ?>
	<?php if ($through > 0) : ?>
		<a class="nav-link" href="<?php echo Route::_($route); ?>"><?php echo Text::_('COM_JOOMLEAGUE_STANDINGS_HISTORY_CURRENT'); ?></a>
	<?php endif; ?>
</nav>
