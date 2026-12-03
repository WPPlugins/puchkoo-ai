/* Puchkoo AI — chat widget (no dependencies). */
(function () {
	'use strict';

	var C = window.AIBA_CONFIG;
	if (!C || window.__aibaLoaded) { return; }
	window.__aibaLoaded = true;
	var T = C.i18n;

	// Apple devices (iPhone, iPad, Mac). While the microphone is open, an iPhone plays sound quietly through the earpiece
	// and may switch voices, and a Mac turns other sound down, so read-aloud answers become hard or impossible to hear.
	// On these devices the microphone is closed while an answer is read out, and opened again to listen.
	var APPLE = /iPad|iPhone|iPod|Macintosh|Mac OS X/.test(navigator.userAgent || '');
	// Android: the browser's speech recognition can't use the microphone while the page itself holds it open.
	var ANDROID = /Android/i.test(navigator.userAgent || '');
	// iPhone and iPad (an iPad calls itself a Mac). Every browser there is Safari underneath.
	var IOS = /iPad|iPhone|iPod/.test(navigator.userAgent || '') || (/Macintosh/.test(navigator.userAgent || '') && navigator.maxTouchPoints > 1);
	// Safari on a Mac. Its own speech recognition is unreliable (stops early, returns nothing, needs Dictation
	// turned on in the system settings), so on Safari and on iPhone/iPad the server transcribes a recording instead.
	var SAFARI = IOS || (/Safari/.test(navigator.userAgent || '') && !/Chrome|CriOS|Chromium|Edg|OPR|Firefox|FxiOS/.test(navigator.userAgent || ''));

	/* ---------- small helpers ---------- */

	function sget(k, d) { try { var v = sessionStorage.getItem(k); return v ? JSON.parse(v) : d; } catch (e) { return d; } }
	function sset(k, v) { try { sessionStorage.setItem(k, JSON.stringify(v)); } catch (e) {} }
	function lget(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
	function lset(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
	function el(tag, cls, text) {
		var n = document.createElement(tag);
		if (cls) { n.className = cls; }
		if (text != null) { n.textContent = text; }
		return n;
	}

	/* ---------- voice troubleshooting: add ?aiba_debug=1 to the page address (?aiba_debug=0 turns it off) ---------- */

	var DEBUG = false;
	try {
		if (/[?&]aiba_debug=1/.test(location.search)) { sessionStorage.setItem('aiba_debug', '1'); }
		if (/[?&]aiba_debug=0/.test(location.search)) { sessionStorage.removeItem('aiba_debug'); }
		DEBUG = sessionStorage.getItem('aiba_debug') === '1';
	} catch (e) {}
	// How spoken replies made on the server are played: 'stream' (as a media stream, like the sound of a video
	// call: full volume and echo-cancelled on iPhone), 'webaudio' or 'element'. ?aiba_play=… overrides it for testing.
	var PLAY = /iPad|iPhone|iPod/.test(navigator.userAgent || '') || (/Macintosh/.test(navigator.userAgent || '') && navigator.maxTouchPoints > 1) ? 'stream' : 'webaudio';
	try {
		var playParam = location.search.match(/[?&]aiba_play=(stream|webaudio|element)/);
		if (playParam) { sessionStorage.setItem('aiba_play', playParam[1]); }
		PLAY = sessionStorage.getItem('aiba_play') || PLAY;
	} catch (e) {}
	var dbgLines = [], dbgBox = null;
	function dbg(msg) {
		if (!DEBUG) { return; }
		var d = new Date();
		dbgLines.push(('0' + d.getMinutes()).slice(-2) + ':' + ('0' + d.getSeconds()).slice(-2) + '.' + Math.floor(d.getMilliseconds() / 100) + ' ' + msg);
		if (dbgLines.length > 80) { dbgLines.shift(); }
		if (!dbgBox && document.body) {
			dbgBox = document.createElement('pre');
			dbgBox.setAttribute('style', 'position:fixed;left:4px;right:4px;top:4px;max-height:38vh;overflow:auto;margin:0;padding:6px 8px;background:rgba(0,0,0,.85);color:#8f8;font:11px/1.35 ui-monospace,Menlo,monospace;z-index:2147483647;border-radius:8px;white-space:pre-wrap;word-break:break-word');
			dbgBox.title = 'Voice log (newest first). Tap to make it smaller or bigger.';
			dbgBox.addEventListener('click', function () { dbgBox.style.maxHeight = dbgBox.style.maxHeight === '12vh' ? '38vh' : '12vh'; });
			document.body.appendChild(dbgBox);
		}
		if (dbgBox) { dbgBox.textContent = dbgLines.slice().reverse().join('\n'); }
	}

	var ICON = {
		chat: '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M4 3h16a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H9.4L5 21.6V18H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2zm3 6.5a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm5 0a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm5 0a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3z"/></svg>',
		close: '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>',
		mic: '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="9" y="2.5" width="6" height="12" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3.5"/></svg>',
		stop: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="6" y="6" width="12" height="12" rx="2.5" fill="currentColor"/></svg>',
		send: '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 2 11 13M22 2l-7 20-4-9-9-4 20-7z"/></svg>',
		speakOn: '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 5 6 9H2v6h4l5 4V5z"/><path d="M15.5 8.5a5 5 0 0 1 0 7M19 5a10 10 0 0 1 0 14"/></svg>',
		speakOff: '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 5 6 9H2v6h4l5 4V5z"/><path d="M22 9l-6 6M16 9l6 6"/></svg>',
		spark: '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M10 2.5l1.9 5.6 5.6 1.9-5.6 1.9L10 17.5l-1.9-5.6L2.5 10l5.6-1.9L10 2.5z"/><path fill="currentColor" d="M18 13l.9 2.6 2.6.9-2.6.9L18 20l-.9-2.6-2.6-.9 2.6-.9L18 13z"/></svg>',
		cart: '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2.5 3.5h2.5l2.6 11.2a1.5 1.5 0 0 0 1.5 1.2h8.6a1.5 1.5 0 0 0 1.5-1.2L21 7.5H6.2"/></svg>',
		dots: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="5" r="1.8" fill="currentColor"/><circle cx="12" cy="12" r="1.8" fill="currentColor"/><circle cx="12" cy="19" r="1.8" fill="currentColor"/></svg>',
		globe: '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9.5"/><path d="M2.5 12h19M12 2.5c2.8 2.8 2.8 16.2 0 19M12 2.5c-2.8 2.8-2.8 16.2 0 19"/></svg>',
		restart: '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 2.6-6.4L3 8"/><path d="M3 3v5h5"/></svg>',
		// Text chat: a message with a blinking cursor in it.
		type: '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h16a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H9l-4 3v-3H4a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z"/><path class="ip-caret" d="M8 9v4"/><path d="M11 13h5" stroke-opacity=".55"/></svg>'
	};
	// The animated picture above the welcome of a new conversation: the customer's question (with typing dots),
	// the assistant's answer being written, voice waves and sparkles. Drawn in the text colour of the stage.
	var INTRO_ART = '<svg viewBox="0 0 320 190" aria-hidden="true">' +
		'<g class="ia-back">' +
			'<path d="M174 26H266A24 24 0 0 1 290 50V82A24 24 0 0 1 266 106L272 126L248 106H174A24 24 0 0 1 150 82V50A24 24 0 0 1 174 26Z" fill="currentColor" fill-opacity=".1" stroke="currentColor" stroke-opacity=".45" stroke-width="2"/>' +
			'<rect class="ia-line" x="168" y="48" width="100" height="10" rx="5" fill="currentColor" fill-opacity=".6"/>' +
			'<rect class="ia-line ia-l2" x="168" y="70" width="64" height="10" rx="5" fill="currentColor" fill-opacity=".38"/>' +
		'</g>' +
		'<g class="ia-front">' +
			'<path d="M56 78H160A26 26 0 0 1 186 104V128A26 26 0 0 1 160 154H82L54 174L60 154H56A26 26 0 0 1 30 128V104A26 26 0 0 1 56 78Z" fill="currentColor"/>' +
			'<circle class="ia-dot" cx="80" cy="116" r="8"/><circle class="ia-dot ia-d2" cx="108" cy="116" r="8"/><circle class="ia-dot ia-d3" cx="136" cy="116" r="8"/>' +
		'</g>' +
		'<path class="ia-wave" d="M200 118a12 12 0 0 1 0 20"/>' +
		'<path class="ia-wave ia-w2" d="M210 110a24 24 0 0 1 0 36"/>' +
		'<path class="ia-wave ia-w3" d="M220 102a36 36 0 0 1 0 52"/>' +
		'<g transform="translate(22 6) scale(1.7)"><path class="ia-star" d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z" fill="currentColor"/></g>' +
		'<g transform="translate(118 18) scale(.8)"><path class="ia-star ia-s2" d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z" fill="currentColor" fill-opacity=".7"/></g>' +
		'<g transform="translate(272 128) scale(1.05)"><path class="ia-star ia-s3" d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z" fill="currentColor" fill-opacity=".85"/></g>' +
		'</svg>';

	/* ---------- primary language: the visitor chooses English or Hindi when the chat opens ---------- */

	var PRIMARY = (C.primary && typeof C.primary === 'object' && !Array.isArray(C.primary)) ? C.primary : {};
	function primaryCode(code) {
		var base = String(code || '').toLowerCase().split(/[-_]/)[0];
		if (!base) { return ''; }
		var keys = Object.keys(PRIMARY);
		for (var i = 0; i < keys.length; i++) { if (keys[i].toLowerCase().split('-')[0] === base) { return keys[i]; } }
		return '';
	}
	var LANG_TEXT = {
		en: { ok: 'Great! We will chat in English. How can I help you today?', to: 'Switch to English', ended: 'Voice chat ended because there was no question for 1 minute. Tap the mic to talk again.' },
		hi: { ok: 'बहुत बढ़िया! हम हिंदी में बात करेंगे। बताइए, मैं आपकी क्या मदद कर सकती हूँ?', to: 'हिन्दी में बदलें', ended: '1 मिनट तक कोई सवाल नहीं आया, इसलिए वॉइस चैट बंद हो गई है। फिर से बात करने के लिए माइक पर टैप करें।' }
	};
	function langText(code, key) { var t = LANG_TEXT[String(code || '').toLowerCase().split('-')[0]]; return (t && t[key]) || LANG_TEXT.en[key]; }
	// Only one language offered: the chat always uses it and never asks.
	function onlyLang() { var k = Object.keys(PRIMARY); return k.length === 1 ? k[0] : ''; }
	// Voice chat bar in Hindi when Hindi is the chosen language (English comes from the plugin's own texts, T.vb*).
	LANG_TEXT.hi.listening = 'वॉइस चैट चालू: सुन रही हूँ…';
	LANG_TEXT.hi.thinking = 'वॉइस चैट चालू: सोच रही हूँ…';
	LANG_TEXT.hi.speakTap = 'बोल रही हूँ… पूछने के लिए यहाँ टैप करें';
	LANG_TEXT.hi.speakTalk = 'बोल रही हूँ… रोकने के लिए बस बोलना शुरू करें';
	LANG_TEXT.hi.end = 'वॉइस चैट बंद करें';
	// Big microphone in voice chat: the status under it, and a short hint.
	LANG_TEXT.hi.vmListen = 'सुन रही हूँ… अब बोलिए';
	LANG_TEXT.hi.vmHearing = 'आपकी बात सुन रही हूँ…';
	LANG_TEXT.hi.vmThinking = 'सोच रही हूँ…';
	LANG_TEXT.hi.vmSpeaking = 'बोल रही हूँ…';
	LANG_TEXT.hi.vmHintListen = 'आपके रुकते ही मैं जवाब दूँगी';
	LANG_TEXT.hi.vmHintHearing = 'बात पूरी होने पर रुकें, या माइक दबाएँ';
	LANG_TEXT.hi.vmHintThinking = 'आपका जवाब तैयार हो रहा है';
	LANG_TEXT.hi.vmHintTalk = 'रोकने के लिए बस बोलना शुरू करें';
	LANG_TEXT.hi.vmHintTap = 'कुछ और पूछने के लिए माइक दबाएँ';
	LANG_TEXT.hi.vmMicTalk = 'बोलने के लिए दबाएँ';
	LANG_TEXT.hi.vmMicSend = 'अभी भेजें';
	LANG_TEXT.hi.vmType = 'या अपना संदेश लिखें…';
	// Voice chat: a recording that couldn't be turned into text (the chat then listens again).
	LANG_TEXT.en.missed = T.sttMissed || 'Sorry, I didn\'t catch that. Please say it again.';
	LANG_TEXT.hi.missed = 'माफ़ कीजिए, मैं ठीक से सुन नहीं पाई। कृपया फिर से बोलिए।';
	// A product's "Add to cart" when a size, colour… has to be chosen first: this is sent to the chat, which asks.
	LANG_TEXT.hi.addAsk = '{name} मेरे कार्ट में जोड़ दीजिए';
	// Shop texts in a Hindi chat (the buttons after adding to the cart send these to the chat, so they must be Hindi too).
	LANG_TEXT.hi.picked = 'मुझे {name} में रुचि है';
	LANG_TEXT.hi.offerCart = 'बढ़िया पसंद! **{name}** की कीमत {price} है। क्या मैं इसे आपके कार्ट में जोड़ दूँ?';
	LANG_TEXT.hi.offerView = '**{name}** की कीमत {price} है। विकल्प चुनने और खरीदने के लिए प्रोडक्ट पेज खोलें।';
	LANG_TEXT.hi.addedToCart = '**{name}** आपके कार्ट में जोड़ दिया गया है।';
	LANG_TEXT.hi.viewCart = 'कार्ट देखें';
	LANG_TEXT.hi.checkout = 'चेकआउट';
	LANG_TEXT.hi.addToCart = 'कार्ट में जोड़ें';
	LANG_TEXT.hi.viewProduct = 'प्रोडक्ट देखें';
	LANG_TEXT.hi.viewOptions = 'विकल्प चुनें';
	// T[key] in the chosen language (Hindi when chosen, otherwise the plugin's own texts).
	function tt(key) { return vbt(key, T[key]); }
	function vbt(key, dflt) {
		var b = String(state.voiceLang || '').toLowerCase().split(/[-_]/)[0];
		return (b && b !== 'en' && LANG_TEXT[b] && LANG_TEXT[b][key]) || dflt;
	}

	/* ---------- state ---------- */

	var state = {
		open: sget('aiba_open', false),
		history: sget('aiba_history', []),
		busy: false,
		recording: false,
		speakOn: C.voice.speak !== 'off' && lget('aiba_speak') !== '0',
		// The language the visitor chose when the chat opened. Replies stay in it until they change it.
		voiceLang: primaryCode(sget('aiba_primary_lang', '')) || onlyLang(),
		// Language the conversation turned out to be in (used only when nothing was picked).
		learnedLang: sget('aiba_learned_lang', ''),
		// Continuous voice chat: after each spoken reply the chat listens again by itself, until the visitor ends it.
		convo: false
	};
	T.endVoice = T.endVoice || 'End voice chat';
	T.vbListening = T.vbListening || 'Voice chat on: listening…';
	T.vbThinking = T.vbThinking || 'Voice chat on: thinking…';
	T.vbSpeaking = T.vbSpeaking || 'Speaking… tap the mic to interrupt';
	T.vbSpeakingTalk = T.vbSpeakingTalk || 'Speaking… just start talking to interrupt';
	T.vbSpeakingTap = T.vbSpeakingTap || 'Speaking… tap here to ask';
	T.voicePaused = T.voicePaused || 'Voice chat paused. Tap the mic to talk again.';
	// Big microphone in voice chat: the status under it, and a short hint.
	T.vmListen = T.vmListen || 'Listening… speak now';
	T.vmHearing = T.vmHearing || 'I’m hearing you…';
	T.vmThinking = T.vmThinking || 'Thinking…';
	T.vmSpeaking = T.vmSpeaking || 'Speaking…';
	T.vmHintListen = T.vmHintListen || 'I’ll answer as soon as you pause';
	T.vmHintHearing = T.vmHintHearing || 'Pause when you’re done, or tap the mic';
	T.vmHintThinking = T.vmHintThinking || 'Getting your answer ready';
	T.vmHintTalk = T.vmHintTalk || 'Just start talking to interrupt';
	T.vmHintTap = T.vmHintTap || 'Tap the mic to ask something else';
	// A new conversation: the two ways to chat, above the message box (short line on phones, long one elsewhere).
	T.ipVoice = T.ipVoice || 'Voice chat';
	T.ipVoiceShort = T.ipVoiceShort || 'Tap and speak';
	T.ipVoiceLong = T.ipVoiceLong || 'Tap and speak – I listen and answer out loud';
	T.ipText = T.ipText || 'Text chat';
	T.ipTextShort = T.ipTextShort || 'Type your question';
	T.ipTextLong = T.ipTextLong || 'Type your question below';
	LANG_TEXT.hi.ipVoice = 'वॉइस चैट';
	LANG_TEXT.hi.ipVoiceShort = 'टैप करें और बोलें';
	LANG_TEXT.hi.ipVoiceLong = 'टैप करके बोलें – मैं सुनकर बोलकर जवाब दूँगी';
	LANG_TEXT.hi.ipText = 'टेक्स्ट चैट';
	LANG_TEXT.hi.ipTextShort = 'अपना सवाल लिखें';
	LANG_TEXT.hi.ipTextLong = 'नीचे अपना सवाल लिखें';
	T.vmMicTalk = T.vmMicTalk || 'Tap to talk';
	T.vmMicSend = T.vmMicSend || 'Send now';
	T.vmType = T.vmType || 'Or type your message…';
	T.thinking = T.thinking || 'Thinking this through, just a moment\u2026';
	T.language = T.language || 'Language';
	T.more = T.more || 'More options';
	T.hideLauncher = T.hideLauncher || 'Hide';
	T.percentOff = T.percentOff || '{n}% off';

	// A random id for this visit. The server uses it to remember that the visitor confirmed their email.
	function newSid() {
		var id;
		try {
			var rnd = new Uint8Array(16);
			(window.crypto || window.msCrypto).getRandomValues(rnd);
			id = Array.prototype.map.call(rnd, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
		} catch (e) {
			id = (String(Math.random()).slice(2) + String(Date.now()) + String(Math.random()).slice(2)).slice(0, 40);
		}
		sset('aiba_sid', id);
		return id;
	}
	var sid = sget('aiba_sid', '');
	if (!sid || String(sid).length < 16) { sid = newSid(); }
	T.viewCart = T.viewCart || 'View cart';

	/* ---------- build the widget (inside a shadow root so the theme's CSS can't break it) ---------- */

	var host = el('div');
	host.id = 'aiba-root';
	host.style.cssText = 'position:fixed;bottom:0;' + (C.position === 'left' ? 'left:0;' : 'right:0;') + 'z-index:2147483000;visibility:hidden;width:0;height:0;';
	host.style.setProperty('--c', C.color || '#2563eb');
	host.style.setProperty('--on-c', textOn(C.color || '#2563eb'));
	// Use the website's own body font, so the chat feels part of the site.
	try { host.style.setProperty('--font', window.getComputedStyle(document.body || document.documentElement).fontFamily); } catch (e) {}
	host.setAttribute('data-pos', C.position === 'left' ? 'left' : 'right');
	if (C.version) { host.setAttribute('data-version', C.version); }
	var root = host.attachShadow ? host.attachShadow({ mode: 'open' }) : host;

	var css = el('link');
	css.rel = 'stylesheet';
	css.href = C.css;
	css.onload = function () { host.style.visibility = 'visible'; };
	setTimeout(function () { host.style.visibility = 'visible'; }, 2500);
	root.appendChild(css);

	// How the chat looks when it opens: a panel over the page. The chat button looks the same.
	var wrap = el('div', 'aiba ' + (C.position === 'left' ? 'pos-left' : 'pos-right') + ' ui-stage');
	wrap.innerHTML =
		'<div class="launch">' +
			'<button type="button" class="launcher"><span class="l-icon">' + ICON.spark + '</span><span class="l-text"></span></button>' +
			'<button type="button" class="l-hide">' + ICON.close + '</button>' +
		'</div>' +
		'<section class="panel" role="dialog" hidden>' +
			'<header class="head">' +
				'<div class="avatar">' + ICON.spark + '</div>' +
				'<div class="titles"><div class="name"></div><div class="sub"></div></div>' +
				'<a class="icon cart-btn" hidden>' + ICON.cart + '</a>' +
				'<button type="button" class="icon menu-btn" aria-haspopup="true" aria-expanded="false">' + ICON.dots + '</button>' +
				'<button type="button" class="icon close-btn">' + ICON.close + '</button>' +
				'<div class="menu" role="menu" hidden>' +
					'<button type="button" class="menu-item lang-btn" role="menuitem">' + ICON.globe + '<span class="mi-label"></span><span class="lang-code"></span></button>' +
					'<button type="button" class="menu-item speak-btn" role="menuitem"></button>' +
					'<button type="button" class="menu-item restart-btn" role="menuitem">' + ICON.restart + '<span class="mi-label"></span></button>' +
				'</div>' +
			'</header>' +
			'<div class="lang-menu" role="listbox" hidden></div>' +
			'<div class="admin-hint" hidden></div>' +
			'<div class="messages" role="log" aria-live="polite"></div>' +
			'<div class="voice-bar" hidden>' +
				'<button type="button" class="vb-mic"><span class="vb-wave"></span><span class="vb-core">' + ICON.mic + '<span class="vb-bars" aria-hidden="true"><i></i><i></i><i></i><i></i></span></span></button>' +
				'<div class="vb-info" role="status" aria-live="polite"><span class="vb-text"></span><span class="vb-hint"></span></div>' +
				'<button type="button" class="vb-end"></button>' +
			'</div>' +
			'<div class="intro-pick" hidden>' +
				'<button type="button" class="ip-btn ip-voice"><span class="ip-ic">' + ICON.mic + '</span><span class="ip-words"><span class="ip-t"><span class="ip-label"></span><span class="ip-bars" aria-hidden="true"><i></i><i></i><i></i><i></i></span></span><span class="ip-s"><span class="ip-short"></span><span class="ip-long"></span></span></span></button>' +
				'<button type="button" class="ip-btn ip-text"><span class="ip-ic">' + ICON.type + '</span><span class="ip-words"><span class="ip-t"><span class="ip-label"></span></span><span class="ip-s"><span class="ip-short"></span><span class="ip-long"></span></span></span></button>' +
			'</div>' +
			'<form class="composer">' +
				'<textarea rows="1" data-gramm="false" data-gramm_editor="false" data-enable-grammarly="false"></textarea>' +
				'<button type="button" class="mic">' + ICON.mic + '</button>' +
				'<button type="submit" class="send">' + ICON.send + '</button>' +
			'</form>' +
			'<div class="foot"></div>' +
		'</section>';
	root.appendChild(wrap);

	function q(sel) { return wrap.querySelector(sel); }
	var launcher = q('.launcher'), panel = q('.panel'), msgs = q('.messages');
	var form = q('.composer'), input = q('textarea'), micBtn = q('.mic'), sendBtn = q('.send');
	var speakBtn = q('.speak-btn'), langBtn = q('.lang-btn'), langMenu = q('.lang-menu');
	var voiceBar = q('.voice-bar'), vbText = q('.vb-text'), vbEnd = q('.vb-end');
	var vbHint = q('.vb-hint'), vbMic = q('.vb-mic');
	vbEnd.textContent = T.endVoice;

	launcher.setAttribute('aria-label', T.open);
	panel.setAttribute('aria-label', C.name);
	q('.name').textContent = C.name;
	q('.sub').textContent = T.subtitle;
	q('.close-btn').setAttribute('aria-label', T.close);
	q('.restart-btn').setAttribute('aria-label', T.restart);
	q('.restart-btn').title = T.restart;
	langBtn.setAttribute('aria-label', T.voiceLang);
	langBtn.title = T.voiceLang;
	input.placeholder = T.placeholder;
	input.setAttribute('aria-label', T.placeholder);
	sendBtn.setAttribute('aria-label', T.send);
	micBtn.setAttribute('aria-label', T.mic);
	micBtn.title = T.mic;
	// Under the message box: "Powered by" and the BI logo, on the right (the short note when there is no logo).
	(function () {
		var foot = q('.foot');
		if (!C.brandLogo) {
			foot.textContent = T.disclaimer;
			return;
		}
		foot.classList.add('is-powered');
		var by = el(C.brandUrl ? 'a' : 'span', 'by');
		if (C.brandUrl) { // Opens the BI website in a new tab.
			by.href = C.brandUrl;
			by.target = '_blank';
			by.rel = 'noopener noreferrer';
			by.title = (C.brandName || 'BI') + ' (' + (T.newTab || 'opens in a new tab') + ')';
		}
		by.appendChild(el('span', '', T.poweredBy || 'Powered by'));
		var logo = el('img', 'brand');
		logo.src = C.brandLogo;
		logo.alt = C.brandName || 'BI';
		logo.width = 22;
		logo.height = 22;
		by.appendChild(logo);
		foot.appendChild(by);
	})();
	if (!C.configured && C.adminHint) {
		q('.admin-hint').textContent = C.adminHint;
		q('.admin-hint').hidden = false;
	}

	/* Launcher: a pill whose text takes turns (e.g. "Looking for a deal?"); the × leaves just the round icon. */
	var lText = q('.l-text'), lHide = q('.l-hide'), lLines = (C.launcher || []).filter(Boolean), lIndex = 0;
	lHide.setAttribute('aria-label', T.hideLauncher);
	lHide.title = T.hideLauncher;
	function launcherText() {
		var iconOnly = !lLines.length || sget('aiba_launcher_min', false);
		wrap.classList.toggle('l-icon-only', !!iconOnly);
		if (!iconOnly) { lText.textContent = lLines[lIndex % lLines.length]; }
	}
	launcherText();
	if (lLines.length > 1) {
		setInterval(function () {
			if (state.open || helloOn || wrap.classList.contains('l-icon-only') || wrap.classList.contains('is-voice') || document.hidden) { return; }
			lText.classList.add('swap');
			setTimeout(function () { lIndex++; launcherText(); lText.classList.remove('swap'); }, 250);
		}, 4000);
	}
	lHide.addEventListener('click', function () {
		// The page-aware hello: the × only puts the usual text back.
		if (helloOn) { endHello(); launcher.focus(); return; }
		// While voice chat is on (or paused) with the chat minimized, the × ends it.
		if (wrap.classList.contains('is-voice')) { voiceResume = false; endConvo(); stopSpeaking(); updateLauncher(); return; }
		sset('aiba_launcher_min', true);
		launcherText();
		launcher.focus();
	});

	/*
	 * Page-aware hello: a few seconds after a page opens, the chat button offers help that fits it ("Want me to book
	 * this for you?" on a booking page, "Questions about Primary Care?" on a service page). Once per page per visit;
	 * the × puts the usual text back. Tapping it opens the chat with the offer and a Yes button.
	 */
	var HELLO = (C.hello && C.hello.line) ? C.hello : null, helloOn = false;
	// Trying it out: ?aiba_hello=1 in the address shows the hello on every page load after 2 seconds, even where it
	// was shown before, and the browser console says why a page has none (?aiba_hello=0 turns this off again).
	var HELLO_TEST = false;
	try {
		if (/[?&]aiba_hello=1/.test(location.search)) { sessionStorage.setItem('aiba_hellotest', '1'); }
		if (/[?&]aiba_hello=0/.test(location.search)) { sessionStorage.removeItem('aiba_hellotest'); }
		HELLO_TEST = sessionStorage.getItem('aiba_hellotest') === '1';
	} catch (e) {}
	function helloLog(msg) {
		dbg('page hello: ' + msg);
		if (HELLO_TEST && window.console) { window.console.info('[Puchkoo AI] Page hello: ' + msg); }
	}
	function hl(o) {
		if (!o) { return ''; }
		if (typeof o === 'string') { return o; }
		var b = String(state.voiceLang || '').toLowerCase().split(/[-_]/)[0];
		return (b === 'hi' && o.hi) ? o.hi : (o.en || '');
	}
	function helloKey() { return 'aiba_hello_' + String((HELLO && HELLO.page) || location.pathname); }
	// Why the hello can't show right now, or '' when it can.
	function helloBlocked() {
		if (helloOn) { return 'it is already showing'; }
		if (state.open) { return 'the chat is open'; }
		if (wrap.classList.contains('is-voice')) { return 'voice chat is on'; }
		if (HELLO_TEST) { return ''; }
		if (state.history.length > 6) { return 'the visitor already had a conversation in this browser tab'; }
		if (sget(helloKey(), false)) { return 'it was already shown on this page in this browser tab (a new tab or a private window shows it again)'; }
		// The visitor hid the button's text; only an offer to do something still shows.
		if (sget('aiba_launcher_min', false) && !HELLO.form) { return 'the chat button\'s text was closed with × in this browser tab'; }
		return '';
	}
	function showHello() {
		if (!HELLO) { return; }
		var why = helloBlocked();
		if (why) { helloLog('not shown: ' + why); return; }
		helloOn = true;
		if (!HELLO_TEST) { sset(helloKey(), true); }
		wrap.classList.remove('l-icon-only');
		wrap.classList.add('is-hello');
		lText.classList.remove('swap');
		lText.textContent = hl(HELLO.line);
		helloLog('shown: "' + hl(HELLO.line) + '"');
	}
	function endHello() {
		if (!helloOn) { return; }
		helloOn = false;
		wrap.classList.remove('is-hello');
		launcherText();
	}
	// In the chat: the offer with Yes / another question.
	function helloBubble() {
		if (!HELLO || msgs.querySelector('.hello-offer')) { return; }
		var b = addBubble('bot', hl(HELLO.line), 'hello-offer');
		var no = el('button', 'act', hl(HELLO.no));
		no.type = 'button';
		var row = actionRow([askButton(hl(HELLO.yes), hl(HELLO.ask), 'act primary'), no]);
		no.addEventListener('click', function () { row.remove(); input.focus(); });
		b.appendChild(row);
		scrollDown();
	}
	if (HELLO) {
		setTimeout(showHello, HELLO_TEST ? 2000 : 6000);
	} else {
		helloLog('none for this page. The home page, lists of posts or products, search results and pages without a title have none, and none show when "Offer help that fits the page" is off.');
	}

	/* Buttons under the welcome message (not on shops): Book an appointment, Send us a message, Opening hours… */
	function quickRow() {
		return actionRow((C.quick || []).map(function (qa) {
			if (qa.tel) { return linkAct(hl(qa.label), 'tel:' + qa.tel, 'act'); }
			return askButton(hl(qa.label), hl(qa.ask), 'act');
		}));
	}

	/* Header: cart link (shops) and the ⋮ menu with language, read answers aloud and new conversation. */
	var menu = q('.menu'), menuBtn = q('.menu-btn');
	menuBtn.setAttribute('aria-label', T.more);
	menuBtn.title = T.more;
	langBtn.querySelector('.mi-label').textContent = T.language;
	q('.restart-btn .mi-label').textContent = T.restart;
	function closeMenu() { menu.hidden = true; menuBtn.setAttribute('aria-expanded', 'false'); }
	menuBtn.addEventListener('click', function () {
		var open = menu.hidden;
		menu.hidden = !open;
		menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
		langMenu.hidden = true;
	});
	menu.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('.menu-item')) { closeMenu(); } });
	wrap.addEventListener('click', function (e) {
		var path = e.composedPath ? e.composedPath() : [];
		if (!menu.hidden && path.indexOf(menu) < 0 && path.indexOf(menuBtn) < 0) { closeMenu(); }
	});
	if (C.cart && C.cart.cart) {
		var cartLink = q('.cart-btn');
		cartLink.href = C.cart.cart;
		cartLink.setAttribute('aria-label', T.viewCart);
		cartLink.title = T.viewCart;
		// Websites that are not mainly a shop: the cart icon shows once something is in the cart.
		cartLink.hidden = C.shop === false && !(C.cart.count > 0);
	}
	function showCartIcon() {
		var cl = q('.cart-btn');
		if (cl && C.cart && C.cart.cart) { cl.hidden = false; }
	}

	(document.body || document.documentElement).appendChild(host);

	/* ---------- open / close ---------- */

	// The chat opens as a full-height panel on the side of the page (the whole screen on phones and small
	// tablets): it grows out of the chat button as a circle and shrinks back into it.
	var closeTimer = 0, closeFocus = false, pageLock = null, lockTimer = 0;
	function calmMotion() { return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches); }
	// The panel takes the whole screen (phones, small tablets): then the page behind is locked and keyboard
	// focus stays in the chat. Next to the page (desktop) the page stays usable.
	function covering() { return !panel.hidden && panel.getBoundingClientRect().width >= window.innerWidth - 24; }
	// Where the circle starts: the middle of the chat button's round icon (a corner if the button is hidden).
	// Read before the button is hidden; placed relative to the panel once the panel is shown.
	function iconPoint() {
		var ic = q('.l-icon'), r = ic ? ic.getBoundingClientRect() : null;
		if (r && r.width > 0 && r.width < 80) { return { x: r.left + r.width / 2, y: r.top + r.height / 2 }; }
		return { x: C.position === 'left' ? 42 : window.innerWidth - 42, y: window.innerHeight - 42 };
	}
	function placeReveal(pt) {
		var p = panel.getBoundingClientRect();
		panel.style.setProperty('--ox', Math.round(pt.x - p.left) + 'px');
		panel.style.setProperty('--oy', Math.round(pt.y - p.top) + 'px');
	}
	// The page behind doesn't scroll while the chat covers it. It is locked once the circle has filled the
	// screen and unlocked before it shrinks, so the page never visibly moves when its scrollbar goes and comes back.
	function lockPage(on) {
		clearTimeout(lockTimer);
		lockTimer = 0;
		try {
			var d = document.documentElement;
			if (on && !pageLock) {
				pageLock = { o: d.style.overflow };
				d.style.overflow = 'hidden';
			} else if (!on && pageLock) {
				d.style.overflow = pageLock.o;
				pageLock = null;
			}
		} catch (e) {}
	}
	function closed() {
		clearTimeout(closeTimer);
		closeTimer = 0;
		panel.classList.remove('is-closing', 'is-instant');
		panel.hidden = true;
		wrap.classList.remove('is-open');
		lockPage(false);
		if (closeFocus) { closeFocus = false; launcher.focus(); }
	}
	// `focus`: when opening, put the cursor in the message box; when closing, give focus back to the chat button.
	function setOpen(open, focus) {
		state.open = open;
		sset('aiba_open', open);
		launcher.setAttribute('aria-label', open ? T.close : T.open);
		launcher.setAttribute('aria-expanded', open ? 'true' : 'false');
		if (open) {
			clearTimeout(closeTimer);
			closeTimer = 0;
			closeFocus = false;
			var pt = panel.hidden ? iconPoint() : null;
			panel.classList.remove('is-closing');
			panel.hidden = false;
			if (pt) { placeReveal(pt); }
			wrap.classList.add('is-open');
			var cover = covering();
			if (cover) { panel.setAttribute('aria-modal', 'true'); } else { panel.removeAttribute('aria-modal'); }
			if (cover && !pageLock && !lockTimer) {
				if (calmMotion() || panel.classList.contains('is-instant')) { lockPage(true); }
				else { lockTimer = setTimeout(function () { lockTimer = 0; if (state.open) { lockPage(true); } }, 640); }
			}
			// A new conversation starts at the top, so the welcome and the products are seen first.
			if (state.history.length) { scrollDown(); } else { msgs.scrollTop = 0; }
			if (focus && window.matchMedia && window.matchMedia('(min-width: 521px)').matches) { input.focus(); }
		} else {
			// Voice chat carries on while the chat is minimized (the chat button shows that it is on).
			if (!state.convo) {
				stopSpeaking();
				if (state.recording) { stopRecording(); }
			}
			langMenu.hidden = true;
			closeMenu();
			closeFocus = !!focus;
			lockPage(false);
			if (panel.hidden || calmMotion()) { closed(); }
			else if (!closeTimer) {
				// Aim the circle at where the chat button will be (measured with the button shown for an instant,
				// which is never painted), so it also lands right after the page was scrolled or resized.
				wrap.classList.remove('is-open');
				var to = iconPoint();
				wrap.classList.add('is-open');
				placeReveal(to);
				panel.classList.remove('is-instant');
				panel.classList.add('is-closing');
				closeTimer = setTimeout(closed, 420);
			}
		}
		updateLauncher();
	}
	// Keyboard focus stays in the chat while it covers the whole page.
	document.addEventListener('focusin', function (e) {
		if (state.open && e.target !== host && !host.contains(e.target) && covering()) { input.focus(); }
	});
	launcher.addEventListener('click', function () {
		unlockSpeech();
		// "Voice chat paused · Tap to continue": carry on listening, with the chat still minimized.
		if (voiceResume && !state.open) { resumeVoice(); return; }
		var fromHello = helloOn && !state.open;
		endHello();
		setOpen(!state.open, true);
		if (fromHello) { helloBubble(); }
	});
	q('.close-btn').addEventListener('click', function () { setOpen(false, true); });
	q('.restart-btn').addEventListener('click', function () {
		endConvo();
		stopSpeaking();
		state.history = [];
		sset('aiba_history', []);
		state.learnedLang = '';
		sset('aiba_learned_lang', '');
		// A new conversation asks for the language again.
		state.voiceLang = onlyLang();
		sset('aiba_primary_lang', '');
		langLabel();
		sid = newSid(); // A new conversation starts fresh.
		renderAll();
	});

	/* ---------- messages ---------- */

	function scrollDown() { msgs.scrollTop = msgs.scrollHeight; }

	function addBubble(role, text, extraClass) {
		var b = el('div', 'msg ' + (role === 'user' ? 'from-user' : 'from-bot') + (extraClass ? ' ' + extraClass : ''));
		if (role === 'user') { b.textContent = text; } else { renderRich(b, text); }
		msgs.appendChild(b);
		scrollDown();
		return b;
	}
	function notice(text) { return addBubble('bot', text, 'is-notice'); }

	function addTyping() {
		var t = el('div', 'msg from-bot typing');
		t.innerHTML = '<i class="dot"></i>';
		t.appendChild(el('span', '', T.thinking));
		msgs.appendChild(t);
		scrollDown();
		return t;
	}

	function renderAll() {
		msgs.innerHTML = '';
		// A new conversation opens with the animated chat picture above the welcome (hidden again by introSync).
		if (!state.history.length) {
			var art = el('div', 'intro-art');
			art.setAttribute('aria-hidden', 'true');
			art.innerHTML = INTRO_ART;
			msgs.appendChild(art);
		}
		if (C.welcome) {
			var wb = addBubble('bot', C.welcome);
			if (C.quick && C.quick.length && !state.history.length && !(C.products && C.products.items && C.products.items.length)) { wb.appendChild(quickRow()); }
		}
		if (C.products && C.products.items && C.products.items.length) { msgs.appendChild(productList(C.products.items, C.products.title)); }
		state.history.forEach(function (h) {
			addBubble(h.role === 'user' ? 'user' : 'bot', h.content);
			if (h.products && h.products.length) { msgs.appendChild(productList(h.products, '')); }
			if (h.related && h.related.length) { msgs.appendChild(productList(h.related, T.relatedTitle)); }
		});
	}

	/*
	 * The start of a new conversation: the picture above the welcome and the "Voice chat / Text chat" choice
	 * above the message box. Both go once the customer asks something, picks a language or starts voice chat.
	 * The choice is shown only where voice chat works (otherwise the message box is the only way anyway).
	 */
	var introPick = q('.intro-pick');
	function introSync() {
		var art = msgs.querySelector('.intro-art');
		var started = state.history.length > 0 || state.convo || !!msgs.querySelector('.from-user');
		if (art) { art.hidden = started; }
		var pick = !started && !!C.voice.input && voiceMode() !== 'none';
		introPick.hidden = !pick;
		if (pick) {
			[['.ip-voice', 'ipVoice'], ['.ip-text', 'ipText']].forEach(function (b) {
				var n = introPick.querySelector(b[0]);
				n.querySelector('.ip-label').textContent = tt(b[1]);
				n.querySelector('.ip-short').textContent = tt(b[1] + 'Short');
				n.querySelector('.ip-long').textContent = tt(b[1] + 'Long');
			});
		}
	}
	// Voice chat: the same as tapping the mic (the language is asked first when there is a choice).
	introPick.querySelector('.ip-voice').addEventListener('click', function () { micBtn.click(); });
	// Text chat: straight to the message box, which glows for a moment to show where to type.
	introPick.querySelector('.ip-text').addEventListener('click', function () {
		input.focus();
		form.classList.add('is-flash');
		setTimeout(function () { form.classList.remove('is-flash'); }, 450);
	});
	if (window.MutationObserver) {
		new MutationObserver(introSync).observe(msgs, { childList: true });
		new MutationObserver(introSync).observe(wrap, { attributes: true, attributeFilter: ['class'] });
	}

	/* Minimal, safe markdown: paragraphs, lists, **bold**, [links](https://…). Built with DOM nodes, never innerHTML. */
	function renderRich(container, text) {
		var lines = String(text).replace(/\r/g, '').split('\n');
		var list = null, listType = '', para = null;
		lines.forEach(function (line) {
			var m;
			if ((m = line.match(/^\s*[-*•]\s+(.*)$/))) {
				if (!list || listType !== 'ul') { list = container.appendChild(el('ul')); listType = 'ul'; }
				inline(list.appendChild(el('li')), m[1]);
				para = null;
			} else if ((m = line.match(/^\s*\d+[.)]\s+(.*)$/))) {
				if (!list || listType !== 'ol') { list = container.appendChild(el('ol')); listType = 'ol'; }
				inline(list.appendChild(el('li')), m[1]);
				para = null;
			} else if (!line.trim()) {
				list = null; para = null;
			} else {
				list = null;
				line = line.replace(/^#{1,6}\s+/, '');
				if (!para) { para = container.appendChild(el('p')); } else { para.appendChild(el('br')); }
				inline(para, line);
			}
		});
	}
	function inline(parent, text) {
		var re = /\[([^\[\]]+)\]\((https?:\/\/[^\s)]+)\)|(https?:\/\/[^\s<>()]*[^\s<>().,;:!?'"])|\*\*([^*]+)\*\*/g;
		var last = 0, m;
		while ((m = re.exec(text))) {
			if (m.index > last) { parent.appendChild(document.createTextNode(text.slice(last, m.index))); }
			if (m[1]) { parent.appendChild(link(m[1], m[2])); }
			else if (m[3]) { parent.appendChild(link(shortUrl(m[3]), m[3])); }
			else if (m[4]) { parent.appendChild(el('strong', '', m[4])); }
			last = re.lastIndex;
		}
		if (last < text.length) { parent.appendChild(document.createTextNode(text.slice(last))); }
	}
	function link(label, href) {
		var a = el('a', '', label);
		a.href = href;
		if (!sameSite(href)) { a.target = '_blank'; a.rel = 'noopener noreferrer'; }
		return a;
	}
	function shortUrl(u) {
		var s = u.replace(/^https?:\/\/(www\.)?/, '').replace(/\/$/, '');
		return s.length > 42 ? s.slice(0, 40) + '…' : s;
	}
	function sameSite(href) {
		try { return new URL(href, location.href).host === location.host; } catch (e) { return false; }
	}

	/* ---------- shop: popular products and add to cart ---------- */

	T.addToCart = T.addToCart || 'Add to cart';
	T.addAsk = T.addAsk || 'Please add {name} to my cart';
	T.adding = T.adding || 'Adding…';
	T.added = T.added || 'Added to cart';
	T.viewOptions = T.viewOptions || 'Choose options';
	T.viewProduct = T.viewProduct || 'View product';
	T.viewCart = T.viewCart || 'View cart';
	T.outOfStock = T.outOfStock || 'Out of stock';
	T.relatedTitle = T.relatedTitle || 'You may also like';
	T.checkout = T.checkout || 'Checkout';
	T.picked = T.picked || 'I am interested in {name}';
	T.offerCart = T.offerCart || 'Great choice! **{name}** is {price}. Would you like to add it to your cart?';
	T.offerView = T.offerView || '**{name}** is {price}. Open the product page to choose your options and buy it.';
	T.addedToCart = T.addedToCart || '**{name}** has been added to your cart.';
	T.cartError = T.cartError || 'Sorry, this product could not be added to the cart. Please open the product page and add it there.';

	function fill(tpl, p) {
		return String(tpl).split('{name}').join(p.name || '').split('{price}').join(p.price || '');
	}

	// The 3 popular products, shown under the welcome message.
	function productList(items, title) {
		var box = el('div', 'products');
		if (title) { box.appendChild(el('div', 'products-title', title)); }
		items.slice(0, 3).forEach(function (p) { box.appendChild(productCard(p)); });
		return box;
	}

	function productCard(p) {
		var card = el('div', 'pcard');
		var top = el('div', 'pcard-top');
		// The picture and the name open the product page.
		var pic = el('a', 'pcard-img-btn');
		pic.href = p.url;
		pic.setAttribute('aria-label', p.name);
		var img = el('img', 'pcard-img');
		img.alt = '';
		img.loading = 'lazy';
		if (p.image) { img.src = p.image; }
		pic.appendChild(img);
		var info = el('div', 'pcard-info');
		var off = p.off ? T.percentOff.split('{n}').join(String(p.off)) : '';
		if (off) { info.appendChild(el('span', 'pcard-badge', off)); }
		var name = el('a', 'pcard-name', p.name);
		name.href = p.url;
		name.title = p.name;
		info.appendChild(name);
		var price = el('div', 'pcard-price');
		price.appendChild(el('strong', '', p.price));
		if (p.regular) { price.appendChild(el('del', '', p.regular)); }
		if (off) { price.appendChild(el('span', 'pcard-off', '\u00b7 ' + off)); }
		info.appendChild(price);
		// Size, colour and other options (for products with variations: only what is in stock).
		if (p.options && p.options.length) {
			var opts = el('div', 'pcard-opts');
			p.options.forEach(function (o) {
				var s = el('span');
				s.appendChild(el('b', '', o.label + ': '));
				s.appendChild(document.createTextNode(o.values));
				opts.appendChild(s);
			});
			info.appendChild(opts);
		}
		if (p.out) { info.appendChild(el('span', 'pcard-stock', T.outOfStock)); }
		info.appendChild(cartButton(p, 'pcard-add'));
		top.appendChild(pic);
		top.appendChild(info);
		card.appendChild(top);
		if (p.desc) { card.appendChild(el('p', 'pcard-desc', p.desc)); }
		return card;
	}

	// "Add to cart" for simple products; a link to the product page for products with options.
	function cartButton(p, cls) {
		// A size, colour… to choose: the chat asks which one, then adds it (see add_to_cart on the server).
		if (p.choose && !p.cart) {
			var ab = askButton(tt('addToCart'), fill(tt('addAsk'), p), cls);
			ab.setAttribute('data-choose', String(p.id));
			return ab;
		}
		if (!p.cart || !C.cart || !C.cart.ajax) {
			return linkAct(p.kind === 'options' ? tt('viewOptions') : tt('viewProduct'), p.url, cls + ' is-link');
		}
		var b = el('button', cls, tt('addToCart'));
		b.type = 'button';
		b.setAttribute('data-pid', String(p.id));
		b.addEventListener('click', function () { addToCart(p, 1, b); });
		return b;
	}

	function linkAct(label, href, cls) {
		var a = el('a', cls, label);
		a.href = href;
		return a;
	}

	function actionRow(nodes) {
		var row = el('div', 'msg-actions');
		nodes.forEach(function (n) { row.appendChild(n); });
		return row;
	}

	// The visitor tapped a product: offer to add it to the cart (answered right here, no AI request).
	function pickProduct(p) {
		if (state.busy) { return; }
		stopSpeaking();
		var said = fill(tt('picked'), p);
		var canAdd = p.cart || p.choose;
		var offer = fill(canAdd ? tt('offerCart') : tt('offerView'), p);
		addBubble('user', said);
		var bubble = addBubble('bot', offer);
		bubble.appendChild(actionRow(canAdd
			? [cartButton(p, 'act primary'), linkAct(tt('viewProduct'), p.url, 'act')]
			: [linkAct(p.kind === 'options' ? tt('viewOptions') : tt('viewProduct'), p.url, 'act primary')]));
		remember(said, offer);
		scrollDown();
	}

	// Keep shop messages in the conversation, so the AI knows what was offered or added.
	function remember(userText, botText) {
		var last = state.history[state.history.length - 1];
		if (userText) {
			state.history.push({ role: 'user', content: userText }, { role: 'assistant', content: botText });
		} else if (last && last.role === 'assistant') {
			last.content += '\n\n' + botText;
		} else {
			state.history.push({ role: 'assistant', content: botText });
		}
		state.history = state.history.slice(-20);
		sset('aiba_history', state.history);
	}

	// Adds to the cart with WooCommerce's own AJAX endpoint (the same one the shop's buttons use).
	function addToCart(p, qty, btn) {
		if (!C.cart || !C.cart.ajax) { if (p.url) { location.href = p.url; } return; }
		if (btn) { btn.disabled = true; btn.textContent = T.adding; }
		var fd = new FormData();
		fd.append('product_id', String(p.id));
		fd.append('quantity', String(qty || 1));
		var failUrl = p.url || '';
		fetch(C.cart.ajax, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (res) { return res.json(); })
			.then(function (data) {
				if (!data || data.error || !data.fragments) {
					if (data && data.product_url) { failUrl = data.product_url; }
					throw new Error('cart');
				}
				refreshCart(data);
				// Every button for this product (card and message) now shows "Added to cart".
				var done = [].slice.call(wrap.querySelectorAll('[data-pid="' + String(p.id) + '"]'));
				if (btn && done.indexOf(btn) < 0) { done.push(btn); }
				done.forEach(function (x) { x.textContent = T.added; x.classList.add('is-done'); x.disabled = true; });
				addedBubble(p);
			})
			.catch(function () {
				if (btn) { btn.disabled = false; btn.textContent = T.addToCart; }
				var b = notice(T.cartError);
				if (failUrl) { b.appendChild(actionRow([linkAct(T.viewProduct, failUrl, 'act')])); }
				scrollDown();
			});
	}

	// "In your cart" with what comes next: View cart / Checkout.
	function addedBubble(p) {
		var text = fill(tt('addedToCart'), p);
		var bubble = addBubble('bot', text);
		showCartIcon();
		if (C.cart) {
			bubble.appendChild(actionRow([linkAct(tt('viewCart'), C.cart.cart, 'act'), linkAct(tt('checkout'), C.cart.checkout, 'act primary')]));
		}
		remember('', text);
		scrollDown();
	}

	// After the AI changed the cart on the server: reload the theme's mini-cart and cart count, and let a
	// removed product's "Added to cart" buttons be used again.
	function cartChanged(a) {
		showCartIcon();
		if (a.removed && a.product_id) {
			[].slice.call(wrap.querySelectorAll('[data-pid="' + String(a.product_id) + '"].is-done')).forEach(function (x) {
				x.textContent = T.addToCart;
				x.classList.remove('is-done');
				x.disabled = false;
			});
		}
		var url = (C.cart && C.cart.ajax) ? C.cart.ajax.replace('add_to_cart', 'get_refreshed_fragments') : '';
		if (url && url !== C.cart.ajax) {
			fetch(url, { method: 'POST', credentials: 'same-origin' })
				.then(function (res) { return res.json(); })
				.then(function (data) {
					Object.keys((data && data.fragments) || {}).forEach(function (sel) {
						try {
							document.querySelectorAll(sel).forEach(function (node) {
								var tmp = document.createElement('div');
								tmp.innerHTML = data.fragments[sel];
								if (tmp.firstElementChild) { node.replaceWith(tmp.firstElementChild); }
							});
						} catch (e) {}
					});
				})
				.catch(function () {});
		}
		if (window.jQuery) {
			try { window.jQuery(document.body).trigger('wc_fragment_refresh'); } catch (e) {}
		}
		// WooCommerce's block mini-cart (header badge) reloads the cart on this event, without opening its drawer.
		try { document.body.dispatchEvent(new CustomEvent('wc-blocks_removed_from_cart', { bubbles: true, cancelable: true })); } catch (e) {}
	}

	// Update the theme's mini-cart and cart count, like WooCommerce's own buttons do.
	function refreshCart(data) {
		Object.keys(data.fragments || {}).forEach(function (sel) {
			try {
				document.querySelectorAll(sel).forEach(function (node) {
					var tmp = document.createElement('div');
					tmp.innerHTML = data.fragments[sel];
					if (tmp.firstElementChild) { node.replaceWith(tmp.firstElementChild); }
				});
			} catch (e) {}
		});
		if (window.jQuery) {
			try { window.jQuery(document.body).trigger('added_to_cart', [data.fragments, data.cart_hash]); } catch (e) {}
		}
	}

	/* ---------- quick-reply buttons ---------- */

	// A button that sends a message for the visitor.
	function askButton(label, message, cls) {
		var b = el('button', cls, label);
		b.type = 'button';
		b.addEventListener('click', function () {
			if (state.busy) { return; }
			unlockSpeech();
			ask(message, false);
		});
		return b;
	}

	/* ---------- the forms on this page (sent with each question, so "this form" works) ---------- */

	// Form parts that mean a captcha the visitor has to solve themselves.
	var FORM_CAPTCHA = '.g-recaptcha:not([data-size="invisible"]), .h-captcha:not([data-size="invisible"]), .cf-turnstile, .wpforms-field-captcha, .gfield_captcha, .ginput_recaptcha, .frm-g-recaptcha:not([data-size="invisible"]), .forminator-g-recaptcha:not([data-size="invisible"]), .forminator-hcaptcha, .ff-el-recaptcha, .ff-el-hcaptcha, .ff-el-turnstile, .elementor-field-type-recaptcha';

	function wait(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
	function cssEsc(s) { return (window.CSS && CSS.escape) ? CSS.escape(String(s)) : String(s).replace(/(["\\\]\[])/g, '\\$1'); }
	function shown(n) { return !!(n && (n.offsetWidth || n.offsetHeight || n.getClientRects().length)); }

	// Which known form this is: "cf7-12", "wpforms-5", "gravity-2"… ('' for other forms).
	function formKeyOf(f) {
		var v, m, id = f.id || '', cls = String(f.className || '');
		if ((v = f.querySelector('input[name="_wpcf7"]'))) { return 'cf7-' + v.value; }
		if ((m = id.match(/^wpforms-form-(\d+)$/)) || (/wpforms-form/.test(cls) && (m = [0, f.getAttribute('data-formid')]) && m[1])) { return 'wpforms-' + m[1]; }
		if ((m = id.match(/^gform_(\d+)$/))) { return 'gravity-' + m[1]; }
		if (f.getAttribute('data-form_id') && /fluent/i.test(cls + id)) { return 'fluent-' + f.getAttribute('data-form_id'); }
		if ((m = id.match(/^forminator-module-(\d+)$/))) { return 'forminator-' + m[1]; }
		if (/elementor-form/.test(cls) && (v = f.querySelector('input[name="form_id"]'))) { return 'elementor-' + v.value; }
		if ((v = f.querySelector('input[name="form_id"]')) && /frm-show-form|frm_pro_form|frm-fluid-form/.test(cls)) { return 'formidable-' + v.value; }
		var nf = f.closest && f.closest('[id^="nf-form-"]');
		if (nf && (m = nf.id.match(/^nf-form-(\d+)-cont$/))) { return 'ninja-' + m[1]; }
		return '';
	}

	function skipForm(f) {
		if (f.querySelector('input[type="password"]') || f.getAttribute('role') === 'search') { return true; }
		if (f.querySelector('input[name="s"]') && f.querySelectorAll('input, select, textarea').length < 4) { return true; }
		return /\b(cart|checkout|woocommerce|comment-?form|login|register|search|variations_form|coupon)/i.test(String(f.className || '') + ' ' + (f.id || '') + ' ' + (f.getAttribute('action') || ''));
	}

	/* What is on this page, sent with every question so "this form" works. */
	function pageContext() {
		var out = { url: String(location.href).split('#')[0], title: String(document.title || '').slice(0, 120), forms: [] };
		if (C.forms === false) { return out; }
		try {
			[].slice.call(document.querySelectorAll('form')).slice(0, 15).forEach(function (f) {
				if (out.forms.length >= 4 || skipForm(f) || !shown(f)) { return; }
				var key = formKeyOf(f);
				if (key) { out.forms.push({ key: key }); return; }
				var s = readForm(f);
				if (s.fields.length) { out.forms.push(s); }
			});
		} catch (e) {}
		return out;
	}

	function cleanText(n) {
		if (!n) { return ''; }
		var c = n.cloneNode(true);
		[].slice.call(c.querySelectorAll('select, option, textarea, input, button, script, style, .screen-reader-text, .sr-only, .wpcf7-not-valid-tip, .description')).forEach(function (x) { x.remove(); });
		return String(c.textContent || '').replace(/\s+/g, ' ').replace(/\s*\*\s*$/, '').trim().slice(0, 140);
	}
	function labelOf(n) {
		var doc = n.ownerDocument, t;
		if (n.id) { var l = doc.querySelector('label[for="' + cssEsc(n.id) + '"]'); if (l && (t = cleanText(l))) { return t; } }
		var wrapL = n.closest && n.closest('label');
		if (wrapL && (t = cleanText(wrapL))) { return t; }
		if (n.getAttribute('aria-label')) { return n.getAttribute('aria-label'); }
		var box = n.closest && n.closest('.wpforms-field, .gfield, .ff-el-group, .frm_form_field, .forminator-field, .elementor-field-group, .nf-field-container, .form-group, .field, p, li');
		var lab = box && box.querySelector('label, legend, .gfield_label, .wpforms-field-label, .ff-el-input--label, .frm_primary_label, .forminator-label, .nf-field-label');
		return lab ? cleanText(lab) : '';
	}
	function groupLabel(n) {
		var box = n.closest && n.closest('fieldset, .wpforms-field, .gfield, .ff-el-group, .frm_form_field, .forminator-field, .elementor-field-group, .nf-field-container, .form-group, p');
		if (!box) { return ''; }
		var lab = box.querySelector('legend, .gfield_label, .wpforms-field-label, .ff-el-input--label, .frm_primary_label, .forminator-label, .nf-field-label');
		if (!lab) { lab = [].slice.call(box.querySelectorAll('label')).filter(function (l) { return !l.querySelector('input'); })[0]; }
		return lab ? cleanText(lab) : '';
	}
	function honeypot(n) {
		var s = (n.getAttribute('name') || '') + ' ' + (n.id || '') + ' ' + String(n.className || '');
		if (/honeypot|honey_pot|\bhp\b|\[hp\]|ak_hp|frm_verify|nf-field-hp/i.test(s)) { return true; }
		if (n.getAttribute('tabindex') === '-1' && n.getAttribute('autocomplete') === 'off') { return true; }
		return !!(n.closest && n.closest('[aria-hidden="true"], .gform_validation_container, .wpforms-field-hp, .frm_verify, [style*="display:none"], [style*="display: none"]'));
	}
	function readForm(f) {
		var fields = [], groups = {};
		[].slice.call(f.querySelectorAll('input, select, textarea')).forEach(function (n) {
			var type = (n.tagName === 'INPUT' ? (n.getAttribute('type') || 'text') : n.tagName).toLowerCase();
			var name = n.getAttribute('name');
			if (!name || /^(hidden|submit|button|image|reset|password)$/.test(type) || /captcha|nonce|token|_wpcf7/i.test(name) || honeypot(n)) { return; }
			var req = !!n.required || n.getAttribute('aria-required') === 'true';
			if (type === 'radio' || type === 'checkbox') {
				var ol = labelOf(n) || n.value;
				if (groups[name]) { groups[name].options.push({ value: n.value, label: ol }); groups[name].required = groups[name].required || req; return; }
				groups[name] = { name: name, label: groupLabel(n), type: type, required: req, multiple: type === 'checkbox', options: [{ value: n.value, label: ol }] };
				fields.push(groups[name]);
				return;
			}
			var map = { email: 'email', tel: 'tel', number: 'number', date: 'date', time: 'time', 'datetime-local': 'datetime', url: 'url', file: 'file', textarea: 'textarea' };
			var fl = { name: name, label: labelOf(n) || n.getAttribute('placeholder') || name, type: map[type] || 'text', required: req };
			if (n.tagName === 'SELECT') {
				fl.type = 'select';
				fl.multiple = !!n.multiple;
				fl.options = [].slice.call(n.options).filter(function (o) { return o.value !== ''; }).slice(0, 60).map(function (o) { return { value: o.value, label: String(o.text || o.value).trim() }; });
			}
			fields.push(fl);
		});
		fields.forEach(function (fl) {
			if (fl.type === 'checkbox' && fl.options.length === 1) {
				var t = fl.options[0].label || fl.label;
				fl.label = t;
				fl.type = /accept|agree|consent|terms|privacy|policy|gdpr/i.test(t) ? 'consent' : 'yesno';
				fl.options = [];
				fl.multiple = false;
			}
		});
		var btn = f.querySelector('button[type="submit"], input[type="submit"], button:not([type])');
		return { id: f.id || '', title: f.getAttribute('aria-label') || '', fields: fields.slice(0, 30), captcha: f.querySelector(FORM_CAPTCHA) ? 'visible' : '', submit: btn ? String(btn.value || btn.textContent || '').trim().slice(0, 60) : '' };
	}

	/* ---------- booking appointments (AIBA_Booking) ---------- */

	T.bookOpen = T.bookOpen || 'Open {label}';
	T.bookOpenNote = T.bookOpenNote || 'Opens in a new tab. Pick a time there.';
	T.bookFilled = T.bookFilled || 'Your name and email are already filled in.';
	LANG_TEXT.hi.bookOpen = '{label} खोलें';
	LANG_TEXT.hi.bookOpenNote = 'नए टैब में खुलेगा। वहाँ समय चुनें।';
	LANG_TEXT.hi.bookFilled = 'आपका नाम और ईमेल पहले से भरा है।';

	function bookCard(cls, title) {
		var card = el('div', 'ocard rcard xcard bcard ' + cls);
		card.appendChild(el('div', 'ocard-title', title));
		return card;
	}

	// A booking page of another company (Calendly, Acuity…): opened in a new tab, details filled in where possible.
	function bookLinkCard(v) {
		var card = bookCard('bcard-link', v.title || v.label || '');
		card.appendChild(el('p', 'xcard-note', tt('bookOpenNote') + (v.filled ? ' ' + tt('bookFilled') : '')));
		var row = el('div', 'rcard-actions');
		var a = linkAct(tt('bookOpen').split('{label}').join(v.label || ''), v.url, 'ocard-btn rcard-confirm');
		a.target = '_blank';
		a.rel = 'noopener';
		row.appendChild(a);
		card.appendChild(row);
		return card;
	}

	function showBooking(v) {
		if (!v || !v.mode) { return null; }
		var card = v.mode === 'link' && v.url ? bookLinkCard(v) : null;
		if (card) { msgs.appendChild(card); }
		return card;
	}

	/* ---------- talking to the server ---------- */

	// `timeoutMs`: give up waiting after this long (the error then has no status, like a dropped connection).
	function request(path, body, isForm, timeoutMs) {
		var headers = {};
		if (!isForm) { headers['Content-Type'] = 'application/json'; }
		if (C.nonce) { headers['X-WP-Nonce'] = C.nonce; }
		var ctrl = (timeoutMs && window.AbortController) ? new AbortController() : null;
		var timer = ctrl ? setTimeout(function () { ctrl.abort(); }, timeoutMs) : 0;
		var opts = {
			method: 'POST',
			headers: headers,
			body: isForm ? body : JSON.stringify(body),
			credentials: 'same-origin'
		};
		if (ctrl) { opts.signal = ctrl.signal; }
		return fetch(C.rest + path, opts).then(function (res) {
			clearTimeout(timer);
			return res.json().catch(function () { return {}; }).then(function (data) {
				if (!res.ok) {
					// A cached page can carry an expired login nonce — retry as a normal visitor.
					if (res.status === 403 && data && data.code === 'rest_cookie_invalid_nonce' && C.nonce) {
						C.nonce = '';
						return request(path, body, isForm);
					}
					var err = new Error((data && data.message) || T.error);
					err.status = res.status;
					throw err;
				}
				return data;
			});
		}, function () {
			clearTimeout(timer);
			throw new Error(navigator.onLine === false ? T.offline : T.error);
		});
	}

	function ask(text, viaVoice, keepSpeech) {
		text = String(text || '').trim();
		if (!text || state.busy) { return; }
		heardBefore = null;
		clearTimeout(heardTimer);
		// Voice: the first part of a sentence the customer paused in (answered with silence) is joined to the rest.
		if (viaVoice && voiceCarry && Date.now() - voiceCarry.at < 20000) { text = voiceCarry.text + ' ' + text; }
		voiceCarry = null;
		if (!viaVoice) { endConvo(); } // typing a question ends voice chat
		var wasConvo = state.convo;
		convoStatus('thinking');
		if (!keepSpeech) { stopSpeaking(); }
		input.value = '';
		autosize();
		var userBubble = addBubble('user', text);
		var typing = addTyping();
		setBusy(true);
		var ok = false, silent = false;

		var past = state.history.slice(-10).map(function (h) { return { role: h.role, content: h.content }; });
		request('chat', { message: text, history: past, voice: !!viaVoice, lang: state.voiceLang || '', session: sid, page: pageContext() })
			.then(function (data) {
				typing.remove();
				if ((data.actions || []).some(function (a) { return a && a.type === 'silent'; })) {
					// Not a question (a pause, a filler word, noise or half a sentence): no answer, keep listening.
					userBubble.remove();
					if (viaVoice) { voiceCarry = { text: text, at: Date.now() }; }
					silent = true;
					ok = true;
					return;
				}
				var reply = data.reply || T.error;
				var shown = (data.products || []).slice(0, 3);
				var entry = { role: 'assistant', content: reply };
				if (shown.length) { entry.products = shown; }
				var related = shown.length ? (data.related || []).slice(0, 3) : [];
				if (related.length) { entry.related = related; }
				state.history.push({ role: 'user', content: text }, entry);
				state.history = state.history.slice(-20);
				sset('aiba_history', state.history);
				var answer = addBubble('bot', reply);
				// The products the answer talks about, as cards with picture, description, price and Add to cart.
				if (shown.length) {
					msgs.appendChild(productList(shown, ''));
					if (related.length) { msgs.appendChild(productList(related, T.relatedTitle)); }
					msgs.scrollTop += answer.getBoundingClientRect().top - msgs.getBoundingClientRect().top - 8; // keep the answer in view
				}
				// Booking: a link to the booking page.
				if (data.booking && showBooking(data.booking)) {
					msgs.scrollTop += answer.getBoundingClientRect().top - msgs.getBoundingClientRect().top - 8;
				}

				var lang = data.lang || detectLang(reply) || state.voiceLang || document.documentElement.lang || 'en-US';
				if (data.lang) { state.learnedLang = data.lang; sset('aiba_learned_lang', data.lang); }
				var stopped = wasConvo && !state.convo; // the visitor ended voice chat while waiting
				if (!stopped && state.speakOn && (C.voice.speak === 'always' || (C.voice.speak === 'voice' && viaVoice))) {
					speak(reply, lang);
				}
				// Opening another page ends voice chat; otherwise listen again once the reply has been read out.
				if (handleActions(data.actions || [])) {
					if (state.convo) { sset('aiba_convo', Date.now()); } // the next page offers to carry on
					endConvo();
				} else { ok = true; }
			})
			.catch(function (err) {
				typing.remove();
				notice(err.message || T.error);
				endConvo(); // don't keep listening while the AI service is failing (protects the API quota)
			})
			.then(function () {
				setBusy(false);
				if (ok && viaVoice) { if (silent) { noSpeech(); } else { convoNext(); } }
			});
	}

	function setBusy(b) {
		b = !!b;
		state.busy = b;
		sendBtn.disabled = b;
		micBtn.disabled = b && !state.recording;
		wrap.classList.toggle('is-busy', b);
	}

	function handleActions(actions) {
		var leaving = false;
		actions.forEach(function (a) {
			if (a && a.type === 'open' && a.url && sameSite(a.url)) {
				leaving = true;
				notice(T.opening + ' ' + (a.label || shortUrl(a.url)) + '…');
				setTimeout(function () { location.href = a.url; }, 1600);
			} else if (a && a.type === 'add_to_cart' && a.product_id) {
				// The AI was asked to add a product: add it to the visitor's cart right here.
				addToCart({ id: a.product_id, name: a.name || '', url: a.url || '', cart: true }, a.quantity || 1, null);
			} else if (a && a.type === 'cart_added' && a.product_id) {
				// Added on the server with the chosen size, colour…: show it in the page's mini-cart, then what's next.
				cartChanged(a);
				addedBubble({ id: a.product_id, name: a.name || '', url: a.url || '' });
			} else if (a && a.type === 'cart_changed') {
				// The AI changed a quantity or removed a product: show the new cart on the page.
				cartChanged(a);
			}
		});
		return leaving;
	}

	form.addEventListener('submit', function (e) {
		e.preventDefault();
		unlockSpeech();
		ask(input.value, false);
	});
	function autosize() {
		// box-sizing is border-box, so add the borders — otherwise a scrollbar appears on a single line.
		input.style.height = 'auto';
		var full = input.scrollHeight + (input.offsetHeight - input.clientHeight);
		input.style.height = Math.min(full, 120) + 'px';
		input.style.overflowY = full > 120 ? 'auto' : 'hidden';
	}
	input.addEventListener('input', autosize);

	/* ---------- keyboard ---------- */

	/*
	 * Keys typed in the chat must never reach the website's own scripts.
	 * The widget lives in a shadow root, so to page scripts every key pressed here looks like it came from
	 * the <div id="aiba-root"> host, not from a text box. Many themes and plugins (smooth scrolling, sliders,
	 * lightboxes, video players, hotkeys) cancel Space, comma, arrow or Page keys when the target isn't a
	 * text field — so spaces and commas typed in the chat disappeared.
	 *
	 *  1. assets/key-guard.js is printed at the very top of <head>, before any theme script. It stops every
	 *     key event that comes from the widget and hands it straight to handleKey() below.
	 *  2. If the guard isn't on the page (e.g. an old cached page), the listeners at the bottom of this
	 *     section stop the event at the widget's edge instead.
	 *  3. If something still cancelled a typed character before the widget saw it, restoreChar() types it.
	 */
	function handleKey(e) {
		if (e.__aibaDone) { return; }
		e.__aibaDone = true;
		var t = e.composedPath ? e.composedPath()[0] : e.target;
		if (e.type === 'keydown') {
			if (e.key === 'Escape' && state.open) {
				setOpen(false, true);
				return;
			}
			if (t === input && e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
				e.preventDefault();
				unlockSpeech();
				ask(input.value, false);
				return;
			}
		}
		if (t === input && (e.type === 'keydown' || e.type === 'keypress')) {
			restoreChar(e);
		}
	}

	// A cancelled keydown never fires keypress, so a character can't be typed twice.
	function restoreChar(e) {
		if (!e.defaultPrevented || e.isComposing || e.ctrlKey || e.metaKey || e.altKey) { return; }
		var ch = e.key === 'Spacebar' ? ' ' : e.key;
		if (typeof ch !== 'string' || ch.length !== 1) { return; } // only printable characters
		var start = input.selectionStart, end = input.selectionEnd;
		if (typeof input.setRangeText === 'function') {
			input.setRangeText(ch, start, end, 'end');
		} else {
			input.value = input.value.slice(0, start) + ch + input.value.slice(end);
			input.selectionStart = input.selectionEnd = start + 1;
		}
		autosize();
	}

	window.__aibaKey = handleKey;
	['keydown', 'keypress', 'keyup', 'beforeinput'].forEach(function (type) {
		wrap.addEventListener(type, function (e) { e.stopPropagation(); handleKey(e); });
	});

	/* ---------- reading answers aloud ---------- */

	var synth = window.speechSynthesis;
	var unlocked = false;

	/*
	 * One AudioContext for the whole chat, started from a tap. Safari (and iPhone/iPad) only let sound
	 * analysis start inside a tap: a context made later, e.g. when the voice chat listens again by itself
	 * after a reply, stays suspended and hears nothing. So the context is made on the first tap, kept,
	 * and resumed on every later tap.
	 */
	var sharedCtx = null;
	function unlockAudio() {
		var AC = window.AudioContext || window.webkitAudioContext;
		if (!AC || !C.voice.input) { return; }
		try {
			if (!sharedCtx || sharedCtx.state === 'closed') {
				sharedCtx = new AC();
				sharedCtx.onstatechange = function () { dbg('audio ' + (sharedCtx ? sharedCtx.state : '-')); };
				dbg('audio made: ' + sharedCtx.state + ', ' + sharedCtx.sampleRate + ' Hz');
			}
			if (sharedCtx.state !== 'running' && sharedCtx.resume) { sharedCtx.resume().then(function () {}, function () {}); }
		} catch (e) { sharedCtx = null; dbg('audio error: ' + e.message); }
	}

	function unlockSpeech() {
		unlockAudio();
		// iOS only allows speech that starts from a tap, so "warm up" the voice on the first tap.
		if (unlocked || !synth || C.voice.speak === 'off') { return; }
		unlocked = true;
		try { var u = new SpeechSynthesisUtterance(' '); u.volume = 0; synth.speak(u); } catch (e) {}
	}
	var speechDone = true, speakId = 0, lastUtter = null;
	var spoken = null, lastSpokenText = ''; // the reply being read out, in pieces
	function stopSpeaking() {
		speakId++;
		speechDone = true;
		clearTimeout(chainTimer);
		if (!synth) { return; }
		// Safari ignores a cancel while paused, and on iPhone a single cancel sometimes leaves the current
		// sentence playing: resume first, cancel, and cancel once more a moment later.
		try { if (synth.paused) { synth.resume(); } } catch (e) {}
		try { synth.cancel(); } catch (e) {}
		if (APPLE) { setTimeout(function () { try { if (synth.speaking || synth.pending) { synth.cancel(); } } catch (e) {} }, 60); }
	}
	var chainTimer = null;

	// The browser didn't allow reading aloud (a new page that hasn't been tapped yet, e.g. on an iPhone): pause the
	// voice chat and keep the answer, so it is read out right after the visitor taps "Tap to continue".
	var blockedSpeech = null;
	function speechBlocked(sp) {
		if (!state.convo) { return; }
		blockedSpeech = { text: sp.chunks.join(' '), lang: sp.lang, at: Date.now() };
		stopSpeaking();
		endConvo(T.voicePaused);
	}

	/*
	 * One voice per language for the whole chat. Browsers load their list of voices a moment after the page
	 * opens: a reply spoken before that used the system's default voice (often a different one, e.g. male)
	 * and later replies the chosen one. So wait for the list, choose once, and keep using that voice.
	 */
	function voicesReady(cb) {
		if ((synth.getVoices() || []).length) { cb(); return; }
		var done = false;
		function go() {
			if (done) { return; }
			done = true;
			if (synth.removeEventListener) { synth.removeEventListener('voiceschanged', go); }
			cb();
		}
		if (synth.addEventListener) { synth.addEventListener('voiceschanged', go); }
		setTimeout(go, 1500); // some browsers never send the event
	}

	function pickVoice(lang) {
		var voices = synth.getVoices() || [];
		var l = String(lang || '').toLowerCase().replace('_', '-');
		var base = l.split('-')[0];
		// The region picked in the language menu or settings (e.g. en-GB) wins for that language.
		var pref = String(state.voiceLang || '').toLowerCase().replace('_', '-');
		if (pref.indexOf('-') > 0 && pref.split('-')[0] === base) { l = pref; }
		// The voice already used for this language in this chat, so every reply sounds the same.
		var key = 'aiba_voice2_' + (l === pref ? pref : base);
		var kept = sget(key, '');
		if (kept) {
			var again = voices.filter(function (v) { return (v.voiceURI || v.name) === kept; });
			if (again.length) { return again[0]; }
		}
		var same = voices.filter(function (v) { return String(v.lang || '').toLowerCase().split(/[-_]/)[0] === base; });
		if (!same.length) { return null; }
		// A woman's voice first (any region of the language), then voices not known to be male; natural ones first.
		same.sort(function (a, b) { return voiceScore(b, l) - voiceScore(a, l); });
		var pick = same[0];
		sset(key, pick.voiceURI || pick.name);
		return pick;
	}

	/*
	 * Browsers don't say whether a voice is female, so known voice names decide: Google "UK English Female",
	 * "US English" and Hindi, Microsoft Neerja / Swara / Heera / Kalpana / Sonia / Aria / Jenny, Apple Samantha /
	 * Veena / Lekha / Isha, and so on. Known male and novelty voices come last: they are used only when the
	 * device has no other voice for the language.
	 */
	var FEMALE_VOICE = /female|woman|google us english|google हिन्दी|google hindi|\b(zira|aria|jenny|sonia|libby|maisie|natasha|clara|emma|ava|michelle|ana|neerja|swara|kalpana|heera|ananya|aarohi|kiyara|isha|veena|lekha|samantha|karen|moira|tessa|fiona|victoria|allison|susan|serena|kate|kathy|martha|catherine|zoe|nicky|joanna|salli|kimberly|ivy|kendra|raveena|aditi|kajal|hazel|heather|linda|amy|olivia|ruth|elsa|jane|laura|nancy|sapna|priya|shruti|sangeeta)\b/i;
	var OTHER_VOICE = /\bmale\b|\b(david|mark|guy|ryan|thomas|george|james|daniel|alex|fred|rishi|hemant|madhur|prabhat|ravi|aaron|arthur|gordon|oliver|tom|reed|ralph|junior|albert|bruce|aditya|kunal|rehaan|prakash|christopher|eric|roger|steffan|brian|andrew|davis|tony|jason|brandon|liam|elliot|connor|william|matthew|jacob|ethan|noah|sam|rocko|eddy|grandpa|grandma|sandy|shelley|flo|bahh|bells|boing|bubbles|cellos|jester|organ|superstar|trinoids|whisper|wobble|zarvox|bad news|good news)\b/i;
	function voiceScore(v, l) {
		var id = (v.name || '') + ' ' + (v.voiceURI || '');
		var s = FEMALE_VOICE.test(id) ? 100 : (OTHER_VOICE.test(id) ? -100 : 0);
		if (String(v.lang || '').toLowerCase().replace('_', '-') === l) { s += 10; }
		if (/natural|online|google|enhanced|premium|neural/i.test(v.name || '')) { s += 5; }
		// Apple devices: voices built into the device are reliable; Chrome's online Google voices can stay silent there.
		if (APPLE && v.localService) { s += 20; }
		return s;
	}

	function speak(text, lang) {
		if (!synth || !window.SpeechSynthesisUtterance) { return; }
		stopSpeaking();
		// `text` can also be a list of { text, lang } lines in different languages:
		// the device voice then reads each line with a woman's voice for that line's language.
		var parts = null;
		if (Object.prototype.toString.call(text) === '[object Array]') {
			parts = text.filter(function (p) { return p && p.text; });
			if (!parts.length) { return; }
			text = parts.map(function (p) { return p.text; }).join(' ');
			lang = lang || parts[0].lang;
		}
		var clean = String(text)
			.replace(/\[([^\]]+)\]\((https?:[^)]+)\)/g, '$1')
			.replace(/https?:\/\/\S+/g, '')
			.replace(/[*_#`>|]/g, '')
			.replace(/^\s*(?:[-•]|\d+[.)])\s+/gm, '')
			.replace(/\s+/g, ' ')
			.trim();
		if (!clean) { return; }
		lastSpokenText = clean;
		spoken = null;
		speechDone = false; // voice chat listens again only after this reply has been read out
		if (!synth || !window.SpeechSynthesisUtterance) { speechDone = true; return; }
		// Speak in short pieces — some browsers stop long sentences halfway.
		var chunks = splitSpeech(clean, 180, 180), langs = null;
		if (parts) {
			chunks = []; langs = [];
			parts.forEach(function (p) {
				var t = String(p.text).replace(/\s+/g, ' ').trim();
				if (t) { splitSpeech(t, 180, 180).forEach(function (c) { chunks.push(c); langs.push(p.lang || lang); }); }
			});
		}
		dbg('speak: browser voice, ' + chunks.length + ' piece(s)' + (langs ? ' (' + langs.join(', ') + ')' : ''));
		var waitId = speakId;
		var micWasOpen = APPLE && !!stream && !state.recording;
		if (micWasOpen) { closeStream(); }
		voicesReady(function () {
			if (waitId !== speakId) { return; } // stopped, or a newer reply, in the meantime
			spoken = { chunks: chunks, lang: lang, voice: pickVoice(lang), idx: 0 };
			if (langs) {
				// Each line with a woman's voice for its own language. A line the device has no voice for is left out
				// (another voice would read it wrongly), unless the device lists no voices at all.
				var vs = langs.map(function (l) { return pickVoice(l); });
				if (vs.some(function (v) { return !!v; })) {
					var keepC = [], keepV = [], keepL = [];
					vs.forEach(function (v, k) { if (v) { keepC.push(chunks[k]); keepV.push(v); keepL.push(langs[k]); } });
					spoken.chunks = keepC; spoken.voices = keepV; spoken.langs = keepL;
				} else { spoken.langs = langs; }
				dbg('voices: ' + spoken.chunks.map(function (c, k) { return (spoken.langs[k] || '') + '=' + (spoken.voices && spoken.voices[k] ? spoken.voices[k].name : 'default'); }).join(', '));
			}
			// A short gap: Chrome drops speech started right after a cancel, and Apple devices need a moment to move
			// the sound back to the loudspeaker after the microphone is closed.
			setTimeout(function () { if (waitId === speakId) { queueSpeech(0); } }, micWasOpen ? 350 : 80);
		});
		return true;
	}

	// Reads the reply from piece `from` on (also used to carry on after a noise interrupted it).
	/*
	 * The pieces are read one after another, each queued only when the previous one has ended, so there is
	 * never more than one in the browser's queue. iPhones can't reliably cancel a queue of several pieces (the
	 * reply carries on after a tap on the mic); with one piece at a time a cancel really stops it.
	 */
	function queueSpeech(from) {
		var sp = spoken;
		if (!sp || !synth) { return; }
		var id = ++speakId;
		speechDone = false;
		if (synth.paused) { try { synth.resume(); } catch (e) {} } // Chrome can get stuck paused
		function piece(i) {
			if (id !== speakId || !spoken) { return; }
			if (i >= sp.chunks.length) { sp.idx = i; speechDone = true; return; } // the whole reply has been read out
			var u = new SpeechSynthesisUtterance(sp.chunks[i].trim());
			// The voice's own language: when they differ, iPhones read some sentences with another voice.
			var pv = sp.voices ? sp.voices[i] : sp.voice, pl = sp.langs ? sp.langs[i] : sp.lang;
			if (pv) { u.voice = pv; u.lang = pv.lang; } else { u.lang = pl; }
			var ended = false, startedAt = 0, queuedAt = Date.now();
			function next() {
				if (ended) { return; }
				ended = true;
				clearTimeout(chainTimer);
				if (id !== speakId) { return; }
				pieceGapUntil = Date.now() + 1200; // the short quiet between two pieces is not the end of the reply
				chainTimer = setTimeout(function () { piece(i + 1); }, 40); // Chrome drops speech started right after an end
			}
			u.addEventListener('error', function (e) { if (e && e.error === 'not-allowed' && id === speakId) { ended = true; speechBlocked(sp); } });
			u.onstart = function () {
				if (id !== speakId) { return; }
				sp.idx = i;
				sp.pos = 0;
				sp.posIdx = i;
				startedAt = Date.now();
				if (!sp.startedAt) { sp.startedAt = Date.now(); } // when the sound really starts (talk-over detection)
			};
			u.onend = next;
			// Where it is reading, so a reply stopped by a noise carries on from that sentence, not from the start of the piece.
			u.onboundary = function (e) { if (id === speakId && e && e.charIndex > 0) { sp.pos = e.charIndex; sp.posIdx = i; } };
			u.onerror = function (e) { if (!e || e.error !== 'not-allowed') { next(); } };
			lastUtter = u; // keep a reference, or some browsers drop the end event
			// Some browsers never send the end event: once the device has gone quiet, carry on anyway.
			clearTimeout(chainTimer);
			(function watch() {
				if (ended || id !== speakId) { return; }
				var talking = !!(synth.speaking || synth.pending);
				if (startedAt && !talking && Date.now() - startedAt > 600) { next(); return; }
				if (!startedAt && Date.now() - queuedAt > 8000) { next(); return; } // never started (voice unavailable)
				chainTimer = setTimeout(watch, 250);
			})();
			synth.speak(u);
		}
		piece(from);
	}
	var pieceGapUntil = 0;
	// Whether the device is still reading a reply (including the short quiet between two pieces of it).
	function stillTalking() {
		return !!(synth && (synth.speaking || synth.pending)) || (!speechDone && Date.now() < pieceGapUntil);
	}

	// Text split into pieces at sentence ends: the first piece short (`first` characters) so the reply starts
	// sooner, the others up to `rest` characters.
	function splitSpeech(clean, first, rest) {
		var parts = clean.match(/[^.!?।۔。！？]+[.!?।۔。！？]*/g) || [clean];
		var out = [], cur = '';
		parts.forEach(function (p) {
			var max = out.length ? rest : first;
			if ((cur + p).length > max && cur.trim()) { out.push(cur); cur = p; } else { cur += p; }
		});
		if (cur.trim()) { out.push(cur); }
		return out;
	}

	function resumeSpeaking() {
		if (!spoken || spoken.idx >= spoken.chunks.length) { return false; }
		spoken.startedAt = 0; // learn the reply's loudness again once it carries on
		if (!synth) { return false; }
		// Carry on from the start of the sentence it was reading (not from the start of the whole piece).
		var sp = spoken, c = String(sp.chunks[sp.idx] || '').trim();
		if (sp.posIdx === sp.idx && sp.pos > 0 && sp.pos < c.length) {
			var head = c.slice(0, sp.pos);
			var cut = Math.max(head.lastIndexOf('. '), head.lastIndexOf('! '), head.lastIndexOf('? '), head.lastIndexOf('। '));
			if (cut > 0) { sp.chunks[sp.idx] = c.slice(cut + 2); }
		}
		sp.pos = 0;
		try { synth.cancel(); } catch (e) {}
		queueSpeech(sp.idx);
		return true;
	}
	if (synth && synth.addEventListener) { synth.addEventListener('voiceschanged', function () { synth.getVoices(); }); }
	if (synth) { try { synth.getVoices(); } catch (e) {} } // start loading the voices now, before the first reply

	function updateSpeakBtn() {
		var label = state.speakOn ? T.speakOn : T.speakOff;
		speakBtn.innerHTML = (state.speakOn ? ICON.speakOn : ICON.speakOff) + '<span class="mi-label"></span>';
		speakBtn.querySelector('.mi-label').textContent = label;
		speakBtn.setAttribute('aria-label', label);
		speakBtn.title = label;
		speakBtn.setAttribute('aria-pressed', state.speakOn ? 'true' : 'false');
	}
	if (C.voice.speak === 'off' || !synth) {
		speakBtn.hidden = true;
	} else {
		updateSpeakBtn();
		speakBtn.addEventListener('click', function () {
			state.speakOn = !state.speakOn;
			lset('aiba_speak', state.speakOn ? '1' : '0');
			if (!state.speakOn) { stopSpeaking(); } else { unlockSpeech(); }
			updateSpeakBtn();
		});
	}

	/* Guess the language from the script, if the AI didn't say. */
	function detectLang(t) {
		var map = [
			[/[ऀ-ॿ]/, 'hi-IN'], [/[ঀ-৿]/, 'bn-IN'], [/[਀-੿]/, 'pa-IN'],
			[/[઀-૿]/, 'gu-IN'], [/[஀-௿]/, 'ta-IN'], [/[ఀ-౿]/, 'te-IN'],
			[/[ಀ-೿]/, 'kn-IN'], [/[ഀ-ൿ]/, 'ml-IN'], [/[؀-ۿ]/, 'ar-SA'], [/[\u0590-\u05ff]/, 'he-IL'],
			[/[぀-ヿ]/, 'ja-JP'], [/[가-힯]/, 'ko-KR'], [/[一-鿿]/, 'zh-CN'],
			[/[Ѐ-ӿ]/, 'ru-RU'], [/[฀-๿]/, 'th-TH']
		];
		for (var i = 0; i < map.length; i++) { if (map[i][0].test(t)) { return map[i][1]; } }
		return '';
	}

	/* ---------- voice input ---------- */

	var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
	var canRecord = !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia && window.MediaRecorder);
	var hasServer = !!(C.voice.server && canRecord);

	/*
	 * How to listen:
	 *  - "server":  record, then the server transcribes and detects the language itself (Hindi, English, both
	 *               mixed, Tamil…), waits for the end of the sentence and returns nothing for background noise.
	 *  - "browser": the browser's own recognition. It must be told one language (mixed Hindi and English comes
	 *               out wrong), stops at the first pause and on Android fights the page for the microphone, so
	 *               "auto" uses it only where a recording can't be made or sent.
	 */
	function voiceMode() {
		if (!C.voice.input) { return 'none'; }
		var e = C.voice.engine;
		if (state.forceServer && hasServer) { return 'server'; }
		// Safari / iPhone / iPad: record and let the server transcribe (see SAFARI); the browser's own
		// recognition is used there only when the server can't transcribe.
		if (SAFARI && hasServer && e !== 'browser') { return 'server'; }
		if (e === 'browser') { return SR ? 'browser' : (hasServer ? 'server' : 'none'); }
		if (e === 'auto') {
			if (hasServer) { return 'server'; }
			return SR ? 'browser' : 'none';
		}
		return hasServer ? 'server' : (SR ? 'browser' : 'none');
	}
	if (!C.voice.input) { micBtn.hidden = true; }
	dbg('start: apple=' + APPLE + ' ios=' + IOS + ' safari=' + SAFARI + ' listen=' + voiceMode() + ' voice=browser play=' + PLAY
		+ ' recognition=' + !!SR + ' recorder=' + canRecord + ' transcribe=' + (C.voice.server || '-') + ' continuous=' + !!C.voice.continuous + ' talkover=' + !!C.voice.bargeIn);

	var rec = null, recText = '', recError = '';
	var media = null, chunks = [], stream = null, stopTimer = null, silenceTimer = null, audioCtx = null;
	var discard = false, recHeard = false, watching = false, waitTimer = null, convoHeardAt = 0;
	var idleMs = Math.max(15, parseInt(C.voice.idle, 10) || 60) * 1000;

	function setRecording(on, placeholder) {
		state.recording = on;
		wrap.classList.toggle('is-recording', on);
		micBtn.innerHTML = on ? ICON.stop : ICON.mic;
		micBtn.setAttribute('aria-label', on ? T.stopMic : T.mic);
		micBtn.title = on ? T.stopMic : T.mic;
		// In voice chat the big microphone shows what is happening, so the box only offers typing instead.
		input.placeholder = state.convo ? vbt('vmType', T.vmType) : (placeholder || T.placeholder);
		if (!on) { vbHeard(false); }
		if (on) { convoStatus('listening'); } else if (state.convo) { vbPaint(); }
	}

	micBtn.addEventListener('click', function () {
		dbg('mic tapped' + (state.recording ? ' (stop)' : '') + (stillTalking() ? ' (interrupt)' : ''));
		unlockSpeech();
		if (state.recording) { stopRecording(); return; } // stop now and send what was said
		if (state.busy) { return; }
		stopSpeaking(); // in voice chat, tapping the mic while a reply is read out interrupts it
		cancelBarge();
		clearInterval(waitTimer);
		if (voiceMode() === 'none') { notice(T.noVoice); return; }
		if (C.voice.continuous && !state.convo) { startConvo(); }
		listen();
	});

	function listen() {
		var mode = voiceMode();
		discard = false;
		dbg('listen: ' + mode + (state.convo ? ' (voice chat)' : ''));
		if (mode === 'browser') { startBrowser(); }
		else if (mode === 'server') { startServer(); }
		else { endConvo(); notice(T.noVoice); }
	}

	/* ---------- continuous voice chat ---------- */

	/*
	 * One tap on the mic starts a voice chat: the visitor speaks, the answer is read out, and the chat
	 * listens again by itself. It ends with the "End voice chat" button, when the chat is closed or the
	 * visitor types, after C.voice.idle seconds without speech, or if the AI service fails.
	 */
	function startConvo() {
		state.convo = true;
		convoHeardAt = Date.now();
		wrap.classList.add('is-convo');
		voiceBar.hidden = false;
		if (!state.recording) { input.placeholder = vbt('vmType', T.vmType); }
		convoStatus('listening');
	}

	function endConvo(message) {
		if (!state.convo) { return; }
		state.convo = false;
		discard = true;
		clearInterval(waitTimer);
		cancelBarge();
		wrap.classList.remove('is-convo');
		voiceBar.hidden = true;
		vbHeard(false);
		if (!state.recording) { input.placeholder = T.placeholder; }
		if (state.recording) { cancelRecording(); }
		closeStream();
		if (message) { notice(message); }
		// Paused while the chat is minimized (quiet for a while, or the tab was hidden): the chat button offers to carry on.
		voiceResume = !!message && !state.open;
		updateLauncher();
	}

	function convoStatus(s) {
		if (!state.convo) { return; }
		voiceBar.setAttribute('data-state', s);
		// Devices that can't listen while they talk (iPhone with the device voice): while the answer is read the
		// bar becomes a big "tap here to ask" button; a tap stops the answer and listens (see the voiceBar click).
		var tap = s === 'speaking' && !bargeOn();
		if (tap) { voiceBar.setAttribute('data-tap', ''); } else { voiceBar.removeAttribute('data-tap'); }
		if (s !== 'listening') { vbHeard(false); }
		vbPaint();
		vbEnd.textContent = vbt('end', T.endVoice);
		updateLauncher();
	}

	/*
	 * The big microphone: red and rippling while it listens, a ring that grows with the customer's voice once
	 * they speak, a spinning ring while the answer is prepared, and moving sound bars while it is read out.
	 * The text under it says what is happening and what the customer can do.
	 */
	function vbPaint() {
		var s = voiceBar.getAttribute('data-state') || 'listening';
		var heard = voiceBar.hasAttribute('data-heard'), tap = voiceBar.hasAttribute('data-tap');
		var text, hint, label;
		if (s === 'speaking') {
			text = vbt('vmSpeaking', T.vmSpeaking);
			hint = tap ? vbt('vmHintTap', T.vmHintTap) : vbt('vmHintTalk', T.vmHintTalk);
			label = vbt('vmMicTalk', T.vmMicTalk);
		} else if (s === 'thinking') {
			text = vbt('vmThinking', T.vmThinking);
			hint = vbt('vmHintThinking', T.vmHintThinking);
			label = text;
		} else {
			text = heard ? vbt('vmHearing', T.vmHearing) : vbt('vmListen', T.vmListen);
			hint = heard ? vbt('vmHintHearing', T.vmHintHearing) : vbt('vmHintListen', T.vmHintListen);
			label = state.recording ? vbt('vmMicSend', T.vmMicSend) : vbt('vmMicTalk', T.vmMicTalk);
		}
		if (vbText.textContent !== text) { vbText.textContent = text; }
		if (vbHint.textContent !== hint) { vbHint.textContent = hint; }
		vbMic.setAttribute('aria-label', label);
		vbMic.title = label;
		vbMic.disabled = s === 'thinking';
	}

	/* The customer's voice was heard (on) or the recording ended (off). */
	function vbHeard(on) {
		if (!on) { voiceBar.style.setProperty('--lvl', '0'); }
		if (on === voiceBar.hasAttribute('data-heard')) { return; }
		if (on) { voiceBar.setAttribute('data-heard', ''); } else { voiceBar.removeAttribute('data-heard'); }
		if (state.convo) { vbPaint(); }
	}

	/*
	 * Voice chat with the chat minimized: the visitor can look around the website while talking. The chat button
	 * then shows a microphone and "Voice chat on · Listening… / Thinking… / Speaking…", with × to end it.
	 * Opening another page of the site carries the voice chat on there by itself, as long as the browser allows it
	 * without a tap (microphone allowed for the site, and a tap on the previous page: Chrome, Edge, Android).
	 * Otherwise (e.g. iPhone) the next page shows "Voice chat paused · Tap to continue": one tap and it listens again.
	 */
	T.vpListening = T.vpListening || 'Voice chat on · Listening…';
	T.vpThinking = T.vpThinking || 'Voice chat on · Thinking…';
	T.vpSpeaking = T.vpSpeaking || 'Voice chat on · Speaking…';
	T.vpResume = T.vpResume || 'Voice chat paused · Tap to continue';
	var voiceResume = false;

	function updateLauncher() {
		var s = state.convo ? (voiceBar.getAttribute('data-state') || 'listening') : (voiceResume ? 'paused' : '');
		wrap.classList.toggle('is-voice', !!s);
		if (s) { wrap.setAttribute('data-voice', s); } else { wrap.removeAttribute('data-voice'); }
		q('.l-icon').innerHTML = s ? ICON.mic : ICON.spark;
		if (s) {
			lText.classList.remove('swap');
			lText.textContent = s === 'paused' ? T.vpResume : (s === 'speaking' ? T.vpSpeaking : (s === 'thinking' ? T.vpThinking : T.vpListening));
			lHide.setAttribute('aria-label', T.endVoice);
			lHide.title = T.endVoice;
			launcher.setAttribute('aria-label', s === 'paused' ? T.vpResume : (state.open ? T.close : T.open));
		} else {
			lHide.setAttribute('aria-label', T.hideLauncher);
			lHide.title = T.hideLauncher;
			launcher.setAttribute('aria-label', state.open ? T.close : T.open);
			launcherText();
		}
	}

	function resumeVoice() {
		voiceResume = false;
		if (state.busy || state.convo || voiceMode() === 'none') { updateLauncher(); return; }
		stopSpeaking();
		startConvo();
		// An answer the browser didn't let us read aloud before the tap: read it now, then listen.
		if (blockedSpeech && Date.now() - blockedSpeech.at < 120000) {
			var b = blockedSpeech;
			blockedSpeech = null;
			speak(b.text, b.lang);
			convoNext();
			return;
		}
		blockedSpeech = null;
		listen();
	}

	// Voice chat that was on when the visitor opened another page of the site (within 5 minutes): carry it on here.
	function checkResume() {
		var at = sget('aiba_convo', 0);
		sset('aiba_convo', 0);
		if (!at || Date.now() - at > 300000 || state.convo || !C.voice.input || !C.voice.continuous || voiceMode() === 'none') { return; }
		canAutoResume().then(function (ok) {
			if (state.convo) { return; }
			if (ok) { resumeVoice(); } // live again straight away, chat still minimized
			else if (state.open) { notice(T.voicePaused); } // the mic button carries on
			else { voiceResume = true; updateLauncher(); } // "Voice chat paused · Tap to continue"
		});
	}

	/*
	 * Whether this page may listen and speak without a tap. Browsers allow it when the visitor allowed the
	 * microphone for the site (not only "this time") and tapped something on the previous page of the site,
	 * which is how they got here. Sound being allowed shows as an AudioContext that is running.
	 */
	function canAutoResume() {
		var mic = (navigator.permissions && navigator.permissions.query)
			? navigator.permissions.query({ name: 'microphone' }).then(function (p) { return p.state === 'granted'; }, function () { return false; })
			: Promise.resolve(false);
		return mic.then(function (granted) {
			if (!granted) { return false; }
			var AC = window.AudioContext || window.webkitAudioContext;
			if (!AC) { return true; }
			var ctx;
			try { ctx = new AC(); } catch (e) { return false; }
			function done() { var ok = ctx.state === 'running'; try { ctx.close(); } catch (e) {} return ok; }
			if (ctx.state === 'running' || !ctx.resume) { return done(); }
			return Promise.race([
				ctx.resume().then(function () {}, function () {}),
				new Promise(function (r) { setTimeout(r, 500); })
			]).then(done);
		}).catch(function () { return false; });
	}

	// After a reply: wait until it has been read out, then listen for the next question.
	function convoNext() {
		if (!state.convo) { return; }
		convoStatus(speechDone ? 'listening' : 'speaking');
		if (!speechDone) { startBarge(); } // the visitor can talk over the reply to interrupt it
		var t0 = Date.now();
		clearInterval(waitTimer);
		waitTimer = setInterval(function () {
			var talking = stillTalking();
			var waited = Date.now() - t0;
			// The "end" event isn't reliable in every browser, so also check whether the device is still talking.
			if ((speechDone && !talking) || (!talking && waited > 2500) || waited > 180000) {
				clearInterval(waitTimer);
				// Someone started talking just as the reply ended: keep recording it as the next question.
				if (barge && barge.phase === 'check') { bargeIn(barge); return; }
				stopBarge();
				convoHeardAt = Date.now(); // the minute without a question starts once the answer has been read out
				setTimeout(convoListen, 350); // short gap so the end of the reply isn't picked up
			}
		}, 200);
	}

	function convoListen() {
		if (state.convo && !state.busy && !state.recording) { listen(); } // also while the chat is minimized
	}

	// Nothing was heard: keep listening, unless it has been quiet for too long.
	function noSpeech() {
		if (!state.convo) { notice(T.noSpeech); return; }
		// A short question was heard over the end of the reply: answer it.
		var before = withHeardBefore('');
		if (before) { convoHeardAt = Date.now(); ask(before, true); return; }
		// No question for 1 minute (chat open or minimized): voice chat ends by itself.
		if (Date.now() - convoHeardAt > idleMs) {
			endConvo(langText(state.voiceLang, 'ended'));
			voiceResume = false; // ended, not paused: the chat button goes back to normal
			updateLauncher();
			return;
		}
		setTimeout(convoListen, 250);
	}

	function cancelRecording() {
		discard = true;
		if (rec) { try { rec.abort(); } catch (e) {} return; }
		clearInterval(silenceTimer);
		if (media && media.state !== 'inactive') { try { media.stop(); } catch (e) { releaseMic(); setRecording(false); } }
	}

	vbEnd.addEventListener('click', function () {
		endConvo();
		stopSpeaking();
		micBtn.focus();
	});

	// A tap on the "Speaking…" bar interrupts the reply and listens, like a tap on the mic (handy on a phone,
	// where the bar is right above the keyboard and the mic button is small).
	voiceBar.addEventListener('click', function (e) {
		if (e.target === vbEnd || (e.target.closest && e.target.closest('.vb-end'))) { return; }
		if (!state.convo || state.busy || state.recording) { return; }
		if (voiceBar.getAttribute('data-state') !== 'speaking') { return; }
		unlockSpeech();
		stopSpeaking();
		cancelBarge();
		clearInterval(waitTimer);
		convoHeardAt = Date.now();
		setTimeout(listen, APPLE ? 350 : 80); // Apple devices need a moment after the speech stops before the mic opens
	});

	// The big microphone does what the small one does: while it listens a tap sends what was said right away,
	// otherwise it starts listening. While a reply is read out, the bar's own click (above) interrupts it.
	vbMic.addEventListener('click', function () {
		if (voiceBar.getAttribute('data-state') === 'speaking') { return; }
		micBtn.click();
	});

	// Never keep listening in a browser tab the visitor isn't looking at.
	document.addEventListener('visibilitychange', function () {
		if (document.hidden && state.convo) { endConvo(T.voicePaused); }
	});

	function startBrowser(freed) {
		// Android: voice chat keeps the microphone open for talk-over, and while the page holds it the browser's
		// speech recognition hears nothing ("audio-capture"). So free it first and start a moment later.
		if (ANDROID && !freed && (stream || barge)) {
			dbg('android: freeing the microphone for speech recognition');
			stopBarge();
			closeStream();
			setRecording(true, T.listening);
			setTimeout(function () {
				if (discard || !state.recording) { setRecording(false); return; }
				startBrowser(true);
			}, 300);
			return;
		}
		try { rec = new SR(); } catch (e) { notice(T.noVoice); return; }
		rec.lang = state.voiceLang || state.learnedLang || navigator.language || 'en-US';
		rec.interimResults = true;
		rec.continuous = false;
		rec.maxAlternatives = 1;
		var recLang = rec.lang;
		rec.onaudiostart = function () { dbg('recognition: microphone on (' + recLang + ')'); };
		rec.onspeechstart = function () { dbg('recognition: speech heard'); if (state.convo) { vbHeard(true); } };
		recText = '';
		recError = '';
		input.value = '';
		rec.onresult = function (e) {
			var fin = '', interim = '';
			for (var i = 0; i < e.results.length; i++) {
				if (e.results[i].isFinal) { fin += e.results[i][0].transcript; } else { interim += e.results[i][0].transcript; }
			}
			recText = (fin || interim).trim();
			if (state.convo && recText) { vbHeard(true); }
			input.value = (fin + interim).trim();
			autosize();
		};
		rec.onerror = function (e) {
			recError = e.error || 'error';
			dbg('browser recognition error: ' + recError);
			// Some browsers (e.g. Brave) have the feature but it doesn't work — switch to server recognition.
			// Android: the microphone is still busy (another app, or the page couldn't free it): record it here instead.
			if (hasServer && (recError === 'network' || recError === 'service-not-allowed' || recError === 'language-not-supported' || (ANDROID && recError === 'audio-capture'))) {
				state.forceServer = true;
				if (!state.convo) { notice(T.noSpeech); }
				return;
			}
			if (recError === 'not-allowed' || recError === 'service-not-allowed' || recError === 'audio-capture') { notice(T.micBlocked); }
			else if (recError === 'no-speech') { if (!state.convo) { notice(T.noSpeech); } }
			else if (recError !== 'aborted') { notice(T.error); }
		};
		rec.onend = function () {
			setRecording(false);
			var text = (recText || input.value).trim();
			rec = null;
			if (discard) { input.value = ''; autosize(); return; }
			if (text && (!recError || recError === 'no-speech')) {
				if (state.convo && isFiller(text)) { input.value = ''; autosize(); noSpeech(); return; } // a pause or noise, not a question
				convoHeardAt = Date.now();
				ask(text, true);
				return;
			}
			if (!state.convo) { return; }
			if (!recError || recError === 'no-speech' || recError === 'aborted') { noSpeech(); }
			else if (state.forceServer && hasServer) { listen(); } // browser recognition failed: carry on with server recognition
			else { endConvo(); }
		};
		setRecording(true, T.listening);
		try { rec.start(); } catch (e) { setRecording(false); notice(T.error); }
	}

	function startServer() {
		getMic().then(function (s) {
			if (discard) { releaseMic(); return; } // voice chat was ended while waiting for the microphone
			chunks = [];
			recHeard = false;
			watching = false;
			var types = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg;codecs=opus', 'audio/ogg'];
			var mime = '';
			for (var i = 0; i < types.length; i++) {
				if (window.MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(types[i])) { mime = types[i]; break; }
			}
			// 32 kbit/s is plenty for speech (browsers record at about 128): a quarter of the upload, so a question
			// reaches the server sooner on a phone connection.
			var opts = { audioBitsPerSecond: 32000 };
			if (mime) { opts.mimeType = mime; }
			try { media = new MediaRecorder(s, opts); } catch (e) {
				try { media = mime ? new MediaRecorder(s, { mimeType: mime }) : new MediaRecorder(s); } catch (e2) { media = new MediaRecorder(s); }
			}
			media.ondataavailable = function (e) { if (e.data && e.data.size) { chunks.push(e.data); } };
			media.onstop = function () {
				var type = (media && media.mimeType) || mime || 'audio/webm';
				var heard = recHeard || !watching;
				releaseMic();
				setRecording(false);
				if (discard) { dbg('recording dropped (voice chat ended)'); return; }
				var blob = new Blob(chunks, { type: type });
				// In voice chat, silence isn't sent to the speech service (saves API quota): just listen again.
				if (blob.size < 1200 || (state.convo && !heard)) { dbg('recording ' + Math.round(blob.size / 1024) + ' KB: no speech heard, listening again'); noSpeech(); return; }
				dbg('recording ' + Math.round(blob.size / 1024) + ' KB (' + type + '): sending');
				upload(blob, type);
			};
			media.start(250);
			setRecording(true, T.recording);
			dbg('recording started (' + (media.mimeType || mime || 'default') + ')');
			stopTimer = setTimeout(stopRecording, 30000);
			watchSilence(s);
			// No sound analysis (e.g. Safari before a tap): a shorter fixed recording, so the visitor isn't left
			// recording for half a minute; the mic button still stops it at once.
			if (!watching) { clearTimeout(stopTimer); stopTimer = setTimeout(stopRecording, 12000); }
		}).catch(function (e) {
			endConvo();
			notice(micProblem(e));
		});
	}

	/*
	 * Stop automatically after the visitor stops talking. Speech is told apart from the room by its loudness:
	 * the room's level is the quietest moments of the last 4 seconds (between words the sound drops back to
	 * the room), so it also works when the visitor is already talking as the microphone opens, in a noisy room
	 * and with the quiet microphones of iPhones. Before, the first moments were taken as the room, so quiet
	 * phones and noisy rooms lost questions ("nothing said") or recorded on for half a minute.
	 * A visitor who is quiet for nearly 2 seconds has finished.
	 */
	function vadNew(now) { return { hist: [], n: 0, above: 0, peak: 0, floor: 0, thr: 0.01, run: 0, heard: false, started: now, quietSince: now }; }
	// One loudness reading (10 a second). Returns 'end' (finished talking), 'none' (nothing said for 8 s),
	// 'maybe' (8 s without clear speech, but something louder than the room: the server decides) or ''.
	function vadStep(v, rms, now) {
		v.hist.push(rms);
		if (v.hist.length > 40) { v.hist.shift(); }
		v.n++;
		if (v.n <= 2) { return ''; } // the microphone settles
		if (rms > v.peak) { v.peak = rms; }
		v.floor = percentile(v.hist, 0.15);
		v.thr = Math.min(0.12, Math.max(0.0035, v.floor * 2.2 + 0.0015));
		v.run = rms > v.thr ? v.run + 1 : 0;
		if (rms > v.thr) { v.above++; }
		// Speech: louder than the room for 0.2 s, or one clearly loud moment (a voice close to the microphone).
		if (v.run >= 2 || rms > Math.max(0.05, v.floor * 6)) { v.heard = true; v.quietSince = now; }
		else if (v.heard && rms > v.thr * 0.8) { v.quietSince = now; }
		if (v.heard && now - v.quietSince > 1800) { return 'end'; }
		if (!v.heard && now - v.started > 8000) { return v.above >= 2 && v.peak > Math.max(v.thr * 1.5, 0.01) ? 'maybe' : 'none'; }
		return '';
	}

	function watchSilence(s) {
		var AC = window.AudioContext || window.webkitAudioContext;
		if (!AC) { return; }
		try {
			unlockAudio();
			audioCtx = sharedCtx || new AC();
			// Suspended (voice chat carried on to a new page) or "interrupted" (iPhone after a call or Siri): start it again.
			if (audioCtx.state !== 'running' && audioCtx.resume) { audioCtx.resume().then(function () {}, function () {}); }
			var src = audioCtx.createMediaStreamSource(s);
			var an = audioCtx.createAnalyser();
			an.fftSize = 1024;
			src.connect(an);
			// Safari only runs sound analysis that leads to the output, so the analyser is connected through a muted gain.
			var mute = audioCtx.createGain();
			mute.gain.value = 0;
			an.connect(mute);
			mute.connect(audioCtx.destination);
			audioNodes = { src: src, an: an, mute: mute };
			var buf = new Uint8Array(an.fftSize);
			var fbuf = an.getFloatTimeDomainData ? new Float32Array(an.fftSize) : null;
			var v = vadNew(Date.now()), silent = 0, logged = 0;
			dbg('listening for speech (audio ' + audioCtx.state + ')');
			silenceTimer = setInterval(function () {
				var rms = level(an, buf, fbuf), now = Date.now();
				// Dead silence for 1.5 s means the browser isn't delivering sound to the analyser at all (a suspended
				// context): stop judging, and let the recording run its fixed time instead of dropping it as silence.
				if (rms === 0 || (audioCtx && audioCtx.state !== 'running')) { silent++; } else { silent = 0; }
				if (v.n >= 15 && silent >= 15 && !v.heard) {
					clearInterval(silenceTimer);
					watching = false;
					clearTimeout(stopTimer);
					stopTimer = setTimeout(stopRecording, 12000);
					dbg('no sound levels from the microphone: recording 12 s and sending it');
					return;
				}
				var wasHeard = v.heard;
				var res = vadStep(v, rms, now);
				if (v.heard) { recHeard = true; }
				// The big microphone's ring follows the customer's voice, so they can see they are being heard.
				if (state.convo) {
					voiceBar.style.setProperty('--lvl', Math.max(0, Math.min(1, (rms - v.floor * 1.5) / 0.08)).toFixed(2));
					if (v.heard && !wasHeard) { vbHeard(true); }
				}
				if (v.heard && !wasHeard) { dbg('speech heard (' + rms.toFixed(3) + ', room ' + v.floor.toFixed(4) + ')'); }
				if (DEBUG && now - logged > 2000) { logged = now; dbg('mic ' + rms.toFixed(4) + ' room ' + v.floor.toFixed(4) + ' bar ' + v.thr.toFixed(4)); }
				if (res === 'maybe') { recHeard = true; } // not clearly speech, but not clearly nothing: the server decides
				if (res) {
					dbg('stop: ' + (res === 'end' ? 'speech ended' : (res === 'maybe' ? 'unsure, sending it' : 'nothing said')) + ' (loudest ' + v.peak.toFixed(3) + ', bar ' + v.thr.toFixed(4) + ')');
					stopRecording();
				}
			}, 100);
			watching = true;
		} catch (e) { dbg('sound analysis error: ' + e.message); }
	}

	var audioNodes = null;
	function releaseMic() {
		clearTimeout(stopTimer);
		clearInterval(silenceTimer);
		// The shared context is kept (it may only be started from a tap); only this recording's nodes go.
		if (audioNodes) { try { audioNodes.src.disconnect(); audioNodes.an.disconnect(); audioNodes.mute.disconnect(); } catch (e) {} audioNodes = null; }
		if (audioCtx && audioCtx !== sharedCtx) { try { audioCtx.close(); } catch (e) {} }
		audioCtx = null;
		// In voice chat the microphone stays open between questions, so the browser doesn't ask again each time.
		// Apple devices: closed, as an open microphone makes the browser's voice quiet (see APPLE).
		if (!state.convo || APPLE) { closeStream(); }
	}

	function closeStream() {
		if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
	}

	function getMic() {
		// A microphone the system took away (a phone call, Siri, another app, the phone locked) records nothing:
		// ask for it again.
		var track = stream && stream.active && stream.getAudioTracks ? stream.getAudioTracks()[0] : null;
		if (track && track.readyState === 'live') { return Promise.resolve(stream); }
		closeStream();
		var md = navigator.mediaDevices;
		// Echo cancellation keeps the device's own voice out of the microphone as much as the browser can.
		return md.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true } })
			.catch(function (e) {
				// Some phones refuse these options, or the microphone was busy for a moment: once more, plain.
				var n = e && e.name;
				if (n === 'OverconstrainedError' || n === 'NotReadableError' || n === 'AbortError' || n === 'TypeError' || n === 'TrackStartError') {
					dbg('microphone: ' + n + ', trying again without options');
					return new Promise(function (r) { setTimeout(r, 400); }).then(function () { return md.getUserMedia({ audio: true }); });
				}
				throw e;
			})
			.then(function (s) {
				stream = s;
				var t = s.getAudioTracks ? s.getAudioTracks()[0] : null;
				// Ended by the system while voice chat is on: the next question asks for the microphone again.
				if (t) { t.onended = function () { dbg('microphone ended by the system'); if (stream === s) { stream = null; } }; }
				return s;
			});
	}

	// In-app browsers (Instagram, Facebook, LinkedIn, Snapchat, other Android apps' web views) often don't let
	// a page use the microphone at all.
	var INAPP = /FBAN|FBAV|FB_IAB|Instagram|LinkedInApp|Snapchat|Line\/|MicroMessenger|; wv\)/i.test(navigator.userAgent || '');

	// What to tell the visitor when the microphone can't be used.
	function micProblem(e) {
		var n = (e && e.name) || '';
		dbg('microphone error: ' + n + ' ' + ((e && e.message) || ''));
		if (n === 'NotFoundError' || n === 'DevicesNotFoundError' || n === 'OverconstrainedError') { return T.micMissing || T.micBlocked; }
		if (n === 'NotReadableError' || n === 'TrackStartError' || n === 'AbortError') { return T.micBusy || T.micBlocked; }
		if (INAPP) { return T.micInApp || T.micBlocked; }
		return T.micBlocked;
	}

	function stopRecording() {
		if (barge && barge.phase === 'capture') { finishBarge(barge); return; } // send what was said over the reply
		if (rec) { try { rec.stop(); } catch (e) {} return; }
		clearInterval(silenceTimer);
		if (media && media.state !== 'inactive') { try { media.stop(); } catch (e) { releaseMic(); setRecording(false); } }
	}

	// Recordings in a row that couldn't be turned into text (voice chat ends after two).
	var sttFails = 0;

	// `fromBarge`: recorded while the visitor talked over a reply (see afterBarge).
	function upload(blob, type, isRetry, fromBarge) {
		var ext = /wav/.test(type) ? 'wav' : /mp4|m4a|aac/.test(type) ? 'mp4' : /ogg/.test(type) ? 'ogg' : 'webm';
		var fd = new FormData();
		fd.append('audio', blob, 'speech.' + ext);
		fd.append('lang', state.voiceLang || '');
		input.placeholder = T.transcribing;
		convoStatus('thinking');
		var wasConvo = state.convo;
		setBusy(true);
		var sentAt = Date.now();
		// No answer within 35 seconds (the server gives up on the speech service after about 25): try again once.
		request('transcribe', fd, true, 35000).then(function (data) {
			dbg('heard in ' + (Date.now() - sentAt) + ' ms: "' + String(data.text || '').slice(0, 80) + '"');
			sttFails = 0;
			setBusy(false);
			input.placeholder = T.placeholder;
			if (wasConvo && !state.convo) { return; } // the visitor ended voice chat meanwhile
			if (fromBarge) { afterBarge(data.text); return; }
			// A pause, a filler word or noise is not a question: no answer, keep listening.
			var heard = (data.text && data.text.trim() && !isEcho(data.text) && !(state.convo && isFiller(data.text))) ? data.text : '';
			if (state.convo) { heard = withHeardBefore(heard); }
			if (heard) { convoHeardAt = Date.now(); ask(heard, true); } else { noSpeech(); }
		}).catch(function (err) {
			dbg('transcription error ' + (err.status || '') + ': ' + err.message);
			// The speech service was busy, or the connection dropped or took too long: try the same recording again.
			if (!isRetry && (err.status === 502 || err.status === 503 || err.status === 504 || !err.status)) {
				setTimeout(function () { upload(blob, type, true, fromBarge); }, 1500);
				return;
			}
			setBusy(false);
			input.placeholder = T.placeholder;
			// In voice chat one recording that couldn't be understood doesn't end the conversation: say so and
			// listen again. A limit, voice switched off, or a second failure in a row still ends it.
			sttFails++;
			if (wasConvo && state.convo && sttFails < 2 && err.status !== 429 && err.status !== 403) {
				notice(langText(state.voiceLang, 'missed'));
				convoHeardAt = Date.now();
				setTimeout(convoListen, 300);
				return;
			}
			sttFails = 0;
			endConvo();
			notice(err.message || T.error);
		});
	}

	/* ---------- talking over a spoken reply (barge-in) ---------- */

	/*
	 * In voice chat the microphone keeps listening while a reply is read aloud. As soon as the visitor starts
	 * talking, the reply stops and their new question is taken, recorded from the moment they started so the
	 * first words aren't lost. The device's own voice coming back through the speaker is measured all along and
	 * ignored (steady speech clearly louder than it is needed). If it was only a short noise, the reply carries
	 * on from the sentence it was reading.
	 */
	var barge = null;

	function bargeOn() {
		// Not on Apple devices: the browser's voice is too quiet there with the microphone open.
		return !!(!APPLE && C.voice.bargeIn && state.convo && synth && (window.AudioContext || window.webkitAudioContext) && navigator.mediaDevices && navigator.mediaDevices.getUserMedia);
	}

	function startBarge() {
		if (barge || !bargeOn()) { return; }
		var b = barge = { live: true, levels: [], recent: [], ring: [], runStart: 0, startAt: 0, from: 0, loud: false, phase: 'watch' };
		getMic().then(function (s) {
			if (barge !== b) { return; }
			var AC = window.AudioContext || window.webkitAudioContext;
			// The chat's own audio, started by a tap: a new one made here (no tap) stays silent on an iPhone.
			unlockAudio();
			b.ctx = sharedCtx || new AC();
			b.own = b.ctx !== sharedCtx;
			if (b.ctx.state === 'suspended' && b.ctx.resume) { b.ctx.resume(); }
			var src = b.src = b.ctx.createMediaStreamSource(s);
			b.an = b.ctx.createAnalyser();
			b.an.fftSize = 1024;
			src.connect(b.an);
			b.fbuf = b.an.getFloatTimeDomainData ? new Float32Array(b.an.fftSize) : null;
			dbg('talk-over: listening during the reply (' + b.ctx.state + ')');
			// The last moment of raw sound, so a question can be recorded from its first word (server recognition).
			if (b.ctx.createScriptProcessor) {
				b.proc = b.ctx.createScriptProcessor(2048, 1, 1);
				b.mute = b.ctx.createGain();
				b.mute.gain.value = 0;
				src.connect(b.proc);
				b.proc.connect(b.mute);
				b.mute.connect(b.ctx.destination);
				b.proc.onaudioprocess = function (e) {
					if (barge !== b) { return; }
					var data = new Float32Array(e.inputBuffer.getChannelData(0));
					if (b.phase === 'capture' || b.phase === 'check') {
						b.cap.push(data);
						b.capLen += data.length;
					} else {
						b.ring.push({ t: Date.now(), d: data });
						if (b.ring.length > 40) { b.ring.shift(); }
					}
				};
			}
			// Safari only analyses sound that leads to the output: the analyser goes there too, muted.
			if (!b.mute) {
				b.mute = b.ctx.createGain();
				b.mute.gain.value = 0;
				b.mute.connect(b.ctx.destination);
			}
			b.an.connect(b.mute);
			var buf = new Uint8Array(b.an.fftSize);
			b.timer = setInterval(function () { bargeTick(b, buf); }, 50);
		}).catch(function (e) { dbg('talk-over: no microphone (' + (e && e.name) + ')'); if (barge === b) { barge = null; } });
	}

	// Loudness of the microphone right now (0 = silence). Float data where possible: quiet phone microphones
	// round to zero in the 8-bit data.
	function level(an, buf, fbuf) {
		var sum = 0, i;
		if (fbuf) {
			an.getFloatTimeDomainData(fbuf);
			for (i = 0; i < fbuf.length; i++) { sum += fbuf[i] * fbuf[i]; }
			return Math.sqrt(sum / fbuf.length);
		}
		an.getByteTimeDomainData(buf);
		for (i = 0; i < buf.length; i++) { var v = (buf[i] - 128) / 128; sum += v * v; }
		return Math.sqrt(sum / buf.length);
	}

	function bargeTick(b, buf) {
		if (barge !== b) { return; }
		var rms = level(b.an, buf, b.fbuf), now = Date.now();
		if (b.phase === 'capture') { captureTick(b, rms, now); return; }
		if (b.phase === 'check') { checkTick(b, rms, now); return; }
		// Only while the device is really talking (speech can start a moment after the reply appears).
		if (!stillTalking()) { b.startAt = 0; b.recent = []; return; }
		if (!b.startAt) { b.startAt = now; }
		// How loud the reply itself sounds in the microphone is learned from when its sound really starts
		// (online voices start a moment after speaking begins).
		var from = (spoken && spoken.startedAt) || (b.startAt + 400);
		if (from !== b.from) { b.from = from; b.levels = []; b.recent = []; b.loud = false; }
		if (now < from + 700 || b.levels.length < 6) { if (now >= from) { learn(b, rms); } return; }
		/*
		 * Reply quiet in the microphone (headphones, or the device removes its own voice): a short, clear voice
		 * is enough, so even "stop" or "wait" works. Reply clearly heard in the microphone (speakers): stay
		 * cautious for the rest of it (pauses between sentences don't count as quiet), or it would stop by
		 * itself; the visitor then needs to talk clearly louder than the reply, or tap the mic.
		 * Tuned on mixed recordings: no stops on the reply's own sound, with or without room noise.
		 */
		var hi = percentile(b.levels, 0.8);
		b.loud = b.loud || hi >= 0.02;
		var limit = b.loud ? Math.max(0.045, hi * 2 + 0.01) : Math.max(0.025, hi * 2.5);
		b.lastLimit = limit;
		if (DEBUG && (!b.logged || now - b.logged > 1500)) { b.logged = now; dbg('talk-over: mic ' + rms.toFixed(3) + ', reply echo ' + hi.toFixed(3) + ', bar ' + limit.toFixed(3)); }
		var need = b.loud ? 5 : 3, span = b.loud ? 7 : 4;
		b.recent.push(rms);
		if (b.recent.length > span) { b.recent.shift(); }
		// Still only the reply: keep learning it. The visitor's voice is never learned, or it would raise the bar.
		if (rms < limit * 0.7) { learn(b, rms); }
		if (b.recent.length >= span && b.recent.filter(function (x) { return x > limit; }).length >= need) {
			b.runStart = now - span * 50 - 100; // record from just before the visitor started
			startCheck(b, now);
		}
	}

	/*
	 * A sound heard over the reply is first only checked, and the reply carries on meanwhile. Before, any loud
	 * moment stopped the reply at once: a cough, a door, a "hmm", someone nearby, or the phone's own voice slipping
	 * through its echo cancellation. The chat then listened for 1.5 s, sent the sound to be written down (it was
	 * nothing) and read the piece again: a pause of 2–4 seconds, several times a minute on some phones.
	 * Now the reply stops only when the sound goes on like someone talking: CHECK_STOP ticks (50 ms) above the
	 * bar, or still going after CHECK_LONG ms. A shorter sound ends the check and the reply never paused; with
	 * server recognition what was said is written down quietly in the background, so "stop", "wait" or a short
	 * question still work. Tuned on mixed recordings (the reply's echo, echo-cancellation slips, room noise,
	 * coughs, a door, "hmm", "okay", talk in the background): about 4 stops a minute before, under 0.2 now.
	 */
	var CHECK_STOP = 9, CHECK_LONG = 1000, CHECK_GAP = 450, CHECK_SHORT = 4;
	var heardBefore = null, heardTimer = null; // the start of a question heard over the reply: { text, at }

	function startCheck(b, now) {
		var bar = b.lastLimit;
		b.phase = 'check';
		b.checkAt = now;
		b.lastAct = now;
		b.above = b.recent.filter(function (x) { return x > bar; }).length;
		// Recorded from just before the sound began, while the reply carries on.
		var from = b.runStart - 150;
		b.cap = [];
		b.capLen = 0;
		b.ring.forEach(function (it) { if (it.t >= from) { b.cap.push(it.d); b.capLen += it.d.length; } });
		b.ring = [];
		dbg('talk-over: a sound over the reply, checking it (reply carries on)');
	}

	function checkTick(b, rms, now) {
		var bar = b.lastLimit || 0.045;
		if (rms > bar) { b.above++; b.lastAct = now; } else if (rms > bar * 0.65) { b.lastAct = now; }
		var going = now - b.lastAct < CHECK_GAP;
		// The reply has ended by itself meanwhile: what is being said is the next question, keep all of it.
		if (speechDone && !stillTalking()) { bargeIn(b); return; }
		if (b.above >= CHECK_STOP || (going && now - b.checkAt >= CHECK_LONG)) { bargeIn(b); return; }
		if (going) { return; }
		// Only a short sound: the reply never stopped.
		var parts = b.cap, len = b.capLen, voiceLike = b.above >= CHECK_SHORT;
		dbg('talk-over: only a short sound (' + b.above + ' loud ticks), reply carries on');
		b.phase = 'watch';
		b.cap = null;
		b.capLen = 0;
		b.recent = [];
		if (voiceLike) { quietCheck(parts, len, b.ctx ? b.ctx.sampleRate : 48000); }
	}

	// Writes down a short sound heard over the reply without stopping it: "stop" or a question is acted on,
	// anything else (noise, "hmm", "okay", the reply's own words) is ignored.
	function quietCheck(parts, len, rate) {
		if (voiceMode() !== 'server' || !parts || len < rate * 0.3) { return; }
		var sp = spoken;
		var fd = new FormData();
		fd.append('audio', wavBlob(parts, len, rate), 'speech.wav');
		fd.append('lang', state.voiceLang || '');
		request('transcribe', fd, true, 20000).then(function (data) {
			var text = String((data && data.text) || '').trim();
			dbg('talk-over check heard: "' + text.slice(0, 80) + '"');
			if (!text || !state.convo || isEcho(text, true)) { return; }
			if (isHardStop(text)) {
				// "stop", "wait", "ruko"…: the reply stops and the chat listens.
				if (spoken === sp && !speechDone) { quietStop(); setTimeout(convoListen, APPLE ? 350 : 120); }
				return;
			}
			if (isFiller(text)) { return; }
			quietQuestion(text);
		}, function (err) { dbg('talk-over check failed: ' + (err && err.message)); });
	}

	// A question heard over the reply. It is asked once the visitor has finished: if they are still talking
	// (or the chat is already recording them), it is put before what they say next.
	function quietQuestion(text) {
		var h = heardBefore;
		heardBefore = { text: (h && Date.now() - h.at < 20000 ? h.text + ' ' : '') + text, at: Date.now() };
		clearTimeout(heardTimer);
		heardTimer = setTimeout(function () {
			if (!heardBefore || !state.convo) { return; }
			if (state.busy || state.recording || (barge && barge.phase !== 'watch')) { return; } // used by what comes next
			var q = withHeardBefore('');
			if (!q) { return; }
			quietStop();
			ask(q, true);
		}, 700);
	}

	function quietStop() {
		spoken = null; // not carried on later
		stopSpeaking();
		cancelBarge();
		clearInterval(waitTimer);
		convoHeardAt = Date.now();
	}

	// The start of a question heard over the reply, put before what was heard next.
	function withHeardBefore(text) {
		var h = heardBefore;
		heardBefore = null;
		clearTimeout(heardTimer);
		if (!h || Date.now() - h.at > 20000) { return text; }
		return text ? h.text + ' ' + text : h.text;
	}

	// "stop", "wait", "ruko"… (not "okay" or "thanks": those only mean the visitor is listening).
	var HARD_STOP_RE = /(?:^|\s)(?:stop|wait|pause|enough|hold on|one (?:sec|second|minute)|quiet|shut up|ruko|ruk jao|bas|chup|रुको|रुक जाओ|बस|चुप)(?:\s|$)/;
	function isHardStop(text) {
		var t = String(text).toLowerCase().replace(/[.,!?;:"'…।]+/g, ' ').replace(/\s+/g, ' ').trim();
		return isStopWord(text) && HARD_STOP_RE.test(t);
	}

	// How loud the reply sounds in the microphone, over the last 6 seconds.
	function learn(b, rms) {
		b.levels.push(rms);
		if (b.levels.length > 120) { b.levels.shift(); }
	}

	function percentile(list, p) {
		if (!list.length) { return 0; }
		var s = list.slice().sort(function (x, y) { return x - y; });
		return s[Math.min(s.length - 1, Math.floor(s.length * p))];
	}

	function bargeIn(b) {
		dbg('talk-over: customer is talking, reply stopped');
		stopSpeaking(); // the reply is kept, in case it was only a noise
		clearInterval(waitTimer);
		convoHeardAt = Date.now();
		if (voiceMode() !== 'server' || !b.proc) {
			// Browser recognition hears from this moment on.
			stopBarge();
			listen();
			return;
		}
		// Keep recording, starting just before the visitor began to talk (already recording since the check began).
		if (b.phase !== 'check' || !b.cap) {
			var from = b.runStart - 150;
			b.cap = [];
			b.capLen = 0;
			b.ring.forEach(function (it) { if (it.t >= from) { b.cap.push(it.d); b.capLen += it.d.length; } });
		}
		b.ring = [];
		b.phase = 'capture';
		b.capStart = Date.now();
		b.lastVoice = Date.now();
		b.voiced = 0;
		setRecording(true, T.recording);
	}

	function captureTick(b, rms, now) {
		// The reply has stopped, so the visitor's voice is measured against a lower bar than during the reply.
		if (rms > Math.max(0.010, Math.min(0.035, (b.lastLimit || 0.035) * 0.5))) { b.lastVoice = now; b.voiced++; }
		var since = now - b.capStart;
		// Ends once the visitor has stopped talking. A short word ("stop", "wait") is kept too: what was
		// said decides next whether the reply carries on (afterBarge).
		if ((since > 900 && now - b.lastVoice > 1500) || since > 30000) { finishBarge(b); }
	}

	function finishBarge(b) {
		var parts = b.cap || [], len = b.capLen || 0, rate = b.ctx ? b.ctx.sampleRate : 48000;
		stopBarge();
		setRecording(false);
		if (!state.convo) { return; }
		if (len < rate * 0.4) { afterBarge(''); return; }
		upload(wavBlob(parts, len, rate), 'audio/wav', false, true);
	}

	/*
	 * What the visitor said over the reply decides what happens next: a question is answered, "stop" or
	 * "wait" keeps the assistant quiet and listening, and a noise (or the device's own voice) lets the reply
	 * carry on from the sentence it was reading.
	 */
	function afterBarge(text) {
		text = String(text || '').trim();
		dbg('talk-over heard: "' + text.slice(0, 80) + '"');
		if (text && (isEcho(text, true) || isFiller(text))) { text = ''; }
		text = withHeardBefore(text); // the start of the question, if it was heard over the reply
		if (text) {
			spoken = null; // the visitor moved on
			convoHeardAt = Date.now();
			if (isStopWord(text)) { convoListen(); return; }
			ask(text, true);
			return;
		}
		if (state.convo && resumeSpeaking()) { convoNext(); } else { noSpeech(); }
	}

	/*
	 * Heard in voice chat but not a question: a pause or filler word (hmm, umm, wait, one second), a stray word
	 * from background noise (you, the, thank you), or a greeting (hello?, are you there). No answer is given.
	 */
	var FILLER_RE = /^(?:(?:h+m+|u+m+|u+h+|a+h+|o+h+|e+r+|m+|uh huh|okay so|so|well|wait|wait a (?:second|minute|moment)|one (?:second|sec|minute|moment)|just a (?:second|sec|minute|moment)|hold on|let me (?:think|see|check)|thank you|thanks|thank you so much|thanks for watching|bye|you|the|and|hi+|hello+|helo|hey+|are you there|anyone there|ruko|ruk|ek (?:minute|second|min|sec)|socho|रुको|रुकिए|एक मिनट|एक सेकंड|हम्म|अं|उम्म|हेलो|हैलो|धन्यवाद|शुक्रिया)\s*)+$/;
	function isFiller(text) {
		var t = String(text || '').toLowerCase().replace(/[\s.,!?;:"'…।-]+/g, ' ').trim();
		return !t || t.length < 2 || FILLER_RE.test(t);
	}

	function isStopWord(text) {
		var t = String(text).toLowerCase().replace(/[.,!?;:"'…।]+/g, ' ').replace(/\s+/g, ' ').trim();
		return /^(?:(?:please|ok|okay|hey|hmm|no)\s+)*(?:stop|wait|pause|enough|hold on|one (?:sec|second|minute)|quiet|be quiet|shut up|ok|okay|thanks?|thank you|got it|fine|ruko|ruk jao|bas|bas karo|chup|chup karo|theek hai|thik hai|रुको|रुक जाओ|बस|बस करो|चुप|ठीक है)(?:\s+(?:please|now|it|talking|there|na))*$/.test(t);
	}

	function stopBarge() {
		var b = barge;
		barge = null;
		if (!b) { return; }
		clearInterval(b.timer);
		if (b.proc) { try { b.proc.onaudioprocess = null; b.proc.disconnect(); } catch (e) {} }
		try { if (b.src) { b.src.disconnect(); } if (b.an) { b.an.disconnect(); } if (b.mute) { b.mute.disconnect(); } } catch (e) {}
		// The chat's shared audio is kept (it can only be started by a tap); one made here is closed.
		if (b.ctx && b.own) { try { b.ctx.close(); } catch (e) {} }
	}

	function cancelBarge() {
		var capturing = !!(barge && barge.phase === 'capture');
		stopBarge();
		if (capturing) { setRecording(false); }
	}

	// 16 kHz mono WAV (what speech recognition uses), from the raw microphone sound.
	function wavBlob(parts, len, rate) {
		var target = rate > 16000 ? 16000 : rate;
		var ratio = rate / target;
		var all = new Float32Array(len), off = 0;
		parts.forEach(function (p) { all.set(p, off); off += p.length; });
		var outLen = Math.floor(len / ratio);
		var ab = new ArrayBuffer(44 + outLen * 2), v = new DataView(ab);
		function str(o, s) { for (var k = 0; k < s.length; k++) { v.setUint8(o + k, s.charCodeAt(k)); } }
		str(0, 'RIFF'); v.setUint32(4, 36 + outLen * 2, true); str(8, 'WAVE'); str(12, 'fmt ');
		v.setUint32(16, 16, true); v.setUint16(20, 1, true); v.setUint16(22, 1, true);
		v.setUint32(24, target, true); v.setUint32(28, target * 2, true); v.setUint16(32, 2, true); v.setUint16(34, 16, true);
		str(36, 'data'); v.setUint32(40, outLen * 2, true);
		for (var i = 0; i < outLen; i++) {
			var a = Math.floor(i * ratio), z = Math.min(len, Math.max(a + 1, Math.floor((i + 1) * ratio))), s = 0;
			for (var j = a; j < z; j++) { s += all[j]; }
			s = Math.max(-1, Math.min(1, s / (z - a)));
			v.setInt16(44 + i * 2, s < 0 ? s * 0x8000 : s * 0x7FFF, true);
		}
		return new Blob([ab], { type: 'audio/wav' });
	}

	// The device's own reply picked up by the microphone (no headphones), not a new question.
	// `loose`: for sound picked up while the reply was playing, where short pieces of the reply are likely.
	function isEcho(text, loose) {
		function n(x) { return ' ' + String(x || '').toLowerCase().replace(/[.,!?;:"'()\[\]…–—-]+/g, ' ').replace(/\s+/g, ' ').trim() + ' '; }
		var t = n(text), all = n(lastSpokenText);
		var heard = t.trim().split(' ');
		if (t.trim() && all.indexOf(t) !== -1 && (loose || heard.length >= 3)) { return true; }
		if (!loose || heard.length < 3) { return false; }
		// Mostly the reply's own words (speech recognition hears it a little differently).
		var known = heard.filter(function (w) { return all.indexOf(' ' + w + ' ') !== -1; }).length;
		return known / heard.length >= 0.8;
	}

	/* ---------- voice language picker ---------- */

	function langLabel() {
		q('.lang-code').textContent = state.voiceLang ? state.voiceLang.split('-')[0].toUpperCase() : T.auto;
	}
	function buildLangMenu() {
		langMenu.innerHTML = '';
		var title = el('div', 'lang-title', T.voiceLang);
		langMenu.appendChild(title);
		// The chat language chosen in Settings, or else the voice languages.
		var list = Object.keys(PRIMARY).length ? PRIMARY : (C.voice.langs || {});
		Object.keys(list).forEach(function (code) {
			var b = el('button', 'lang-opt' + (code === state.voiceLang ? ' is-active' : ''), code ? list[code] : T.auto);
			b.type = 'button';
			b.setAttribute('role', 'option');
			b.setAttribute('aria-selected', code === state.voiceLang ? 'true' : 'false');
			b.addEventListener('click', function () {
				langMenu.hidden = true;
				if (PRIMARY[code]) { setPrimary(code); } else { state.voiceLang = code; langLabel(); }
				micBtn.focus();
			});
			langMenu.appendChild(b);
		});
	}
	langBtn.addEventListener('click', function () {
		if (langMenu.hidden) { buildLangMenu(); }
		langMenu.hidden = !langMenu.hidden;
	});
	langLabel();

	var voiceCarry = null; // voice: the start of a sentence the customer paused in

	function setPrimary(code) {
		if (!code) { return; }
		state.voiceLang = code;
		sset('aiba_primary_lang', code);
		state.learnedLang = '';
		sset('aiba_learned_lang', '');
		langLabel();
	}

	/* ---------- colours ---------- */

	function textOn(hex) {
		var h = String(hex).replace('#', '');
		if (h.length === 3) { h = h[0] + h[0] + h[1] + h[1] + h[2] + h[2]; }
		var r = parseInt(h.substr(0, 2), 16) / 255, g = parseInt(h.substr(2, 2), 16) / 255, b = parseInt(h.substr(4, 2), 16) / 255;
		function lin(c) { return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4); }
		var L = 0.2126 * lin(r) + 0.7152 * lin(g) + 0.0722 * lin(b);
		return L > 0.45 ? '#111827' : '#ffffff';
	}

	/* ---------- start ---------- */

	renderAll();
	introSync();
	// On the next page the chat is open again if it was open, straight away (no circle), so the customer just
	// carries on; the page stays visible next to it.
	if (state.open) { panel.classList.add('is-instant'); }
	setOpen(!!state.open, false);
	// The styles may arrive after that: check again then whether the chat covers the whole screen.
	css.addEventListener('load', function () {
		if (!state.open || !covering()) { return; }
		panel.setAttribute('aria-modal', 'true');
		lockPage(true);
	});
	// A window made narrower or wider while the chat is open (or a tablet turned round).
	window.addEventListener('resize', function () {
		if (!state.open || panel.hidden || panel.classList.contains('is-closing')) { return; }
		var cover = covering();
		if (cover) { panel.setAttribute('aria-modal', 'true'); } else { panel.removeAttribute('aria-modal'); }
		if (cover && !pageLock && !lockTimer) { lockPage(true); }
		else if (!cover && pageLock) { lockPage(false); }
	});

	// Opening another page of the site during voice chat: the next page offers to carry on.
	window.addEventListener('pagehide', function () { if (state.convo) { sset('aiba_convo', Date.now()); } });
	window.addEventListener('pageshow', function (e) { if (e.persisted) { checkResume(); } });
	checkResume();
})();
