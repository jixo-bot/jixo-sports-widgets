/**
 * Jixo Sports Widgets — WP Admin Studio & My Widgets Controller
 *
 * Powers:
 *  - Create / Edit Widget Studio (UFC & RAF 7-widget catalog, Match Center highlight,
 *    debounced cancellable athlete/matchup search, non-billable live preview,
 *    independent publishing with idempotency keys, Upgrade / Switch-to-Free modal).
 *  - My Widgets Library (Copy Shortcode, explicit Edit, Duplicate, Admin Delete).
 */
(function () {
	'use strict';

	var cfg = window.jixoSwAdminData || {};

	function esc(s) {
		return String(s == null ? '' : s)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	function apiFetch(path, opts) {
		opts = opts || {};
		var headers = Object.assign(
			{
				'X-WP-Nonce': cfg.nonce || '',
				'Accept': 'application/json',
			},
			opts.headers || {}
		);
		var init = {
			method: opts.method || 'GET',
			headers: headers,
			signal: opts.signal,
			credentials: 'same-origin',
		};
		if (opts.body !== undefined) {
			headers['Content-Type'] = 'application/json';
			init.body = JSON.stringify(opts.body);
		}
		return fetch((cfg.restRoot || '/wp-json/jixo/v1/') + path.replace(/^\/+/, ''), init).then(function (r) {
			return r.json().catch(function () { return {}; }).then(function (json) {
				if (!r.ok) {
					var err = new Error(json.message || json.error || 'Request failed');
					err.status = r.status;
					err.data = json.data || json;
					err.code = json.code || (json.data && json.data.code) || 'error';
					throw err;
				}
				return json;
			});
		});
	}

	function copyText(text, btn) {
		if (!text) return;
		var done = function () {
			if (!btn) return;
			var orig = btn.textContent;
			btn.textContent = 'Copied!';
			setTimeout(function () { btn.textContent = orig; }, 1600);
		};
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text).then(done).catch(function () {
				window.prompt('Copy shortcode:', text);
			});
		} else {
			window.prompt('Copy shortcode:', text);
		}
	}

	// Wire Copy Shortcode buttons on Overview table
	document.addEventListener('click', function (ev) {
		var btn = ev.target && ev.target.closest ? ev.target.closest('.jixo-copy-sc') : null;
		if (btn) {
			copyText(btn.getAttribute('data-shortcode') || '', btn);
		}
	});

	// ==================== MY WIDGETS LIBRARY ====================
	var libRoot = document.getElementById('jixo-sw-library-root');
	if (libRoot) {
		var loadLibrary = function (force) {
			libRoot.innerHTML = '<div class="jixo-loading-box">Loading your published widgets…</div>';
			apiFetch('widgets' + (force ? '?refresh=1' : ''))
				.then(function (res) {
					var list = Array.isArray(res.widgets) ? res.widgets : [];
					if (!list.length) {
						libRoot.innerHTML =
							'<div class="jixo-empty-state"><p>You have not published any Jixo widgets yet.</p>' +
							'<a class="jixo-btn jixo-btn-primary" href="' + esc(cfg.createPageUrl) + '">Create Your First Widget</a></div>';
						return;
					}
					var rows = list.map(function (w) {
						var sc = '[jixo_widget id="' + w.widgetId + '"]';
						var editHref = cfg.createPageUrl + '&edit=' + encodeURIComponent(w.widgetId);
						return '<tr>' +
							'<td><strong>' + esc(w.name) + '</strong><div class="jixo-mono-sub">' + esc(w.widgetId) + '</div></td>' +
							'<td>' + esc(String(w.sport || '').toUpperCase() + ' · ' + w.widgetType) + '</td>' +
							'<td>' + esc(String(w.effectivePlan || 'free').toUpperCase()) + '</td>' +
							'<td>' + esc(Number(w.impressionsTotal || 0).toLocaleString()) + '</td>' +
							'<td><code>' + esc(sc) + '</code></td>' +
							'<td class="jixo-td-actions">' +
								'<button type="button" class="button button-small jixo-copy-sc" data-shortcode="' + esc(sc) + '">Copy Shortcode</button> ' +
								'<a class="button button-small" href="' + esc(editHref) + '">Edit</a> ' +
								(cfg.canManage
									? '<button type="button" class="button button-small jixo-del-widget" data-wid="' + esc(w.widgetId) + '">Delete</button>'
									: '') +
							'</td>' +
						'</tr>';
					}).join('');

					libRoot.innerHTML =
						'<div class="jixo-panel-head"><h2>Published Widgets (' + list.length + ')</h2>' +
						'<div class="jixo-btn-row">' +
							'<button type="button" class="jixo-btn jixo-btn-secondary" id="jixoLibRefresh">Refresh</button>' +
							'<a class="jixo-btn jixo-btn-primary" href="' + esc(cfg.createPageUrl) + '">+ Create New Widget</a>' +
						'</div></div>' +
						'<table class="widefat striped jixo-table"><thead><tr>' +
							'<th>Widget</th><th>Sport / Type</th><th>Plan</th><th>Impressions</th><th>Shortcode</th><th>Actions</th>' +
						'</tr></thead><tbody>' + rows + '</tbody></table>';

					var refBtn = document.getElementById('jixoLibRefresh');
					if (refBtn) refBtn.addEventListener('click', function () { loadLibrary(true); });
				})
				.catch(function (err) {
					libRoot.innerHTML = '<div class="jixo-alert is-error"><p>' + esc(err.message) + '</p></div>';
				});
		};

		libRoot.addEventListener('click', function (ev) {
			var del = ev.target && ev.target.closest ? ev.target.closest('.jixo-del-widget') : null;
			if (!del) return;
			var wid = del.getAttribute('data-wid');
			if (!wid || !window.confirm('Permanently delete widget ' + wid + '? Embedded shortcodes referencing this ID will stop rendering.')) return;
			apiFetch('widgets/' + encodeURIComponent(wid), { method: 'DELETE' })
				.then(function () { loadLibrary(true); })
				.catch(function (err) { window.alert(err.message); });
		});

		loadLibrary(false);
	}

	// ==================== CREATE / EDIT WIDGET STUDIO ====================
	var studioRoot = document.getElementById('jixo-sw-studio-root');
	if (!studioRoot) return;

	var state = {
		editWidgetId: cfg.editWidgetId || '',
		catalog: null,
		status: null,
		previewToken: '',
		previewBaseUrl: (cfg.apiOrigin || 'https://app.jixo.bot') + '/widgets/playground-preview',
		sport: (cfg.defaults && cfg.defaults.default_sport) || 'ufc',
		widgetType: ((cfg.defaults && cfg.defaults.default_sport) === 'raf' ? 'raf-match-center' : 'ufc-match-center'),
		name: '',
		selectedSummaryTitle: '',
		theme: (cfg.defaults && cfg.defaults.default_theme) || 'dark',
		colorway: (cfg.defaults && cfg.defaults.default_colorway) || 'midnight_blue',
		previewPlan: 'free',
		previewViewport: '100%',
		contentSelectionMode: 'automatic',
		combatEventSlug: '',
		rafBoutId: '',
		combatDefaultDivision: '',
		followAthleteSlug: '',
		followAthleteName: '',
		showCurrentOdds: false,
		showPredictions: false,
		multiPromoCombined: false,
		searchQuery: '',
		searchResults: null,
		searching: false,
		publishing: false,
		lastPublished: null,
		upgradeModal: null,
	};

	var searchAbort = null;
	var searchTimer = null;

	function buildPreviewUrl() {
		var u = new URL(state.previewBaseUrl);
		u.searchParams.set('sport', state.sport);
		u.searchParams.set('preset', state.widgetType);
		u.searchParams.set('plan', state.previewPlan);
		u.searchParams.set('appearance', state.theme);
		u.searchParams.set('colorway', state.colorway);
		if (state.combatEventSlug) u.searchParams.set('event', state.combatEventSlug);
		if (state.rafBoutId) u.searchParams.set('bout', state.rafBoutId);
		if (state.combatDefaultDivision) u.searchParams.set('division', state.combatDefaultDivision);
		if (state.multiPromoCombined && state.widgetType.indexOf('rail') !== -1) {
			u.searchParams.set('promos', 'ufc,raf');
		}
		if (state.previewToken) u.searchParams.set('pt', state.previewToken);
		return u.toString();
	}

	function renderSearchDropdownHtml() {
		if (state.searching) {
			return '<div class="jixo-search-results"><div class="jixo-loading-box" style="padding:14px;">Searching ' + esc(state.sport.toUpperCase()) + '…</div></div>';
		}
		if (!state.searchResults || !state.searchQuery.trim()) return '';
		var groups = state.searchResults.groups || [];
		if (!groups.length) {
			return '<div class="jixo-search-results"><div class="jixo-loading-box" style="padding:14px;">No matches found for "' + esc(state.searchQuery) + '".</div></div>';
		}
		var html = '<div class="jixo-search-results">';
		groups.forEach(function (g) {
			html += '<div class="jixo-search-grp-hdr">' + esc(g.label + ' (' + g.totalCount + ')') + '</div>';
			(g.items || []).slice(0, 5).forEach(function (it, idx) {
				var img = it.headshotUrl
					? '<img class="jixo-search-ava" src="' + esc(it.headshotUrl) + '" alt="" referrerpolicy="no-referrer" />'
					: '<span class="jixo-search-ava" style="display:inline-flex;align-items:center;justify-content:center;color:#93c5fd;font-size:11px;font-weight:700;">' + esc((it.title || 'J').slice(0, 2).toUpperCase()) + '</span>';
				html += '<button type="button" class="jixo-search-item" data-s-cat="' + esc(g.category) + '" data-s-idx="' + idx + '">' +
					img +
					'<span class="jixo-search-meta"><strong>' + esc(it.title) + '</strong><span>' + esc(it.subtitle || '') + '</span></span>' +
				'</button>';
			});
		});
		html += '</div>';
		return html;
	}

	function renderUpgradeModalHtml() {
		if (!state.upgradeModal) return '';
		var m = state.upgradeModal;
		var pf = m.preflight || {};
		var reqTier = pf.requiredTier || 'pro';
		var paidList = Array.isArray(pf.selectedPaidFeatures) ? pf.selectedPaidFeatures : [];
		var freeChanges = Array.isArray(pf.switchToFreeChanges) ? pf.switchToFreeChanges : [];
		return '<div class="jixo-modal-overlay" id="jixoUpgradeModal">' +
			'<div class="jixo-modal-box">' +
				'<h3>' + esc(m.title || 'Upgrade Required to Publish') + '</h3>' +
				'<p class="jixo-muted">' + esc(m.error || 'This configuration uses features from a higher Jixo plan.') + '</p>' +
				(paidList.length ? '<p style="font-size:12.5px;"><strong>Selected paid features:</strong> ' + esc(paidList.join(', ')) + '</p>' : '') +
				(freeChanges.length ? '<p style="font-size:12.5px;"><strong>Switch to Free removes:</strong> ' + esc(freeChanges.join(', ')) + '</p>' : '') +
				'<div class="jixo-btn-row" style="margin-top:16px;">' +
					'<a class="jixo-btn jixo-btn-primary" target="_blank" rel="noopener noreferrer" href="' + esc(cfg.billingUrl + '&upgrade=' + encodeURIComponent(reqTier)) + '">Upgrade to ' + esc(reqTier === 'premium' ? 'Premium ($39.99/mo)' : 'Pro ($14.99/mo)') + '</a>' +
					'<button type="button" class="jixo-btn jixo-btn-secondary" id="jixoSwitchFreeBtn">Switch to Free Version</button>' +
					'<button type="button" class="jixo-btn jixo-btn-ghost" id="jixoCloseModalBtn">Continue Editing</button>' +
				'</div>' +
			'</div>' +
		'</div>';
	}

	function renderStudio() {
		var cat = state.catalog;
		if (!cat) return;

		var sports = cat.sports || [];
		var widgetsForSport = (cat.bySport && cat.bySport[state.sport]) || [];
		var colorways = cat.colorways || [];
		var activeWidget = widgetsForSport.find(function (w) { return w.id === state.widgetType; }) || widgetsForSport[0];
		var isRail = state.widgetType.indexOf('rail') !== -1;

		var html = '';
		if (state.lastPublished) {
			var lp = state.lastPublished;
			var sc = '[jixo_widget id="' + lp.widgetId + '"]';
			html += '<div class="jixo-alert is-success" style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;">' +
				'<div><strong>' + esc(state.editWidgetId ? 'Widget updated!' : 'New independent widget published!') + '</strong> ' +
				'ID: <code>' + esc(lp.widgetId) + '</code> · Shortcode: <code>' + esc(sc) + '</code></div>' +
				'<div class="jixo-btn-row">' +
					'<button type="button" class="jixo-btn jixo-btn-secondary jixo-copy-sc" data-shortcode="' + esc(sc) + '">Copy Shortcode</button>' +
					'<a class="jixo-btn jixo-btn-ghost" href="' + esc(cfg.createPageUrl) + '">+ Create Another Widget</a>' +
				'</div>' +
			'</div>';
		}

		html += '<div class="jixo-studio-grid">';
		html += '<aside class="jixo-studio-sidebar">';

		// 1. Sport Selector
		html += '<div><span class="jixo-field-lbl">1. Sport</span><div class="jixo-pill-grid">';
		sports.forEach(function (sp) {
			var cls = 'jixo-pill-btn' + (sp.id === state.sport ? ' is-active' : '');
			html += '<button type="button" class="' + cls + '" data-sport="' + esc(sp.id) + '"' + (sp.available ? '' : ' disabled title="Coming Soon"') + '>' +
				esc(sp.name) + (sp.available ? '' : ' (Soon)') + '</button>';
		});
		html += '</div></div>';

		// 2. Widget Type Selector (Match Center featured!)
		html += '<div><span class="jixo-field-lbl">2. Widget Type</span><div class="jixo-pill-grid">';
		widgetsForSport.forEach(function (w) {
			var cls = 'jixo-pill-btn' + (w.id === state.widgetType ? ' is-active' : '');
			html += '<button type="button" class="' + cls + '" data-wtype="' + esc(w.id) + '">' +
				esc(w.name) + (w.featured ? ' ★' : '') + '</button>';
		});
		html += '</div>';
		if (activeWidget && activeWidget.featured) {
			html += '<p class="jixo-muted" style="margin:6px 0 0;font-size:12px;"><strong>' + esc(activeWidget.headline) + '</strong> ' + esc(activeWidget.description) + '</p>';
		}
		html += '</div>';

		// 3. Universal Athlete / Matchup / Event Search
		html += '<div><span class="jixo-field-lbl">3. Search Fighters, Matchups & Events</span>';
		html += '<input type="search" id="jixoStudioSearch" class="jixo-search-input" value="' + esc(state.searchQuery) + '" placeholder="' + esc(state.sport === 'raf' ? 'Search wrestlers, RAF 17, matchups…' : 'Search fighters, UFC 331, matchups…') + '" />';
		if (state.selectedSummaryTitle || state.followAthleteName || state.combatDefaultDivision) {
			var selLabel = state.followAthleteName
				? ('Following: ' + state.followAthleteName)
				: (state.selectedSummaryTitle || state.combatDefaultDivision);
			html += '<div style="margin-top:6px;display:flex;justify-content:space-between;align-items:center;font-size:12px;background:#eff6ff;padding:6px 9px;border-radius:7px;">' +
				'<span>Selected: <strong>' + esc(selLabel) + '</strong></span>' +
				'<button type="button" class="button-link" id="jixoClearSelection">Clear</button>' +
			'</div>';
		}
		html += renderSearchDropdownHtml();
		html += '</div>';

		// 4. Widget Name & Appearance
		html += '<div><span class="jixo-field-lbl">4. Widget Name (optional)</span>' +
			'<input type="text" id="jixoWidgetName" class="jixo-search-input" value="' + esc(state.name) + '" placeholder="Auto-generated if left blank" /></div>';

		html += '<div><span class="jixo-field-lbl">5. Theme & Colorway</span>' +
			'<div class="jixo-pill-grid" style="margin-bottom:8px;">' +
				'<button type="button" class="jixo-pill-btn' + (state.theme === 'dark' ? ' is-active' : '') + '" data-theme="dark">Dark</button>' +
				'<button type="button" class="jixo-pill-btn' + (state.theme === 'light' ? ' is-active' : '') + '" data-theme="light">Light</button>' +
			'</div>' +
			'<div class="jixo-swatch-row">' +
				colorways.map(function (c) {
					return '<button type="button" class="jixo-swatch' + (c.id === state.colorway ? ' is-active' : '') + '" data-colorway="' + esc(c.id) + '" title="' + esc(c.label + ' (' + c.minPlan + ')') + '" style="background:' + esc(c.swatch) + ';"></button>';
				}).join('') +
			'</div></div>';

		// 6. Premium Options
		html += '<div><span class="jixo-field-lbl">6. Advanced Features</span>' +
			'<label style="display:block;font-size:12.5px;margin-bottom:5px;"><input type="checkbox" id="jixoOptOdds"' + (state.showCurrentOdds ? ' checked' : '') + ' /> Betting Odds (Premium)</label>' +
			'<label style="display:block;font-size:12.5px;margin-bottom:5px;"><input type="checkbox" id="jixoOptPred"' + (state.showPredictions ? ' checked' : '') + ' /> Fan Predictions (Premium)</label>' +
			(isRail ? '<label style="display:block;font-size:12.5px;"><input type="checkbox" id="jixoOptMulti"' + (state.multiPromoCombined ? ' checked' : '') + ' /> Combine UFC + RAF Event Rail (Premium)</label>' : '') +
		'</div>';

		// Publish / Connect CTA
		if (cfg.connected) {
			var activeTier = (state.status && state.status.planTier) || 'free';
			if (activeTier === 'free') {
				html += '<p class="jixo-muted" style="margin:0;font-size:11.5px;background:#f8fafc;border:1px solid #e2e8f0;padding:8px 10px;border-radius:8px;">Free plan embeds display a “Powered by Jixo” badge inside the hosted widget frame. Upgrade to Pro or Premium to remove branding.</p>';
			}
			html += '<button type="button" id="jixoPublishBtn" class="jixo-btn jixo-btn-primary" style="width:100%;padding:11px;"' + (state.publishing ? ' disabled' : '') + '>' +
				esc(state.publishing ? 'Saving…' : (state.editWidgetId ? 'Save Changes to Widget' : 'Publish New Widget')) +
			'</button>';
			if (state.editWidgetId) {
				html += '<p class="jixo-muted" style="margin:0;font-size:11.5px;">Editing existing widget <code>' + esc(state.editWidgetId) + '</code>. <a href="' + esc(cfg.createPageUrl) + '">Switch to Create New</a></p>';
			}
		} else {
			html += '<div class="jixo-alert is-info" style="margin:0;"><p>Previewing live demo mode. Connect a free Jixo account to publish widgets to your WordPress site.</p>' +
				(cfg.canManage ? '<p style="margin-top:8px;"><a class="jixo-btn jixo-btn-primary" href="' + esc(cfg.connectPageUrl) + '">Connect Free Jixo Account</a></p>' : '') +
			'</div>';
		}

		html += '</aside>';

		// Dark Interactive Live Preview Stage
		html += '<section class="jixo-studio-stage">' +
			'<div class="jixo-stage-bar">' +
				'<div class="jixo-pill-grid">' +
					['free', 'pro', 'premium'].map(function (t) {
						return '<button type="button" class="jixo-pill-btn' + (state.previewPlan === t ? ' is-active' : '') + '" data-pplan="' + t + '">' + esc(t.charAt(0).toUpperCase() + t.slice(1)) + ' Preview</button>';
					}).join('') +
				'</div>' +
				'<div class="jixo-pill-grid">' +
					'<button type="button" class="jixo-pill-btn' + (state.previewViewport === '100%' ? ' is-active' : '') + '" data-vp="100%">Desktop</button>' +
					'<button type="button" class="jixo-pill-btn' + (state.previewViewport === '768px' ? ' is-active' : '') + '" data-vp="768px">Tablet</button>' +
					'<button type="button" class="jixo-pill-btn' + (state.previewViewport === '390px' ? ' is-active' : '') + '" data-vp="390px">Mobile</button>' +
				'</div>' +
			'</div>' +
			'<div class="jixo-stage-frame-wrap">' +
				'<iframe id="jixoStudioPreviewIframe" class="jixo-stage-iframe" style="max-width:' + esc(state.previewViewport) + ';" src="' + esc(buildPreviewUrl()) + '" title="Jixo Widget Preview"></iframe>' +
			'</div>' +
			'<p style="margin:10px 0 0;font-size:11.5px;color:#94a3b8;text-align:center;">Non-billable editor preview · Does not count toward monthly impressions.</p>' +
		'</section>';

		html += '</div>';
		html += renderUpgradeModalHtml();

		studioRoot.innerHTML = html;
		bindStudioEvents();
	}

	function runSearch(q) {
		if (searchAbort) searchAbort.abort();
		if (!q || q.trim().length < 2) {
			state.searchResults = null;
			state.searching = false;
			renderStudio();
			return;
		}
		state.searching = true;
		searchAbort = new AbortController();
		apiFetch('search?sport=' + encodeURIComponent(state.sport) + '&widgetType=' + encodeURIComponent(state.widgetType) + '&q=' + encodeURIComponent(q.trim()), {
			signal: searchAbort.signal,
		})
			.then(function (data) {
				state.searching = false;
				state.searchResults = data;
				renderStudio();
				var inp = document.getElementById('jixoStudioSearch');
				if (inp) { inp.focus(); inp.setSelectionRange(inp.value.length, inp.value.length); }
			})
			.catch(function (err) {
				if (err && err.name === 'AbortError') return;
				state.searching = false;
				renderStudio();
			});
	}

	function publishWidget() {
		if (state.publishing) return;
		state.publishing = true;
		renderStudio();

		var body = {
			name: state.name,
			selectedSummaryTitle: state.selectedSummaryTitle,
			sport: state.sport,
			widgetType: state.widgetType,
			theme: state.theme,
			colorway: state.colorway,
			contentSelectionMode: state.contentSelectionMode,
			combatEventSlug: state.combatEventSlug || null,
			rafBoutId: state.rafBoutId || null,
			combatDefaultDivision: state.combatDefaultDivision || null,
			followAthleteSlug: state.followAthleteSlug || null,
			followAthleteName: state.followAthleteName || null,
			showCurrentOdds: state.showCurrentOdds,
			showPredictions: state.showPredictions,
			multiPromoRail: state.multiPromoCombined ? { promotions: ['ufc', 'raf'] } : null,
		};

		var isEdit = Boolean(state.editWidgetId);
		var path = isEdit ? ('widgets/' + encodeURIComponent(state.editWidgetId)) : 'widgets';
		var method = isEdit ? 'PATCH' : 'POST';
		var headers = isEdit ? {} : { 'Idempotency-Key': 'wp_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8) };

		apiFetch(path, { method: method, body: body, headers: headers })
			.then(function (res) {
				state.publishing = false;
				state.lastPublished = res.widget || res;
				state.upgradeModal = null;
				renderStudio();
			})
			.catch(function (err) {
				state.publishing = false;
				if (err && (err.status === 403 || err.code === 'upgrade_required' || err.code === 'limit_reached')) {
					state.upgradeModal = {
						title: err.code === 'limit_reached' ? 'Plan Limit Reached' : 'Upgrade Required',
						error: err.message,
						preflight: err.data && err.data.preflight ? err.data.preflight : null,
					};
				} else {
					window.alert(err.message || 'Failed to publish widget.');
				}
				renderStudio();
			});
	}

	function bindStudioEvents() {
		studioRoot.querySelectorAll('[data-sport]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var sp = btn.getAttribute('data-sport');
				if (!sp || sp === state.sport) return;
				state.sport = sp;
				state.widgetType = sp === 'raf' ? 'raf-match-center' : 'ufc-match-center';
				state.searchQuery = '';
				state.searchResults = null;
				state.combatEventSlug = '';
				state.rafBoutId = '';
				state.selectedSummaryTitle = '';
				renderStudio();
			});
		});

		studioRoot.querySelectorAll('[data-wtype]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				state.widgetType = btn.getAttribute('data-wtype') || state.widgetType;
				renderStudio();
			});
		});

		studioRoot.querySelectorAll('[data-theme]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				state.theme = btn.getAttribute('data-theme') || 'dark';
				renderStudio();
			});
		});

		studioRoot.querySelectorAll('[data-colorway]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				state.colorway = btn.getAttribute('data-colorway') || 'midnight_blue';
				renderStudio();
			});
		});

		studioRoot.querySelectorAll('[data-pplan]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				state.previewPlan = btn.getAttribute('data-pplan') || 'free';
				renderStudio();
			});
		});

		studioRoot.querySelectorAll('[data-vp]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				state.previewViewport = btn.getAttribute('data-vp') || '100%';
				renderStudio();
			});
		});

		var searchInput = document.getElementById('jixoStudioSearch');
		if (searchInput) {
			searchInput.addEventListener('input', function () {
				state.searchQuery = searchInput.value;
				clearTimeout(searchTimer);
				searchTimer = setTimeout(function () { runSearch(state.searchQuery); }, 240);
			});
		}

		var nameInput = document.getElementById('jixoWidgetName');
		if (nameInput) {
			nameInput.addEventListener('input', function () { state.name = nameInput.value; });
		}

		var clrBtn = document.getElementById('jixoClearSelection');
		if (clrBtn) {
			clrBtn.addEventListener('click', function () {
				state.contentSelectionMode = 'automatic';
				state.combatEventSlug = '';
				state.rafBoutId = '';
				state.combatDefaultDivision = '';
				state.followAthleteSlug = '';
				state.followAthleteName = '';
				state.selectedSummaryTitle = '';
				renderStudio();
			});
		}

		studioRoot.querySelectorAll('.jixo-search-item').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var cat = btn.getAttribute('data-s-cat');
				var idx = Number(btn.getAttribute('data-s-idx') || 0);
				var grp = (state.searchResults && state.searchResults.groups || []).find(function (g) { return g.category === cat; });
				var item = grp && grp.items ? grp.items[idx] : null;
				if (!item) return;

				if (cat === 'athletes') {
					state.contentSelectionMode = 'follow_athlete';
					state.followAthleteSlug = item.athleteSlug || '';
					state.followAthleteName = item.title || '';
					state.selectedSummaryTitle = item.title || '';
				} else if (cat === 'divisions') {
					state.contentSelectionMode = 'specific';
					state.combatDefaultDivision = item.divisionSlug || item.title || '';
					state.selectedSummaryTitle = item.title || '';
				} else {
					state.contentSelectionMode = 'specific';
					state.combatEventSlug = item.eventSlug || '';
					state.rafBoutId = item.boutId || '';
					state.selectedSummaryTitle = item.title || '';
				}
				state.searchResults = null;
				state.searchQuery = '';
				renderStudio();
			});
		});

		var oddsCb = document.getElementById('jixoOptOdds');
		if (oddsCb) oddsCb.addEventListener('change', function () { state.showCurrentOdds = oddsCb.checked; });
		var predCb = document.getElementById('jixoOptPred');
		if (predCb) predCb.addEventListener('change', function () { state.showPredictions = predCb.checked; });
		var multiCb = document.getElementById('jixoOptMulti');
		if (multiCb) multiCb.addEventListener('change', function () { state.multiPromoCombined = multiCb.checked; renderStudio(); });

		var pubBtn = document.getElementById('jixoPublishBtn');
		if (pubBtn) pubBtn.addEventListener('click', publishWidget);

		var closeModalBtn = document.getElementById('jixoCloseModalBtn');
		if (closeModalBtn) closeModalBtn.addEventListener('click', function () { state.upgradeModal = null; renderStudio(); });

		var switchFreeBtn = document.getElementById('jixoSwitchFreeBtn');
		if (switchFreeBtn) {
			switchFreeBtn.addEventListener('click', function () {
				state.colorway = 'midnight_blue';
				state.showCurrentOdds = false;
				state.showPredictions = false;
				state.multiPromoCombined = false;
				state.previewPlan = 'free';
				state.upgradeModal = null;
				renderStudio();
			});
		}
	}

	// Listen for preview iframe auto-height inside the studio stage
	window.addEventListener('message', function (ev) {
		var frame = document.getElementById('jixoStudioPreviewIframe');
		if (!frame || ev.source !== frame.contentWindow || !ev.data || typeof ev.data !== 'object') return;
		var h = Number(ev.data.height || ev.data.contentHeight || 0);
		if (Number.isFinite(h) && h >= 220 && h <= 1600) {
			frame.style.height = Math.ceil(h) + 'px';
		}
	});

	// Bootstrap Studio: fetch catalog, status, non-billable preview token, and (if editing) existing widget
	Promise.all([
		apiFetch('catalog'),
		apiFetch('status'),
		apiFetch('preview-token', { method: 'POST' }),
		state.editWidgetId ? apiFetch('widgets?refresh=1') : Promise.resolve(null),
	])
		.then(function (results) {
			state.catalog = results[0];
			state.status = results[1];
			if (state.status && state.status.planTier) {
				state.previewPlan = state.status.planTier;
			}
			if (results[2] && results[2].token) {
				state.previewToken = results[2].token;
				if (results[2].previewBaseUrl) state.previewBaseUrl = results[2].previewBaseUrl;
			}
			if (state.editWidgetId && results[3] && Array.isArray(results[3].widgets)) {
				var found = results[3].widgets.find(function (w) { return w.widgetId === state.editWidgetId; });
				if (found) {
					state.sport = found.sport || state.sport;
					state.widgetType = found.widgetType || state.widgetType;
					state.name = found.name || '';
					state.theme = found.theme || 'dark';
					state.colorway = found.colorway || 'midnight_blue';
					state.contentSelectionMode = found.contentSelectionMode || 'automatic';
					state.combatEventSlug = found.combatEventSlug || '';
					state.rafBoutId = found.rafBoutId || '';
					state.combatDefaultDivision = found.combatDefaultDivision || '';
					state.followAthleteSlug = found.followAthleteSlug || '';
					state.followAthleteName = found.followAthleteName || '';
					state.showCurrentOdds = Boolean(found.showCurrentOdds);
					state.showPredictions = Boolean(found.showPredictions);
				}
			}
			renderStudio();
		})
		.catch(function (err) {
			studioRoot.innerHTML = '<div class="jixo-alert is-error"><p>' + esc(err.message || 'Unable to initialize Jixo Widget Studio.') + '</p></div>';
		});
})();
