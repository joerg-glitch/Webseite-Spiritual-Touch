# Finanz-Dashboard (Firma + Privat)

Ein lokales HTML-Dashboard für deine Firmen- und Privatfinanzen: sevdesk-Anbindung, Investments mit automatischen Kursen, Budget, Vermögensverlauf und Analysen. Läuft komplett auf deinem Rechner. Es gibt keine Cloud und kein Konto, und deine Daten verlassen den Rechner nicht (außer den Abrufen bei sevdesk und den Kursdiensten).

## Einrichten (einmalig, ca. 5 Minuten)

1. **Ordner auf den Rechner legen:** Den ganzen Ordner `finanz-dashboard/` z. B. nach `Dokumente/Finanz-Dashboard` kopieren (nicht in iCloud/Dropbox, wenn du die Daten dort nicht haben willst).
2. **Python prüfen:** Mac: im Terminal `python3 --version`. Falls nicht vorhanden, fragt macOS beim ersten Start, ob die Entwicklerwerkzeuge installiert werden sollen. Windows: Python von python.org installieren und dabei „Add to PATH“ anhaken.
3. **Starten:** Doppelklick auf
   - Mac: `Finanz-Dashboard starten.command` (beim ersten Mal: Rechtsklick → Öffnen, wegen Gatekeeper)
   - Windows: `Finanz-Dashboard starten.bat`

   Es öffnet sich ein Terminal-Fenster (offen lassen) und der Browser mit `http://localhost:8765`.
4. **Auf den Desktop legen:** Eine Verknüpfung (Mac: Alias, Windows: Verknüpfung) der Start-Datei auf den Desktop ziehen. Im Browser `http://localhost:8765` als Lesezeichen speichern.
5. **sevdesk verbinden:** In sevdesk unter *Einstellungen → Benutzer → dein Benutzer → API-Token* den Token kopieren. Im Dashboard unter **Einstellungen → sevdesk-API-Token** einfügen und auf **Speichern & testen** klicken.
6. **Echte Daten erfassen:** Konten (Privat/Firma), Investments und das Monatsbudget anlegen. Zum Ausprobieren gibt es unter Einstellungen den Button **Demo-Daten laden**.

## Was automatisch läuft

| Bereich | Quelle | Wann |
|---|---|---|
| Rechnungen, Belege, Bankkonten der Firma | sevdesk-API (nur lesend) | beim Öffnen, wenn der letzte Abruf über 4 Stunden alt ist, oder per Klick auf „Aktualisieren“ |
| Kurse von Aktien, ETFs, Fonds, Gold-ETCs, Krypto (z. B. `BTC-EUR`) | Yahoo Finance über das **Symbol** | beim Öffnen, wenn älter als 2 Stunden |
| Exotische Coins | CoinGecko über die **CoinGecko-ID** | dito |
| Fremdwährungen (USD, GBP …) | werden automatisch in Euro umgerechnet | |
| Vermögensverlauf | ein Snapshot pro Tag | bei jedem Öffnen bzw. Speichern |

**Symbol finden:** Beim Anlegen einer Position die ISIN eintragen und auf *Symbol über ISIN/Name suchen* klicken. Für Xetra-Kurse nimmst du die Endung `.DE` (z. B. `EUNL.DE`).

**Manuell bleiben:** Bankkonten privat (Kontostand + Datum; das Dashboard markiert Stände, die älter als 31 Tage sind), Immobilien, Beteiligungen, Rürup/Riester und Ähnliches. Diese Positionen bewertest du mit einem manuellen Kurs.

> Echtes Live-Banking für Privatkonten (PSD2/FinTS) ist bewusst nicht eingebaut: Dafür bräuchte es einen lizenzierten Dienst oder die Speicherung von Bank-Zugangsdaten. Firmenkonten kommen über sevdesk, falls sie dort verbunden sind.

## Was das Dashboard zeigt

