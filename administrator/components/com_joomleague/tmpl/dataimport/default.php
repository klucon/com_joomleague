<?php
defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

foreach (['UPLOAD', 'EXTRACT', 'SCAN', 'ORDER', 'INSERT', 'FINISH', 'ERROR_CONNECTION', 'RESUME', 'LEAVE', 'ERROR_NOT_EMPTY', 'ROWS'] as $key) Text::script('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_' . $key);
foreach (['TYPE_PACKAGE', 'TYPE_SQL', 'TYPE_UNKNOWN', 'NOTE_PACKAGE', 'NOTE_SQL', 'ERROR_TYPE', 'ERROR_SIZE'] as $key) Text::script('COM_JOOMLEAGUE_DATAIMPORT_' . $key);
$steps = ['upload' => 'UPLOAD', 'check' => 'CHECK', 'order' => 'ORDER', 'insert' => 'INSERT', 'finish' => 'FINISH'];
?>
<form action="<?php echo Route::_('index.php?option=com_joomleague'); ?>" method="post" enctype="multipart/form-data" name="adminForm" id="adminForm"
	data-max-upload="<?php echo $this->maxUploadBytes; ?>" data-max-upload-text="<?php echo $this->escape($this->maxUploadSize); ?>"
	data-empty="<?php echo $this->empty ? '1' : '0'; ?>" data-token="<?php echo Session::getFormToken(); ?>">
	<div class="container-fluid">
		<div class="card mb-3" id="jl-import-card" style="max-width: 60rem">
			<div class="card-body">
				<h2 class="card-title h4"><?php echo Text::_('COM_JOOMLEAGUE_DATAIMPORT_CARD_TITLE'); ?></h2>
				<p class="text-muted"><?php echo Text::_('COM_JOOMLEAGUE_DATAIMPORT_CARD_DESC'); ?></p>
				<label class="visually-hidden" for="sql_file"><?php echo Text::_('COM_JOOMLEAGUE_DATAIMPORT_FILE_LABEL'); ?></label>
				<input class="form-control" type="file" id="sql_file" name="sql_file" accept=".sql,.zip,application/sql,application/zip,text/plain" required aria-describedby="jl-import-detect">
				<div id="jl-import-detect" class="mt-2" aria-live="polite" hidden>
					<span class="badge bg-secondary me-2" data-jl-type></span><span data-jl-note></span>
				</div>
				<details class="mt-3 small text-muted">
					<summary><?php echo Text::_('COM_JOOMLEAGUE_DATAIMPORT_HELP_TITLE'); ?></summary>
					<ul class="mt-2 mb-0">
						<li><?php echo Text::_('COM_JOOMLEAGUE_DATAIMPORT_HELP_PACKAGE'); ?></li>
						<li><?php echo Text::sprintf('COM_JOOMLEAGUE_DATAIMPORT_HELP_SQL', $this->maxUploadSize); ?></li>
					</ul>
				</details>
				<button type="button" class="btn btn-primary mt-3" data-jl-import disabled><span class="icon-upload" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_DATAIMPORT_ACTION'); ?></button>
			</div>
		</div>
		<div class="card mb-3" id="jl-package-import" style="max-width: 60rem" hidden>
			<div class="card-body">
				<h2 class="card-title h4" data-jl-package-title></h2>
				<ol class="list-inline mb-2">
					<?php foreach ($steps as $step => $label) : ?>
						<li class="list-inline-item badge bg-secondary" data-step="<?php echo $step; ?>"><?php echo Text::_('COM_JOOMLEAGUE_DATAIMPORT_STEP_' . $label); ?></li>
					<?php endforeach; ?>
				</ol>
				<p class="mb-2" data-jl-package-status aria-live="polite"></p>
				<div class="progress mb-2" role="progressbar" aria-label="<?php echo Text::_('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_PROGRESS'); ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
					<div class="progress-bar" style="width: 0%">0 %</div>
				</div>
				<p class="form-text"><?php echo Text::_('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_LEAVE'); ?></p>
				<button type="button" class="btn btn-secondary" data-jl-package-cancel><?php echo Text::_('COM_JOOMLEAGUE_DATAIMPORT_PACKAGE_CANCEL'); ?></button>
			</div>
		</div>
		<div id="jl-package-result" class="mb-3" style="max-width: 60rem" role="status" hidden></div>
		<div id="jl-package-summary" class="card border-success mb-3" style="max-width: 60rem" tabindex="-1" hidden>
			<div class="card-body">
				<h2 class="card-title h4 text-success"><span class="icon-check" aria-hidden="true"></span> <?php echo Text::_('COM_JOOMLEAGUE_DATAIMPORT_SUMMARY_TITLE'); ?></h2>
				<p class="text-muted" data-jl-summary-message></p>
				<dl class="row g-2 mb-3" data-jl-summary-counts></dl>
				<a class="btn btn-primary" href="<?php echo Route::_('index.php?option=com_joomleague&view=projects'); ?>"><?php echo Text::_('COM_JOOMLEAGUE_DATAIMPORT_SUMMARY_PROJECTS_LINK'); ?></a>
				<a class="btn btn-secondary" href="<?php echo Route::_('index.php?option=com_joomleague&view=diagnostics'); ?>"><?php echo Text::_('COM_JOOMLEAGUE_DATAIMPORT_SUMMARY_DIAGNOSTICS_LINK'); ?></a>
			</div>
		</div>
	</div>
	<input type="hidden" name="task" value="">
	<?php echo HTMLHelper::_('form.token'); ?>
