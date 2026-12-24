<?php

declare(strict_types=1);

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomleague\Component\Joomleague\Site\Service\DirectoryPresentation as DirectoryView;

defined('_JEXEC') or die;

$data = $this->personnel;
$options = $this->directory;
if (!($options['show_officials'] ?? true)) unset($data['groups']['adjudicator']);
?>
<div class="com-joomleague-personnel">
	<?php if (isset($data['error'])) : ?>
		<div class="alert alert-warning"><?php echo Text::_($data['error']); ?></div>
	<?php else : ?>
		<header class="border-bottom pb-3 mb-4">
			<h1 class="mb-1"><?php echo Text::_('COM_JOOMLEAGUE_PERSONNEL_VIEW_TITLE'); ?></h1>
			<div class="text-body-secondary"><?php echo htmlspecialchars((string) $data['project']->name, ENT_QUOTES, 'UTF-8'); ?> <span aria-hidden="true">&middot;</span> <?php echo htmlspecialchars((string) $data['project']->sport_type_name, ENT_QUOTES, 'UTF-8'); ?></div>
		</header>
		<?php if (!array_filter($data['groups'])) : ?>
			<div class="alert alert-info"><?php echo Text::_('COM_JOOMLEAGUE_PERSONNEL_EMPTY'); ?></div>
		<?php endif; ?>
		<?php foreach (['staff', 'adjudicator', 'competition_official', 'event_staff'] as $groupCode) : if (($data['groups'][$groupCode] ?? []) === []) continue; ?>
			<?php
			$official = $groupCode === 'adjudicator';
			$link = !$official || ($options['link_profiles'] ?? true);
			$portraits = !$official || ($options['show_portraits'] ?? true);
			?>
			<section class="mb-5">
				<h2 class="h4 mb-3"><?php echo Text::_('COM_JOOMLEAGUE_PERSONNEL_GROUP_' . strtoupper($groupCode)); ?></h2>
				<div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3">
					<?php foreach ($data['groups'][$groupCode] as $person) : ?>
						<div class="col"><article class="card h-100"><div class="card-body d-flex gap-3 align-items-start">
							<?php if ($portraits && $person->picture) : ?>
								<?php echo DirectoryView::image($person->picture, $official ? $options : ['portrait_width'=>64, 'portrait_height'=>64], 'portrait'); ?>
							<?php elseif ($portraits) : ?><span class="icon-user fs-2 text-body-secondary" aria-hidden="true"></span><?php endif; ?>
							<div class="flex-grow-1"><h3 class="h5 mb-1"><?php if ($link) : ?><a class="stretched-link text-decoration-none" href="<?php echo Route::_('index.php?option=com_joomleague&view=person&person_id=' . (int) $person->person_id . '&project_id=' . (int) $data['project']->id); ?>"><?php endif; ?><?php echo htmlspecialchars((string) $person->name, ENT_QUOTES, 'UTF-8'); ?><?php if ($link) : ?></a><?php endif; ?></h3>
								<?php if ($official && isset($person->birth_year)) : ?><div><?php echo htmlspecialchars(Text::sprintf('COM_JOOMLEAGUE_PARTICIPANT_MEMBER_BIRTH_YEAR_VALUE', (int) $person->birth_year), ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
								<?php if ($person->nickname !== '') : ?><div class="text-body-secondary mb-1"><?php echo htmlspecialchars((string) $person->nickname, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
								<div class="small fw-semibold"><?php echo $person->role_label !== '' ? Text::_($person->role_label) : htmlspecialchars((string) $person->role_code, ENT_QUOTES, 'UTF-8'); ?></div>
								<?php if ($groupCode === 'staff' && $person->entry_count > 0) : ?><div class="small text-body-secondary"><?php echo Text::sprintf('COM_JOOMLEAGUE_PERSONNEL_ENTRY_COUNT', (int) $person->entry_count); ?></div><?php endif; ?>
								<?php if ($groupCode !== 'staff' && (!$official || ($options['show_assignment_counts'] ?? true))) :
									$count = $official && ($options['count_by_project_role'] ?? false) ? $person->linked_count : $person->assignment_count; ?>
									<div class="small text-body-secondary"><?php echo Text::sprintf('COM_JOOMLEAGUE_PERSONNEL_ASSIGNMENT_COUNT', (int) $count); ?></div>
								<?php endif; ?>
							</div>
						</div></article></div>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endforeach; ?>
	<?php endif; ?>
</div>
