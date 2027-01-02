(function () {
	'use strict';
	var cfg = window.consentaroAPI || {};
	var root = document.getElementById('consentaro-banner');
	var modal = document.getElementById('consentaro-banner-modal');
	// The banner is gone once a visitor has chosen, but the modal may still be
	// on the page for a "Cookie settings" link ([consentaro_settings]).
	if (!cfg.url || (!root && !modal)) return;

	var modalCard = modal ? modal.querySelector('.consentaro-banner__modal-card') : null;
	var modalTrigger = null; // Element that opened the modal, to restore focus on close.
	var trapCleanup = null;

	var FOCUSABLE_SELECTOR =
		'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])';

	function focusableElements(container) {
		return Array.prototype.slice
			.call(container.querySelectorAll(FOCUSABLE_SELECTOR))
			.filter(function (el) {
				return !el.disabled && el.offsetParent !== null;
			});
	}

	function trapFocus(container) {
		function handleKeydown(e) {
			if (e.key !== 'Tab') return;
			var items = focusableElements(container);
			if (!items.length) return;
			var first = items[0];
			var last = items[items.length - 1];
			if (e.shiftKey && document.activeElement === first) {
				e.preventDefault();
				last.focus();
			} else if (!e.shiftKey && document.activeElement === last) {
				e.preventDefault();
				first.focus();
			}
		}
		container.addEventListener('keydown', handleKeydown);
		return function () {
			container.removeEventListener('keydown', handleKeydown);
		};
	}

	function clearTrap() {
		if (trapCleanup) {
			trapCleanup();
			trapCleanup = null;
		}
	}

	function openModal(trigger) {
		if (!modal) return;
		modalTrigger = trigger || null;
		modal.classList.add('is-open');
		if (modalCard) {
			var items = focusableElements(modalCard);
			if (items.length) items[0].focus();
			trapCleanup = trapFocus(modalCard);
		}
	}

	function closeModal() {
		if (!modal) return;
		modal.classList.remove('is-open');
		clearTrap();
		if (modalTrigger && typeof modalTrigger.focus === 'function' && document.contains(modalTrigger)) {
			modalTrigger.focus();
		}
		modalTrigger = null;
	}

	// On shared pages the answer is kept for this tab, for an hour at most, so
	// that not every page view has to ask the server.
	var MEMORY = 'consentaro_visitor';

	function remember(who) {
		if (!cfg.shared) return;
		try {
			window.sessionStorage.setItem(
				MEMORY,
				JSON.stringify({ at: Date.now(), who: { stored: !!who.stored, banner: who.banner, consent: who.consent, defaults: who.defaults, nonce: who.nonce || cfg.nonce } })
			);
		} catch (e) {}
	}

	function recall() {
		try {
			var saved = JSON.parse(window.sessionStorage.getItem(MEMORY));
			return saved && Date.now() - saved.at < 3600000 ? saved.who : null;
		} catch (e) {
			return null;
		}
	}

	function gtagUpdate(consent) {
		window.dataLayer = window.dataLayer || [];
		function gtag() {
			window.dataLayer.push(arguments);
		}
		window.gtag = window.gtag || gtag;
		window.gtag('consent', 'update', consent);
	}

	function post(body) {
		return fetch(cfg.url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce || '',
			},
			body: JSON.stringify(body),
		}).then(function (r) {
			if (!r.ok) throw new Error('consentaro-request-failed');
			return r.json();
		});
	}

	function done(data) {
		var consent = (data && data.update) || (data && data.consent) || {};
		remember({ stored: true, consent: consent });
		gtagUpdate(consent);
		// GTM injection itself (if any is pending) is handled by
		// gtm-loader.js's own listener on this same event — it's always
		// enqueued alongside this script whenever GTM has consent to wait
		// for, so it isn't duplicated here too.
		clearTrap();
		if (root && root.parentNode) root.parentNode.removeChild(root);
		root = null;
		// Integrations (WP Consent API) must hear the choice before any reload below.
		document.dispatchEvent(new CustomEvent('consentaro:decided', { detail: consent }));
		// Keep the dialog so a "Cookie settings" link can reopen it later.
		applyStates(consent);
		closeModal();
		// Cookies or scripts that already ran cannot be recalled, so reload after a withdrawal.
		if (withdrew(consent)) {
			window.location.reload();
			return;
		}
		document.dispatchEvent(
			new CustomEvent('consentaro:updated', { detail: consent })
		);
	}

	// Admin preview: show the banner as a visitor would, but never record a
	// decision, set the consent cookie, or fire a consent update.
	function previewDone() {
		clearTrap();
		if (root && root.parentNode) root.parentNode.removeChild(root);
		if (modal && modal.parentNode) modal.parentNode.removeChild(modal);
	}

	var openedStates = {};
	var reopenBtn = document.getElementById('consentaro-reopen');

	// A choice exists now, so the way back to it appears.
	['consentaro:decided', 'consentaro:updated'].forEach(function (name) {
		document.addEventListener(name, function () {
			if (reopenBtn) reopenBtn.hidden = false;
		});
	});

	function boxes() {
		return modal ? modal.querySelectorAll('[data-consentaro-type]') : [];
	}

	// One box can stand for several Consent Mode types (marketing covers three).
	function typesOf(box) {
		return box.getAttribute('data-consentaro-type').split(' ');
	}

	// Tick the boxes to match a { type: 'granted' | 'denied' } map.
	function applyStates(consent) {
		var list = boxes();
		for (var i = 0; i < list.length; i++) {
			list[i].checked = typesOf(list[i]).every(function (type) {
				return consent[type] === 'granted';
			});
		}
	}

	// True when something that was allowed when the dialog opened is now switched off.
	function withdrew(consent) {
		for (var type in openedStates) {
			if (openedStates[type] === 'granted' && consent[type] !== 'granted') return true;
		}
		return false;
	}

	// "Cookie settings" link: load the saved choice, then show the dialog.
	function reopen(trigger) {
		if (!modal) return;
		if (root) {
			openModal(trigger);
			return;
		}
		fetch(cfg.url, { credentials: 'same-origin' })
			.then(function (r) {
				return r.json();
			})
			.then(function (d) {
				openedStates = (d && d.consent) || {};
				applyStates(openedStates);
			})
			.catch(function () {})
			.then(function () {
				openModal(trigger);
			});
	}

	document.addEventListener('click', function (e) {
		var link = e.target.closest && e.target.closest('[data-consentaro-action="reopen"]');
		if (!link) return;
		e.preventDefault();
		reopen(link);
	});

	function onAction(action, trigger) {
		if (action === 'customize') {
			openModal(trigger);
			return;
		}
		if (cfg.preview) {
			previewDone();
			return;
		}
		post({ action: action }).then(done).catch(function () {});
	}

	if (root) root.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-consentaro-action]');
		if (!btn) return;
		e.preventDefault();
		onAction(btn.getAttribute('data-consentaro-action'), btn);
	});

	if (modal) {
		modal.addEventListener('click', function (e) {
			if (e.target === modal || e.target.closest('[data-consentaro-close]')) {
				closeModal();
				return;
			}
			var save = e.target.closest('[data-consentaro-save-custom]');
			if (!save) return;
			e.preventDefault();
			if (cfg.preview) {
				previewDone();
				return;
			}
			var consent = {};
			var list = boxes();
			for (var i = 0; i < list.length; i++) {
				var types = typesOf(list[i]);
				for (var j = 0; j < types.length; j++) {
					consent[types[j]] = list[i].checked ? 'granted' : 'denied';
				}
			}
			consent.functionality_storage = 'granted';
			consent.security_storage = 'granted';
			post({ action: 'custom', consent: consent }).then(done).catch(function () {});
		});

		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && modal.classList.contains('is-open')) {
				closeModal();
			}
		});
	}

	// Only a banner that covers the page takes focus, and it goes to the panel:
	// a focus ring on "Accept" would make one answer stand out.
	function focusPanel() {
		var panel = root && root.getAttribute('role') === 'dialog' && root.querySelector('.consentaro-banner__panel');
		if (
			panel &&
			!cfg.preview &&
			(document.activeElement === document.body || document.activeElement === document.documentElement)
		) {
			panel.setAttribute('tabindex', '-1');
			panel.style.outline = 'none';
			panel.focus();
		}
	}

	// A choice made inside an embed box counts for the next page too.
	document.addEventListener('consentaro:updated', function (e) {
		if (e && e.detail) remember({ stored: true, consent: e.detail });
	});

	/*
	 * A shared page (SharedPage.php) is the same for every visitor, so that a page
	 * cache can keep it: trackers wait and the banner is hidden. Here the server
	 * says who this visitor is.
	 */
	function settle(who) {
		// A cached page can be older than its nonce.
		if (who.nonce) {
			cfg.nonce = who.nonce;
			if (window.consentaroEmbed) window.consentaroEmbed.nonce = who.nonce;
		}
		if (who.stored) {
			done(who);
			return;
		}
		if (who.banner === false) {
			// Reads the dialog, so before it goes.
			if (who.defaults === 'granted') gtagUpdate(everything());
			var links = document.querySelectorAll('#consentaro-banner,#consentaro-banner-modal,#consentaro-reopen,.consentaro-settings-link');
			for (var i = 0; i < links.length; i++) links[i].parentNode.removeChild(links[i]);
			root = modal = null;
			document.dispatchEvent(new CustomEvent('consentaro:open'));
			return;
		}
		if (root) root.hidden = false;
		focusPanel();
		document.dispatchEvent(new CustomEvent('consentaro:undecided'));
	}

	function everything() {
		var all = { functionality_storage: 'granted', security_storage: 'granted' };
		var list = boxes();
		for (var i = 0; i < list.length; i++) {
			typesOf(list[i]).forEach(function (type) {
				all[type] = 'granted';
			});
		}
		return all;
	}

	function start() {
		var known = recall();
		if (known) {
			settle(known);
			return;
		}
		fetch(cfg.url + (cfg.url.indexOf('?') < 0 ? '?' : '&') + 't=' + Date.now(), {
			credentials: 'same-origin',
			cache: 'no-store',
		})
			.then(function (r) {
				if (!r.ok) throw new Error('consentaro-request-failed');
				return r.json();
			})
			.catch(function () {
				return { banner: true }; // Not sure: ask.
			})
			.then(function (who) {
				if (who.stored || who.banner === false) remember(who);
				settle(who);
			});
	}

	if (!cfg.shared) {
		focusPanel();
	} else if (document.readyState === 'complete') {
		start();
	} else {
		// Every deferred listener (trackers, videos, Tag Manager) is there by then.
		document.addEventListener('DOMContentLoaded', start);
	}
})();
