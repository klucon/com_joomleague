<?php

declare(strict_types=1);

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

defined('_JEXEC') or die;

// Records have already passed the report model's publication and access checks.
$showClock = $config['show_event_clock'] ?? true;
$showValue = $config['show_event_value'] ?? true;
$showNotes = $config['show_event_notes'] ?? true;
?>
<div class="table-responsive" data-jl-event-ticker>
	<table class="table table-striped align-middle">
		<thead><tr>
			<?php if ($showClock) : ?><th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_TICKER_TIME'); ?></th><?php endif; ?>
			<th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_EVENTS'); ?></th>
		</tr></thead>
		<?php foreach ($tickerGroups as $tickerGroup) : ?>
		<tbody>
			<tr><th scope="rowgroup" colspan="<?php echo $showClock ? 2 : 1; ?>">
				<?php echo htmlspecialchars($tickerGroup['phase_code'] !== '' ? $tickerGroup['phase_code'] : Text::_('COM_JOOMLEAGUE_TIMELINE_PHASE_UNSPECIFIED'), ENT_QUOTES, 'UTF-8'); ?>
				<?php if ($tickerGroup['phase_sequence'] > 0) echo ' #' . (int) $tickerGroup['phase_sequence']; ?>
				<?php if ($tickerGroup['basis'] === 'unplaced') echo ' / ' . Text::_('COM_JOOMLEAGUE_TIMELINE_UNPLACED'); ?>
				<?php if (str_starts_with($tickerGroup['basis'], 'unit:')) echo ' / ' . htmlspecialchars(substr($tickerGroup['basis'], 5), ENT_QUOTES, 'UTF-8'); ?>
			</th></tr>
			<?php foreach ($tickerGroup['items'] as $activity) : $record = $activity['record']; ?>
			<?php $linkScope = $config['event_people_link_scope'] ?? 'all'; $linkParticipant = $linkScope === 'all' || ($linkScope === 'favorites' && isset($eventLinkParticipantIds[(int) $record->match_participant_id])); ?>
			<tr data-jl-ticker-kind="<?php echo $activity['kind']; ?>">
				<?php if ($showClock) : ?><td><?php echo $record->clock_value !== null ? htmlspecialchars($formatClock($record->clock_value, $record->clock_unit), ENT_QUOTES, 'UTF-8') : Text::_('COM_JOOMLEAGUE_TIMELINE_UNPLACED'); ?></td><?php endif; ?>
				<td>
					<?php if (isset($participantLabels[(int) $record->match_participant_id])) : ?><div class="text-body-secondary"><?php echo htmlspecialchars($participantLabels[(int) $record->match_participant_id], ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
					<?php if ($activity['kind'] === 'event') : ?>
						<strong><span class="fa-solid <?php echo $eventIcon((string) $record->event_code); ?> fa-fw me-2" aria-hidden="true" data-jl-event-icon></span><?php echo htmlspecialchars(Text::_((string) $record->event_name_key), ENT_QUOTES, 'UTF-8'); ?></strong>
						<?php foreach (['primary', 'secondary'] as $actor) : $name = $record->{$actor . '_name_snapshot'}; $personId = (int) ($record->{$actor . '_public_person_id'} ?? 0); if ($name) : ?>
							<div><?php if (($config['link_event_people'] ?? false) && $linkParticipant && $personId > 0) : ?><a href="<?php echo Route::_('index.php?option=com_joomleague&view=person&person_id=' . $personId . '&project_id=' . (int) $item->project_id); ?>"><?php echo htmlspecialchars((string) $name, ENT_QUOTES, 'UTF-8'); ?></a><?php else : ?><?php echo htmlspecialchars((string) $name, ENT_QUOTES, 'UTF-8'); ?><?php endif; ?></div>
						<?php endif; endforeach; ?>
						<?php if ($showValue && $record->numeric_value !== null) : ?><div><?php echo htmlspecialchars($formatNumber($record->numeric_value), ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
						<?php if ($showValue && $record->text_value !== null && $record->text_value !== '') : ?><div><?php echo htmlspecialchars((string) $record->text_value, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
					<?php else : ?>
						<?php $departure = ($record->change_type ?? '') === 'departure'; ?>
						<strong><span class="fa-solid <?php echo $departure ? 'fa-arrow-down' : 'fa-right-left'; ?> fa-fw me-2" aria-hidden="true" data-jl-event-icon></span><?php echo Text::_($departure ? 'COM_JOOMLEAGUE_EVENTREPORT_DEPARTURE' : 'COM_JOOMLEAGUE_EVENTREPORT_CHANGES'); ?></strong>
						<div><?php echo Text::_('COM_JOOMLEAGUE_TIMELINE_OUTGOING'); ?>: <?php echo htmlspecialchars((string) $record->outgoing_name, ENT_QUOTES, 'UTF-8'); ?></div>
						<?php if (!$departure) : ?><div><?php echo Text::_('COM_JOOMLEAGUE_TIMELINE_INCOMING'); ?>: <?php echo htmlspecialchars((string) $record->incoming_name, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
					<?php endif; ?>
					<?php if (($showNotes || ($activity['kind'] === 'event' && $record->event_code === \Joomleague\Component\Joomleague\Domain\Service\MatchCommentary::CODE)) && $record->notes) : ?><div><?php echo nl2br(htmlspecialchars((string) $record->notes, ENT_QUOTES, 'UTF-8')); ?></div><?php endif; ?>
				</td>
			</tr>
			<?php endforeach; ?>
		</tbody>
		<?php endforeach; ?>
	</table>
</div>
