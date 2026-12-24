<?php
declare(strict_types=1);
defined('_JEXEC') or die;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Version;
use Joomla\Database\DatabaseInterface;

final class mod_joomleague_formInstallerScript
{
    public function preflight(string $type, mixed $parent): bool
    {
        if ($type === 'uninstall') return true;
        if (version_compare(PHP_VERSION, '8.3.0', '<') || version_compare((new Version())->getShortVersion(), '6.1.0', '<')) {
            Factory::getApplication()->enqueueMessage(Text::_('MOD_JOOMLEAGUE_FORM_REQUIREMENTS'), 'error');
            return false;
        }
        try {
            // ComponentHelper can retain its pre-install component list during a suite install.
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->getQuery(true)->select($db->quoteName('enabled'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('com_joomleague'))
                ->where($db->quoteName('state') . ' = 0');
            if ((int) $db->setQuery($query)->loadResult() !== 1) {
                Factory::getApplication()->enqueueMessage(Text::_('MOD_JOOMLEAGUE_FORM_DEPENDENCY'), 'error');
                return false;
            }
            // The component was just installed earlier in this request; load Joomla's updated map.
            Factory::getApplication()->createExtensionNamespaceMap();
            Factory::getApplication()->bootComponent('com_joomleague');
        } catch (\Throwable) {
            Factory::getApplication()->enqueueMessage(Text::_('MOD_JOOMLEAGUE_FORM_DEPENDENCY'), 'error');
            return false;
        }
        foreach ([\Joomleague\Component\Joomleague\Domain\Service\ProgrammeReader::class,
            \Joomleague\Component\Joomleague\Domain\Service\StandingsReader::class,
            \Joomleague\Component\Joomleague\Domain\Service\StandingsCalculator::class,
            \Joomleague\Component\Joomleague\Administrator\Service\MatchResultRepository::class,
            \Joomleague\Component\Joomleague\Site\Service\PublicAccess::class] as $service) {
            if (!class_exists($service)) {
                Factory::getApplication()->enqueueMessage(Text::_('MOD_JOOMLEAGUE_FORM_DEPENDENCY'), 'error');
                return false;
            }
        }
        return true;
    }
}
