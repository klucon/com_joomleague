<?php
declare(strict_types=1);
defined('_JEXEC') or die;

$project = $displayData['project'] ?? null;
if (!is_object($project) || (int) ($project->id ?? 0) < 1) return;
$context = (new \Joomleague\Component\Joomleague\Site\Service\ProjectTemplateProvider(
    \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class)
))->overallContext((int) $project->id);
$config = $context['config'];
$showName = $config['show_project_heading'] && $config['show_project_text'];
$image = $config['show_project_heading'] && $config['show_project_picture'] ? \Joomleague\Component\Joomleague\Site\Service\MediaResolver::image('', $context['picture']) : '';
$group = $displayData['group'] ?? null;
// Only use the owner's publicly validated model selection, never a request ID.
$hasGroup = is_object($group) && (int) ($group->id ?? 0) > 0
    && (int) ($group->project_id ?? 0) === (int) $project->id
    && (int) ($group->stage_id ?? 0) === (int) ($displayData['stage_id'] ?? 0)
    && (int) ($group->published ?? 0) === 1;
$showGroupName = $hasGroup && $config['show_project_heading'] && $config['show_group_text'];
$groupImage = $hasGroup && $config['show_project_heading'] && $config['show_group_picture']
    ? \Joomleague\Component\Joomleague\Site\Service\MediaResolver::image('', $group->picture ?? '') : '';
$country = $config['show_project_heading'] && ($config['show_project_country'] ?? false) ? (string) ($context['country'] ?? '') : '';
$showPrint = $config['show_print_button'];
if (!$showName && $image === '' && !$showGroupName && $groupImage === '' && $country === '' && !$showPrint) return;
$width = $config['project_picture_width'] > 0 ? $config['project_picture_width'] . 'px' : 'auto';
$height = $config['project_picture_height'] > 0 ? $config['project_picture_height'] . 'px' : 'auto';
$groupWidth = $config['group_picture_width'] > 0 ? $config['group_picture_width'] . 'px' : 'auto';
$groupHeight = $config['group_picture_height'] > 0 ? $config['group_picture_height'] . 'px' : 'auto';
$escape = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$printView = false;
if ($showPrint) {
    $app = \Joomla\CMS\Factory::getApplication();
    $input = $app->getInput();
    $view = $displayData['view'] ?? 'project';
    if (!in_array($view, ['project', 'results', 'standings', 'eventreport', 'participant'], true)) $view = 'project';
    $params = ['option' => 'com_joomleague', 'view' => $view, 'project_id' => (int) $project->id, 'tmpl' => 'component', 'print' => 1];
    if ($view === 'eventreport') {
        $eventId = (int) ($displayData['event_id'] ?? 0);
        if ($eventId < 1) $params['view'] = 'project';
        else $params['event_id'] = $eventId;
    }
    if ($view === 'participant') {
        $entryId = (int) ($displayData['entry_id'] ?? 0);
        if ($entryId < 1) $params['view'] = 'project';
        else $params['entry_id'] = $entryId;
        if ((int) ($displayData['stage_id'] ?? 0) > 0) $params['stage_id'] = (int) $displayData['stage_id'];
        if ($hasGroup) $params['group_id'] = (int) $group->id;
    }
    if (in_array($view, ['results', 'standings'], true) && $input->getInt('stage_id') > 0) $params['stage_id'] = $input->getInt('stage_id');
    if ($view === 'standings' && $input->getCmd('scope', '') !== '') $params['scope'] = $input->getCmd('scope');
    if (in_array($view, ['results', 'standings'], true) && $input->getInt('group_id') > 0) $params['group_id'] = $input->getInt('group_id');
    if ($input->getInt('Itemid') > 0) $params['Itemid'] = $input->getInt('Itemid');
    $printUrl = \Joomla\CMS\Router\Route::_('index.php?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986), false);
    $printLabel = \Joomla\CMS\Language\Text::_('JGLOBAL_PRINT');
    $printView = $input->getCmd('tmpl') === 'component';
    $assets = $app->getDocument()->getWebAssetManager();
    $assets->getRegistry()->addExtensionRegistryFile('com_joomleague');
    $assets->useStyle('com_joomleague.overall-print');
    if ($config['show_icons']) $assets->registerAndUseStyle('com_joomleague.event-icons', 'system/joomla-fontawesome.min.css');
    if ($printView) $assets->useScript('com_joomleague.overall-print');
}
?>
<?php $printContent = $showPrint ? ($config['show_icons'] ? '<span class="fa-solid fa-print" aria-hidden="true"></span>' : $escape($printLabel)) : ''; ?>
<?php if ($showName || $image !== '' || $showGroupName || $groupImage !== '' || $country !== '') : ?>
<div class="mb-3 fw-semibold d-flex flex-wrap align-items-center gap-3" data-jl-project-heading>
    <?php if ($country !== '') : ?><span data-jl-project-country><?php echo \Joomleague\Component\Joomleague\Domain\Service\CountryPresentation::html($country); ?></span><?php endif; ?>
    <?php if ($image !== '') : ?><img data-jl-project-picture src="<?php echo $escape($image); ?>" alt="<?php echo $escape($context['name']); ?>" loading="lazy" decoding="async" style="width:<?php echo $width; ?>;height:<?php echo $height; ?>;max-width:100%;object-fit:contain"><?php endif; ?>
    <?php if ($showName) : ?><span data-jl-project-name><?php echo $escape($context['name']); ?></span><?php endif; ?>
    <?php if ($groupImage !== '') : ?><img data-jl-group-picture src="<?php echo $escape($groupImage); ?>" alt="<?php echo $escape($group->name); ?>" loading="lazy" decoding="async" style="width:<?php echo $groupWidth; ?>;height:<?php echo $groupHeight; ?>;max-width:100%;object-fit:contain"><?php endif; ?>
    <?php if ($showGroupName) : ?><span data-jl-group-name><?php echo $escape($group->name); ?></span><?php endif; ?>
</div>
<?php endif; ?>
<?php if ($showPrint) : ?>
<div class="d-flex justify-content-end mb-3" data-jl-print-toolbar>
    <?php if ($printView) : ?>
    <button type="button" class="btn btn-outline-secondary" data-jl-print-control<?php echo $input->getInt('print') === 1 ? ' data-jl-print-auto' : ''; ?> title="<?php echo $escape($printLabel); ?>" aria-label="<?php echo $escape($printLabel); ?>"><?php echo $printContent; ?></button>
    <?php else : ?>
    <a class="btn btn-outline-secondary" data-jl-print-control href="<?php echo $escape($printUrl); ?>" target="_blank" rel="noopener noreferrer" title="<?php echo $escape($printLabel); ?>" aria-label="<?php echo $escape($printLabel); ?>"><?php echo $printContent; ?></a>
    <?php endif; ?>
</div>
<?php endif; ?>
