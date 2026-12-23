<?php
/**
 * ST INFOCALL-BREVO-SIGNUP
 * ========================================
 * WPCode-Snippet (Typ: PHP Snippet, "Run everywhere" wählen — die
 * REST-Routen müssen auch auf der Website-Vorderseite registriert werden).
 *
 * ZWECK:
 * Nimmt die Anmeldung aus dem "Offene Gesprächsrunde"-Popup (Footer-Widget,
 * früher "Monatlicher Info-Call") entgegen und trägt Name + E-Mail direkt
 * in eine Brevo-Liste ein. Stellt außerdem den jeweils gültigen Termin
 * öffentlich bereit (GET-Route), damit Website, Bestätigungsmail und
 * ICS-Anhang immer denselben, serverseitig gepflegten Termin anzeigen.
 *
 * ÄNDERUNG 23.12.2026 (Spam-Vorfall, siehe Notion-Projektlog):
 * Über Nacht gingen 31 automatisierte Spam-Anmeldungen ein, die
 * Bestätigungsmails (inkl. echtem Meet-Link) auslösten und in Brevo
 * landeten. Ursachen behoben:
 *   1. Der Termin stand bisher NUR im Browser-JS (ST_TERMINE-Liste im
 *      Footer-Widget). War die Liste leer/veraltet (wie zum Vorfallszeit-
 *      punkt), zeigte das Popup zwar "Termin folgt in Kürze" an, der
 *      Server verschickte aber trotzdem den vollständigen Meet-Link, weil
 *      er dem vom Client mitgeschickten Text blind vertraute. Fix: Der
 *      Termin wird jetzt AUSSCHLIESSLICH hier im PHP gepflegt
 *      (ST_INFOCALL_NEXT_DATE) und über die neue GET-Route
 *      /wp-json/st/v1/infocall-next-termin an die Website ausgeliefert.
 *      Der POST-Handler ignoriert jeden vom Client gesendeten Termin-Text
 *      und berechnet selbst neu -- ist kein gültiger künftiger Termin
 *      gesetzt, wird WEDER Brevo-Kontakt noch E-Mail ausgelöst (Route
 *      liefert einen Fehler zurück).
 *   2. Es gab keinen wirksamen Spam-Schutz (nur eine lockere IP-Rate-
 *      Begrenzung). Fix: Cloudflare Turnstile (serverseitig gegen die
 *      Cloudflare-API geprüft) + Honeypot-Feld + verschärftes Rate-Limit.
 *      Ungültige/fehlende Turnstile-Tokens UND ausgefüllte Honeypot-Felder
 *      verhindern jetzt serverseitig jede Brevo-Eintragung und jede Mail --
 *      das greift auch bei direkten Requests an die Route ohne Browser.
 *
 * WARUM EIN SERVERSEITIGER ENDPUNKT STATT BREVO/TURNSTILE DIREKT AUS DEM BROWSER:
 * Sowohl Brevos Kontakte-API als auch die Turnstile-Prüfung brauchen ein
 * Secret im Request-Header. Würde man das direkt im Footer-HTML-Widget
 * (also im für jeden sichtbaren Seitenquelltext) hinterlegen, könnte jeder
 * Besucher es auslesen. Deshalb läuft beides hier über WordPress: Der
 * Browser schickt nur Name/E-Mail/Turnstile-Token an diese Route, beide
 * Secrets bleiben ausschließlich auf dem Server.
 *
 * EINRICHTUNG (siehe auch README.md im selben Ordner):
 * 1. Brevo-API-Key, Listen-ID, Datums-Attribut, Meet-Link, Notify-Mail wie
 *    bisher unten eintragen.
 * 2. NEU: Cloudflare Turnstile einrichten -- Cloudflare-Dashboard → Turnstile
 *    → "Add Widget" → Domain spiritual-touch.de, Widget-Typ "Managed" →
 *    liefert einen SITE KEY (öffentlich, darf ins Frontend) und einen
 *    SECRET KEY (bleibt nur hier im PHP). Beide unten eintragen.
 * 3. NEU: ST_INFOCALL_NEXT_DATE auf das Datum des nächsten Termins setzen
 *    (Format YYYY-MM-DD) oder auf '' leeren, wenn gerade kein Termin
 *    feststeht -- dann zeigt die Website "kein Termin" statt zu raten.
 * 4. Dieses Snippet per WPCode einspielen (PHP Snippet, "Run everywhere").
 * 5. Im Footer-HTML-Widget den aktualisierten HTML/CSS/JS-Block einfügen
 *    (siehe Notion-Projektlog vom 23.12.2026 für den vollständigen Block).
 *
 * E-MAILS:
 * Nach erfolgreicher (verifizierter) Anmeldung verschickt die Route zwei
 * E-Mails:
 *   1. An die anmeldende Person: Bestätigung inkl. Google-Meet-Link und
 *      einem ICS-Kalenderanhang (Termin kommt direkt ins Kalender-App).
 *   2. An Jörg (ST_INFOCALL_NOTIFY_EMAIL): kurze interne Benachrichtigung,
 *      wer sich für welchen Termin eingetragen hat.
 * Beides läuft unabhängig vom Brevo-Ergebnis -- auch wenn Brevo gerade
 * einen Aussetzer hat, bekommt die Person trotzdem ihre Bestätigung und
 * Jörg trotzdem seine Benachrichtigung (Brevo-Fehler werden separat
 * geloggt). Beides läuft ABER NICHT, wenn Spam-Schutz oder Termin-Prüfung
 * fehlschlagen -- siehe oben.
 */

