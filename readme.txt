=== Puchkoo AI ===
Contributors: ankittyagi729
Tags: ai chatbot, chatbot, woocommerce, voice assistant, customer support
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.9.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Voice-first AI assistant that learns your business from your own site and sends visitors to the right form, booking page or product.

== Description ==

Puchkoo AI is a voice-first AI assistant for business websites. It reads your website by itself (services, opening hours, contact details, forms and booking pages) and answers visitors by text or voice from your own content. Then it sends them to the right form, booking page or product.

**You need your own API key** from Google Gemini (has a free tier), Anthropic Claude, OpenAI or Groq. Paste it in Settings → Puchkoo AI → AI models. The chat is only shown to visitors after a key is saved. See "External services" below for what is sent to the service and when.

= Features =

* **No training needed.** It reads your pages, menus and page-builder content (Elementor, Gutenberg, Classic and shortcodes) and keeps up with changes by itself. No questions and answers to write, no documents to upload.
* **The right form or booking page.** Knows 10 form plugins (Contact Form 7, WPForms, Gravity Forms, Fluent Forms and more) and 28 booking services (Calendly, Cal.com, Acuity, Zocdoc, Practo, Fresha, OpenTable and more), with the visitor's name and email filled in where the service allows it.
* **WooCommerce.** Live product search, shown as cards with an Add to cart button.
* **Real voice conversations.** Visitors talk, interrupt an answer, and hear answers read aloud.
* **26 languages**, including 12 South Asian languages such as Hindi, Bengali, Tamil, Telugu and Marathi. Visitors pick theirs when the chat opens.
* **Made for your kind of business.** Finds the type of business by itself (clinic, dental practice, restaurant, salon, hotel, online shop and more). Medical and dental assistants are instructed not to diagnose and to point emergencies to emergency services.
* **Never stuck on one AI.** When a service is busy or a free limit is used up, another model or your backup provider answers, automatically.
* **Your key, your data.** No account with us, and the plugin sends us no data. The conversation log is off by default, and limits per visitor and per day protect your API bill.

= Puchkoo AI Pro =

Everything above is free, with no limits, license keys or locked options. Puchkoo AI Pro is an optional paid add-on, distributed outside WordPress.org, that adds:

* Forms filled in and sent right in the chat
* Live booking with real free times in Amelia, Bookly, LatePoint, Simply Schedule Appointments and WooCommerce Bookings
* WooCommerce orders in the chat: order, track, change or return
* Full screen, Timeline and Split screen chat styles
* One natural cloud voice on every device
* An admin assistant in WP Admin

