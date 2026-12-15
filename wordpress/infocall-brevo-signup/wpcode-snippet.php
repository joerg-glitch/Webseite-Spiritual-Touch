<?php
/**
 * ST INFOCALL-BREVO-SIGNUP
 * ========================================
 * WPCode-Snippet (Typ: PHP Snippet, "Run everywhere" wählen — die
 * REST-Route muss auch auf der Website-Vorderseite registriert werden).
 *
 * ZWECK:
 * Nimmt die Anmeldung aus dem "Offene Gesprächsrunde"-Popup (Footer-Widget,
 * früher "Monatlicher Info-Call") entgegen und trägt Name + E-Mail direkt
 * in eine Brevo-Liste ein — ersetzt die bisherige Formspree-Anbindung
 * (https://formspree.io/f/xykqlqga).
 *
 * WARUM EIN SERVERSEITIGER ENDPUNKT STATT BREVO DIREKT AUS DEM BROWSER:
 * Brevos Kontakte-API verlangt einen API-Key im Header. Würde man den
 * direkt im Footer-HTML-Widget (also im für jeden sichtbaren Seitenquell-
 * text) hinterlegen, könnte jeder Besucher ihn auslesen und damit selbst
 * auf das Brevo-Konto zugreifen (fremde Kontakte anlegen, exportieren,
 * löschen — je nach Rechten des Keys). Deshalb läuft der Call hier über
 * WordPress: Der Browser schickt nur Name/E-Mail an diese Route, das
 * Secret bleibt ausschließlich auf dem Server.
 *
 * EINRICHTUNG (siehe auch README.md im selben Ordner):
 * 1. In Brevo einen neuen API-Key erstellen: Einstellungen → SMTP & API →
 *    API-Keys → "Neuen API-Key generieren" (Typ v3). NICHT den Key aus
 *    einem bestehenden Plugin wiederverwenden — ein eigener, benennbarer
 *    Key lässt sich bei Bedarf separat widerrufen.
 * 2. Die Ziel-Liste in Brevo anlegen oder eine bestehende wählen
 *    (Kontakte → Listen) und deren Listen-ID notieren (steht in der
 *    Listen-Übersicht bzw. in der URL, wenn die Liste geöffnet ist).
 * 3. Beide Werte unten eintragen (ST_BREVO_API_KEY, ST_BREVO_LIST_ID).
 * 4. Dieses Snippet per WPCode einspielen (PHP Snippet, "Run everywhere").
 * 5. Im Footer-HTML-Widget (database/wordpress-content.sql dokumentiert
 *    den Soll-Stand) zeigt der fetch()-Aufruf im Info-Call-Formular jetzt
 *    auf https://spiritual-touch.de/wp-json/st/v1/infocall-signup statt
 *    auf formspree.io — siehe Commit-Historie.
 *
 * SICHERHEIT OHNE SECRET IM BROWSER:
 * Diese Route braucht (anders als z. B. /booking-reschedule) kein
 * Shared Secret vom Aufrufer, weil sie nur eine öffentliche
 * Newsletter-Anmeldung entgegennimmt — kein Zugriff auf fremde Daten,
 * keine Statusänderung an bestehenden Buchungen. Schutz vor Missbrauch
 * (Spam, Brevo-API-Kontingent verbrauchen) über eine einfache
 * IP-basierte Rate-Begrenzung (siehe st_infocall_rate_limited()) statt
 * über ein Secret, das im Seitenquelltext ohnehin sichtbar wäre.
 *
 * E-MAILS (seit der Erweiterung unten):
 * Nach erfolgreicher Anmeldung verschickt die Route zwei E-Mails:
 *   1. An die anmeldende Person: Bestätigung inkl. Google-Meet-Link und
 *      einem ICS-Kalenderanhang (Termin kommt direkt ins Kalender-App).
 *   2. An Jörg (ST_INFOCALL_NOTIFY_EMAIL): kurze interne Benachrichtigung,
 *      wer sich für welchen Termin eingetragen hat.
 * Beides läuft unabhängig vom Brevo-Ergebnis — auch wenn Brevo gerade
 * einen Aussetzer hat, bekommt die Person trotzdem ihre Bestätigung und
 * Jörg trotzdem seine Benachrichtigung (Brevo-Fehler werden separat
 * geloggt, siehe oben).
 */

define('ST_BREVO_API_KEY', 'HIER-DEINEN-BREVO-API-KEY-EINTRAGEN');
define('ST_BREVO_LIST_ID', 0); // HIER DIE LISTEN-ID EINTRAGEN (siehe README)
// Name eines in Brevo unter Kontakte -> Attribute ANGELEGTEN Attributs vom
// Typ "Datum" -- wird mit dem gewählten Termin befüllt, damit eine Brevo-
// Automation darauf "X Tage vorher/nachher" triggern kann (Reminder/
// Aftercare). Muss in Brevo zuerst existieren, siehe README.
define('ST_BREVO_DATE_ATTRIBUTE', 'NAECHSTE_GESPRAECHSRUNDE');

define('ST_INFOCALL_MEET_LINK', 'HIER-DEN-FESTEN-GOOGLE-MEET-LINK-EINTRAGEN');
define('ST_INFOCALL_NOTIFY_EMAIL', 'HIER-DEINE-E-MAIL-EINTRAGEN'); // wohin die "jemand hat sich angemeldet"-Mail geht
define('ST_INFOCALL_UHRZEIT', '19:00'); // muss zur im Popup angezeigten Uhrzeit passen (st-infocall-time im Widget)
define('ST_INFOCALL_DAUER_MINUTEN', 60);

