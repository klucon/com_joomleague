<?php

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

$formatValue = static function (mixed $value): string {
	if (is_bool($value)) {
		return Text::_($value ? 'JYES' : 'JNO');
	}

	$key = 'COM_JOOMLEAGUE_TEMPLATE_OPTION_' . strtoupper((string) $value);
	$translated = Text::_($key);

	return $translated === $key ? (string) $value : $translated;
};
?>
<form action="<?php echo Route::_('index.php?option=com_joomleague&view=profiletemplates&profile_version_id=' . (int) $this->profile->profile_version_id); ?>" method="post" name="adminForm" id="adminForm">
	<div class="alert alert-info" role="alert">
		<strong><?php echo Text::_($this->profile->name_key); ?></strong>
		<?php echo $this->escape($this->profile->profile_code); ?> <?php echo $this->escape($this->profile->profile_version); ?>.
		<?php echo Text::_('COM_JOOMLEAGUE_PROFILETEMPLATES_INTRO'); ?>
	</div>

	<?php echo HTMLHelper::_('uitab.startTabSet', 'profileTemplateTabs', ['active' => $this->templateGroups[0]['code'] ?? '', 'recall' => true, 'breakpoint' => 768]); ?>
	<?php foreach ($this->templateGroups as $group) : ?>
		<?php echo HTMLHelper::_('uitab.addTab', 'profileTemplateTabs', $group['code'], Text::_($group['name_key'])); ?>
		<fieldset class="options-form">
			<legend class="visually-hidden"><?php echo Text::_($group['name_key']); ?></legend>
			<p class="text-body-secondary"><?php echo Text::_($group['description_key']); ?></p>
			<?php if (!empty($group['available_metrics'])) : ?><p class="small"><strong><?php echo Text::_('COM_JOOMLEAGUE_RANKING_AVAILABLE_METRICS'); ?>:</strong> <code><?php echo htmlspecialchars(implode(', ', $group['available_metrics']), ENT_QUOTES, 'UTF-8'); ?></code></p><?php endif; ?>
			<div class="table-responsive">
				<table class="table table-striped align-middle">
					<thead>
						<tr>
							<th scope="col" class="w-50"><?php echo Text::_('COM_JOOMLEAGUE_PROFILETEMPLATES_COLUMN_FIELD'); ?></th>
							<th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_PROFILETEMPLATES_COLUMN_BUNDLED'); ?></th>
							<th scope="col" class="text-center"><?php echo Text::_('COM_JOOMLEAGUE_PROFILETEMPLATES_COLUMN_OVERRIDE'); ?></th>
							<th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_PROFILETEMPLATES_COLUMN_PROFILE_VALUE'); ?></th>
							<th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_PROFILETEMPLATES_COLUMN_EFFECTIVE'); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ($group['fields'] as $field) : ?>
						<tr>
							<th scope="row">
								<div><?php echo Text::_($field['label_key']); ?></div>
								<div class="small text-body-secondary"><?php echo Text::_($field['description_key']); ?></div>
							</th>
							<td><?php echo $this->escape($formatValue($field['bundled'])); ?></td>
							<td class="text-center"><?php echo $field['enabled_field']->input; ?><span class="visually-hidden"><?php echo Text::_($field['enabled_field']->description); ?></span></td>
							<td><?php echo $field['value_field']->input; ?></td>
							<td><?php echo $this->escape($formatValue($field['effective'])); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</fieldset>
		<?php echo HTMLHelper::_('uitab.endTab'); ?>
	<?php endforeach; ?>
	<?php echo HTMLHelper::_('uitab.endTabSet'); ?>

	<?php echo $this->form->getInput('profile_version_id'); ?>
	<input type="hidden" name="task" value="">
	<?php echo HTMLHelper::_('form.token'); ?>
</form>
