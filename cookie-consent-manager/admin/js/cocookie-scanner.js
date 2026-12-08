/**
 * CoCookie Scanner — safe client-side cookie scanning.
 *
 * Replaces the original scanner.js with XSS-safe DOM manipulation.
 * Uses CoCookieAdmin helpers instead of innerHTML.
 *
 * @package CoCookie
 */
(function () {
	'use strict';

	var config = window.cocookieScanner;
	if (!config) return;

	var ui = window.CoCookieAdmin;

	var scanBtn = document.getElementById('cocookie-start-scan');
	var importAllBtn = document.getElementById('cocookie-import-all');

	if (scanBtn) {
		scanBtn.addEventListener('click', startScan);
	}

	if (importAllBtn) {
		importAllBtn.addEventListener('click', importAll);
	}

	bindUnignoreButtons();

	function startScan() {
		scanBtn.disabled = true;
		ui.show('#cocookie-scan-status');
		ui.hide('#cocookie-scan-toolbar');

		var iframe = document.createElement('iframe');
		iframe.style.display = 'none';
		iframe.src = config.siteUrl + '?ccm_clean_scan=' + config.cleanScanNonce;
		document.body.appendChild(iframe);

		var allCookies = {};
		var round = 0;
		var maxRounds = 5;
		var iframeHadTracking = false;
		var iframeOptOut = false;
		var crossOrigin = false;

		// Dölj varningar från förra skanningen
		ui.hide('#cocookie-scan-hint-ga_logged_in');
		ui.hide('#cocookie-scan-hint-ga_blocked');
		ui.hide('#cocookie-scan-hint-cross_origin');

		iframe.addEventListener('load', function () {
			collect();
		});

		function collect() {
			try {
				parseCookies(iframe.contentDocument.cookie);
				collectStorage(iframe.contentWindow.localStorage, 'localStorage');
				collectStorage(iframe.contentWindow.sessionStorage, 'sessionStorage');
				if (!iframeHadTracking) {
					iframeHadTracking = ui.hasGoogleTracking(iframe.contentDocument);
				}
				if (!iframeOptOut) {
					iframeOptOut = ui.hasGoogleOptOut(iframe.contentWindow);
				}
			} catch (e) {
				// Annan origin (t.ex. www mot icke-www) — vi ser bara adminsidans cookies.
				crossOrigin = true;
				parseCookies(document.cookie);
			}

			round++;
			ui.setText(document.getElementById('cocookie-scan-status-text'),
				'Skannar... (omgång ' + round + '/' + maxRounds + ')');

			if (round < maxRounds) {
				setTimeout(collect, 2000);
			} else {
				document.body.removeChild(iframe);
				submitResults();
			}
		}

		// Endast namnet samlas in — aldrig värdet. Scanningen körs i en inloggad
		// admins webbläsare och värden kan innehålla sessionstokens från andra
		// plugins. Klassificeringen behöver bara namnet.
		function parseCookies(str) {
			if (!str) return;
			str.split(';').forEach(function (c) {
				var name = c.trim().split('=')[0];
				if (name && !allCookies[name]) {
					allCookies[name] = {
						name: name,
						domain: location.hostname,
						storage_type: 'cookie'
					};
				}
			});
		}

		function collectStorage(storage, type) {
			if (!storage) return;
			try {
				for (var i = 0; i < storage.length; i++) {
					var key = storage.key(i);
					if (!allCookies[key]) {
						allCookies[key] = {
							name: key,
							domain: location.hostname,
							storage_type: type
						};
					}
				}
			} catch (e) { /* cross-origin */ }
		}

		function submitResults() {
			var arr = Object.values(allCookies);
			ui.setText(document.getElementById('cocookie-scan-status-text'),
				'Klassificerar ' + arr.length + ' cookies...');

			ui.api(config.restUrl + 'cocookie/v1/scan', {
				method: 'POST',
				headers: { 'X-WP-Nonce': config.nonce },
				body: JSON.stringify({ cookies: arr })
			}).then(function (data) {
				ui.hide('#cocookie-scan-status');
				scanBtn.disabled = false;
				renderResults(data.results || []);
				renderStorage(data.storage || []);

				var names = arr.map(function (c) { return c.name; });
				ui.scanHints(config.siteUrl, iframeHadTracking, names, crossOrigin, iframeOptOut).then(function (hints) {
					ui.showScanHints(hints, 'cocookie-scan-hint');
				});
			});
		}
	}

	function updateCount() {
		var tbody = document.getElementById('cocookie-scan-tbody');
		if (!tbody) return;
		ui.setText(document.getElementById('cocookie-scan-count'),
			tbody.querySelectorAll('tr').length + ' cookies hittade');
	}

	function renderResults(results) {
		var tbody = document.getElementById('cocookie-scan-tbody');
		if (!tbody) return;

		tbody.textContent = ''; // Safe clear

		ui.show('#cocookie-scan-table');
		ui.show('#cocookie-scan-toolbar');

		ui.setText(document.getElementById('cocookie-scan-count'),
			results.length + ' cookies hittade');

		results.forEach(function (r) {
			var tr = document.createElement('tr');

			// Name (code element)
			var tdName = document.createElement('td');
			var code = document.createElement('code');
			code.textContent = r.name;
			tdName.appendChild(code);
			if (r.suggested_role_hint) {
				var hint = document.createElement('div');
				hint.className = 'cocookie-role-hint';
				hint.textContent = '⚠ ' + r.suggested_role_hint;
				tdName.appendChild(hint);
			}
			tr.appendChild(tdName);

			// Type
			var tdType = document.createElement('td');
			tdType.textContent = r.storage_type || 'cookie';
			tr.appendChild(tdType);

			// Category badge
			var tdCat = document.createElement('td');
			tdCat.appendChild(ui.createBadge(r.suggested_category, r.suggested_category));
			tr.appendChild(tdCat);

			// Provider
			var tdProv = document.createElement('td');
			tdProv.textContent = r.suggested_provider;
			tr.appendChild(tdProv);

			// Purpose
			var tdPurp = document.createElement('td');
			tdPurp.textContent = r.suggested_purpose;
			tr.appendChild(tdPurp);

			// Status
			var tdStatus = document.createElement('td');
			tdStatus.appendChild(ui.createBadge(
				r.is_imported ? 'Importerad' : 'Ej importerad',
				r.is_imported ? 'success' : 'muted'
			));
			tr.appendChild(tdStatus);

			// Actions
			var tdActions = document.createElement('td');
			tdActions.className = 'cocookie-scan-actions';
			if (!r.is_imported) {
				var btn = ui.createElement('button', {
					className: 'button button-small',
					'data-id': r.id
				}, 'Importera');
				btn.addEventListener('click', function () {
					importSingle(r.id, btn);
				});
				tdActions.appendChild(btn);
			}
			var ignoreBtn = ui.createElement('button', {
				className: 'button button-small button-link-delete',
				'data-name': r.name,
				title: 'Ignorera — visas inte i kommande skanningar'
			}, 'Ignorera');
			ignoreBtn.addEventListener('click', function () {
				ignoreCookie(r.name, tr, ignoreBtn);
			});
			tdActions.appendChild(ignoreBtn);
			tr.appendChild(tdActions);

			tbody.appendChild(tr);
		});
	}

	/**
	 * Visa webbläsarlagring (localStorage/sessionStorage) som skannern hittade.
	 * Den registreras inte, listan finns bara för information.
	 */
	function renderStorage(items) {
		var card = document.getElementById('cocookie-scan-storage');
		var list = document.getElementById('cocookie-scan-storage-list');
		if (!card || !list) return;

		list.textContent = '';
		if (!items.length) {
			card.style.display = 'none';
			return;
		}

		items.forEach(function (item) {
			var li = document.createElement('li');
			var code = document.createElement('code');
			code.textContent = item.name;
			li.appendChild(code);
			li.appendChild(document.createTextNode(' (' + item.storage_type + ')'));
			list.appendChild(li);
		});
		card.style.display = '';
	}

	function importSingle(id, btn) {
		btn.disabled = true;
		btn.textContent = '...';

		ui.api(config.restUrl + 'cocookie/v1/scan/import', {
			method: 'POST',
			headers: { 'X-WP-Nonce': config.nonce },
			body: JSON.stringify({ scan_id: id })
		}).then(function () {
			btn.textContent = 'OK';
			btn.className = 'button button-small disabled';
		});
	}

	/**
	 * Ignorera en cookie: ta bort raden och lägg den i listan över ignorerade.
	 */
	function ignoreCookie(name, tr, btn) {
		btn.disabled = true;
		btn.textContent = '...';

		ui.ignoreCookie(config.restUrl, config.nonce, name).then(function (data) {
			if (!data || !data.success) {
				btn.disabled = false;
				btn.textContent = 'Ignorera';
				return;
			}
			if (tr && tr.parentNode) {
				tr.parentNode.removeChild(tr);
			}
			updateCount();
			addToIgnoredList(name);
		});
	}

	/**
	 * Lägg till en rad i listan över ignorerade cookies och visa kortet.
	 */
	function addToIgnoredList(name) {
		var list = document.getElementById('cocookie-ignored-list');
		if (!list) return;

		var li = document.createElement('li');
		var icon = ui.createElement('span', { className: 'dashicons dashicons-hidden' });
		var code = ui.createElement('code', null, name);
		var btn = ui.createElement('button', {
			className: 'button button-small cocookie-unignore-btn',
			'data-name': name
		}, 'Återställ');
		li.appendChild(icon);
		li.appendChild(code);
		li.appendChild(btn);
		list.appendChild(li);

		bindUnignoreButton(btn);
		ui.show('#cocookie-ignored-card');
		ui.setText(document.getElementById('cocookie-ignored-count'),
			String(list.querySelectorAll('li').length));
	}

	function bindUnignoreButtons() {
		var btns = document.querySelectorAll('.cocookie-unignore-btn');
		for (var i = 0; i < btns.length; i++) {
			bindUnignoreButton(btns[i]);
		}
	}

	function bindUnignoreButton(btn) {
		btn.addEventListener('click', function () {
			var name = btn.getAttribute('data-name');
			btn.disabled = true;
			ui.unignoreCookie(config.restUrl, config.nonce, name).then(function () {
				var li = btn.closest('li');
				var list = li ? li.parentNode : null;
				if (li && list) {
					list.removeChild(li);
					var left = list.querySelectorAll('li').length;
					ui.setText(document.getElementById('cocookie-ignored-count'), String(left));
					if (left === 0) {
						ui.hide('#cocookie-ignored-card');
					}
				}
			});
		});
	}

	function importAll() {
		importAllBtn.disabled = true;
		importAllBtn.textContent = 'Importerar...';

		ui.api(config.restUrl + 'cocookie/v1/scan/import-all', {
			method: 'POST',
			headers: { 'X-WP-Nonce': config.nonce },
			body: JSON.stringify({})
		}).then(function (data) {
			importAllBtn.textContent = 'Importerat ' + (data.imported || 0) + ' cookies';
		});
	}
})();