[Learn more about Puchkoo AI Pro](https://puchkoo.com/wordpress/#pro)

== Installation ==

1. Plugins → Add New → search for "Puchkoo AI" → Install Now → Activate.
2. Get a free Gemini API key: go to https://aistudio.google.com/apikey, sign in with a Google account, click "Create API key", copy it.
3. In WordPress go to Settings → Puchkoo AI → "AI models" tab. Set "Main AI" to Google Gemini and paste the key in the Gemini box. Click "Test connection": you should see "Connected!". Click "Save settings".
4. "Business" tab: the type of business is found automatically (pick another one if it is wrong). Check "What the assistant found" and add anything that is not on the website to "Key business details" (prices, common questions). Save. The "Forms & booking" tab shows the forms and booking links the assistant knows.
5. Use the "Try it here" box on the Overview tab, then open your website: the chat button is at the bottom right.

The chat button only appears for visitors after an API key is saved. Admins see it earlier with a setup hint.

== Frequently Asked Questions ==

= How do I switch to Claude or GPT later? =

Settings → Puchkoo AI → AI models tab → paste the Claude (or OpenAI) key → change "Main AI" → Test connection → Save settings. Nothing else changes. Tip: keep Gemini as the "Backup AI".

Claude keys: https://console.anthropic.com/settings/keys
OpenAI keys: https://platform.openai.com/api-keys
Groq keys (free tier, also gives free voice transcription for Firefox users): https://console.groq.com/keys

When an AI service is busy ("503 high demand") or a free limit is used up ("429"), the chat retries, then tries another model of the same provider (for Gemini: gemini-3.5-flash, then gemini-3.5-flash-lite, each with its own free quota), and then your Backup AI. Visitors only see an error if all of them fail. A free Groq key as Backup AI makes this very rare.

Model names change over time. If a test says a model is not found, click the refresh button next to the Model box and pick one from the list.

= How does voice work? =

"Automatic" (default): every spoken question is recorded and sent to Groq, OpenAI or Gemini (whichever key you have; your Gemini key is enough), which recognises the spoken language by itself. The browser's own recognition is only used where a recording can't be made; Chrome's built-in recognition sends audio to Google.

Recommended: add a free Groq key. Voice then uses Groq's Whisper speech recognition, which has its own limits, so your Gemini free quota is kept for answering.

The microphone only works on HTTPS sites.

= Is it suitable for medical and dental sites? =

Medical and dental assistants are instructed not to diagnose and to point emergencies to emergency services. Only published, public, non-password-protected content is read. The AI cannot query your database: it can only call a few read-only search functions.

Gemini's free tier may use conversations and voice data to improve Google's products. For dental/medical sites, prefer a paid provider (Claude or OpenAI). The conversation log is off by default; if you turn it on, or use voice, mention it in your privacy policy.

= Can the chat fill in my forms or book appointments by itself? =

This plugin gives visitors the link to the right form or booking page, and they fill it in there. Filling in and sending forms in the chat, and booking straight into a booking plugin, are features of the optional Puchkoo AI Pro add-on.

= Does the chat show a credit link? =

Only if you turn it on: Settings → Puchkoo AI → Appearance & limits → Show "Powered by" under the chat. It is off by default.

= Is there anything for developers? =

* Keys can live in wp-config.php instead of the database: define( 'AIBA_GEMINI_KEY', '...' ); (also AIBA_CLAUDE_KEY, AIBA_OPENAI_KEY, AIBA_GROQ_KEY).
* Filters: aiba_system_prompt, aiba_tool_definitions, aiba_execute_tool (add your own tools), aiba_max_knowledge_chars, aiba_api_base_url, aiba_client_ip, aiba_show_widget, aiba_voice_idle_seconds (seconds of silence before voice chat pauses, default 60), aiba_sells_online, aiba_page_hello, aiba_quick_actions.
* Add-ons hook in with the aiba_load_modules and aiba_modules_init actions and filters such as aiba_agent_class, aiba_chat_response, aiba_widget_script and aiba_widget_config. Their own settings use aiba_settings_defaults, aiba_settings_checkboxes, aiba_sanitize_settings and aiba_ui_styles, and appear on the settings page with aiba_admin_panels, aiba_admin_fields and aiba_admin_sections.
* REST: POST /wp-json/aiba/v1/chat and /wp-json/aiba/v1/transcribe.

== External services ==

This plugin is an interface to the AI service you set up. Activating it contacts no outside service: it only reads your own website's content from its database. It only contacts an AI service after you save an API key for it, and only when a visitor uses the chat, when you use the "Try it here" box, or when you test the connection on the settings page. The backup AI, if you set one, receives the same data when the main one is busy. The plugin does not send any data to its authors.

What is sent with each chat question: the question, the last few messages of that chat, your business details and the content of your public pages that the assistant read, the page the visitor is on, and what the assistant looked up to answer (for example products). For voice input: the recording of the spoken question ("Automatic" uses Groq, OpenAI or Gemini, whichever key you have).

= Google Gemini API (Google) =

Used for chat answers when Gemini is your main or backup AI, and for voice input when it does the speech recognition.
Address: https://generativelanguage.googleapis.com/
Terms: https://ai.google.dev/gemini-api/terms
Privacy policy: https://policies.google.com/privacy

= Anthropic Claude API (Anthropic) =

Used for chat answers when Claude is your main or backup AI. No voice recordings are sent to it.
Address: https://api.anthropic.com/
Terms: https://www.anthropic.com/legal/commercial-terms
Privacy policy: https://www.anthropic.com/legal/privacy

= OpenAI API (OpenAI) =

Used for chat answers when OpenAI is your main or backup AI, and for voice input when it does the speech recognition.
Address: https://api.openai.com/
Terms: https://openai.com/policies/business-terms/
Privacy policy: https://openai.com/policies/privacy-policy/

= Groq API (Groq) =

Used for chat answers when Groq is your main or backup AI, and for voice input when it does the speech recognition.
Address: https://api.groq.com/
Terms: https://groq.com/terms-of-use
Privacy policy: https://groq.com/privacy-policy

The browser's own speech recognition, used only where a recording can't be made, is provided by the visitor's browser (for example by Google in Chrome), not by this plugin.

== Changelog ==

= 2.9.2 =
* Removed: support for IKS (IntelliKid Systems) web forms. The plugin no longer contacts IntelliKid Systems. Activating the plugin contacts no outside service.
* Changed: activating the plugin no longer requests the home page to find the website's colour; that check runs in the background.

= 2.9.1 =
* Changed: offer as many chat languages as you like (the limit of 3 is gone).
* Changed: the settings page only shows this plugin's own settings. Settings of add-ons are added by the add-on itself.
* Fixed: the website's colour is found in stylesheets of custom uploads and theme locations (paths from wp_upload_dir() and the theme functions).
* Changed: uninstalling removes this plugin's own data only.
* Readme: the setup (your own API key) is described more clearly.

= 2.9.0 (3 Nov 2026) =
* Renamed to Puchkoo AI (previously AI Business Assistant). Settings, keys and saved data are kept.

Older versions: see changelog.txt in the plugin folder.