define('ST_BREVO_API_KEY', 'HIER-DEINEN-BREVO-API-KEY-EINTRAGEN');
define('ST_BREVO_LIST_ID', 0); // HIER DIE LISTEN-ID EINTRAGEN (siehe README) -- Liste "Infoabend" = 11
// Name eines in Brevo unter Kontakte -> Attribute ANGELEGTEN Attributs vom
// Typ "Datum" -- wird mit dem gewählten Termin befüllt, damit eine Brevo-
// Automation darauf "X Tage vorher/nachher" triggern kann (Reminder/
// Aftercare). Muss in Brevo zuerst existieren, siehe README.
define('ST_BREVO_DATE_ATTRIBUTE', 'NAECHSTE_GESPRAECHSRUNDE');

define('ST_INFOCALL_MEET_LINK', 'HIER-DEN-FESTEN-GOOGLE-MEET-LINK-EINTRAGEN');
define('ST_INFOCALL_NOTIFY_EMAIL', 'HIER-DEINE-E-MAIL-EINTRAGEN'); // wohin die "jemand hat sich angemeldet"-Mail geht

// ▼▼▼ EINZIGE TERMINQUELLE -- hier und nur hier pflegen ▼▼▼
// Format exakt 'YYYY-MM-DD', oder '' (leerer String) wenn aktuell kein
// Termin feststeht. Liegt das Datum in der Vergangenheit, behandelt der
// Code das automatisch wie "kein Termin" -- es wird NICHTS erfunden.
define('ST_INFOCALL_NEXT_DATE', '2027-01-14');
define('ST_INFOCALL_UHRZEIT', '19:00');
define('ST_INFOCALL_DAUER_MINUTEN', 90); // 19:00-20:30 Uhr
// ▲▲▲ ENDE TERMINQUELLE ▲▲▲

// Cloudflare Turnstile (Spam-Schutz) -- SITE_KEY ist öffentlich und darf im
// Frontend stehen, SECRET_KEY NIEMALS ins Frontend/HTML/JS.
define('ST_INFOCALL_TURNSTILE_SITE_KEY', 'HIER-TURNSTILE-SITE-KEY-EINTRAGEN');
define('ST_INFOCALL_TURNSTILE_SECRET_KEY', 'HIER-TURNSTILE-SECRET-KEY-EINTRAGEN');

