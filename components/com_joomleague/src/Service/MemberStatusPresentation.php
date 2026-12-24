<?php
declare(strict_types=1);
namespace Joomleague\Component\Joomleague\Site\Service;
defined('_JEXEC') or die;
use Joomla\CMS\Language\Text;

final class MemberStatusPresentation
{
    public static function html(array $statuses): string
    {
        $html = '';
        foreach ($statuses as $status) {
            $code = $status['code'] ?? '';
            if (!is_string($code)) continue;
            $icon = ['injury'=>'fa-kit-medical', 'suspension'=>'fa-ban', 'absence'=>'fa-person-walking-arrow-right'][$code] ?? null;
            if ($icon === null) continue;
            $parts = [Text::_('COM_JOOMLEAGUE_MEMBER_STATUS_' . strtoupper($code))];
            foreach (['start','end'] as $edge) {
                $period = $status[$edge] ?? [];
                $value = implode(' / ', array_filter([(string) ($period['date'] ?? ''), (string) ($period['name'] ?? '')], static fn(string $value): bool=>$value !== ''));
                if ($value !== '') $parts[] = Text::_('COM_JOOMLEAGUE_MEMBER_STATUS_' . strtoupper($edge)) . ': ' . $value;
            }
            if (($status['detail'] ?? '') !== '') $parts[] = (string) $status['detail'];
            $label = htmlspecialchars(implode("\n", $parts), ENT_QUOTES, 'UTF-8');
            $html .= '<span class="badge text-bg-secondary ms-1" data-jl-member-status="' . $code . '" tabindex="0" title="' . $label . '"><span class="fa-solid ' . $icon . '" aria-hidden="true"></span><span class="visually-hidden">' . $label . '</span></span>';
        }
        return $html;
    }
}
