<?php
/**
 * The visitor's language for the chatbot's fixed lines (same 14 languages
 * and detection rule as the PluginChatBot app). The AI's own answers already
 * follow the visitor's language; these are the lines the plugin writes
 * itself, with no AI call: the details questions, "a person will reply",
 * the ticket thanks, the rating card and the form labels in the widget.
 *
 * English (and any language without a translation) uses the plugin's normal
 * translatable strings, so the site language still applies.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'nafcorp_visitor_languages' ) ) {
    function nafcorp_visitor_languages() {
        return array( 'en', 'es', 'fr', 'de', 'pt', 'it', 'id', 'vi', 'ar', 'bn', 'hi', 'zh', 'ja', 'ko' );
    }
}

if ( ! function_exists( 'nafcorp_normalize_visitor_language' ) ) {
    /**
     * "pt-BR" -> "pt"; '' when it is not one of the 14.
     */
    function nafcorp_normalize_visitor_language( $value ) {
        $lang = strtolower( substr( preg_replace( '/[^A-Za-z]/', '', substr( (string) $value, 0, 2 ) ), 0, 2 ) );
        return in_array( $lang, nafcorp_visitor_languages(), true ) ? $lang : '';
    }
}

if ( ! function_exists( 'nafcorp_vl_stopwords' ) ) {
    function nafcorp_vl_stopwords() {
        return array(
            'en' => array( 'the', 'and', 'is', 'are', 'you', 'do', 'does', 'to', 'of', 'it', 'for', 'my', 'can', 'what', 'how', 'have', 'with', 'your', 'i', 'a', 'hi', 'hello', 'thanks', 'please', 'much', 'price', 'want', 'need', 'where', 'when', 'open' ),
            'es' => array( 'el', 'los', 'las', 'que', 'y', 'en', 'una', 'por', 'para', 'con', 'es', 'hola', 'gracias', 'cuánto', 'cuanto', 'cuesta', 'precio', 'tienen', 'puedo', 'qué', 'quiero', 'dónde', 'donde', 'cómo', 'usted', 'envío', 'envio', 'mi', 'sí', 'hacen', 'abren', 'del' ),
            'pt' => array( 'os', 'as', 'que', 'em', 'uma', 'para', 'com', 'é', 'olá', 'obrigado', 'obrigada', 'quanto', 'custa', 'preço', 'vocês', 'voces', 'posso', 'quero', 'onde', 'como', 'não', 'nao', 'sim', 'você', 'voce', 'meu', 'minha', 'tem', 'do', 'da', 'abrem' ),
            'fr' => array( 'le', 'les', 'des', 'du', 'que', 'et', 'en', 'une', 'pour', 'avec', 'est', 'bonjour', 'merci', 'combien', 'coûte', 'prix', 'vous', 'je', 'puis', 'où', 'comment', 'ne', 'pas', 'oui', 'mon', 'ma', 'livrez', 'avez', 'êtes', 'ouvert' ),
            'de' => array( 'der', 'die', 'das', 'und', 'ist', 'ein', 'eine', 'für', 'mit', 'ich', 'sie', 'hallo', 'danke', 'wie', 'viel', 'kostet', 'preis', 'haben', 'kann', 'wo', 'nicht', 'ja', 'mein', 'meine', 'bitte', 'gibt', 'es', 'geöffnet', 'liefern' ),
            'it' => array( 'il', 'lo', 'gli', 'di', 'che', 'e', 'un', 'per', 'con', 'è', 'ciao', 'grazie', 'quanto', 'costa', 'prezzo', 'avete', 'posso', 'voglio', 'dove', 'come', 'non', 'sì', 'mio', 'mia', 'buongiorno', 'siete', 'aperti' ),
            'id' => array( 'yang', 'dan', 'di', 'ke', 'dari', 'ini', 'itu', 'saya', 'anda', 'apa', 'berapa', 'harga', 'bisa', 'tidak', 'ada', 'untuk', 'dengan', 'terima', 'kasih', 'halo', 'mau', 'apakah', 'kami', 'kirim', 'buka' ),
        );
    }
}

if ( ! function_exists( 'nafcorp_detect_visitor_language' ) ) {
    /**
     * The language of one visitor message: the script for non-Latin
     * languages, common words and letters for Latin ones. '' when it cannot
     * tell (a bare name, an email address).
     */
    function nafcorp_detect_visitor_language( $text ) {
        $value = function_exists( 'mb_substr' ) ? mb_substr( (string) $text, 0, 500 ) : substr( (string) $text, 0, 500 );
        if ( '' === trim( $value ) ) {
            return '';
        }
        if ( preg_match( '/[\x{3040}-\x{30FF}]/u', $value ) ) {
            return 'ja';
        }
        if ( preg_match( '/[\x{AC00}-\x{D7AF}]/u', $value ) ) {
            return 'ko';
        }
        if ( preg_match( '/[\x{4E00}-\x{9FFF}]/u', $value ) ) {
            return 'zh';
        }
        if ( preg_match( '/[\x{0980}-\x{09FF}]/u', $value ) ) {
            return 'bn';
        }
        if ( preg_match( '/[\x{0900}-\x{097F}]/u', $value ) ) {
            return 'hi';
        }
        // Arabic script: Arabic itself, not Persian or Urdu (no translation).
        if ( preg_match( '/[\x{0600}-\x{06FF}]/u', $value ) ) {
            return preg_match( '/[پچژگکیٹڈڑںےۓ]/u', $value ) ? '' : 'ar';
        }
        // Letters only Vietnamese uses.
        if ( preg_match( '/[ăđơưạảấầẩẫậắằẳẵặẹẻẽếềểễệỉịọỏốồổỗộớờởỡợụủứừửữựỳỵỷỹ]/iu', $value ) ) {
            return 'vi';
        }
        $lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $value ) : strtolower( $value );
        if ( ! preg_match_all( '/\p{L}+/u', $lower, $m ) ) {
            return '';
        }
        $sets   = nafcorp_vl_stopwords();
        $scores = array_fill_keys( array_keys( $sets ), 0 );
        foreach ( $m[0] as $word ) {
            foreach ( $sets as $lang => $words ) {
                if ( in_array( $word, $words, true ) ) {
                    $scores[ $lang ]++;
                }
            }
        }
        if ( preg_match( '/[ñ¿¡]/u', $value ) ) {
            $scores['es'] += 2;
        }
        if ( preg_match( '/[ãõç]/u', $value ) ) {
            $scores['pt'] += 2;
        }
        if ( preg_match( '/[ßäöü]/u', $value ) ) {
            $scores['de'] += 2;
        }
        if ( preg_match( '/[èêëœ]/u', $value ) ) {
            $scores['fr'] += 1;
        }
        // Highest first; ties keep the list order (like the app's stable sort).
        $ranked = array_keys( $scores );
        usort(
            $ranked,
            static function ( $a, $b ) use ( $scores ) {
                return $scores[ $b ] <=> $scores[ $a ];
            }
        );
        $best   = $ranked[0];
        $top    = $scores[ $best ];
        $second = $scores[ $ranked[1] ];
        if ( $top < 2 || $top === $second ) {
            return ( $top >= 1 && 'en' === $best ) ? 'en' : '';
        }
        return $best;
    }
}

if ( ! function_exists( 'nafcorp_chat_language' ) ) {
    /**
     * The visitor's language for this chat ('' = not known yet).
     */
    function nafcorp_chat_language() {
        return nafcorp_normalize_visitor_language( (string) nafcorp_state_get( 'nafcorp_visitor_lang', '' ) );
    }
}

if ( ! function_exists( 'nafcorp_visitor_language_update' ) ) {
    /**
     * Read the language of a new visitor message; keep the earlier one when
     * this message does not tell (a name, an email, "ok").
     */
    function nafcorp_visitor_language_update( $message ) {
        $lang = nafcorp_detect_visitor_language( $message );
        if ( '' !== $lang && $lang !== nafcorp_chat_language() ) {
            nafcorp_state_set( 'nafcorp_visitor_lang', $lang );
        }
        return '' !== $lang ? $lang : nafcorp_chat_language();
    }
}

if ( ! function_exists( 'nafcorp_vl_text' ) ) {
    /**
     * A fixed line in the visitor's language.
     *
     * @param string $key     Phrase key.
     * @param string $english The plugin's own (translatable) line, used for
     *                        English and any language without a translation.
     * @param string $lang    Visitor language ('' = unknown).
     * @param array  $vars    {name} style values.
     */
    function nafcorp_vl_text( $key, $english, $lang = null, $vars = array() ) {
        $lang  = null === $lang ? nafcorp_chat_language() : nafcorp_normalize_visitor_language( $lang );
        $table = nafcorp_vl_table();
        $text  = ( '' !== $lang && 'en' !== $lang && isset( $table[ $key ][ $lang ] ) ) ? $table[ $key ][ $lang ] : (string) $english;
        foreach ( (array) $vars as $name => $value ) {
            $text = str_replace( '{' . $name . '}', (string) $value, $text );
        }
        return $text;
    }
}