- **Übersicht:** Gesamtvermögen netto, Privat und Firma getrennt, Veränderung über 30 Tage und 12 Monate, Verlauf, Aufteilung und eine Hinweis-Liste (überfällige Rechnungen, Lücke in der Steuerrücklage, Notgroschen, Firmen-Liquidität, veraltete Kurse).
- **Firma:** Umsatz, Ausgaben und Ergebnis nach Rechnungsdatum oder Zahlungsdatum (EÜR-Logik), Vorjahresvergleich, USt-Zahllast, Steuerrücklage, offene Forderungen und Verbindlichkeiten, Top-Kunden, Ausgaben nach Buchungskonto, Bankkonten und durchschnittliche Zahlungsdauer.
- **Privat:** Konten, Kredite, Monatsbudget mit Kategorien, Sparquote und Notgroschen in Monaten.
- **Investments:** alle Positionen mit Filter Privat/Firma, G/V, Tagesveränderung, 12-Monats-Sparkline, Allokation, Depotverlauf und Sparpläne.
- **Analyse:** Vermögensprognose mit Zinseszins, Inflation und Zielvermögen, Kennzahlen, Vorjahresvergleich je Monat und ein Was-wäre-wenn-Rechner für die Firma.
- **Beträge verbergen:** ein Klick blendet alle Zahlen aus, z. B. beim Bildschirm-Teilen.

## Updates einspielen (deine Daten bleiben erhalten)

Programm und Daten sind getrennt: `finanz-dashboard.html` und `finanz-bridge.py` sind das Programm, deine Eingaben liegen in `data.json`.

1. Sicherheitshalber unter **Einstellungen → Export (JSON)** eine Sicherung ziehen.
2. Die Bridge beenden (Terminal-Fenster schließen oder Strg+C).
3. Nur die neue `finanz-dashboard.html` (und ggf. `finanz-bridge.py`) in den Ordner kopieren und die alte Datei überschreiben. `data.json` und `backups/` **nicht** anfassen.
4. Neu starten. Neue Felder bekommen Standardwerte, alles Bestehende bleibt unverändert.

Wichtig: Öffne das Dashboard immer über die Start-Datei bzw. `http://localhost:8765`. Ein direkter Doppelklick auf die HTML-Datei arbeitet mit einem separaten Browser-Speicher und zeigt deine Daten aus `data.json` nicht an.

## Investment-Arten

- **Mit Kurs** (ETF, Aktie, Fonds, Anleihe, Krypto, Edelmetall): Stück × Kurs, automatisch über das Kurs-Symbol.
- **Mit Betrag** (P2P-Kredite, Crowdinvesting, Immobilie, Beteiligung, Altersvorsorge): eingezahlter Betrag und aktueller Wert laut Plattform oder Gutachten, dazu „Stand vom“. Bei P2P-Krediten und Crowdinvesting kommen der Zinssatz p.a. und der Betrag im Verzug oder Ausfall dazu. Das Dashboard rechnet daraus die erwarteten Zinsen pro Jahr und warnt, sobald mehr als 10 % im Verzug sind.

## Einzahlungen und tatsächliche Rendite

Bei betragsbasierten Anlagen (P2P-Kredite, Crowdinvesting, Immobilie, Beteiligung, Altersvorsorge) trägst du jede Einzahlung mit Datum ein, Auszahlungen mit Minus. Das Dashboard berechnet daraus die **tatsächliche Rendite p.a.** (interner Zinsfuß/XIRR). Dabei zählt, wann wie viel Geld wie lange angelegt war. Die Rendite erscheint erst ab 30 Tagen Laufzeit, vorher wäre die Hochrechnung aufs Jahr nicht aussagekräftig. Für einen korrekten Wert die Kontostände regelmäßig aktualisieren.

## Regelmäßige Ausgaben (Firma und Privat)

Unter **Firma → Regelmäßige Ausgaben** erfasst du Fixkosten wie Praxismiete, Praxistelefon, Versicherungen, Software, Steuerberater, Kredite und Leasing, mit Intervall, erster Fälligkeit und optionalem Enddatum. Daraus entstehen:
- Fixkosten pro Monat und Jahr, nach Kategorie
- die Fixkosten-Deckung (Ø Umsatz geteilt durch Fixkosten)
- die anstehenden Zahlungen der nächsten 30 Tage und ein Hinweis auf der Übersicht für die nächsten 7 Tage
- bei Krediten die Restschuld, die als Verbindlichkeit ins Nettovermögen eingeht. Den Kredit dann nicht zusätzlich als Konto anlegen.

