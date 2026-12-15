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
 */

define('ST_BREVO_API_KEY', 'HIER-DEINEN-BREVO-API-KEY-EINTRAGEN');
define('ST_BREVO_LIST_ID', 0); // HIER DIE LISTEN-ID EINTRAGEN (siehe README)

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

    // updateEnabled:true -- falls die E-Mail in Brevo schon existiert (z.B.
    // bereits Newsletter-Kontakt oder frühere Anmeldung), wird der
    // bestehende Kontakt aktualisiert/der Liste hinzugefügt, statt dass
    // Brevo einen Fehler wegen Dopplung zurückgibt.
    $payload = [
        'email'         => $email,
        'attributes'    => [
            'FIRSTNAME' => $name,
        ],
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
