<?php
declare(strict_types=1);
defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$mode = $config['regulation_period_display'] ?? 'periods_all';
if ($mode === 'periods_hidden') return;
$scores = $mode === 'period_one' ? array_intersect_key($data['observedScores'], [1 => true]) : $data['observedScores'];
if ($scores === []) return;
?>
<section class="mb-4" data-jl-report-section="observed-scores">
	<h2 class="h4"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_OBSERVED_SCORES'); ?></h2>
	<div class="table-responsive">
		<table class="table table-striped align-middle">
			<thead><tr>
				<th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_SEGMENT'); ?></th>
				<?php foreach ($participants as $participant) : ?>
					<th scope="col" class="text-end"><?php echo htmlspecialchars((string) $participant->name, ENT_QUOTES, 'UTF-8'); ?></th>
				<?php endforeach; ?>
			</tr></thead>
			<tbody>
			<?php foreach ($scores as $period => $byParticipant) : ?>
				<tr>
					<th scope="row"><?php echo Text::sprintf('COM_JOOMLEAGUE_EVENTREPORT_OBSERVED_PERIOD', $period); ?></th>
					<?php foreach ($participants as $participant) : $score = $byParticipant[(int) $participant->id] ?? null; ?>
						<td class="text-end">
						<?php if ($score) : ?>
							<span><?php echo htmlspecialchars($formatNumber($score->numeric_value), ENT_QUOTES, 'UTF-8'); ?></span>
							<?php if ($score->score_basis === 'unspecified') : ?><small class="d-block text-body-secondary"><?php echo Text::_('COM_JOOMLEAGUE_EVENTREPORT_OBSERVED_UNSPECIFIED'); ?></small><?php endif; ?>
						<?php else : echo Text::_('JNONE'); endif; ?>
						</td>
					<?php endforeach; ?>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</section>