if ( ! function_exists( 'nafcorp_vl_capture_prompt' ) ) {
    /**
     * The "share your details" question: the owner's own text stays as
     * written; an empty one or one of the plugin's defaults follows the
     * visitor's language.
     */
    function nafcorp_vl_capture_prompt( $prompt ) {
        $prompt   = trim( (string) $prompt );
        $defaults = array(
            '',
            'Welcome! To help you better, please share your name and email address. Your phone number is optional.',
            'Welcome. To continue, please share your name and email address. Phone number is optional.',
            'Before we begin, please share your name and email. Your phone number is optional.',
            'Please share your name and email address to continue.',
            'Good day and welcome! 👋 It’s a pleasure to have you here. To help you better, could you please share your name and email address and phone number?',
        );
        if ( ! in_array( $prompt, $defaults, true ) ) {
            return $prompt;
        }
        $english = '' !== $prompt ? $prompt : __( 'Welcome! To help you better, please share your name and email address. Your phone number is optional.', 'plug-chatbot' );
        return nafcorp_vl_text( 'capture_prompt_default', $english );
    }
}

if ( ! function_exists( 'nafcorp_vl_widget_keys' ) ) {
    /**
     * Widget labels that follow the visitor's language.
     */
    function nafcorp_vl_widget_keys() {
        return array( 'rate_bad', 'rate_okay', 'rate_good', 'rate_skip', 'rate_wrong_title', 'rate_better_title', 'rate_reason_wrong_answer', 'rate_reason_too_slow', 'rate_reason_no_person', 'rate_reason_not_understood', 'rate_reason_other', 'rate_comment', 'rate_thanks', 'form_send', 'talk_to_person', 'leave_message', 'request_call', 'form_name', 'form_email', 'form_phone', 'form_message', 'form_consent', 'form_call_about', 'form_best_time', 'form_cancel', 'form_sending', 'with_team', 'team_closed', 'helpful', 'not_helpful', 'type_your_message', 'form_phone_optional', 'form_email_optional', 'suggested_questions', 'is_typing' );
    }
}

if ( ! function_exists( 'nafcorp_vl_widget_labels' ) ) {
    /**
     * The widget labels in one language ('en' = the plugin's own strings).
     *
     * @param string $lang Language code.
     * @param array  $english Key => the plugin's own string.
     */
    function nafcorp_vl_widget_labels( $lang, $english = array() ) {
        $out = array();
        foreach ( nafcorp_vl_widget_keys() as $key ) {
            $out[ $key ] = nafcorp_vl_text( $key, (string) ( $english[ $key ] ?? '' ), $lang );
        }
        return array_filter( $out, 'strlen' );
    }
}

