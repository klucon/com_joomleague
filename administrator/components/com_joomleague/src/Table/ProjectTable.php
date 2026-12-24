<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Administrator\Table;

defined('_JEXEC') or die;

use DateTimeZone;
use Joomla\CMS\Access\Rules;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseDriver;
use Joomla\String\StringHelper;

final class ProjectTable extends Table
{
	protected $_supportNullValue = true;
	private bool $clearPositionSelection = false;
	private bool $clearManualRound = false;

	public function __construct(DatabaseDriver $database)
	{
		parent::__construct('#__joomleague_project', 'id', $database);
	}

	public function bind($array, $ignore = '')
	{
		if (is_array($array) && array_key_exists('position_codes_json', $array)) {
			$this->clearPositionSelection = $array['position_codes_json'] === null && ($this->position_codes_json ?? null) !== null;
		}
		if (is_array($array) && array_key_exists('manual_round_id', $array)) {
			$this->clearManualRound = in_array($array['manual_round_id'], [null, '', 0, '0'], true)
				&& ($this->manual_round_id ?? null) !== null;
		}
		if (isset($array['rules']) && is_array($array['rules'])) {
			$this->setRules(new Rules($array['rules']));
		}

		return parent::bind($array, $ignore);
	}

	public function store($updateNulls = false)
	{
		// Joomla otherwise skips NULL updates when restoring profile inheritance.
		$stored = parent::store($updateNulls || $this->clearPositionSelection || $this->clearManualRound);
		if ($stored) $this->clearPositionSelection = $this->clearManualRound = false;
		return $stored;
	}

	/** Store a new clone inside the caller's PostgreSQL transaction, including its asset. */
	public function storeCloneInTransaction(): bool
	{
		$db = $this->getDatabase();
		if ($db->getServerType() !== 'postgresql') {
			return $this->store();
		}
		if (!empty($this->id) || !empty($this->asset_id)) {
			throw new \LogicException('Transactional clone storage requires a new project.');
		}

		$this->_trackAssets = false;
		try {
			if (!parent::store()) {
				return false;
			}
		} finally {
			$this->_trackAssets = true;
		}

		$asset = new TransactionalAssetTable($db, $this->getDispatcher());
		$parentId = $this->_getAssetParentId();
		$asset->setLocation($parentId, 'last-child');
		$asset->parent_id = $parentId;
		$asset->name = $this->_getAssetName();
		$asset->title = StringHelper::substr($this->_getAssetTitle(), 0, 100);
		$asset->rules = '{}';
		if (!$asset->check() || !$asset->store()) {
			$this->setError($asset->getError());
			return false;
		}
		$this->asset_id = (int) $asset->id;
		$row = (object) ['id' => (int) $this->id, 'asset_id' => $this->asset_id];
		$db->updateObject($this->_tbl, $row, 'id');
		return true;
	}

	public function delete($pk = null)
	{
		$db = $this->getDatabase();
		$db->transactionStart(true);
		$trackAssets = $this->_trackAssets;
		$statementGuard = null;
		try {
			$statementGuard = \Joomleague\Component\Joomleague\Administrator\Service\PostgresqlStatementGuard::attach($db);
			$id = (int) (is_array($pk) ? ($pk['id'] ?? 0) : ($pk ?? $this->id));
			(new \Joomleague\Component\Joomleague\Domain\Service\StandingsFreshnessState($db))->lockProject($id);
			$db->setQuery('DELETE FROM #__joomleague_entry_member_status WHERE member_id IN (SELECT member.id FROM #__joomleague_project_entry_member AS member INNER JOIN #__joomleague_project_entry AS entry ON entry.id=member.entry_id WHERE entry.project_id=' . $id . ')')->execute();
			(new \Joomleague\Component\Joomleague\Administrator\Service\ProjectGroupLifecycle($db))->deleteGroups($id);
			// Joomla's default nested-set asset lock can commit the caller's transaction.
			$this->_trackAssets = false;
			if (!parent::delete($pk)) {
				$db->transactionRollback(true);
				return false;
			}
			if ($trackAssets) {
				$asset = new TransactionalAssetTable($db, $this->getDispatcher());
				if ($asset->loadByName($this->_getAssetName()) && !$asset->delete()) {
					$this->setError($asset->getError());
					$db->transactionRollback(true);
					return false;
				}
			}
			$db->transactionCommit(true);
			return true;
		} catch (\Throwable $error) {
			$db->transactionRollback(true);
			throw $error;
		} finally {
			$statementGuard?->detach($db);
			$this->_trackAssets = $trackAssets;
		}
	}

