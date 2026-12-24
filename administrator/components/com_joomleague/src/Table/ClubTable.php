<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Administrator\Table;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseDriver;
use Joomla\String\StringHelper;

final class ClubTable extends Table
{
	use PrivateContactEmailStorage;

	protected $_supportNullValue = true;
	protected $_trackAssets = false;

	public function __construct(DatabaseDriver $database)
	{
		parent::__construct('#__joomleague_club', 'id', $database);
		$this->_trackAssets = false;
	}

	public function check(): bool
	{
		if (!$this->checkPrivateContactEmail()) return false;
		$this->name = StringHelper::trim((string) $this->name);
		$this->alias = StringHelper::trim((string) $this->alias);
		$this->short_name = StringHelper::trim((string) $this->short_name);
		$this->country_code = strtoupper(StringHelper::trim((string) ($this->country_code ?? ''))) ?: null;
		$this->website = StringHelper::trim((string) ($this->website ?? '')) ?: null;
		$this->logo = StringHelper::trim((string) ($this->logo ?? '')) ?: null;
		foreach (['logo_small', 'logo_middle', 'logo_big'] as $field) {
			$this->$field = StringHelper::trim((string) ($this->$field ?? '')) ?: null;
			if (StringHelper::strlen((string) $this->$field) > 255) {
				$this->setError(Text::_('COM_JOOMLEAGUE_ERROR_MEDIA_PATH_TOO_LONG'));
				return false;
			}
		}
		$this->external_code = StringHelper::trim((string) ($this->external_code ?? '')) ?: null;
		$this->founded_date = StringHelper::trim((string) ($this->founded_date ?? '')) ?: null;
		$this->dissolved_date = StringHelper::trim((string) ($this->dissolved_date ?? '')) ?: null;

		if ($this->name === '') {
			$this->setError(Text::_('COM_JOOMLEAGUE_ERROR_CLUB_NAME_REQUIRED'));

			return false;
		}

		if ($this->alias === '') {
			$this->alias = OutputFilter::stringURLSafe($this->name);
		}

		if ($this->country_code !== null && preg_match('/^[A-Z]{2,8}$/', $this->country_code) !== 1) {
			$this->setError(Text::_('COM_JOOMLEAGUE_ERROR_COUNTRY_CODE_INVALID'));

			return false;
		}

		if ($this->founded_date !== null && $this->dissolved_date !== null && $this->dissolved_date < $this->founded_date) {
			$this->setError(Text::_('COM_JOOMLEAGUE_ERROR_CLUB_DATES_INVALID'));

			return false;
		}

		if ($this->uuid !== '' && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', (string) $this->uuid) !== 1) {
			$this->setError(Text::_('COM_JOOMLEAGUE_ERROR_UUID_INVALID'));

			return false;
		}

		return parent::check();
	}
}