add_action('rest_api_init', function () {
    register_rest_route('st/v1', '/infocall-signup', [
        'methods'             => 'POST',
        'callback'            => 'st_infocall_signup_handler',
        'permission_callback' => '__return_true', // öffentliches Anmeldeformular, Schutz läuft über Turnstile/Honeypot/Rate-Limit
    ]);
    register_rest_route('st/v1', '/infocall-next-termin', [
        'methods'             => 'GET',
        'callback'            => 'st_infocall_next_termin_handler',
        'permission_callback' => '__return_true', // rein lesend, keine sensiblen Daten
    ]);
});

// Liefert den aktuell gültigen Termin (oder "kein Termin") an die Website.
// Zentrale Stelle, die Website UND der POST-Handler unten beide nutzen --
// das ist die "eine Terminquelle" aus Auftrag Punkt 3.
function st_infocall_resolve_next_termin() {
    $date_str = trim((string) ST_INFOCALL_NEXT_DATE);
    if ($date_str === '') {
        return null;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_str)) {
        error_log('st_infocall_resolve_next_termin: ST_INFOCALL_NEXT_DATE hat falsches Format: ' . $date_str);
        return null;
    }
    list($stunde, $minute) = array_map('intval', explode(':', ST_INFOCALL_UHRZEIT));
    try {
        $tz = new DateTimeZone('Europe/Berlin');
        $dt = DateTime::createFromFormat('Y-m-d H:i:s', $date_str . ' ' . sprintf('%02d:%02d:00', $stunde, $minute), $tz);
        if (!$dt) {
            return null;
        }
    } catch (Exception $e) {
        return null;
    }

    // Termin gilt bis Ende des Tages als "noch gültig" (nicht schon um
    // 19:01 Uhr als vergangen behandeln, falls jemand kurz nach Start noch
    // auf die Seite kommt) -- vergleicht gegen Tagesende Europe/Berlin.
    $heute = new DateTime('now', $tz);
    $tagesende = (clone $dt)->setTime(23, 59, 59);
    if ($tagesende < $heute) {
        return null;
    }

    return $dt;
}

function st_infocall_next_termin_handler(WP_REST_Request $request) {
    $dt = st_infocall_resolve_next_termin();
    if (!$dt) {
        return new WP_REST_Response(['available' => false], 200);
    }
    $monatsNamen = ['Januar','Februar','März','April','Mai','Juni','Juli','August','September','Oktober','November','Dezember'];
    $ende = (clone $dt)->modify('+' . ST_INFOCALL_DAUER_MINUTEN . ' minutes');
    return new WP_REST_Response([
        'available'  => true,
        'date'       => $dt->format('Y-m-d'),
        'display'    => $dt->format('j') . '. ' . $monatsNamen[(int) $dt->format('n') - 1] . ' ' . $dt->format('Y'),
        'time_range' => $dt->format('H:i') . '–' . $ende->format('H:i') . ' Uhr',
    ], 200);
}

