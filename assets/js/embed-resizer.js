/**
 * Jixo Sports Widgets — Validated Cross-Origin Iframe Auto-Resizer & Host Matchup Overlay
 *
 * Security:
 *  - Validates `event.origin` strictly against trusted Jixo origins.
 *  - Matches `event.source` strictly against the exact sending `iframe.contentWindow`.
 *  - Clamps height within safe bounds (`minHeight`..`maxHeight`).
 *  - Supports unlimited independent widgets on the same WordPress article or page.
 *  - Zero external dependencies; safe with WordPress caching/minification plugins.
 */
(function () {
	'use strict';

	if (window.__jixoSwResizerInitialized) {
		return;
	}
	window.__jixoSwResizerInitialized = true;

	var cfg = window.jixoSwResizerConfig || {};
	var trustedList = Array.isArray(cfg.trustedOrigins)
		? cfg.trustedOrigins
		: ['https://app.jixo.bot', 'https://jixo.bot'];
	var minHeight = typeof cfg.minHeight === 'number' ? cfg.minHeight : 180;
	var maxHeight = typeof cfg.maxHeight === 'number' ? cfg.maxHeight : 2600;

	var trustedSet = {};
	for (var i = 0; i < trustedList.length; i++) {
		try {
			var u = new URL(String(trustedList[i]));
			trustedSet[u.origin] = true;
		} catch (e) {
			// Skip malformed entry.
		}
	}

	function isTrustedOrigin(origin) {
		return Boolean(origin && trustedSet[origin]);
	}

	function findSourceIframe(sourceWin, widgetId) {
		var frames = document.querySelectorAll('iframe.jixo-sw-iframe, iframe[data-jixo-widget]');
		for (var idx = 0; idx < frames.length; idx++) {
			if (frames[idx].contentWindow === sourceWin) {
				return frames[idx];
			}
		}
		if (widgetId) {
			var byId = document.querySelector('iframe[data-jixo-widget="' + String(widgetId).replace(/"/g, '') + '"]');
			if (byId && (!sourceWin || byId.contentWindow === sourceWin)) {
				return byId;
			}
		}
		return null;
	}

	var activeModal = null;
	var prevOverflow = '';

	function closeMatchupModal() {
		if (!activeModal) {
			return;
		}
		if (activeModal.parentNode) {
			activeModal.parentNode.removeChild(activeModal);
		}
		activeModal = null;
		document.body.style.overflow = prevOverflow;
	}

	function openMatchupModal(popupUrl, origin) {
		if (!popupUrl || !isTrustedOrigin(origin)) {
			return;
		}
		var safeUrl;
		try {
			var parsed = new URL(String(popupUrl), origin);
			if (!isTrustedOrigin(parsed.origin)) {
				return;
			}
			safeUrl = parsed.toString();
		} catch (e) {
			return;
		}

		closeMatchupModal();
		prevOverflow = document.body.style.overflow;
		document.body.style.overflow = 'hidden';

		var backdrop = document.createElement('div');
		backdrop.className = 'jixo-sw-modal-backdrop';
		backdrop.setAttribute('role', 'dialog');
		backdrop.setAttribute('aria-modal', 'true');

		var card = document.createElement('div');
		card.className = 'jixo-sw-modal-card';

		var closeBtn = document.createElement('button');
		closeBtn.type = 'button';
		closeBtn.className = 'jixo-sw-modal-close';
		closeBtn.setAttribute('aria-label', 'Close matchup details');
		closeBtn.textContent = '\u00D7';
		closeBtn.addEventListener('click', closeMatchupModal);

		var frame = document.createElement('iframe');
		frame.className = 'jixo-sw-iframe';
		frame.src = safeUrl;
		frame.style.width = '100%';
		frame.style.height = '580px';
		frame.style.maxHeight = '90dvh';
		frame.style.borderRadius = '22px';
		frame.setAttribute('data-jixo-modal-frame', '1');
		frame.setAttribute('title', 'Jixo Matchup Details');

		card.appendChild(closeBtn);
		card.appendChild(frame);
		backdrop.appendChild(card);

		backdrop.addEventListener('click', function (ev) {
			if (ev.target === backdrop) {
				closeMatchupModal();
			}
		});

		document.body.appendChild(backdrop);
		activeModal = backdrop;
	}

	window.addEventListener('keydown', function (ev) {
		if (ev.key === 'Escape' && activeModal) {
			closeMatchupModal();
		}
	});

	window.addEventListener('message', function (ev) {
		if (!isTrustedOrigin(ev.origin)) {
			return;
		}
		var data = ev.data;
		if (!data || typeof data !== 'object') {
			return;
		}

		// Handle Jixo Smart Event Rail host-level matchup modal open/close
		if (data.type === 'jixo:matchup:open' && typeof data.url === 'string') {
			openMatchupModal(data.url, ev.origin);
			return;
		}
		if (data.type === 'jixo:matchup:close') {
			closeMatchupModal();
			return;
		}

		// Validate resize message structure
		var isResize =
			data.type === 'jixo:resize' ||
			data.type === 'jixo-widget-resize' ||
			data.type === 'jixo:widget:resize' ||
			data.type === 'jixo_resize';
		if (!isResize) {
			return;
		}

		var rawH = Number(data.height || data.contentHeight || 0);
		if (!Number.isFinite(rawH) || rawH <= 0) {
			return;
		}
		var clamped = Math.max(minHeight, Math.min(maxHeight, Math.ceil(rawH)));

		// Check modal iframe first
		if (activeModal) {
			var modalFrame = activeModal.querySelector('iframe[data-jixo-modal-frame="1"]');
			if (modalFrame && modalFrame.contentWindow === ev.source) {
				modalFrame.style.height = Math.min(clamped, Math.floor(window.innerHeight * 0.9)) + 'px';
				return;
			}
		}

		var target = findSourceIframe(ev.source, data.widgetId || data.id);
		if (!target) {
			return;
		}
		if (target.getAttribute('data-jixo-auto-height') === 'false') {
			return;
		}

		target.style.height = clamped + 'px';
		target.setAttribute('height', String(clamped));
	});
})();
