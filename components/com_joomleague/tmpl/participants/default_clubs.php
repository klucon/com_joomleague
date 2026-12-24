<?php

declare(strict_types=1);

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomleague\Component\Joomleague\Site\Service\DirectoryPresentation as DirectoryView;

defined('_JEXEC') or die;

$options = $this->clubDirectory;
$clubs = [];
foreach ($data['participants'] as $entry) {
	if ($entry->entry_kind === 'team' && $entry->club_id) $clubs[(int) $entry->club_id][] = $entry;
}
if (!$clubs) return;
?>
<section class="mt-4" data-jl-directory-clubs>
	<h2><?php echo Text::_('COM_JOOMLEAGUE_CLUBS_VIEW_TITLE'); ?></h2>
	<?php foreach ($clubs as $clubId => $teams) : $club = $teams[0]; $website = DirectoryView::website($club->club_website); ?>
		<article class="border-top py-3">
			<h3 class="h5">
				<?php if ($options['show_club_mark'] && $club->club_small) : ?>
					<a href="<?php echo Route::_('index.php?option=com_joomleague&view=club&club_id=' . (int) $clubId . '&project_id=' . (int) $data['project']->id); ?>"
						aria-label="<?php echo htmlspecialchars($club->club_name, ENT_QUOTES, 'UTF-8'); ?>">
						<?php echo DirectoryView::image($club->club_small, [], 'mark'); ?>
					</a>
				<?php endif; ?>
				<?php if ($website) : ?><a href="<?php echo htmlspecialchars($website, ENT_QUOTES, 'UTF-8'); ?>"><?php endif; ?>
				<?php echo htmlspecialchars($club->club_name, ENT_QUOTES, 'UTF-8'); ?>
				<?php if ($website) : ?></a><?php endif; ?>
			</h3>
			<?php if ($options['show_postal_address'] && $club->postal_address !== '') : ?>
				<div><?php echo htmlspecialchars($club->postal_address, ENT_QUOTES, 'UTF-8'); ?></div>
			<?php endif; ?>
			<?php if ($options['show_club_teams']) : foreach ($teams as $team) : ?>
				<a class="d-inline-block me-3" href="<?php echo Route::_('index.php?option=com_joomleague&view=team&team_id=' . (int) $team->team_id . '&project_id=' . (int) $data['project']->id); ?>">
					<?php echo DirectoryView::image($team->team_picture, $options, 'team'); ?>
					<?php echo htmlspecialchars($team->team_name, ENT_QUOTES, 'UTF-8'); ?>
				</a>
			<?php endforeach; endif; ?>
		</article>
	<?php endforeach; ?>
</section>
