/* Puchkoo AI — settings page */
(function () {
	'use strict';
	var A = window.AIBA_ADMIN;
	if (!A) { return; }
	var T = A.i18n || {};

	function call(action, data) {
		var body = new FormData();
		body.append('action', 'aiba_' + action);
		body.append('nonce', A.nonce);
		Object.keys(data || {}).forEach(function (k) { body.append(k, data[k]); });
		return fetch(A.ajax, { method: 'POST', body: body, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (json) {
				if (!json || !json.success) {
					throw new Error((json && json.data && json.data.message) || 'Request failed');
				}
				return json.data;
			});
	}
	function $(sel, root) { return (root || document).querySelector(sel); }
	function $$(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }
	function fmt(s, n) { return String(s || '').replace(/%(?:\d+\$)?d/, n); }

	/* ---------- unsaved changes ---------- */

	var form = $('#aiba-form');
	var savebar = $('#aiba-savebar');
	var dirty = false;

	function updateSavebar() {
		if (!savebar) { return; }
		var panel = document.body.getAttribute('data-aiba-panel');
		savebar.classList.toggle('is-dirty', dirty);
		// Nothing to save on the overview and the conversations, unless something was changed elsewhere.
		savebar.hidden = !dirty && (panel === 'overview' || panel === 'log');
		var msg = $('.aiba-savebar-msg', savebar);
		if (msg) {
			if (!msg.hasAttribute('data-clean')) { msg.setAttribute('data-clean', msg.textContent); }
			msg.textContent = dirty ? msg.getAttribute('data-dirty') : msg.getAttribute('data-clean');
		}
	}
	function markDirty(e) {
		if (e && e.target && e.target.closest && e.target.closest('[data-nosave]')) { return; }
		if (!dirty) { dirty = true; updateSavebar(); }
	}
	if (form) {
		form.addEventListener('input', markDirty);
		form.addEventListener('change', markDirty);
		form.addEventListener('submit', function () {
			dirty = false;
			var b = $('#submit');
			if (b) { b.classList.add('is-busy'); }
		});
		window.addEventListener('beforeunload', function (e) {
			if (dirty) { e.preventDefault(); e.returnValue = ''; }
		});
	}

	/* ---------- sections ---------- */

	var navItems = $$('.aiba-nav-item');
	var panels = $$('.aiba-panel');
	function showPanel(id, byUser) {
		if (!$('.aiba-panel[data-panel="' + id + '"]')) { id = 'overview'; }
		panels.forEach(function (p) { p.hidden = p.getAttribute('data-panel') !== id; });
		navItems.forEach(function (a) {
			var on = a.getAttribute('data-panel') === id;
			a.classList.toggle('is-active', on);
			if (on) { a.setAttribute('aria-current', 'page'); } else { a.removeAttribute('aria-current'); }
		});
		document.body.setAttribute('data-aiba-panel', id);
		try { sessionStorage.setItem('aiba_panel', id); } catch (e) {}
		if (history.replaceState) { history.replaceState(null, '', '#' + id); }
		updateSavebar();
		if (byUser) {
			window.scrollTo(0, 0);
			var h = $('.aiba-panel[data-panel="' + id + '"] h2');
			if (h) { h.setAttribute('tabindex', '-1'); h.focus({ preventScroll: true }); }
		}
	}
	navItems.forEach(function (a) {
		a.addEventListener('click', function (e) { e.preventDefault(); showPanel(a.getAttribute('data-panel'), true); });
	});
	document.addEventListener('click', function (e) {
		var g = e.target.closest && e.target.closest('[data-goto]');
		if (g) { e.preventDefault(); showPanel(g.getAttribute('data-goto'), true); }
	});
	var start = (location.hash || '').slice(1);
	if (!start) { try { start = sessionStorage.getItem('aiba_panel') || ''; } catch (e) {} }
	showPanel({ provider: 'models' }[start] || start || 'overview');

	/* ---------- AI models ---------- */

	var mainSel = $('#aiba-provider');
	var backupSel = $('#aiba-backup');
	function roles() {
		var main = mainSel ? mainSel.value : '';
		if (backupSel) {
			$$('option', backupSel).forEach(function (o) { o.disabled = !!o.value && o.value === main; });
			if (backupSel.value === main) { backupSel.value = ''; }
		}
		var backup = backupSel ? backupSel.value : '';
		$$('.aiba-prov').forEach(function (card) {
			var id = card.getAttribute('data-provider');
			$('.aiba-role.is-main', card).hidden = id !== main;
			$('.aiba-role.is-backup', card).hidden = id !== backup;
			card.classList.toggle('is-main', id === main);
			card.classList.toggle('is-backup', id === backup);
		});
	}
	[mainSel, backupSel].forEach(function (el) { if (el) { el.addEventListener('change', roles); } });
	roles();
	$$('[data-set-backup]').forEach(function (b) {
		b.addEventListener('click', function () {
			if (!backupSel) { return; }
			backupSel.value = b.getAttribute('data-set-backup');
			roles();
			markDirty();
			var tip = b.closest('.aiba-alert');
			if (tip) { tip.hidden = true; }
		});
	});

	$$('.aiba-prov').forEach(function (card) {
		var id = card.getAttribute('data-provider');
		var out = $('.aiba-result', card);
		var sel = $('.aiba-model-select', card);
		var custom = $('.aiba-model-custom', card);
		var keyInput = $('.aiba-key', card);
		var count = $('.aiba-model-count', card);

		function show(msg, state) {
			out.textContent = msg;
			out.className = 'aiba-result' + (state ? ' is-' + state : '');
		}
		function params() {
			return { provider: id, key: keyInput ? keyInput.value.trim() : '', model: custom.value.trim() };
		}
		function hasOption(v) {
			return $$('option', sel).some(function (o) { return o.value === v && o.value !== '__custom__'; });
		}

		// The dropdown fills the (hidden) model box that is saved; "Other model" shows the box to type a name.
		function syncModel() {
			if (sel.value === '__custom__') {
				custom.hidden = false;
				if (hasOption(custom.value)) { custom.value = ''; }
				custom.focus();
			} else {
				custom.hidden = true;
				custom.value = sel.value;
			}
		}
		function fill(models) {
			var current = custom.value.trim();
			var typing = sel.value === '__custom__' && current && models.indexOf(current) < 0;
			var other = $('option[value="__custom__"]', sel);
			$$('option', sel).forEach(function (o) { if (o !== other) { o.remove(); } });
			var list = models.slice();
			if (current && list.indexOf(current) < 0 && !typing) { list.unshift(current); }
			list.forEach(function (m) {
				var o = document.createElement('option');
				o.value = m;
				o.textContent = m;
				sel.insertBefore(o, other);
			});
			if (!typing && current) { sel.value = current; custom.hidden = true; }
			if (count) { count.textContent = fmt(T.modelsCount, models.length); }
		}
		if (sel && custom) {
			sel.addEventListener('change', syncModel);
			if (custom.value && !hasOption(custom.value)) { sel.value = '__custom__'; custom.hidden = false; }
		}

		var refresh = $('.aiba-refresh', card);
		if (refresh) {
			refresh.addEventListener('click', function () {
				refresh.disabled = true;
				refresh.classList.add('is-spinning');
				show(T.loadingModels, '');
				call('list_models', params()).then(function (d) {
					var models = d.models || [];
					fill(models);
					show(fmt(T.modelsLoaded, models.length), 'ok');
				}).catch(function (e) { show(e.message, 'bad'); })
					.then(function () { refresh.disabled = false; refresh.classList.remove('is-spinning'); });
			});
		}

		var test = $('.aiba-test', card);
		if (test) {
			test.addEventListener('click', function () {
				test.disabled = true;
				show(T.working, '');
				call('test_provider', params()).then(function (d) {
					var typedKey = !!params().key;
					show(fmt(T.ok, d.secs).replace(/%(?:\d+\$)?s/, d.model) + (typedKey ? ' ' + T.saveFirst : ''), 'ok');
					if (typedKey) { markDirty(); }
				}).catch(function (e) { show(e.message, 'bad'); })
					.then(function () { test.disabled = false; });
			});
		}

		var reveal = $('.aiba-reveal', card);
		if (reveal && keyInput) {
			reveal.addEventListener('click', function () {
				var showKey = keyInput.type === 'password';
				keyInput.type = showKey ? 'text' : 'password';
				$('.dashicons', reveal).className = 'dashicons ' + (showKey ? 'dashicons-hidden' : 'dashicons-visibility');
			});
		}
	});

	/* ---------- overview: website knowledge, try it ---------- */

	var rebuild = $('#aiba-rebuild');
	if (rebuild) {
		rebuild.addEventListener('click', function () {
			rebuild.disabled = true;
			rebuild.classList.add('is-spinning');
			call('rebuild').then(function (d) { $('#aiba-kstats').textContent = d.message; })
				.catch(function (e) { $('#aiba-kstats').textContent = e.message; })
				.then(function () { rebuild.disabled = false; rebuild.classList.remove('is-spinning'); });
		});
	}
	var view = $('#aiba-view');
	if (view) {
		view.addEventListener('click', function () {
			var pre = $('#aiba-knowledge');
			if (!pre.hidden) { pre.hidden = true; return; }
			pre.textContent = T.working;
			pre.hidden = false;
			call('view_knowledge').then(function (d) { pre.textContent = d.text; })
				.catch(function (e) { pre.textContent = e.message; });
		});
	}

	var ask = $('#aiba-ask');
	if (ask) {
		var q = $('#aiba-q');
		var ans = $('#aiba-answer');
		var go = function () {
			if (!q.value.trim()) { q.focus(); return; }
			ask.disabled = true;
			ans.hidden = false;
			ans.className = 'aiba-answer';
			ans.textContent = T.thinking || T.working;
			call('ask', { q: q.value }).then(function (d) {
				ans.textContent = '';
				var p = document.createElement('div');
				p.className = 'aiba-answer-text';
				p.textContent = d.reply;
				var meta = document.createElement('div');
				meta.className = 'aiba-muted';
				meta.textContent = [d.provider, d.model, d.lang || '', d.secs + 's'].filter(Boolean).join(' · ') +
					(d.actions && d.actions.length && d.actions[0].url ? ' · ' + T.wouldOpen + ' ' + d.actions[0].url : '');
				ans.appendChild(p);
				ans.appendChild(meta);
			}).catch(function (e) {
				ans.className = 'aiba-answer is-bad';
				ans.textContent = e.message;
			}).then(function () { ask.disabled = false; });
		};
		ask.addEventListener('click', go);
		q.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); go(); } });
	}

	/* ---------- appearance ---------- */

	var color = $('#aiba-color');
	if (color) {
		var hex = $('.aiba-color-hex');
		var preview = $('.aiba-color-preview');
		var paint = function () {
			if (hex) { hex.textContent = color.value; }
			if (preview) { preview.style.setProperty('--aiba-chat', color.value); }
		};
		color.addEventListener('input', paint);
		paint();
		// "Match my website": shows the colour found on the website; picking another colour turns it off.
		var auto = $('#aiba-color-auto');
		if (auto) {
			var found = auto.getAttribute('data-found') || '';
			auto.addEventListener('change', function () { if (auto.checked && found) { color.value = found; paint(); } });
			color.addEventListener('input', function () { if (auto.checked && color.value.toLowerCase() !== found.toLowerCase()) { auto.checked = false; } });
		}
	}
	var ltext = $('#aiba-ltext');
	if (ltext) {
		var label = $('.aiba-color-preview-text');
		var first = function () {
			var line = ltext.value.split('\n').map(function (s) { return s.trim(); }).filter(Boolean)[0];
			if (label) { label.textContent = line || ''; label.hidden = !line; }
		};
		ltext.addEventListener('input', first);
		first();
	}

	$$('[data-count-for]').forEach(function (c) {
		var ta = document.getElementById(c.getAttribute('data-count-for'));
		if (!ta) { return; }
		var update = function () { c.textContent = fmt(T.chars, ta.value.length.toLocaleString()); };
		ta.addEventListener('input', update);
		update();
	});

	/* ---------- chat languages: any number; English, English (UK) and English (US) one at a time ---------- */

	var langBox = document.querySelector('.aiba-lang-chips');
	if (langBox) {
		var langNote = langBox.parentNode.querySelector('.aiba-lang-count');
		var langUpdate = function () {
			if (!langNote) { return; }
			var on = [].slice.call(langBox.querySelectorAll('input[type="checkbox"]')).filter(function (b) { return b.checked; });
			if (!on.length) {
				langNote.textContent = T.langNone || 'No language chosen: the chat will use English.';
			} else if (on.length === 1) {
				langNote.textContent = T.langOne || '1 language chosen. The chat uses it without asking.';
			} else {
				langNote.textContent = fmt(T.langMany || '%d languages chosen. Customers pick one when the chat opens.', on.length);
			}
		};
		langBox.addEventListener('change', function (e) {
			// English, English (UK) and English (US): one of them at a time.
			var t = e.target;
			if (t && t.checked && /^en(-|$)/.test(t.value)) {
				[].slice.call(langBox.querySelectorAll('input[type="checkbox"]')).forEach(function (b) {
					if (b !== t && /^en(-|$)/.test(b.value)) { b.checked = false; }
				});
			}
			langUpdate();
		});
		langUpdate();
	}

	/* ---------- conversations ---------- */

	var clear = $('#aiba-clear-log');
	if (clear) {
		clear.addEventListener('click', function () {
			clear.disabled = true;
			call('clear_log').then(function () { dirty = false; location.reload(); })
				.catch(function () { clear.disabled = false; });
		});
	}
})();
