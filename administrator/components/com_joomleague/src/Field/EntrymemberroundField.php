<?php
declare(strict_types=1);
namespace Joomleague\Component\Joomleague\Administrator\Field;
defined('_JEXEC') or die;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\Database\DatabaseInterface;
use Joomleague\Component\Joomleague\Administrator\Service\EntryMemberPersonOptions;

final class EntrymemberroundField extends ListField
{
    protected $type = 'Entrymemberround';
    protected function getOptions(): array
    {
        $options = parent::getOptions();
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $entry = (new EntryMemberPersonOptions($db))->context((int) $this->form->getValue('entry_id'), (int) $this->form->getValue('id'), Factory::getApplication()->getIdentity());
            $rounds = $db->setQuery('SELECT id,name FROM #__joomleague_project_round WHERE project_id=' . (int) $entry->project_id . ' ORDER BY sequence_number,id')->loadObjectList();
            foreach ($rounds as $round) $options[] = HTMLHelper::_('select.option', (int) $round->id, (string) $round->name);
        } catch (\Throwable) {}
        return $options;
    }
}
