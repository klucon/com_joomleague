<?php

/**
 * @package     Klucon.JoomLeague
 * @author      Ondřej Klučka <info@klucon.cz>
 * @copyright   (C) 2026 Ondřej Klučka
 * @license     GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Service;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * Event and statistic ranking pages with their project template.
 *
 * Without a selected code and with overview rows the page lists every ranking with that many rows (JL3 overview);
 * otherwise one ranking with the configured number of rows.
 */
final class RankingPage
{
	/** @param callable(?string,int):array<string,mixed> $read @return array<string,mixed> */
	public static function build(DatabaseInterface $db, int $projectId, ?string $code, string $templateCode, string $codeField, callable $read): array
	{
		$config = (new ProjectTemplateProvider($db))->resolve($projectId, $templateCode);
		$overview = (int) ($config['ranking_overview_rows'] ?? 0);
		$presentation = new RankingRowPresentation($db);
		if ($code === null && $overview > 0) {
			$data = $read(null, $overview);
			if (isset($data['error'])) return $data;
			$sections = [];
			foreach ($data['definitions'] as $definition) {
				$ranking = $read((string) $definition->{$codeField}, $overview);
				$sections[] = ['definition' => $definition, 'rows' => $presentation->apply($ranking['rows'] ?? [], $projectId, $config)];
			}
			$data['rows'] = [];
			$data['overview'] = true;
		} else {
			$data = $read($code, max(1, (int) ($config['ranking_rows'] ?? 100)));
			if (isset($data['error'])) return $data;
			$data['rows'] = $presentation->apply($data['rows'] ?? [], $projectId, $config);
			$selected = null;
			foreach ($data['definitions'] ?? [] as $definition) if ((string) $definition->{$codeField} === (string) ($data['selected_code'] ?? '')) $selected = $definition;
			$sections = $selected === null ? [] : [['definition' => $selected, 'rows' => $data['rows']]];
			$data['overview'] = false;
		}
		$data['sections'] = $sections;
		$data['presentation'] = $config;
		$payload = (string) $db->setQuery($db->getQuery(true)->select('version.payload_json')
			->from($db->quoteName('#__joomleague_project', 'project'))
			->innerJoin($db->quoteName('#__joomleague_sport_profile_version', 'version') . ' ON version.id = project.profile_version_id')
			->where('project.id = :project')->bind(':project', $projectId, ParameterType::INTEGER))->loadResult();
		$data['profile'] = is_array($decoded = json_decode($payload, true)) ? $decoded : [];
		return $data;
	}
}
