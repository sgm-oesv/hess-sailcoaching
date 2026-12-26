import fs from 'node:fs';
import path from 'node:path';

const root = process.cwd();
const content = JSON.parse(fs.readFileSync(path.join(root, 'database/content/site-content.json'), 'utf8'));
const assetMap = JSON.parse(fs.readFileSync(path.join(root, 'database/content/asset-map.json'), 'utf8'));
let checks = 0;
let failures = 0;
const check = (condition, message) => {
  checks++;
  if (condition) console.log(`OK   ${message}`);
  else { failures++; console.log(`FAIL ${message}`); }
};
const publicFile = (relative) => path.join(root, 'public', relative.replaceAll('\\', '/'));

check(content.pages.length === 19, '19 kanonische Seiten vorhanden');
check(content.pages.filter((page) => page.page_type === 'event').length === 12, '12 Veranstaltungen vorhanden');
check(content.pages.filter((page) => page.show_registration).length === 12, '12 Anmeldeformulare aktiviert');
check(content.metadata.warnings.length === 0, 'Keine Import-Warnungen');
check(content.metadata.assetImports.failed === 0, 'Alle Assets fehlerfrei importiert');
check(Object.keys(assetMap.map).length === 58, '58 Asset-Zuordnungen vorhanden');
check(Object.values(assetMap.map).every((file) => fs.existsSync(publicFile(file))), 'Alle zugeordneten Asset-Dateien existieren');

const slugs = { de: new Set(), en: new Set() };
let translations = 0;
let validSlugs = true;
let uniqueSlugs = true;
let cleanContent = true;
let localAssets = true;
let titlesClean = true;
let eventsValid = true;
const keys = new Set(content.pages.map((page) => page.key));
let parentsValid = true;

for (const page of content.pages) {
  if (page.parent_key && !keys.has(page.parent_key)) parentsValid = false;
  if (page.page_type === 'event') {
    const start = Date.parse(`${page.event_start}T00:00:00Z`);
    const end = Date.parse(`${page.event_end}T00:00:00Z`);
    if (!Number.isFinite(start) || !Number.isFinite(end) || end < start || !page.location) eventsValid = false;
  }
  for (const [lang, translation] of Object.entries(page.translations)) {
    translations++;
    if (!/^[a-z0-9]+(?:[/-][a-z0-9]+)*$/.test(translation.slug) || translation.slug.length > 191) validSlugs = false;
    if (slugs[lang].has(translation.slug)) uniqueSlugs = false;
    slugs[lang].add(translation.slug);
    if (translation.title.includes('Zoom8 Sailing / Hess Sail Coaching')) titlesClean = false;
    for (const needle of ['<form', 'powermail', 'typo3/', 'footer-section', 'CDATA', 'javascript:', 'onerror=', 'onclick=', 'Ã']) {
      if (translation.content.includes(needle)) {
        cleanContent = false;
        console.log(`  Befund ${page.key}/${lang}: ${needle}`);
      }
    }
    if (translation.content.includes('https://hess-sailcoaching.com/fileadmin/')) localAssets = false;
    if (!translation.header_image?.startsWith('assets/images/') || !fs.existsSync(publicFile(translation.header_image))) localAssets = false;
    for (const match of translation.content.matchAll(/(?:src|href)="([^"]+)"/g)) {
      const url = match[1].replaceAll('&amp;', '&');
      if (url.startsWith('assets/') && !fs.existsSync(publicFile(url))) {
        localAssets = false;
        console.log(`  Fehlende Datei ${page.key}/${lang}: ${url}`);
      }
    }
  }
}

check(translations === 38, '38 Sprachversionen vorhanden');
check(validSlugs, 'Alle Slugs sind gültig und höchstens 191 Zeichen lang');
check(uniqueSlugs, 'Slugs sind pro Sprache eindeutig');
check(parentsValid, 'Seitenhierarchie ist vollständig');
check(eventsValid, 'Termine und Orte der Veranstaltungen sind gültig');
check(titlesClean, 'Alte TYPO3-Titelzusätze wurden entfernt');
check(cleanContent, 'Inhalte enthalten keine Formular-, Backend- oder Encoding-Reste');
check(localAssets, 'Header- und Inhaltsassets sind lokal vorhanden');
check(content.settings.default_header_image.startsWith('assets/images/') && fs.existsSync(publicFile(content.settings.default_header_image)), 'Standard-Headerbild ist lokal vorhanden');
check(fs.existsSync(publicFile(content.assets.logo)) && fs.existsSync(publicFile(content.assets.favicon)), 'Logo und Favicon sind lokal vorhanden');
check(/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(content.settings.registration_recipient), 'Anmelde-Empfänger ist vorausgefüllt');
check(content.settings.social_links.some((link) => link.platform === 'facebook'), 'Facebook-Link ist übernommen');
check(Object.values(assetMap.map).filter((file) => file.endsWith('.pdf')).length === 19, '19 PDF-Dokumente sind lokal vorhanden');

console.log(`\n${checks} Content-Prüfungen, ${failures} Fehler.`);
process.exit(failures > 0 ? 1 : 0);