</form>
<script>
(() => {
	const form = document.getElementById('adminForm');
	const card = document.getElementById('jl-import-card');
	const input = document.getElementById('sql_file');
	const detect = document.getElementById('jl-import-detect');
	const importButton = card.querySelector('[data-jl-import]');
	const box = document.getElementById('jl-package-import');
	const result = document.getElementById('jl-package-result');
	const summary = document.getElementById('jl-package-summary');
	const title = box.querySelector('[data-jl-package-title]');
	const status = box.querySelector('[data-jl-package-status]');
	const progress = box.querySelector('.progress');
	const bar = box.querySelector('.progress-bar');
	const cancelButton = box.querySelector('[data-jl-package-cancel]');
	const maxUpload = parseInt(form.dataset.maxUpload, 10) || 2097152;
	const empty = form.dataset.empty === '1';
	const key = 'jlPackageImport';
	const header = /^\uFEFF?\s*-- Canonical JoomLeague 6\.2 migration package(?:\r?\n|$)/;
	const label = (name) => Joomla.Text._('COM_JOOMLEAGUE_DATAIMPORT_' + name);
	const text = (name) => label('PACKAGE_' + name);
	const phases = { upload: 'UPLOAD', extract: 'EXTRACT', scan: 'SCAN', order: 'ORDER', insert: 'INSERT', finish: 'FINISH' };
	const stepOf = { upload: 'upload', extract: 'check', scan: 'check', order: 'order', insert: 'insert', finish: 'finish', done: 'done' };
	const order = ['upload', 'check', 'order', 'insert', 'finish', 'done'];
	const number = new Intl.NumberFormat(document.documentElement.lang || undefined);
	let mode = null;
	let running = false;
	let cancelled = false;

	// The file itself decides whether it is imported in steps (migration package) or at once (SQL file).
	// A migration.sql within the upload limit can still be added at once to an installation with data.
	const classify = async (file) => {
		if (/\.zip$/i.test(file.name)) return 'package';
		if (!/\.sql$/i.test(file.name)) return null;
		const fits = file.size <= maxUpload;
		if (header.test(await file.slice(0, 512).text()) && (empty || !fits)) return 'package';
		return fits ? 'sql' : 'too-large';
	};
	const describe = (type, note, ok) => {
		detect.hidden = false;
		detect.querySelector('[data-jl-type]').textContent = type;
		const element = detect.querySelector('[data-jl-note]');
		element.textContent = note;
		element.className = ok ? 'text-muted' : 'text-danger';
		importButton.disabled = !ok;
	};
	input.addEventListener('change', async () => {
		mode = null;
		importButton.disabled = true;
		detect.hidden = true;
		result.hidden = true;
		const file = input.files && input.files[0];
		if (!file) return;
		const type = await classify(file);
		if (type === 'package') {
			if (empty) { mode = 'package'; describe(label('TYPE_PACKAGE'), label('NOTE_PACKAGE'), true); }
			else describe(label('TYPE_PACKAGE'), text('ERROR_NOT_EMPTY'), false);
		} else if (type === 'sql') {
			mode = 'sql';
			describe(label('TYPE_SQL'), label('NOTE_SQL'), true);
		} else if (type === 'too-large') {
			describe(label('TYPE_SQL'), label('ERROR_SIZE').replace('%s', form.dataset.maxUploadText), false);
		} else {
			describe(label('TYPE_UNKNOWN'), label('ERROR_TYPE'), false);
		}
	});

	const post = async (task, data) => {
		data.append(form.dataset.token, '1');
		try {
			const response = await fetch('index.php?option=com_joomleague&task=dataimport.' + task, { method: 'POST', body: data, credentials: 'same-origin' });
			return await response.json();
		} catch (error) {
			throw new Error(text('ERROR_CONNECTION'));
		}
	};
	const show = (state) => {
		const percent = Math.max(0, Math.min(100, state.percent || 0));
		bar.style.width = percent + '%';
		bar.textContent = percent + ' %';
		progress.setAttribute('aria-valuenow', String(percent));
		let message = phases[state.phase] ? text(phases[state.phase]) : '';
		if (state.phase === 'insert' && state.rows > 0) {
			message += ' ' + text('ROWS').replace('%1$s', number.format(state.written || 0)).replace('%2$s', number.format(state.rows));
		}
		if (message) status.textContent = message;
		const current = order.indexOf(stepOf[state.phase] || '');
		box.querySelectorAll('[data-step]').forEach((element) => {
			const index = order.indexOf(element.dataset.step);
			element.className = 'list-inline-item badge ' + (index < current ? 'bg-success' : index === current ? 'bg-primary' : 'bg-secondary');
		});
	};
	const leaveWarning = (event) => { event.preventDefault(); event.returnValue = ''; };
	const begin = (name) => {
		running = true;
		window.addEventListener('beforeunload', leaveWarning);
		card.hidden = true;
		result.hidden = true;
		box.hidden = false;
		title.textContent = name;
	};
	const finish = (state) => {
		running = false;
		window.removeEventListener('beforeunload', leaveWarning);
		sessionStorage.removeItem(key);
		sessionStorage.removeItem(key + 'Name');
		box.hidden = true;
		if (state.phase === 'done') {
			summary.querySelector('[data-jl-summary-message]').textContent = state.message || '';
			const list = summary.querySelector('[data-jl-summary-counts]');
			list.replaceChildren();
			(state.summary || []).forEach((item) => {
				const cell = document.createElement('div');
				cell.className = 'col-6 col-md-4 col-xl-2';
				const name = document.createElement('dt');
				name.className = 'fw-normal text-muted small';
				name.textContent = item.label;
				const value = document.createElement('dd');
				value.className = 'h3 mb-0';
				value.textContent = number.format(item.count);
				cell.append(name, value);
				cell.classList.add('d-flex', 'flex-column-reverse');
				list.append(cell);
			});
			summary.hidden = false;
			summary.focus();
			return;
		}
		card.hidden = false;
		result.hidden = false;
		result.className = 'mb-3 alert alert-danger';
		result.textContent = state.message || text('ERROR_CONNECTION');
	};
	const steps = async (id) => {
		let state;
		do {
			const data = new FormData();
			data.append('id', id);
			state = await post(cancelled ? 'packageCancel' : 'packageStep', data);
			show(state);
		} while (state.phase !== 'done' && state.phase !== 'failed');
		return state;
	};
	const start = async (file) => {
		cancelled = false;
		begin(file.name);
		show({ phase: 'upload', percent: 0 });
		try {
			let data = new FormData();
			data.append('name', file.name);
			data.append('size', String(file.size));
			const started = await post('packageStart', data);
			if (!started.id) { finish(started); return; }
			sessionStorage.setItem(key, started.id);
			sessionStorage.setItem(key + 'Name', file.name);
			const chunk = Math.max(262144, Math.min(8388608, Math.floor(maxUpload * 0.8)));
			for (let index = 0, offset = 0; offset < file.size; index++, offset += chunk) {
				if (cancelled) break;
				data = new FormData();
				data.append('id', started.id);
				data.append('index', String(index));
				data.append('chunk', file.slice(offset, offset + chunk), 'chunk.bin');
				const state = await post('packageChunk', data);
				if (state.phase === 'failed') { finish(state); return; }
				show(state);
			}
			finish(await steps(started.id));
		} catch (error) {
			finish({ phase: 'failed', message: error.message });
		}
	};

	cancelButton.addEventListener('click', () => { cancelled = true; cancelButton.disabled = true; });
	importButton.addEventListener('click', () => {
		const file = input.files && input.files[0];
		if (running || !file || !mode) return;
		if (mode === 'package') { start(file); return; }
		importButton.disabled = true;
		Joomla.submitform('dataimport.import', form);
	});

	// An import interrupted by a reload continues where it stopped.
	const pending = sessionStorage.getItem(key);
	if (pending && /^[a-f0-9]{32}$/.test(pending)) {
		begin(sessionStorage.getItem(key + 'Name') || '');
		status.textContent = text('RESUME');
		steps(pending).then(finish).catch((error) => finish({ phase: 'failed', message: error.message }));
	}
})();
</script>
