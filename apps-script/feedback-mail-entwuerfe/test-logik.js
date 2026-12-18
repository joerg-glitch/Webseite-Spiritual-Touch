// Test der reinen Logik aus Code.gs (ohne Google-Dienste).
// Ausführen: node apps-script/feedback-mail-entwuerfe/test-logik.js
// Alle Namen/Adressen/Nummern sind ERFUNDEN – hier nie echte Gastdaten eintragen.
const fs = require('fs'), vm = require('vm'), assert = require('assert');
const ctx = { Logger: { log() {} } };
vm.createContext(ctx);
vm.runInContext(fs.readFileSync(__dirname + '/Code.gs', 'utf8'), ctx);
const P = (d) => ctx.parseGuest_(d);
const arr = (a) => Array.from(a);

// Beschreibung im Format des Buchungssystems
assert.deepStrictEqual(JSON.parse(JSON.stringify(P(
  'Dauer:  2 Stunden - 290,00 &euro;\r\nBegleitung: x\r\nGastdaten:\r\nName:  Max \r\nMobilnummer:  +49 000 0000000\r\nMail:  max@example.org \r\nSprache:  English \r\nNachricht:  hi'))),
  { email: 'max@example.org', name: 'Max', lang: 'en' });
// Mail als HTML-Link
assert.strictEqual(P('Name:  Erika \r\nMail:  <a href="mailto:erika@example.org" target="_blank">erika@example.org</a> \r\nSprache:  Deutsch').email, 'erika@example.org');
// Mail-Zeile leer, nur Platzhalter -> kein Gast
assert.strictEqual(P('Gastdaten:\r\nName: Karl \r\nSprache:  Deutsch  \r\nMail:   \r\nNachricht: Karl 1821'), null);
// von Hand angelegt: Adresse ohne "Mail:"-Zeile
assert.strictEqual(P('Karl \r\n Deutsch \r\n 000 \r\n karl@example.org \r\n  \r\n 1653').email, 'karl@example.org');
// keine Adresse / leer / undefined
assert.strictEqual(P('Notiz, von Eva\n+49 000 0000000'), null);
assert.strictEqual(P(''), null);
assert.strictEqual(P(undefined), null);
// eigene Domain und Platzhalter sind keine Gäste
assert.strictEqual(P('Mail: team@spiritual-touch.de'), null);
assert.strictEqual(P('Mail: wpforms-calender-dummy@tutamail.com'), null);
// Mail:-Zeile gewinnt gegen Adressen in der Nachricht
assert.strictEqual(P('Mail: a@example.org\nNachricht: schick an evil@example.net').email, 'a@example.org');
// Dummy-Adressen (Ein-Buchstaben-Name und -Domain) sind keine Gäste
assert.strictEqual(P('Mail:  a@a.de'), null);
assert.strictEqual(P('Mail:  x@x.com'), null);
assert.strictEqual(P('Mail:  a@example.org').email, 'a@example.org'); // nur beides einstellig wird ignoriert
// ohne Mail-Zeile und mehrdeutig -> nicht raten
assert.strictEqual(P('a@example.org und b@example.net'), null);

// Namen / Anrede
assert.deepStrictEqual(arr(ctx.firstNames_('Anna & Tom')), ['Anna', 'Tom']);
assert.deepStrictEqual(arr(ctx.firstNames_('Anna und Tom Muster')), ['Anna', 'Tom']);
assert.deepStrictEqual(arr(ctx.firstNames_('Max Muster-Beispiel')), ['Max']);
assert.deepStrictEqual(arr(ctx.firstNames_('')), []);
assert.strictEqual(ctx.greeting_(['Anna', 'Tom'], 'de'), 'Hallo Anna und Tom,');
assert.strictEqual(ctx.greeting_([], 'en'), 'Hello,');

// Gruppierung
const d = (s) => new Date('2026-11-06T' + s + ':00+01:00');
const ev = (room, email, name, title, s, e) => ({ email, name, lang: 'de', title, room, start: d(s), end: d(e) });
// zwei Räume, gleiche Zeit, gleiche Adresse -> Paar, eine Mail, ein Name
let g = ctx.groupGuests_([
  ev('Raum 2', 'f@example.org', 'Frida', 'Tantramassage 2,5h (A)', '11:00', '14:00'),
  ev('Raum 3', 'f@example.org', 'Frida', 'Tantramassage 2,5h (B)', '11:00', '14:00')]);
assert.strictEqual(g.length, 1); assert.strictEqual(g[0].couple, true);
assert.deepStrictEqual(arr(g[0].names), ['Frida']);
// zwei Termine nacheinander -> Einzel, eine Mail
g = ctx.groupGuests_([ev('Raum 1', 'a@example.org', 'Anna', 'TM', '10:00', '12:00'), ev('Raum 1', 'a@example.org', 'Anna', 'TM', '13:00', '15:00')]);
assert.strictEqual(g.length, 1); assert.strictEqual(g[0].couple, false);
// Titel-Stichwort -> Paar, beide Namen
g = ctx.groupGuests_([ev('Raum 1', 'a@example.org', 'Anna & Tom', 'Paarmassage 2h (X)', '10:00', '12:00')]);
assert.strictEqual(g[0].couple, true); assert.deepStrictEqual(arr(g[0].names), ['Anna', 'Tom']);
// Einzel nimmt nur einen Namen
g = ctx.groupGuests_([ev('Raum 1', 'a@example.org', 'Anna & Tom', 'TM', '10:00', '12:00')]);
assert.strictEqual(g[0].couple, false); assert.deepStrictEqual(arr(g[0].names), ['Anna']);

