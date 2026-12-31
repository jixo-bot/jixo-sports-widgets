/**
 * Jixo Sports Widget — Native Gutenberg Block (Zero-Build Vanilla WP Block API v3)
 *
 * Supports:
 *  - Dynamic UFC & RAF catalog (7 widgets each, Match Center featured)
 *  - Debounced, cancellable Athlete / Matchup / Event search with headshots
 *  - Non-billable live widget preview inside the Gutenberg canvas
 *  - Independent widget publishing (never overwrites existing widgets accidentally)
 *  - Duplicate block detection ("Reuse Existing Widget" vs "Create Independent Copy")
 *  - Server-authoritative upgrade / Switch-to-Free workflow
 */
(function (wp) {
	'use strict';

	if (!wp || !wp.blocks || !wp.element || !wp.blockEditor || !wp.components) {
		return;
	}

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useRef = wp.element.useRef;
	var __ = wp.i18n ? wp.i18n.__ : function (s) { return s; };
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var TextControl = wp.components.TextControl;
	var ToggleControl = wp.components.ToggleControl;
	var Button = wp.components.Button;
	var Notice = wp.components.Notice;
	var Spinner = wp.components.Spinner;
	var useSelect = wp.data && wp.data.useSelect ? wp.data.useSelect : null;

	var editorCfg = window.jixoSwEditorData || {};

	function jixoRest(path, opts) {
		opts = opts || {};
		var headers = Object.assign(
			{ 'X-WP-Nonce': editorCfg.nonce || '', 'Accept': 'application/json' },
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
		return fetch((editorCfg.restRoot || '/wp-json/jixo/v1/') + path.replace(/^\/+/, ''), init).then(function (res) {
			return res.json().catch(function () { return {}; }).then(function (json) {
				if (!res.ok) {
					var err = new Error(json.message || json.error || 'Jixo API error');
					err.status = res.status;
					err.code = json.code || (json.data && json.data.code) || 'error';
					err.data = json.data || json;
					throw err;
				}
				return json;
			});
		});
	}

	function JixoBlockEdit(props) {
		var attrs = props.attributes;
		var setAttributes = props.setAttributes;
		var clientId = props.clientId;
		var blockProps = useBlockProps({ className: 'jixo-sw-gutenberg-block' });

		var catalogState = useState(null);
		var catalog = catalogState[0];
		var setCatalog = catalogState[1];

		var savedState = useState([]);
		var savedWidgets = savedState[0];
		var setSavedWidgets = savedState[1];

		var previewState = useState({ token: '', baseUrl: (editorCfg.apiOrigin || 'https://app.jixo.bot') + '/widgets/playground-preview' });
		var preview = previewState[0];
		var setPreview = previewState[1];

		var planState = useState('free');
		var previewPlan = planState[0];
		var setPreviewPlan = planState[1];

		var searchQState = useState('');
		var searchQ = searchQState[0];
		var setSearchQ = searchQState[1];

		var searchResState = useState(null);
		var searchRes = searchResState[0];
		var setSearchRes = searchResState[1];

		var searchingState = useState(false);
		var searching = searchingState[0];
		var setSearching = searchingState[1];

		var savingState = useState(false);
		var saving = savingState[0];
		var setSaving = savingState[1];

		var feedbackState = useState(null);
		var feedback = feedbackState[0];
		var setFeedback = feedbackState[1];

		var abortRef = useRef(null);
		var debounceRef = useRef(null);

		// Detect whether another block in the same post shares this widgetId (e.g. after Duplicate Block).
		var isDuplicateWidgetId = useSelect
			? useSelect(
					function (select) {
						if (!attrs.widgetId) return false;
						var editor = select('core/block-editor');
						if (!editor || !editor.getBlocks) return false;
						var count = 0;
						function walk(blocks) {
							for (var i = 0; i < blocks.length; i++) {
								if (blocks[i].name === 'jixo/sports-widget' && blocks[i].attributes && blocks[i].attributes.widgetId === attrs.widgetId) {
									count++;
								}
								if (blocks[i].innerBlocks && blocks[i].innerBlocks.length) {
									walk(blocks[i].innerBlocks);
								}
							}
						}
						walk(editor.getBlocks());
						return count > 1 && !attrs.reuseConfirmed;
					},
					[attrs.widgetId, attrs.reuseConfirmed, clientId]
			  )
			: false;

		useEffect(function () {
			Promise.all([
				jixoRest('catalog').catch(function () { return null; }),
				jixoRest('status').catch(function () { return null; }),
				jixoRest('preview-token', { method: 'POST' }).catch(function () { return null; }),
				editorCfg.connected ? jixoRest('widgets').catch(function () { return null; }) : Promise.resolve(null),
			]).then(function (res) {
				if (res[0]) setCatalog(res[0]);
				if (res[1] && res[1].planTier) setPreviewPlan(res[1].planTier);
				if (res[2] && res[2].token) {
					setPreview({
						token: res[2].token,
						baseUrl: res[2].previewBaseUrl || preview.baseUrl,
					});
				}
				if (res[3] && Array.isArray(res[3].widgets)) {
					setSavedWidgets(res[3].widgets);
				}
			});
		}, []);

		function triggerSearch(q) {
			setSearchQ(q);
			if (debounceRef.current) clearTimeout(debounceRef.current);
			if (abortRef.current) abortRef.current.abort();
			if (!q || q.trim().length < 2) {
				setSearchRes(null);
				setSearching(false);
				return;
			}
			debounceRef.current = setTimeout(function () {
				setSearching(true);
				var ctrl = new AbortController();
				abortRef.current = ctrl;
				jixoRest(
					'search?sport=' + encodeURIComponent(attrs.sport || 'ufc') + '&widgetType=' + encodeURIComponent(attrs.widgetType || '') + '&q=' + encodeURIComponent(q.trim()),
					{ signal: ctrl.signal }
				)
					.then(function (data) {
						setSearching(false);
						setSearchRes(data);
					})
					.catch(function (err) {
						if (err && err.name === 'AbortError') return;
						setSearching(false);
					});
			}, 250);
		}

		function applySearchItem(cat, item) {
			if (cat === 'athletes') {
				setAttributes({
					contentSelectionMode: 'follow_athlete',
					followAthleteSlug: item.athleteSlug || '',
					followAthleteName: item.title || '',
					selectedSummaryTitle: item.title || '',
				});
			} else if (cat === 'divisions') {
				setAttributes({
					contentSelectionMode: 'specific',
					combatDefaultDivision: item.divisionSlug || item.title || '',
					selectedSummaryTitle: item.title || '',
				});
			} else {
				setAttributes({
					contentSelectionMode: 'specific',
					combatEventSlug: item.eventSlug || '',
					rafBoutId: item.boutId || '',
					selectedSummaryTitle: item.title || '',
				});
			}
			setSearchQ('');
			setSearchRes(null);
		}

		function publishOrUpdate(mode) {
			setSaving(true);
			setFeedback(null);
			var isUpdate = mode === 'update' && Boolean(attrs.widgetId);
			var body = {
				name: attrs.widgetName || '',
				selectedSummaryTitle: attrs.selectedSummaryTitle || '',
				sport: attrs.sport || 'ufc',
				widgetType: attrs.widgetType || 'ufc-match-center',
				theme: attrs.theme || 'dark',
				colorway: attrs.colorway || 'midnight_blue',
				contentSelectionMode: attrs.contentSelectionMode || 'automatic',
				combatEventSlug: attrs.combatEventSlug || null,
				rafBoutId: attrs.rafBoutId || null,
				combatDefaultDivision: attrs.combatDefaultDivision || null,
				followAthleteSlug: attrs.followAthleteSlug || null,
				followAthleteName: attrs.followAthleteName || null,
				showCurrentOdds: Boolean(attrs.showCurrentOdds),
				showPredictions: Boolean(attrs.showPredictions),
				multiPromoRail: attrs.multiPromoCombined ? { promotions: ['ufc', 'raf'] } : null,
			};

			var path = isUpdate ? ('widgets/' + encodeURIComponent(attrs.widgetId)) : 'widgets';
			var method = isUpdate ? 'PATCH' : 'POST';
			var headers = isUpdate ? {} : { 'Idempotency-Key': 'gb_' + clientId + '_' + Date.now() };

			jixoRest(path, { method: method, body: body, headers: headers })
				.then(function (res) {
					setSaving(false);
					var w = res.widget || {};
					setAttributes({
						widgetId: w.widgetId || attrs.widgetId,
						widgetName: w.name || attrs.widgetName,
						height: w.defaultHeight || attrs.height || 520,
						reuseConfirmed: false,
					});
					setFeedback({
						status: 'success',
						message: isUpdate
							? __('Updated Jixo widget ', 'jixo-sports-widgets') + (w.widgetId || attrs.widgetId)
							: __('Published new independent widget ', 'jixo-sports-widgets') + (w.widgetId || ''),
					});
					return jixoRest('widgets?refresh=1').then(function (listRes) {
						if (listRes && Array.isArray(listRes.widgets)) setSavedWidgets(listRes.widgets);
					});
				})
				.catch(function (err) {
					setSaving(false);
					setFeedback({
						status: 'error',
						message: err.message || __('Unable to publish widget.', 'jixo-sports-widgets'),
						code: err.code,
						preflight: err.data && err.data.preflight ? err.data.preflight : null,
					});
				});
		}

		function switchToFreeConfig() {
			setAttributes({
				colorway: 'midnight_blue',
				showCurrentOdds: false,
				showPredictions: false,
				multiPromoCombined: false,
			});
			setPreviewPlan('free');
			setFeedback(null);
		}

		var sportsList = (catalog && catalog.sports) || [
			{ id: 'ufc', name: 'UFC', available: true },
			{ id: 'raf', name: 'RAF', available: true },
		];
		var widgetsForSport = (catalog && catalog.bySport && catalog.bySport[attrs.sport]) || [
			{ id: attrs.sport === 'raf' ? 'raf-match-center' : 'ufc-match-center', name: 'Match Center ★' },
		];
		var colorwayOptions = ((catalog && catalog.colorways) || [{ id: 'midnight_blue', label: 'Midnight Blue', minPlan: 'free' }]).map(function (c) {
			return { label: c.label + (c.minPlan !== 'free' ? ' (' + c.minPlan + ')' : ''), value: c.id };
		});

		var previewUrlObj = new URL(preview.baseUrl);
		previewUrlObj.searchParams.set('sport', attrs.sport || 'ufc');
		previewUrlObj.searchParams.set('preset', attrs.widgetType || 'ufc-match-center');
		previewUrlObj.searchParams.set('plan', previewPlan);
		previewUrlObj.searchParams.set('appearance', attrs.theme || 'dark');
		previewUrlObj.searchParams.set('colorway', attrs.colorway || 'midnight_blue');
		if (attrs.combatEventSlug) previewUrlObj.searchParams.set('event', attrs.combatEventSlug);
		if (attrs.rafBoutId) previewUrlObj.searchParams.set('bout', attrs.rafBoutId);
		if (attrs.combatDefaultDivision) previewUrlObj.searchParams.set('division', attrs.combatDefaultDivision);
		if (attrs.multiPromoCombined && String(attrs.widgetType || '').indexOf('rail') !== -1) {
			previewUrlObj.searchParams.set('promos', 'ufc,raf');
		}
		if (preview.token) previewUrlObj.searchParams.set('pt', preview.token);

		var inspector = el(
			InspectorControls,
			null,
			el(
				PanelBody,
				{ title: __('Sport & Widget Type', 'jixo-sports-widgets'), initialOpen: true },
				el(SelectControl, {
					label: __('Sport', 'jixo-sports-widgets'),
					value: attrs.sport || 'ufc',
					options: sportsList.map(function (s) {
						return {
							label: s.name + (s.available ? '' : ' (Coming Soon)'),
							value: s.id,
							disabled: !s.available,
						};
					}),
					onChange: function (val) {
						setAttributes({
							sport: val,
							widgetType: val === 'raf' ? 'raf-match-center' : 'ufc-match-center',
							combatEventSlug: '',
							rafBoutId: '',
							selectedSummaryTitle: '',
						});
					},
				}),
				el(SelectControl, {
					label: __('Widget Type', 'jixo-sports-widgets'),
					value: attrs.widgetType || 'ufc-match-center',
					options: widgetsForSport.map(function (w) {
						return {
							label: w.name + (w.featured ? ' ★ (All-in-One)' : ''),
							value: w.id,
						};
					}),
					onChange: function (val) {
						setAttributes({ widgetType: val });
					},
				}),
				el(SelectControl, {
					label: __('Or Reuse Saved Widget', 'jixo-sports-widgets'),
					value: attrs.widgetId || '',
					options: [{ label: __('— Create / Configure New —', 'jixo-sports-widgets'), value: '' }].concat(
						savedWidgets.map(function (sw) {
							return { label: sw.name + ' (' + sw.widgetId + ')', value: sw.widgetId };
						})
					),
					onChange: function (val) {
						var found = savedWidgets.find(function (w) { return w.widgetId === val; });
						if (found) {
							setAttributes({
								widgetId: found.widgetId,
								widgetName: found.name,
								sport: found.sport,
								widgetType: found.widgetType,
								theme: found.theme || 'dark',
								colorway: found.colorway || 'midnight_blue',
								height: found.defaultHeight || 520,
								reuseConfirmed: true,
							});
						} else {
							setAttributes({ widgetId: '', reuseConfirmed: false });
						}
					},
				})
			),
			el(
				PanelBody,
				{ title: __('Content & Athlete Search', 'jixo-sports-widgets'), initialOpen: true },
				el(SelectControl, {
					label: __('Content Mode', 'jixo-sports-widgets'),
					value: attrs.contentSelectionMode || 'automatic',
					options: [
						{ label: __('Automatic (Next / Active)', 'jixo-sports-widgets'), value: 'automatic' },
						{ label: __('Specific Matchup / Event', 'jixo-sports-widgets'), value: 'specific' },
						{ label: __('Follow Athlete', 'jixo-sports-widgets'), value: 'follow_athlete' },
					],
					onChange: function (val) { setAttributes({ contentSelectionMode: val }); },
				}),
				el(TextControl, {
					label: __('Search Fighters, Wrestlers, Matchups & Events', 'jixo-sports-widgets'),
					value: searchQ,
					placeholder: attrs.sport === 'raf' ? 'e.g. Arman Tsarukyan, RAF 17…' : 'e.g. Alex Pereira, UFC 331…',
					onChange: triggerSearch,
				}),
				searching ? el(Spinner) : null,
				searchRes && Array.isArray(searchRes.groups) && searchRes.groups.length > 0
					? el(
							'div',
							{ style: { maxHeight: '220px', overflowY: 'auto', border: '1px solid #cbd5e1', borderRadius: '8px', marginBottom: '12px' } },
							searchRes.groups.map(function (g) {
								return el(
									'div',
									{ key: g.category },
									el('div', { style: { fontSize: '10px', fontWeight: 700, padding: '5px 8px', background: '#f1f5f9', textTransform: 'uppercase' } }, g.label),
									(g.items || []).slice(0, 4).map(function (it, idx) {
										return el(
											'button',
											{
												key: g.category + '_' + idx,
												type: 'button',
												onClick: function () { applySearchItem(g.category, it); },
												style: {
													display: 'flex', alignItems: 'center', gap: '8px', width: '100%', padding: '6px 8px',
													border: 0, borderBottom: '1px solid #e2e8f0', background: '#fff', cursor: 'pointer', textAlign: 'left',
												},
											},
											it.headshotUrl
												? el('img', { src: it.headshotUrl, alt: '', referrerPolicy: 'no-referrer', style: { width: '26px', height: '26px', borderRadius: '99px', objectFit: 'cover', objectPosition: 'top center' } })
												: null,
											el('span', { style: { fontSize: '12px' } }, el('strong', { style: { display: 'block' } }, it.title), el('span', { style: { fontSize: '11px', color: '#64748b' } }, it.subtitle || ''))
										);
									})
								);
							})
					  )
					: null,
				attrs.selectedSummaryTitle
					? el('p', { style: { fontSize: '12px', margin: '0 0 8px' } }, __('Selected: ', 'jixo-sports-widgets'), el('strong', null, attrs.selectedSummaryTitle))
					: null,
				el(TextControl, {
					label: __('Widget Name (optional)', 'jixo-sports-widgets'),
					value: attrs.widgetName || '',
					onChange: function (val) { setAttributes({ widgetName: val }); },
				})
			),
			el(
				PanelBody,
				{ title: __('Appearance & Layout', 'jixo-sports-widgets'), initialOpen: false },
				el(SelectControl, {
					label: __('Theme', 'jixo-sports-widgets'),
					value: attrs.theme || 'dark',
					options: [
						{ label: __('Dark', 'jixo-sports-widgets'), value: 'dark' },
						{ label: __('Light', 'jixo-sports-widgets'), value: 'light' },
					],
					onChange: function (val) { setAttributes({ theme: val }); },
				}),
				el(SelectControl, {
					label: __('Colorway', 'jixo-sports-widgets'),
					value: attrs.colorway || 'midnight_blue',
					options: colorwayOptions,
					onChange: function (val) { setAttributes({ colorway: val }); },
				}),
				el(SelectControl, {
					label: __('Width', 'jixo-sports-widgets'),
					value: attrs.width || '100%',
					options: [
						{ label: __('Responsive Full (100%)', 'jixo-sports-widgets'), value: '100%' },
						{ label: __('Article Card (640px)', 'jixo-sports-widgets'), value: '640px' },
						{ label: __('Compact Matchup (520px)', 'jixo-sports-widgets'), value: '520px' },
						{ label: __('Sidebar (340px)', 'jixo-sports-widgets'), value: '340px' },
					],
					onChange: function (val) { setAttributes({ width: val }); },
				}),
				el(ToggleControl, {
					label: __('Automatic Responsive Height', 'jixo-sports-widgets'),
					checked: attrs.autoResize !== false,
					onChange: function (val) { setAttributes({ autoResize: val }); },
				}),
				el(ToggleControl, {
					label: __('Betting Odds (Premium)', 'jixo-sports-widgets'),
					checked: Boolean(attrs.showCurrentOdds),
					onChange: function (val) { setAttributes({ showCurrentOdds: val }); },
				}),
				el(ToggleControl, {
					label: __('Fan Predictions (Premium)', 'jixo-sports-widgets'),
					checked: Boolean(attrs.showPredictions),
					onChange: function (val) { setAttributes({ showPredictions: val }); },
				})
			)
		);

		return el(
			Fragment,
			null,
			inspector,
			el(
				'div',
				blockProps,
				el(
					'div',
					{
						style: {
							background: '#0b1120',
							color: '#f8fafc',
							borderRadius: '14px',
							border: '1px solid #1e293b',
							padding: '14px',
							fontFamily: '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif',
						},
					},
					el(
						'div',
						{ style: { display: 'flex', flexWrap: 'wrap', justifyContent: 'space-between', alignItems: 'center', gap: '8px', marginBottom: '10px' } },
						el(
							'div',
							null,
							el('strong', { style: { fontSize: '13.5px' } }, 'JIXO · ' + String(attrs.sport || 'ufc').toUpperCase() + ' · ' + (attrs.widgetName || attrs.widgetType)),
							attrs.widgetId
								? el('span', { style: { marginLeft: '8px', fontSize: '11px', padding: '2px 7px', borderRadius: '99px', background: 'rgba(34,197,94,0.2)', color: '#86efac' } }, 'Published: ' + attrs.widgetId)
								: el('span', { style: { marginLeft: '8px', fontSize: '11px', padding: '2px 7px', borderRadius: '99px', background: 'rgba(56,189,248,0.18)', color: '#7dd3fc' } }, 'Editor Preview (Not Yet Published)')
						),
						el(
							'div',
							{ style: { display: 'flex', gap: '6px', flexWrap: 'wrap' } },
							editorCfg.connected
								? el(
										Fragment,
										null,
										!attrs.widgetId
											? el(Button, { variant: 'primary', isBusy: saving, disabled: saving, onClick: function () { publishOrUpdate('create'); } }, __('Publish Widget to Block', 'jixo-sports-widgets'))
											: el(
													Fragment,
													null,
													el(Button, { variant: 'secondary', isBusy: saving, disabled: saving, onClick: function () { publishOrUpdate('update'); } }, __('Save Changes', 'jixo-sports-widgets')),
													el(Button, { variant: 'tertiary', isBusy: saving, disabled: saving, onClick: function () { publishOrUpdate('create'); } }, __('Create Independent Copy', 'jixo-sports-widgets'))
											  )
								  )
								: el(Button, { variant: 'primary', href: editorCfg.connectPageUrl }, __('Connect Free Jixo Account', 'jixo-sports-widgets'))
						)
					),
					isDuplicateWidgetId
						? el(
								Notice,
								{ status: 'warning', isDismissible: false },
								el('p', { style: { margin: '0 0 8px' } }, __('This duplicated block shares widget ', 'jixo-sports-widgets') + attrs.widgetId + __(' with another block in this article.', 'jixo-sports-widgets')),
								el(
									'div',
									{ style: { display: 'flex', gap: '8px' } },
									el(Button, { variant: 'secondary', onClick: function () { setAttributes({ reuseConfirmed: true }); } }, __('Reuse Existing Widget', 'jixo-sports-widgets')),
									el(Button, { variant: 'primary', onClick: function () { publishOrUpdate('create'); } }, __('Create Independent Copy', 'jixo-sports-widgets'))
								)
						  )
						: null,
					feedback
						? el(
								Notice,
								{ status: feedback.status, isDismissible: true, onRemove: function () { setFeedback(null); } },
								el('p', { style: { margin: '0 0 6px' } }, feedback.message),
								feedback.status === 'error' && (feedback.code === 'upgrade_required' || feedback.code === 'limit_reached')
									? el(
											'div',
											{ style: { display: 'flex', gap: '8px', flexWrap: 'wrap' } },
											el(Button, { variant: 'primary', href: editorCfg.billingUrl, target: '_blank' }, __('Upgrade on Jixo.bot', 'jixo-sports-widgets')),
											el(Button, { variant: 'secondary', onClick: switchToFreeConfig }, __('Switch to Free Version', 'jixo-sports-widgets'))
									  )
									: null
						  )
						: null,
					preview.token
						? el('iframe', {
								key: 'jixo-gb-prev-' + preview.token.slice(0, 10),
								src: previewUrlObj.toString(),
								title: 'Jixo Widget Editor Preview',
								style: {
									width: attrs.width || '100%',
									maxWidth: '100%',
									height: (attrs.height || 500) + 'px',
									border: 0,
									borderRadius: '14px',
									display: 'block',
									margin: '0 auto',
									pointerEvents: 'auto',
								},
						  })
						: el(
								'div',
								{
									style: {
										display: 'flex',
										alignItems: 'center',
										justifyContent: 'center',
										gap: '10px',
										height: '260px',
										color: '#94a3b8',
										fontSize: '13px',
									},
								},
								el(Spinner),
								__('Loading live Jixo widget preview…', 'jixo-sports-widgets')
						  ),
					el(
						'div',
						{ style: { marginTop: '8px', fontSize: '11px', color: '#94a3b8', textAlign: 'center' } },
						__('Live editor preview · Non-billable (excluded from monthly impressions).', 'jixo-sports-widgets')
					)
				)
			)
		);
	}

	wp.blocks.registerBlockType('jixo/sports-widget', {
		edit: JixoBlockEdit,
		save: function () {
			return null; // Dynamic PHP render via `render.php`.
		},
	});
})(window.wp);
