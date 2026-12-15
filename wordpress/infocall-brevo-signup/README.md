# Info-Call-Anmeldung → Brevo-Liste (statt Formspree)

Ersetzt die bisherige Formspree-Anbindung des "Offene Gesprächsrunde"-Popups
(Footer-Widget, früher "Monatlicher Info-Call") durch eine direkte
Eintragung in eine Brevo-Liste. Formspree-Form-ID `xykqlqga` wird dadurch
nicht mehr benutzt (kann in Formspree bei Bedarf gelöscht werden, läuft
aber auch einfach ungenutzt weiter, falls lieber als Rückfallebene
behalten).

## Warum ein eigener WordPress-Endpunkt statt Brevo direkt aus dem Formular

Brevos Kontakte-API braucht einen API-Key im Request-Header. Der darf
niemals im Browser-Code stehen (jeder Besucher könnte ihn im
Seitenquelltext auslesen und damit selbst auf das Brevo-Konto zugreifen).
Deshalb läuft die Anmeldung über eine eigene, kleine WordPress-Route
(`/wp-json/st/v1/infocall-signup`): Der Browser schickt nur Name und
E-Mail dorthin, das Secret bleibt ausschließlich auf dem Server.

## Einrichtung

1. **Brevo-API-Key erstellen:** Brevo-Login → Einstellungen (Zahnrad oben
   rechts) → **SMTP & API** → Reiter **API-Keys** → "Neuen API-Key
   generieren" (Typ **v3**). Einen eigenen, erkennbar benannten Key
   anlegen (z. B. "Info-Call-Anmeldung Website") — nicht denselben Key
   wiederverwenden, den evtl. schon ein anderes Plugin nutzt, damit sich
   dieser hier bei Bedarf separat widerrufen lässt.
2. **Ziel-Liste festlegen:** In Brevo unter **Kontakte → Listen** entweder
   eine neue Liste anlegen (z. B. "Info-Call Anmeldungen") oder eine
   bestehende wählen. Die Listen-ID steht in der Listenübersicht und in
   der URL, wenn die Liste geöffnet ist (z. B. `.../lists/123` → ID `123`).
3. **Snippet einspielen:** `wpcode-snippet.php` aus diesem Ordner in
   WPCode als neuen Codeausschnitt anlegen — Typ **PHP-Snippet**,
   Einfügeort **"Run everywhere"** (die REST-Route muss auch auf der
   Vorderseite registriert werden, nicht nur im Adminbereich).
4. **Alle Werte eintragen**, oben in der Datei:
   ```php
   define('ST_BREVO_API_KEY', 'HIER-DEINEN-BREVO-API-KEY-EINTRAGEN');
   define('ST_BREVO_LIST_ID', 0); // HIER DIE LISTEN-ID EINTRAGEN

   define('ST_INFOCALL_MEET_LINK', 'HIER-DEN-FESTEN-GOOGLE-MEET-LINK-EINTRAGEN');
   define('ST_INFOCALL_NOTIFY_EMAIL', 'HIER-DEINE-E-MAIL-EINTRAGEN');
   define('ST_INFOCALL_UHRZEIT', '19:00'); // muss zur im Popup angezeigten Uhrzeit passen
   define('ST_INFOCALL_DAUER_MINUTEN', 60);
   ```
   - `ST_INFOCALL_MEET_LINK`: der feste, wiederkehrende Google-Meet-Link für
     die Gesprächsrunde (laut Projekt-Doku bewusst nicht im Popup selbst
     sichtbar, sondern nur per E-Mail).
   - `ST_INFOCALL_NOTIFY_EMAIL`: wohin die "jemand hat sich angemeldet"-Mail
     geht (deine eigene Adresse).
   - `ST_INFOCALL_UHRZEIT`: muss exakt zu der Uhrzeit passen, die im Popup
     selbst steht (`st-infocall-time` im Footer-Widget) — sonst stimmt die
     Uhrzeit im Kalenderanhang nicht mit der im Popup überein.
5. Snippet aktivieren, speichern.
6. Im Footer-HTML-Widget (Elementor → Theme Builder → Footer) ist der
   Formular-Teil bereits auf diesen Endpunkt umgestellt (siehe
   `database/wordpress-content.sql` als dokumentierter Soll-Stand sowie
   den zugehörigen Commit) — dort muss nur noch exakt derselbe geänderte
   `<script>`-Teil ins echte Elementor-Widget übertragen werden, wie bei
   den vorherigen Info-Call-Änderungen auch.
