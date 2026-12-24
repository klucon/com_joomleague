<?php
declare(strict_types=1);
defined('_JEXEC') or die;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

$config = $teamForm['config'];
if (isset($teamForm['error']) && !$config['show_empty']) return;
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$id = 'jl-form-' . (int) $module->id . '-' . bin2hex(random_bytes(4));
$assets = Factory::getApplication()->getDocument()->getWebAssetManager();
$assets->registerAndUseStyle('mod_joomleague_form.style', 'mod_joomleague_form/form.css', ['version' => 'auto']);
if ($config['tooltips']) $assets->registerAndUseScript('mod_joomleague_form.tooltips', 'mod_joomleague_form/form.js', ['version' => 'auto'], ['defer' => true]);
$style = ['--jl-form-size:' . $config['size'] . 'px'];
foreach (['win', 'draw', 'loss'] as $outcome) foreach (['color', 'text_color'] as $kind) {
    if ($config[$outcome . '_' . $kind] !== '') $style[] = '--jl-form-' . $outcome . '-' . str_replace('_', '-', $kind) . ':' . $config[$outcome . '_' . $kind];
}
$dateStyles = ['short' => IntlDateFormatter::SHORT, 'medium' => IntlDateFormatter::MEDIUM, 'long' => IntlDateFormatter::LONG];
$formatter = new IntlDateFormatter(str_replace('-', '_', Factory::getLanguage()->getTag()), $dateStyles[$config['date_format']], IntlDateFormatter::NONE, (string) Factory::getApplication()->get('offset', 'UTC'));
?>
<div id="<?= $id ?>" class="mod-joomleague-form <?= $escape($params->get('moduleclass_sfx', '')) ?>" data-order="<?= $config['order'] ?>" data-orientation="<?= $config['orientation'] ?>" data-shape="<?= $config['shape'] ?>" data-label-mode="<?= $config['label_mode'] ?>" style="<?= $escape(implode(';', $style)) ?>">
<?php if (isset($teamForm['error'])): ?>
    <p class="jl-form-empty"><?= $escape(Text::_($teamForm['error'])) ?></p>
<?php else: ?>
    <?php if ($config['heading'] !== ''): ?><h3 class="jl-form-heading"><?= $escape($config['heading']) ?></h3><?php endif; ?>
    <?php if ($config['show_context']): ?><p class="jl-form-context"><?= $escape($teamForm['entry_name']) ?><br><?= $escape(Text::sprintf('MOD_JOOMLEAGUE_FORM_CONTEXT', $teamForm['project_name'], $teamForm['season_name'])) ?></p><?php endif; ?>
    <ol class="jl-form-list" aria-label="<?= $escape(Text::_('MOD_JOOMLEAGUE_FORM_ORDER_' . strtoupper($config['order']))) ?>">
    <?php foreach ($teamForm['items'] as $index => $item):
        $outcome = $item['outcome']; $participants = $item['participants'];
        $label = Text::_('MOD_JOOMLEAGUE_FORM_' . strtoupper($outcome));
        $symbol = Text::_('MOD_JOOMLEAGUE_FORM_' . strtoupper($outcome) . '_SHORT');
        $score = implode(' : ', array_map(static fn(array $p): string => $p['score'] === null ? Text::_('MOD_JOOMLEAGUE_FORM_SCORE_UNKNOWN') : (string) $p['score'], $participants));
        try { $timezone = new DateTimeZone($item['timezone'] ?: (string) Factory::getApplication()->get('offset', 'UTC')); }
        catch (Exception) { $timezone = new DateTimeZone('UTC'); }
        $formatter->setTimeZone($timezone);
        $date = (string) $formatter->format($item['timestamp']);
        $matchLabel = Text::sprintf('MOD_JOOMLEAGUE_FORM_MATCH', $participants[0]['name'], $participants[1]['name']);
        $accessible = Text::sprintf('MOD_JOOMLEAGUE_FORM_ITEM_LABEL', $label, $matchLabel, $score, $date);
        $tooltipId = $id . '-detail-' . $index;
        $tag = $config['links'] ? 'a' : ($config['tooltips'] ? 'button' : 'span');
    ?>
        <li class="jl-form-item" data-match-id="<?= (int) $item['id'] ?>" data-outcome="<?= $outcome ?>">
            <<?= $tag ?> class="jl-form-badge jl-form-<?= $outcome ?>" aria-label="<?= $escape($accessible) ?>"<?= $config['links'] ? ' href="' . $escape(Route::_('index.php?option=com_joomleague&view=eventreport&event_id=' . (int) $item['id'], false)) . '"' : ($tag === 'button' ? ' type="button"' : '') ?><?= $config['tooltips'] ? ' data-jl-form-trigger aria-describedby="' . $tooltipId . '"' : '' ?>><?= $escape($config['label_mode'] === 'short' ? $symbol : $label) ?></<?= $tag ?>>
            <?php if ($config['tooltips']): ?><span id="<?= $tooltipId ?>" class="jl-form-tooltip" role="tooltip" hidden>
                <strong><?= $escape($matchLabel) ?></strong><span class="jl-form-score"><?= $escape($score) ?></span>
                <?php if ($config['tooltip_date']): ?><time datetime="<?= gmdate('c', $item['timestamp']) ?>"><?= $escape($date) ?></time><?php endif; ?>
                <?php if ($config['tooltip_competition']): ?><span><?= $escape($item['competition_name']) ?></span><?php endif; ?>
                <?php if ($config['tooltip_stage']): ?><span><?= $escape(Text::sprintf('MOD_JOOMLEAGUE_FORM_STAGE_ROUND', $item['stage_name'], $item['round_name'])) ?></span><?php endif; ?>
                <?php if ($config['tooltip_decider'] && $item['decider'] !== null): $values = array_map(static fn(array $p): string => (string) ($item['decider']['values'][$p['participant_id']] ?? Text::_('MOD_JOOMLEAGUE_FORM_SCORE_UNKNOWN')), $participants); ?><span><?= $escape(Text::sprintf('MOD_JOOMLEAGUE_FORM_DECIDER', implode(' : ', $values))) ?></span><?php endif; ?>
            </span><?php endif; ?>
        </li>
    <?php endforeach; ?>
    </ol>
    <?php if ($config['show_order']): ?><p class="jl-form-order"><?= $escape(Text::_('MOD_JOOMLEAGUE_FORM_ORDER_' . strtoupper($config['order']))) ?></p><?php endif; ?>
    <?php if ($config['show_legend']): ?><p class="jl-form-legend"><?php foreach (['win', 'draw', 'loss'] as $outcome): ?><span><?= $escape(Text::sprintf('MOD_JOOMLEAGUE_FORM_LEGEND_ITEM', Text::_('MOD_JOOMLEAGUE_FORM_' . strtoupper($outcome) . '_SHORT'), Text::_('MOD_JOOMLEAGUE_FORM_' . strtoupper($outcome)))) ?></span><?php endforeach; ?></p><?php endif; ?>
<?php endif; ?>
</div>
