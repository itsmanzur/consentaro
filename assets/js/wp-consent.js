/**
 * Mirrors the visitor's Consentaro choice into the WP Consent API.
 * Category mapping matches WPConsentAPI::mapStates() in PHP.
 */
(function () {
	'use strict';
	var page = window.consentaroWPConsent || {};

	function map(states) {
		function value(ok) {
			return ok ? 'allow' : 'deny';
		}
		function granted(type) {
			return states[type] === 'granted';
		}
		var analytics = value(granted('analytics_storage'));
		return {
			functional: 'allow',
			preferences: value(granted('personalization_storage')),
			statistics: analytics,
			'statistics-anonymous': analytics,
			marketing: value(
				granted('ad_storage') && granted('ad_user_data') && granted('ad_personalization')
			),
		};
	}

	// onlyWithdraw: touch just the categories the API currently reports as allowed.
	function apply(categories, onlyWithdraw) {
		if (typeof window.wp_set_consent !== 'function') return;
		Object.keys(categories || {}).forEach(function (category) {
			var value = categories[category];
			if (
				onlyWithdraw &&
				value === 'deny' &&
				!(typeof window.wp_has_consent === 'function' && window.wp_has_consent(category))
			) {
				return;
			}
			window.wp_set_consent(category, value);
		});
	}

	// Fired by banner.js as soon as a choice is saved (before any reload).
	document.addEventListener('consentaro:decided', function (e) {
		apply(map(e.detail || {}), false);
	});

	// A shared (cached) page: banner.js found out that this visitor still has to choose ...
	document.addEventListener('consentaro:undecided', function () {
		apply(page.categories, true);
	});
	// ... or needs no banner, so compatible plugins are not held back either.
	document.addEventListener('consentaro:open', function () {
		window.wp_consent_type = 'optout';
		document.dispatchEvent(new CustomEvent('wp_consent_type_defined'));
	});

	function onLoad() {
		if (page.mode === 'sync') {
			apply(page.categories, false);
		} else if (page.mode === 'reset') {
			apply(page.categories, true);
		}
	}

	// After DOMContentLoaded every footer script, including the API's, has run.
	if (document.readyState === 'complete') {
		onLoad();
	} else {
		document.addEventListener('DOMContentLoaded', onLoad);
	}
})();