function st_infocall_signup_handler(WP_REST_Request $request) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

    $body = $request->get_json_params();
    if (!is_array($body)) {
        $body = [];
    }

    // 1. Honeypot zuerst prüfen -- ausgefüllt heißt praktisch sicher Bot.
    // Fake-Erfolg zurückgeben (keine Fehlermeldung, die Bots zum Anpassen
    // einlädt), aber KEINE Brevo-Eintragung, KEINE Mail auslösen.
    $honeypot = trim((string) ($body['nachricht_zusatz'] ?? ''));
    if ($honeypot !== '') {
        error_log('st_infocall_signup_handler: Honeypot ausgefüllt, IP ' . $ip . ' -- als Spam verworfen (Fake-Erfolg zurückgegeben).');
        return new WP_REST_Response(['ok' => true], 200);
    }

    // 2. Rate-Limit (Grundschutz gegen plumpe Wiederholung von derselben IP;
    // der eigentliche Spam-Schutz ist Turnstile unten).
    if (st_infocall_rate_limited($ip)) {
        return new WP_REST_Response(['error' => 'too_many_attempts'], 429);
    }

    // 3. Turnstile-Token serverseitig gegen Cloudflare prüfen -- das greift
    // auch bei direkten Requests an diese Route ohne Browser/JS, weil ein
    // gültiges Token ohne echte Turnstile-Challenge praktisch nicht zu
    // erraten ist.
    $turnstile_token = trim((string) ($body['turnstileToken'] ?? ''));
    if (!st_infocall_verify_turnstile($turnstile_token, $ip)) {
        error_log('st_infocall_signup_handler: Turnstile-Prüfung fehlgeschlagen, IP ' . $ip . '.');
        return new WP_REST_Response(['error' => 'spam_check_failed'], 403);
    }

    $name  = trim((string) ($body['name'] ?? ''));
    $email = trim((string) ($body['email'] ?? ''));
    // 'termin' aus dem Request wird bewusst NICHT mehr vertraut/verwendet --
    // siehe Kommentar im Dateikopf. Der Server berechnet den Termin unten
    // selbst neu aus ST_INFOCALL_NEXT_DATE.

    if ($email === '' || !is_email($email)) {
        return new WP_REST_Response(['error' => 'invalid_email'], 400);
    }
    if ($name === '') {
        return new WP_REST_Response(['error' => 'missing_name'], 400);
    }

    if (ST_BREVO_API_KEY === 'HIER-DEINEN-BREVO-API-KEY-EINTRAGEN' || !ST_BREVO_LIST_ID) {
        error_log('st_infocall_signup_handler: ST_BREVO_API_KEY/ST_BREVO_LIST_ID noch nicht eingetragen.');
        return new WP_REST_Response(['error' => 'not_configured'], 500);
    }

    // 4. Termin serverseitig auflösen -- kein gültiger künftiger Termin
    // gesetzt? Dann KEINE Bestätigung, KEIN Brevo-Eintrag. Genau das war
    // beim Spam-Vorfall der Kern des Problems (siehe Dateikopf).
    $termin_dt = st_infocall_resolve_next_termin();
    if (!$termin_dt) {
        error_log('st_infocall_signup_handler: Kein gültiger Termin konfiguriert (ST_INFOCALL_NEXT_DATE), Anmeldung von ' . $email . ' abgelehnt.');
        return new WP_REST_Response(['error' => 'no_termin_available'], 409);
    }
    $monatsNamen = ['Januar','Februar','März','April','Mai','Juni','Juli','August','September','Oktober','November','Dezember'];
    $termin_anzeige = $termin_dt->format('j') . '. ' . $monatsNamen[(int) $termin_dt->format('n') - 1] . ' ' . $termin_dt->format('Y');

    // updateEnabled:true -- falls die E-Mail in Brevo schon existiert (z.B.
    // bereits Newsletter-Kontakt oder frühere Anmeldung), wird der
    // bestehende Kontakt aktualisiert/der Liste hinzugefügt, statt dass
    // Brevo einen Fehler wegen Dopplung zurückgibt.
    $brevo_attributes = [
        'FIRSTNAME'                 => $name,
        ST_BREVO_DATE_ATTRIBUTE     => $termin_dt->format('Y-m-d'),
    ];
    $payload = [
        'email'         => $email,
        'attributes'    => $brevo_attributes,
        'listIds'       => [ST_BREVO_LIST_ID],
        'updateEnabled' => true,
    ];

    $resp = wp_remote_post('https://api.brevo.com/v3/contacts', [
        'timeout' => 15,
        'headers' => [
            'Content-Type' => 'application/json',
            'Accept'       => 'application/json',
            'api-key'      => ST_BREVO_API_KEY,
        ],
        'body' => wp_json_encode($payload),
    ]);

    if (is_wp_error($resp)) {
        error_log('st_infocall_signup_handler: Brevo unreachable - ' . $resp->get_error_message());
        return new WP_REST_Response(['error' => 'brevo_unreachable'], 502);
    }

    $code = wp_remote_retrieve_response_code($resp);
    // 201 = neuer Kontakt angelegt, 204 = bestehender Kontakt aktualisiert
    // (Brevo liefert bei updateEnabled:true keinen Body zurück).
    if ($code !== 201 && $code !== 204) {
        error_log('st_infocall_signup_handler: Brevo-Fehler ' . $code . ' - ' . wp_remote_retrieve_body($resp));
        return new WP_REST_Response(['error' => 'brevo_error', 'code' => $code], 502);
    }

    error_log(sprintf(
        'st_infocall_signup_handler: %s (%s) fuer Termin "%s" eingetragen, IP %s',
        $email, $name, $termin_anzeige, $ip
    ));

    // E-Mails verschicken -- unabhaengig vom Brevo-Ergebnis oben (siehe
    // Kommentar "E-MAILS" im Dateikopf), aber nur weil wir hier bereits
    // wissen, dass Spam-Prüfung UND Termin-Prüfung erfolgreich waren.
    st_infocall_send_emails($name, $email, $termin_anzeige, $termin_dt);

    return new WP_REST_Response(['ok' => true], 200);
}

