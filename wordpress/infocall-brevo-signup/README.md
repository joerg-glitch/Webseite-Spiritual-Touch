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
3. **Datums-Attribut anlegen** (Grundlage für automatische Reminder-/
   Aftercare-Mails, siehe Abschnitt "Reminder & Aftercare automatisieren"
   unten): In Brevo unter **Kontakte → Attribute → Attribut hinzufügen**
   ein neues Attribut vom **Typ "Datum"** anlegen, Name exakt
   `NAECHSTE_GESPRAECHSRUNDE` (muss zu `ST_BREVO_DATE_ATTRIBUTE` im Code
   passen). Ohne dieses Attribut nimmt Brevo das gesendete Datum
   stillschweigend nicht an.
4. **Snippet einspielen:** `wpcode-snippet.php` aus diesem Ordner in
   WPCode als neuen Codeausschnitt anlegen — Typ **PHP-Snippet**,
   Einfügeort **"Run everywhere"** (die REST-Route muss auch auf der
   Vorderseite registriert werden, nicht nur im Adminbereich).
5. **Alle Werte eintragen**, oben in der Datei:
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
6. Snippet aktivieren, speichern.
7. Im Footer-HTML-Widget (Elementor → Theme Builder → Footer) ist der
   Formular-Teil bereits auf diesen Endpunkt umgestellt (siehe
   `database/wordpress-content.sql` als dokumentierter Soll-Stand sowie
   den zugehörigen Commit) — dort muss nur noch exakt derselbe geänderte
   `<script>`-Teil ins echte Elementor-Widget übertragen werden, wie bei
   den vorherigen Info-Call-Änderungen auch.
8. **Testen:** Popup öffnen, mit einer echten (eigenen) E-Mail-Adresse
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
zur gewählten Liste, sowie — sofern der Termin-Text aus dem Popup sich
parsen ließ — das Datum der Gesprächsrunde im Attribut
`NAECHSTE_GESPRAECHSRUNDE` (Schritt 3 oben). Die Quelle
(`spiritual-touch.de`) wird nicht als Brevo-Attribut gespeichert, landet
aber im WordPress-Error-Log.

**Per E-Mail an die anmeldende Person:** kurze Bestätigung (Du-Ton, ohne
Marketing-Floskeln) mit dem Google-Meet-Link und einem ICS-Kalenderanhang
für den konkreten Termin (Datum aus dem Popup, Uhrzeit/Dauer aus
`ST_INFOCALL_UHRZEIT`/`ST_INFOCALL_DAUER_MINUTEN`).

**Per E-Mail an `ST_INFOCALL_NOTIFY_EMAIL`:** schlichte interne Notiz mit
Name, E-Mail und Termin der Person, die sich gerade eingetragen hat.

Beide E-Mails werden unabhängig vom Brevo-Ergebnis verschickt — ein
Brevo-Aussetzer verhindert nicht, dass die Person ihre Bestätigung und du
deine Benachrichtigung bekommst.

## Reminder & Aftercare automatisieren (Brevo-Automation)

Das `NAECHSTE_GESPRAECHSRUNDE`-Attribut ist die Grundlage, damit Brevo
selbst automatisch einen Reminder einen Tag vorher und eine Aftercare-Mail
einen Tag danach verschickt — ganz ohne weiteren Code, nur Einrichtung in
Brevo unter **Automationen**:

1. **Neue Automation anlegen** → als Trigger **"Kontaktattribut"** /
   "Date-based" wählen, Attribut `NAECHSTE_GESPRAECHSRUNDE`, Zeitpunkt
   **"1 Tag vorher"**. Als Aktion eine E-Mail verschicken (Reminder-Text
   + Meet-Link nochmal nennen).
2. **Zweite Automation** genauso, aber Zeitpunkt **"1 Tag danach"** für die
   Aftercare-Mail.
