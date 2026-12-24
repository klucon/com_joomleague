<?php

declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Administrator\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Utility\Utility;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Log\Log;
use Joomleague\Component\Joomleague\Administrator\Service\ImportCatalogueConflict;
use Joomleague\Component\Joomleague\Administrator\Service\MigrationPackageImport;

final class DataimportController extends BaseController
{
	public function import(): void
	{
		Session::checkToken() or jexit(Text::_('JINVALID_TOKEN'));
		if (!$this->app->getIdentity()->authorise('joomleague.database.import', 'com_joomleague')) throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		$file = $this->input->files->get('sql_file', null, 'raw');
		$maxUploadSize = (int) Utility::getMaxUploadSize();
		try {
			if (is_array($file) && in_array((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
				throw new \RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_SIZE');
			}
			if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION)) !== 'sql') {
				throw new \RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
			}
			if ((int) ($file['size'] ?? 0) > $maxUploadSize) throw new \RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_SIZE');
			if (!is_uploaded_file((string) $file['tmp_name'])) throw new \RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
			$sql = file_get_contents((string) $file['tmp_name']);
			if ($sql === false) throw new \RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
			$result = $this->getModel('Dataimport')->import($sql, $this->app->getIdentity()->authorise('core.admin', 'com_joomleague'));
			$this->app->enqueueMessage(Text::sprintf('COM_JOOMLEAGUE_DATAIMPORT_SUCCESS', $result['executed'], $result['skipped']));
		} catch (\Throwable $error) {
			if ($error instanceof ImportCatalogueConflict) {
				$this->app->enqueueMessage(Text::sprintf('COM_JOOMLEAGUE_DATAIMPORT_ERROR_CATALOGUE_CONFLICT', htmlspecialchars($error->entity, ENT_QUOTES, 'UTF-8'), htmlspecialchars($error->identity, ENT_QUOTES, 'UTF-8')), 'error');
				$this->setRedirect(Route::_('index.php?option=com_joomleague&view=dataimport', false));
				return;
			}
			$knownErrors = ['COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE', 'COM_JOOMLEAGUE_DATAIMPORT_ERROR_SIZE', 'COM_JOOMLEAGUE_DATAIMPORT_ERROR_STATEMENT', 'COM_JOOMLEAGUE_DATAIMPORT_ERROR_FORMAT', 'COM_JOOMLEAGUE_DATAIMPORT_ERROR_LOCK', 'COM_JOOMLEAGUE_DATAIMPORT_ERROR_RECOVERED', 'COM_JOOMLEAGUE_DATAIMPORT_ERROR_RECOVERY_INCOMPLETE', 'COM_JOOMLEAGUE_DATAIMPORT_ERROR_PROFILE'];
			$knownErrors[] = 'COM_JOOMLEAGUE_DATAIMPORT_PRIVATE_CONTACT_PERMISSION';
			$knownErrors[] = 'COM_JOOMLEAGUE_ERROR_PRIVATE_CONTACT_EMAIL_INVALID';
			if (!in_array($error->getMessage(), $knownErrors, true)) {
				Log::add('SQL import failed (' . get_class($error) . ', code ' . $error->getCode() . ').', Log::ERROR, 'com_joomleague.import');
			}
			$message = $error->getMessage() === 'COM_JOOMLEAGUE_DATAIMPORT_ERROR_SIZE'
				? Text::sprintf('COM_JOOMLEAGUE_DATAIMPORT_ERROR_SIZE', HTMLHelper::_('number.bytes', $maxUploadSize))
				: Text::_(in_array($error->getMessage(), $knownErrors, true) ? $error->getMessage() : 'COM_JOOMLEAGUE_DATAIMPORT_ERROR_FAILED');
			$this->app->enqueueMessage($message, 'error');
		}
		$this->setRedirect(Route::_('index.php?option=com_joomleague&view=dataimport', false));
	}

	/** Migration package import in steps (JSON): start, upload chunks, run steps, cancel. */
	public function packageStart(): void
	{
		$this->packageRequest(fn (MigrationPackageImport $import): array => ['id' => $import->start(
			$this->input->post->getString('name', ''),
			$this->input->post->getInt('size', 0),
			$this->app->getIdentity()->authorise('core.admin', 'com_joomleague')
		)]);
	}

	public function packageChunk(): void
	{
		$this->packageRequest(function (MigrationPackageImport $import): array {
			$file = $this->input->files->get('chunk', null, 'raw');
			if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
				throw new \RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
			}
			return $import->upload($this->input->post->getAlnum('id', ''), $this->input->post->getInt('index', -1), (string) $file['tmp_name']);
		});
	}

	public function packageStep(): void
	{
		$limit = (int) ini_get('max_execution_time');
		$seconds = $limit > 0 ? max(2.0, min(8.0, $limit * 0.3)) : 8.0;
		$this->packageRequest(fn (MigrationPackageImport $import): array => $import->step($this->input->post->getAlnum('id', ''), $seconds));
	}

	public function packageCancel(): void
	{
		$this->packageRequest(fn (MigrationPackageImport $import): array => $import->cancel($this->input->post->getAlnum('id', '')));
	}

	/** Row counts of the main records shown after a finished import. */
	private function packageSummary(): array
	{
		$database = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
		$summary = [];
		foreach (['PROJECTS' => 'project', 'CLUBS' => 'club', 'TEAMS' => 'team', 'PERSONS' => 'person', 'MATCHES' => 'project_match', 'VENUES' => 'venue'] as $label => $table) {
			$count = (int) $database->setQuery($database->getQuery(true)->select('COUNT(*)')->from($database->quoteName('#__joomleague_' . $table)))->loadResult();
			$summary[] = ['label' => Text::_('COM_JOOMLEAGUE_DATAIMPORT_SUMMARY_' . $label), 'count' => $count];
		}
		return $summary;
	}

	private function packageRequest(callable $work): void
	{
		$status = 200;
		try {
			if (!Session::checkToken()) throw new \RuntimeException('JINVALID_TOKEN', 403);
			if (!$this->app->getIdentity()->authorise('joomleague.database.import', 'com_joomleague')) throw new \RuntimeException('JERROR_ALERTNOAUTHOR', 403);
			$root = rtrim((string) $this->app->get('tmp_path'), '/\\') . '/joomleague-package-import';
			if (!is_dir($root) && !mkdir($root, 0700, true) && !is_dir($root)) throw new \RuntimeException('COM_JOOMLEAGUE_DATAIMPORT_ERROR_FILE');
			$import = new MigrationPackageImport(\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class), JPATH_ADMINISTRATOR . '/components/com_joomleague', $root);
			$result = $work($import);
			if (($result['phase'] ?? null) === 'done') {
				$result['message'] = Text::sprintf('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_DONE', $result['executed'], $result['skipped']);
				$result['summary'] = $this->packageSummary();
			} elseif (($result['phase'] ?? null) === 'failed') {
				$reason = Text::_((string) $result['error']);
				$result['message'] = match ($result['reset']) {
					true => Text::sprintf('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_FAILED_RESET', $reason),
					false => Text::sprintf('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_FAILED_RESET_INCOMPLETE', $reason),
					default => Text::sprintf('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_FAILED', $reason),
				};
			}
		} catch (\Throwable $error) {
			$code = $error->getMessage();
			$status = in_array($error->getCode(), [403], true) ? 403 : 400;
			$result = ['phase' => 'failed', 'message' => Text::_(str_starts_with($code, 'COM_JOOMLEAGUE_') || in_array($code, ['JINVALID_TOKEN', 'JERROR_ALERTNOAUTHOR'], true) ? $code : 'COM_JOOMLEAGUE_DATAIMPORT_ERROR_FAILED')];
			if (!str_starts_with($code, 'COM_JOOMLEAGUE_') && !in_array($code, ['JINVALID_TOKEN', 'JERROR_ALERTNOAUTHOR'], true)) {
				Log::add('Migration package request failed (' . get_class($error) . ', code ' . $error->getCode() . ').', Log::ERROR, 'com_joomleague.import');
			}
		}
		$this->app->setHeader('status', (string) $status, true);
		$this->app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
		$this->app->sendHeaders();
		echo json_encode($result, JSON_UNESCAPED_UNICODE);
		$this->app->close();
	}
}
