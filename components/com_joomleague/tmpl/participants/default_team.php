<?php

declare(strict_types=1);

use Joomla\CMS\Router\Route;
use Joomleague\Component\Joomleague\Site\Service\DirectoryPresentation as DirectoryView;

defined('_JEXEC') or die;

$options = $this->directory;
$teamLink = Route::_('index.php?option=com_joomleague&view=team&team_id=' . (int) $participant->team_id . '&project_id=' . (int) $data['project']->id);
$clubLink = $participant->club_id ? Route::_('index.php?option=com_joomleague&view=club&club_id=' . (int) $participant->club_id . '&project_id=' . (int) $data['project']->id) : '';
$nameLink = $options['team_website'] ? htmlspecialchars(DirectoryView::website($participant->team_website), ENT_QUOTES, 'UTF-8') : $teamLink;
$clubNameLink = $options['club_website'] ? htmlspecialchars(DirectoryView::website($participant->club_website), ENT_QUOTES, 'UTF-8') : $clubLink;
?>
<div class="col" data-jl-directory-team>
	<article class="card h-100">
		<div class="card-body">
			<?php if ($options['show_team_picture'] && $participant->entry_picture) : ?>
				<a href="<?php echo $teamLink; ?>" aria-label="<?php echo htmlspecialchars($participant->team_name, ENT_QUOTES, 'UTF-8'); ?>">
					<?php echo DirectoryView::image($participant->entry_picture, $options, 'team'); ?>
				</a>
			<?php endif; ?>
			<h2 class="h5"><?php if ($nameLink) : ?><a href="<?php echo $nameLink; ?>"><?php endif; ?>
				<?php echo htmlspecialchars($participant->team_name, ENT_QUOTES, 'UTF-8'); ?>
				<?php if ($nameLink) : ?></a><?php endif; ?></h2>
			<?php if ($clubLink) : ?>
				<?php if ($options['show_club_mark'] && $participant->club_mark) : ?>
					<a href="<?php echo $clubLink; ?>" aria-label="<?php echo htmlspecialchars($participant->club_name, ENT_QUOTES, 'UTF-8'); ?>">
						<?php echo DirectoryView::image($participant->club_mark, $options, 'mark'); ?>
					</a>
				<?php endif; ?>
				<?php if ($clubNameLink) : ?><a href="<?php echo $clubNameLink; ?>"><?php endif; ?>
				<?php echo htmlspecialchars($participant->club_name, ENT_QUOTES, 'UTF-8'); ?>
				<?php if ($clubNameLink) : ?></a><?php endif; ?>
				<?php if ($options['show_postal_address'] && $participant->postal_address !== '') : ?>
					<div><?php echo htmlspecialchars($participant->postal_address, ENT_QUOTES, 'UTF-8'); ?></div>
				<?php endif; ?>
			<?php endif; ?>
		</div>
	</article>
</div>