3. Wichtig: In den Workflow-Einstellungen **"Kontakte dürfen den Workflow
   mehrfach durchlaufen"** (re-entry) aktivieren — sonst bekommt jemand,
   der sich für einen späteren Monat erneut einträgt (Attribut ändert sich
   dann auf ein neues Datum), keinen zweiten Reminder mehr.

Damit das für **alle** Anmeldewege funktioniert (Website, Facebook,
Ticket Tailor, JoyClub), muss jeder Weg denselben Kontakt mit demselben
Datum in dieselbe Brevo-Liste schreiben:

- **Website:** passiert bereits automatisch über dieses Snippet.
- **Ticket Tailor:** die "Offene Gesprächsrunde online"-Reihe
  (`es_2477302`, kostenloses Ticket "Anmeldung") lässt sich per Zapier an
  Brevo anbinden (Trigger "New Order" in Ticket Tailor → Aktion
  "Create/Update Contact" in Brevo, Datum aus dem jeweiligen
  Event-Vorkommen mappen). Separates Vorhaben, noch nicht eingerichtet.
- **Facebook / JoyClub:** dort gibt es keine automatisierbare Schnittstelle
  für Teilnahmelisten mit E-Mail-Adresse. Praktikabelste Lösung: dort nur
  bewerben und zur echten Anmeldung (Website-Link oder Ticket-Tailor-Link)
  verlinken, statt eine eigene Anmeldefunktion der jeweiligen Plattform zu
  nutzen — sonst bleiben diese Anmeldungen zwangsläufig Handarbeit.

## Bekannte Fehlerquellen

| Symptom | Ursache | Fix |
|---|---|---|
| Anmeldung im Popup zeigt "Erfolg", aber kein neuer Kontakt in Brevo | `ST_BREVO_API_KEY` oder `ST_BREVO_LIST_ID` noch nicht eingetragen (Platzhalterwert) | WordPress-Error-Log prüfen — Snippet loggt `not_configured`, wenn beide Werte nicht gesetzt sind |
| WordPress-Error-Log zeigt `brevo_error` mit Code 400 | Meist eine falsche/nicht existierende Listen-ID | Listen-ID in Brevo unter Kontakte → Listen gegenprüfen |
| WordPress-Error-Log zeigt `brevo_unreachable` | Kurzzeitiger Netzwerk-/API-Aussetzer bei Brevo | Einmalig erneut versuchen; tritt es wiederholt auf, Brevo-Status-Seite prüfen |
| Route antwortet mit `too_many_attempts` (429) | Mehr als 5 Anmeldungen von derselben IP innerhalb einer Stunde (eingebauter Spam-Schutz) | Normalerweise kein Problem für echte Besucher; bei Bedarf Grenze in `st_infocall_rate_limited()` anpassen |
| Bestätigungsmail kommt an, aber ohne ICS-Anhang | `termin`-Text aus dem Popup ließ sich nicht parsen (z. B. weil gerade "Termin folgt in Kürze" angezeigt wurde, siehe `ST_TERMINE`-Liste im Footer-Widget) | Prüfen, ob `ST_TERMINE` im Widget noch künftige Termine enthält; Fehler steht zusätzlich im Error-Log |
| Interne Benachrichtigung an dich kommt nicht an | `ST_INFOCALL_NOTIFY_EMAIL` noch nicht eingetragen (Platzhalterwert) | Error-Log prüfen, Wert eintragen |
| Uhrzeit im Kalenderanhang stimmt nicht mit dem Popup überein | `ST_INFOCALL_UHRZEIT` wurde nicht mit angepasst, nachdem die Uhrzeit im Popup geändert wurde | **Seit 23.12.2026 erledigt sich das von selbst** (siehe Abschnitt unten) — die Uhrzeit im Popup kommt jetzt live vom Server, nicht mehr aus einem separat gepflegten Text |

---

## Spam-Vorfall 23.12.2026: Turnstile, Honeypot & zentrale Terminquelle