	public function check(): bool
	{
		try {
			\Joomleague\Component\Joomleague\Administrator\Service\ProjectPositionPolicy::decode($this->position_codes_json ?? null);
		} catch (\Throwable) {
			$this->setError(Text::_('COM_JOOMLEAGUE_PROJECT_POSITIONS_INVALID'));
			return false;
		}
		foreach (['name', 'alias', 'code', 'external_code', 'project_type', 'timezone', 'default_start_time', 'lifecycle_state'] as $field) {
			$this->{$field} = StringHelper::trim((string) ($this->{$field} ?? ''));
		}

		if ($this->name === '') {
			$this->setError(Text::_('COM_JOOMLEAGUE_ERROR_PROJECT_NAME_REQUIRED'));
			return false;
		}

		if ($this->alias === '') {
			$this->alias = OutputFilter::stringURLSafe($this->name);
		}

		if ($this->uuid !== '' && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', (string) $this->uuid) !== 1) {
			$this->setError(Text::_('COM_JOOMLEAGUE_ERROR_UUID_INVALID'));
			return false;
		}

		if ($this->timezone !== '' && !in_array($this->timezone, DateTimeZone::listIdentifiers(), true) && $this->timezone !== 'UTC') {
			$this->setError(Text::_('COM_JOOMLEAGUE_ERROR_PROJECT_TIMEZONE_INVALID'));
			return false;
		}

		if ($this->default_start_time !== '' && preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $this->default_start_time) !== 1) {
			$this->setError(Text::_('COM_JOOMLEAGUE_ERROR_PROJECT_TIME_INVALID'));
			return false;
		}

		if (!in_array($this->current_round_mode, ['manual', 'start', 'end', 'first_match', 'last_match'], true)) {
			$this->setError(Text::_('COM_JOOMLEAGUE_ERROR_PROJECT_ROUND_MODE_INVALID'));
			return false;
		}
		$manualRound = $this->manual_round_id ?? null;
		if ($manualRound === null || $manualRound === '' || $manualRound === 0 || $manualRound === '0') {
			$this->manual_round_id = null;
		} elseif (filter_var($manualRound, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
			|| (int) $this->id < 1 || !(new \Joomleague\Component\Joomleague\Domain\Service\ProjectRoundClock($this->getDatabase()))
				->containsPublishedRound((int) $this->id, (int) $manualRound)) {
			$this->setError(Text::_('COM_JOOMLEAGUE_ERROR_PROJECT_MANUAL_ROUND_INVALID'));
			return false;
		}

		if (!in_array($this->lifecycle_state, ['draft', 'active', 'completed', 'archived'], true)) {
			$this->setError(Text::_('COM_JOOMLEAGUE_ERROR_PROJECT_LIFECYCLE_INVALID'));
			return false;
		}

		if ($this->start_date && $this->end_date && $this->end_date < $this->start_date) {
			$this->setError(Text::_('COM_JOOMLEAGUE_ERROR_PROJECT_DATE_ORDER'));
			return false;
		}

		foreach (['match_events_editor', 'substitutions_editor'] as $field) {
			$value = $this->{$field} ?? 1;
			if (!in_array((string) $value, ['0', '1'], true)) {
				$this->setError(Text::_('COM_JOOMLEAGUE_ERROR_PROJECT_EDITOR_SWITCH_INVALID'));
				return false;
			}
			$this->{$field} = (int) $value;
		}

		if ($this->auto_advance_seconds !== null && $this->auto_advance_seconds !== '' && (int) $this->auto_advance_seconds < 0) {
			$this->setError(Text::_('COM_JOOMLEAGUE_ERROR_PROJECT_AUTO_ADVANCE_INVALID'));
			return false;
		}

		foreach (['code', 'external_code', 'timezone', 'start_date', 'end_date', 'default_start_time', 'picture'] as $field) {
			if (($this->{$field} ?? '') === '') {
				$this->{$field} = null;
			}
		}
		if (($this->auto_advance_seconds ?? '') === '') {
			$this->auto_advance_seconds = null;
		}

		return parent::check();
	}

	protected function _getAssetName(): string
	{
		return 'com_joomleague.project.' . (int) $this->id;
	}

	protected function _getAssetTitle(): string
	{
		return (string) $this->name;
	}

	protected function _getAssetParentId(?Table $table = null, $id = null): int
	{
		$db = $this->getDatabase();
		$extension = 'com_joomleague';
		$query = $db->getQuery(true)
			->select($db->quoteName('id'))
			->from($db->quoteName('#__assets'))
			->where($db->quoteName('name') . ' = :extension')
			->bind(':extension', $extension);
		$db->setQuery($query);
		if ($result = (int) $db->loadResult()) {
			return $result;
		}

		return parent::_getAssetParentId($table, $id);
	}
}
