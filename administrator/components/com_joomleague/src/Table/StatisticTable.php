<?php
declare(strict_types=1); namespace Joomleague\Component\Joomleague\Administrator\Table; defined('_JEXEC') or die;
use Joomla\CMS\Language\Text; use Joomla\CMS\Table\Table; use Joomla\Database\DatabaseDriver; use Joomla\Database\ParameterType; use Joomla\String\StringHelper; use Joomleague\Component\Joomleague\Domain\Service\StatisticFormula;
final class StatisticTable extends Table { protected $_supportNullValue=true; protected $_trackAssets=false; public function __construct(DatabaseDriver $db){parent::__construct('#__joomleague_statistic','id',$db);$this->_trackAssets=false;} public function check():bool { $this->name=StringHelper::trim((string)$this->name); foreach(['code','statistic_type','scope','value_type','calculation_source'] as $field)$this->$field=strtolower(StringHelper::trim((string)$this->$field)); if((int)$this->sport_type_id<1||$this->name===''){ $this->setError(Text::_('COM_JOOMLEAGUE_ERROR_STATISTIC_REQUIRED'));return false;} foreach(['code','statistic_type','scope','value_type','calculation_source'] as $field)if(preg_match('/^[a-z][a-z0-9_]{0,99}$/',$this->$field)!==1){$this->setError(Text::_('COM_JOOMLEAGUE_ERROR_EXTENSIBLE_CODE_INVALID'));return false;} $db=$this->getDatabase();$id=(int)$this->id;$sid=(int)$this->sport_type_id;$query=$db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__joomleague_statistic'))->where('sport_type_id=:sid')->where('code=:code')->where('id<>:id')->bind(':sid',$sid,ParameterType::INTEGER)->bind(':code',$this->code)->bind(':id',$id,ParameterType::INTEGER);if((int)$db->setQuery($query)->loadResult()>0){$this->setError(Text::_('COM_JOOMLEAGUE_ERROR_STATISTIC_CODE_DUPLICATE'));return false;}
		try {
			$this->checkCalculation($db, (int) $this->sport_type_id, (int) $this->id);
		} catch (\InvalidArgumentException $error) {
			$this->setError(Text::_($error->getMessage()));
			return false;
		}
		return parent::check();
	}

	/** Form input: jform[formula] (type, operand lists, factors, percent symbol) becomes formula_json. */
	public function bind($src, $ignore = []): bool
	{
		$src = is_object($src) ? get_object_vars($src) : $src;
		if (is_array($src) && is_array($src['formula'] ?? null)) {
			$formula = $src['formula'];
			$lists = [];
			foreach (['statistics', 'add', 'subtract', 'numerator', 'denominator', 'events'] as $key) {
				$values = $formula[$key] ?? [];
				$lists[$key] = array_values(array_filter(array_map('strval', is_array($values) ? $values : explode(',', (string) $values)), static fn (string $code): bool => trim($code) !== ''));
			}
			$factors = array_values(array_filter(array_map('trim', explode(',', (string) ($formula['factors'] ?? ''))), static fn (string $factor): bool => $factor !== ''));
			$type = trim((string) ($formula['type'] ?? ''));
			$src['formula_json'] = $type === '' ? null : json_encode(['type' => $type] + $lists + ['factors' => $factors, 'percent_symbol' => (string) ($formula['percent_symbol'] ?? '1') !== '0'], JSON_UNESCAPED_SLASHES);
			if ($type !== '') $src['calculation_source'] = 'formula';
			unset($src['formula']);
		}
		if (is_array($src) && array_key_exists('public_views', $src) && is_array($src['public_views'])) $src['public_views'] = implode(',', $src['public_views']);
		return parent::bind($src, $ignore);
	}

	/** Calculated statistics need a valid formula over codes of the same sport (com_joomleague #181). */
	private function checkCalculation(DatabaseDriver $db, int $sportTypeId, int $id): void
	{
		$precision = trim((string) ($this->display_precision ?? ''));
		if ($precision !== '' && preg_match('/^[0-9]$/D', $precision) !== 1) throw new \InvalidArgumentException('COM_JOOMLEAGUE_ERROR_STATISTIC_PRECISION');
		$this->display_precision = $precision === '' ? null : (int) $precision;
		$views = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) ($this->public_views ?? ''))), static fn (string $view): bool => $view !== '')));
		if (array_diff($views, StatisticFormula::VIEWS) !== []) throw new \InvalidArgumentException('COM_JOOMLEAGUE_ERROR_STATISTIC_VIEWS');
		$this->public_views = $views === [] || count($views) === count(StatisticFormula::VIEWS) ? null : implode(',', array_values(array_intersect(StatisticFormula::VIEWS, $views)));
		$raw = trim((string) ($this->formula_json ?? ''));
		if ($this->calculation_source !== 'formula') {
			if ($raw !== '') throw new \InvalidArgumentException('COM_JOOMLEAGUE_ERROR_STATISTIC_FORMULA_SOURCE');
			$this->formula_json = null;
			return;
		}
		$formula = json_decode($raw, true);
		if (!is_array($formula)) throw new \InvalidArgumentException('COM_JOOMLEAGUE_ERROR_STATISTIC_FORMULA_TYPE');
		$codes = static fn (string $table, string $exclude = '') => $db->setQuery($db->getQuery(true)->select('code')->from($db->quoteName($table))
			->where('sport_type_id = ' . $sportTypeId . ($exclude !== '' ? ' AND id <> ' . $id : '')))->loadColumn();
		$normalized = StatisticFormula::normalize($formula, array_map('strval', $codes('#__joomleague_statistic', 'self')), array_map('strval', $codes('#__joomleague_event_type')));
		$this->statistic_type = 'calculated';
		$this->formula_json = json_encode($normalized, JSON_UNESCAPED_SLASHES);
	}
}

