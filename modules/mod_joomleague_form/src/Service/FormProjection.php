<?php
declare(strict_types=1);
namespace Joomleague\Module\Form\Site\Service;
defined('_JEXEC') or die;
use Joomleague\Component\Joomleague\Domain\Service\StandingsCalculator;

/** An outcome-only projection through the existing standings kernel, not a second score comparator. */
final class FormProjection
{
    public static function outcome(array $participants, array $result, int $entryId, array $sourceContract): ?string
    {
        if (($sourceContract['mode'] ?? '') !== 'head_to_head' || count($participants) !== 2
            || !in_array($result['status_code'] ?? '', $sourceContract['included_result_statuses'] ?? [], true)) return null;
        $values = array_column($result['segments'][0]['values'] ?? [], null, 'participant_id');
        $entries = []; $rows = [];
        foreach ($participants as $participant) {
            $value = $values[(int) $participant['participant_id']] ?? null;
            if ($value === null) return null;
            $entries[] = ['id' => (int) $participant['entry_id'], 'name' => (string) $participant['name']];
            $rows[] = ['entry_id' => (int) $participant['entry_id'], 'slot' => (int) $participant['slot'],
                'root_value' => $value['numeric_value'], 'status' => $value['status_code'] ?? ''];
        }
        $metrics = [];
        foreach (['win', 'draw', 'loss'] as $outcome) $metrics[] = ['code' => $outcome, 'operation' => 'count_outcome', 'value_type' => 'integer', 'outcome' => $outcome];
        $contract = ['mode' => 'head_to_head', 'outcome_source' => $sourceContract['outcome_source'] ?? 'root_numeric',
            'included_result_statuses' => $sourceContract['included_result_statuses'], 'scopes' => [['code' => 'total', 'filter' => ['type' => 'always']]],
            'metrics' => $metrics, 'awards' => ['mode' => 'none', 'rules' => [], 'bonus_rules' => []],
            'ordering' => [['metric' => 'win', 'direction' => 'desc', 'nulls' => 'last']]];
        try {
            $calculated = (new StandingsCalculator())->calculate($contract, $entries, [['status' => $result['status_code'], 'participants' => $rows]], 'total');
        } catch (\UnexpectedValueException) {
            // Undetermined source results have no honest W/D/L presentation.
            return null;
        }
        foreach ($calculated as $row) if ($row['id'] === $entryId) {
            foreach (['win', 'draw', 'loss'] as $outcome) if ($row['metrics'][$outcome] === '1') return $outcome;
        }
        return null;
    }

    public static function candidates(array $programme, array $config, int $now): array
    {
        $items = array_filter($programme, static function (array $item) use ($config, $now): bool {
            if (!$item['played'] || $item['status_code'] === 'cancelled' || $item['contest_type'] !== 'head_to_head'
                || count($item['participants']) !== 2 || !$item['scheduled_start']) return false;
            $timestamp = strtotime($item['scheduled_start'] . ' UTC');
            if ($timestamp === false || $timestamp > $now) return false;
            foreach ($item['participants'] as $participant) if ((int) $participant['entry_id'] === $config['entry_id']) {
                return $config['scope'] === 'all' || (int) $participant['slot'] === ($config['scope'] === 'home' ? 1 : 2);
            }
            return false;
        });
        usort($items, static fn(array $a, array $b): int => strcmp($b['scheduled_start'], $a['scheduled_start']) ?: ($b['id'] <=> $a['id']));
        return $items;
    }
}