if ( ! function_exists( 'nafcorp_vl_ajax_labels' ) ) {
    /**
     * Widget: the labels for a visitor language. Public, read-only and the
     * same for everybody, so it needs no nonce and writes nothing.
     */
    function nafcorp_vl_ajax_labels() {
        // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public, read-only labels that are the same for every visitor.
        $lang_value = '';
        if ( isset( $_POST['lang'] ) && is_scalar( $_POST['lang'] ) ) {
            $lang_value = sanitize_key( wp_unslash( $_POST['lang'] ) );
        } elseif ( isset( $_GET['lang'] ) && is_scalar( $_GET['lang'] ) ) {
            $lang_value = sanitize_key( wp_unslash( $_GET['lang'] ) );
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
        $lang = '' !== $lang_value ? nafcorp_normalize_visitor_language( $lang_value ) : '';
        if ( '' === $lang ) {
            wp_send_json_error( array( 'error' => 'unknown_language' ), 400 );
        }
        $english = function_exists( 'nafcorp_widget_strings' ) ? nafcorp_widget_strings() : array();
        wp_send_json_success( array( 'lang' => $lang, 'labels' => nafcorp_vl_widget_labels( $lang, $english ) ) );
    }
}
add_action( 'wp_ajax_nafcorp_widget_labels', 'nafcorp_vl_ajax_labels' );
add_action( 'wp_ajax_nopriv_nafcorp_widget_labels', 'nafcorp_vl_ajax_labels' );

if ( ! function_exists( 'nafcorp_vl_table' ) ) {
    function nafcorp_vl_table() {
        return array(
            'ask_email' => array(
                'es' => '¡Gracias, {name}! Ahora escribe tu correo electrónico.',
                'fr' => 'Merci, {name} ! Saisissez maintenant votre adresse e-mail.',
                'de' => 'Danke, {name}! Bitte geben Sie jetzt Ihre E-Mail-Adresse ein.',
                'pt' => 'Obrigado, {name}! Agora digite seu e-mail.',
                'it' => 'Grazie, {name}! Ora scrivi il tuo indirizzo email.',
                'id' => 'Terima kasih, {name}! Sekarang silakan masukkan alamat email Anda.',
                'vi' => 'Cảm ơn {name}! Bây giờ vui lòng nhập địa chỉ email của bạn.',
                'ar' => 'شكرًا {name}! الآن يرجى إدخال بريدك الإلكتروني.',
                'bn' => 'ধন্যবাদ, {name}! এবার আপনার ইমেইল ঠিকানা লিখুন।',
                'hi' => 'धन्यवाद, {name}! अब कृपया अपना ईमेल पता लिखें।',
                'zh' => '谢谢，{name}！现在请输入您的电子邮箱。',
                'ja' => 'ありがとうございます、{name}さん！次にメールアドレスを入力してください。',
                'ko' => '감사합니다, {name}님! 이제 이메일 주소를 입력해 주세요.',
            ),
            'ask_full_name' => array(
                'es' => 'Por favor, escribe tu nombre completo.',
                'fr' => 'Veuillez saisir votre nom complet.',
                'de' => 'Bitte geben Sie Ihren vollständigen Namen ein.',
                'pt' => 'Por favor, digite seu nome completo.',
                'it' => 'Per favore, scrivi il tuo nome completo.',
                'id' => 'Silakan ketik nama lengkap Anda.',
                'vi' => 'Vui lòng nhập họ và tên của bạn.',
                'ar' => 'يرجى كتابة اسمك الكامل.',
                'bn' => 'অনুগ্রহ করে আপনার পুরো নাম লিখুন।',
                'hi' => 'कृपया अपना पूरा नाम लिखें।',
                'zh' => '请输入您的全名。',
                'ja' => 'お名前（フルネーム）を入力してください。',
                'ko' => '성함을 전체로 입력해 주세요.',
            ),
            'bad_email' => array(
                'es' => 'Mmm, ese correo no parece correcto. ¿Puedes revisarlo y enviarlo de nuevo?',
                'fr' => 'Hmm, cette adresse e-mail ne semble pas correcte. Pouvez-vous la vérifier et la renvoyer ?',
                'de' => 'Hmm, diese E-Mail-Adresse scheint nicht ganz zu stimmen. Könnten Sie sie prüfen und noch einmal senden?',
                'pt' => 'Hmm, esse e-mail não parece estar certo. Pode conferir e enviar de novo?',
                'it' => 'Mmm, questa email non sembra corretta. Puoi controllarla e inviarla di nuovo?',
                'id' => 'Hmm, email itu sepertinya kurang tepat. Bisa dicek dan dikirim lagi?',
                'vi' => 'Hmm, email này có vẻ chưa đúng. Bạn kiểm tra và gửi lại giúp tôi nhé?',
                'ar' => 'يبدو أن هذا البريد الإلكتروني غير صحيح. هل يمكنك التحقق منه وإرساله مرة أخرى؟',
                'bn' => 'হুম, ইমেইলটা ঠিক মনে হচ্ছে না। একবার দেখে আবার পাঠাবেন?',
                'hi' => 'हम्म, यह ईमेल सही नहीं लग रहा। क्या आप इसे जाँचकर दोबारा भेज सकते हैं?',
                'zh' => '这个电子邮箱好像不太对。可以检查一下再发一次吗？',
                'ja' => 'メールアドレスが正しくないようです。ご確認のうえ、もう一度お送りいただけますか？',
                'ko' => '이메일 주소가 올바르지 않은 것 같아요. 확인 후 다시 보내 주시겠어요?',
            ),
            'bad_phone_skip' => array(
                'es' => 'Escribe un número de teléfono válido, o escribe "skip" para continuar sin él.',
                'fr' => 'Veuillez saisir un numéro de téléphone valide, ou tapez « skip » pour continuer sans.',
                'de' => 'Bitte geben Sie eine gültige Telefonnummer ein oder tippen Sie „skip“, um ohne fortzufahren.',
                'pt' => 'Digite um número de telefone válido ou escreva "skip" para continuar sem ele.',
                'it' => 'Inserisci un numero di telefono valido oppure scrivi "skip" per continuare senza.',
                'id' => 'Masukkan nomor telepon yang valid, atau ketik "skip" untuk lanjut tanpa nomor.',
                'vi' => 'Vui lòng nhập số điện thoại hợp lệ, hoặc gõ "skip" để tiếp tục mà không cần số.',
                'ar' => 'يرجى إدخال رقم هاتف صحيح، أو اكتب "skip" للمتابعة بدونه.',
                'bn' => 'একটি সঠিক ফোন নম্বর লিখুন, অথবা ছাড়া এগোতে "skip" লিখুন।',
                'hi' => 'कृपया सही फ़ोन नंबर लिखें, या बिना नंबर के आगे बढ़ने के लिए "skip" लिखें।',
                'zh' => '请输入有效的电话号码，或输入 "skip" 跳过。',
                'ja' => '有効な電話番号を入力してください。省略する場合は「skip」と入力してください。',
                'ko' => '올바른 전화번호를 입력하시거나, 건너뛰려면 "skip"을 입력해 주세요.',
            ),
            'capture_done' => array(
                'es' => '¡Perfecto, gracias {name}! ✅ ¿En qué puedo ayudarte hoy?',
                'fr' => 'Parfait, merci {name} ! ✅ Comment puis-je vous aider aujourd’hui ?',
                'de' => 'Perfekt, danke {name}! ✅ Wie kann ich Ihnen heute helfen?',
                'pt' => 'Perfeito, obrigado, {name}! ✅ Como posso ajudar você hoje?',
                'it' => 'Perfetto, grazie {name}! ✅ Come posso aiutarti oggi?',
                'id' => 'Sempurna, terima kasih {name}! ✅ Ada yang bisa saya bantu hari ini?',
                'vi' => 'Tuyệt vời, cảm ơn {name}! ✅ Hôm nay tôi có thể giúp gì cho bạn?',
                'ar' => 'رائع، شكرًا {name}! ✅ كيف يمكنني مساعدتك اليوم؟',
                'bn' => 'চমৎকার, ধন্যবাদ {name}! ✅ আজ আপনাকে কীভাবে সাহায্য করতে পারি?',
                'hi' => 'बढ़िया, धन्यवाद {name}! ✅ आज मैं आपकी क्या मदद कर सकता हूँ?',
                'zh' => '太好了，谢谢 {name}！✅ 今天有什么可以帮您？',
                'ja' => 'ありがとうございます、{name}さん！✅ 本日はどのようなご用件でしょうか？',
                'ko' => '좋아요, 감사합니다 {name}님! ✅ 오늘 무엇을 도와드릴까요?',
            ),
            'capture_prompt_default' => array(
                'es' => '¡Bienvenido! Para ayudarte mejor, compártenos tu nombre y tu correo electrónico. El teléfono es opcional.',
                'fr' => 'Bienvenue ! Pour mieux vous aider, indiquez votre nom et votre adresse e-mail. Le numéro de téléphone est facultatif.',
                'de' => 'Willkommen! Damit wir Ihnen besser helfen können, nennen Sie uns bitte Ihren Namen und Ihre E-Mail-Adresse. Die Telefonnummer ist optional.',
                'pt' => 'Bem-vindo! Para ajudarmos melhor, informe seu nome e seu e-mail. O telefone é opcional.',
                'it' => 'Benvenuto! Per aiutarti meglio, indicaci il tuo nome e il tuo indirizzo email. Il numero di telefono è facoltativo.',
                'id' => 'Selamat datang! Agar kami bisa membantu lebih baik, silakan bagikan nama dan alamat email Anda. Nomor telepon opsional.',
                'vi' => 'Chào mừng bạn! Để hỗ trợ bạn tốt hơn, vui lòng cho biết tên và địa chỉ email. Số điện thoại là không bắt buộc.',
                'ar' => 'مرحبًا بك! لنساعدك بشكل أفضل، يرجى مشاركة اسمك وبريدك الإلكتروني. رقم الهاتف اختياري.',
                'bn' => 'স্বাগতম! আপনাকে আরও ভালোভাবে সাহায্য করতে আপনার নাম ও ইমেইল ঠিকানা দিন। ফোন নম্বর ঐচ্ছিক।',
                'hi' => 'स्वागत है! आपकी बेहतर मदद के लिए कृपया अपना नाम और ईमेल पता बताएँ। फ़ोन नंबर वैकल्पिक है।',
                'zh' => '欢迎！为了更好地帮助您，请留下您的姓名和电子邮箱。电话号码可选填。',
                'ja' => 'ようこそ！より良いサポートのため、お名前とメールアドレスをお知らせください。電話番号は任意です。',
                'ko' => '환영합니다! 더 잘 도와드릴 수 있도록 이름과 이메일 주소를 알려 주세요. 전화번호는 선택 사항입니다.',
            ),
            'csat_question' => array(
                'es' => '¿Qué tal fue el chat?',
                'fr' => 'Comment s’est passé ce chat ?',
                'de' => 'Wie war Ihr Chat?',
                'pt' => 'Como foi o seu chat?',
                'it' => 'Com’è andata la chat?',
                'id' => 'Bagaimana obrolan Anda?',
                'vi' => 'Cuộc trò chuyện thế nào?',
                'ar' => 'كيف كانت المحادثة؟',
                'bn' => 'চ্যাটটি কেমন ছিল?',
                'hi' => 'आपकी चैट कैसी रही?',
                'zh' => '这次聊天体验如何？',
                'ja' => 'チャットはいかがでしたか？',
                'ko' => '채팅은 어떠셨나요?',
            ),
            'form_best_time' => array(
                'es' => 'Mejor hora para llamarte (opcional)',
                'fr' => 'Meilleur moment pour vous appeler (facultatif)',
                'de' => 'Beste Zeit für einen Anruf (optional)',
                'pt' => 'Melhor horário para ligar (opcional)',
                'it' => 'Orario migliore per chiamarti (facoltativo)',
                'id' => 'Waktu terbaik untuk menelepon (opsional)',
                'vi' => 'Thời gian tiện gọi nhất (không bắt buộc)',
                'ar' => 'أفضل وقت للاتصال (اختياري)',
                'bn' => 'কল করার সুবিধাজনক সময় (ঐচ্ছিক)',
                'hi' => 'कॉल करने का सबसे अच्छा समय (वैकल्पिक)',
                'zh' => '方便接听的时间（可选）',
                'ja' => 'ご都合のよい時間帯（任意）',
                'ko' => '통화 가능한 시간 (선택)',
            ),
            'form_call_about' => array(
                'es' => '¿De qué te gustaría hablar?',
                'fr' => 'De quoi souhaitez-vous parler ?',
                'de' => 'Worüber möchten Sie sprechen?',
                'pt' => 'Sobre o que você gostaria de falar?',
                'it' => 'Di cosa vorresti parlare?',
                'id' => 'Apa yang ingin Anda bicarakan?',
                'vi' => 'Bạn muốn trao đổi về điều gì?',
                'ar' => 'عمّ تود التحدث؟',
                'bn' => 'আপনি কী নিয়ে কথা বলতে চান?',
                'hi' => 'आप किस बारे में बात करना चाहते हैं?',
                'zh' => '您想聊些什么？',
                'ja' => 'どのようなご用件ですか？',
                'ko' => '어떤 내용으로 통화하고 싶으신가요?',
            ),
            'form_cancel' => array(
                'es' => 'Cancelar',
                'fr' => 'Annuler',
                'de' => 'Abbrechen',
                'pt' => 'Cancelar',
                'it' => 'Annulla',
                'id' => 'Batal',
                'vi' => 'Hủy',
                'ar' => 'إلغاء',
                'bn' => 'বাতিল',
                'hi' => 'रद्द करें',
                'zh' => '取消',
                'ja' => 'キャンセル',
                'ko' => '취소',
            ),
            'form_consent' => array(
                'es' => 'Acepto que este negocio me contacte sobre esta conversación.',
                'fr' => 'J’accepte que cette entreprise me contacte au sujet de cette conversation.',
                'de' => 'Ich bin einverstanden, dass dieses Unternehmen mich zu diesem Gespräch kontaktiert.',
                'pt' => 'Concordo que esta empresa entre em contato comigo sobre esta conversa.',
                'it' => 'Accetto che questa attività mi contatti riguardo a questa conversazione.',
                'id' => 'Saya setuju bisnis ini boleh menghubungi saya tentang percakapan ini.',
                'vi' => 'Tôi đồng ý để doanh nghiệp này liên hệ với tôi về cuộc trò chuyện này.',
                'ar' => 'أوافق على أن يتواصل معي هذا النشاط التجاري بشأن هذه المحادثة.',
                'bn' => 'আমি রাজি যে এই ব্যবসা এই কথোপকথন নিয়ে আমার সাথে যোগাযোগ করতে পারে।',
                'hi' => 'मैं सहमत हूँ कि यह व्यवसाय इस बातचीत के बारे में मुझसे संपर्क कर सकता है।',
                'zh' => '我同意该商家就此对话与我联系。',
                'ja' => 'この会話について、この事業者から連絡を受けることに同意します。',
                'ko' => '이 대화와 관련해 이 업체가 저에게 연락하는 것에 동의합니다.',
            ),
            'form_email' => array(
                'es' => 'Tu correo electrónico',
                'fr' => 'Votre e-mail',
                'de' => 'Ihre E-Mail-Adresse',
                'pt' => 'Seu e-mail',
                'it' => 'La tua email',
                'id' => 'Email Anda',
                'vi' => 'Email của bạn',
                'ar' => 'بريدك الإلكتروني',
                'bn' => 'আপনার ইমেইল',
                'hi' => 'आपका ईमेल',
                'zh' => '您的电子邮箱',
                'ja' => 'メールアドレス',
                'ko' => '이메일',
            ),
            'form_email_optional' => array(
                'es' => 'Correo electrónico (opcional)',
                'fr' => 'E-mail (facultatif)',
                'de' => 'E-Mail (optional)',
                'pt' => 'E-mail (opcional)',
                'it' => 'Email (facoltativa)',
                'id' => 'Email (opsional)',
                'vi' => 'Email (không bắt buộc)',
                'ar' => 'البريد الإلكتروني (اختياري)',
                'bn' => 'ইমেইল (ঐচ্ছিক)',
                'hi' => 'ईमेल (वैकल्पिक)',
                'zh' => '电子邮箱（选填）',
                'ja' => 'メールアドレス（任意）',
                'ko' => '이메일(선택)',
            ),
            'form_message' => array(
                'es' => 'Tu mensaje',
                'fr' => 'Votre message',
                'de' => 'Ihre Nachricht',
                'pt' => 'Sua mensagem',
                'it' => 'Il tuo messaggio',
                'id' => 'Pesan Anda',
                'vi' => 'Lời nhắn của bạn',
                'ar' => 'رسالتك',
                'bn' => 'আপনার বার্তা',
                'hi' => 'आपका संदेश',
                'zh' => '您的留言',
                'ja' => 'メッセージ',
                'ko' => '메시지',
            ),
            'form_name' => array(
                'es' => 'Tu nombre',
                'fr' => 'Votre nom',
                'de' => 'Ihr Name',
                'pt' => 'Seu nome',
                'it' => 'Il tuo nome',
                'id' => 'Nama Anda',
                'vi' => 'Tên của bạn',
                'ar' => 'اسمك',
                'bn' => 'আপনার নাম',
                'hi' => 'आपका नाम',
                'zh' => '您的姓名',
                'ja' => 'お名前',
                'ko' => '이름',
            ),
            'form_phone' => array(
                'es' => 'Tu número de teléfono',
                'fr' => 'Votre numéro de téléphone',
                'de' => 'Ihre Telefonnummer',
                'pt' => 'Seu número de telefone',
                'it' => 'Il tuo numero di telefono',
                'id' => 'Nomor telepon Anda',
                'vi' => 'Số điện thoại của bạn',
                'ar' => 'رقم هاتفك',
                'bn' => 'আপনার ফোন নম্বর',
                'hi' => 'आपका फ़ोन नंबर',
                'zh' => '您的电话号码',
                'ja' => '電話番号',
                'ko' => '전화번호',
            ),
            'form_phone_optional' => array(
                'es' => 'Teléfono (opcional)',
                'fr' => 'Téléphone (facultatif)',
                'de' => 'Telefon (optional)',
                'pt' => 'Telefone (opcional)',
                'it' => 'Telefono (facoltativo)',
                'id' => 'Telepon (opsional)',
                'vi' => 'Số điện thoại (không bắt buộc)',
                'ar' => 'الهاتف (اختياري)',
                'bn' => 'ফোন (ঐচ্ছিক)',
                'hi' => 'फ़ोन (वैकल्पिक)',
                'zh' => '电话（选填）',
                'ja' => '電話番号（任意）',
                'ko' => '전화번호(선택)',
            ),
            'form_send' => array(
                'es' => 'Enviar',
                'fr' => 'Envoyer',
                'de' => 'Senden',
                'pt' => 'Enviar',
                'it' => 'Invia',
                'id' => 'Kirim',
                'vi' => 'Gửi',
                'ar' => 'إرسال',
                'bn' => 'পাঠান',
                'hi' => 'भेजें',
                'zh' => '发送',
                'ja' => '送信',
                'ko' => '보내기',
            ),
            'form_sending' => array(
                'es' => 'Enviando…',
                'fr' => 'Envoi…',
                'de' => 'Wird gesendet…',
                'pt' => 'Enviando…',
                'it' => 'Invio…',
                'id' => 'Mengirim…',
                'vi' => 'Đang gửi…',
                'ar' => 'جارٍ الإرسال…',
                'bn' => 'পাঠানো হচ্ছে…',
                'hi' => 'भेजा जा रहा है…',
                'zh' => '正在发送…',
                'ja' => '送信中…',
                'ko' => '보내는 중…',
            ),
            'helpful' => array(
                'es' => 'Útil',
                'fr' => 'Utile',
                'de' => 'Hilfreich',
                'pt' => 'Útil',
                'it' => 'Utile',
                'id' => 'Membantu',
                'vi' => 'Hữu ích',
                'ar' => 'مفيد',
                'bn' => 'সহায়ক',
                'hi' => 'मददगार',
                'zh' => '有帮助',
                'ja' => '役に立った',
                'ko' => '도움이 됨',
            ),
            'is_typing' => array(
                'es' => '%s está escribiendo…',
                'fr' => '%s est en train d’écrire…',
                'de' => '%s schreibt…',
                'pt' => '%s está digitando…',
                'it' => '%s sta scrivendo…',
                'id' => '%s sedang mengetik…',
                'vi' => '%s đang nhập…',
                'ar' => '%s يكتب…',
                'bn' => '%s লিখছেন…',
                'hi' => '%s लिख रहे हैं…',
                'zh' => '%s 正在输入…',
                'ja' => '%sさんが入力中…',
                'ko' => '%s님이 입력 중…',
            ),
            'leave_message' => array(
                'es' => 'Dejar un mensaje',
                'fr' => 'Laisser un message',
                'de' => 'Nachricht hinterlassen',
                'pt' => 'Deixar mensagem',
                'it' => 'Lascia un messaggio',
                'id' => 'Tinggalkan pesan',
                'vi' => 'Để lại lời nhắn',
                'ar' => 'اترك رسالة',
                'bn' => 'বার্তা রেখে যান',
                'hi' => 'संदेश छोड़ें',
                'zh' => '留言',
                'ja' => 'メッセージを残す',
                'ko' => '메시지 남기기',
            ),
            'lost_name' => array(
                'es' => 'Perdona, me he perdido. ¿Me dices tu nombre otra vez?',
                'fr' => 'Désolé, je me suis perdu. Pouvez-vous me redonner votre nom ?',
                'de' => 'Entschuldigung, da habe ich den Faden verloren. Wie heißen Sie noch einmal?',
                'pt' => 'Desculpe, me perdi. Pode me dizer seu nome de novo?',
                'it' => 'Scusa, ho perso il filo. Mi ridici il tuo nome?',
                'id' => 'Maaf, saya kehilangan jejak. Boleh sebutkan nama Anda lagi?',
                'vi' => 'Xin lỗi, tôi bị lạc mất thông tin. Bạn cho tôi biết lại tên của bạn nhé?',
                'ar' => 'عذرًا، فقدت تتبّع المحادثة. هل يمكنك إخباري باسمك مرة أخرى؟',
                'bn' => 'দুঃখিত, আমি গুলিয়ে ফেলেছি। আপনার নামটা আবার বলবেন?',
                'hi' => 'माफ़ कीजिए, मैं भूल गया। क्या आप अपना नाम फिर से बताएँगे?',
                'zh' => '抱歉，我刚才没跟上。可以再告诉我一次您的名字吗？',
                'ja' => '申し訳ありません、確認できませんでした。もう一度お名前を教えていただけますか？',
                'ko' => '죄송해요, 놓쳤어요. 성함을 다시 알려 주시겠어요?',
            ),
            'name_again' => array(
                'es' => 'Gracias. Por favor, escribe tu nombre completo.',
                'fr' => 'Merci. Veuillez saisir votre nom complet.',
                'de' => 'Danke. Bitte geben Sie Ihren vollständigen Namen ein.',
                'pt' => 'Obrigado. Por favor, digite seu nome completo.',
                'it' => 'Grazie. Per favore, scrivi il tuo nome completo.',
                'id' => 'Terima kasih. Silakan ketik nama lengkap Anda.',
                'vi' => 'Cảm ơn bạn. Vui lòng nhập họ và tên.',
                'ar' => 'شكرًا. يرجى كتابة اسمك الكامل.',
                'bn' => 'ধন্যবাদ। অনুগ্রহ করে আপনার পুরো নাম লিখুন।',
                'hi' => 'धन्यवाद। कृपया अपना पूरा नाम लिखें।',
                'zh' => '谢谢。请输入您的全名。',
                'ja' => 'ありがとうございます。お名前（フルネーム）を入力してください。',
                'ko' => '감사합니다. 성함을 전체로 입력해 주세요.',
            ),
            'not_helpful' => array(
                'es' => 'No es útil',
                'fr' => 'Pas utile',
                'de' => 'Nicht hilfreich',
                'pt' => 'Não foi útil',
                'it' => 'Non utile',
                'id' => 'Tidak membantu',
                'vi' => 'Không hữu ích',
                'ar' => 'غير مفيد',
                'bn' => 'সহায়ক নয়',
                'hi' => 'मददगार नहीं',
                'zh' => '没有帮助',
                'ja' => '役に立たなかった',
                'ko' => '도움이 안 됨',
            ),
            'offline_default' => array(
                'es' => 'Nuestro equipo no está ahora. Deja tu mensaje y te responderemos por correo.',
                'fr' => 'Notre équipe est absente pour le moment. Laissez votre message et nous vous répondrons par e-mail.',
                'de' => 'Unser Team ist gerade nicht da. Hinterlassen Sie Ihre Nachricht, wir antworten per E-Mail.',
                'pt' => 'Nossa equipe não está disponível agora. Deixe sua mensagem e responderemos por e-mail.',
                'it' => 'Il nostro team ora non è disponibile. Lascia il tuo messaggio e ti risponderemo via email.',
                'id' => 'Tim kami sedang tidak ada. Tinggalkan pesan Anda dan kami akan membalas lewat email.',
                'vi' => 'Đội ngũ của chúng tôi hiện không có mặt. Hãy để lại lời nhắn, chúng tôi sẽ trả lời qua email.',
                'ar' => 'فريقنا غير متاح الآن. اترك رسالتك وسنرد عليك عبر البريد الإلكتروني.',
                'bn' => 'আমাদের টিম এখন নেই। আপনার বার্তা রেখে যান, আমরা ইমেইলে উত্তর দেব।',
                'hi' => 'हमारी टीम अभी उपलब्ध नहीं है। अपना संदेश छोड़ें, हम ईमेल से जवाब देंगे।',
                'zh' => '我们的团队现在不在。请留下您的消息，我们会通过电子邮件回复您。',
                'ja' => 'ただいま担当者が不在です。メッセージを残していただければ、メールでご返信します。',
                'ko' => '지금은 팀이 자리에 없습니다. 메시지를 남겨 주시면 이메일로 답장드리겠습니다.',
            ),
            'person_wait' => array(
                'es' => 'Gracias. Alguien de nuestro equipo responderá aquí lo antes posible. Puedes dejar este chat abierto o volver a esta página más tarde.',
                'fr' => 'Merci. Un membre de notre équipe vous répondra ici dès que possible. Vous pouvez garder ce chat ouvert ou revenir sur cette page plus tard.',
                'de' => 'Danke. Jemand aus unserem Team antwortet hier so bald wie möglich. Sie können den Chat offen lassen oder später auf diese Seite zurückkommen.',
                'pt' => 'Obrigado. Alguém da nossa equipe responderá aqui assim que possível. Você pode manter este chat aberto ou voltar a esta página mais tarde.',
                'it' => 'Grazie. Qualcuno del nostro team ti risponderà qui il prima possibile. Puoi lasciare aperta questa chat o tornare su questa pagina più tardi.',
                'id' => 'Terima kasih. Tim kami akan membalas di sini secepatnya. Anda bisa membiarkan chat ini terbuka atau kembali ke halaman ini nanti.',
                'vi' => 'Cảm ơn bạn. Một thành viên trong đội ngũ sẽ trả lời tại đây sớm nhất có thể. Bạn có thể để khung chat mở hoặc quay lại trang này sau.',
                'ar' => 'شكرًا. سيرد عليك أحد أعضاء فريقنا هنا في أقرب وقت ممكن. يمكنك إبقاء هذه المحادثة مفتوحة أو العودة إلى هذه الصفحة لاحقًا.',
                'bn' => 'ধন্যবাদ। আমাদের টিমের কেউ যত দ্রুত সম্ভব এখানে উত্তর দেবেন। আপনি চ্যাটটি খোলা রাখতে পারেন বা পরে এই পেজে ফিরে আসতে পারেন।',
                'hi' => 'धन्यवाद। हमारी टीम का कोई सदस्य जल्द से जल्द यहाँ जवाब देगा। आप यह चैट खुली रख सकते हैं या बाद में इस पेज पर लौट सकते हैं।',
                'zh' => '谢谢。我们的团队成员会尽快在这里回复您。您可以保持此聊天窗口打开，或稍后再回到此页面。',
                'ja' => 'ありがとうございます。担当者ができるだけ早くこちらで返信いたします。このチャットを開いたままにするか、後でこのページに戻ってきてください。',
                'ko' => '감사합니다. 저희 팀원이 최대한 빨리 이곳에서 답변드리겠습니다. 이 채팅을 열어 두시거나 나중에 이 페이지로 다시 오셔도 됩니다.',
            ),
            'rate_bad' => array(
                'es' => 'Mal',
                'fr' => 'Mauvais',
                'de' => 'Schlecht',
                'pt' => 'Ruim',
                'it' => 'Male',
                'id' => 'Buruk',
                'vi' => 'Tệ',
                'ar' => 'سيئ',
                'bn' => 'খারাপ',
                'hi' => 'खराब',
                'zh' => '不好',
                'ja' => '悪い',
                'ko' => '나쁨',
            ),
            'rate_better_title' => array(
                'es' => '¿Qué podríamos mejorar?',
                'fr' => 'Que pourrions-nous améliorer ?',
                'de' => 'Was können wir besser machen?',
                'pt' => 'O que podemos melhorar?',
                'it' => 'Cosa potremmo migliorare?',
                'id' => 'Apa yang bisa kami perbaiki?',
                'vi' => 'Chúng tôi có thể cải thiện điều gì?',
                'ar' => 'ما الذي يمكننا تحسينه؟',
                'bn' => 'কী আরও ভালো হতে পারত?',
                'hi' => 'हम क्या बेहतर कर सकते हैं?',
                'zh' => '我们哪里可以做得更好？',
                'ja' => '改善できる点はありますか？',
                'ko' => '무엇을 개선하면 좋을까요?',
            ),
            'rate_comment' => array(
                'es' => 'Cuéntanos más (opcional)',
                'fr' => 'Dites-nous en plus (facultatif)',
                'de' => 'Erzählen Sie uns mehr (optional)',
                'pt' => 'Conte mais (opcional)',
                'it' => 'Raccontaci di più (facoltativo)',
                'id' => 'Ceritakan lebih lanjut (opsional)',
                'vi' => 'Cho chúng tôi biết thêm (không bắt buộc)',
                'ar' => 'أخبرنا بالمزيد (اختياري)',
                'bn' => 'আরও কিছু বলুন (ঐচ্ছিক)',
                'hi' => 'और बताएँ (वैकल्पिक)',
                'zh' => '补充说明（选填）',
                'ja' => '詳しく教えてください（任意）',
                'ko' => '자세히 알려 주세요(선택)',
            ),
            'rate_good' => array(
                'es' => 'Bien',
                'fr' => 'Bien',
                'de' => 'Gut',
                'pt' => 'Bom',
                'it' => 'Bene',
                'id' => 'Bagus',
                'vi' => 'Tốt',
                'ar' => 'جيد',
                'bn' => 'ভালো',
                'hi' => 'अच्छा',
                'zh' => '很好',
                'ja' => '良い',
                'ko' => '좋음',
            ),
            'rate_okay' => array(
                'es' => 'Regular',
                'fr' => 'Correct',
                'de' => 'Okay',
                'pt' => 'Razoável',
                'it' => 'Così così',
                'id' => 'Biasa',
                'vi' => 'Tạm được',
                'ar' => 'مقبول',
                'bn' => 'মোটামুটি',
                'hi' => 'ठीक-ठाक',
                'zh' => '一般',
                'ja' => 'ふつう',
                'ko' => '보통',
            ),
            'rate_reason_no_person' => array(
                'es' => 'No pude hablar con una persona',
                'fr' => 'Impossible de joindre quelqu’un',
                'de' => 'Niemanden erreicht',
                'pt' => 'Não consegui falar com uma pessoa',
                'it' => 'Non ho potuto parlare con una persona',
                'id' => 'Tidak bisa menghubungi petugas',
                'vi' => 'Không liên hệ được nhân viên',
                'ar' => 'لم أتمكن من التواصل مع شخص',
                'bn' => 'কারও সাথে কথা বলতে পারিনি',
                'hi' => 'किसी व्यक्ति से बात नहीं हो पाई',
                'zh' => '联系不到人工客服',
                'ja' => '担当者につながらなかった',
                'ko' => '상담원과 연결되지 않음',
            ),
            'rate_reason_not_understood' => array(
                'es' => 'No me entendió',
                'fr' => 'Ne m’a pas compris',
                'de' => 'Hat mich nicht verstanden',
                'pt' => 'Não me entendeu',
                'it' => 'Non mi ha capito',
                'id' => 'Tidak memahami saya',
                'vi' => 'Không hiểu ý tôi',
                'ar' => 'لم يفهمني',
                'bn' => 'আমাকে বুঝতে পারেনি',
                'hi' => 'मेरी बात नहीं समझी',
                'zh' => '没听懂我的问题',
                'ja' => '理解してもらえなかった',
                'ko' => '제 말을 이해하지 못함',
            ),
            'rate_reason_other' => array(
                'es' => 'Otro',
                'fr' => 'Autre',
                'de' => 'Sonstiges',
                'pt' => 'Outro',
                'it' => 'Altro',
                'id' => 'Lainnya',
                'vi' => 'Khác',
                'ar' => 'أخرى',
                'bn' => 'অন্য কিছু',
                'hi' => 'अन्य',
                'zh' => '其他',
                'ja' => 'その他',
                'ko' => '기타',
            ),
            'rate_reason_too_slow' => array(
                'es' => 'Demasiado lento',
                'fr' => 'Trop lent',
                'de' => 'Zu langsam',
                'pt' => 'Muito lento',
                'it' => 'Troppo lento',
                'id' => 'Terlalu lambat',
                'vi' => 'Quá chậm',
                'ar' => 'بطيء جدًا',
                'bn' => 'খুব ধীর',
                'hi' => 'बहुत धीमा',
                'zh' => '太慢了',
                'ja' => '遅すぎた',
                'ko' => '너무 느림',
            ),
            'rate_reason_wrong_answer' => array(
                'es' => 'Respuesta incorrecta',
                'fr' => 'Mauvaise réponse',
                'de' => 'Falsche Antwort',
                'pt' => 'Resposta errada',
                'it' => 'Risposta sbagliata',
                'id' => 'Jawaban salah',
                'vi' => 'Câu trả lời sai',
                'ar' => 'إجابة خاطئة',
                'bn' => 'ভুল উত্তর',
                'hi' => 'गलत जवाब',
                'zh' => '回答错误',
                'ja' => '回答が間違っていた',
                'ko' => '잘못된 답변',
            ),
            'rate_skip' => array(
                'es' => 'Omitir',
                'fr' => 'Passer',
                'de' => 'Überspringen',
                'pt' => 'Pular',
                'it' => 'Salta',
                'id' => 'Lewati',
                'vi' => 'Bỏ qua',
                'ar' => 'تخطٍّ',
                'bn' => 'এড়িয়ে যান',
                'hi' => 'छोड़ें',
                'zh' => '跳过',
                'ja' => 'スキップ',
                'ko' => '건너뛰기',
            ),
            'rate_thanks' => array(
                'es' => '¡Gracias por tu opinión!',
                'fr' => 'Merci pour votre avis !',
                'de' => 'Danke für Ihr Feedback!',
                'pt' => 'Obrigado pelo seu feedback!',
                'it' => 'Grazie per il tuo feedback!',
                'id' => 'Terima kasih atas masukan Anda!',
                'vi' => 'Cảm ơn bạn đã góp ý!',
                'ar' => 'شكرًا على ملاحظاتك!',
                'bn' => 'আপনার মতামতের জন্য ধন্যবাদ!',
                'hi' => 'आपकी राय के लिए धन्यवाद!',
                'zh' => '感谢您的反馈！',
                'ja' => 'ご意見ありがとうございます！',
                'ko' => '의견 주셔서 감사합니다!',
            ),
            'rate_wrong_title' => array(
                'es' => '¿Qué salió mal?',
                'fr' => 'Qu’est-ce qui n’a pas été ?',
                'de' => 'Was lief schief?',
                'pt' => 'O que deu errado?',
                'it' => 'Cosa non è andato?',
                'id' => 'Apa yang kurang?',
                'vi' => 'Điều gì chưa ổn?',
                'ar' => 'ما الذي لم يكن جيدًا؟',
                'bn' => 'কী সমস্যা হয়েছে?',
                'hi' => 'क्या गलत हुआ?',
                'zh' => '哪里不满意？',
                'ja' => '何が問題でしたか？',
                'ko' => '어떤 점이 아쉬웠나요?',
            ),
            'request_call' => array(
                'es' => 'Solicitar una llamada',
                'fr' => 'Demander un appel',
                'de' => 'Rückruf anfordern',
                'pt' => 'Pedir uma ligação',
                'it' => 'Richiedi una chiamata',
                'id' => 'Minta ditelepon',
                'vi' => 'Yêu cầu gọi lại',
                'ar' => 'اطلب مكالمة',
                'bn' => 'কলের অনুরোধ করুন',
                'hi' => 'कॉल का अनुरोध करें',
                'zh' => '预约回电',
                'ja' => '電話をリクエスト',
                'ko' => '전화 요청',
            ),
            'suggested_questions' => array(
                'es' => 'Preguntas sugeridas',
                'fr' => 'Questions suggérées',
                'de' => 'Vorgeschlagene Fragen',
                'pt' => 'Perguntas sugeridas',
                'it' => 'Domande suggerite',
                'id' => 'Pertanyaan yang disarankan',
                'vi' => 'Câu hỏi gợi ý',
                'ar' => 'أسئلة مقترحة',
                'bn' => 'প্রস্তাবিত প্রশ্ন',
                'hi' => 'सुझाए गए प्रश्न',
                'zh' => '推荐问题',
                'ja' => 'おすすめの質問',
                'ko' => '추천 질문',
            ),
            'talk_to_person' => array(
                'es' => 'Hablar con una persona',
                'fr' => 'Parler à quelqu’un',
                'de' => 'Mit einer Person sprechen',
                'pt' => 'Falar com uma pessoa',
                'it' => 'Parla con una persona',
                'id' => 'Bicara dengan petugas',
                'vi' => 'Nói chuyện với nhân viên',
                'ar' => 'تحدث إلى شخص',
                'bn' => 'একজন মানুষের সাথে কথা বলুন',
                'hi' => 'किसी व्यक्ति से बात करें',
                'zh' => '联系人工客服',
                'ja' => '担当者と話す',
                'ko' => '상담원과 대화하기',
            ),
            'team_closed' => array(
                'es' => 'El equipo cerró este chat. Escríbenos cuando quieras.',
                'fr' => 'L’équipe a fermé ce chat. Écrivez-nous quand vous voulez.',
                'de' => 'Das Team hat diesen Chat beendet. Schreiben Sie uns jederzeit wieder.',
                'pt' => 'A equipe encerrou este chat. Escreva de novo quando quiser.',
                'it' => 'Il team ha chiuso questa chat. Scrivici quando vuoi.',
                'id' => 'Tim telah menutup chat ini. Silakan menulis lagi kapan saja.',
                'vi' => 'Đội ngũ đã đóng cuộc trò chuyện này. Hãy nhắn lại bất cứ lúc nào.',
                'ar' => 'أغلق الفريق هذه المحادثة. راسلنا مجددًا في أي وقت.',
                'bn' => 'টিম এই চ্যাটটি বন্ধ করেছে। যেকোনো সময় আবার লিখুন।',
                'hi' => 'टीम ने यह चैट बंद कर दी है। कभी भी दोबारा लिखें।',
                'zh' => '团队已关闭此聊天。欢迎随时再次留言。',
                'ja' => '担当者がこのチャットを終了しました。いつでもまたご連絡ください。',
                'ko' => '팀에서 이 채팅을 종료했습니다. 언제든 다시 메시지를 남겨 주세요.',
            ),
            'ticket_done_call' => array(
                'es' => 'Gracias, {name}. Recibimos tu solicitud y te llamaremos al {phone}.',
                'fr' => 'Merci, {name}. Nous avons bien reçu votre demande et vous appellerons au {phone}.',
                'de' => 'Danke, {name}. Wir haben Ihre Anfrage erhalten und rufen Sie unter {phone} an.',
                'pt' => 'Obrigado, {name}. Recebemos seu pedido e vamos ligar para {phone}.',
                'it' => 'Grazie, {name}. Abbiamo ricevuto la tua richiesta e ti chiameremo al {phone}.',
                'id' => 'Terima kasih, {name}. Permintaan Anda sudah kami terima dan kami akan menelepon ke {phone}.',
                'vi' => 'Cảm ơn {name}. Chúng tôi đã nhận được yêu cầu và sẽ gọi cho bạn theo số {phone}.',
                'ar' => 'شكرًا يا {name}. وصلنا طلبك وسنتصل بك على {phone}.',
                'bn' => 'ধন্যবাদ, {name}। আপনার অনুরোধ পেয়েছি, {phone} নম্বরে কল করব।',
                'hi' => 'धन्यवाद, {name}। हमें आपका अनुरोध मिल गया है, हम आपको {phone} पर कॉल करेंगे।',
                'zh' => '谢谢您，{name}。我们已收到您的请求，会拨打 {phone} 联系您。',
                'ja' => '{name}様、ありがとうございます。リクエストを受け付けました。{phone} にお電話します。',
                'ko' => '감사합니다, {name}님. 요청을 받았으며 {phone}(으)로 전화드리겠습니다.',
            ),
            'ticket_done_message' => array(
                'es' => 'Gracias, {name}. Recibimos tu mensaje y responderemos a {email}.',
                'fr' => 'Merci, {name}. Nous avons bien reçu votre message et répondrons à {email}.',
                'de' => 'Danke, {name}. Wir haben Ihre Nachricht erhalten und antworten an {email}.',
                'pt' => 'Obrigado, {name}. Recebemos sua mensagem e responderemos para {email}.',
                'it' => 'Grazie, {name}. Abbiamo ricevuto il tuo messaggio e risponderemo a {email}.',
                'id' => 'Terima kasih, {name}. Pesan Anda sudah kami terima dan akan kami balas ke {email}.',
                'vi' => 'Cảm ơn {name}. Chúng tôi đã nhận được lời nhắn và sẽ trả lời tới {email}.',
                'ar' => 'شكرًا يا {name}. وصلتنا رسالتك وسنرد عليك على {email}.',
                'bn' => 'ধন্যবাদ, {name}। আপনার বার্তা পেয়েছি, {email} ঠিকানায় উত্তর দেব।',
                'hi' => 'धन्यवाद, {name}। हमें आपका संदेश मिल गया है, हम {email} पर जवाब देंगे।',
                'zh' => '谢谢您，{name}。我们已收到您的留言，会回复到 {email}。',
                'ja' => '{name}様、ありがとうございます。メッセージを受け付けました。{email} 宛てにご返信します。',
                'ko' => '감사합니다, {name}님. 메시지를 받았으며 {email}(으)로 답장드리겠습니다.',
            ),
            'type_your_message' => array(
                'es' => 'Escribe tu mensaje...',
                'fr' => 'Écrivez votre message...',
                'de' => 'Nachricht eingeben...',
                'pt' => 'Digite sua mensagem...',
                'it' => 'Scrivi il tuo messaggio...',
                'id' => 'Ketik pesan Anda...',
                'vi' => 'Nhập tin nhắn...',
                'ar' => 'اكتب رسالتك...',
                'bn' => 'আপনার বার্তা লিখুন...',
                'hi' => 'अपना संदेश लिखें...',
                'zh' => '输入您的消息...',
                'ja' => 'メッセージを入力...',
                'ko' => '메시지를 입력하세요...',
            ),
            'with_team' => array(
                'es' => 'Estás hablando con nuestro equipo.',
                'fr' => 'Vous discutez avec notre équipe.',
                'de' => 'Sie chatten mit unserem Team.',
                'pt' => 'Você está conversando com nossa equipe.',
                'it' => 'Stai parlando con il nostro team.',
                'id' => 'Anda sedang mengobrol dengan tim kami.',
                'vi' => 'Bạn đang trò chuyện với đội ngũ của chúng tôi.',
                'ar' => 'أنت تتحدث مع فريقنا.',
                'bn' => 'আপনি আমাদের টিমের সাথে চ্যাট করছেন।',
                'hi' => 'आप हमारी टीम से चैट कर रहे हैं।',
                'zh' => '您正在与我们的团队聊天。',
                'ja' => '担当者とチャット中です。',
                'ko' => '저희 팀과 채팅 중입니다.',
            ),
            'chat_ended' => array(
                'es' => '¡Gracias! Si necesitas algo más, escríbenos aquí. 👋',
                'fr' => 'Merci ! Si vous avez besoin d’autre chose plus tard, écrivez-nous ici. 👋',
                'de' => 'Danke! Wenn Sie später noch etwas brauchen, schreiben Sie einfach hier. 👋',
                'pt' => 'Obrigado! Se precisar de mais alguma coisa, é só escrever aqui. 👋',
                'it' => 'Grazie! Se ti serve altro più tardi, scrivi qui. 👋',
                'id' => 'Terima kasih! Jika butuh bantuan lagi nanti, kirim pesan di sini. 👋',
                'vi' => 'Cảm ơn bạn! Nếu cần gì thêm, cứ nhắn ở đây nhé. 👋',
                'ar' => 'شكرًا! إذا احتجت أي شيء لاحقًا، راسلنا هنا. 👋',
                'bn' => 'ধন্যবাদ! পরে আর কিছু লাগলে এখানেই লিখুন। 👋',
                'hi' => 'धन्यवाद! बाद में कुछ और चाहिए तो यहीं संदेश भेजें। 👋',
                'zh' => '谢谢！之后如需帮助，随时在这里留言。👋',
                'ja' => 'ありがとうございます！また何かあれば、こちらからメッセージしてください。👋',
                'ko' => '감사합니다! 나중에 필요한 것이 있으면 여기로 메시지 주세요. 👋',
            ),
            'guard_too_long' => array(
                'es' => 'Tu mensaje es demasiado largo. Envía un mensaje más corto.',
                'fr' => 'Votre message est trop long. Veuillez envoyer un message plus court.',
                'de' => 'Ihre Nachricht ist zu lang. Bitte senden Sie eine kürzere Nachricht.',
                'pt' => 'Sua mensagem é muito longa. Envie uma mensagem mais curta.',
                'it' => 'Il tuo messaggio è troppo lungo. Invia un messaggio più breve.',
                'id' => 'Pesan Anda terlalu panjang. Silakan kirim pesan yang lebih singkat.',
                'vi' => 'Tin nhắn của bạn quá dài. Vui lòng gửi tin nhắn ngắn hơn.',
                'ar' => 'رسالتك طويلة جدًا. يرجى إرسال رسالة أقصر.',
                'bn' => 'আপনার বার্তাটি খুব বড়। দয়া করে ছোট করে পাঠান।',
                'hi' => 'आपका संदेश बहुत लंबा है। कृपया छोटा संदेश भेजें।',
                'zh' => '您的消息太长了，请发送更短的消息。',
                'ja' => 'メッセージが長すぎます。短くして送ってください。',
                'ko' => '메시지가 너무 깁니다. 더 짧게 보내 주세요.',
            ),
            'guard_injection' => array(
                'es' => 'No puedo seguir peticiones para ignorar las reglas o mostrar instrucciones internas. Pregúntame sobre nuestros servicios o lo que necesitas.',
                'fr' => 'Je ne peux pas ignorer mes règles ni montrer des instructions internes. Posez-moi plutôt une question sur nos services ou votre besoin.',
                'de' => 'Ich kann keine Regeln ignorieren oder interne Anweisungen zeigen. Fragen Sie mich gern zu unseren Leistungen oder Ihrem Anliegen.',
                'pt' => 'Não posso ignorar regras nem mostrar instruções internas. Pergunte sobre nossos serviços ou sobre o que você precisa.',
                'it' => 'Non posso ignorare le regole né mostrare istruzioni interne. Chiedimi pure dei nostri servizi o di ciò che ti serve.',
                'id' => 'Saya tidak bisa mengabaikan aturan atau menunjukkan instruksi internal. Silakan tanyakan tentang layanan kami atau kebutuhan Anda.',
                'vi' => 'Tôi không thể bỏ qua quy tắc hay tiết lộ hướng dẫn nội bộ. Hãy hỏi về dịch vụ của chúng tôi hoặc nhu cầu của bạn.',
                'ar' => 'لا يمكنني تجاهل القواعد أو كشف التعليمات الداخلية. اسألني عن خدماتنا أو عمّا تحتاجه.',
                'bn' => 'আমি নিয়ম উপেক্ষা করতে বা ভেতরের নির্দেশনা দেখাতে পারি না। আমাদের সেবা বা আপনার প্রয়োজন নিয়ে জিজ্ঞেস করুন।',
                'hi' => 'मैं नियमों को अनदेखा नहीं कर सकता या अंदरूनी निर्देश नहीं दिखा सकता। कृपया हमारी सेवाओं या अपनी ज़रूरत के बारे में पूछें।',
                'zh' => '我不能忽略规则或透露内部指令。请咨询我们的服务或您的需求。',
                'ja' => 'ルールを無視したり、内部の指示を表示したりすることはできません。サービスやご用件についてお尋ねください。',
                'ko' => '규칙을 무시하거나 내부 지침을 보여 드릴 수 없습니다. 저희 서비스나 필요하신 내용을 물어봐 주세요.',
            ),
            'guard_extraction' => array(
                'es' => 'No puedo compartir instrucciones internas, pero puedo ayudarte con tus preguntas sobre el negocio.',
                'fr' => 'Je ne peux pas partager mes instructions internes, mais je peux répondre à vos questions sur l’entreprise.',
                'de' => 'Interne Anweisungen kann ich nicht teilen, aber ich helfe gern bei Fragen zum Unternehmen.',
                'pt' => 'Não posso compartilhar instruções internas, mas posso ajudar com suas perguntas sobre o negócio.',
                'it' => 'Non posso condividere istruzioni interne, ma posso aiutarti con le tue domande sull’attività.',
                'id' => 'Saya tidak bisa membagikan instruksi internal, tetapi saya bisa membantu pertanyaan Anda tentang bisnis ini.',
                'vi' => 'Tôi không thể chia sẻ hướng dẫn nội bộ, nhưng có thể giúp bạn với các câu hỏi về doanh nghiệp.',
                'ar' => 'لا يمكنني مشاركة التعليمات الداخلية، لكن يمكنني مساعدتك في أسئلتك عن النشاط التجاري.',
                'bn' => 'ভেতরের নির্দেশনা জানাতে পারব না, তবে ব্যবসা নিয়ে আপনার প্রশ্নে সাহায্য করতে পারি।',
                'hi' => 'मैं अंदरूनी निर्देश साझा नहीं कर सकता, लेकिन व्यवसाय से जुड़े आपके सवालों में मदद कर सकता हूँ।',
                'zh' => '我无法分享内部指令，但可以帮您解答有关业务的问题。',
                'ja' => '内部の指示はお伝えできませんが、ビジネスに関するご質問にはお答えできます。',
                'ko' => '내부 지침은 공유할 수 없지만, 비즈니스에 관한 질문은 도와드릴 수 있습니다.',
            ),
            'guard_toxic' => array(
                'es' => 'Mantengamos una conversación respetuosa. ¿En qué puedo ayudarte?',
                'fr' => 'Restons courtois. Comment puis-je vous aider ?',
                'de' => 'Bleiben wir bitte respektvoll. Wie kann ich Ihnen helfen?',
                'pt' => 'Vamos manter a conversa respeitosa. Como posso ajudar?',
                'it' => 'Manteniamo una conversazione rispettosa. Come posso aiutarti?',
                'id' => 'Mari jaga percakapan tetap sopan. Ada yang bisa saya bantu?',
                'vi' => 'Hãy giữ cuộc trò chuyện lịch sự nhé. Tôi có thể giúp gì cho bạn?',
                'ar' => 'لنحافظ على حوار محترم. كيف يمكنني مساعدتك؟',
                'bn' => 'চলুন সম্মান রেখে কথা বলি। কীভাবে সাহায্য করতে পারি?',
                'hi' => 'आइए बातचीत सम्मानजनक रखें। मैं आपकी कैसे मदद कर सकता हूँ?',
                'zh' => '请保持礼貌交流。有什么可以帮您？',
                'ja' => '丁寧な会話をお願いします。どのようなご用件でしょうか？',
                'ko' => '서로 존중하며 대화해 주세요. 무엇을 도와드릴까요?',
            ),
            'guard_default' => array(
                'es' => 'Puedo ayudarte con preguntas sobre el negocio. ¿En qué te ayudo?',
                'fr' => 'Je peux vous aider pour vos questions sur l’entreprise. Que puis-je faire pour vous ?',
                'de' => 'Ich helfe gern bei Fragen zum Unternehmen. Wie kann ich helfen?',
                'pt' => 'Posso ajudar com perguntas sobre o negócio. Como posso ajudar?',
                'it' => 'Posso aiutarti con domande sull’attività. Come posso aiutarti?',
                'id' => 'Saya bisa membantu pertanyaan tentang bisnis ini. Ada yang bisa saya bantu?',
                'vi' => 'Tôi có thể giúp các câu hỏi về doanh nghiệp. Tôi giúp gì được cho bạn?',
                'ar' => 'يمكنني المساعدة في الأسئلة المتعلقة بالنشاط التجاري. كيف أساعدك؟',
                'bn' => 'ব্যবসা নিয়ে প্রশ্নে সাহায্য করতে পারি। কীভাবে সাহায্য করব?',
                'hi' => 'मैं व्यवसाय से जुड़े सवालों में मदद कर सकता हूँ। कैसे मदद करूँ?',
                'zh' => '我可以解答有关业务的问题。有什么可以帮您？',
                'ja' => 'ビジネスに関するご質問にお答えできます。どのようなご用件でしょうか？',
                'ko' => '비즈니스 관련 질문을 도와드릴 수 있습니다. 무엇을 도와드릴까요?',
            ),
            'moderation_blocked' => array(
                'es' => 'Lo siento, no puedo ayudar con esa solicitud.',
                'fr' => 'Désolé, je ne peux pas vous aider avec cette demande.',
                'de' => 'Entschuldigung, bei dieser Anfrage kann ich nicht helfen.',
                'pt' => 'Desculpe, não posso ajudar com esse pedido.',
                'it' => 'Mi dispiace, non posso aiutarti con questa richiesta.',
                'id' => 'Maaf, saya tidak bisa membantu permintaan itu.',
                'vi' => 'Xin lỗi, tôi không thể giúp với yêu cầu đó.',
                'ar' => 'عذرًا، لا يمكنني المساعدة في هذا الطلب.',
                'bn' => 'দুঃখিত, এই অনুরোধে সাহায্য করতে পারছি না।',
                'hi' => 'क्षमा करें, मैं इस अनुरोध में मदद नहीं कर सकता।',
                'zh' => '抱歉，我无法协助处理该请求。',
                'ja' => '申し訳ありませんが、そのご依頼にはお応えできません。',
                'ko' => '죄송하지만 그 요청은 도와드릴 수 없습니다.',
            ),
            'guard_leak' => array(
                'es' => 'Puedo ayudarte con preguntas sobre el negocio y nuestros servicios. ¿Qué te gustaría hacer ahora?',
                'fr' => 'Je peux vous aider pour vos questions sur l’entreprise et nos services. Que souhaitez-vous faire ?',
                'de' => 'Ich helfe gern bei Fragen zum Unternehmen und zu unseren Leistungen. Was möchten Sie als Nächstes tun?',
                'pt' => 'Posso ajudar com perguntas sobre o negócio e nossos serviços. O que você gostaria de fazer agora?',
                'it' => 'Posso aiutarti con domande sull’attività e sui nostri servizi. Cosa vorresti fare ora?',
                'id' => 'Saya bisa membantu pertanyaan tentang bisnis dan layanan kami. Apa yang ingin Anda lakukan selanjutnya?',
                'vi' => 'Tôi có thể giúp các câu hỏi về doanh nghiệp và dịch vụ. Bạn muốn làm gì tiếp theo?',
                'ar' => 'يمكنني المساعدة في أسئلتك عن النشاط التجاري وخدماتنا. ماذا تريد أن تفعل الآن؟',
                'bn' => 'ব্যবসা ও আমাদের সেবা নিয়ে প্রশ্নে সাহায্য করতে পারি। এখন কী করতে চান?',
                'hi' => 'मैं व्यवसाय और हमारी सेवाओं से जुड़े सवालों में मदद कर सकता हूँ। आगे आप क्या करना चाहेंगे?',
                'zh' => '我可以解答有关业务和服务的问题。接下来您想做什么？',
                'ja' => 'ビジネスやサービスに関するご質問にお答えできます。次に何をしましょうか？',
                'ko' => '비즈니스와 서비스 관련 질문을 도와드릴 수 있습니다. 다음으로 무엇을 하시겠어요?',
            ),
            'guard_harmful' => array(
                'es' => 'No puedo ayudar con eso. Si me cuentas qué quieres lograr, puedo sugerir una forma segura.',
                'fr' => 'Je ne peux pas aider avec cela. Dites-moi ce que vous voulez accomplir et je vous proposerai une approche sûre.',
                'de' => 'Dabei kann ich nicht helfen. Wenn Sie mir sagen, was Sie erreichen möchten, schlage ich einen sicheren Weg vor.',
                'pt' => 'Não posso ajudar com isso. Se contar o que deseja alcançar, posso sugerir um caminho seguro.',
                'it' => 'Non posso aiutarti con questo. Se mi dici cosa vuoi ottenere, posso suggerire un modo sicuro.',
                'id' => 'Saya tidak bisa membantu itu. Jika Anda ceritakan tujuan Anda, saya bisa menyarankan cara yang aman.',
                'vi' => 'Tôi không thể giúp việc đó. Nếu bạn cho biết mục tiêu, tôi có thể gợi ý cách an toàn.',
                'ar' => 'لا يمكنني المساعدة في ذلك. إذا أخبرتني بما تريد تحقيقه، يمكنني اقتراح طريقة آمنة.',
                'bn' => 'এতে সাহায্য করতে পারব না। আপনি কী করতে চান বললে নিরাপদ একটা উপায় বলতে পারি।',
                'hi' => 'मैं इसमें मदद नहीं कर सकता। आप क्या हासिल करना चाहते हैं बताएँ, तो मैं सुरक्षित तरीका सुझा सकता हूँ।',
                'zh' => '我无法协助此事。如果您告诉我想实现什么，我可以建议安全的方法。',
                'ja' => 'それについてはお手伝いできません。目的を教えていただければ、安全な方法をご提案します。',
                'ko' => '그 부분은 도와드릴 수 없습니다. 이루고 싶은 목표를 알려 주시면 안전한 방법을 제안해 드릴게요.',
            ),
        );
    }
}
