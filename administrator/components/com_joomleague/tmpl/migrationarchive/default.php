<?php

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomleague\Component\Joomleague\Administrator\Model\MigrationarchiveModel;
use Joomleague\Component\Joomleague\Administrator\Service\MigrationIssueText;

$e = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$language = Factory::getApplication()->getLanguage();
$texts = new MigrationIssueText(
	static fn (string $key): bool => $language->hasKey($key),
	static fn (string $key, mixed ...$args): string => $args === [] ? Text::_($key) : Text::sprintf($key, ...$args)
);
$pretty = static function (?string $json): string {
	$value = json_decode((string) $json, true);

	return is_array($value) ? (string) json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) $json;
};
$base = 'index.php?option=com_joomleague&view=migrationarchive';
$tabs = [
	'open' => Text::sprintf('COM_JOOMLEAGUE_MIGRATIONARCHIVE_TAB_OPEN', $this->issueCounts['open'] ?? 0),
	'resolved' => Text::sprintf('COM_JOOMLEAGUE_MIGRATIONARCHIVE_TAB_RESOLVED', $this->issueCounts['resolved'] ?? 0),
	'records' => Text::_('COM_JOOMLEAGUE_MIGRATIONARCHIVE_TAB_RECORDS'),
];
$contextFields = [
	'date' => 'JDATE', 'project' => 'COM_JOOMLEAGUE_MIGRATIONARCHIVE_PROJECT', 'round' => 'COM_JOOMLEAGUE_MIGRATIONARCHIVE_ROUND',
	'home' => 'COM_JOOMLEAGUE_MIGRATIONARCHIVE_HOME', 'away' => 'COM_JOOMLEAGUE_MIGRATIONARCHIVE_AWAY',
	'score' => 'COM_JOOMLEAGUE_MIGRATIONARCHIVE_SCORE', 'player' => 'COM_JOOMLEAGUE_MIGRATIONARCHIVE_PLAYER',
	'team' => 'COM_JOOMLEAGUE_MIGRATIONARCHIVE_TEAM', 'match_id' => 'COM_JOOMLEAGUE_MIGRATIONARCHIVE_SOURCE_MATCH',
	'details' => 'COM_JOOMLEAGUE_MIGRATIONARCHIVE_DETAILS',
];
?>
<div class="container-fluid">
	<p class="text-body-secondary"><?php echo Text::_('COM_JOOMLEAGUE_MIGRATIONARCHIVE_INTRO'); ?></p>
	<ul class="nav nav-tabs mb-3">
		<?php foreach ($tabs as $key => $text) : ?>
			<li class="nav-item"><a class="nav-link<?php echo $this->tab === $key ? ' active' : ''; ?>"<?php echo $this->tab === $key ? ' aria-current="page"' : ''; ?> href="<?php echo Route::_($base . '&tab=' . $key); ?>"><?php echo $e($text); ?></a></li>
		<?php endforeach; ?>
	</ul>

	<?php if ($this->tab !== 'records') : ?>
		<?php if ($this->issues === []) : ?>
			<div class="card"><div class="card-body text-center py-5"><span class="icon-check fs-1 text-success" aria-hidden="true"></span><p class="mt-3 mb-0"><?php echo Text::_($this->tab === 'open' ? 'COM_JOOMLEAGUE_MIGRATIONARCHIVE_NO_OPEN' : 'COM_JOOMLEAGUE_MIGRATIONARCHIVE_NO_RESOLVED'); ?></p></div></div>
		<?php endif; ?>
		<?php foreach ($this->issues as $issue) : ?>
			<div class="card mb-3" data-jl-migration-issue="<?php echo (int) $issue->id; ?>">
				<div class="card-header d-flex flex-wrap justify-content-between gap-2">
					<h2 class="h6 mb-0"><?php echo $e($texts->title($issue->issue_code)); ?></h2>
					<span class="badge <?php echo $issue->state === 'open' ? 'bg-warning text-dark' : 'bg-success'; ?>"><?php echo Text::_($issue->state === 'open' ? 'COM_JOOMLEAGUE_MIGRATIONARCHIVE_STATE_OPEN' : 'COM_JOOMLEAGUE_MIGRATIONARCHIVE_STATE_RESOLVED'); ?></span>
				</div>
				<div class="card-body">
					<p class="fw-semibold"><?php echo $e($texts->todo($issue->issue_code, $issue->message)); ?></p>
					<dl class="row mb-2">
						<?php foreach ($contextFields as $field => $key) : ?>
							<?php $value = $field === 'details' ? $texts->details($issue->issue_code, $issue->context) : (is_scalar($issue->context[$field] ?? null) ? (string) $issue->context[$field] : ''); ?>
							<?php if ($value !== '') : ?>
								<dt class="col-sm-3"><?php echo Text::_($key); ?></dt><dd class="col-sm-9"><?php echo $e($value); ?></dd>
							<?php endif; ?>
						<?php endforeach; ?>
					</dl>
					<div class="d-flex flex-wrap gap-2 mb-2">
						<?php if ($issue->match_url !== null) : ?><a class="btn btn-primary btn-sm" href="<?php echo Route::_($issue->match_url); ?>"><?php echo Text::_('COM_JOOMLEAGUE_MIGRATIONARCHIVE_OPEN_LINEUP'); ?></a><?php endif; ?>
						<?php if ($issue->round_url !== null) : ?><a class="btn btn-primary btn-sm" href="<?php echo Route::_($issue->round_url); ?>"><?php echo Text::_('COM_JOOMLEAGUE_MIGRATIONARCHIVE_OPEN_ROUND'); ?></a><?php endif; ?>
					</div>
					<?php if ($issue->source_payload_json !== null) : ?>
						<details class="mb-2"><summary><?php echo Text::sprintf('COM_JOOMLEAGUE_MIGRATIONARCHIVE_SOURCE_ROW', $e($texts->table($issue->source_table)), (int) $issue->record_id); ?></summary><pre class="bg-body-tertiary p-2 small text-break" style="white-space:pre-wrap"><?php echo $e($pretty($issue->source_payload_json)); ?></pre></details>
					<?php endif; ?>
					<?php if ($issue->state === 'resolved') : ?>
						<p class="small text-body-secondary mb-2"><?php echo Text::sprintf('COM_JOOMLEAGUE_MIGRATIONARCHIVE_RESOLVED_BY', $e($issue->resolved_by_name ?? '#' . (int) $issue->resolved_by), $e((string) $issue->resolved)); ?><?php if (($issue->resolution['note'] ?? '') !== '') : ?> · <?php echo $e($issue->resolution['note']); ?><?php endif; ?></p>
					<?php endif; ?>
					<?php if ($this->canResolve) : ?>
						<form method="post" action="<?php echo Route::_('index.php?option=com_joomleague'); ?>" class="d-flex flex-wrap gap-2 align-items-center">
							<?php if ($issue->state === 'open') : ?>
								<label class="visually-hidden" for="jl-issue-note-<?php echo (int) $issue->id; ?>"><?php echo Text::_('COM_JOOMLEAGUE_MIGRATIONARCHIVE_NOTE'); ?></label>
								<input type="text" class="form-control form-control-sm" style="max-width:420px" maxlength="2000" name="note" id="jl-issue-note-<?php echo (int) $issue->id; ?>" placeholder="<?php echo $e(Text::_('COM_JOOMLEAGUE_MIGRATIONARCHIVE_NOTE')); ?>">
								<button type="submit" class="btn btn-success btn-sm" name="task" value="migrationarchive.resolve"><?php echo Text::_('COM_JOOMLEAGUE_MIGRATIONARCHIVE_RESOLVE'); ?></button>
							<?php else : ?>
								<button type="submit" class="btn btn-secondary btn-sm" name="task" value="migrationarchive.reopen"><?php echo Text::_('COM_JOOMLEAGUE_MIGRATIONARCHIVE_REOPEN'); ?></button>
							<?php endif; ?>
							<input type="hidden" name="id" value="<?php echo (int) $issue->id; ?>">
							<input type="hidden" name="tab" value="<?php echo $e($this->tab); ?>">
							<?php echo HTMLHelper::_('form.token'); ?>
						</form>
					<?php endif; ?>
				</div>
			</div>
		<?php endforeach; ?>
	<?php else : ?>
		<form method="get" action="<?php echo Route::_('index.php'); ?>" class="row g-2 align-items-end mb-3">
			<input type="hidden" name="option" value="com_joomleague"><input type="hidden" name="view" value="migrationarchive"><input type="hidden" name="tab" value="records">
			<div class="col-md-3"><label class="form-label" for="jl-archive-table"><?php echo Text::_('COM_JOOMLEAGUE_MIGRATIONARCHIVE_SOURCE_TABLE'); ?></label>
				<select class="form-select" id="jl-archive-table" name="source_table"><option value=""><?php echo Text::_('JALL'); ?></option>
					<?php foreach ($this->facets['tables'] as $value => $count) : ?><option value="<?php echo $e($value); ?>"<?php echo $this->filters['table'] === $value ? ' selected' : ''; ?>><?php echo $e($texts->table($value) . ' (' . $count . ')'); ?></option><?php endforeach; ?>
				</select></div>
			<div class="col-md-4"><label class="form-label" for="jl-archive-reason"><?php echo Text::_('COM_JOOMLEAGUE_MIGRATIONARCHIVE_REASON'); ?></label>
				<select class="form-select" id="jl-archive-reason" name="reason"><option value=""><?php echo Text::_('JALL'); ?></option>
					<?php foreach ($this->facets['reasons'] as $value => $count) : ?><option value="<?php echo $e($value); ?>"<?php echo $this->filters['reason'] === $value ? ' selected' : ''; ?>><?php echo $e($texts->reason($value) . ' (' . $count . ')'); ?></option><?php endforeach; ?>
				</select></div>
			<div class="col-md-3"><label class="form-label" for="jl-archive-search"><?php echo Text::_('JSEARCH_FILTER'); ?></label>
				<input class="form-control" type="search" id="jl-archive-search" name="search" maxlength="200" value="<?php echo $e($this->filters['search']); ?>"></div>
			<div class="col-md-2"><button type="submit" class="btn btn-primary w-100"><?php echo Text::_('JSEARCH_FILTER_SUBMIT'); ?></button></div>
		</form>
		<p class="text-body-secondary"><?php echo Text::sprintf('COM_JOOMLEAGUE_MIGRATIONARCHIVE_RECORDS_TOTAL', (int) $this->records['total']); ?></p>
		<?php if ($this->records['items'] !== []) : ?>
			<div class="table-responsive"><table class="table table-sm align-top">
				<thead><tr><th scope="col">#</th><th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_MIGRATIONARCHIVE_SOURCE_TABLE'); ?></th><th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_MIGRATIONARCHIVE_SOURCE_ID'); ?></th><th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_MIGRATIONARCHIVE_REASON'); ?></th><th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_MIGRATIONARCHIVE_CONTENT'); ?></th></tr></thead>
				<tbody>
				<?php foreach ($this->records['items'] as $record) : ?>
					<tr><td><?php echo (int) $record->id; ?></td><td><?php echo $e($texts->table($record->source_table)); ?></td><td><code><?php echo $e($record->source_identity_json); ?></code></td>
						<td><?php echo $e($texts->reason($record->message_code)); ?></td>
						<td><details><summary><?php echo Text::_('COM_JOOMLEAGUE_MIGRATIONARCHIVE_SHOW'); ?></summary><pre class="small text-break mb-0" style="white-space:pre-wrap"><?php echo $e($pretty($record->source_payload_json)); ?></pre></details></td></tr>
				<?php endforeach; ?>
				</tbody></table></div>
			<?php
			$start = (int) $this->filters['start'];
			$query = '&tab=records&source_table=' . rawurlencode($this->filters['table']) . '&reason=' . rawurlencode($this->filters['reason']) . '&search=' . rawurlencode($this->filters['search']);
			?>
			<nav class="d-flex gap-2" aria-label="<?php echo $e(Text::_('JLIB_HTML_PAGINATION')); ?>">
				<?php if ($start > 0) : ?><a class="btn btn-outline-secondary btn-sm" href="<?php echo Route::_($base . $query . '&limitstart=' . max(0, $start - MigrationarchiveModel::PAGE_SIZE)); ?>"><?php echo Text::_('JPREV'); ?></a><?php endif; ?>
				<span class="align-self-center small"><?php echo (int) min($start + 1, $this->records['total']); ?>–<?php echo (int) min($start + MigrationarchiveModel::PAGE_SIZE, $this->records['total']); ?> / <?php echo (int) $this->records['total']; ?></span>
				<?php if ($start + MigrationarchiveModel::PAGE_SIZE < $this->records['total']) : ?><a class="btn btn-outline-secondary btn-sm" href="<?php echo Route::_($base . $query . '&limitstart=' . ($start + MigrationarchiveModel::PAGE_SIZE)); ?>"><?php echo Text::_('JNEXT'); ?></a><?php endif; ?>
			</nav>
		<?php endif; ?>
	<?php endif; ?>
</div>
