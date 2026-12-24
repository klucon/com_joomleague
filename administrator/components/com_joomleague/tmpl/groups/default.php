<?php

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

Factory::getApplication()->getDocument()->getWebAssetManager()->useScript('core');
$projectId = $this->context['projectId'];
$stage = $this->context['stage'];
$group = $this->context['group'];
$groups = $this->context['groups'];
$entries = $this->context['entries'];
$memberIds = $this->context['memberIds'];
$base = 'index.php?option=com_joomleague&view=groups&stage_id=' . (int) $stage->id . '&project_id=' . (int) $projectId;
$label = fn (string $key): string => $this->escape(Text::_($key));
?>
<div class="alert alert-info" role="status"><?php echo $label('COM_JOOMLEAGUE_GROUPS_PHASE'); ?>: <strong><?php echo $this->escape($stage->name); ?></strong></div>
<div class="mb-3"><a class="btn btn-secondary" href="<?php echo Route::_($base); ?>"><span class="icon-plus" aria-hidden="true"></span> <?php echo $label('COM_JOOMLEAGUE_GROUPS_NEW'); ?></a></div>
<div class="table-responsive"><table class="table table-striped">
<caption><?php echo $label('COM_JOOMLEAGUE_GROUPS_TITLE'); ?></caption>
<thead><tr><th scope="col"><?php echo $label('JGLOBAL_TITLE'); ?></th><th scope="col"><?php echo $label('COM_JOOMLEAGUE_GROUPS_CODE'); ?></th><th scope="col"><?php echo $label('JSTATUS'); ?></th><th scope="col"><?php echo $label('JFIELD_ORDERING_LABEL'); ?></th></tr></thead>
<tbody><?php foreach ($groups as $item) : ?>
<tr><th scope="row"><a href="<?php echo Route::_($base . '&group_id=' . (int) $item->id); ?>"><?php echo $this->escape($item->name); ?></a></th><td><?php echo $this->escape($item->code); ?></td><td><?php echo $label((int) $item->published === 1 ? 'JPUBLISHED' : 'JUNPUBLISHED'); ?></td><td><?php echo (int) $item->ordering; ?></td></tr>
<?php endforeach; ?>
<?php if ($groups === []) : ?><tr><td colspan="4"><?php echo $label('COM_JOOMLEAGUE_GROUPS_EMPTY'); ?></td></tr><?php endif; ?>
</tbody></table></div>
<form action="<?php echo Route::_($base); ?>" method="post" name="adminForm" id="adminForm">
<fieldset class="options-form"><legend><?php echo $label((int) $group->id > 0 ? 'COM_JOOMLEAGUE_GROUPS_EDIT' : 'COM_JOOMLEAGUE_GROUPS_NEW'); ?></legend>
<?php foreach (['name' => 'JGLOBAL_TITLE', 'short_name' => 'COM_JOOMLEAGUE_GROUPS_SHORT_NAME', 'alias' => 'JFIELD_ALIAS_LABEL', 'code' => 'COM_JOOMLEAGUE_GROUPS_CODE', 'picture' => 'COM_JOOMLEAGUE_GROUPS_PICTURE'] as $field => $key) : ?>
<div class="mb-3"><label class="form-label" for="group-<?php echo $field; ?>"><?php echo $label($key); ?></label><input class="form-control" type="text" id="group-<?php echo $field; ?>" name="<?php echo $field; ?>" value="<?php echo $this->escape((string) $group->$field); ?>"<?php echo $field === 'name' ? ' required' : ''; ?>></div>
<?php endforeach; ?>
<div class="mb-3"><label class="form-label" for="group-parent"><?php echo $label('COM_JOOMLEAGUE_GROUPS_PARENT'); ?></label><select class="form-select" id="group-parent" name="parent_id"><option value="0"><?php echo $label('JNONE'); ?></option>
<?php foreach ($groups as $parent) : if ((int) $parent->id === (int) $group->id) continue; ?>
<option value="<?php echo (int) $parent->id; ?>"<?php echo (int) $group->parent_id === (int) $parent->id ? ' selected' : ''; ?>><?php echo $this->escape($parent->name); ?></option>
<?php endforeach; ?></select></div>
<div class="mb-3"><label class="form-label" for="group-description"><?php echo $label('JGLOBAL_DESCRIPTION'); ?></label><textarea class="form-control" rows="4" id="group-description" name="description"><?php echo $this->escape((string) $group->description); ?></textarea></div>
<div class="mb-3"><label class="form-label" for="group-policy"><?php echo $label('COM_JOOMLEAGUE_GROUPS_POLICY'); ?></label><select class="form-select" id="group-policy" name="match_policy">
<?php foreach (['within_group' => 'COM_JOOMLEAGUE_GROUPS_WITHIN', 'phase_results' => 'COM_JOOMLEAGUE_GROUPS_PHASE_RESULTS'] as $value => $key) : ?><option value="<?php echo $value; ?>"<?php echo $group->match_policy === $value ? ' selected' : ''; ?>><?php echo $label($key); ?></option><?php endforeach; ?>
</select></div>
<div class="mb-3"><label class="form-label" for="group-membership"><?php echo $label('COM_JOOMLEAGUE_GROUPS_MEMBERSHIP_POLICY'); ?></label><select class="form-select" id="group-membership" name="membership_policy">
<?php foreach (['include_descendants' => 'COM_JOOMLEAGUE_GROUPS_DESCENDANTS', 'direct' => 'COM_JOOMLEAGUE_GROUPS_DIRECT'] as $value => $key) : ?><option value="<?php echo $value; ?>"<?php echo $group->membership_policy === $value ? ' selected' : ''; ?>><?php echo $label($key); ?></option><?php endforeach; ?>
</select></div>
<div class="mb-3"><label class="form-label" for="group-results-policy"><?php echo $label('COM_JOOMLEAGUE_GROUPS_RESULTS_POLICY'); ?></label><select class="form-select" id="group-results-policy" name="results_policy">
<?php foreach (['' => 'COM_JOOMLEAGUE_GROUPS_RESULTS_INHERIT', 'within_group' => 'COM_JOOMLEAGUE_GROUPS_WITHIN', 'phase_results' => 'COM_JOOMLEAGUE_GROUPS_PHASE_RESULTS'] as $value => $key) : ?><option value="<?php echo $value; ?>"<?php echo ($group->results_policy ?? '') === $value ? ' selected' : ''; ?>><?php echo $label($key); ?></option><?php endforeach; ?>
</select></div>
<div class="mb-3"><label class="form-label" for="group-results-membership"><?php echo $label('COM_JOOMLEAGUE_GROUPS_RESULTS_MEMBERSHIP'); ?></label><select class="form-select" id="group-results-membership" name="results_membership_policy">
<?php foreach (['' => 'COM_JOOMLEAGUE_GROUPS_MEMBERSHIP_INHERIT', 'direct' => 'COM_JOOMLEAGUE_GROUPS_DIRECT', 'include_children' => 'COM_JOOMLEAGUE_GROUPS_CHILDREN', 'include_descendants' => 'COM_JOOMLEAGUE_GROUPS_DESCENDANTS'] as $value => $key) : ?><option value="<?php echo $value; ?>"<?php echo ($group->results_membership_policy ?? '') === $value ? ' selected' : ''; ?>><?php echo $label($key); ?></option><?php endforeach; ?>
</select></div>
<div class="mb-3"><label class="form-label" for="group-status"><?php echo $label('JSTATUS'); ?></label><select class="form-select" name="published" id="group-status"><?php foreach ([1 => 'JPUBLISHED', 0 => 'JUNPUBLISHED'] as $value => $key) : ?><option value="<?php echo $value; ?>"<?php echo (int) $group->published === $value ? ' selected' : ''; ?>><?php echo $label($key); ?></option><?php endforeach; ?></select></div>
<div class="mb-3"><label class="form-label" for="group-ordering"><?php echo $label('JFIELD_ORDERING_LABEL'); ?></label><input class="form-control" type="number" id="group-ordering" name="ordering" value="<?php echo (int) $group->ordering; ?>"></div>
</fieldset>
<fieldset class="mb-3"><legend><?php echo $label('COM_JOOMLEAGUE_GROUPS_MEMBERS'); ?></legend>
<?php foreach ($entries as $entry) : ?><div class="form-check"><input class="form-check-input" type="checkbox" name="entry_ids[]" id="group-entry-<?php echo (int) $entry->id; ?>" value="<?php echo (int) $entry->id; ?>"<?php echo in_array((int) $entry->id, $memberIds, true) ? ' checked' : ''; ?>><label class="form-check-label" for="group-entry-<?php echo (int) $entry->id; ?>"><?php echo $this->escape($entry->name); ?><?php if (!(int) $entry->published) : ?> <span class="badge bg-secondary"><?php echo $label('JUNPUBLISHED'); ?></span><?php endif; ?></label></div><?php endforeach; ?>
<?php if ($entries === []) : ?><p><?php echo $label('COM_JOOMLEAGUE_GROUPS_NO_ENTRIES'); ?></p><?php endif; ?>
</fieldset>
<button class="btn btn-primary" type="submit"><span class="icon-save" aria-hidden="true"></span> <?php echo $label('JAPPLY'); ?></button>
<input type="hidden" name="task" value="groups.save">
<input type="hidden" name="id" value="<?php echo (int) $group->id; ?>">
<input type="hidden" name="stage_id" value="<?php echo (int) $stage->id; ?>">
<input type="hidden" name="project_id" value="<?php echo (int) $projectId; ?>">
<?php echo HTMLHelper::_('form.token'); ?>
</form>
