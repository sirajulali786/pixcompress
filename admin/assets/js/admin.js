(function () {
	'use strict';

	if (typeof PixCompressAdmin === 'undefined') {
		return;
	}

	var DONUT = 2 * Math.PI * 54;

	var state = {
		paused: false,
		running: false,
		userStopped: false,
		libraryPage: 1,
		libraryStatus: 'all',
		libraryBound: false,
		settingsBound: false,
		searchTimer: null,
		batchMode: 'optimize',
		sessionDone: 0,
		sessionTotal: 0,
		creditLimit: false
	};

	function $(id) {
		return document.getElementById(id);
	}

	function post(action, data) {
		var body = new FormData();
		body.append('action', action);
		body.append('nonce', PixCompressAdmin.nonce);
		if (data) {
			Object.keys(data).forEach(function (key) {
				body.append(key, data[key]);
			});
		}
		return fetch(PixCompressAdmin.ajax, {
			method: 'POST',
			credentials: 'same-origin',
			body: body
		}).then(function (res) {
			return res.text().then(function (text) {
				try {
					return JSON.parse(text);
				} catch (err) {
					return { success: false, data: { message: PixCompressAdmin.i18n.error } };
				}
			});
		});
	}

	function formatBytes(bytes) {
		bytes = Number(bytes) || 0;
		if (bytes < 1024) {
			return bytes + ' B';
		}
		var units = ['KB', 'MB', 'GB'];
		var i = -1;
		do {
			bytes = bytes / 1024;
			i++;
		} while (bytes >= 1024 && i < units.length - 1);
		return bytes.toFixed(bytes >= 10 ? 1 : 2) + ' ' + units[i];
	}

	function toast(message, isError) {
		var el = $('pixcompress-toast');
		if (!el) {
			return;
		}
		el.hidden = false;
		el.textContent = message;
		el.classList.toggle('is-error', !!isError);
		window.setTimeout(function () {
			el.hidden = true;
		}, 3200);
	}

	function setArc(id, offsetPct, sizePct) {
		var el = $(id);
		if (!el) {
			return;
		}
		var len = DONUT * (Math.max(0, sizePct) / 100);
		el.style.strokeDasharray = len + ' ' + DONUT;
		el.style.strokeDashoffset = String(-(DONUT * (offsetPct / 100)));
	}

	function renderStats(stats) {
		if (!stats) {
			return;
		}
		PixCompressAdmin.stats = stats;
		var total = Number(stats.total) || 0;
		var optimized = Number(stats.optimized) || 0;
		var errors = Number(stats.errors) || 0;
		var pending = Math.max(0, total - optimized - errors);
		var before = Number(stats.before) || 0;
		var after = Number(stats.after) || 0;
		var savedPct = before > 0 ? Math.round(((before - after) / before) * 100) : (Number(stats.percent_saved) || 0);
		var coverage = total ? Math.round((optimized / total) * 100) : (Number(stats.coverage) || 0);

		function setText(id, value) {
			if ($(id)) {
				$(id).textContent = value;
			}
		}

		setText('stat-optimized-count', optimized);
		setText('stat-before-bytes', formatBytes(before));
		setText('stat-after-bytes', formatBytes(after));
		setText('stat-percent-saved', savedPct + '%');
		setText('stat-coverage', coverage + '%');
		setText('stat-coverage-copy', coverage + '%');
		setText('stat-media-total', total);
		setText('stat-media-optimized', optimized);
		setText('stat-media-errors', errors);
		setText('stat-media-percent-label', coverage + '%');
		setText('stat-media-after', formatBytes(after));
		setText('stat-media-before', formatBytes(before));
		setText('stat-total', total);
		setText('stat-optimized', optimized);
		setText('stat-pending', pending);
		setText('stat-saved', formatBytes(stats.saved || Math.max(0, before - after)));
		setText('stat-errors', errors);

		if ($('bar-original')) {
			$('bar-original').style.width = before ? '100%' : '0%';
		}
		if ($('bar-optimized')) {
			$('bar-optimized').style.width = before ? Math.max(4, Math.round((after / before) * 100)) + '%' : '0%';
		}
		if ($('bar-coverage')) {
			$('bar-coverage').style.width = coverage + '%';
		}

		var sum = pending + optimized + errors;
		if (!sum) {
			setArc('donut-unoptimized', 0, 100);
			setArc('donut-optimized', 0, 0);
			setArc('donut-error', 0, 0);
		} else {
			var p1 = pending / sum * 100;
			var p2 = optimized / sum * 100;
			var p3 = errors / sum * 100;
			setArc('donut-unoptimized', 0, p1);
			setArc('donut-optimized', p1, p2);
			setArc('donut-error', p1 + p2, p3);
		}
	}

	function bumpStats(data) {
		var s = PixCompressAdmin.stats || {};
		s.optimized = (Number(s.optimized) || 0) + 1;
		s.pending = Math.max(0, (Number(s.pending) || 0) - 1);
		s.saved = (Number(s.saved) || 0) + (Number(data.saved) || 0);
		s.before = (Number(s.before) || 0) + (Number(data.before) || 0);
		s.after = (Number(s.after) || 0) + (Number(data.after) || 0);
		s.total = Number(s.total) || 0;
		renderStats(s);
	}

	function setHealth(id, ok, text, warn) {
		var el = $(id);
		if (!el) {
			return;
		}
		el.textContent = text;
		el.className = ok ? 'is-ok' : (warn ? 'is-warn' : 'is-err');
	}

	function renderHealth(health) {
		if (!health) {
			return;
		}
		setHealth(
			'health-engine',
			!!health.engine_ok,
			health.engine_ok
				? 'Image engine ready (' + health.engine + ')'
				: 'No image engine. Enable GD or Imagick in PHP.',
			false
		);
		setHealth(
			'health-webp',
			!!health.webp,
			health.webp ? 'WebP encoding is available' : 'WebP encoding is not available on this server',
			!health.webp
		);
		setHealth(
			'health-uploads',
			health.uploads_writable !== false,
			health.uploads_writable !== false ? 'Uploads folder is writable' : 'Uploads folder is not writable',
			false
		);
		setHealth(
			'health-backup',
			!!health.backup_ok,
			health.backup_ok ? 'Private originals are being backed up' : 'Backups are turned off — restore will not be available',
			!health.backup_ok
		);
		setHealth(
			'health-auto',
			!!health.auto_optimize,
			health.auto_optimize ? 'New uploads are optimized automatically' : 'Auto-optimize is off — new uploads stay original',
			!health.auto_optimize
		);
	}

	function logLine(text, cls) {
		var log = $('pixcompress-log');
		if (!log) {
			return;
		}
		var empty = $('pixcompress-activity-empty');
		if (empty) {
			empty.hidden = true;
		}
		log.hidden = false;
		if (log.querySelector('.is-muted')) {
			log.innerHTML = '';
		}
		var li = document.createElement('li');
		if (cls) {
			li.className = cls;
		}
		li.textContent = text;
		log.insertBefore(li, log.firstChild);
	}

	function pageToView(page) {
		var slugs = PixCompressAdmin.slugs || {};
		var groups = {
			library: [slugs.library, 'pixcompress-library'],
			settings: [slugs.settings, 'pixcompress-settings'],
			license: [slugs.license, 'pixcompress-license'],
			dashboard: [slugs.dashboard, slugs.bulk, 'pixcompress', 'pixcompress-bulk']
		};
		var view;
		for (view in groups) {
			if (groups.hasOwnProperty(view) && groups[view].indexOf(page) !== -1) {
				return view;
			}
		}
		return '';
	}

	function markMenu(view) {
		var slugs = PixCompressAdmin.slugs || {};
		var want = {
			dashboard: [slugs.dashboard, slugs.bulk, 'pixcompress', 'pixcompress-bulk'],
			library: [slugs.library, 'pixcompress-library'],
			settings: [slugs.settings, 'pixcompress-settings'],
			license: [slugs.license, 'pixcompress-license']
		}[view] || [];
		[].forEach.call(document.querySelectorAll('#adminmenu a'), function (a) {
			var page = '';
			try {
				page = new URL(a.href, window.location.href).searchParams.get('page') || '';
			} catch (err) {
				return;
			}
			if (!page || (page.indexOf('pixcompress') !== 0 && page.indexOf('pixcompress') !== 0)) {
				return;
			}
			var li = a.closest('li');
			if (!li) {
				return;
			}
			if (want.indexOf(page) !== -1) {
				li.classList.add('current');
			} else {
				li.classList.remove('current');
			}
		});
	}

	function switchView(view, push) {
		if (!view) {
			return;
		}
		PixCompressAdmin.view = view;
		var wrap = document.querySelector('.pixcompress-wrap');
		if (wrap) {
			wrap.setAttribute('data-view', view);
		}
		var map = {
			dashboard: 'pixcompress-dashboard',
			library: 'pixcompress-library',
			settings: 'pixcompress-settings',
			license: 'pixcompress-license'
		};
		Object.keys(map).forEach(function (key) {
			var el = $(map[key]);
			if (el) {
				el.hidden = key !== view;
			}
		});
		markMenu(view);
		markTopnav(view);
		if (view === 'library') {
			bindLibrary();
		}
		if (view === 'settings') {
			bindSettings();
		}
		if (push) {
			var slugs = PixCompressAdmin.slugs || {};
			var page = slugs[view] || slugs.dashboard;
			var next = new URL(window.location.href);
			if (next.pathname.indexOf('upload.php') !== -1) {
				next.pathname = next.pathname.replace(/upload\.php$/, 'admin.php');
			}
			next.searchParams.set('page', page);
			history.pushState({ pixcompressView: view }, '', next.pathname + next.search);
		}
	}

	function markTopnav(view) {
		[].forEach.call(document.querySelectorAll('.ifx-topnav a[data-ifx-view]'), function (a) {
			a.classList.toggle('is-active', a.getAttribute('data-ifx-view') === view);
		});
		[].forEach.call(document.querySelectorAll('.ifx-topnav a[data-ifx-scroll]'), function (a) {
			a.classList.remove('is-active');
		});
	}

	function interceptPluginNav() {
		document.addEventListener('click', function (event) {
			var a = event.target.closest('a');
			if (!a || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
				return;
			}
			var scrollId = a.getAttribute('data-ifx-scroll');
			if (scrollId) {
				event.preventDefault();
				switchView('dashboard', true);
				window.setTimeout(function () {
					var target = $(scrollId);
					if (target && target.scrollIntoView) {
						target.scrollIntoView({ behavior: 'smooth', block: 'start' });
					}
					a.classList.add('is-active');
					[].forEach.call(document.querySelectorAll('.ifx-topnav a[data-ifx-view]'), function (link) {
						link.classList.remove('is-active');
					});
				}, 30);
				return;
			}
			var href = a.getAttribute('href');
			if (!href || href.charAt(0) === '#') {
				return;
			}
			var url;
			try {
				url = new URL(a.href, window.location.href);
			} catch (err) {
				return;
			}
			if (url.origin !== window.location.origin) {
				return;
			}
			if (url.pathname.indexOf('admin.php') === -1 && url.pathname.indexOf('upload.php') === -1) {
				return;
			}
			var view = pageToView(url.searchParams.get('page') || '');
			if (!view) {
				return;
			}
			event.preventDefault();
			switchView(view, true);
		});
		window.addEventListener('popstate', function (event) {
			var page = '';
			try {
				page = new URL(window.location.href).searchParams.get('page') || '';
			} catch (err) {
				page = '';
			}
			switchView((event.state && event.state.pixcompressView) || pageToView(page) || 'dashboard', false);
		});
	}

	function setProgress(done, total, label) {
		var wrap = $('pixcompress-progress');
		var pct = total ? Math.round((done / total) * 100) : 0;
		if (wrap) {
			wrap.hidden = false;
		}
		if ($('pixcompress-progress-fill')) {
			$('pixcompress-progress-fill').style.width = pct + '%';
		}
		if ($('pixcompress-progress-label')) {
			$('pixcompress-progress-label').textContent = label || '';
		}
		if ($('pixcompress-progress-count')) {
			$('pixcompress-progress-count').textContent = done + ' / ' + total;
		}
		if ($('pixcompress-runbar-fill')) {
			$('pixcompress-runbar-fill').style.width = pct + '%';
		}
		if ($('pixcompress-runbar-label')) {
			$('pixcompress-runbar-label').textContent = label || PixCompressAdmin.i18n.stillRunning;
		}
		if ($('pixcompress-runbar-count')) {
			$('pixcompress-runbar-count').textContent = done + ' / ' + total;
		}
	}

	function setRunning(on) {
		state.running = on;
		var opt = $('pixcompress-optimize-all');
		var stop = $('pixcompress-pause');
		var barStop = $('pixcompress-runbar-stop');
		var bar = $('pixcompress-runbar');
		if (opt) {
			if (!on && PixCompressAdmin.license && PixCompressAdmin.license.limit_reached) {
				opt.disabled = false;
				opt.classList.add('is-limit-cta');
			} else {
				opt.disabled = !!on;
			}
		}
		if (stop) {
			stop.disabled = !on;
		}
		if (barStop) {
			barStop.disabled = !on;
		}
		if (bar) {
			bar.hidden = !on;
		}
	}

	function showUpgrade(message, extra) {
		var el = $('pixcompress-upgrade');
		if (!el) {
			return;
		}
		el.hidden = false;
		el.classList.add('is-limit');
		var title = el.querySelector('.pixcompress-upgrade-title');
		if (title) {
			title.textContent = PixCompressAdmin.i18n.creditLimit;
		}
		var copy = el.querySelector('.pixcompress-upgrade-copy');
		if (copy && message) {
			copy.textContent = message;
		}
		var fill = $('pixcompress-quota-fill');
		if (fill) {
			fill.style.width = '100%';
		}
		var buy = $('pixcompress-upgrade-buy');
		if (buy) {
			var buyLabel = buy.querySelector('.ifx-btn-label');
			if (buyLabel) {
				buyLabel.textContent = PixCompressAdmin.i18n.getPremium || 'Get Premium';
			}
			if (extra && extra.buy_url) {
				buy.href = extra.buy_url;
			}
		}
		var opt = $('pixcompress-optimize-all');
		if (opt) {
			opt.disabled = false;
			opt.classList.add('is-limit-cta');
			var label = opt.querySelector('.ifx-btn-label');
			if (label) {
				label.textContent = PixCompressAdmin.i18n.limitButton || 'Limit used up — Get Premium';
			}
		}
		if (PixCompressAdmin.license) {
			PixCompressAdmin.license.limit_reached = true;
		}
	}

	function finishQueue(message) {
		setRunning(false);
		state.paused = false;
		if (!state.userStopped) {
			post('pixcompress_bulk_done');
		}
		state.userStopped = false;
		if (state.creditLimit) {
			message = message || PixCompressAdmin.i18n.creditLimit;
			showUpgrade(message);
			setProgress(state.sessionDone, state.sessionTotal || state.sessionDone, message);
			toast(message, true);
		} else {
			setProgress(state.sessionDone, state.sessionTotal || state.sessionDone, message || PixCompressAdmin.i18n.done);
			toast(message || PixCompressAdmin.i18n.done);
		}
		state.creditLimit = false;
		post('pixcompress_stats').then(function (json) {
			if (json.success) {
				renderStats(json.data);
			}
		});
		if (PixCompressAdmin.view === 'library') {
			loadLibrary();
		}
	}

	function runQueue(items, mode) {
		var total = items.length;
		var done = 0;
		var isFolder = mode === 'folders';
		var action = mode === 'restore' ? 'pixcompress_restore_one' : (isFolder ? 'pixcompress_optimize_file' : 'pixcompress_optimize_one');
		var label = mode === 'restore' ? PixCompressAdmin.i18n.restoring : PixCompressAdmin.i18n.optimizing;

		function next() {
			if (!state.running || state.paused) {
				finishQueue(PixCompressAdmin.i18n.stopped || 'Optimization stopped.');
				return;
			}
			if (done >= total) {
				var starter = mode === 'restore' ? 'pixcompress_start_restore' : (isFolder ? 'pixcompress_start_folders' : 'pixcompress_start_bulk');
				post(starter, { resume: '1' }).then(function (json) {
					if (!json.success && json.data && json.data.upgrade) {
						state.creditLimit = true;
						finishQueue(json.data.message || PixCompressAdmin.i18n.creditLimit);
						return;
					}
					var more = [];
					if (json.success) {
						more = isFolder ? (json.data.paths || []) : (json.data.ids || []);
						if (json.data && json.data.credit_limit) {
							state.creditLimit = true;
						}
					}
					if (more.length && state.running) {
						state.sessionTotal += more.length;
						runQueue(more, mode);
						return;
					}
					finishQueue();
				}).catch(function () {
					finishQueue();
				});
				return;
			}

			var payload = isFolder ? { path: items[done] } : { id: items[done] };
			post(action, payload).then(function (json) {
				done++;
				state.sessionDone++;
				if (json.data && json.data.stopped) {
					state.paused = true;
					finishQueue(PixCompressAdmin.i18n.stopped || 'Optimization stopped.');
					return;
				}
				if (!json.success && json.data && (json.data.upgrade || json.data.code === 'pixcompress_free_limit')) {
					state.creditLimit = true;
					finishQueue(json.data.message || PixCompressAdmin.i18n.creditLimit);
					return;
				}
				if (json.success) {
					var title = json.data.title || json.data.file || ('#' + (payload.id || done));
					if (mode === 'restore') {
						logLine('Restored ' + title, 'is-ok');
					} else {
						logLine(title + ' · saved ' + formatBytes(json.data.saved || 0) + ' (' + (json.data.percent || 0) + '%)', 'is-ok');
						if (mode !== 'restore') {
							bumpStats(json.data);
						}
					}
				} else {
					var msg = json.data && json.data.message ? json.data.message : PixCompressAdmin.i18n.error;
					logLine(msg, 'is-skip');
				}
				setProgress(state.sessionDone, state.sessionTotal, label);
				next();
			}).catch(function () {
				done++;
				state.sessionDone++;
				logLine(PixCompressAdmin.i18n.error, 'is-err');
				setProgress(state.sessionDone, state.sessionTotal, label);
				next();
			});
		}

		next();
	}

	function startQueue(mode) {
		if (state.running) {
			return;
		}
		if (mode !== 'restore' && PixCompressAdmin.license && PixCompressAdmin.license.limit_reached) {
			var quota = PixCompressAdmin.license.quota || {};
			showUpgrade(quota.message || PixCompressAdmin.i18n.creditLimit, quota);
			toast(PixCompressAdmin.i18n.creditLimit, true);
			if (PixCompressAdmin.license.buy_url) {
				window.open(PixCompressAdmin.license.buy_url, '_blank', 'noopener');
			}
			return;
		}
		state.userStopped = false;
		var confirmMsg = mode === 'restore' ? PixCompressAdmin.i18n.confirmRestoreAll : PixCompressAdmin.i18n.confirmAll;
		if (mode !== 'folders' && !window.confirm(confirmMsg)) {
			return;
		}
		var starter = mode === 'restore' ? 'pixcompress_start_restore' : (mode === 'folders' ? 'pixcompress_start_folders' : 'pixcompress_start_bulk');
		post(starter).then(function (json) {
			if (!json.success) {
				if (json.data && json.data.upgrade) {
					showUpgrade(json.data.message || PixCompressAdmin.i18n.creditLimit, json.data);
				}
				toast((json.data && json.data.message) || PixCompressAdmin.i18n.error, true);
				return;
			}
			var items = mode === 'folders' ? (json.data.paths || []) : (json.data.ids || []);
			if (!items.length) {
				toast(mode === 'folders' ? (PixCompressAdmin.i18n.noFolders || 'No folder images left to optimize.') : PixCompressAdmin.i18n.noPending);
				return;
			}
			state.paused = false;
			state.batchMode = mode;
			state.sessionDone = 0;
			state.sessionTotal = items.length;
			state.creditLimit = !!(json.data && json.data.credit_limit);
			setRunning(true);
			setProgress(0, state.sessionTotal, mode === 'restore' ? PixCompressAdmin.i18n.restoring : PixCompressAdmin.i18n.optimizing);
			runQueue(items, mode);
		});
	}

	function stopQueue() {
		if (!state.running) {
			return;
		}
		state.userStopped = true;
		state.paused = true;
		state.running = false;
		post('pixcompress_stop_bulk');
		logLine(PixCompressAdmin.i18n.stopped || 'Optimization stopped.', 'is-muted');
	}

	function resumeIfRunning() {
		if (state.running) {
			return;
		}
		post('pixcompress_bulk_status').then(function (json) {
			if (!json.success || !json.data || !json.data.running || state.running) {
				return;
			}
			var mode = json.data.mode || 'optimize';
			var items = mode === 'folders' ? (json.data.paths || []) : (json.data.ids || []);
			if (!items.length) {
				return;
			}
			state.paused = false;
			state.userStopped = false;
			state.batchMode = mode;
			state.sessionDone = json.data.done || 0;
			state.sessionTotal = Math.max(json.data.total || 0, state.sessionDone + items.length);
			setRunning(true);
			setProgress(state.sessionDone, state.sessionTotal, mode === 'restore' ? PixCompressAdmin.i18n.restoring : PixCompressAdmin.i18n.optimizing);
			toast(PixCompressAdmin.i18n.stillRunning);
			runQueue(items, mode);
		});
	}

	function openFolders() {
		var modal = $('pixcompress-folder-modal');
		var list = $('pixcompress-folder-list');
		if (!modal || !list) {
			return;
		}
		list.innerHTML = '<p>Loading folders…</p>';
		modal.hidden = false;
		post('pixcompress_list_folders').then(function (json) {
			if (!json.success) {
				list.innerHTML = '<p>Could not list folders.</p>';
				return;
			}
			var folders = json.data.folders || [];
			if (!folders.length) {
				list.innerHTML = '<p>No theme folders found.</p>';
				return;
			}
			list.innerHTML = folders.map(function (folder) {
				return (
					'<label class="pixcompress-folder-item">' +
						'<input type="checkbox" data-path="' + escapeHtml(folder.path) + '"' + (folder.selected ? ' checked' : '') + '>' +
						'<div><strong>' + escapeHtml(folder.label) + '</strong><div class="pixcompress-dim">' + escapeHtml(folder.path) + '</div></div>' +
						'<span>' + (folder.count || 0) + ' images</span>' +
					'</label>'
				);
			}).join('');
		});
	}

	function selectedFolderPaths() {
		var list = $('pixcompress-folder-list');
		if (!list) {
			return [];
		}
		return [].map.call(list.querySelectorAll('input[type="checkbox"]:checked'), function (el) {
			return el.getAttribute('data-path');
		}).filter(Boolean);
	}

	function bindDashboard() {
		renderHealth(PixCompressAdmin.health);
		renderStats(PixCompressAdmin.stats);
		setRunning(false);

		if ($('pixcompress-level') && PixCompressAdmin.settings && PixCompressAdmin.settings.preset) {
			$('pixcompress-level').value = PixCompressAdmin.settings.preset === 'custom' ? 'balanced' : PixCompressAdmin.settings.preset;
			$('pixcompress-level').addEventListener('change', function () {
				post('pixcompress_save_settings', { settings: JSON.stringify({ preset: this.value }) }).then(function (json) {
					if (json.success) {
						PixCompressAdmin.settings = json.data;
						toast(PixCompressAdmin.i18n.savedSettings);
					}
				});
			});
		}

		if ($('pixcompress-optimize-all')) {
			$('pixcompress-optimize-all').addEventListener('click', function () {
				startQueue('optimize');
			});
		}
		if ($('pixcompress-log-start')) {
			$('pixcompress-log-start').addEventListener('click', function () {
				startQueue('optimize');
			});
		}
		if ($('pixcompress-restore-all')) {
			$('pixcompress-restore-all').addEventListener('click', function () {
				startQueue('restore');
			});
		}
		if ($('pixcompress-repair-images')) {
			$('pixcompress-repair-images').addEventListener('click', function () {
				var btn = this;
				btn.disabled = true;
				toast(PixCompressAdmin.i18n.repairing || 'Repairing missing images…');
				post('pixcompress_repair_images').then(function (json) {
					btn.disabled = false;
					if (json.success) {
						toast((json.data && json.data.message) || 'Repair finished.');
						post('pixcompress_stats').then(function (stats) {
							if (stats.success) {
								renderStats(stats.data);
							}
						});
						if (PixCompressAdmin.view === 'library') {
							loadLibrary();
						}
						return;
					}
					toast((json.data && json.data.message) || PixCompressAdmin.i18n.error, true);
				}).catch(function () {
					btn.disabled = false;
					toast(PixCompressAdmin.i18n.error, true);
				});
			});
		}
		if ($('pixcompress-pause')) {
			$('pixcompress-pause').addEventListener('click', stopQueue);
		}
		if ($('pixcompress-runbar-stop')) {
			$('pixcompress-runbar-stop').addEventListener('click', stopQueue);
		}
		if ($('pixcompress-choose-folders')) {
			$('pixcompress-choose-folders').addEventListener('click', openFolders);
		}
		if ($('pixcompress-folder-close')) {
			$('pixcompress-folder-close').addEventListener('click', function () {
				$('pixcompress-folder-modal').hidden = true;
			});
		}
		if ($('pixcompress-folder-save')) {
			$('pixcompress-folder-save').addEventListener('click', function () {
				post('pixcompress_save_folders', { folders: JSON.stringify(selectedFolderPaths()) }).then(function (json) {
					if (json.success) {
						toast(PixCompressAdmin.i18n.foldersSaved || 'Folders saved.');
					}
				});
			});
		}
		if ($('pixcompress-folder-run')) {
			$('pixcompress-folder-run').addEventListener('click', function () {
				var paths = selectedFolderPaths();
				post('pixcompress_save_folders', { folders: JSON.stringify(paths) }).then(function () {
					$('pixcompress-folder-modal').hidden = true;
					startQueue('folders');
				});
			});
		}
	}

	function libraryRow(item) {
		var saved = item.optimized ? formatBytes(item.saved) + ' (' + item.percent + '%)' : '—';
		var size = item.optimized && item.before
			? formatBytes(item.after || item.size) + ' · was ' + formatBytes(item.before)
			: formatBytes(item.size || item.after || item.before);
		var badge = item.error
			? '<span class="pixcompress-badge err">Error</span>'
			: (item.optimized
				? '<span class="pixcompress-badge ok">Optimized</span>'
				: '<span class="pixcompress-badge wait">Pending</span>');
		var actions = item.optimized
			? '<button type="button" class="pixcompress-btn pixcompress-btn-ghost pixcompress-btn-tiny" data-restore="' + item.id + '">Restore</button> ' +
				'<button type="button" class="pixcompress-btn pixcompress-btn-text pixcompress-btn-tiny" data-optimize="' + item.id + '" data-force="1">Re-optimize</button>'
			: '<button type="button" class="pixcompress-btn pixcompress-btn-navy pixcompress-btn-tiny" data-optimize="' + item.id + '">Optimize</button>';
		var thumb = item.thumb
			? '<img src="' + item.thumb + '" alt="">'
			: '<span class="pixcompress-badge wait">IMG</span>';
		var err = item.error ? '<div class="pixcompress-dim">' + escapeHtml(item.error) + '</div>' : '';
		return (
			'<tr>' +
				'<td><div class="pixcompress-file">' + thumb + '<div><strong>' + escapeHtml(item.title) + '</strong><div class="pixcompress-dim">' + escapeHtml(item.mime || '') + '</div>' + err + '</div></div></td>' +
				'<td>' + badge + '</td>' +
				'<td>' + size + '</td>' +
				'<td>' + saved + '</td>' +
				'<td>' + actions + '</td>' +
			'</tr>'
		);
	}

	function escapeHtml(str) {
		return String(str || '').replace(/[&<>"']/g, function (ch) {
			return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[ch];
		});
	}

	function loadLibrary() {
		var body = $('pixcompress-library-body');
		if (!body) {
			return;
		}
		body.innerHTML = '<tr><td colspan="5">Loading library…</td></tr>';
		post('pixcompress_library', {
			page: state.libraryPage,
			status: state.libraryStatus,
			search: $('pixcompress-search') ? $('pixcompress-search').value : ''
		}).then(function (json) {
			if (!json.success) {
				body.innerHTML = '<tr><td colspan="5">Could not load images.</td></tr>';
				return;
			}
			var items = json.data.items || [];
			if (!items.length) {
				body.innerHTML = '<tr><td colspan="5">No images found. Upload images in Media, then come back here.</td></tr>';
			} else {
				body.innerHTML = items.map(libraryRow).join('');
			}
			renderPager(json.data.page, json.data.pages);
		}).catch(function () {
			body.innerHTML = '<tr><td colspan="5">Could not load images.</td></tr>';
		});
	}

	function renderPager(page, pages) {
		var pager = $('pixcompress-pager');
		if (!pager) {
			return;
		}
		pager.innerHTML = '';
		if (pages <= 1) {
			return;
		}
		function add(label, to, disabled) {
			var btn = document.createElement('button');
			btn.type = 'button';
			btn.textContent = label;
			btn.disabled = !!disabled;
			btn.addEventListener('click', function () {
				state.libraryPage = to;
				loadLibrary();
			});
			pager.appendChild(btn);
		}
		add('Previous', Math.max(1, page - 1), page <= 1);
		add(page + ' / ' + pages, page, true);
		add('Next', Math.min(pages, page + 1), page >= pages);
	}

	function bindLibrary() {
		if (!$('pixcompress-library-body')) {
			return;
		}
		if (state.libraryBound) {
			loadLibrary();
			return;
		}
		state.libraryBound = true;
		loadLibrary();

		var filter = $('pixcompress-filter');
		if (filter) {
			filter.addEventListener('click', function (event) {
				var btn = event.target.closest('button');
				if (!btn) {
					return;
				}
				[].forEach.call(filter.querySelectorAll('button'), function (el) {
					el.classList.remove('is-active');
				});
				btn.classList.add('is-active');
				state.libraryStatus = btn.getAttribute('data-status') || 'all';
				state.libraryPage = 1;
				loadLibrary();
			});
		}

		if ($('pixcompress-search')) {
			$('pixcompress-search').addEventListener('input', function () {
				window.clearTimeout(state.searchTimer);
				state.searchTimer = window.setTimeout(function () {
					state.libraryPage = 1;
					loadLibrary();
				}, 320);
			});
		}

		$('pixcompress-library-body').addEventListener('click', function (event) {
			var btn = event.target.closest('button');
			if (!btn) {
				return;
			}
			var optimizeId = btn.getAttribute('data-optimize');
			var restoreId = btn.getAttribute('data-restore');
			if (optimizeId) {
				btn.disabled = true;
				post('pixcompress_optimize_one', {
					id: optimizeId,
					force: btn.getAttribute('data-force') ? '1' : ''
				}).then(function (json) {
					if (json.success) {
						toast('Image optimized.');
					} else {
						toast((json.data && json.data.message) || PixCompressAdmin.i18n.error, true);
						if (json.data && json.data.upgrade) {
							showUpgrade(json.data.message, json.data);
						}
					}
					loadLibrary();
				});
			}
			if (restoreId) {
				if (!window.confirm(PixCompressAdmin.i18n.confirmRestore)) {
					return;
				}
				btn.disabled = true;
				post('pixcompress_restore_one', { id: restoreId }).then(function (json) {
					if (json.success) {
						toast('Original restored.');
					} else {
						toast((json.data && json.data.message) || PixCompressAdmin.i18n.error, true);
					}
					loadLibrary();
				});
			}
		});
	}

	function syncCustomQuality(form) {
		var custom = form.querySelector('[name="preset"][value="custom"]');
		var wrap = $('pixcompress-custom-quality');
		if (!wrap) {
			return;
		}
		wrap.hidden = !(custom && custom.checked);
	}

	function bindSettings() {
		var form = $('pixcompress-settings-form');
		if (!form || state.settingsBound) {
			return;
		}
		state.settingsBound = true;
		var settings = PixCompressAdmin.settings || {};
		Object.keys(settings).forEach(function (key) {
			var fields = form.querySelectorAll('[name="' + key + '"]');
			if (!fields.length) {
				return;
			}
			[].forEach.call(fields, function (field) {
				if (field.type === 'checkbox') {
					field.checked = !!settings[key];
				} else if (field.type === 'radio') {
					field.checked = field.value === String(settings[key]);
				} else {
					field.value = settings[key];
				}
			});
		});
		syncCustomQuality(form);
		form.addEventListener('change', function () {
			syncCustomQuality(form);
		});

		if ($('pixcompress-save-settings')) {
			$('pixcompress-save-settings').addEventListener('click', function () {
				var payload = {};
				[].forEach.call(form.querySelectorAll('[name]'), function (field) {
					if (field.type === 'checkbox') {
						payload[field.name] = field.checked ? 1 : 0;
					} else if (field.type === 'radio') {
						if (field.checked) {
							payload[field.name] = field.value;
						}
					} else {
						payload[field.name] = field.value;
					}
				});
				post('pixcompress_save_settings', { settings: JSON.stringify(payload) }).then(function (json) {
					if (json.success) {
						PixCompressAdmin.settings = json.data;
						toast(PixCompressAdmin.i18n.savedSettings);
					} else {
						toast(PixCompressAdmin.i18n.error, true);
					}
				});
			});
		}
	}

	function bindLicense() {
		var activate = $('pixcompress-activate');
		var deactivate = $('pixcompress-deactivate');
		if ($('pixcompress-license-key')) {
			$('pixcompress-license-key').addEventListener('keydown', function (event) {
				if (event.key === 'Enter') {
					event.preventDefault();
					if (activate) {
						activate.click();
					}
				}
			});
		}
		if (activate) {
			activate.addEventListener('click', function () {
				var key = $('pixcompress-license-key') ? $('pixcompress-license-key').value.trim() : '';
				var email = $('pixcompress-license-email') ? $('pixcompress-license-email').value.trim() : '';
				if (!key) {
					toast('Enter a valid license key.', true);
					return;
				}
				if (!email) {
					toast('Enter the account email that owns this key.', true);
					return;
				}
				activate.disabled = true;
				activate.textContent = 'Activating…';
				post('pixcompress_activate_license', { license_key: key, customer_email: email }).then(function (json) {
					if (json.success) {
						toast((json.data && json.data.message) || 'License activated.');
						window.setTimeout(function () {
							window.location.reload();
						}, 700);
						return;
					}
					activate.disabled = false;
					activate.textContent = 'Activate';
					toast((json.data && json.data.message) || PixCompressAdmin.i18n.error, true);
				}).catch(function () {
					activate.disabled = false;
					activate.textContent = 'Activate';
					toast(PixCompressAdmin.i18n.error, true);
				});
			});
		}
		var getPro = $('pixcompress-get-pro');
		if (getPro) {
			getPro.addEventListener('click', function () {
				var email = $('pixcompress-pro-email') ? $('pixcompress-pro-email').value.trim() : '';
				getPro.disabled = true;
				getPro.textContent = 'Requesting key…';
				post('pixcompress_request_pro', { email: email }).then(function (json) {
					if (json.success) {
						if (json.data && json.data.license_key && $('pixcompress-license-key')) {
							$('pixcompress-license-key').value = json.data.license_key;
						}
						toast((json.data && json.data.message) || 'License saved.');
						window.setTimeout(function () {
							window.location.reload();
						}, 900);
						return;
					}
					getPro.disabled = false;
					getPro.textContent = 'Requesting key…';
					toast((json.data && json.data.message) || PixCompressAdmin.i18n.error, true);
				}).catch(function () {
					getPro.disabled = false;
					getPro.textContent = 'Requesting key…';
					toast(PixCompressAdmin.i18n.error, true);
				});
			});
		}
		if (deactivate) {
			deactivate.addEventListener('click', function () {
				deactivate.disabled = true;
				post('pixcompress_deactivate_license').then(function (json) {
					if (json.success) {
						toast((json.data && json.data.message) || 'License deactivated.');
						window.setTimeout(function () {
							window.location.reload();
						}, 700);
						return;
					}
					deactivate.disabled = false;
					toast((json.data && json.data.message) || PixCompressAdmin.i18n.error, true);
				}).catch(function () {
					deactivate.disabled = false;
					toast(PixCompressAdmin.i18n.error, true);
				});
			});
		}
	}

	function bindPlans() {
		var root = $('ifx-plans');
		if (root) {
			var buttons = root.querySelectorAll('[data-bill]');
			Array.prototype.forEach.call(buttons, function (btn) {
				btn.addEventListener('click', function () {
					var bill = btn.getAttribute('data-bill') || 'monthly';
					root.setAttribute('data-cycle', bill);
					Array.prototype.forEach.call(buttons, function (other) {
						if (other === btn) {
							other.classList.add('is-active');
						} else {
							other.classList.remove('is-active');
						}
					});
				});
			});
		}
		var payLinks = document.querySelectorAll('.ifx-pay-link');
		Array.prototype.forEach.call(payLinks, function (link) {
			link.addEventListener('click', function () {
				var email = $('pixcompress-register-email') ? $('pixcompress-register-email').value.trim() : '';
				var name = $('pixcompress-register-name') ? $('pixcompress-register-name').value.trim() : '';
				var href = link.getAttribute('href') || '';
				if (email && href.indexOf('email=') === -1) {
					href += (href.indexOf('?') > -1 ? '&' : '?') + 'email=' + encodeURIComponent(email);
					if (name) {
						href += '&name=' + encodeURIComponent(name);
					}
					link.setAttribute('href', href);
				}
			});
		});
	}

	function showIssuedKey(key) {
		if (!key) {
			return;
		}
		if ($('pixcompress-license-key')) {
			$('pixcompress-license-key').value = key;
		}
		if ($('pixcompress-issued-box')) {
			$('pixcompress-issued-box').hidden = false;
		}
		if ($('pixcompress-issued-key')) {
			$('pixcompress-issued-key').textContent = key;
		}
	}

	function bindRegister() {
		var fetchBtn = $('pixcompress-fetch-key');
		if (fetchBtn) {
			fetchBtn.addEventListener('click', function () {
				var email = $('pixcompress-register-email') ? $('pixcompress-register-email').value.trim() : '';
				if (!email) {
					toast(PixCompressAdmin.i18n.needEmail || 'Enter the email you used at signup.', true);
					return;
				}
				fetchBtn.disabled = true;
				var original = fetchBtn.textContent;
				fetchBtn.textContent = PixCompressAdmin.i18n.fetching || 'Looking up your paid key…';
				post('pixcompress_fetch_key', { email: email }).then(function (json) {
					fetchBtn.disabled = false;
					fetchBtn.textContent = original;
					if (json.success) {
						showIssuedKey(json.data && json.data.license_key);
						toast((json.data && json.data.message) || 'Key ready. Paste it and click Activate if you want this optional plan.');
						return;
					}
					toast((json.data && json.data.message) || PixCompressAdmin.i18n.error, true);
				}).catch(function () {
					fetchBtn.disabled = false;
					fetchBtn.textContent = original;
					toast(PixCompressAdmin.i18n.error, true);
				});
			});
		}
	}

	document.addEventListener('DOMContentLoaded', function () {
		bindDashboard();
		bindLicense();
		bindPlans();
		bindRegister();
		if (PixCompressAdmin.license && PixCompressAdmin.license.limit_reached) {
			var quota = PixCompressAdmin.license.quota || {};
			showUpgrade(quota.message || PixCompressAdmin.i18n.creditLimit, quota);
		}
		if (PixCompressAdmin.view === 'library') {
			bindLibrary();
		}
		if (PixCompressAdmin.view === 'settings') {
			bindSettings();
		}
		try {
			history.replaceState({ pixcompressView: PixCompressAdmin.view }, '', window.location.href);
		} catch (err) {}
		interceptPluginNav();
		resumeIfRunning();
	});
})();
