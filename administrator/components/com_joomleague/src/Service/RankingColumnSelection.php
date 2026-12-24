<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Domain\Service;

defined('_JEXEC') or die;

/** Bounded CSV presentation of profile metrics; never a calculation expression. */
final class RankingColumnSelection
{
	/** @return list<array{codes:list<string>,label:?string}>|null */
	public static function parse(array $config, array $availableCodes): ?array
	{
		$order = $config['ordered_metric_codes'] ?? '';
		$labels = $config['ordered_metric_labels'] ?? '';
		if (!is_string($order) || !is_string($labels) || strlen($order) > 4096 || strlen($labels) > 4096) self::invalid();
		if (trim($order) === '') {
			if (trim($labels) !== '') self::invalid();
			return null;
		}
		$tokens = str_getcsv($order, ',', '"', '');
		$names = trim($labels) === '' ? [] : str_getcsv($labels, ',', '"', '');
		if (count($tokens) > 64 || ($names !== [] && count($names) !== count($tokens))) self::invalid();
		$result = []; $used = [];
		foreach ($tokens as $index => $token) {
			$token = trim((string) $token);
			if (!preg_match('/\A[a-z][a-z0-9_]*(?::[a-z][a-z0-9_]*)?\z/D', $token)) self::invalid();
			$codes = explode(':', $token);
			foreach ($codes as $code) {
				if (isset($used[$code]) || !in_array($code, $availableCodes, true)) self::invalid();
				$used[$code] = true;
			}
			$name = isset($names[$index]) ? trim($names[$index]) : null;
			if ($name !== null && (strlen($name) > 160 || preg_match('/[\x00-\x1f\x7f]/', $name))) self::invalid();
			$result[] = ['codes' => $codes, 'label' => $name === '' ? null : $name];
		}
		return $result;
	}

	private static function invalid(): never
	{
		throw new \InvalidArgumentException('COM_JOOMLEAGUE_RANKING_COLUMNS_INVALID');
	}
}
