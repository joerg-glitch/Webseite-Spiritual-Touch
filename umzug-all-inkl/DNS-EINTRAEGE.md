# DNS-Einträge spiritual-touch.de (Stand bei Strato, 10.12.2026)

Diese Einträge müssen nach dem Umzug bei All-Inkl (KAS → Tools → DNS-Einstellungen) wieder angelegt werden.
Angelegt werden sie **sofort**, nachdem die Domain umgezogen ist (oder schon vorher, falls KAS das erlaubt).

> ⚠️ **Aus Screenshots abgeschrieben.** Bei langen Codes können `l` / `I` / `1` und `0` / `O` verwechselt sein.
> Die lange Schlüssel (DKIM) also **nicht von hier abtippen**, sondern direkt aus der Quelle kopieren (siehe Hinweise).
> Kurze Werte (MX, SPF, DMARC, CNAMEs) sind unkritisch.

---

## 1. MX: Mail läuft über Google Workspace

| Hostname | Priorität bei Strato | Wert bei All-Inkl |
|---|---|---|
| `aspmx.l.google.com.` | hoch | 1 |
| `alt1.aspmx.l.google.com.` | niedrig | 5 |

- Backup-Mailserver: **deaktiviert**
- **Wichtig bei All-Inkl:** Den MX-Eintrag, den All-Inkl automatisch für den eigenen Mailserver anlegt, **löschen bzw. ersetzen**.
- Optional (Google-Empfehlung heute): statt der zwei Einträge nur ein MX `smtp.google.com.` mit Priorität 1.

## 2. TXT-Einträge (Präfix leer = Hauptdomain)

| Präfix | Wert | Wofür |
|---|---|---|
| *(leer)* | `v=spf1 include:_spf.google.com ~all` | SPF (Google Workspace) |
| `_dmarc` | `v=DMARC1; p=none; rua=mailto:dmarc@spiritual-touch.de; ruf=mailto:dmarc@spiritual-touch.de; fo=1; pct=100; adkim=s; aspf=s` | DMARC |
| *(leer)* | `brevo-code:cb53f0a8a6184366de3d3f0da42c3819` | Brevo-Domain-Bestätigung |
| *(leer)* | `brevo-code:b6b2db723ec6e97eb09ddfb980fd6c47` | Brevo-Domain-Bestätigung |
| *(leer)* | `google-site-verification=Fox4zfn0WQaJfPEN8lJPicUE9LMIWZ3CDVKoy4wJ5Ls` | Google-Bestätigung (Search Console/Workspace) |
| *(leer)* | `google-site-verification=DBw67mPRV7L2oTUUPevsd1iJabErwplXBxS5opgGnFU` | Google-Bestätigung (Search Console/Workspace) |
| `google._domainkey` | `v=DKIM1; k=rsa; p=MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAsaJtOGkKBR3I/O24jDKRKRNubrWR4M359qWmAM7edPMolzWafsScPoeZZ77ma9njkFOzOtDztj5XSAZT0sKTxUbJvhAsm4jWu8J3Pw0UKl0Hi1ZhsuoOoec9BaMpseBvaIgCWuvVV7Dz5JrBQr/dM/owRcPcXLcjLa2+5RW5PbDM90DD4q3Da/2dQ7WoqcB55LrLw+fJ/G0YX2X8DTpG8j5YF2JlN9nCczLmfCP3RZSmiz4U+qMm1VIw9GX8u4DsYIlOsMSl8IzFiggDeF0JwWUJj0XJT9BI7tlJM28GU6rSsV60HYQ8pRhjsPHQ7I6tuOsdhLlLwFzu77meaGzIrwIDAQAB` | DKIM Google Workspace (2048 Bit) – **original kopiert, verlässlich** |
| `mail._domainkey` | `k=rsa;p=MIGfMA0GCSqGSIb3DQEBAQUAA4GNADCBiQKBgQDeMVIzrCa3T14JsNY0IRv5/2V1/v2itlviLQBwXsa7shBD6TrBkswsFUToPyMRWC9tbR/5ey0nRBH0ZVxp+lsmTxid2Y2z+FApQ6ra2VsXfbJP3HE6wAO0YTVEJt1TmeczhEd2Jiz/fcabIISgXEdSpTYJhb0ct0VJRxcg4c8c7wIDAQAB` | DKIM (alter Brevo/Sendinblue-Schlüssel) – **original kopiert, verlässlich** |

**Woher die DKIM-Schlüssel sauber kopieren:**
- `google._domainkey`: Google Admin-Konsole → Apps → Google Workspace → Gmail → **E-Mails authentifizieren** → dort steht der komplette TXT-Wert zum Kopieren. (Alternativ: bei Strato in das Feld klicken, Strg+A, Strg+C.)
- `mail._domainkey`: bei Strato in das Feld klicken, Strg+A, Strg+C. Bevor du ihn bei All-Inkl einträgst, in Brevo nachsehen, ob er noch gebraucht wird (Brevo nutzt inzwischen `brevo1`/`brevo2`). Im Zweifel einfach mit übernehmen, er schadet nicht.

**Nur EIN SPF-Eintrag erlaubt.** Falls All-Inkl automatisch eine eigene SPF-Regel anlegt (z. B. `v=spf1 a mx include:spf.kasserver.com ~all`), diese löschen.
Ausnahme: Wenn WordPress Mails über den All-Inkl-Server verschickt (PHP-mail), dann einen gemeinsamen Eintrag nehmen:
`v=spf1 include:_spf.google.com include:spf.kasserver.com ~all`

## 3. CNAME-Einträge

| Präfix | Ziel | Wofür |
|---|---|---|
| `brevo1._domainkey` | `b1.spiritual-touch-de.dkim.brevo.com.` | DKIM Brevo |
| `brevo2._domainkey` | `b2.spiritual-touch-de.dkim.brevo.com.` | DKIM Brevo |
| `hcy3dc7etpto` | `gv-m2uvpj5vhbxdnw.dv.googlehosted.com.` | Google-Bestätigung |

## 4. Rettungsnetz: alte Seite bei Strato

Falls nach dem Umzug bei All-Inkl etwas nicht läuft: im KAS unter DNS die Adresseinträge der Hauptdomain (und `www`) vorübergehend auf Strato zurückstellen. Die alte Seite läuft dort bis Vertragsende weiter.

| Typ | Wert (Strato) |
|---|---|
| AAAA (IPv6) | `2a01:238:20a:202:1095::` |
| A (IPv4) | `81.169.145.95` |

## 5. Was hier NICHT steht

- **A/AAAA-Einträge** (`spiritual-touch.de`, `www`): Die setzt All-Inkl automatisch auf den neuen Webspace. Nicht von Strato übernehmen.
- Strato-DMARC und Strato-SPF-Regel stehen auf „keine“. Das ist richtig so, eigene Einträge oben.

---

## Checkliste nach dem Eintragen

- [ ] Google-MX gesetzt, All-Inkl-MX entfernt
- [ ] Testmail von extern (private Gmail) an Workspace-Adresse kommt an
- [ ] Mail von Workspace nach extern → Header zeigt `spf=pass`, `dkim=pass`, `dmarc=pass`
- [ ] Google Admin-Konsole: DKIM-Status „Authentifizierung läuft“
- [ ] Brevo → Absender & Domains: spiritual-touch.de grün
- [ ] Google Search Console: Property weiterhin bestätigt
- [ ] Gegencheck mit mxtoolbox.com (MX, SPF, DMARC, DKIM)
