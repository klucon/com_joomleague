<?php

declare(strict_types=1);

/**
 * @package     Joomleague.Site
 * @subpackage  com_joomleague
 *
 * @copyright   (C) 2026 Ondrej Klucka (https://klucon.cz). All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

defined('_JEXEC') or die;

/** @var Joomleague\Component\Joomleague\Site\View\Team\HtmlView $this */
$data = $this->team;
$options = $data['presentation'] ?? [];
$show = static fn(string $key): bool => (bool) ($options[$key] ?? false);
?>
<div class="com-joomleague-team">
	<?php if (isset($data['error'])) : ?>
		<div class="alert alert-warning"><?php echo Text::_($data['error']); ?></div>
	<?php else : ?>
		<?php $team = $data['team']; $media = (string) ($team->page_picture ?? ''); $projectContext = (int) ($data['template_project_id'] ?? 0); ?>
		<?php if ($show('show_project_heading') && $projectContext > 0) echo LayoutHelper::render('joomleague.projectheading', ['project' => (object) ['id' => $projectContext], 'view' => 'team'], JPATH_ROOT . '/components/com_joomleague/layouts'); ?>
		<header class="border-bottom pb-3 mb-4">
			<div class="d-flex flex-wrap gap-3 align-items-start">
				<?php if ($show('show_team_picture')) : ?><?php if ($media) : ?><?php echo \Joomleague\Component\Joomleague\Site\Service\DirectoryPresentation::image($media, $options, 'picture'); ?><?php else : ?><span class="icon-users fs-1 text-body-secondary" aria-hidden="true"></span><?php endif; ?><?php endif; ?>
				<div class="flex-grow-1">
					<h1 class="mb-1"><?php echo htmlspecialchars((string) $team->name, ENT_QUOTES, 'UTF-8'); ?></h1>
					<?php if ($show('show_team_info') && ($team->middle_name || $team->short_name)) : ?><div class="text-body-secondary"><?php echo htmlspecialchars((string) ($team->middle_name ?: $team->short_name), ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
					<?php $clubAddress = $show('show_club_info') ? \Joomleague\Component\Joomleague\Site\Service\DirectoryPresentation::address($team->club_metadata ?? null) : ''; ?>
					<?php if ($clubAddress !== '') : ?><address class="mt-2 mb-0 small text-body-secondary" data-jl-team-club-address><span class="visually-hidden"><?php echo Text::_('COM_JOOMLEAGUE_CLUB_POSTAL_ADDRESS'); ?>: </span><?php echo htmlspecialchars($clubAddress, ENT_QUOTES, 'UTF-8'); ?></address><?php endif; ?>
					<div class="d-flex flex-wrap gap-2 mt-3">
						<?php if ($team->club_name) : ?><a class="btn btn-sm btn-outline-secondary" href="<?php echo Route::_('index.php?option=com_joomleague&view=club&club_id=' . (int) $team->club_id . ($projectContext > 0 ? '&project_id=' . $projectContext : '')); ?>"><span class="icon-shield" aria-hidden="true"></span> <?php echo htmlspecialchars((string) $team->club_name, ENT_QUOTES, 'UTF-8'); ?></a><?php endif; ?>
						<?php $clubWebsite = $show('show_club_info') ? \Joomleague\Component\Joomleague\Site\Service\DirectoryPresentation::website((string) ($team->club_website ?? '')) : ''; ?>
						<?php if ($clubWebsite !== '') : ?><a class="btn btn-sm btn-outline-secondary" href="<?php echo htmlspecialchars($clubWebsite, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" data-jl-team-club-website><span class="icon-out-2" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_CLUB_WEBSITE'); ?></a><?php endif; ?>
						<?php if ($show('show_team_info') && $team->website) : ?><a class="btn btn-sm btn-outline-primary" href="<?php echo htmlspecialchars((string) $team->website, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer"><span class="icon-out-2" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_TEAM_WEBSITE'); ?></a><?php endif; ?>
					</div>
				</div>
			</div>
			<?php if ($show('show_description') && trim((string) $team->description) !== '') : ?><p class="mt-3 mb-0"><?php echo nl2br(htmlspecialchars((string) $team->description, ENT_QUOTES, 'UTF-8')); ?></p><?php endif; ?>
			<?php if ($show('show_notes') && trim((string) ($team->notes ?? '')) !== '') : ?><p class="mt-3 mb-0" data-jl-team-notes><?php echo nl2br(htmlspecialchars((string) $team->notes, ENT_QUOTES, 'UTF-8')); ?></p><?php endif; ?>
		</header>
		<?php if ($show('show_custom_fields')) echo LayoutHelper::render('joomleague.fields', ['context' => 'com_joomleague.team', 'item' => $team], JPATH_ROOT . '/components/com_joomleague/layouts'); ?>

		<?php if ($show('show_history')) : ?>
		<h2 class="h4"><?php echo Text::_('COM_JOOMLEAGUE_TEAM_PROJECTS_TITLE'); ?></h2>
		<?php if ($data['projects'] === []) : ?>
			<div class="alert alert-info"><?php echo Text::_('COM_JOOMLEAGUE_TEAM_PROJECTS_EMPTY'); ?></div>
		<?php else : ?>
			<div class="list-group">
				<?php foreach ($data['projects'] as $project) : ?>
					<div class="list-group-item">
						<strong><?php echo htmlspecialchars((string) $project->project_name, ENT_QUOTES, 'UTF-8'); ?></strong>
						<small class="d-block text-body-secondary mb-2"><?php echo htmlspecialchars((string) $project->competition_name, ENT_QUOTES, 'UTF-8'); ?> <span aria-hidden="true">&middot;</span> <?php echo htmlspecialchars((string) $project->season_name, ENT_QUOTES, 'UTF-8'); ?> <span aria-hidden="true">&middot;</span> <?php echo htmlspecialchars((string) $project->sport_type_name, ENT_QUOTES, 'UTF-8'); ?></small>
						<div class="d-flex flex-wrap gap-2">
							<?php $entryQuery = '&project_id=' . (int) $project->project_id . '&entry_id=' . (int) $project->id; ?>
							<?php if ($show('history_link_participant')) : ?><a class="btn btn-sm btn-outline-secondary" href="<?php echo Route::_('index.php?option=com_joomleague&view=participant' . $entryQuery); ?>" data-jl-team-history-participant><span class="icon-user" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_CLUB_PARTICIPANT_DETAIL'); ?></a><?php endif; ?>
							<?php if ($show('history_link_programme')) : ?><a class="btn btn-sm btn-outline-primary" href="<?php echo Route::_('index.php?option=com_joomleague&view=teamplan' . $entryQuery); ?>" data-jl-team-history-programme><span class="icon-calendar" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_CLUB_TEAM_PROGRAMME'); ?></a><?php endif; ?>
							<?php if ($show('history_link_standings')) : ?><a class="btn btn-sm btn-outline-primary" href="<?php echo Route::_('index.php?option=com_joomleague&view=standings&project_id=' . (int) $project->project_id); ?>" data-jl-team-history-standings><span class="icon-list" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_TEAM_HISTORY_STANDINGS'); ?></a><?php endif; ?>
							<?php if ($show('history_link_results')) : ?><a class="btn btn-sm btn-outline-primary" href="<?php echo Route::_('index.php?option=com_joomleague&view=results&project_id=' . (int) $project->project_id); ?>" data-jl-team-history-results><span class="icon-checkbox-checked" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_TEAM_HISTORY_RESULTS'); ?></a><?php endif; ?>
							<?php if ($show('history_link_statistics')) : ?><a class="btn btn-sm btn-outline-primary" href="<?php echo Route::_('index.php?option=com_joomleague&view=participantstats' . $entryQuery); ?>" data-jl-team-history-statistics><span class="icon-chart" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_TEAM_HISTORY_STATISTICS'); ?></a><?php endif; ?>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<?php endif; ?>
	<?php endif; ?>
</div>
