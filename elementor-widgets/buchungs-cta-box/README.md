# Buchungs-CTA-Box (Footer-Widget)

Verifizierter Live-Stand (bestätigt 23.12.2026) der dauerhaft sichtbaren
CTA-Box unten rechts, eingebaut als einzelnes HTML-Widget im Elementor
Theme Builder → Footer-Template → unterstes HTML-Widget. Erscheint
site-weit (Bedingung „Gesamte Website"), inklusive Praxis-, Institut- und
Seminarseiten mit jeweils eigener Spalten-/Trigger-Logik.

Enthält:
- Die zweispaltige CTA-Box selbst ("Du bist bereit" / "Noch unsicher?")
- Amelia-Buchungs-Popups fürs "Kostenlose Vorgespräch" (Service 12 für
  Praxis-Seiten, Service 41 — nur Jörg — für Institut-Seiten)
- Das "Offene Gesprächsrunde"-Popup inkl. Cloudflare Turnstile,
  Honeypot-Feld und Anbindung an die serverseitige Terminquelle (siehe
  `wordpress/infocall-brevo-signup/` für das zugehörige PHP-Backend)
- `/institut`-Pfaderkennung und `ST_SEMINAR_PAGES`-Logik für
  seitenspezifische Buchungsziele

Ausführliche Historie, Design-Entscheidungen und Logbuch stehen im
Notion-Projekt "Buchungs-CTA-Box (Footer-Widget) — Ablösung der Popups
(Juli 2026)". Dieser Ordner hier ist der **technische Code-Snapshot**,
damit der tatsächliche Live-Stand auch in Git nachvollziehbar ist (die
große `database/wordpress-content.sql`-Backup-Datei wird aus Risikogründen
nicht mehr für diesen Block von Hand mitgepflegt — hier und in der
`wordpress/infocall-brevo-signup/README.md` steht der verlässliche
Soll/Ist-Stand).

## Einbau / Änderung

Im Elementor-Footer-HTML-Widget den kompletten Inhalt markieren (Strg+A)
und durch den Inhalt von [`buchungs-cta-box.html`](./buchungs-cta-box.html)
ersetzen. Danach speichern, veröffentlichen, harter Reload (Strg+F5).

## Abhängigkeiten / wo was gepflegt wird

| Was | Wo |
| --- | --- |
| Nächster Termin "Offene Gesprächsrunde" | **Nicht hier** — `ST_INFOCALL_NEXT_DATE` im WPCode-PHP-Snippet, siehe `wordpress/infocall-brevo-signup/README.md` |
| Cloudflare Turnstile Site-Key | `data-sitekey="..."` im `<div class="cf-turnstile" id="st-turnstile-widget">` unten in diesem HTML |
| Cloudflare Turnstile Secret-Key | Nicht hier, nur im PHP-Snippet (`ST_INFOCALL_TURNSTILE_SECRET_KEY`) |
| Amelia-Service-IDs (Vorgespräch) | Die beiden `[ameliabooking service=...]`-Shortcodes ganz oben |
| Neue Seminarseite hinzufügen | `ST_SEMINAR_PAGES`-Objekt im `<script>`-Teil |

## Bekannte Stolperfalle: Cloudflare Turnstile in einem anfangs verstecktem Popup

Das Script lädt mit `?render=explicit` und wird **nicht** automatisch
gerendert — stattdessen rendert `stOpenInfoCall()` das Widget erst beim
ersten Öffnen des Popups (`turnstile.render('#st-turnstile-widget')`,
danach nur noch `turnstile.reset()`). Grund: Würde Turnstile versuchen,
sich selbst zu rendern, während der Container noch `display:none` ist
(weil das Popup ja erst nach Klick sichtbar wird), wirft es einen stillen
`NaN`-Fehler und zeigt gar nichts an — kein Fehlertext im UI, nur ein Fehler
tief in Turnstiles eigenem minifiziertem Code (sichtbar erst nach Umstellen
der Browser-Konsole auf den `top`-Frame-Kontext). Falls das Kästchen
irgendwann wieder verschwindet: zuerst prüfen, ob `id="st-turnstile-widget"`
am `.cf-turnstile`-Div noch vorhanden ist (der Selektor in `stOpenInfoCall()`
braucht genau diese ID) und ob der Site-Key noch korrekt ist.
