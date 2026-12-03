<?php
/**
 * The languages the website owner can offer in the chat (Settings → Chat languages: any of them).
 *
 * When the chat opens the visitor picks one of them and the assistant answers only in that language. Only a few
 * fixed lines are needed in each language (the language question, the confirmation, the reminder and the switch
 * message); everything else the assistant writes itself, in the chosen language. The rest of the chat's own
 * interface stays in English (Hindi keeps its full translation in the chat widget).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIBA_Languages {

	/** @var array|null */
	private static $all = null;

	/**
	 * Every language that can be offered: base code => code (BCP-47, for speech), label, English name, script (a
	 * regex for its letters, '' = Latin letters), translit (often typed in English letters), words (its names, for
	 * "talk in Tamil"), texts.
	 */
	public static function all() {
		if ( null !== self::$all ) {
			return self::$all;
		}
		self::$all = array(
			'en' => self::lang( 'en-IN', 'English', 'English', '', false, 'english|inglish|angrezi|angreji|इंग्लिश|अंग्रेज़ी|अंग्रेजी', array(
				'pick'         => 'Please choose your language.',
				'first'        => 'Please choose your language first.',
				'voice'        => 'Which language would you like to talk in?',
				'ok'           => 'Great! We will chat in English. How can I help you today?',
				'reminder'     => 'You selected English, so please continue in English. If you want to change your language, just let me know and I will reset it for you.',
				'switched'     => 'Sure! From now on we will chat in English. How can I help you?',
				'here_service' => 'What would you like to know? I can tell you about our services or book an appointment for you.',
				'here_shop'    => 'What would you like to know about our products?',
				'to'           => 'Switch to English',
			) ),
			'en-gb' => self::lang( 'en-GB', 'English (UK)', 'British English', '', false, 'english|inglish|british|uk english|angrezi|angreji|इंग्लिश|अंग्रेज़ी|अंग्रेजी', array(
				'pick'         => 'Please choose your language.',
				'first'        => 'Please choose your language first.',
				'voice'        => 'Which language would you like to talk in?',
				'ok'           => 'Great! We will chat in English. How can I help you today?',
				'reminder'     => 'You selected English, so please continue in English. If you want to change your language, just let me know and I will reset it for you.',
				'switched'     => 'Sure! From now on we will chat in English. How can I help you?',
				'here_service' => 'What would you like to know? I can tell you about our services or book an appointment for you.',
				'here_shop'    => 'What would you like to know about our products?',
				'to'           => 'Switch to English',
			) ),
			'en-us' => self::lang( 'en-US', 'English (US)', 'American English', '', false, 'english|inglish|american|us english|angrezi|angreji|इंग्लिश|अंग्रेज़ी|अंग्रेजी', array(
				'pick'         => 'Please choose your language.',
				'first'        => 'Please choose your language first.',
				'voice'        => 'Which language would you like to talk in?',
				'ok'           => 'Great! We will chat in English. How can I help you today?',
				'reminder'     => 'You selected English, so please continue in English. If you want to change your language, just let me know and I will reset it for you.',
				'switched'     => 'Sure! From now on we will chat in English. How can I help you?',
				'here_service' => 'What would you like to know? I can tell you about our services or book an appointment for you.',
				'here_shop'    => 'What would you like to know about our products?',
				'to'           => 'Switch to English',
			) ),
			'hi' => self::lang( 'hi-IN', 'हिन्दी (Hindi)', 'Hindi', '\p{Devanagari}', true, 'hindi|hindee|hindustani|हिंदी|हिन्दी', array(
				'pick'         => 'कृपया अपनी भाषा चुनें।',
				'first'        => 'कृपया पहले अपनी भाषा चुनें।',
				'voice'        => 'आप किस भाषा में बात करना चाहेंगे?',
				'ok'           => 'बहुत बढ़िया! हम हिंदी में बात करेंगे। बताइए, मैं आपकी क्या मदद कर सकती हूँ?',
				'reminder'     => 'आपने हिंदी भाषा चुनी है, इसलिए कृपया हिंदी में ही बात करें। अगर आप अपनी भाषा बदलना चाहते हैं, तो मुझे बताइए, मैं आपकी भाषा बदल दूँगी।',
				'switched'     => 'ठीक है! अब से हम हिंदी में बात करेंगे। बताइए, मैं आपकी क्या मदद कर सकती हूँ?',
				'here_service' => 'आप क्या जानना चाहेंगे? मैं हमारी सेवाओं के बारे में बता सकती हूँ या आपकी बुकिंग कर सकती हूँ।',
				'here_shop'    => 'आप हमारे किस प्रोडक्ट के बारे में जानना चाहेंगे?',
				'to'           => 'हिन्दी में बदलें',
			) ),
			'bn' => self::lang( 'bn-IN', 'বাংলা (Bengali)', 'Bengali', '\p{Bengali}', true, 'bengali|bangla|বাংলা', array(
				'pick'         => 'অনুগ্রহ করে আপনার ভাষা বেছে নিন।',
				'first'        => 'অনুগ্রহ করে প্রথমে আপনার ভাষা বেছে নিন।',
				'voice'        => 'আপনি কোন ভাষায় কথা বলতে চান?',
				'ok'           => 'দারুণ! আমরা বাংলায় কথা বলব। বলুন, আমি আপনাকে কীভাবে সাহায্য করতে পারি?',
				'reminder'     => 'আপনি বাংলা বেছে নিয়েছেন, তাই অনুগ্রহ করে বাংলাতেই কথা বলুন। ভাষা বদলাতে চাইলে আমাকে জানান, আমি বদলে দেব।',
				'switched'     => 'ঠিক আছে! এখন থেকে আমরা বাংলায় কথা বলব। বলুন, আমি আপনাকে কীভাবে সাহায্য করতে পারি?',
				'here_service' => 'আপনি কী জানতে চান? আমি আমাদের পরিষেবা সম্পর্কে বলতে পারি বা আপনার জন্য অ্যাপয়েন্টমেন্ট বুক করতে পারি।',
				'here_shop'    => 'আমাদের কোন পণ্য সম্পর্কে জানতে চান?',
				'to'           => 'বাংলায় বদলান',
			) ),
			'ta' => self::lang( 'ta-IN', 'தமிழ் (Tamil)', 'Tamil', '\p{Tamil}', true, 'tamil|தமிழ்', array(
				'pick'         => 'தயவுசெய்து உங்கள் மொழியைத் தேர்ந்தெடுக்கவும்.',
				'first'        => 'தயவுசெய்து முதலில் உங்கள் மொழியைத் தேர்ந்தெடுக்கவும்.',
				'voice'        => 'நீங்கள் எந்த மொழியில் பேச விரும்புகிறீர்கள்?',
				'ok'           => 'அருமை! நாம் தமிழில் பேசுவோம். நான் உங்களுக்கு எப்படி உதவ முடியும்?',
				'reminder'     => 'நீங்கள் தமிழைத் தேர்ந்தெடுத்துள்ளீர்கள், எனவே தயவுசெய்து தமிழிலேயே தொடருங்கள். மொழியை மாற்ற விரும்பினால் என்னிடம் சொல்லுங்கள், நான் மாற்றித் தருகிறேன்.',
				'switched'     => 'சரி! இனி நாம் தமிழில் பேசுவோம். நான் உங்களுக்கு எப்படி உதவ முடியும்?',
				'here_service' => 'நீங்கள் என்ன தெரிந்துகொள்ள விரும்புகிறீர்கள்? எங்கள் சேவைகளைப் பற்றிச் சொல்லலாம் அல்லது உங்களுக்காக ஒரு சந்திப்பை முன்பதிவு செய்யலாம்.',
				'here_shop'    => 'எங்கள் எந்தப் பொருளைப் பற்றித் தெரிந்துகொள்ள விரும்புகிறீர்கள்?',
				'to'           => 'தமிழுக்கு மாற்றவும்',
			) ),
			'te' => self::lang( 'te-IN', 'తెలుగు (Telugu)', 'Telugu', '\p{Telugu}', true, 'telugu|తెలుగు', array(
				'pick'         => 'దయచేసి మీ భాషను ఎంచుకోండి.',
				'first'        => 'దయచేసి ముందుగా మీ భాషను ఎంచుకోండి.',
				'voice'        => 'మీరు ఏ భాషలో మాట్లాడాలనుకుంటున్నారు?',
				'ok'           => 'చాలా బాగుంది! మనం తెలుగులో మాట్లాడుకుందాం. నేను మీకు ఎలా సహాయం చేయగలను?',
				'reminder'     => 'మీరు తెలుగును ఎంచుకున్నారు, కాబట్టి దయచేసి తెలుగులోనే కొనసాగించండి. భాషను మార్చాలనుకుంటే నాకు చెప్పండి, నేను మార్చేస్తాను.',
				'switched'     => 'సరే! ఇకపై మనం తెలుగులో మాట్లాడుకుందాం. నేను మీకు ఎలా సహాయం చేయగలను?',
				'here_service' => 'మీరు ఏమి తెలుసుకోవాలనుకుంటున్నారు? మా సేవల గురించి చెప్పగలను లేదా మీ కోసం అపాయింట్‌మెంట్ బుక్ చేయగలను.',
				'here_shop'    => 'మా ఏ ఉత్పత్తి గురించి తెలుసుకోవాలనుకుంటున్నారు?',
				'to'           => 'తెలుగులోకి మార్చండి',
			) ),
			'mr' => self::lang( 'mr-IN', 'मराठी (Marathi)', 'Marathi', '\p{Devanagari}', true, 'marathi|मराठी', array(
				'pick'         => 'कृपया तुमची भाषा निवडा.',
				'first'        => 'कृपया आधी तुमची भाषा निवडा.',
				'voice'        => 'तुम्हाला कोणत्या भाषेत बोलायला आवडेल?',
				'ok'           => 'छान! आपण मराठीत बोलूया. सांगा, मी तुमची कशी मदत करू शकते?',
				'reminder'     => 'तुम्ही मराठी भाषा निवडली आहे, म्हणून कृपया मराठीतच बोला. भाषा बदलायची असल्यास मला सांगा, मी ती बदलून देईन.',
				'switched'     => 'ठीक आहे! आतापासून आपण मराठीत बोलूया. सांगा, मी तुमची कशी मदत करू शकते?',
				'here_service' => 'तुम्हाला काय जाणून घ्यायचे आहे? मी आमच्या सेवांबद्दल सांगू शकते किंवा तुमची अपॉइंटमेंट बुक करू शकते.',
				'here_shop'    => 'तुम्हाला आमच्या कोणत्या उत्पादनाबद्दल जाणून घ्यायचे आहे?',
				'to'           => 'मराठीत बदला',
			) ),
			'gu' => self::lang( 'gu-IN', 'ગુજરાતી (Gujarati)', 'Gujarati', '\p{Gujarati}', true, 'gujarati|ગુજરાતી', array(
				'pick'         => 'કૃપા કરીને તમારી ભાષા પસંદ કરો.',
				'first'        => 'કૃપા કરીને પહેલાં તમારી ભાષા પસંદ કરો.',
				'voice'        => 'તમે કઈ ભાષામાં વાત કરવા માંગો છો?',
				'ok'           => 'સરસ! આપણે ગુજરાતીમાં વાત કરીશું. કહો, હું તમારી શું મદદ કરી શકું?',
				'reminder'     => 'તમે ગુજરાતી પસંદ કરી છે, તેથી કૃપા કરીને ગુજરાતીમાં જ વાત કરો. ભાષા બદલવી હોય તો મને કહો, હું બદલી આપીશ.',
				'switched'     => 'ઠીક છે! હવેથી આપણે ગુજરાતીમાં વાત કરીશું. કહો, હું તમારી શું મદદ કરી શકું?',
				'here_service' => 'તમે શું જાણવા માંગો છો? હું અમારી સેવાઓ વિશે કહી શકું અથવા તમારા માટે એપોઇન્ટમેન્ટ બુક કરી શકું.',
				'here_shop'    => 'તમે અમારા કયા ઉત્પાદન વિશે જાણવા માંગો છો?',
				'to'           => 'ગુજરાતીમાં બદલો',
			) ),
			'kn' => self::lang( 'kn-IN', 'ಕನ್ನಡ (Kannada)', 'Kannada', '\p{Kannada}', true, 'kannada|ಕನ್ನಡ', array(
				'pick'         => 'ದಯವಿಟ್ಟು ನಿಮ್ಮ ಭಾಷೆಯನ್ನು ಆಯ್ಕೆಮಾಡಿ.',
				'first'        => 'ದಯವಿಟ್ಟು ಮೊದಲು ನಿಮ್ಮ ಭಾಷೆಯನ್ನು ಆಯ್ಕೆಮಾಡಿ.',
				'voice'        => 'ನೀವು ಯಾವ ಭಾಷೆಯಲ್ಲಿ ಮಾತನಾಡಲು ಬಯಸುತ್ತೀರಿ?',
				'ok'           => 'ಒಳ್ಳೆಯದು! ನಾವು ಕನ್ನಡದಲ್ಲಿ ಮಾತನಾಡೋಣ. ನಾನು ನಿಮಗೆ ಹೇಗೆ ಸಹಾಯ ಮಾಡಬಹುದು?',
				'reminder'     => 'ನೀವು ಕನ್ನಡವನ್ನು ಆಯ್ಕೆ ಮಾಡಿದ್ದೀರಿ, ಆದ್ದರಿಂದ ದಯವಿಟ್ಟು ಕನ್ನಡದಲ್ಲೇ ಮುಂದುವರಿಸಿ. ಭಾಷೆ ಬದಲಾಯಿಸಬೇಕಾದರೆ ನನಗೆ ತಿಳಿಸಿ, ನಾನು ಬದಲಾಯಿಸುತ್ತೇನೆ.',
				'switched'     => 'ಸರಿ! ಇನ್ನು ಮುಂದೆ ನಾವು ಕನ್ನಡದಲ್ಲಿ ಮಾತನಾಡೋಣ. ನಾನು ನಿಮಗೆ ಹೇಗೆ ಸಹಾಯ ಮಾಡಬಹುದು?',
				'here_service' => 'ನೀವು ಏನು ತಿಳಿಯಲು ಬಯಸುತ್ತೀರಿ? ನಮ್ಮ ಸೇವೆಗಳ ಬಗ್ಗೆ ಹೇಳಬಹುದು ಅಥವಾ ನಿಮಗಾಗಿ ಅಪಾಯಿಂಟ್‌ಮೆಂಟ್ ಬುಕ್ ಮಾಡಬಹುದು.',
				'here_shop'    => 'ನಮ್ಮ ಯಾವ ಉತ್ಪನ್ನದ ಬಗ್ಗೆ ತಿಳಿಯಲು ಬಯಸುತ್ತೀರಿ?',
				'to'           => 'ಕನ್ನಡಕ್ಕೆ ಬದಲಾಯಿಸಿ',
			) ),
			'ml' => self::lang( 'ml-IN', 'മലയാളം (Malayalam)', 'Malayalam', '\p{Malayalam}', true, 'malayalam|മലയാളം', array(
				'pick'         => 'ദയവായി നിങ്ങളുടെ ഭാഷ തിരഞ്ഞെടുക്കുക.',
				'first'        => 'ദയവായി ആദ്യം നിങ്ങളുടെ ഭാഷ തിരഞ്ഞെടുക്കുക.',
				'voice'        => 'ഏത് ഭാഷയിൽ സംസാരിക്കാനാണ് നിങ്ങൾ ആഗ്രഹിക്കുന്നത്?',
				'ok'           => 'കൊള്ളാം! നമുക്ക് മലയാളത്തിൽ സംസാരിക്കാം. ഞാൻ നിങ്ങളെ എങ്ങനെ സഹായിക്കണം?',
				'reminder'     => 'നിങ്ങൾ മലയാളം തിരഞ്ഞെടുത്തതിനാൽ ദയവായി മലയാളത്തിൽ തന്നെ തുടരുക. ഭാഷ മാറ്റണമെങ്കിൽ എന്നോട് പറയൂ, ഞാൻ മാറ്റിത്തരാം.',
				'switched'     => 'ശരി! ഇനി മുതൽ നമുക്ക് മലയാളത്തിൽ സംസാരിക്കാം. ഞാൻ നിങ്ങളെ എങ്ങനെ സഹായിക്കണം?',
				'here_service' => 'നിങ്ങൾക്ക് എന്താണ് അറിയേണ്ടത്? ഞങ്ങളുടെ സേവനങ്ങളെക്കുറിച്ച് പറയാം, അല്ലെങ്കിൽ നിങ്ങൾക്കായി ഒരു അപ്പോയിന്റ്മെന്റ് ബുക്ക് ചെയ്യാം.',
				'here_shop'    => 'ഞങ്ങളുടെ ഏത് ഉൽപ്പന്നത്തെക്കുറിച്ചാണ് നിങ്ങൾക്ക് അറിയേണ്ടത്?',
				'to'           => 'മലയാളത്തിലേക്ക് മാറ്റുക',
			) ),
			'pa' => self::lang( 'pa-IN', 'ਪੰਜਾਬੀ (Punjabi)', 'Punjabi', '\p{Gurmukhi}', true, 'punjabi|panjabi|ਪੰਜਾਬੀ', array(
				'pick'         => 'ਕਿਰਪਾ ਕਰਕੇ ਆਪਣੀ ਭਾਸ਼ਾ ਚੁਣੋ।',
				'first'        => 'ਕਿਰਪਾ ਕਰਕੇ ਪਹਿਲਾਂ ਆਪਣੀ ਭਾਸ਼ਾ ਚੁਣੋ।',
				'voice'        => 'ਤੁਸੀਂ ਕਿਹੜੀ ਭਾਸ਼ਾ ਵਿੱਚ ਗੱਲ ਕਰਨਾ ਚਾਹੋਗੇ?',
				'ok'           => 'ਬਹੁਤ ਵਧੀਆ! ਅਸੀਂ ਪੰਜਾਬੀ ਵਿੱਚ ਗੱਲ ਕਰਾਂਗੇ। ਦੱਸੋ, ਮੈਂ ਤੁਹਾਡੀ ਕੀ ਮਦਦ ਕਰ ਸਕਦੀ ਹਾਂ?',
				'reminder'     => 'ਤੁਸੀਂ ਪੰਜਾਬੀ ਚੁਣੀ ਹੈ, ਇਸ ਲਈ ਕਿਰਪਾ ਕਰਕੇ ਪੰਜਾਬੀ ਵਿੱਚ ਹੀ ਗੱਲ ਕਰੋ। ਜੇ ਤੁਸੀਂ ਭਾਸ਼ਾ ਬਦਲਣੀ ਚਾਹੁੰਦੇ ਹੋ, ਤਾਂ ਮੈਨੂੰ ਦੱਸੋ, ਮੈਂ ਬਦਲ ਦਿਆਂਗੀ।',
				'switched'     => 'ਠੀਕ ਹੈ! ਹੁਣ ਤੋਂ ਅਸੀਂ ਪੰਜਾਬੀ ਵਿੱਚ ਗੱਲ ਕਰਾਂਗੇ। ਦੱਸੋ, ਮੈਂ ਤੁਹਾਡੀ ਕੀ ਮਦਦ ਕਰ ਸਕਦੀ ਹਾਂ?',
				'here_service' => 'ਤੁਸੀਂ ਕੀ ਜਾਣਨਾ ਚਾਹੋਗੇ? ਮੈਂ ਸਾਡੀਆਂ ਸੇਵਾਵਾਂ ਬਾਰੇ ਦੱਸ ਸਕਦੀ ਹਾਂ ਜਾਂ ਤੁਹਾਡੀ ਅਪਾਇੰਟਮੈਂਟ ਬੁੱਕ ਕਰ ਸਕਦੀ ਹਾਂ।',
				'here_shop'    => 'ਤੁਸੀਂ ਸਾਡੇ ਕਿਹੜੇ ਉਤਪਾਦ ਬਾਰੇ ਜਾਣਨਾ ਚਾਹੋਗੇ?',
				'to'           => 'ਪੰਜਾਬੀ ਵਿੱਚ ਬਦਲੋ',
			) ),
			'ur' => self::lang( 'ur-IN', 'اردو (Urdu)', 'Urdu', '\p{Arabic}', true, 'urdu|اردو', array(
				'pick'         => 'براہِ کرم اپنی زبان منتخب کریں۔',
				'first'        => 'براہِ کرم پہلے اپنی زبان منتخب کریں۔',
				'voice'        => 'آپ کس زبان میں بات کرنا چاہیں گے؟',
				'ok'           => 'بہت خوب! ہم اردو میں بات کریں گے۔ بتائیے، میں آپ کی کیا مدد کر سکتی ہوں؟',
				'reminder'     => 'آپ نے اردو منتخب کی ہے، اس لیے براہِ کرم اردو میں ہی بات کریں۔ اگر آپ زبان بدلنا چاہتے ہیں تو مجھے بتائیے، میں بدل دوں گی۔',
				'switched'     => 'ٹھیک ہے! اب سے ہم اردو میں بات کریں گے۔ بتائیے، میں آپ کی کیا مدد کر سکتی ہوں؟',
				'here_service' => 'آپ کیا جاننا چاہیں گے؟ میں ہماری خدمات کے بارے میں بتا سکتی ہوں یا آپ کی اپائنٹمنٹ بک کر سکتی ہوں۔',
				'here_shop'    => 'آپ ہماری کس پروڈکٹ کے بارے میں جاننا چاہیں گے؟',
				'to'           => 'اردو میں بدلیں',
			) ),
			'or' => self::lang( 'or-IN', 'ଓଡ଼ିଆ (Odia)', 'Odia', '\p{Oriya}', true, 'odia|oriya|ଓଡ଼ିଆ|ଓଡିଆ', array(
				'pick'         => 'ଦୟାକରି ଆପଣଙ୍କ ଭାଷା ବାଛନ୍ତୁ।',
				'first'        => 'ଦୟାକରି ପ୍ରଥମେ ଆପଣଙ୍କ ଭାଷା ବାଛନ୍ତୁ।',
				'voice'        => 'ଆପଣ କେଉଁ ଭାଷାରେ କଥା ହେବାକୁ ଚାହାଁନ୍ତି?',
				'ok'           => 'ବହୁତ ଭଲ! ଆମେ ଓଡ଼ିଆରେ କଥା ହେବା। କୁହନ୍ତୁ, ମୁଁ ଆପଣଙ୍କୁ କିପରି ସାହାଯ୍ୟ କରିପାରିବି?',
				'reminder'     => 'ଆପଣ ଓଡ଼ିଆ ବାଛିଛନ୍ତି, ତେଣୁ ଦୟାକରି ଓଡ଼ିଆରେ ହିଁ କଥା ହୁଅନ୍ତୁ। ଭାଷା ବଦଳାଇବାକୁ ଚାହିଁଲେ ମୋତେ କୁହନ୍ତୁ, ମୁଁ ବଦଳାଇ ଦେବି।',
				'switched'     => 'ଠିକ୍ ଅଛି! ଏବେଠାରୁ ଆମେ ଓଡ଼ିଆରେ କଥା ହେବା। କୁହନ୍ତୁ, ମୁଁ ଆପଣଙ୍କୁ କିପରି ସାହାଯ୍ୟ କରିପାରିବି?',
				'here_service' => 'ଆପଣ କ’ଣ ଜାଣିବାକୁ ଚାହାଁନ୍ତି? ମୁଁ ଆମ ସେବା ବିଷୟରେ କହିପାରିବି କିମ୍ବା ଆପଣଙ୍କ ପାଇଁ ଆପଏଣ୍ଟମେଣ୍ଟ ବୁକ୍ କରିପାରିବି।',
				'here_shop'    => 'ଆପଣ ଆମର କେଉଁ ଉତ୍ପାଦ ବିଷୟରେ ଜାଣିବାକୁ ଚାହାଁନ୍ତି?',
				'to'           => 'ଓଡ଼ିଆକୁ ବଦଳାନ୍ତୁ',
			) ),
			'ne' => self::lang( 'ne-NP', 'नेपाली (Nepali)', 'Nepali', '\p{Devanagari}', true, 'nepali|नेपाली', array(
				'pick'         => 'कृपया आफ्नो भाषा छान्नुहोस्।',
				'first'        => 'कृपया पहिले आफ्नो भाषा छान्नुहोस्।',
				'voice'        => 'तपाईं कुन भाषामा कुरा गर्न चाहनुहुन्छ?',
				'ok'           => 'राम्रो! हामी नेपालीमा कुरा गरौँ। भन्नुहोस्, म तपाईंलाई कसरी मद्दत गर्न सक्छु?',
				'reminder'     => 'तपाईंले नेपाली छान्नुभएको छ, त्यसैले कृपया नेपालीमै कुरा गर्नुहोस्। भाषा बदल्न चाहनुहुन्छ भने मलाई भन्नुहोस्, म बदलिदिन्छु।',
				'switched'     => 'हुन्छ! अबदेखि हामी नेपालीमा कुरा गरौँ। भन्नुहोस्, म तपाईंलाई कसरी मद्दत गर्न सक्छु?',
				'here_service' => 'तपाईं के जान्न चाहनुहुन्छ? म हाम्रा सेवाहरूबारे बताउन सक्छु वा तपाईंको लागि अपोइन्टमेन्ट बुक गर्न सक्छु।',
				'here_shop'    => 'तपाईं हाम्रो कुन उत्पादनबारे जान्न चाहनुहुन्छ?',
				'to'           => 'नेपालीमा बदल्नुहोस्',
			) ),
			'es' => self::lang( 'es-ES', 'Español (Spanish)', 'Spanish', '', false, 'spanish|español|espanol|castellano', array(
				'pick'         => 'Por favor, elige tu idioma.',
				'first'        => 'Por favor, elige primero tu idioma.',
				'voice'        => '¿En qué idioma te gustaría hablar?',
				'ok'           => '¡Genial! Hablaremos en español. ¿En qué puedo ayudarte hoy?',
				'reminder'     => 'Has elegido español, así que por favor continúa en español. Si quieres cambiar de idioma, dímelo y lo cambiaré.',
				'switched'     => '¡Claro! A partir de ahora hablaremos en español. ¿En qué puedo ayudarte?',
				'here_service' => '¿Qué te gustaría saber? Puedo contarte sobre nuestros servicios o reservarte una cita.',
				'here_shop'    => '¿Sobre cuál de nuestros productos te gustaría saber?',
				'to'           => 'Cambiar a español',
			) ),
			'fr' => self::lang( 'fr-FR', 'Français (French)', 'French', '', false, 'french|français|francais', array(
				'pick'         => 'Veuillez choisir votre langue.',
				'first'        => 'Veuillez d’abord choisir votre langue.',
				'voice'        => 'Dans quelle langue souhaitez-vous parler ?',
				'ok'           => 'Parfait ! Nous allons discuter en français. Comment puis-je vous aider aujourd’hui ?',
				'reminder'     => 'Vous avez choisi le français, merci donc de continuer en français. Si vous souhaitez changer de langue, dites-le-moi et je la changerai.',
				'switched'     => 'Bien sûr ! À partir de maintenant, nous discutons en français. Comment puis-je vous aider ?',
				'here_service' => 'Que souhaitez-vous savoir ? Je peux vous parler de nos services ou vous réserver un rendez-vous.',
				'here_shop'    => 'Lequel de nos produits vous intéresse ?',
				'to'           => 'Passer au français',
			) ),
			'de' => self::lang( 'de-DE', 'Deutsch (German)', 'German', '', false, 'german|deutsch', array(
				'pick'         => 'Bitte wählen Sie Ihre Sprache.',
				'first'        => 'Bitte wählen Sie zuerst Ihre Sprache.',
				'voice'        => 'In welcher Sprache möchten Sie sprechen?',
				'ok'           => 'Super! Wir unterhalten uns auf Deutsch. Wie kann ich Ihnen heute helfen?',
				'reminder'     => 'Sie haben Deutsch gewählt, bitte schreiben Sie daher weiter auf Deutsch. Wenn Sie die Sprache ändern möchten, sagen Sie es mir einfach, dann stelle ich sie um.',
				'switched'     => 'Gern! Ab jetzt unterhalten wir uns auf Deutsch. Wie kann ich Ihnen helfen?',
				'here_service' => 'Was möchten Sie wissen? Ich kann Ihnen von unseren Leistungen erzählen oder einen Termin für Sie buchen.',
				'here_shop'    => 'Über welches unserer Produkte möchten Sie mehr wissen?',
				'to'           => 'Zu Deutsch wechseln',
			) ),
			'pt' => self::lang( 'pt-BR', 'Português (Portuguese)', 'Portuguese', '', false, 'portuguese|português|portugues', array(
				'pick'         => 'Por favor, escolha seu idioma.',
				'first'        => 'Por favor, escolha primeiro seu idioma.',
				'voice'        => 'Em qual idioma você gostaria de conversar?',
				'ok'           => 'Ótimo! Vamos conversar em português. Como posso ajudar você hoje?',
				'reminder'     => 'Você escolheu português, então, por favor, continue em português. Se quiser mudar de idioma, é só me dizer que eu mudo.',
				'switched'     => 'Claro! A partir de agora vamos conversar em português. Como posso ajudar?',
				'here_service' => 'O que você gostaria de saber? Posso falar sobre nossos serviços ou agendar um horário para você.',
				'here_shop'    => 'Sobre qual dos nossos produtos você gostaria de saber?',
				'to'           => 'Mudar para português',
			) ),
			'it' => self::lang( 'it-IT', 'Italiano (Italian)', 'Italian', '', false, 'italian|italiano', array(
				'pick'         => 'Per favore, scegli la tua lingua.',
				'first'        => 'Per favore, scegli prima la tua lingua.',
				'voice'        => 'In quale lingua vorresti parlare?',
				'ok'           => 'Perfetto! Parleremo in italiano. Come posso aiutarti oggi?',
				'reminder'     => 'Hai scelto l’italiano, quindi per favore continua in italiano. Se vuoi cambiare lingua, dimmelo e la cambierò.',
				'switched'     => 'Certo! D’ora in poi parleremo in italiano. Come posso aiutarti?',
				'here_service' => 'Cosa vorresti sapere? Posso parlarti dei nostri servizi o prenotarti un appuntamento.',
				'here_shop'    => 'Quale dei nostri prodotti ti interessa?',
				'to'           => 'Passa all’italiano',
			) ),
			'ru' => self::lang( 'ru-RU', 'Русский (Russian)', 'Russian', '\p{Cyrillic}', false, 'russian|русский|русском', array(
				'pick'         => 'Пожалуйста, выберите язык.',
				'first'        => 'Пожалуйста, сначала выберите язык.',
				'voice'        => 'На каком языке вы хотели бы говорить?',
				'ok'           => 'Отлично! Будем общаться на русском. Чем я могу вам помочь?',
				'reminder'     => 'Вы выбрали русский язык, поэтому, пожалуйста, продолжайте на русском. Если хотите сменить язык, просто скажите мне, и я его изменю.',
				'switched'     => 'Хорошо! С этого момента общаемся на русском. Чем я могу вам помочь?',
				'here_service' => 'Что бы вы хотели узнать? Я могу рассказать о наших услугах или записать вас на приём.',
				'here_shop'    => 'О каком из наших товаров вы хотели бы узнать?',
				'to'           => 'Перейти на русский',
			) ),
			'ar' => self::lang( 'ar-SA', 'العربية (Arabic)', 'Arabic', '\p{Arabic}', false, 'arabic|العربية|عربي', array(
				'pick'         => 'من فضلك اختر لغتك.',
				'first'        => 'من فضلك اختر لغتك أولاً.',
				'voice'        => 'بأي لغة تود التحدث؟',
				'ok'           => 'رائع! سنتحدث باللغة العربية. كيف يمكنني مساعدتك اليوم؟',
				'reminder'     => 'لقد اخترت اللغة العربية، لذا يرجى المتابعة بالعربية. إذا أردت تغيير اللغة فأخبرني وسأغيرها لك.',
				'switched'     => 'حسنًا! من الآن سنتحدث بالعربية. كيف يمكنني مساعدتك؟',
				'here_service' => 'ماذا تود أن تعرف؟ يمكنني إخبارك عن خدماتنا أو حجز موعد لك.',
				'here_shop'    => 'عن أي من منتجاتنا تود أن تعرف؟',
				'to'           => 'التبديل إلى العربية',
			) ),
			'he' => self::lang( 'he-IL', 'עברית (Hebrew)', 'Hebrew', '\p{Hebrew}', false, 'hebrew|ivrit|עברית', array(
				'pick'         => 'אנא בחרו את השפה שלכם.',
				'first'        => 'אנא בחרו קודם את השפה שלכם.',
				'voice'        => 'באיזו שפה תרצו לדבר?',
				'ok'           => 'מצוין! נדבר בעברית. איך אפשר לעזור לכם היום?',
				'reminder'     => 'בחרתם בעברית, לכן אנא המשיכו בעברית. אם תרצו להחליף שפה, פשוט אמרו לי ואשנה אותה עבורכם.',
				'switched'     => 'בטח! מעכשיו נדבר בעברית. איך אפשר לעזור לכם?',
				'here_service' => 'מה תרצו לדעת? אוכל לספר לכם על השירותים שלנו או לקבוע לכם תור.',
				'here_shop'    => 'על איזה מוצר שלנו תרצו לשמוע?',
				'to'           => 'מעבר לעברית',
			) ),
			'tr' => self::lang( 'tr-TR', 'Türkçe (Turkish)', 'Turkish', '', false, 'turkish|türkçe|turkce', array(
				'pick'         => 'Lütfen dilinizi seçin.',
				'first'        => 'Lütfen önce dilinizi seçin.',
				'voice'        => 'Hangi dilde konuşmak istersiniz?',
				'ok'           => 'Harika! Türkçe konuşacağız. Bugün size nasıl yardımcı olabilirim?',
				'reminder'     => 'Türkçeyi seçtiniz, bu yüzden lütfen Türkçe devam edin. Dili değiştirmek isterseniz bana söyleyin, değiştireyim.',
				'switched'     => 'Tabii! Bundan sonra Türkçe konuşacağız. Size nasıl yardımcı olabilirim?',
				'here_service' => 'Ne öğrenmek istersiniz? Size hizmetlerimizden bahsedebilir veya randevu ayarlayabilirim.',
				'here_shop'    => 'Hangi ürünümüz hakkında bilgi almak istersiniz?',
				'to'           => 'Türkçe’ye geç',
			) ),
			'id' => self::lang( 'id-ID', 'Bahasa Indonesia (Indonesian)', 'Indonesian', '', false, 'indonesian|bahasa indonesia', array(
				'pick'         => 'Silakan pilih bahasa Anda.',
				'first'        => 'Silakan pilih bahasa Anda terlebih dahulu.',
				'voice'        => 'Anda ingin berbicara dalam bahasa apa?',
				'ok'           => 'Bagus! Kita akan mengobrol dalam bahasa Indonesia. Ada yang bisa saya bantu hari ini?',
				'reminder'     => 'Anda memilih bahasa Indonesia, jadi silakan lanjutkan dalam bahasa Indonesia. Jika ingin mengganti bahasa, beri tahu saya dan akan saya ganti.',
				'switched'     => 'Baik! Mulai sekarang kita mengobrol dalam bahasa Indonesia. Ada yang bisa saya bantu?',
				'here_service' => 'Apa yang ingin Anda ketahui? Saya bisa menjelaskan layanan kami atau membuatkan janji temu untuk Anda.',
				'here_shop'    => 'Produk kami yang mana yang ingin Anda ketahui?',
				'to'           => 'Ganti ke bahasa Indonesia',
			) ),
			'zh' => self::lang( 'zh-CN', '中文 (Chinese)', 'Chinese', '\p{Han}', false, 'chinese|mandarin|中文|汉语|普通话', array(
				'pick'         => '请选择您的语言。',
				'first'        => '请先选择您的语言。',
				'voice'        => '您想用哪种语言交流？',
				'ok'           => '太好了！我们将用中文交流。今天有什么可以帮您？',
				'reminder'     => '您选择了中文，请继续使用中文。如果您想更换语言，请告诉我，我会为您更改。',
				'switched'     => '好的！从现在起我们用中文交流。有什么可以帮您？',
				'here_service' => '您想了解什么？我可以介绍我们的服务，或为您预约。',
				'here_shop'    => '您想了解我们的哪款产品？',
				'to'           => '切换到中文',
			) ),
			'ja' => self::lang( 'ja-JP', '日本語 (Japanese)', 'Japanese', '[\p{Han}\p{Hiragana}\p{Katakana}]', false, 'japanese|日本語', array(
				'pick'         => '言語を選んでください。',
				'first'        => 'まず言語を選んでください。',
				'voice'        => 'どの言語で話したいですか？',
				'ok'           => 'いいですね！日本語でお話ししましょう。今日はどのようなご用件でしょうか？',
				'reminder'     => '日本語が選ばれていますので、日本語でお話しください。言語を変えたい場合はお知らせください。変更いたします。',
				'switched'     => 'かしこまりました！これからは日本語でお話しします。どのようなご用件でしょうか？',
				'here_service' => '何をお知りになりたいですか？サービスについてご案内したり、ご予約をお取りしたりできます。',
				'here_shop'    => 'どの商品についてお知りになりたいですか？',
				'to'           => '日本語に切り替える',
			) ),
			'ko' => self::lang( 'ko-KR', '한국어 (Korean)', 'Korean', '\p{Hangul}', false, 'korean|한국어|한국말', array(
				'pick'         => '언어를 선택해 주세요.',
				'first'        => '먼저 언어를 선택해 주세요.',
				'voice'        => '어떤 언어로 이야기하고 싶으세요?',
				'ok'           => '좋아요! 한국어로 대화할게요. 오늘 무엇을 도와드릴까요?',
				'reminder'     => '한국어를 선택하셨으니 한국어로 계속 말씀해 주세요. 언어를 바꾸고 싶으시면 말씀해 주세요. 바꿔 드릴게요.',
				'switched'     => '네! 지금부터 한국어로 대화할게요. 무엇을 도와드릴까요?',
				'here_service' => '무엇이 궁금하신가요? 저희 서비스에 대해 알려 드리거나 예약을 도와드릴 수 있어요.',
				'here_shop'    => '저희 제품 중 어떤 것이 궁금하신가요?',
				'to'           => '한국어로 전환',
			) ),
		);
		self::$all = (array) apply_filters( 'aiba_chat_languages', self::$all );
		return self::$all;
	}

	private static function lang( $code, $label, $name, $script, $translit, $words, array $texts ) {
		return array(
			'code'     => $code,
			'label'    => $label,
			'name'     => $name,
			'script'   => $script,
			'translit' => $translit,
			'words'    => $words,
			'texts'    => $texts,
		);
	}

	/** 'ta-IN' => 'ta'. */
	public static function base( $code ) {
		return strtolower( substr( (string) $code, 0, 2 ) );
	}

	/** One language, by any code of it ('ta', 'ta-IN'), or null. English (UK) and English (US) by their own codes. */
	public static function get( $code ) {
		$all = self::all();
		$key = strtolower( str_replace( '_', '-', (string) $code ) );
		if ( isset( $all[ $key ] ) ) {
			return $all[ $key ];
		}
		$base = self::base( $code );
		return isset( $all[ $base ] ) ? $all[ $base ] : null;
	}

	/** For the settings page: base code => label. */
	public static function choices() {
		$out = array();
		foreach ( self::all() as $base => $l ) {
			$out[ $base ] = $l['label'];
		}
		return $out;
	}

	/**
	 * Known languages only, in the list's order, one English at most (English, English (UK) or English (US): they are
	 * the same language), and at least English.
	 */
	public static function clean( array $codes ) {
		$all  = self::all();
		$want = array();
		foreach ( $codes as $c ) {
			$k      = sanitize_key( (string) $c );
			$want[] = isset( $all[ $k ] ) ? $k : self::base( $k );
		}
		$out     = array();
		$english = false;
		foreach ( array_keys( $all ) as $key ) {
			if ( ! in_array( $key, $want, true ) ) {
				continue;
			}
			if ( 'en' === self::base( $key ) ) {
				if ( $english ) {
					continue;
				}
				$english = true;
			}
			$out[] = $key;
		}
		return $out ? $out : array( 'en' );
	}

	/** The languages the owner chose (base codes). Sites set up before this setting keep English and Hindi. */
	public static function selected() {
		$sel = AIBA_Settings::get( 'chat_languages' );
		return self::clean( is_array( $sel ) ? $sel : array( 'en', 'hi' ) );
	}

	/** A fixed line in a language ('pick', 'ok', 'reminder'…); English when the language has none. */
	public static function text( $code, $key ) {
		$l = self::get( $code );
		if ( $l && isset( $l['texts'][ $key ] ) ) {
			return (string) $l['texts'][ $key ];
		}
		$en = self::get( 'en' );
		return isset( $en['texts'][ $key ] ) ? (string) $en['texts'][ $key ] : '';
	}

	/** The assistant's fixed answers (AIBA_Agent::language_text): 'choose', 'here', 'reminder', 'switched'. */
	public static function agent_text( $code, $key ) {
		if ( 'choose' === $key ) {
			// "Please choose your language first." once in each language offered.
			$lines = array();
			foreach ( array_keys( AIBA_Settings::primary_languages() ) as $c ) {
				$t = self::text( $c, 'first' );
				if ( '' !== $t && ! in_array( $t, $lines, true ) ) {
					$lines[] = $t;
				}
			}
			return $lines ? implode( "\n", $lines ) : self::text( 'en', 'first' );
		}
		if ( 'here' === $key ) {
			$service = class_exists( 'AIBA_Profile' ) && ! AIBA_Profile::sells_online();
			$text    = self::text( $code, $service ? 'here_service' : 'here_shop' );
			// Only what the assistant can do: the question alone ("What would you like to know?"), without "… or book an
			// appointment for you". An add-on that books for the visitor keeps the whole line (aiba_here_text).
			$short = ( $service && preg_match( '/^(.*?[?\x{FF1F}\x{061F}])\s*\S/u', $text, $m ) ) ? $m[1] : $text;
			return (string) apply_filters( 'aiba_here_text', $short, $text, $code );
		}
		return self::text( $code, $key );
	}

	/** For the chat widget: each offered language's question, confirmation, switch button and names. */
	public static function front_texts( array $primary ) {
		$out = array();
		foreach ( array_keys( $primary ) as $code ) {
			$l = self::get( $code );
			if ( ! $l ) {
				continue;
			}
			$out[ $code ] = array(
				'ok'    => self::text( $code, 'ok' ),
				'to'    => self::text( $code, 'to' ),
				'pick'  => self::text( $code, 'pick' ),
				'first' => self::text( $code, 'first' ),
				'voice' => self::text( $code, 'voice' ),
				'words' => (string) $l['words'],
			);
		}
		return $out;
	}

	/** "Chat in English, Tamil or Spanish" under the assistant's name. */
	public static function subtitle( array $primary ) {
		$names = array();
		foreach ( array_keys( $primary ) as $code ) {
			$l = self::get( $code );
			if ( $l && ! in_array( $l['name'], $names, true ) ) {
				$names[] = $l['name'];
			}
		}
		if ( ! $names ) {
			return __( 'Chat in English or Hindi', 'puchkoo-ai' );
		}
		$last = array_pop( $names );
		$list = $names ? implode( ', ', $names ) . ' ' . __( 'or', 'puchkoo-ai' ) . ' ' . $last : $last;
		/* translators: %s: the chat's languages, e.g. "English or Hindi" */
		return sprintf( __( 'Chat in %s', 'puchkoo-ai' ), $list );
	}
}
