<?php
/**
 * @package     Klucon.JoomLeague
 * @author      Ondřej Klučka <info@klucon.cz>
 * @copyright   (C) 2026 Ondřej Klučka
 * @license     GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Administrator\Service;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/** Project switches that hide the match event and substitution editors; stored data is never changed. */
final class ProjectEditorSwitches
{
	public const EVENTS = 'match_events_editor';
	public const SUBSTITUTIONS = 'substitutions_editor';

	public function __construct(private readonly DatabaseInterface $database) {}

	public function enabled(int $projectId, string $editor): bool
	{
		if (!in_array($editor, [self::EVENTS, self::SUBSTITUTIONS], true)) throw new \InvalidArgumentException('Unknown match editor.');
		if ($projectId < 1) return true;
		$boundProjectId = $projectId;
		$query = $this->database->getQuery(true)->select($this->database->quoteName($editor))
			->from($this->database->quoteName('#__joomleague_project'))->where('id = :projectId')
			->bind(':projectId', $boundProjectId, ParameterType::INTEGER);
		$value = $this->database->setQuery($query)->loadResult();
		return $value === null || (int) $value === 1;
	}
}
