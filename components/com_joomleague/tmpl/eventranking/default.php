<?php

declare(strict_types=1);

use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomleague\Component\Joomleague\Site\Service\EventPresentationIcon;

defined('_JEXEC') or die;
$d = $this->ranking;
$config = $d['presentation'] ?? [];
$projectId = isset($d['project']) ? (int) $d['project']->id : 0;
$icon = static fn(string $code): string => ($config['show_icon'] ?? false) === true
	? '<span class="fa-solid ' . EventPresentationIcon::forEvent($d['profile'] ?? [], $code) . ' fa-fw me-1" aria-hidden="true" data-jl-event-icon></span>' : '';
?>
<div class="com-joomleague-eventranking">
	<?php if (isset($d['error'])) : ?><div class="alert alert-warning"><?php echo Text::_($d['error']); ?></div>
	<?php else : ?>
		<h1><?php echo Text::sprintf('COM_JOOMLEAGUE_EVENTRANKING_PAGE_TITLE', htmlspecialchars((string) $d['project']->name, ENT_QUOTES, 'UTF-8')); ?></h1>
		<?php if ($d['definitions'] === []) : ?><div class="alert alert-info"><?php echo Text::_('COM_JOOMLEAGUE_EVENTRANKING_EMPTY'); ?></div>
		<?php else : ?>
			<nav class="nav nav-pills gap-2 mb-4" aria-label="<?php echo Text::_('COM_JOOMLEAGUE_EVENTRANKING_EVENT_LABEL'); ?>">
			<?php foreach ($d['definitions'] as $def) : $active = !$d['overview'] && (string) $def->event_code === (string) $d['selected_code']; ?>
				<a class="nav-link<?php echo $active ? ' active' : ''; ?>"<?php echo $active ? ' aria-current="page"' : ''; ?> href="<?php echo Route::_('index.php?option=com_joomleague&view=eventranking&project_id=' . $projectId . '&event_code=' . rawurlencode((string) $def->event_code)); ?>"><?php echo $icon((string) $def->event_code) . Text::_((string) $def->name_key); ?></a>
			<?php endforeach; ?>
			</nav>
			<?php foreach ($d['sections'] as $section) : ?>
				<section class="mb-4" data-jl-ranking-section="<?php echo htmlspecialchars((string) $section['definition']->event_code, ENT_QUOTES, 'UTF-8'); ?>">
				<?php if ($d['overview']) : ?><h2 class="h4"><?php echo $icon((string) $section['definition']->event_code) . Text::_((string) $section['definition']->name_key); ?></h2><?php endif; ?>
				<?php if ($section['rows'] === []) : ?><div class="alert alert-info"><?php echo Text::_('COM_JOOMLEAGUE_EVENTRANKING_NO_VALUES'); ?></div>
				<?php else : echo LayoutHelper::render('joomleague.ranking-table', ['rows' => $section['rows'], 'config' => $config, 'project_id' => $projectId,
					'prefix' => 'COM_JOOMLEAGUE_EVENTRANKING', 'format_value' => static fn(mixed $value): string => (string) (int) $value]); endif; ?>
				</section>
			<?php endforeach; ?>
			<?php if ($d['sections'] === []) : ?><div class="alert alert-info"><?php echo Text::_('COM_JOOMLEAGUE_EVENTRANKING_NO_VALUES'); ?></div><?php endif; ?>
		<?php endif; ?>
	<?php endif; ?>
</div>
