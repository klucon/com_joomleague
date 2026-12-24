<?php
declare(strict_types=1);

use Joomla\CMS\Language\Text;

defined('_JEXEC') or die;

// Draw only authorized entries. Keep the original ranks even for a single-entry filter.
$rounds = array_values($data['points']);
$lastRank = 0;
$series = [];
foreach ($data['entries'] as $entry) {
	$ranks = [];
	foreach ($rounds as $i => $point) {
		$rank = (int) ($point['ranks'][(int) $entry['id']] ?? 0);
		if ($rank > 0) {
			$ranks[$i] = $rank;
			$lastRank = max($lastRank, $rank);
		}
	}
	if ($ranks) $series[] = [$entry['name'], $ranks];
}
if (!$series) return;
$step = min(32, 480 / $lastRank);
$width = max(320, min(16000, count($rounds) * 64));
$height = 64 + (int) ceil($step * $lastRank);
$x = static fn(int $i): int => count($rounds) === 1 ? intdiv($width, 2)
	: 44 + (int) round($i * ($width - 72) / (count($rounds) - 1));
$y = static fn(int $rank): int => 16 + (int) round($step * $rank);
?>
<figure class="mb-4" data-jl-progression-chart>
	<div class="overflow-auto" tabindex="0" role="region" aria-label="<?php echo $escape(Text::_('COM_JOOMLEAGUE_PROGRESSION_VIEW_TITLE')); ?>">
		<svg width="100%" viewBox="0 0 <?php echo $width; ?> <?php echo $height; ?>" style="min-width:<?php echo $width; ?>px;max-height:560px" aria-hidden="true">
				<?php foreach ($this->zones as $zone) :
					if ($zone['from'] > $lastRank) continue; ?>
					<rect x="34" y="<?php echo $y($zone['from']) - $step / 2; ?>" width="<?php echo $width - 42; ?>"
						height="<?php echo (min($lastRank, $zone['to']) - $zone['from'] + 1) * $step; ?>"
						fill="<?php echo $escape($zone['color']); ?>" opacity=".16" />
				<?php endforeach; ?>
				<?php for ($rank = 1; $rank <= $lastRank; $rank += (int) ceil(20 / $step)) : ?>
					<text x="28" y="<?php echo $y($rank) + 4; ?>" text-anchor="end" fill="currentColor" font-size="13"><?php echo $rank; ?></text>
					<path d="M34 <?php echo $y($rank); ?> H<?php echo $width - 8; ?>" stroke="currentColor" opacity=".14"/>
				<?php endfor; ?>
				<?php foreach ($rounds as $i => $point) : ?>
					<text x="<?php echo $x($i); ?>" y="<?php echo $height - 16; ?>" text-anchor="middle" fill="currentColor" font-size="13">
						<title><?php echo $escape($point['round_name']); ?></title><?php echo $i + 1; ?>
					</text>
				<?php endforeach; ?>
				<?php foreach ($series as $index => [$name, $ranks]) : ?>
					<g stroke="hsl(<?php echo ($index * 137 + 211) % 360; ?> 70% 46%)" stroke-width="2">
					<?php foreach ($ranks as $i => $rank) : ?>
						<?php if (isset($ranks[$i - 1])) : ?>
							<line x1="<?php echo $x($i - 1); ?>" y1="<?php echo $y($ranks[$i - 1]); ?>" x2="<?php echo $x($i); ?>" y2="<?php echo $y($rank); ?>"/>
						<?php endif; ?>
						<circle cx="<?php echo $x($i); ?>" cy="<?php echo $y($rank); ?>" r="3" fill="var(--bs-body-bg, white)">
							<title><?php echo $escape($name . ' · ' . $rounds[$i]['round_name'] . ': ' . $rank); ?></title>
						</circle>
					<?php endforeach; ?>
					</g>
				<?php endforeach; ?>
		</svg>
	</div>
	<figcaption class="d-flex flex-wrap gap-3">
		<?php foreach ($series as $index => [$name]) : ?>
			<span class="ps-2" style="border-inline-start:4px solid hsl(<?php echo ($index * 137 + 211) % 360; ?> 70% 46%)"><?php echo $escape($name); ?></span>
		<?php endforeach; ?>
	</figcaption>
</figure>
