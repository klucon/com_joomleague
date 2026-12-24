<?php
declare(strict_types=1);
namespace Joomleague\Module\Form\Site\Configuration;
defined('_JEXEC') or die;
use Joomla\Registry\Registry;

final class FormConfiguration
{
    public static function fromRegistry(Registry $params): array
    {
        $enum = static function (string $name, array $allowed, string $default) use ($params): string {
            $value = (string) $params->get($name, $default);
            return in_array($value, $allowed, true) ? $value : $default;
        };
        $config = [];
        foreach (['project_id', 'entry_id', 'stage_id'] as $name) $config[$name] = max(0, (int) $params->get($name, 0));
        $config['count'] = max(1, min(20, (int) $params->get('count', 5)));
        $config['order'] = $enum('order', ['oldest', 'newest'], 'oldest');
        $config['scope'] = $enum('scope', ['all', 'home', 'away'], 'all');
        $config['orientation'] = $enum('orientation', ['horizontal', 'vertical'], 'horizontal');
        $config['shape'] = $enum('shape', ['circle', 'square'], 'circle');
        $config['size'] = max(32, min(64, (int) $params->get('size', 40)));
        $config['label_mode'] = $enum('label_mode', ['short', 'full'], 'short');
        $config['date_format'] = $enum('date_format', ['short', 'medium', 'long'], 'medium');
        $config['heading'] = mb_substr(trim((string) $params->get('heading', '')), 0, 200);
        foreach (['links', 'tooltips', 'show_context', 'show_order', 'show_legend', 'show_empty', 'tooltip_date', 'tooltip_competition', 'tooltip_stage', 'tooltip_decider'] as $name) {
            $config[$name] = (int) $params->get($name, in_array($name, ['show_legend', 'tooltip_stage'], true) ? 0 : 1) === 1;
        }
        foreach (['win', 'draw', 'loss'] as $outcome) {
            foreach (['color', 'text_color'] as $kind) {
                $value = (string) $params->get($outcome . '_' . $kind, '');
                $config[$outcome . '_' . $kind] = preg_match('/^#[a-f0-9]{6}$/iD', $value) === 1 ? $value : '';
            }
        }
        return $config;
    }
}