7. **Testen:** Popup öffnen, mit einer echten (eigenen) E-Mail-Adresse
   anmelden, danach prüfen:
   - in Brevo unter **Kontakte**, ob der neue Kontakt in der gewünschten
     Liste auftaucht;
   - im eigenen Postfach, ob die Bestätigungsmail mit Meet-Link und
     ICS-Anhang ankommt (ICS in Google Calendar/Apple Kalender/Outlook
     öffnen und prüfen, ob Datum + Uhrzeit stimmen);
   - im Postfach von `ST_INFOCALL_NOTIFY_EMAIL`, ob die interne
     Benachrichtigung ankommt.

## Was ankommt

**In Brevo:** E-Mail-Adresse, Vorname (aus dem Namensfeld), Zugehörigkeit
zur gewählten Liste. Termin und Quelle werden nicht als Brevo-Attribut
gespeichert (dafür müssten in Brevo zuerst eigene benutzerdefinierte
Attribute angelegt werden) — sie landen nur im WordPress-Error-Log.

**Per E-Mail an die anmeldende Person:** kurze Bestätigung (Du-Ton, ohne
Marketing-Floskeln) mit dem Google-Meet-Link und einem ICS-Kalenderanhang
für den konkreten Termin (Datum aus dem Popup, Uhrzeit/Dauer aus
`ST_INFOCALL_UHRZEIT`/`ST_INFOCALL_DAUER_MINUTEN`).

**Per E-Mail an `ST_INFOCALL_NOTIFY_EMAIL`:** schlichte interne Notiz mit
Name, E-Mail und Termin der Person, die sich gerade eingetragen hat.

Beide E-Mails werden unabhängig vom Brevo-Ergebnis verschickt — ein
Brevo-Aussetzer verhindert nicht, dass die Person ihre Bestätigung und du
deine Benachrichtigung bekommst.

## Bekannte Fehlerquellen

| Symptom | Ursache | Fix |
|---|---|---|
| Anmeldung im Popup zeigt "Erfolg", aber kein neuer Kontakt in Brevo | `ST_BREVO_API_KEY` oder `ST_BREVO_LIST_ID` noch nicht eingetragen (Platzhalterwert) | WordPress-Error-Log prüfen — Snippet loggt `not_configured`, wenn beide Werte nicht gesetzt sind |
| WordPress-Error-Log zeigt `brevo_error` mit Code 400 | Meist eine falsche/nicht existierende Listen-ID | Listen-ID in Brevo unter Kontakte → Listen gegenprüfen |
| WordPress-Error-Log zeigt `brevo_unreachable` | Kurzzeitiger Netzwerk-/API-Aussetzer bei Brevo | Einmalig erneut versuchen; tritt es wiederholt auf, Brevo-Status-Seite prüfen |
| Route antwortet mit `too_many_attempts` (429) | Mehr als 5 Anmeldungen von derselben IP innerhalb einer Stunde (eingebauter Spam-Schutz) | Normalerweise kein Problem für echte Besucher; bei Bedarf Grenze in `st_infocall_rate_limited()` anpassen |
| Bestätigungsmail kommt an, aber ohne ICS-Anhang | `termin`-Text aus dem Popup ließ sich nicht parsen (z. B. weil gerade "Termin folgt in Kürze" angezeigt wurde, siehe `ST_TERMINE`-Liste im Footer-Widget) | Prüfen, ob `ST_TERMINE` im Widget noch künftige Termine enthält; Fehler steht zusätzlich im Error-Log |
| Interne Benachrichtigung an dich kommt nicht an | `ST_INFOCALL_NOTIFY_EMAIL` noch nicht eingetragen (Platzhalterwert) | Error-Log prüfen, Wert eintragen |
| Uhrzeit im Kalenderanhang stimmt nicht mit dem Popup überein | `ST_INFOCALL_UHRZEIT` wurde nicht mit angepasst, nachdem die Uhrzeit im Popup geändert wurde | Beide Stellen immer gemeinsam ändern (Popup-Text `st-infocall-time` und `ST_INFOCALL_UHRZEIT`) |
