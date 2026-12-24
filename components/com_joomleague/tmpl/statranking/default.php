<?php

declare(strict_types=1);

use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

defined('_JEXEC') or die;
$data = $this->ranking;
$config = $data['presentation'] ?? [];
$projectId = isset($data['project']) ? (int) $data['project']->id : 0;
$icon = ($config['show_icon'] ?? false) === true ? '<span class="fa-solid fa-chart-simple fa-fw me-1" aria-hidden="true" data-jl-statistic-icon></span>' : '';
$formatValue = static function (mixed $value): string {
	$formatted = rtrim(rtrim((string) $value, '0'), '.');
	return $formatted === '' || $formatted === '-' ? '0' : $formatted;
};
?>
<div class="com-joomleague-statranking">
	<?php if (isset($data['error'])) : ?><div class="alert alert-warning"><?php echo Text::_($data['error']); ?></div>
	<?php else : ?>
		<h1><?php echo Text::sprintf('COM_JOOMLEAGUE_STATRANKING_PAGE_TITLE', htmlspecialchars((string) $data['project']->name, ENT_QUOTES, 'UTF-8')); ?></h1>
		<?php if ($data['definitions'] === []) : ?><div class="alert alert-info"><?php echo Text::_('COM_JOOMLEAGUE_STATRANKING_EMPTY'); ?></div>
		<?php else : ?>
			<nav class="nav nav-pills gap-2 mb-4" aria-label="<?php echo Text::_('COM_JOOMLEAGUE_STATRANKING_STATISTIC_LABEL'); ?>">
			<?php foreach ($data['definitions'] as $definition) : $active = !$data['overview'] && (string) $definition->statistic_code === (string) $data['selected_code']; ?>
				<a class="nav-link<?php echo $active ? ' active' : ''; ?>"<?php echo $active ? ' aria-current="page"' : ''; ?> href="<?php echo Route::_('index.php?option=com_joomleague&view=statranking&project_id=' . (int) $data['project']->id . '&statistic_code=' . rawurlencode((string) $definition->statistic_code)); ?>"><?php echo $icon . Text::_((string) $definition->name_key); ?></a>
			<?php endforeach; ?>
			</nav>
			<?php foreach ($data['sections'] as $section) : ?>
				<section class="mb-4" data-jl-ranking-section="<?php echo htmlspecialchars((string) $section['definition']->statistic_code, ENT_QUOTES, 'UTF-8'); ?>">
				<?php if ($data['overview']) : ?><h2 class="h4"><?php echo $icon . Text::_((string) $section['definition']->name_key); ?></h2><?php endif; ?>
				<?php if ($section['rows'] === []) : ?><div class="alert alert-info"><?php echo Text::_('COM_JOOMLEAGUE_STATRANKING_NO_VALUES'); ?></div>
				<?php else : echo LayoutHelper::render('joomleague.ranking-table', ['rows' => $section['rows'], 'config' => $config, 'project_id' => $projectId,
					'prefix' => 'COM_JOOMLEAGUE_STATRANKING', 'format_value' => $formatValue]); endif; ?>
				</section>
			<?php endforeach; ?>
			<?php if ($data['sections'] === []) : ?><div class="alert alert-info"><?php echo Text::_('COM_JOOMLEAGUE_STATRANKING_NO_VALUES'); ?></div><?php endif; ?>
		<?php endif; ?>
	<?php endif; ?>
</div>
