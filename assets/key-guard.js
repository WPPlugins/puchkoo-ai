/*
 * Puchkoo AI — keyboard guard.
 * Printed inline at the very top of <head>, so it runs before the theme's and other plugins' scripts.
 * Key presses made inside the chat widget are handed straight to the widget and hidden from every
 * other script on the page, so theme shortcuts (smooth scrolling, sliders, video players, hotkeys)
 * can't swallow spaces, commas or any other key while a visitor is typing.
 */
(function () {
	'use strict';
	if (window.__aibaGuard) { return; }
	window.__aibaGuard = true;
	function guard(e) {
		var t = e.target;
		// Only step in once the chat widget is running and can handle its own keys.
		if (typeof window.__aibaKey !== 'function' || !t || !t.closest || !t.closest('#aiba-root')) { return; }
		// Stop the event here, before any page script sees it. The browser still types the character.
		e.stopImmediatePropagation();
		window.__aibaKey(e);
	}
	['keydown', 'keypress', 'keyup', 'beforeinput'].forEach(function (type) {
		window.addEventListener(type, guard, true);
	});
})();