**Was passiert war:** Über Nacht kamen 31 automatisierte Spam-Anmeldungen rein.
Die Bestätigungsmails (inkl. echtem Meet-Link) wurden trotzdem verschickt,
weil (a) es keinen wirksamen Spam-Schutz gab (nur eine lockere IP-Rate-
Begrenzung) und (b) der Termin bis dahin NUR im Browser-JS stand
(`ST_TERMINE`-Liste im Footer-Widget) — war die Liste leer/veraltet (wie
genau zum Vorfallszeitpunkt), zeigte das Popup zwar "Termin folgt in
Kürze", der Server verschickte aber trotzdem den vollständigen Meet-Link,
weil er dem vom Browser mitgeschickten Text blind vertraute.

**Fix, in zwei Teilen:**

1. **Zentrale Terminquelle.** Der Termin steht jetzt ausschließlich in
   `ST_INFOCALL_NEXT_DATE` im PHP-Snippet (`wpcode-snippet.php`). Die
   Website holt sich Datum + Uhrzeit über eine neue, rein lesende Route
   (`GET /wp-json/st/v1/infocall-next-termin`) — dieselbe Quelle, die auch
   die Bestätigungsmail und den ICS-Anhang befüllt. Ist dort kein gültiger
   künftiger Termin eingetragen, meldet die Route `available: false`, das
   Popup zeigt "Termin folgt" und blendet das Formular aus — UND der
   POST-Handler lehnt jede Anmeldung mit einem Fehler ab (kein Brevo-
   Eintrag, keine Mail). Es gibt keine automatische Terminberechnung mehr
   und keine Liste mit mehreren Terminen zum Durchrotieren — bewusst so,
   damit nie ein Termin "erfunden" werden kann.
2. **Cloudflare Turnstile + Honeypot.** Serverseitig geprüftes
   Turnstile-Token (Secret bleibt nur im PHP) plus ein verstecktes
   Honeypot-Feld (`nachricht_zusatz`) im Formular. Beides greift auch bei
   direkten Requests an die REST-Route ohne Browser — nicht nur
   clientseitig. Rate-Limit zusätzlich von 5/Stunde auf 3/Stunde verschärft.

### Neu einzurichten (einmalig)

1. **Cloudflare Turnstile anlegen:** Cloudflare-Dashboard (falls die Domain
   noch nicht dort liegt: kostenloses Konto reicht, Turnstile braucht
   keinen aktiven DNS-Proxy) → **Turnstile** → **Add Widget** → Domain
   `spiritual-touch.de` eintragen, Widget-Typ **"Managed"**. Liefert einen
   **Site Key** (öffentlich, darf ins Frontend) und einen **Secret Key**
   (bleibt nur im PHP-Snippet).
2. In `wpcode-snippet.php` eintragen:
   ```php
   define('ST_INFOCALL_TURNSTILE_SITE_KEY', 'DEIN-SITE-KEY');
   define('ST_INFOCALL_TURNSTILE_SECRET_KEY', 'DEIN-SECRET-KEY');
   ```
3. Den Site Key zusätzlich im Footer-HTML-Widget eintragen (siehe
   `data-sitekey="..."` im Block unten — exakt derselbe Wert wie oben,
   nur der Site Key, NIEMALS der Secret Key gehört ins HTML-Widget).
4. `ST_INFOCALL_NEXT_DATE` auf `'2027-01-14'` gesetzt (nächster Termin,
   14.01.2027, 19:00–20:30 Uhr) — ist bereits im Code-Stand unten enthalten.

### Vollständiger Ersatz-Block fürs Footer-HTML-Widget

Ersetzt den kompletten Info-Call-Teil (Popup-HTML von `<!-- Info-Call
Pop-up -->` bis zum schließenden `</div>` des Overlays, PLUS den
JavaScript-Teil von `document.addEventListener('DOMContentLoaded', ...)`
für `st-infocall-date`/das Formular — die `/institut`-Pfaderkennung und
`ST_SEMINAR_PAGES` darunter NICHT anfassen, die bleiben wie sie sind).

