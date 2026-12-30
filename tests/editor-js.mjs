import fs from 'node:fs';
import vm from 'node:vm';

const source = fs.readFileSync(new URL('../public/assets/js/app.js', import.meta.url), 'utf8');
const context = vm.createContext({
  document: { addEventListener() {} },
  window: {},
});
vm.runInContext(source, context, { filename: 'app.js' });

let checks = 0;
let failures = 0;
const check = (condition, message) => {
  checks++;
  if (condition) console.log(`OK   ${message}`);
  else {
    failures++;
    console.log(`FAIL ${message}`);
  }
};
const buildTable = (rows, columns) => vm.runInContext(
  `hessBuildEditorTable(${rows}, ${columns})`,
  context,
);

const table = buildTable(2, 2);
const expected = '<table><thead><tr><th>Spalte 1</th><th>Spalte 2</th></tr></thead><tbody><tr><td>Zelle</td><td>Zelle</td></tr></tbody></table><p><br></p>';
check(table === expected, '2x2-Tabelle enthält Kopfzeile, eine Datenzeile und einen folgenden Absatz');
check(!table.includes('<script') && !table.includes('onclick'), 'Tabellen-HTML enthält keine aktiven Inhalte');

const largerTable = buildTable(3, 3);
check((largerTable.match(/<th>/g) || []).length === 3, 'Tabellenfunktion erzeugt die gewünschte Spaltenzahl');
check((largerTable.match(/<td>/g) || []).length === 6, 'Tabellenfunktion erzeugt die gewünschte Datenzellen');

let invalidRejected = false;
try {
  buildTable(1, 2);
} catch {
  invalidRejected = true;
}
check(invalidRejected, 'Ungültige Tabellengrößen werden abgelehnt');

for (const command of ['bold', 'italic', 'createLink', 'insertOrderedList', 'insertUnorderedList', 'insertTable']) {
  check(source.includes(`command: '${command}'`), `Toolbar enthält ${command}`);
}
check(source.includes("label: 'PDF-Ausschreibung'") && source.includes("command: 'insertProspectusMarker'"), 'Toolbar enthält PDF-Ausschreibung');
check(source.includes("document.execCommand('insertText', false, '###AUSSCHREIBUNG###')"), 'PDF-Ausschreibung fügt den Marker als Text ein');
check(source.includes("field.hasAttribute('data-editor-prospectus')"), 'PDF-Ausschreibung ist auf den Seiteninhalt-Editor begrenzt');

console.log(`\n${checks} Editor-JavaScript-Prüfungen, ${failures} Fehler.`);
process.exit(failures > 0 ? 1 : 0);
