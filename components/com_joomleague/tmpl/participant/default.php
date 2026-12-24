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
use Joomleague\Component\Joomleague\Domain\Service\StandingsDecimal;
use Joomla\CMS\Router\Route;
use Joomla\CMS\HTML\HTMLHelper;
use Joomleague\Component\Joomleague\Site\Service\RosterMemberName;
use Joomleague\Component\Joomleague\Site\Service\RosterPresentation;
use Joomleague\Component\Joomleague\Site\Service\MemberStatusPresentation;
use Joomleague\Component\Joomleague\Domain\Service\CountryPresentation;

defined('_JEXEC') or die;

/** @var Joomleague\Component\Joomleague\Site\View\Participant\HtmlView $this */
$data = $this->participant;
$config = $this->templateConfig;
$visibleMembers = array_values(array_filter($data['members'] ?? [], static function (object $member) use ($config): bool {
	return match ((string) $member->member_person_type) {
		'player', 'participant' => (bool) ($config['show_participant_members'] ?? true),
		'staff' => (bool) ($config['show_staff_members'] ?? true),
		default => true,
	};
}));
$kindLabels = [
	'team' => 'COM_JOOMLEAGUE_PARTICIPANTS_KIND_TEAM',
	'person' => 'COM_JOOMLEAGUE_PARTICIPANTS_KIND_PERSON',
	'group' => 'COM_JOOMLEAGUE_PARTICIPANTS_KIND_GROUP',
];
$personTypeLabels = [
	'player' => 'COM_JOOMLEAGUE_PARTICIPANT_MEMBER_PLAYER',
	'staff' => 'COM_JOOMLEAGUE_PARTICIPANT_MEMBER_STAFF',
	'official' => 'COM_JOOMLEAGUE_PARTICIPANT_MEMBER_OFFICIAL',
	'participant' => 'COM_JOOMLEAGUE_PARTICIPANT_MEMBER_PARTICIPANT',
];
?>
<div class="com-joomleague-participant">
	<?php if (isset($data['error'])) : ?>
		<div class="alert alert-warning"><?php echo Text::_($data['error']); ?></div>
	<?php else : ?>
		<?php
		$participant = $data['participant'];
		$heading = RosterPresentation::title($participant, $config['roster_title_format'] ?? 'participant', $config['roster_show_team_short_name'] ?? false, $config['roster_show_group_in_title'] ?? false);
		$media = ($config['show_personal_data'] ?? true) && ($config['show_participant_picture'] ?? true) ? match ($config['participant_picture_source'] ?? 'automatic') {
			'team_picture' => $participant->team_picture ?? null,
			'project_entry_picture' => $participant->project_entry_picture ?? null,
			'club_logo' => $participant->club_logo ?? null,
			'club_logo_small' => $participant->club_logo_small ?? null,
			'club_logo_middle' => $participant->club_logo_middle ?? null,
			'club_logo_big' => $participant->club_logo_big ?? null,
			'person_picture' => $participant->person_picture ?? null,
			default => $participant->team_logo ?: ($participant->person_picture ?: $participant->team_picture),
		} : null;
		$pictureWidth = (int) ($config['participant_picture_width'] ?? 96);
		$pictureHeight = (int) ($config['participant_picture_height'] ?? 96);
		$description = ($config['participant_description_source'] ?? 'entity') === 'entry_notes'
			? ($participant->notes ?? '')
			: ($participant->entry_kind === 'team' ? $participant->team_description : $participant->person_description);
		?>
		<?php if ($config['show_roster_project_heading'] ?? false) echo \Joomla\CMS\Layout\LayoutHelper::render('joomleague.projectheading', ['project' => (object) ['id' => $participant->project_id], 'view' => 'participant', 'entry_id' => (int) $participant->id, 'stage_id' => (int) ($data['stage_id'] ?? 0), 'group' => $data['group'] ?? null], JPATH_ROOT . '/components/com_joomleague/layouts'); ?>
		<header class="border-bottom pb-3 mb-4">
			<div class="d-flex flex-wrap align-items-start gap-3">
				<?php if ($media) : ?><img data-jl-participant-picture src="<?php echo htmlspecialchars((string) $media, ENT_QUOTES, 'UTF-8'); ?>" alt="" class="img-fluid"<?php if ($pictureWidth > 0) : ?> width="<?php echo $pictureWidth; ?>"<?php endif; ?><?php if ($pictureHeight > 0) : ?> height="<?php echo $pictureHeight; ?>"<?php endif; ?> style="object-fit: contain;"><?php endif; ?>
				<div class="flex-grow-1">
					<div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
						<div><?php if ($config['show_participant_heading'] ?? true) : ?><h1 class="mb-1"><?php echo htmlspecialchars($heading, ENT_QUOTES, 'UTF-8'); ?></h1><?php endif; ?><?php if ($config['show_roster_project_name'] ?? true) : ?><div class="text-body-secondary"><?php echo htmlspecialchars((string) $participant->project_name, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?></div>
						<span class="badge text-bg-secondary"><?php echo Text::_($kindLabels[(string) $participant->entry_kind] ?? 'COM_JOOMLEAGUE_PARTICIPANTS_KIND_GROUP'); ?></span>
					</div>
					<div class="d-flex flex-wrap gap-3 mt-2 small text-body-secondary">
						<?php if ($participant->club_name) : ?><a href="<?php echo Route::_('index.php?option=com_joomleague&view=club&club_id=' . (int) $participant->club_id . '&project_id=' . (int) $participant->project_id); ?>"><?php echo htmlspecialchars((string) $participant->club_name, ENT_QUOTES, 'UTF-8'); ?></a><?php endif; ?>
						<?php if ($participant->seed_number !== null) : ?><span><?php echo Text::sprintf('COM_JOOMLEAGUE_PARTICIPANTS_SEED', (int) $participant->seed_number); ?></span><?php endif; ?>
						<?php if ($participant->bib_number) : ?><span><?php echo Text::sprintf('COM_JOOMLEAGUE_PARTICIPANTS_BIB', htmlspecialchars((string) $participant->bib_number, ENT_QUOTES, 'UTF-8')); ?></span><?php endif; ?>
					</div>
				</div>
			</div>
			<?php if (($config['show_personal_data'] ?? true) && ($config['show_participant_description'] ?? true) && trim((string) $description) !== '') : ?><p data-jl-participant-description class="mt-3 mb-0"><?php echo nl2br(htmlspecialchars((string) $description, ENT_QUOTES, 'UTF-8')); ?></p><?php endif; ?>
		</header>

		<div class="d-flex flex-wrap gap-2 mb-4">
			<?php if ($config['show_results'] ?? true) : ?><a class="btn btn-outline-primary" href="<?php echo Route::_('index.php?option=com_joomleague&view=teamplan&project_id=' . (int) $participant->project_id . '&entry_id=' . (int) $participant->id); ?>"><span class="icon-calendar" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_PARTICIPANT_OPEN_PROGRAM'); ?></a>
			<?php if ((int) $data['statistic_count'] > 0) : ?><a class="btn btn-outline-primary" href="<?php echo Route::_('index.php?option=com_joomleague&view=participantstats&project_id=' . (int) $participant->project_id . '&entry_id=' . (int) $participant->id); ?>"><span class="icon-chart" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_PARTICIPANT_OPEN_STATISTICS'); ?></a><?php endif; ?><?php endif; ?>
			<a class="btn btn-outline-secondary" href="<?php echo Route::_('index.php?option=com_joomleague&view=participants&project_id=' . (int) $participant->project_id); ?>"><span class="icon-users" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_PARTICIPANT_BACK_TO_LIST'); ?></a>
		</div>

		<span id="jl-participant-members" aria-hidden="true"></span>
		<?php if ($visibleMembers !== []) : ?>
			<h2 class="h4"><?php echo Text::_('COM_JOOMLEAGUE_PARTICIPANT_MEMBERS_TITLE'); ?></h2>
			<?php
			$groups = ['cards' => [], 'participants' => [], 'staff' => []];
			foreach ($visibleMembers as $member) {
				$group = match ((string) $member->member_person_type) {
					'player', 'participant' => ($config['participant_members_layout'] ?? 'cards') === 'table' ? 'participants' : 'cards',
					'staff' => ($config['staff_members_layout'] ?? 'cards') === 'table' ? 'staff' : 'cards',
					default => 'cards',
				};
				$groups[$group][] = $member;
			}
			if ($config['group_participant_members_by_position'] ?? false) {
				$positionGroups = []; $staffRows = []; $otherRows = [];
				foreach ($visibleMembers as $member) {
					if (in_array((string) $member->member_person_type, ['player', 'participant'], true)) $positionGroups[(string) ($member->role_code ?? '')][] = $member;
					elseif ($member->member_person_type === 'staff') $staffRows[] = $member;
					else $otherRows[] = $member;
				}
				$groups = [];
				uasort($positionGroups, static fn(array $left, array $right): int => (int) ($left[0]->role_ordering ?? 0) <=> (int) ($right[0]->role_ordering ?? 0));
				foreach ($positionGroups as $positionRows) $groups[] = ['layout' => ($config['participant_members_layout'] ?? 'cards') === 'table' ? 'participants' : 'cards', 'members' => $positionRows, 'position' => $positionRows[0]];
				if ($staffRows !== []) $groups[] = ['layout' => ($config['staff_members_layout'] ?? 'cards') === 'table' ? 'staff' : 'cards', 'members' => $staffRows, 'staff' => true];
				if ($otherRows !== []) $groups[] = ['layout' => 'cards', 'members' => $otherRows];
			} else {
				$groups = array_map(static fn(string $layout, array $rows): array => ['layout' => $layout, 'members' => $rows], array_keys($groups), array_values($groups));
			}
			?>
			<?php foreach ($groups as $rosterGroup) :
				$layout = $rosterGroup['layout']; $members = $rosterGroup['members'];
				if ($members === []) continue;
				$table = $layout !== 'cards';
				$showNumber = $layout === 'staff' ? ($config['show_staff_member_numbers'] ?? true) : ($config['show_participant_member_numbers'] ?? true);
				$countColumns = [];
				$eventColumns = [];
				$statisticColumns = [];
				if ($layout === 'participants' && ($config['show_personal_data'] ?? true)) {
					if ($config['show_roster_minutes'] ?? false) $countColumns['minutes'] = ($config['use_roster_minute_credits'] ?? false) === true
						? 'COM_JOOMLEAGUE_ROSTER_MINUTE_BALANCE' : 'COM_JOOMLEAGUE_ROSTER_COUNT_MINUTES';
					if ($config['show_roster_appearances'] ?? false) $countColumns['played'] = 'COM_JOOMLEAGUE_ROSTER_COUNT_PLAYED';
					if ($config['show_roster_substitutions'] ?? false) $countColumns += [
						'started' => 'COM_JOOMLEAGUE_ROSTER_COUNT_STARTED', 'in' => 'COM_JOOMLEAGUE_ROSTER_COUNT_IN', 'out' => 'COM_JOOMLEAGUE_ROSTER_COUNT_OUT',
					];
					if (($config['show_roster_events'] ?? false) && isset($rosterGroup['position'])) {
						$eventColumns = $data['roster_events']['columns'][(int) ($rosterGroup['position']->roster_position_id ?? 0)] ?? [];
					}
					if (($config['show_roster_statistics'] ?? false) && isset($rosterGroup['position'])) {
						$statisticColumns = $data['roster_statistics']['columns'][(int) ($rosterGroup['position']->roster_position_id ?? 0)] ?? [];
					}
				}
				// JL3 position totals: one row under the position for the event and statistic columns (#49).
				$showTotals = ($config['show_roster_totals'] ?? false) && ($eventColumns !== [] || $statisticColumns !== []);
				$emptyValue = ($config['show_zero_roster_participation'] ?? false) ? '0' : '&ndash;';
				$statisticLabel = static function (object $statistic): string {
					$key = (string) $statistic->name_key;
					$label = $key !== '' ? Text::_($key) : '';
					return $label === '' || $label === $key ? ((string) $statistic->name !== '' ? (string) $statistic->name : (string) $statistic->code) : $label;
				};
				$showCountry = $table && ($config['show_personal_data'] ?? true) && ($config[$layout === 'staff' ? 'staff_member_country_mode' : 'participant_member_country_mode'] ?? 'hidden') !== 'hidden';
				$caption = Text::_($layout === 'staff' || !empty($rosterGroup['staff']) ? 'COM_JOOMLEAGUE_PARTICIPANT_ROSTER_STAFF' : 'COM_JOOMLEAGUE_PARTICIPANT_ROSTER_PLAYERS');
				if ($config['group_participant_members_by_position'] ?? false) $caption .= ' - ' . RosterPresentation::title($participant, 'participant', $config['roster_show_team_short_name'] ?? false);
				$showBirth = false;
				foreach ($members as $row) {
					if (($row->birth_date ?? null) !== null || ($row->birth_year ?? null) !== null || ($row->birth_age ?? null) !== null) { $showBirth = true; break; }
				}
			?>
				<?php if (isset($rosterGroup['position'])) : ?><h3 class="h5" data-jl-roster-position><?php echo htmlspecialchars(RosterPresentation::role($rosterGroup['position'], 'position', ''), ENT_QUOTES, 'UTF-8'); ?></h3><?php endif; ?>
				<?php if (!$table && !empty($rosterGroup['staff'])) : ?><h3 class="h5"><?php echo htmlspecialchars($caption, ENT_QUOTES, 'UTF-8'); ?></h3><?php endif; ?>
				<?php if ($table) : ?>
					<div class="table-responsive">
						<table class="table align-middle">
							<caption class="caption-top"><?php echo htmlspecialchars($caption, ENT_QUOTES, 'UTF-8'); ?></caption>
							<thead><tr>
								<th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_PARTICIPANT_ROSTER_NAME'); ?></th>
								<th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_PARTICIPANT_ROSTER_ROLE'); ?></th>
								<?php if ($showCountry) : ?><th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_PERSON_COUNTRY'); ?></th><?php endif; ?>
								<?php if ($showBirth) : ?><th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_PARTICIPANT_MEMBER_BIRTH_DETAILS'); ?></th><?php endif; ?>
								<?php if ($showNumber) : ?><th scope="col"><?php echo Text::_('COM_JOOMLEAGUE_PARTICIPANT_ROSTER_NUMBER'); ?></th><?php endif; ?>
								<?php foreach ($countColumns as $label) : ?><th scope="col"><?php echo Text::_($label); ?></th><?php endforeach; ?>
								<?php foreach ($eventColumns as $eventType) :
									$key = (string) $eventType->name_key;
									$label = $key !== '' ? Text::_($key) : '';
									if ($label === '' || $label === $key) $label = $eventType->name !== '' ? $eventType->name : $eventType->code;
								?><th scope="col" data-jl-roster-event="<?php echo (int) $eventType->id; ?>"><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></th><?php endforeach; ?>
								<?php foreach ($statisticColumns as $statistic) : ?><th scope="col" data-jl-roster-statistic="<?php echo (int) $statistic->id; ?>"><?php echo htmlspecialchars($statisticLabel($statistic), ENT_QUOTES, 'UTF-8'); ?></th><?php endforeach; ?>
							</tr></thead>
							<tbody>
				<?php else : ?>
					<div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3">
				<?php endif; ?>
				<?php $rowIndexes = []; foreach ($members as $member) :
					$memberType = (string) $member->member_person_type;
					$participating = in_array($memberType, ['player', 'participant'], true);
					$pictureScope = $participating ? 'participant' : ($memberType === 'staff' ? 'staff' : null);
					$showPicture = $pictureScope === null || ($config['show_' . $pictureScope . '_member_pictures'] ?? true);
					$pictureWidth = $pictureScope === null ? 64 : (int) ($config[$pictureScope . '_member_picture_width'] ?? 64);
					$pictureHeight = $pictureScope === null ? 64 : (int) ($config[$pictureScope . '_member_picture_height'] ?? 64);
					$linkProfile = match ($memberType) {
						'player', 'participant' => $config['link_participant_members'] ?? true,
						'staff' => $config['link_staff_members'] ?? true,
						default => true,
					};
					$nameMode = $participating ? ($config['participant_member_name_format'] ?? 'first_last')
						: ($memberType === 'staff' ? ($config['staff_member_name_format'] ?? 'first_last') : 'first_last');
					$nameText = RosterMemberName::format($member, $nameMode);
					$memberName = nl2br(htmlspecialchars($nameText !== '' ? $nameText : Text::_('COM_JOOMLEAGUE_PARTICIPANT_MEMBER_NAME_UNAVAILABLE'), ENT_QUOTES, 'UTF-8'), false);
					$number = htmlspecialchars((string) $member->shirt_number, ENT_QUOTES, 'UTF-8');
					$roleMode = $participating ? ($config['participant_member_position_mode'] ?? 'generic') : ($memberType === 'staff' ? ($config['staff_member_position_mode'] ?? 'generic') : 'generic');
					$role = nl2br(htmlspecialchars(RosterPresentation::role($member, $roleMode, Text::_($personTypeLabels[$memberType] ?? 'COM_JOOMLEAGUE_PARTICIPANT_MEMBER_PARTICIPANT')), ENT_QUOTES, 'UTF-8'), false);
					$countryMode = !($config['show_personal_data'] ?? true) ? 'hidden' : ($participating ? ($config['participant_member_country_mode'] ?? 'hidden') : ($memberType === 'staff' ? ($config['staff_member_country_mode'] ?? 'hidden') : 'hidden'));
					$country = '';
					if ($countryMode !== 'hidden' && (string) ($member->country_code ?? '') !== '') $country = $countryMode === 'country_flag' ? CountryPresentation::html($member->country_code) : htmlspecialchars(CountryPresentation::name($member->country_code), ENT_QUOTES, 'UTF-8');
					$classPrefix = $memberType === 'staff' ? 'staff_row_class_' : 'roster_row_class_';
					$memberIndex = $rowIndexes[$classPrefix] ?? 0; $rowIndexes[$classPrefix] = $memberIndex + 1;
					$rowClass = (string) ($config[$classPrefix . ($memberIndex % 2 === 0 ? 'odd' : 'even')] ?? '');
					$displayNumber = $number;
					if ($participating && ($config['use_participant_number_image'] ?? false) && ($data['number_image'] ?? '') !== '' && $number !== '') $displayNumber = '<span class="position-relative d-inline-block"><img src="' . htmlspecialchars($data['number_image'], ENT_QUOTES, 'UTF-8') . '" alt="" width="36" height="36"><span class="position-absolute top-50 start-50 translate-middle fw-bold">' . $number . '</span></span>';
					$birthParts = [];
					if (($member->birth_date ?? null) !== null) $birthParts[] = '<time datetime="' . htmlspecialchars((string) $member->birth_date, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars((string) HTMLHelper::_('date', $member->birth_date, Text::_('DATE_FORMAT_LC3'), 'UTC'), ENT_QUOTES, 'UTF-8') . '</time>';
					if (($member->birth_year ?? null) !== null) $birthParts[] = htmlspecialchars(Text::sprintf('COM_JOOMLEAGUE_PARTICIPANT_MEMBER_BIRTH_YEAR_VALUE', $member->birth_year), ENT_QUOTES, 'UTF-8');
					if (($member->birth_age ?? null) !== null) $birthParts[] = htmlspecialchars(Text::sprintf('COM_JOOMLEAGUE_PARTICIPANT_MEMBER_AGE_VALUE', (int) $member->birth_age), ENT_QUOTES, 'UTF-8');
					$birthHtml = implode(' / ', $birthParts);
				?>
					<?php if ($table) : ?>
						<tr<?php if ($rowClass !== '') : ?> class="<?php echo htmlspecialchars($rowClass, ENT_QUOTES, 'UTF-8'); ?>"<?php endif; ?>><td><div class="d-flex gap-3 align-items-center">
					<?php else : ?>
						<div class="col"><article class="card h-100<?php if ($rowClass !== '') echo ' ' . htmlspecialchars($rowClass, ENT_QUOTES, 'UTF-8'); ?>"><div class="card-body d-flex gap-3 align-items-start">
					<?php endif; ?>
					<?php if ($showPicture) : ?>
						<?php if ($member->picture) : ?><img src="<?php echo htmlspecialchars((string) $member->picture, ENT_QUOTES, 'UTF-8'); ?>" alt="" class="img-fluid"<?php if ($pictureWidth > 0) : ?> width="<?php echo $pictureWidth; ?>"<?php endif; ?><?php if ($pictureHeight > 0) : ?> height="<?php echo $pictureHeight; ?>"<?php endif; ?> style="object-fit: contain;" loading="lazy"><?php else : ?><span class="icon-user fs-2 text-body-secondary" aria-hidden="true"></span><?php endif; ?>
					<?php endif; ?>
					<div>
						<?php if (!$table) : ?><h3 class="h5 mb-1"><?php endif; ?>
						<?php if ($linkProfile) : ?><a<?php if (!$table) : ?> class="stretched-link text-decoration-none"<?php endif; ?> href="<?php echo Route::_('index.php?option=com_joomleague&view=person&person_id=' . (int) $member->person_id . '&project_id=' . (int) $participant->project_id); ?>"><?php echo $memberName; ?></a><?php else : ?><?php echo $memberName; ?><?php endif; ?>
						<?php if (!$table) : ?>
							</h3><div class="text-body-secondary"><?php echo $role; ?></div>
							<?php if ($country !== '') : ?><div data-jl-member-country><?php echo $country; ?></div><?php endif; ?>
							<?php if ($birthHtml !== '') : ?><div class="text-body-secondary" data-jl-member-birth><?php echo $birthHtml; ?></div><?php endif; ?>
							<?php if (($participating ? ($config['show_participant_member_numbers'] ?? true) : ($memberType === 'staff' ? ($config['show_staff_member_numbers'] ?? true) : true)) && $number !== '') : ?><span class="badge text-bg-light border mt-2"><?php echo Text::sprintf('COM_JOOMLEAGUE_PARTICIPANT_MEMBER_NUMBER', $displayNumber); ?></span><?php endif; ?>
						<?php endif; ?>
						<?php if ((int) $member->is_captain === 1) : ?> <span class="badge text-bg-primary mt-2"><?php echo Text::_('COM_JOOMLEAGUE_PARTICIPANT_MEMBER_CAPTAIN'); ?></span><?php endif; ?>
						<?php echo MemberStatusPresentation::html($member->statuses ?? []); ?>
					</div>
					<?php if ($table) : ?>
						</div></td><td><?php echo $role; ?></td>
						<?php if ($showCountry) : ?><td data-jl-member-country><?php echo $country; ?></td><?php endif; ?>
						<?php if ($showBirth) : ?><td data-jl-member-birth><?php echo $birthHtml; ?></td><?php endif; ?>
						<?php if ($showNumber) : ?><td><?php echo $displayNumber; ?></td><?php endif; ?>
						<?php $history = $data['roster_participation'][(int) ($member->id ?? 0)] ?? null;
						foreach ($countColumns as $key => $label) :
							$count = $history === null && ($config['show_zero_roster_participation'] ?? false)
								? 0 : ($history[$key] ?? null);
						?><td data-jl-roster-count="<?php echo $key; ?>"><?php echo $count === null ? '&ndash;' : htmlspecialchars((string) $count, ENT_QUOTES, 'UTF-8'); ?></td><?php endforeach; ?>
						<?php foreach ($eventColumns as $eventType) :
							$total = $data['roster_events']['totals'][(int) $member->id][(int) $eventType->id] ?? '0';
						?><td data-jl-roster-event="<?php echo (int) $eventType->id; ?>"><?php echo htmlspecialchars($total, ENT_QUOTES, 'UTF-8'); ?></td><?php endforeach; ?>
						<?php foreach ($statisticColumns as $statistic) :
							$value = $data['roster_statistics']['values'][(int) $member->id][(int) $statistic->id] ?? null;
						?><td data-jl-roster-statistic="<?php echo (int) $statistic->id; ?>"><?php echo $value === null ? $emptyValue : htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); ?></td><?php endforeach; ?>
						</tr>
					<?php else : ?>
						</div></article></div>
					<?php endif; ?>
				<?php endforeach; ?>
				<?php if ($table && $showTotals) :
					$position = (int) ($rosterGroup['position']->roster_position_id ?? 0);
					$leading = 2 + (int) $showCountry + (int) $showBirth + (int) $showNumber + count($countColumns);
				?>
					<tr class="fw-semibold" data-jl-roster-totals><th scope="row" colspan="<?php echo $leading; ?>" class="text-end"><?php echo Text::_('COM_JOOMLEAGUE_ROSTER_TOTAL'); ?></th>
					<?php foreach ($eventColumns as $eventType) :
						$sum = '0';
						foreach ($members as $row) $sum = StandingsDecimal::add($sum, (string) ($data['roster_events']['totals'][(int) $row->id][(int) $eventType->id] ?? '0'));
					?><td data-jl-roster-event="<?php echo (int) $eventType->id; ?>"><?php echo StandingsDecimal::compare($sum, '0') > 0 ? htmlspecialchars(StandingsDecimal::normalize($sum), ENT_QUOTES, 'UTF-8') : $emptyValue; ?></td><?php endforeach; ?>
					<?php foreach ($statisticColumns as $statistic) :
						$positive = $data['roster_statistics']['totals_positive'][$position][(int) $statistic->id] ?? false;
					?><td data-jl-roster-statistic="<?php echo (int) $statistic->id; ?>"><?php echo $positive ? htmlspecialchars((string) $data['roster_statistics']['totals'][$position][(int) $statistic->id], ENT_QUOTES, 'UTF-8') : $emptyValue; ?></td><?php endforeach; ?>
					</tr>
				<?php endif; ?>
				<?php if ($table) : ?></tbody></table><?php endif; ?>
				</div>
			<?php endforeach; ?>
		<?php endif; ?>
	<?php endif; ?>
</div>
