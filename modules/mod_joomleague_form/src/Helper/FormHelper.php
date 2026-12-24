<?php
declare(strict_types=1);
namespace Joomleague\Module\Form\Site\Helper;
defined('_JEXEC') or die;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use Joomleague\Component\Joomleague\Domain\Service\ProgrammeReader;
use Joomleague\Component\Joomleague\Domain\Service\StandingsReader;
use Joomleague\Component\Joomleague\Administrator\Service\MatchResultRepository;
use Joomleague\Component\Joomleague\Site\Service\PublicAccess;
use Joomleague\Module\Form\Site\Configuration\FormConfiguration;
use Joomleague\Module\Form\Site\Service\FormProjection;

final class FormHelper
{
    public function getForm(Registry $params): array
    {
        $config = FormConfiguration::fromRegistry($params);
        $empty = ['config' => $config, 'items' => []];
        if (!$config['project_id'] || !$config['entry_id']) return $empty + ['error' => 'MOD_JOOMLEAGUE_FORM_NOT_CONFIGURED'];
        try {
            $app = Factory::getApplication(); $app->bootComponent('com_joomleague');
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            if (!PublicAccess::projectAllowed($db, $config['project_id'])) return $empty + ['error' => 'MOD_JOOMLEAGUE_FORM_UNAVAILABLE'];
            $levels = array_values(array_unique(array_filter(array_map('intval', $app->getIdentity()?->getAuthorisedViewLevels() ?? [1]))));
            $reader = new StandingsReader($db);
            $context = $reader->describe($config['project_id'], $config['stage_id'] ?: null);
            if (($context['contract']['mode'] ?? '') !== 'head_to_head') return $empty + ['error' => 'MOD_JOOMLEAGUE_FORM_UNSUPPORTED'];
            // ProgrammeReader applies publication, ownership and visitor access before result reads.
            $programme = (new ProgrammeReader($db))->forProject($config['project_id'], [$config['entry_id']], $levels, null, $config['stage_id'] ?: null);
            $repository = new MatchResultRepository($db); $items = [];
            foreach (FormProjection::candidates($programme, $config, time()) as $item) {
                $result = $repository->get((int) $item['id']);
                if ($result === null) continue;
                $outcome = FormProjection::outcome($item['participants'], $result, $config['entry_id'], $context['contract']);
                if ($outcome === null) continue;
                $item['outcome'] = $outcome;
                $item['timestamp'] = (int) strtotime($item['scheduled_start'] . ' UTC');
                $items[] = $item;
                if (count($items) === $config['count']) break;
            }
            if (!$items) return $empty + ['error' => 'MOD_JOOMLEAGUE_FORM_EMPTY'];
            if ($config['order'] === 'oldest') $items = array_reverse($items);
            $first = $items[0];
            $entry = current(array_filter($first['participants'], static fn(array $p): bool => (int) $p['entry_id'] === $config['entry_id']));
            return ['config' => $config, 'items' => $items, 'entry_name' => $entry['name'], 'project_name' => $first['project_name'], 'season_name' => $first['season_name']];
        } catch (\Throwable $failure) {
            Log::add('mod_joomleague_form: ' . get_debug_type($failure), Log::WARNING, 'com_joomleague.modules');
            return $empty + ['error' => 'MOD_JOOMLEAGUE_FORM_UNAVAILABLE'];
        }
    }
}
