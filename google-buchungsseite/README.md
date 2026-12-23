# Google-Buchungsseite (WPForms + Google-Kalender-Vorgespräch)

Eigenständige Elementor-Seite als Ziel für den **„Online buchen"-Button im
Google Business Profil**. Kein Amelia mehr – stattdessen:

1. **Kostenloses Vorgespräch** → hervorgehobene Karte mit Button zur
   Google-Kalender-Terminseite (`https://calendar.app.google/nED4UYLqaaF9cC2J8`,
   öffnet in neuem Tab).
2. **Terminanfrage** → das WPForms-Buchungsformular (Formular-ID `19228`, dasselbe wie
   auf [/buchungsformular/](https://spiritual-touch.de/buchungsformular/)) direkt
   auf der Seite, in einer weißen Karte.

Aufbau analog zur [WhatsApp-Vorschaltseite](../whatsapp-vorschaltseite/):
Elementor-Canvas-Seite ohne Header/Footer.

```
┌────────────────────────────────────┐
│ HTML-Widget: seiten-kopf.html       │  Marke, Überschrift, Adresse (+ alles CSS fürs Formular)
│ HTML-Widget: seiten-einstieg.html   │  Vorgespräch-Karte + Überschrift „Termin anfragen"
│ Shortcode-Widget                    │  [wpforms id="19228"]  (weiße Karte)
│ HTML-Widget: seiten-fuss.html       │  WhatsApp/Anrufen, Preise, FAQ, Impressum
└────────────────────────────────────┘
```

## Aktualisieren der bestehenden Seite „online-buchen"

1. Elementor → Templates → Template importieren → `elementor-template.json`
   hochladen („Google Buchungsseite (WPForms)").
2. Seite **online-buchen** mit Elementor öffnen, den bisherigen Inhalt
   (Kopf, Kategorie-Karten, Amelia-Shortcode, Fuß) **löschen**.
3. Ordner-Symbol → „Meine Templates" → das neue Template **einfügen**.
4. **Aktualisieren**, danach Cache leeren (Cache-Plugin, ggf. Elementor →
   Werkzeuge → CSS neu generieren).

## Von Hand bauen (falls der Import nicht klappt)

Seitenlayout **Elementor Canvas**, ein Container (Spalte) mit:

1. **HTML-Widget** → `seiten-kopf.html`
2. **HTML-Widget** → `seiten-einstieg.html`
3. **Shortcode-Widget** → `[wpforms id="19228"]`, unter *Erweitert → CSS-Klassen*: `stg-w stg-form`
4. **HTML-Widget** → `seiten-fuss.html`

Bei den HTML-Widgets unter *Erweitert → CSS-Klassen*: `stg-w`.

## Prüfen

- **Probeanfrage absenden:** Kommt die Mail bei euch an? Stimmt die Bestätigung
  nach dem Absenden? Die Seite ist `noindex`-Ziel, das Formular ist aber live.
- **Datums-/Uhrzeitfelder** („1. Terminwunsch", „alternativer Terminwunsch") und
  die **Zahlungs-Auswahlfelder** auf Handy und Desktop einmal durchklicken –
  das Styling hier ist bewusst zurückhaltend (Felder, Radiobuttons, Absenden-Button),
  Datepicker und Zahlungsfelder bringt WPForms selbst mit.
- **Vorgespräch-Button:** öffnet die Google-Terminseite? (Gerade nach Änderungen
  am Termin-Zeitplan in Google Kalender kurz prüfen.)
- **Suchmaschinen:** in Yoast SEO → Erweitert „Suchmaschinen erlauben, diese
  Seite anzuzeigen" auf **Nein** (noindex), damit es keine zweite Buchungs-URL in
  der Google-Suche gibt.
- **TranslatePress:** der schwebende Sprachumschalter erscheint auch auf
  Canvas-Seiten. Falls er stört:
  `.trp-language-switcher, .trp-floating-switcher{display:none!important}`
  in den `<style>`-Block von `seiten-kopf.html` einfügen.
- **Cache / „JavaScript verzögern":** Falls Datumsfelder oder Absenden nicht
  reagieren, die Seite vom JS-Verzögern/-Kombinieren im Cache-Plugin ausnehmen.

## Im Google Business Profil eintragen

Terminlink im Profil (Bereich „Termine"/„Buchung"):
`https://spiritual-touch.de/online-buchen/?utm_source=google&utm_medium=organic&utm_campaign=gbp-buchen`

Auswertung in Google Analytics 4: *Berichte → Akquisition → Traffic-Akquisition*,
Dimension **„Sitzung – Kampagne"** → `gbp-buchen`. Beachte: Die Anfragen selbst
siehst du in WPForms (Einträge) – das Feld „Wie hast Du uns gefunden?" im Formular
hilft, Google-Anfragen zusätzlich von Hand zuzuordnen.

## Anpassen

- **Texte/Farben:** in `seiten-kopf.html`, `seiten-einstieg.html` bzw. `seiten-fuss.html`
  ändern, dann `python3 build_template.py` → neue `elementor-template.json`.
- **Farben** entsprechen dem Elementor-Kit: Text `#2E2A28`/`#4A4442`, Gold `#C8B178`
  (wie `st-btn-primary`), Hintergrund `#F7F1EA`; Schrift Playfair Display.
- **Anderer Vorgespräch-Link:** in `seiten-einstieg.html` die URL beim Button
  „Vorgespräch-Termin wählen" ersetzen.
- **Anderes Formular:** Formular-ID in `build_template.py` (`[wpforms id="…"]`) ändern.