**HTML (ersetzt den Popup-Block):**
```html
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit" async defer></script>

<!-- Info-Call Pop-up -->
<div class="st-infocall-overlay" id="st-infocall-overlay" onclick="if(event.target===this) stCloseInfoCall()">
  <div class="st-infocall-modal">
    <button class="st-infocall-close" onclick="stCloseInfoCall()">✕</button>
    <p class="st-infocall-label">Online · Einmal im Monat</p>
    <h3 class="st-infocall-title">Offene Gesprächsrunde</h3>
    <p class="st-infocall-date" id="st-infocall-date">Lädt...</p>
    <p class="st-infocall-time" id="st-infocall-time"></p>
    <div class="st-infocall-divider"></div>
    <p class="st-infocall-text">Ein offener Austausch rund um Körperarbeit, Tantramassage und alles, was dich bewegt oder unsicher macht — mit wechselnden Themen. Neue Gesichter sind jederzeit willkommen.</p>

    <div id="st-infocall-form-wrap">
      <form id="st-infocall-form">
        <input class="st-infocall-field" type="text" name="name" placeholder="Dein Name" required>
        <input class="st-infocall-field" type="email" name="email" placeholder="Deine E-Mail" required>
        <div class="st-infocall-hp" aria-hidden="true">
          <label for="st-infocall-nachricht-zusatz">Nachricht (bitte leer lassen)</label>
          <input type="text" id="st-infocall-nachricht-zusatz" name="nachricht_zusatz" tabindex="-1" autocomplete="off">
        </div>
        <div class="cf-turnstile" id="st-turnstile-widget" data-sitekey="DEIN-SITE-KEY" style="margin-bottom:10px;"></div>
        <button class="st-infocall-submit" type="submit">Ich bin dabei</button>
      </form>
      <p class="st-infocall-unavailable" id="st-infocall-unavailable" style="display:none;">Der nächste Termin steht gerade noch nicht fest — schreib uns gern eine Nachricht, wir melden uns, sobald ein neuer Termin feststeht.</p>
    </div>

    <div class="st-infocall-success" id="st-infocall-success">
      <p class="st-infocall-success-title">Schön, dass du dabei bist.</p>
      <p class="st-infocall-success-text">Den Meet-Link bekommst du rechtzeitig vor dem Termin per E-Mail.</p>
    </div>
  </div>
</div>
```
Wichtig: `data-sitekey="DEIN-SITE-KEY"` durch den echten Turnstile-Site-Key
ersetzen (Schritt 1 oben).

**Korrektur 23.12.2026 (nach erstem Live-Test nötig):** Das Script lädt jetzt
mit `?render=explicit` statt sich automatisch selbst zu rendern. Grund: Das
Popup ist bis zum Öffnen `display:none`, und Turnstile wirft beim Versuch,
sich in einem unsichtbaren Container zu rendern, einen `NaN`-Fehler (bekanntes
Cloudflare-Verhalten). Mit `render=explicit` rendert sich Turnstile NICHT
mehr von selbst — das übernimmt jetzt `stOpenInfoCall()` unten, und zwar
genau in dem Moment, in dem das Popup sichtbar wird. Diese Funktion muss
daher mit ersetzt werden (sie liegt an einer anderen Stelle im Widget als
der Popup-Block oben, meist direkt über `stCloseInfoCall()`):

```javascript
var stTurnstileWidgetId = null;
function stOpenInfoCall(){
  var el = document.getElementById('st-infocall-overlay');
  if (el) {
    if (el.parentNode !== document.body) { document.body.appendChild(el); }
    el.classList.add('st-open');
    document.body.style.overflow = 'hidden';
    if (typeof turnstile !== 'undefined') {
      if (stTurnstileWidgetId === null) {
        stTurnstileWidgetId = turnstile.render('#st-turnstile-widget');
      } else {
        turnstile.reset(stTurnstileWidgetId);
      }
    }
  }
}
```
`stCloseInfoCall()` bleibt unverändert.