Diese Liste dient der Planung. Die tatsächlich gebuchten Ausgaben kommen weiterhin aus sevdesk, es wird also nichts doppelt gezählt. Im Bereich Privat funktioniert das Monatsbudget genauso.

## Mehrere Tätigkeiten (z. B. freiberuflich + gewerblich)

Unter **Einstellungen → Tätigkeiten & sevdesk-Konten** legst du jede Tätigkeit mit eigenem sevdesk-Token an, dazu Art (freiberuflich/gewerblich) und optional einen eigenen Rücklage-Satz. Für die gewerbliche Tätigkeit kann der Satz z. B. wegen der Gewerbesteuer höher liegen. Mit **Testen & abrufen** prüfst du den Token und lädst die Daten.

Auf der Seite **Firma** schaltest du zwischen **Gesamt** und den einzelnen Tätigkeiten um:
- **Gesamt:** alle Kennzahlen zusammengerechnet, dazu ein Vergleich der Tätigkeiten (Umsatz, Ausgaben, Ergebnis, Marge, Umsatzanteil, offene Forderungen, Bank, Rücklage) und der Umsatz je Tätigkeit im Monatsverlauf. Offene Rechnungen und Bankkonten zeigen, zu welcher Tätigkeit sie gehören.
- **Einzelne Tätigkeit:** nur deren Zahlen, Fixkosten und Konten.

Regelmäßige Ausgaben und manuelle Firmenkonten ordnest du einer Tätigkeit zu oder lässt sie „gemeinsam“, z. B. den Steuerberater oder das Rücklagenkonto.

Steuerlich rechnet das Dashboard so:
- **Steuerrücklage gesamt:** Gewinne und Verluste der Tätigkeiten werden verrechnet, weil die Einkommensteuer gemeinsam berechnet wird. Jede Tätigkeit nutzt dabei ihren eigenen Satz.
- **Umsatzsteuer und Kleinunternehmer-Regel:** Diese Einstellung gilt für alle Tätigkeiten zusammen. Im Umsatzsteuerrecht bilden alle Tätigkeiten eines Unternehmers ein Unternehmen.

**Update:** Für mehrere Konten brauchst du die neue `finanz-bridge.py` (Version 1.1), also beide Dateien ersetzen. Ein vorhandenes einzelnes sevdesk-Konto wird automatisch zur ersten Tätigkeit, Token und Daten bleiben erhalten.

## Daten und Sicherheit

- Deine Daten liegen in `data.json` im Ordner. Die Bridge legt zusätzlich **jeden Tag ein Backup** in `backups/` an und behält die letzten 60.
- Die sevdesk-Tokens liegen nur lokal in `data.json`. Der JSON-Export lässt sie weg. Alternativ setzt du den Token der ersten Tätigkeit als Umgebungsvariable `SEVDESK_TOKEN`.
- Die Bridge lauscht nur auf `127.0.0.1` und lehnt Anfragen fremder Webseiten ab. sevdesk wird **ausschließlich lesend** angesprochen.
- `data.json` und `backups/` stehen in `.gitignore` und landen nie im Repository.
- **Ohne Bridge** (Doppelklick auf die HTML-Datei) funktioniert alles Manuelle, gespeichert wird dann aber nur im Browser. In diesem Fall regelmäßig unter Einstellungen exportieren.

## Hinweise zu den Zahlen

- Die Steuerrücklage ist eine Faustregel: der eingestellte Prozentsatz vom Gewinn plus die USt des laufenden Quartals. Sie ersetzt keine Steuerberatung.
- „Firma netto“ = Bank + Firmen-Investments + offene Forderungen − offene Verbindlichkeiten − Darlehen, jeweils vor Steuern.
- sevdesk-Status: Rechnungsentwürfe (100) zählen nicht mit, offen = 200, teilbezahlt = 750, bezahlt = 1000. Belege mit „C“ zählen als Einnahme, Belege mit „D“ als Ausgabe.

## Dateien

| Datei | Zweck |
|---|---|
| `finanz-dashboard.html` | das Dashboard selbst, eine Datei ohne externe Abhängigkeiten |
| `finanz-bridge.py` | lokaler Helfer: speichert Daten, ruft sevdesk und Kurse ab (nur Python-Standardbibliothek) |
| `Finanz-Dashboard starten.command` / `.bat` | Start per Doppelklick (Mac / Windows) |