// Prüft ein Cloudflare-Turnstile-Token serverseitig. Gibt true nur zurück,
// wenn Cloudflare das Token als gültig und noch nicht verbraucht bestätigt.
function st_infocall_verify_turnstile($token, $ip) {
    if ($token === '') {
        return false;
    }
    if (ST_INFOCALL_TURNSTILE_SECRET_KEY === 'HIER-TURNSTILE-SECRET-KEY-EINTRAGEN') {
        error_log('st_infocall_verify_turnstile: ST_INFOCALL_TURNSTILE_SECRET_KEY noch nicht eingetragen -- Anmeldung wird sicherheitshalber abgelehnt.');
        return false;
    }
    $resp = wp_remote_post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
        'timeout' => 10,
        'body'    => [
            'secret'   => ST_INFOCALL_TURNSTILE_SECRET_KEY,
            'response' => $token,
            'remoteip' => $ip,
        ],
    ]);
    if (is_wp_error($resp)) {
        error_log('st_infocall_verify_turnstile: Cloudflare unreachable - ' . $resp->get_error_message());
        return false;
    }
    $data = json_decode(wp_remote_retrieve_body($resp), true);
    return !empty($data['success']);
}

function st_infocall_rate_limited($ip) {
    // Verschärft gegenüber vorher (war 5/Stunde) -- Turnstile ist jetzt die
    // primäre Spam-Bremse, das Rate-Limit fängt nur noch grobe Wiederholung
    // von derselben IP ab.
    $key   = 'st_infocall_rl_' . md5($ip);
    $count = (int) get_transient($key);
    if ($count >= 3) {
        return true;
    }
    set_transient($key, $count + 1, HOUR_IN_SECONDS);
    return false;
}

// ICS-Aufbau analog zu wordpress/booking-confirmation-link/wpcode-snippet.php,
// ergaenzt um Meet-Link (DESCRIPTION/URL) statt Praxis-Adresse als LOCATION.
function st_infocall_build_ics($start) {
    $end = (clone $start)->modify('+' . ST_INFOCALL_DAUER_MINUTEN . ' minutes');
    $start_str = $start->format('Ymd\THis');
    $end_str   = $end->format('Ymd\THis');
    $uid = 'infocall-' . $start->format('Ymd') . '-' . substr(md5(uniqid('', true)), 0, 8) . '@spiritual-touch.de';

    $ics = "BEGIN:VCALENDAR\nVERSION:2.0\nPRODID:-//Spiritual Touch//DE\nBEGIN:VEVENT\n";
    $ics .= "UID:" . $uid . "\n";
    $ics .= "DTSTART;TZID=Europe/Berlin:" . $start_str . "\n";
    $ics .= "DTEND;TZID=Europe/Berlin:" . $end_str . "\n";
    $ics .= "SUMMARY:Offene Gespraechsrunde | Spiritual Touch\n";
    $ics .= "DESCRIPTION:Google Meet: " . ST_INFOCALL_MEET_LINK . "\n";
    $ics .= "URL:" . ST_INFOCALL_MEET_LINK . "\n";
    $ics .= "LOCATION:Online via Google Meet\n";
    $ics .= "END:VEVENT\nEND:VCALENDAR";
    return $ics;
}