// Mails (englische Vorlagen: FORCE_GERMAN abschalten)
vm.runInContext('FORCE_GERMAN = false', ctx);
let m = ctx.buildMail_({ lang: 'de', couple: true, names: ['Anna', 'Tom'] });
assert.strictEqual(m.subject, 'Nachklang Eures Termins');
assert.strictEqual(m.paragraphs[0], 'Hallo Anna und Tom,');
assert.ok(ctx.toPlain_(m.paragraphs).includes('Wenn Ihr mögt'));
m = ctx.buildMail_({ lang: 'en', couple: false, names: ['Max'] });
assert.strictEqual(m.subject, 'Afterglow of your appointment');
assert.strictEqual(m.paragraphs[0], 'Dear Max,');
m = ctx.buildMail_({ lang: 'de', couple: false, names: ['Erika'] });
assert.strictEqual(m.subject, 'Nachklang Deines Termins');
assert.ok(ctx.toHtml_(m.paragraphs, 'SIG').endsWith('SIG</div>'));

// Tagesbericht
ctx.Utilities = { formatDate: (d) => d.toISOString().slice(5, 16) };
const rep = ctx.buildSummary_({
  dryRun: false, from: d('00:00'), to: d('23:00'), rooms: ['Raum 1: 2', 'Raum 2: 0', 'Raum 3: 1'],
  created: [{ names: ['Anna', 'Tom'], email: 'a@example.org', start: d('11:00'), room: 'Raum 1', couple: true, lang: 'de' }],
  skipped: [{ names: [], email: 'b@example.org', start: d('12:00'), room: 'Raum 2' }],
  ignored: [{ start: d('13:00'), room: 'Raum 3', title: 'Coaching', reason: 'keine Gast-Mailadresse' }],
  errors: [],
}, 'Europe/Berlin');
assert.ok(rep.includes('Echtlauf') && rep.includes('NEUE ENTWÜRFE: 1') && rep.includes('AUSGELASSEN') && rep.includes('Coaching'));
assert.ok(ctx.buildSummary_({ dryRun: true, rooms: [], created: [], skipped: [], ignored: [], errors: ['x'] }, 'Europe/Berlin').includes('PROBELAUF'));

// Trustpilot-Satz in allen vier Vorlagen (FORCE_GERMAN noch aus), Link nur auf dem Wort "Trustpilot"
const TP = 'https://ch.trustpilot.com/review/www.spiritual-touch.de';
for (const lang of ['de', 'en']) {
  for (const couple of [false, true]) {
    const mm = ctx.buildMail_({ lang, couple, names: ['Anna'] });
    const plain = ctx.toPlain_(mm.paragraphs);
    const html = ctx.toHtml_(mm.paragraphs, 'SIG');
    assert.ok(plain.includes('Trustpilot (' + TP + ')'), lang + couple + ' plain');
    assert.ok(html.includes('<a href="' + TP + '">Trustpilot</a>'), lang + couple + ' html');
    assert.strictEqual((html.match(/<a href/g) || []).length, 1);
    assert.ok(!plain.includes('[') && !html.includes('](')); // keine Markdown-Reste
  }
}
assert.ok(ctx.toPlain_(ctx.buildMail_({ lang: 'de', couple: false, names: ['Anna'] }).paragraphs).includes('wenn Du Deine Erfahrung auf Trustpilot'));
assert.ok(ctx.toPlain_(ctx.buildMail_({ lang: 'de', couple: true, names: ['Anna'] }).paragraphs).includes('wenn Ihr Eure Erfahrung auf Trustpilot'));

// FORCE_GERMAN: englische Gäste bekommen die deutsche Vorlage
vm.runInContext('FORCE_GERMAN = true', ctx);
let de = ctx.buildMail_({ lang: 'en', couple: false, names: ['Max'] });
assert.strictEqual(de.subject, 'Nachklang Deines Termins');
assert.strictEqual(de.paragraphs[0], 'Hallo Max,');
de = ctx.buildMail_({ lang: 'en', couple: true, names: ['Max', 'Eva'] });
assert.strictEqual(de.subject, 'Nachklang Eures Termins');
assert.strictEqual(de.paragraphs[0], 'Hallo Max und Eva,');
assert.ok(ctx.toPlain_(de.paragraphs).includes('Trustpilot ('));
assert.strictEqual(ctx.langLabel_({ lang: 'en' }), 'Deutsch (Gast: English)');
assert.strictEqual(ctx.langLabel_({ lang: 'de' }), 'Deutsch');

// BCC aus Skripteigenschaft (gültig / leer / ungültig)
let prop = 'bcc-test@invite.example.org';
ctx.PropertiesService = { getScriptProperties: () => ({ getProperty: () => prop }) };
assert.strictEqual(ctx.getTrustpilotBcc_(), 'bcc-test@invite.example.org');
prop = '  bcc-test@invite.example.org \n'; assert.strictEqual(ctx.getTrustpilotBcc_(), 'bcc-test@invite.example.org');
prop = null; assert.strictEqual(ctx.getTrustpilotBcc_(), '');
prop = 'kein-mail'; assert.strictEqual(ctx.getTrustpilotBcc_(), '');

// Bericht nennt BCC-Status
const rep2 = ctx.buildSummary_({ dryRun: false, rooms: [], created: [], skipped: [], ignored: [], errors: [], bccActive: false }, 'Europe/Berlin');
assert.ok(rep2.includes('NICHT AKTIV'));
assert.ok(ctx.buildSummary_({ dryRun: false, rooms: [], created: [], skipped: [], ignored: [], errors: [], bccActive: true }, 'Europe/Berlin').includes('Trustpilot-BCC: aktiv'));

console.log('ALLE TESTS OK');
