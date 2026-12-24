<?php

declare(strict_types=1);

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomleague\Component\Joomleague\Domain\Service\DecimalDisplayFormatter;

defined('_JEXEC') or die;

$event = $this->event;
$escape = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<div class="com-joomleague-nextmatch">
	<?php if (isset($event['error'])) : ?>
		<h1 class="h3"><?php echo $escape(Text::sprintf('COM_JOOMLEAGUE_NEXTMATCH_PAGE_TITLE', $event['project']->name ?? '')); ?></h1>
		<div class="alert alert-info"><?php echo Text::_($event['error']); ?></div>
	<?php else :
		$item = $event['item'];
		$config = $event['config'];
		$formatter = new IntlDateFormatter(str_replace('-', '_', Factory::getLanguage()->getTag()), IntlDateFormatter::LONG, IntlDateFormatter::SHORT);
		$dateFormatter = new IntlDateFormatter(str_replace('-', '_', Factory::getLanguage()->getTag()), IntlDateFormatter::MEDIUM, IntlDateFormatter::NONE);
		$card = $config['nextmatch_link_details'] ? 'a' : 'div';
		$names = [];
		foreach ($event['participants'] as $participant) {
			$names[$participant->entry_id] = (string) $participant->display_name;
		}
		$score = static function (array $match) use ($escape): string {
			$values = array_map(static fn (array $p): string => $p['score'] === null ? '' : DecimalDisplayFormatter::format($p['score']), $match['participants']);
			return in_array('', $values, true) ? Text::_('JNONE') : $escape(implode(':', $values));
		};
		$sides = static fn (array $match): string => implode(' &ndash; ', array_map(static fn (array $p): string => htmlspecialchars((string) $p['name'], ENT_QUOTES, 'UTF-8'), $match['participants']));
		?>
		<<?php echo $card; ?> class="card text-bg-primary bg-gradient shadow-sm text-decoration-none mb-4"<?php echo $card === 'a' ? ' href="' . Route::_('index.php?option=com_joomleague&view=eventreport&event_id=' . (int) $item->id) . '"' : ''; ?>>
			<div class="card-body">
				<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
					<span class="badge text-bg-light"><?php echo Text::_('COM_JOOMLEAGUE_NEXTMATCH_BADGE'); ?></span>
					<?php if ($config['nextmatch_show_details']) : ?><span class="badge rounded-pill text-bg-light"><?php echo $escape($item->round_name); ?></span><?php endif; ?>
				</div>
				<h1 class="h4 mb-3"><?php echo $escape($item->project_name); ?></h1>
				<div class="d-flex flex-wrap gap-2 mb-3">
					<?php foreach ($event['participants'] as $participant) : ?>
						<span class="badge text-bg-light fs-6"><?php echo $escape($participant->display_name); ?></span>
					<?php endforeach; ?>
				</div>
				<?php if ($config['nextmatch_show_details']) : ?>
					<div class="d-flex flex-wrap gap-3" data-jl-nextmatch-details>
						<span><span class="icon-calendar" aria-hidden="true"></span> <?php echo $escape($formatter->format(strtotime($item->scheduled_start))); ?></span>
						<?php if ($config['nextmatch_show_meeting_time'] && ($item->meeting_time ?? null) !== null) : ?><span data-jl-nextmatch-meeting-time><?php echo $escape(Text::sprintf('COM_JOOMLEAGUE_PROGRAMME_MEETING_TIME', $item->meeting_time)); ?></span><?php endif; ?>
						<?php if ($item->venue_name) : ?><span><span class="icon-location" aria-hidden="true"></span> <?php echo $escape($item->venue_name); ?></span><?php endif; ?>
						<?php if ($item->match_number !== null && $item->match_number !== '') : ?><span><?php echo $escape(Text::_('COM_JOOMLEAGUE_RESULTS_NUMBER_LABEL') . ' ' . $item->match_number); ?></span><?php endif; ?>
					</div>
				<?php endif; ?>
			</div>
		</<?php echo $card; ?>>

		<?php if ($event['officials'] !== []) : ?>
			<section class="mb-4" data-jl-nextmatch-officials>
				<h2 class="h5"><?php echo Text::_('COM_JOOMLEAGUE_TEMPLATE_NEXTMATCH_OFFICIALS'); ?></h2>
				<ul class="list-unstyled mb-0">
					<?php foreach ($event['officials'] as $official) :
						$name = $escape($official->display_name_snapshot);
						if ($config['nextmatch_link_officials'] && (string) $official->actor_kind === 'person' && (int) $official->person_id > 0) {
							$name = '<a href="' . Route::_('index.php?option=com_joomleague&view=person&person_id=' . (int) $official->person_id . '&project_id=' . (int) ($event['project']->id ?? 0)) . '">' . $name . '</a>';
						} ?>
						<li><strong><?php echo $escape($official->role_name_key ? Text::_((string) $official->role_name_key) : (string) $official->role_code); ?>:</strong> <?php echo $name; ?></li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endif; ?>

		<?php if ($event['description'] !== '') : ?>
			<section class="mb-4" data-jl-nextmatch-preview>
				<h2 class="h5"><?php echo Text::_('COM_JOOMLEAGUE_TEMPLATE_NEXTMATCH_PREVIEW'); ?></h2>
				<p><?php echo nl2br($escape($event['description'])); ?></p>
			</section>
		<?php endif; ?>

		<?php if ($event['standings'] !== null) : ?>
			<section class="mb-4" data-jl-nextmatch-standings>
				<h2 class="h5"><?php echo Text::_('COM_JOOMLEAGUE_TEMPLATE_NEXTMATCH_STANDINGS'); ?></h2>
				<div class="table-responsive">
					<table class="table table-sm align-middle">
						<thead><tr>
							<th scope="col"></th>
							<th scope="col" class="text-center"><?php echo Text::_('COM_JOOMLEAGUE_NEXTMATCH_RANK'); ?></th>
							<?php foreach ($event['standings']['metrics'] as $metric) :
								$key = 'COM_JOOMLEAGUE_STANDING_METRIC_' . strtoupper((string) $metric['code']);
								$short = Text::_($key . '_SHORT'); ?>
								<th scope="col" class="text-center" title="<?php echo $escape(Text::_($key)); ?>"><?php echo $escape($short !== $key . '_SHORT' ? $short : Text::_($key)); ?></th>
							<?php endforeach; ?>
						</tr></thead>
						<tbody>
							<?php foreach ($event['participants'] as $participant) : $row = $event['standings']['rows'][$participant->entry_id] ?? null; if ($row === null) continue; ?>
								<tr>
									<th scope="row"><?php echo $escape($participant->display_name); ?></th>
									<td class="text-center"><?php echo (int) $row->rank_number; ?></td>
									<?php foreach ($event['standings']['metrics'] as $metric) : $value = $row->metrics[$metric['code']] ?? null; ?>
										<td class="text-center"><?php echo $value === null ? Text::_('JNONE') : $escape(is_numeric($value) ? DecimalDisplayFormatter::format($value) : $value); ?></td>
									<?php endforeach; ?>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</section>
		<?php endif; ?>

		<?php if ($event['extremes'] !== []) : ?>
			<section class="mb-4" data-jl-nextmatch-extremes>
				<h2 class="h5"><?php echo Text::_('COM_JOOMLEAGUE_TEMPLATE_NEXTMATCH_EXTREMES'); ?></h2>
				<div class="row row-cols-1 row-cols-md-2 g-3">
					<?php
					// Overall, or split by venue as in JL3 (each row with its own switch).
					$extremeRows = $config['nextmatch_extremes_split']
						? array_filter([
							['home', 'win', 'COM_JOOMLEAGUE_NEXTMATCH_HIGHEST_WIN_HOME', $config['nextmatch_extreme_home_win']],
							['home', 'loss', 'COM_JOOMLEAGUE_NEXTMATCH_HIGHEST_LOSS_HOME', $config['nextmatch_extreme_home_loss']],
							['away', 'win', 'COM_JOOMLEAGUE_NEXTMATCH_HIGHEST_WIN_AWAY', $config['nextmatch_extreme_away_win']],
							['away', 'loss', 'COM_JOOMLEAGUE_NEXTMATCH_HIGHEST_LOSS_AWAY', $config['nextmatch_extreme_away_loss']],
						], static fn (array $row): bool => (bool) $row[3])
						: [[null, 'win', 'COM_JOOMLEAGUE_NEXTMATCH_HIGHEST_WIN', true], [null, 'loss', 'COM_JOOMLEAGUE_NEXTMATCH_HIGHEST_LOSS', true]];
					foreach ($event['participants'] as $participant) : $extremes = $event['extremes'][$participant->entry_id] ?? []; ?>
						<div class="col">
							<h3 class="h6"><?php echo $escape($participant->display_name); ?></h3>
							<dl class="mb-0">
								<?php foreach ($extremeRows as [$venue, $kind, $label]) : $match = $venue === null ? ($extremes[$kind] ?? null) : ($extremes[$venue][$kind] ?? null); ?>
									<dt<?php echo $venue === null ? '' : ' data-jl-nextmatch-extreme="' . $venue . '-' . $kind . '"'; ?>><?php echo Text::_($label); ?></dt>
									<dd><?php echo $match === null ? Text::_('JNONE') : $sides($match) . ' ' . $score($match); ?></dd>
								<?php endforeach; ?>
							</dl>
						</div>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endif; ?>

		<?php
		$recordRows = array_filter([
			'home' => $config['nextmatch_show_home_record'] ? 'COM_JOOMLEAGUE_NEXTMATCH_HOME_RECORD' : null,
			'away' => $config['nextmatch_show_away_record'] ? 'COM_JOOMLEAGUE_NEXTMATCH_AWAY_RECORD' : null,
		]);
		if (($event['chances'] ?? null) !== null || ($recordRows !== [] && ($event['records'] ?? []) !== [])) : ?>
			<section class="mb-4" data-jl-nextmatch-records>
				<h2 class="h5"><?php echo Text::_('COM_JOOMLEAGUE_NEXTMATCH_RECORDS'); ?></h2>
				<div class="table-responsive">
					<table class="table table-sm align-middle text-center">
						<thead><tr><th scope="col" class="text-start"><span class="visually-hidden"><?php echo Text::_('COM_JOOMLEAGUE_NEXTMATCH_RECORDS'); ?></span></th><?php foreach ($event['participants'] as $participant) : ?><th scope="col"><?php echo $escape($participant->display_name); ?></th><?php endforeach; ?></tr></thead>
						<tbody>
							<?php if (($event['chances'] ?? null) !== null) : ?>
								<tr data-jl-nextmatch-chances><th scope="row" class="text-start"><?php echo Text::_('COM_JOOMLEAGUE_NEXTMATCH_CHANCES'); ?></th><?php foreach ($event['chances'] as $chance) : ?><td><?php echo $escape(DecimalDisplayFormatter::format(number_format((float) $chance, 2, '.', ''))); ?>&nbsp;%</td><?php endforeach; ?></tr>
							<?php endif; ?>
							<?php foreach ($recordRows as $venue => $label) : ?>
								<tr data-jl-nextmatch-record="<?php echo $venue; ?>"><th scope="row" class="text-start"><?php echo Text::_($label); ?></th>
									<?php foreach ($event['participants'] as $participant) : $record = $event['records'][$participant->entry_id][$venue] ?? null; ?>
										<td><?php echo $record === null ? Text::_('JNONE') : $escape(Text::sprintf('COM_JOOMLEAGUE_NEXTMATCH_RECORD_VALUE', $record['played'], $record['wins'], $record['draws'], $record['losses'])); ?></td>
									<?php endforeach; ?>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</section>
		<?php endif; ?>

		<?php if (($event['recent'] ?? []) !== []) : ?>
			<section class="mb-4" data-jl-nextmatch-recent>
				<h2 class="h5"><?php echo Text::_('COM_JOOMLEAGUE_NEXTMATCH_RECENT'); ?></h2>
				<div class="row row-cols-1 row-cols-md-2 g-3">
					<?php foreach ($event['participants'] as $participant) : $recent = $event['recent'][$participant->entry_id] ?? []; ?>
						<div class="col">
							<h3 class="h6"><?php echo $escape($participant->display_name); ?></h3>
							<?php if ($recent === []) : ?><p class="text-body-secondary"><?php echo Text::_('COM_JOOMLEAGUE_NEXTMATCH_RECENT_EMPTY'); ?></p><?php else : ?>
								<ul class="list-group">
									<?php foreach ($recent as $match) : ?>
										<li class="list-group-item d-flex flex-wrap justify-content-between gap-2">
											<span><?php echo $match['scheduled_start'] === null ? '' : $escape($dateFormatter->format(strtotime($match['scheduled_start']))); ?></span>
											<span><?php echo $sides($match); ?> <a class="fw-bold" href="<?php echo Route::_('index.php?option=com_joomleague&view=eventreport&event_id=' . (int) $match['id']); ?>"><?php echo $match['played'] ? $score($match) : Text::_('COM_JOOMLEAGUE_NEXTMATCH_NOT_PLAYED'); ?></a></span>
										</li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endif; ?>

		<?php if ($config['nextmatch_show_history'] && count($event['participants']) === 2) : ?>
			<section class="mb-4" data-jl-nextmatch-history>
				<h2 class="h5"><?php echo Text::_('COM_JOOMLEAGUE_TEMPLATE_NEXTMATCH_HISTORY'); ?></h2>
				<?php if ($event['history'] === []) : ?>
					<p class="text-body-secondary"><?php echo Text::_('COM_JOOMLEAGUE_NEXTMATCH_HISTORY_EMPTY'); ?></p>
				<?php else : ?>
					<ul class="list-group">
						<?php foreach ($event['history'] as $match) : ?>
							<li class="list-group-item d-flex flex-wrap justify-content-between gap-2">
								<span><?php echo $match['scheduled_start'] === null ? '' : $escape($dateFormatter->format(strtotime($match['scheduled_start']))) . ' &middot; '; ?><?php echo $escape($match['project_name']); ?></span>
								<span><?php echo $sides($match); ?> <a class="fw-bold" href="<?php echo Route::_('index.php?option=com_joomleague&view=eventreport&event_id=' . (int) $match['id']); ?>"><?php echo $score($match); ?></a></span>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</section>
		<?php endif; ?>
	<?php endif; ?>
</div>