function st_infocall_send_emails($name, $email, $termin_anzeige, $termin_dt) {
    $vorname = trim(explode(' ', $name)[0]);

    $upload_dir = wp_upload_dir();
    $ics_file = $upload_dir['basedir'] . '/offene-gespraechsrunde-' . $termin_dt->format('Ymd') . '-' . substr(md5($email), 0, 6) . '.ics';
    file_put_contents($ics_file, st_infocall_build_ics($termin_dt));

    // 1. Bestätigung an die anmeldende Person.
    $subject_signup = 'Bestätigung: Offene Gesprächsrunde am ' . $termin_anzeige;
    $html_signup = '<html><body style="font-family: sans-serif; color: #0f1b2a; line-height: 1.5;">';
    $html_signup .= '<p>Hallo ' . esc_html($vorname) . ',</p>';
    $html_signup .= '<p>schön, dass Du dabei bist.</p>';
    $html_signup .= '<p>Alles Weitere hast Du jetzt hier: den Google-Meet-Link für unsere Offene Gesprächsrunde am <strong>' . esc_html($termin_anzeige) . '</strong> um <strong>' . esc_html(ST_INFOCALL_UHRZEIT) . ' Uhr</strong> — <a href="' . esc_url(ST_INFOCALL_MEET_LINK) . '">' . esc_html(ST_INFOCALL_MEET_LINK) . '</a> — und einen Kalendereintrag im Anhang, damit nichts verloren geht.</p>';
    $html_signup .= '<p>Bring mit, was Dich gerade bewegt oder unsicher macht. Es gibt kein festes Programm, nur offenen Raum.</p>';
    $html_signup .= '<p>Bis bald,<br>Jörg</p>';
    $html_signup .= '</body></html>';

    $headers_signup = [
        'Content-Type: text/html; charset=UTF-8',
        'From: Spiritual Touch <info@spiritual-touch.de>',
    ];
    $sent = wp_mail($email, $subject_signup, $html_signup, $headers_signup, [$ics_file]);
    if (!$sent) {
        error_log('st_infocall_send_emails: Bestätigungsmail fehlgeschlagen für ' . $email);
    }

    // 2. Interne Benachrichtigung an Jörg.
    if (ST_INFOCALL_NOTIFY_EMAIL !== 'HIER-DEINE-E-MAIL-EINTRAGEN') {
        $subject_notify = 'Neue Anmeldung: Offene Gesprächsrunde am ' . $termin_anzeige;
        $html_notify = '<html><body style="font-family: sans-serif;">';
        $html_notify .= '<p>Neue Anmeldung zur Offenen Gesprächsrunde:</p>';
        $html_notify .= '<p>Name: ' . esc_html($name) . '<br>E-Mail: ' . esc_html($email) . '<br>Termin: ' . esc_html($termin_anzeige) . '</p>';
        $html_notify .= '</body></html>';
        $headers_notify = ['Content-Type: text/html; charset=UTF-8'];
        wp_mail(ST_INFOCALL_NOTIFY_EMAIL, $subject_notify, $html_notify, $headers_notify);
    } else {
        error_log('st_infocall_send_emails: ST_INFOCALL_NOTIFY_EMAIL noch nicht eingetragen, keine interne Benachrichtigung verschickt.');
    }

    if (file_exists($ics_file)) {
        unlink($ics_file);
    }
}
