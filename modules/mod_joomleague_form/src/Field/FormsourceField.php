<?php
declare(strict_types=1);
namespace Joomleague\Module\Form\Site\Field;
defined('_JEXEC') or die;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomleague\Component\Joomleague\Site\Service\PublicAccess;

/** Backend choices honour the editor's view levels too, not just frontend rendering. */
final class FormsourceField extends ListField
{
    protected $type = 'Formsource';
    protected function getOptions(): array
    {
        $options = parent::getOptions();
        Factory::getApplication()->bootComponent('com_joomleague');
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)->select('project.name AS project_name')
            ->from($db->quoteName('#__joomleague_project', 'project'))
            ->innerJoin($db->quoteName('#__joomleague_competition', 'competition') . ' ON competition.id=project.competition_id AND competition.published=1')
            ->innerJoin($db->quoteName('#__joomleague_season', 'season') . ' ON season.id=project.season_id AND season.published=1')
            ->innerJoin($db->quoteName('#__joomleague_sport_type', 'sport') . ' ON sport.id=project.sport_type_id AND sport.published=1')
            ->where('project.published=1')->where(PublicAccess::condition($db, 'project'))
            ->where(PublicAccess::condition($db, 'competition'))->where(PublicAccess::condition($db, 'season'));
        $entity = (string) $this->element['entity'];
        if ($entity === 'project') {
            $query->select('project.id AS value, project.name AS text')->order('project.name, project.id');
        } elseif ($entity === 'stage') {
            $query->select('stage.id AS value, stage.name AS text')
                ->innerJoin($db->quoteName('#__joomleague_project_stage', 'stage') . ' ON stage.project_id=project.id AND stage.published=1')
                ->order('project.name, stage.ordering, stage.id');
        } elseif ($entity === 'entry') {
            $query->select("entry.id AS value, COALESCE(NULLIF(entry.display_name,''),team.name,CONCAT(person.first_name,' ',person.last_name)) AS text")
                ->innerJoin($db->quoteName('#__joomleague_project_entry', 'entry') . ' ON entry.project_id=project.id AND entry.published=1')
                ->leftJoin($db->quoteName('#__joomleague_team', 'team') . ' ON team.id=entry.team_id AND team.published=1 AND ' . PublicAccess::condition($db, 'team'))
                ->leftJoin($db->quoteName('#__joomleague_person', 'person') . ' ON person.id=entry.person_id AND person.published=1 AND ' . PublicAccess::condition($db, 'person'))
                ->where("((entry.entry_kind='team' AND team.id IS NOT NULL) OR (entry.entry_kind='person' AND person.id IS NOT NULL) OR entry.entry_kind='group')")
                ->order('project.name, text, entry.id');
        } else {
            return $options;
        }
        foreach ($db->setQuery($query)->loadObjectList() as $row) {
            $text = $entity === 'project' ? $row->text : Text::sprintf('MOD_JOOMLEAGUE_FORM_SOURCE_OPTION', $row->project_name, $row->text);
            $options[] = HTMLHelper::_('select.option', (int) $row->value, $text);
        }
        return $options;
    }
}