**CSS (nur ergänzen, Rest der `.st-infocall-*`-Regeln bleibt unverändert):**
```css
.st-infocall-hp{
  position:absolute !important; left:-9999px !important; top:-9999px !important;
  width:1px !important; height:1px !important; overflow:hidden !important;
}
.st-infocall-unavailable{
  font-size:14px !important; color:#4A3F38 !important; line-height:1.5 !important;
}
```

**JavaScript (ersetzt den kompletten Block von `document.addEventListener('DOMContentLoaded', function(){` bis zum Ende des Submit-Handlers — die `/institut`-Pfaderkennung und `ST_SEMINAR_PAGES` danach bleiben unverändert):**
```javascript
document.addEventListener('DOMContentLoaded', function(){
  var dateEl = document.getElementById('st-infocall-date');
  var timeEl = document.getElementById('st-infocall-time');
  var formWrap = document.getElementById('st-infocall-form-wrap');
  var unavailableEl = document.getElementById('st-infocall-unavailable');

  function stRenderTermin(data){
    if (data && data.available) {
      dateEl.textContent = data.display;
      timeEl.textContent = data.time_range + ' · Online via Google Meet';
      document.getElementById('st-infocall-form').style.display = '';
      if (unavailableEl) unavailableEl.style.display = 'none';
    } else {
      dateEl.textContent = 'Termin folgt';
      timeEl.textContent = 'Online via Google Meet';
      document.getElementById('st-infocall-form').style.display = 'none';
      if (unavailableEl) unavailableEl.style.display = 'block';
    }
  }

  if (dateEl) {
    fetch('https://spiritual-touch.de/wp-json/st/v1/infocall-next-termin')
      .then(function(r){ return r.json(); })
      .then(stRenderTermin)
      .catch(function(){ stRenderTermin(null); });
  }

  var infocallForm = document.getElementById('st-infocall-form');
  if (infocallForm) {
    infocallForm.addEventListener('submit', function(e){
      e.preventDefault();
      var turnstileToken = (typeof turnstile !== 'undefined' && stTurnstileWidgetId !== null)
        ? turnstile.getResponse(stTurnstileWidgetId) : '';
      if (!turnstileToken) {
        alert('Bitte bestätige kurz die Sicherheitsabfrage, bevor du dich anmeldest.');
        return;
      }
      var daten = {
        name: this.name.value,
        email: this.email.value,
        nachricht_zusatz: this.nachricht_zusatz.value,
        turnstileToken: turnstileToken
      };
      fetch('https://spiritual-touch.de/wp-json/st/v1/infocall-signup', {
        method:'POST', headers:{ 'Content-Type':'application/json' }, body:JSON.stringify(daten)
      }).then(function(r){
        if (r.status === 200) {
          document.getElementById('st-infocall-form-wrap').style.display = 'none';
          document.getElementById('st-infocall-success').style.display = 'block';
        } else {
          alert('Die Anmeldung hat leider nicht geklappt. Bitte versuch es gleich noch einmal oder schreib uns direkt.');
          if (typeof turnstile !== 'undefined' && stTurnstileWidgetId !== null) { turnstile.reset(stTurnstileWidgetId); }
        }
      }).catch(function(){
        alert('Die Anmeldung hat leider nicht geklappt. Bitte versuch es gleich noch einmal oder schreib uns direkt.');
      });
    });
  }
});
```

### Monatliche Pflege (neue Routine ab jetzt)

Ein neuer Termin wird ab jetzt **nur noch an einer Stelle** eingetragen:
`ST_INFOCALL_NEXT_DATE` im WPCode-Snippet (Format `'YYYY-MM-DD'`). Danach
Snippet speichern — fertig. Kein Eintrag mehr im Elementor-Footer-Widget
nötig (das war die alte `ST_TERMINE`-Liste, die mit diesem Fix entfällt).
Ist gerade kein neuer Termin bekannt: `ST_INFOCALL_NEXT_DATE` auf `''`
(leerer String) setzen — Website zeigt dann "Termin folgt", und niemand
kann sich für einen nicht-existierenden Termin anmelden.