add_action('rest_api_init', function () {
    register_rest_route('st/v1', '/infocall-signup', [
        'methods'             => 'POST',
        'callback'            => 'st_infocall_signup_handler',
        'permission_callback' => '__return_true', // öffentliches Anmeldeformular, siehe Hinweis oben
    ]);
});

function st_infocall_signup_handler(WP_REST_Request $request) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    if (st_infocall_rate_limited($ip)) {
        return new WP_REST_Response(['error' => 'too_many_attempts'], 429);
    }

    $body   = $request->get_json_params();
    $name   = trim((string) ($body['name'] ?? ''));
    $email  = trim((string) ($body['email'] ?? ''));
    $termin = trim((string) ($body['termin'] ?? ''));
    $quelle = trim((string) ($body['quelle'] ?? 'spiritual-touch.de'));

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

    // Termin schon hier parsen (statt erst in st_infocall_send_emails), damit
    // das Datum auch als Brevo-Attribut mitgeschickt werden kann -- das ist
    // die Grundlage fuer automatische Reminder-/Aftercare-Mails in Brevo
    // (Automation, die X Tage vor/nach diesem Attribut auslöst).
    $termin_dt = st_infocall_parse_termin($termin);

    // updateEnabled:true -- falls die E-Mail in Brevo schon existiert (z.B.
    // bereits Newsletter-Kontakt oder frühere Anmeldung), wird der
    // bestehende Kontakt aktualisiert/der Liste hinzugefügt, statt dass
    // Brevo einen Fehler wegen Dopplung zurückgibt.
    $brevo_attributes = ['FIRSTNAME' => $name];
    if ($termin_dt) {
        // Brevo erwartet Datums-Attribute im Format YYYY-MM-DD.
        $brevo_attributes[ST_BREVO_DATE_ATTRIBUTE] = $termin_dt->format('Y-m-d');
    }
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
        'st_infocall_signup_handler: %s (%s) fuer Termin "%s" eingetragen, Quelle %s',
        $email, $name, $termin, $quelle
    ));

    // E-Mails verschicken -- unabhaengig vom Brevo-Ergebnis oben, siehe
    // Kommentar "E-MAILS" im Dateikopf. $termin_dt oben wiederverwenden,
    // statt den Termin-Text ein zweites Mal zu parsen.
    st_infocall_send_emails($name, $email, $termin, $termin_dt);

    return new WP_REST_Response(['ok' => true], 200);
}

function st_infocall_rate_limited($ip) {
    $key   = 'st_infocall_rl_' . md5($ip);
    $count = (int) get_transient($key);
    if ($count >= 5) {
        return true;
    }
    set_transient($key, $count + 1, HOUR_IN_SECONDS);
    return false;
}

// Erwartet $termin im Format, wie es das Popup anzeigt: "14. Januar 2027"
// (siehe monatsNamen-Array im Footer-Widget). Gibt ein DateTime (Europe/Berlin,
// Uhrzeit ST_INFOCALL_UHRZEIT) zurueck, oder null, wenn der Text nicht wie
// erwartet aussieht (z.B. weil der Platzhalter "Termin folgt in Kuerze"
// durchgereicht wurde) -- dann wird unten einfach kein ICS gebaut.
function st_infocall_parse_termin($termin) {
    $monate = [
        'Januar' => 1, 'Februar' => 2, 'März' => 3, 'April' => 4,
        'Mai' => 5, 'Juni' => 6, 'Juli' => 7, 'August' => 8,
        'September' => 9, 'Oktober' => 10, 'November' => 11, 'Dezember' => 12,
    ];
    if (!preg_match('/^(\d{1,2})\.\s*(\p{L}+)\s*(\d{4})$/u', trim($termin), $m)) {
        return null;
    }
    $tag = (int) $m[1];
    $monat = $monate[$m[2]] ?? null;
    $jahr = (int) $m[3];
    if (!$monat) {
        return null;
    }
    list($stunde, $minute) = array_map('intval', explode(':', ST_INFOCALL_UHRZEIT));
    try {
        $tz = new DateTimeZone('Europe/Berlin');
        return new DateTime(sprintf('%04d-%02d-%02d %02d:%02d:00', $jahr, $monat, $tag, $stunde, $minute), $tz);
    } catch (Exception $e) {
        return null;
    }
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

function st_infocall_send_emails($name, $email, $termin, $termin_dt = null) {
    $vorname = trim(explode(' ', $name)[0]);
    if ($termin_dt === null) {
        $termin_dt = st_infocall_parse_termin($termin);
    }
    $termin_anzeige = $termin !== '' ? $termin : 'in Kürze';

    $ics_file = null;
    if ($termin_dt) {
        $upload_dir = wp_upload_dir();
        $ics_file = $upload_dir['basedir'] . '/offene-gespraechsrunde-' . $termin_dt->format('Ymd') . '-' . substr(md5($email), 0, 6) . '.ics';
        file_put_contents($ics_file, st_infocall_build_ics($termin_dt));
    } else {
        error_log('st_infocall_send_emails: Termin "' . $termin . '" konnte nicht geparst werden, kein ICS-Anhang.');
    }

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
    $attachments = $ics_file ? [$ics_file] : [];
    $sent = wp_mail($email, $subject_signup, $html_signup, $headers_signup, $attachments);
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

    if ($ics_file && file_exists($ics_file)) {
        unlink($ics_file);
    }
}
