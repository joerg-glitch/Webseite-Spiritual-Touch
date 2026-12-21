# Umzug spiritual-touch.de: Strato → All-Inkl

## Erledigt (14.12.2026)
- Domain per AuthCode zu All-Inkl umgezogen
- DNS im KAS komplett eingetragen (16 Einträge, siehe `DNS-EINTRAEGE.md`)
- Mail-Test: SPF, DKIM, DMARC = pass (Outlook, SCL 1)
- WordPress per UpdraftPlus wiederhergestellt (Backup 14.12.2026 20:45), PHP 8.4
- Let's Encrypt aktiv (spiritual-touch.de + *.spiritual-touch.de), Permalinks + Elementor neu generiert
- Amelia-Buchung und Weiterleitung getestet

## Offen
- [x] KAS → SSL erzwingen = Ja (HSTS erst nach 1–2 Wochen)
- [x] UpdraftPlus: täglicher Zeitplan + Google Drive prüfen/neu verbinden, Testlauf
- [x] KAS → Cronjob `https://spiritual-touch.de/wp-cron.php` alle 15 Min.
- [ ] Hochgeladene Backup-Dateien in `wp-content/updraft/` auf dem Server löschen
- [ ] Amelia: Buchungen zwischen 14.12. 20:45 und Transfer-Ende prüfen/nachtragen
- [x] AVV mit All-Inkl (MembersArea) abschließen
- [ ] Datenschutzerklärung: Hoster Strato → ALL-INKL.COM (+ später Cloudflare)
- [ ] Strato-Webspace nach 1–2 stabilen Wochen auslaufen lassen

## Cloudflare (nächste Woche)
Zone bei Cloudflare angelegt, **Nameserver noch NICHT umgestellt**.
- [x] `brevo1._domainkey`, `brevo2._domainkey`, `*` auf **DNS only** stellen
- [x] TXT `google._domainkey` ergänzen (Wert in `DNS-EINTRAEGE.md`)
- [x] CNAME `hcy3dc7etpto` → `gv-m2uvpj5vhbxdnw.dv.googlehosted.com` (DNS only) ergänzen
- [ ] optional TXT `kas202612101159._domainkey` (Wert aus KAS)
- [x] MX-Prioritäten prüfen (1 / 5)
- [x] SSL/TLS-Modus **Full (strict)**, Rocket Loader aus
- [x] DNSSEC geprüft (21.12.2026): aus, kein DS-Eintrag
- [ ] Nameserver bei All-Inkl auf Cloudflare umstellen
- [ ] Speed (Brotli, Early Hints, ggf. APO) + Schutz (WAF, Rate-Limit `wp-login.php`)
- [ ] Danach testen: Mail-Header, Amelia, Google-Kalender-Sync, Apps-Script-Abläufe
- [ ] Datenschutzerklärung um Cloudflare ergänzen

## Rettungsnetz
Nameserver vor Cloudflare (zum Zurückstellen): `ns5.kasserver.com`, `ns6.kasserver.com`
Strato: A `81.169.145.95`, AAAA `2a01:238:20a:202:1095::` (bis Vertragsende)
