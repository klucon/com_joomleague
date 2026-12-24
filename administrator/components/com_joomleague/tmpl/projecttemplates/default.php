<?php

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

$formatValue = static function (mixed $value): string {
	if (is_bool($value)) {
		return Text::_($value ? 'JYES' : 'JNO');
	}

	if (is_array($value)) {
		return implode(', ', array_map(static fn ($item): string => (string) $item, $value));
	}

	$key = 'COM_JOOMLEAGUE_TEMPLATE_OPTION_' . strtoupper((string) $value);
	$translated = Text::_($key);

	return $translated === $key ? (string) $value : $translated;
};
?>
<form action="<?php echo Route::_('index.php?option=com_joomleague&view=projecttemplates&project_id=' . (int) $this->project->id); ?>" method="post" name="adminForm" id="adminForm">
	<div class="alert alert-info" role="alert">
		<strong><?php echo $this->escape($this->project->sport_type_name); ?></strong>
		<?php echo Text::_($this->project->profile_name_key); ?> <?php echo $this->escape($this->project->profile_version); ?>.
		<?php echo Text::_('COM_JOOMLEAGUE_PROJECTTEMPLATES_INTRO'); ?>
	</div>

	<?php echo $this->form->renderField('template_master_project_id'); ?>
	<?php echo HTMLHelper::_('uitab.startTabSet', 'projectTemplateTabs', ['active' => $this->templateGroups[0]['code'] ?? '', 'recall' => true, 'breakpoint' => 768]); ?>
	<?php foreach ($this->templateGroups as $group) : ?>
		<?php echo HTMLHelper::_('uitab.addTab', 'projectTemplateTabs', $group['code'], Text::_($group['name_key'])); ?>
		<fieldset class="options-form">
			<legend class="visually-hidden"><?php echo Text::_($group['name_key']); ?></legend>
			<p class="text-body-secondary"><?php echo Text::_($group['description_key']); ?></p>
			<?php if (!empty($group['available_metrics'])) : ?><p class="small"><strong><?php echo Text::_('COM_JOOMLEAGUE_RANKING_AVAILABLE_METRICS'); ?>:</strong> <code><?php echo htmlspecialchars(implode(', ', $group['available_metrics']), ENT_QUOTES, 'UTF-8'); ?></code></p><?php endif; ?>
			<div class="table-responsive">
				<table class="table table-striped align-middle">
					<thead>
						<tr>
							<th scope="col" class="w-50"><?php echo Text::_('COM_JOOMLEAGUE_PROJECTTEMPLATES_COLUMN_FIELD'); ?></th>
							<th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_PROJECTTEMPLATES_COLUMN_INHERITED'); ?></th>
							<th scope="col" class="text-center"><?php echo Text::_('COM_JOOMLEAGUE_PROJECTTEMPLATES_COLUMN_OVERRIDE'); ?></th>
							<th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_PROJECTTEMPLATES_COLUMN_PROJECT_VALUE'); ?></th>
							<th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_PROJECTTEMPLATES_COLUMN_EFFECTIVE'); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ($group['fields'] as $field) : ?>
						<tr>
							<th scope="row">
								<div><?php echo Text::_($field['label_key']); ?></div>
								<div class="small text-body-secondary"><?php echo Text::_($field['description_key']); ?></div>
							</th>
							<td><?php echo $this->escape($formatValue($field['inherited'])); ?></td>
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
	<?php if ($this->legacyArchive !== []) : ?>
		<?php echo HTMLHelper::_('uitab.addTab', 'projectTemplateTabs', 'legacy-archive', Text::_('COM_JOOMLEAGUE_PROJECTTEMPLATES_LEGACY_ARCHIVE')); ?>
		<fieldset class="options-form">
			<legend class="visually-hidden"><?php echo Text::_('COM_JOOMLEAGUE_PROJECTTEMPLATES_LEGACY_ARCHIVE'); ?></legend>
			<p class="text-body-secondary"><?php echo Text::_('COM_JOOMLEAGUE_PROJECTTEMPLATES_LEGACY_ARCHIVE_DESC'); ?></p>
			<?php foreach ($this->legacyArchive as $archived) : ?>
				<details class="mb-3">
					<summary>
						<code><?php echo $this->escape($archived['source_template']); ?></code>
						<?php if ($archived['target_template'] !== null) : ?>&rarr; <code><?php echo $this->escape($archived['target_template']); ?></code><?php else : ?><span class="badge bg-secondary"><?php echo Text::_('COM_JOOMLEAGUE_PROJECTTEMPLATES_LEGACY_ARCHIVE_NOT_CONVERTED'); ?></span><?php endif; ?>
					</summary>
					<pre class="border rounded p-2 mt-2 mb-1" style="white-space: pre-wrap"><?php echo htmlspecialchars($archived['source_params'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></pre>
					<div class="small text-body-secondary">SHA-256 <code><?php echo $this->escape($archived['source_checksum']); ?></code></div>
				</details>
			<?php endforeach; ?>
		</fieldset>
		<?php echo HTMLHelper::_('uitab.endTab'); ?>
	<?php endif; ?>
	<?php echo HTMLHelper::_('uitab.endTabSet'); ?>

	<?php echo $this->form->getInput('project_id'); ?>
	<input type="hidden" name="task" value="">
	<?php echo HTMLHelper::_('form.token'); ?>
</form>
