(function () {
	'use strict';

	var cfg = window.consentaroEmbed || {};
	// Same mapping script-unblock.js uses: category -> Consent Mode type.
	var SIGNAL = {
		analytics: 'analytics_storage',
		marketing: 'ad_storage',
		personalization: 'personalization_storage',
	};

	// Swap a placeholder for the original iframe kept in its <template>.
	function load(box) {
		var tpl = box.querySelector('template[data-consentaro-embed-src]');
		if (!tpl || !box.parentNode) return;
		box.parentNode.replaceChild(tpl.content.cloneNode(true), box);
	}

	function loadGranted(consent) {
		var boxes = document.querySelectorAll('[data-consentaro-embed]');
		for (var i = 0; i < boxes.length; i++) {
			var signal = SIGNAL[boxes[i].getAttribute('data-consentaro-category')];
			if (signal && consent && consent[signal] === 'granted') load(boxes[i]);
		}
	}

	function showError(box) {
		var btn = box.querySelector('[data-consentaro-embed-load]');
		if (btn) btn.disabled = false;
		if (box.querySelector('.consentaro-embed__error')) return;
		var p = document.createElement('p');
		p.className = 'consentaro-embed__error';
		p.setAttribute('role', 'alert');
		p.textContent = cfg.error || 'Could not save your choice.';
		var inner = box.querySelector('.consentaro-embed__box');
		(inner || box).appendChild(p);
	}

	function request(method, body) {
		return fetch(cfg.url, {
			method: method,
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce || '' },
			body: body ? JSON.stringify(body) : undefined,
		}).then(function (r) {
			if (!r.ok) throw new Error('consentaro-embed-request-failed');
			return r.json();
		});
	}

	// "Allow ... and load": keep what the visitor already chose, add this one category.
	function allow(box) {
		var signal = SIGNAL[box.getAttribute('data-consentaro-category')];
		var btn = box.querySelector('[data-consentaro-embed-load]');
		if (!signal || !cfg.url) return;
		if (cfg.preview) {
			// Admin preview: show the embed, but never record a choice.
			load(box);
			return;
		}
		if (btn) btn.disabled = true;

		request('GET')
			.then(function (current) {
				var map = {};
				var have = (current && current.consent) || {};
				for (var key in have) map[key] = have[key];
				map[signal] = 'granted';
				map.functionality_storage = 'granted';
				map.security_storage = 'granted';
				return request('POST', { action: 'custom', consent: map });
			})
			.then(function (data) {
				var consent = (data && (data.update || data.consent)) || {};
				window.dataLayer = window.dataLayer || [];
				window.gtag =
					window.gtag ||
					function () {
						window.dataLayer.push(arguments);
					};
				window.gtag('consent', 'update', consent);

				// The choice is made: the cookie banner has nothing left to ask.
				var banner = document.getElementById('consentaro-banner');
				if (banner && banner.parentNode) banner.parentNode.removeChild(banner);

				document.dispatchEvent(new CustomEvent('consentaro:decided', { detail: consent }));
				// Lets the script blocker revive any scripts this choice unlocks.
				document.dispatchEvent(new CustomEvent('consentaro:updated', { detail: consent }));
			})
			.catch(function () {
				showError(box);
			});
	}

	document.addEventListener('click', function (e) {
		var btn = e.target.closest && e.target.closest('[data-consentaro-embed-load]');
		if (!btn) return;
		e.preventDefault();
		var box = btn.closest('[data-consentaro-embed]');
		if (box) allow(box);
	});

	// A choice made in the banner or the preferences dialog loads what it allows.
	document.addEventListener('consentaro:updated', function (e) {
		loadGranted((e && e.detail) || {});
	});

	// This visitor needs no banner (found out by the browser on a cached page).
	document.addEventListener('consentaro:open', function () {
		var boxes = document.querySelectorAll('[data-consentaro-embed]');
		for (var i = 0; i < boxes.length; i++) load(boxes[i]);
	});
})();
