import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { File } from 'node:buffer';

let PHP;
let PHPRequestHandler;
let loadNodeRuntime;
let createNodeFsMountHandler;
try {
  ({ PHP, PHPRequestHandler } = await import('@php-wasm/universal'));
  ({ loadNodeRuntime, createNodeFsMountHandler } = await import('@php-wasm/node'));
} catch {
  ({ PHP, PHPRequestHandler } = await import('../.tools/php-wasm/node_modules/@php-wasm/universal/index.js'));
  ({ loadNodeRuntime, createNodeFsMountHandler } = await import('../.tools/php-wasm/node_modules/@php-wasm/node/index.js'));
}

const root = process.cwd();
const envPath = path.join(root, '.env');
const previousEnv = fs.existsSync(envPath) ? fs.readFileSync(envPath) : null;
const setupLockPath = path.join(root, 'storage/setup.lock');
const previousSetupLock = fs.existsSync(setupLockPath) ? fs.readFileSync(setupLockPath) : null;
const setupToken = 'content-setup-token-2026-12-26-32-characters';
let failures = 0;
let checks = 0;
let server;
let uploadedTestImage = null;
const ogDirectory = path.join(root, 'public/uploads/og');
const ogDirectoryExisted = fs.existsSync(ogDirectory);
const previousOgFiles = new Map();
if (ogDirectoryExisted) {
  for (const entry of fs.readdirSync(ogDirectory, { withFileTypes: true })) {
    if (entry.isFile()) previousOgFiles.set(entry.name, fs.readFileSync(path.join(ogDirectory, entry.name)));
  }
}
const documentsDirectory = path.join(root, 'public/uploads/documents');
const documentsDirectoryExisted = fs.existsSync(documentsDirectory);
const previousDocumentFiles = new Map();
if (documentsDirectoryExisted) {
  for (const entry of fs.readdirSync(documentsDirectory, { withFileTypes: true })) {
    if (entry.isFile()) previousDocumentFiles.set(entry.name, fs.readFileSync(path.join(documentsDirectory, entry.name)));
  }
}
const check = (condition, message, details = '') => {
  checks++;
  if (condition) console.log(`OK   ${message}`);
  else { failures++; console.log(`FAIL ${message}${details ? ` – ${details}` : ''}`); }
};
const restoreEnv = () => {
  if (previousEnv === null) { if (fs.existsSync(envPath)) fs.unlinkSync(envPath); }
  else fs.writeFileSync(envPath, previousEnv);
};
const restoreSetupLock = () => {
  if (previousSetupLock === null) { if (fs.existsSync(setupLockPath)) fs.unlinkSync(setupLockPath); }
  else fs.writeFileSync(setupLockPath, previousSetupLock);
};
const runPhp = (script) => execFileSync(process.execPath, ['.tools/php-wasm/run.mjs', script], {
  cwd: root, stdio: 'pipe', encoding: 'utf8', timeout: 180000,
});
const token = (html) => html.match(/name="csrf_token" value="([a-f0-9]+)"/)?.[1] ?? '';
const post = (fields) => ({
  method: 'POST',
  headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
  body: new TextEncoder().encode(fields.toString()),
});

try {
  for (const file of ['storage/content-test.sqlite', 'storage/content-mail.log', 'storage/content-test-ids.json']) {
    if (fs.existsSync(path.join(root, file))) fs.unlinkSync(path.join(root, file));
  }
  if (fs.existsSync(setupLockPath)) fs.unlinkSync(setupLockPath);
  fs.writeFileSync(envPath, [
    'APP_ENV=testing',
    'APP_BASE_URL=http://localhost',
    'DB_DRIVER=sqlite',
    'DB_SQLITE_PATH=storage/content-test.sqlite',
    'MAIL_TRANSPORT=log',
    'MAIL_LOG_PATH=storage/content-mail.log',
    'MAIL_FROM_ADDRESS=no-reply@example.com',
    'MAIL_FROM_NAME=Hess Sailcoaching',
    `SETUP_TOKEN=${setupToken}`,
    '',
  ].join('\n'));
  runPhp('scripts/seed.php');
  runPhp('tests/content-admin.php');

  const php = new PHP(await loadNodeRuntime(process.env.PHP_VERSION ?? '8.3', { emscriptenOptions: { processId: process.pid } }));
  await php.mount('/workspace', createNodeFsMountHandler(root));
  php.chdir('/workspace');
  server = new PHPRequestHandler({ php, documentRoot: '/workspace/public', absoluteUrl: 'http://localhost' });
  const request = async (url, options = {}) => server.request({ url, ...options });
  const ids = JSON.parse(fs.readFileSync(path.join(root, 'storage/content-test-ids.json'), 'utf8'));

  let response = await request('/index.php?route=de/home');
  check(response.httpStatusCode === 200 && response.text.includes('WILLKOMMEN BEI HESS SAILCOACHING'), 'Original-Startseite DE wird gerendert', response.errors);
  check(response.text.includes('assets/images/logo.png') && response.text.includes('assets/images/imported/csm_neu_palamos3'), 'Logo und lokales Headerbild werden ausgeliefert');
  check(response.text.includes('hess_sailcoaching@icloud.com') && response.text.includes('facebook.com/HessSailcoaching'), 'Footer und Facebook stammen aus den Einstellungen');
  check(response.text.includes('Ausschreibung Palamos 15. Nov. 2026'), 'Aktuelle Veranstaltung erscheint auf der Startseite');
  check(response.text.includes('<link rel="canonical" href="http://localhost/de/home">')
    && response.text.includes('property="og:image"') && response.text.includes('property="og:image:width"')
    && response.text.includes('name="twitter:card" content="summary_large_image"'),
  'Öffentliche Seite enthält Canonical-, Open-Graph- und Twitter/X-Meta-Tags');

  response = await request('/index.php?route=de/training');
  check(response.httpStatusCode === 200 && response.text.includes('Foilingcamps Palamos mit Skeeta und Onefly') && response.text.includes('Foilingcamps Gardasee'), 'Trainingsseite zeigt ihre Unterseiten');

  const eventRoute = `en/${ids.event_en_slug}`;
  response = await request(`/index.php?route=${eventRoute}`);
  check(response.httpStatusCode === 200 && response.text.includes('Notice for Palamos November 15,2026 to May 17, 2027'), 'Originalseite EN mit langem Slug wird gerendert', response.errors);
  check(response.text.includes('Palamos, Club de Vela Palamos') && response.text.includes('Nov 15, 2026'), 'Veranstaltungsort und Termin erscheinen');
  check(response.text.includes('Event registration') && response.text.includes('name="consent"'), 'Anmeldemaske ist auf der Originalseite aktiv');
  check(response.text.includes('assets/documents/') && response.text.includes('.pdf'), 'PDF-Ausschreibung ist lokal verlinkt');
  check(!response.text.match(/<title>[^<]*Zoom8 Sailing \/ Hess Sail Coaching/), 'Alter TYPO3-Titelzusatz ist nicht mehr im Seitentitel');
  const registrationToken = token(response.text);
  const started = response.text.match(/name="form_started" value="(\d+)"/)?.[1] ?? '';
  const renderedPageId = response.text.match(/name="page_id" value="(\d+)"/)?.[1] ?? '';
  check(renderedPageId === String(ids.event_id), 'Anmeldeformular enthält die echte Seiten-ID', `erwartet ${ids.event_id}, erhalten ${renderedPageId}`);

  await new Promise((resolve) => setTimeout(resolve, 2100));
  const registration = new URLSearchParams({
    csrf_token: registrationToken, page_id: renderedPageId, language: 'en', form_started: started,
    name: 'Content Test', email: 'content-test@example.com', address: 'Testweg 1\n7100 Neusiedl',
    birth_date: '1988-05-12', boat_class: 'Onefly', preferred_date: 'Full period', charter_boat: '1', consent: '1', website: '',
  });
  response = await request('/index.php?route=register', post(registration));
  check(response.httpStatusCode === 302 && (response.headers.location?.[0] ?? '').includes('sent=1'), 'Anmeldung auf Originalseite erfolgreich', `${response.httpStatusCode} ${response.errors}`);
  const mails = fs.readFileSync(path.join(root, 'storage/content-mail.log'), 'utf8').trim().split('\n').filter(Boolean).map(JSON.parse);
  check(mails.length === 2 && mails.some((mail) => mail.to === 'hess_sailcoaching@icloud.com') && mails.some((mail) => mail.to === 'content-test@example.com'), 'Benachrichtigung und Bestätigung verwenden die richtigen Adressen');

  response = await request('/index.php?route=admin/login');
  let csrf = token(response.text);
  response = await request('/index.php?route=admin/login', post(new URLSearchParams({ csrf_token: csrf, email: 'admin@example.com', password: 'test-password-123' })));
  check(response.httpStatusCode === 302, 'Admin-Login mit Content-Datenbank erfolgreich');

  response = await request('/index.php?route=admin');
  check(response.httpStatusCode === 200 && response.text.includes('Content Test'), 'Dashboard zeigt die neue Anmeldung');
  check(response.text.includes('assets/js/app.js?v=') && response.text.includes('assets/css/app.css?v='), 'Admin-Assets werden mit Cache-Version ausgeliefert');
  const adminCss = fs.readFileSync(path.join(root, 'public/assets/css/app.css'), 'utf8');
  const adminJs = fs.readFileSync(path.join(root, 'public/assets/js/app.js'), 'utf8');
  check(adminCss.includes('position: sticky; top: var(--admin-header-offset') && adminJs.includes('ResizeObserver'), 'Editor-Toolbar ist sticky und berücksichtigt die Header-Höhe');
  response = await request('/index.php?route=admin/pages');
  check(response.httpStatusCode === 200 && response.text.includes('Ausschreibung Reschensee') && response.text.includes('About Stefan Hess'), 'Seitenübersicht enthält importierte DE/EN-Inhalte');
  check(response.text.includes('name="q"'), 'Admin-Seitenliste enthält ein Suchfeld');

  response = await request('/index.php?route=admin/pages&q=Reschensee');
  check(response.text.includes('Ausschreibung Reschensee') && !response.text.includes('About Stefan Hess'), 'Admin-Suche filtert nach Titel');
  response = await request('/index.php?route=admin/pages&q=gibt-es-nicht');
  check(response.text.includes('Keine Seiten gefunden.'), 'Admin-Suche zeigt einen leeren Trefferhinweis');

  response = await request('/index.php?route=admin/settings');
  check(response.httpStatusCode === 200 && response.text.includes('hess_sailcoaching@icloud.com'), 'Einstellungsformular enthält Import-Empfänger');
  check(response.text.includes('data-rich-text') && response.text.includes('data-rich-text-editor'), 'Rich-Text-Editor ist in den Einstellungen vorhanden');
  check(!response.text.includes('data-editor-guidelines') && !response.text.includes('data-editor-prospectus'), 'HG:orange und PDF-Ausschreibung sind auf den Seiteninhalt-Editor begrenzt');
  check(response.text.includes('name="og_site_name"') && response.text.includes('name="og_default_title"')
    && response.text.includes('name="og_default_description"') && response.text.includes('name="og_twitter_site"')
    && response.text.includes('name="og_default_image"'), 'Einstellungsformular enthält alle Open-Graph-Felder');
  check(response.text.includes('name="mail_template_notification_de"') && response.text.includes('name="mail_template_notification_en"')
    && response.text.includes('name="mail_template_confirmation_de"') && response.text.includes('name="mail_template_confirmation_en"')
    && response.text.includes('###REGISTRATION_ID###') && response.text.includes('###CONSENT_TEXT###'),
  'Settings enthalten vier Mailvorlagen und die vollständige Marker-Hilfe');
  csrf = token(response.text);
  const settings = new URLSearchParams();
  settings.append('csrf_token', csrf);
  settings.append('registration_recipient', 'new-office@example.com');
  settings.append('footer_de', '<p>Neuer Testfooter</p><script>alert(1)</script>');
  settings.append('footer_en', '<p>New test footer</p>');
  settings.append('consent_text_de', 'Test-Einwilligung DE *');
  settings.append('consent_text_en', 'Test consent EN *');
  settings.append('og_site_name', 'Hess Sailcoaching');
  settings.append('og_default_title', 'Hess Sailcoaching Standardtitel');
  settings.append('og_default_description', 'Standardbeschreibung für Social Media');
  settings.append('og_twitter_site', 'hess_sail');
  settings.append('mail_template_notification_de', 'DE Empfänger ###EVENT_TITLE### ###NAME###');
  settings.append('mail_template_notification_en', 'EN recipient ###EVENT_TITLE### ###NAME###');
  settings.append('mail_template_confirmation_de', 'DE Absender ###NAME### ###PREFERRED_DATE###');
  settings.append('mail_template_confirmation_en', 'EN sender ###NAME### ###PREFERRED_DATE###');
  settings.append('social_platform[]', 'facebook');
  settings.append('social_url[]', 'https://www.facebook.com/HessSailcoaching');
  settings.append('social_platform[]', 'instagram');
  settings.append('social_url[]', 'https://www.instagram.com/hesssailcoaching');
  response = await request('/index.php?route=admin/settings', post(settings));
  check(response.httpStatusCode === 302 && (response.headers.location?.[0] ?? '').includes('admin/settings'), 'Allgemeine Einstellungen werden gespeichert', `${response.httpStatusCode} ${response.errors}`);

  const invalidOgSettings = new URLSearchParams(settings);
  invalidOgSettings.set('csrf_token', csrf);
  invalidOgSettings.set('og_twitter_site', '@@invalid');
  response = await request('/index.php?route=admin/settings', post(invalidOgSettings));
  check(response.httpStatusCode === 200 && response.text.includes('Der Twitter/X-Name darf nur'),
    'Ungültiger Twitter/X-Name wird serverseitig abgelehnt', `${response.httpStatusCode} ${response.errors}`);

  response = await request('/index.php?route=admin/settings');
  check(response.text.includes('name="og_twitter_site" value="@hess_sail"'),
    'Twitter/X-Name wird mit führendem @ normalisiert und gespeichert');
  check(response.text.includes('DE Empfänger ###EVENT_TITLE### ###NAME###')
    && response.text.includes('EN recipient ###EVENT_TITLE### ###NAME###')
    && response.text.includes('DE Absender ###NAME### ###PREFERRED_DATE###')
    && response.text.includes('EN sender ###NAME### ###PREFERRED_DATE###'),
  'Alle vier Mailvorlagen werden in den Settings gespeichert');
  const footerEditor = response.text.match(/<div class="rich-text-editor"[^>]*>([\s\S]*?)<\/div>/)?.[1] ?? '';
  check(footerEditor.includes('Neuer Testfooter') && !footerEditor.includes('<script'), 'Rich-Text-Editor lädt bereinigte Footer-Inhalte');

  response = await request('/index.php?route=de/home');
  check(response.text.includes('Neuer Testfooter') && !response.text.includes('<script>alert(1)</script>'), 'Footer wird aktualisiert und Skripte werden entfernt');
  check(response.text.includes('instagram.com/hesssailcoaching'), 'Neues Social-Media-Symbol erscheint rechts unten');
  check(response.text.includes('<meta name="twitter:site" content="@hess_sail">')
    && response.text.includes('<meta property="og:site_name" content="Hess Sailcoaching">'),
  'Gespeicherte Open-Graph-Settings erscheinen auf der öffentlichen Seite');

  response = await request(`/index.php?route=admin/pages/edit&id=${ids.home_id}`);
  check(response.httpStatusCode === 200 && response.text.includes('name="content_de"') && response.text.includes('name="header_en"'), 'Seiteneditor enthält DE/EN-Inhalt und Header-Uploads');
  check(response.text.includes('data-rich-text-editor') && response.text.includes('Veranstaltungsseite'), 'Seiteneditor enthält Rich-Text-Editor und Veranstaltungsseite');
  check(response.text.includes('data-editor-guidelines') && response.text.includes('data-editor-prospectus'), 'Seiteninhalt-Editor enthält HG:orange und PDF-Ausschreibung');
  const editorJavascript = fs.readFileSync(path.join(root, 'public/assets/js/app.js'), 'utf8');
  check(editorJavascript.includes("label: 'HG:orange'") && editorJavascript.includes("className = 'participation-guidelines'"), 'HG:orange erzeugt die participation-guidelines-Klasse');
  check(editorJavascript.includes("label: 'PDF-Ausschreibung'") && editorJavascript.includes("command: 'insertProspectusMarker'")
    && editorJavascript.includes("document.execCommand('insertText', false, '###AUSSCHREIBUNG###')"), 'PDF-Ausschreibung fügt den Marker im Editor ein');
  const pageEventFields = response.text.match(/<[^>]+data-event-only[^>]*>/g) ?? [];
  check(pageEventFields.length === 4 && pageEventFields.every((tag) => tag.includes(' hidden')), 'Veranstaltungsfelder sind bei einer Inhaltsseite ausgeblendet');
  csrf = token(response.text);
  const page = new URLSearchParams({
    csrf_token: csrf, id: String(ids.home_id), parent_id: '', page_type: 'page', position: '1',
    is_published: '1', show_in_menu: '1', show_registration: '1',
    event_start: '2026-01-01', event_end: '2026-01-02', location: 'Versteckter Ort',
    title_de: 'Home Test', slug_de: 'home', meta_description_de: 'Test DE',
    content_de: '<p>Aktualisiert im Admin</p><div class="participation-guidelines"><p>HG Test</p></div><script>alert(2)</script>',
    title_en: 'Home Test EN', slug_en: 'home', meta_description_en: 'Test EN',
    content_en: '<p>Updated in admin</p>',
  });
  response = await request('/index.php?route=admin/pages/save', post(page));
  check(response.httpStatusCode === 302 && (response.headers.location?.[0] ?? '').includes('admin/pages/edit'), 'Seite wird über den Admin-Editor gespeichert', `${response.httpStatusCode} ${response.errors} ${response.text.slice(0, 200)}`);

  response = await request('/index.php?route=de/home');
  check(response.text.includes('Home Test') && response.text.includes('Aktualisiert im Admin') && !response.text.includes('<script>alert(2)</script>'), 'Geänderte DE-Inhalte erscheinen sicher auf der Website');
  check(response.text.includes('class="participation-guidelines"') && response.text.includes('HG Test'), 'HG-Rahmen bleibt beim Speichern und Rendern erhalten');
  response = await request('/index.php?route=en/home');
  check(response.text.includes('Home Test EN') && response.text.includes('Updated in admin'), 'Geänderte EN-Inhalte erscheinen auf der Website');

  response = await request(`/index.php?route=admin/pages/edit&id=${ids.home_id}`);
  const clearedEventValues = response.text.includes('name="event_start" value=""')
    && response.text.includes('name="event_end" value=""')
    && response.text.includes('name="location" value=""')
    && !response.text.includes('name="show_registration" value="1" checked');
  check(clearedEventValues, 'Versteckte Veranstaltungswerte werden beim Speichern einer Inhaltsseite verworfen');
  csrf = token(response.text);
  const upload = {
    csrf_token: csrf, id: String(ids.home_id), parent_id: '', page_type: 'page', position: '1',
    is_published: '1', show_in_menu: '1', event_start: '', event_end: '', location: '',
    title_de: 'Home Test', slug_de: 'home', meta_description_de: 'Test DE', content_de: '<p>Aktualisiert im Admin</p>',
    title_en: 'Home Test EN', slug_en: 'home', meta_description_en: 'Test EN', content_en: '<p>Updated in admin</p>',
    header_de: new File([fs.readFileSync(path.join(root, 'public/assets/images/logo.png'))], 'header.png', { type: 'image/png' }),
  };
  response = await request('/index.php?route=admin/pages/save', { method: 'POST', body: upload });
  check(response.httpStatusCode === 302, 'Headerbild wird per multipart-Upload gespeichert', `${response.httpStatusCode} ${response.errors} ${response.text.slice(0, 300)}`);
  response = await request('/index.php?route=de/home');
  uploadedTestImage = response.text.match(/uploads\/headers\/([a-f0-9]{32}\.png)/)?.[1] ?? null;
  check(Boolean(uploadedTestImage) && fs.existsSync(path.join(root, 'public/uploads/headers', uploadedTestImage)), 'Hochgeladenes Headerbild erscheint auf der Website');

  response = await request(`/index.php?route=admin/pages/edit&id=${ids.event_id}`);
  const eventFields = response.text.match(/<[^>]+data-event-only[^>]*>/g) ?? [];
  check(response.httpStatusCode === 200 && eventFields.length === 4 && eventFields.every((tag) => !tag.includes(' hidden')), 'Veranstaltungsfelder sind bei einer Veranstaltungsseite eingeblendet');

  const eventCsrf = token(response.text);
  const eventDeSlug = response.text.match(/name="slug_de" value="([^"]+)"/)?.[1] ?? '';
  const eventSave = new URLSearchParams({
    csrf_token: eventCsrf, id: String(ids.event_id), parent_id: '', page_type: 'event', position: '2',
    is_published: '1', show_in_menu: '1', show_registration: '1',
    event_start: '2027-01-01', event_end: '2027-01-02', location: 'Testort',
    title_de: 'Event Test', slug_de: eventDeSlug, meta_description_de: '', content_de: '<p>Event</p><div class="participation-guidelines"><p>Teilnahmehinweise</p></div>',
    title_en: 'Event Test EN', slug_en: ids.event_en_slug, meta_description_en: '', content_en: '<p>Event</p><div class="participation-guidelines"><p>Participation guidelines</p></div>',
  });
  response = await request('/index.php?route=admin/pages/save', post(eventSave));
  check(response.httpStatusCode === 302, 'Veranstaltungsseite kann mit den neuen Feldern gespeichert werden', `${response.httpStatusCode} ${response.errors}`);
  response = await request(`/index.php?route=admin/pages/edit&id=${ids.event_id}`);
  const preservedEventValues = response.text.includes('name="event_start" value="2027-01-01"')
    && response.text.includes('name="event_end" value="2027-01-02"')
    && response.text.includes('name="location" value="Testort"')
    && response.text.includes('name="show_registration" value="1" checked');
  check(preservedEventValues, 'Veranstaltungswerte und Anmeldeoption bleiben beim Speichern erhalten');

  response = await request(`/index.php?route=admin/pages/edit&id=${ids.event_id}`);
  const pdfCsrf = token(response.text);
  check(response.text.includes('name="pdf_de"') && response.text.includes('name="pdf_en"')
    && response.text.includes('Der Marker <code>###AUSSCHREIBUNG###</code>')
    && response.text.includes('Der Editor-Button „PDF-Ausschreibung“ fügt den Marker an der Cursorposition ein.')
    && response.text.includes('Ohne englisches PDF wird automatisch das deutsche PDF als Fallback verwendet.')
    && !response.text.includes('Ohne neuen Upload bleibt die bestehende Datei erhalten. Die PHP-Upload-Limits'),
  'Veranstaltungsformular enthält PDF-Uploads, Marker- und Fallback-Hinweis ohne den entfallenen Upload-Hinweis');
  const pdfFields = Object.fromEntries(eventSave.entries());
  response = await request('/index.php?route=admin/pages/save', {
    method: 'POST',
    body: { ...pdfFields, csrf_token: pdfCsrf, pdf_de: new File(['Keine PDF-Datei'], 'invalid.pdf', { type: 'application/pdf' }) },
  });
  check(response.httpStatusCode === 200 && response.text.includes('Erlaubt ist nur eine gültige PDF-Datei'),
    'Ungültiger PDF-Upload wird serverseitig abgelehnt', `${response.httpStatusCode} ${response.errors}`);

  response = await request('/index.php?route=admin/pages/save', {
    method: 'POST',
    body: {
      ...pdfFields,
      csrf_token: pdfCsrf,
      pdf_de: new File([fs.readFileSync(path.join(root, 'public/assets/documents/skeeta_termine_2026_esp-a6dac2eb.pdf'))], 'de-ausschreibung.pdf', { type: 'application/pdf' }),
    },
  });
  check(response.httpStatusCode === 302, 'DE-PDF wird per multipart-Upload gespeichert', `${response.httpStatusCode} ${response.errors} ${response.text.slice(0, 300)}`);
  response = await request(`/index.php?route=de/${eventDeSlug}`);
  const dePdf = response.text.match(/uploads\/documents\/([a-f0-9]{32}\.pdf)/)?.[1] ?? '';
  const firstPdfButton = response.text.indexOf('class="button pdf-button"');
  const secondPdfButton = response.text.indexOf('class="button pdf-button"', firstPdfButton + 1);
  const guidelinesPosition = response.text.indexOf('<div class="participation-guidelines">');
  check(Boolean(dePdf) && fs.existsSync(path.join(documentsDirectory, dePdf))
    && (response.text.match(/class="button pdf-button"/g) ?? []).length === 2,
  'DE-PDF erscheint mit PDF-Symbol in Fact-Box und vor den Teilnehmerrichtlinien');
  check(firstPdfButton >= 0 && secondPdfButton > firstPdfButton && secondPdfButton < guidelinesPosition,
    'Der zweite PDF-Button steht direkt im Inhaltsbereich vor den Teilnehmerrichtlinien');

  response = await request(`/index.php?route=en/${ids.event_en_slug}`);
  check(Boolean(dePdf) && response.text.includes(`uploads/documents/${dePdf}`)
    && response.text.includes('PDF prospectus') && (response.text.match(/class="button pdf-button"/g) ?? []).length === 2,
  'EN verwendet ohne eigenes PDF an beiden Stellen das DE-PDF');

  response = await request(`/index.php?route=admin/pages/edit&id=${ids.event_id}`);
  const enPdfCsrf = token(response.text);
  response = await request('/index.php?route=admin/pages/save', {
    method: 'POST',
    body: {
      ...pdfFields,
      csrf_token: enPdfCsrf,
      pdf_en: new File([fs.readFileSync(path.join(root, 'public/assets/documents/skeeta_termine_2026_eng-0c5625a5.pdf'))], 'en-prospectus.pdf', { type: 'application/pdf' }),
    },
  });
  check(response.httpStatusCode === 302, 'Eigenes EN-PDF wird gespeichert', `${response.httpStatusCode} ${response.errors}`);
  response = await request(`/index.php?route=en/${ids.event_en_slug}`);
  const enPdf = response.text.match(/uploads\/documents\/([a-f0-9]{32}\.pdf)/)?.[1] ?? '';
  check(Boolean(enPdf) && enPdf !== dePdf && response.text.includes(`uploads/documents/${enPdf}`)
    && !response.text.includes(`uploads/documents/${dePdf}`)
    && (response.text.match(/class="button pdf-button"/g) ?? []).length === 2,
  'Eigenes EN-PDF hat Vorrang vor dem DE-Fallback');

  response = await request(`/index.php?route=admin/pages/edit&id=${ids.event_id}`);
  const deleteCsrf = token(response.text);
  check(response.text.includes('form="pdf-delete-de"') && response.text.includes('id="pdf-delete-de"')
    && response.text.includes('form="pdf-delete-en"') && response.text.includes('id="pdf-delete-en"')
    && response.text.includes('pdf-delete-button')
    && response.text.indexOf('<form id="pdf-delete-de"') > response.text.indexOf('</form>'),
  'PDF-Löschen-Symbole verknüpfen externe Formulare ohne Formularverschachtelung');

  response = await request('/index.php?route=admin/pages/pdf-delete', post(new URLSearchParams({
    id: String(ids.event_id), language: 'en',
  })));
  check(response.httpStatusCode === 419 && fs.existsSync(path.join(documentsDirectory, enPdf)),
    'PDF-Löschen ohne CSRF-Token wird abgelehnt und lässt die Datei unverändert');

  response = await request('/index.php?route=admin/pages/pdf-delete', post(new URLSearchParams({
    csrf_token: deleteCsrf, id: String(ids.event_id), language: 'en',
  })));
  check(response.httpStatusCode === 302 && !fs.existsSync(path.join(documentsDirectory, enPdf)),
    'EN-PDF wird aus der Datenbank und dem Upload-Verzeichnis gelöscht', `${response.httpStatusCode} ${response.errors}`);
  response = await request(`/index.php?route=en/${ids.event_en_slug}`);
  check(response.text.includes(`uploads/documents/${dePdf}`) && !response.text.includes(`uploads/documents/${enPdf}`)
    && (response.text.match(/class="button pdf-button"/g) ?? []).length === 2,
  'Nach dem Löschen des EN-PDFs greift automatisch wieder der DE-Fallback');

  response = await request(`/index.php?route=admin/pages/edit&id=${ids.event_id}`);
  const deDeleteCsrf = token(response.text);
  response = await request('/index.php?route=admin/pages/pdf-delete', post(new URLSearchParams({
    csrf_token: deDeleteCsrf, id: String(ids.event_id), language: 'de',
  })));
  check(response.httpStatusCode === 302 && !fs.existsSync(path.join(documentsDirectory, dePdf)),
    'DE-PDF wird ebenfalls vollständig gelöscht', `${response.httpStatusCode} ${response.errors}`);
  response = await request(`/index.php?route=de/${eventDeSlug}`);
  check(!response.text.includes('class="button pdf-button"'),
    'Ohne hinterlegtes PDF erscheinen keine PDF-Buttons');
  response = await request(`/index.php?route=en/${ids.event_en_slug}`);
  check(!response.text.includes('class="button pdf-button"'),
    'EN zeigt ohne eigenes PDF und ohne DE-Fallback ebenfalls keine PDF-Buttons');

  const rowForTitle = (html, title) => html.split('<tr').slice(1)
    .map((row) => `<tr${row.split('</tr>')[0]}</tr>`)
    .find((row) => row.includes(`<strong>${title}</strong>`)) ?? '';
  const pageIdForTitle = (html, title) => {
    const row = rowForTitle(html, title);
    const marker = 'data-page-id="';
    const start = row.indexOf(marker);
    if (start < 0) return '';
    const end = row.indexOf('"', start + marker.length);
    return end < 0 ? '' : row.slice(start + marker.length, end);
  };
  const titlePosition = (html, title) => html.indexOf(`<strong>${title}</strong>`);
  const movePage = (id, direction, csrfToken) => request('/index.php?route=admin/pages/move', post(new URLSearchParams({
    csrf_token: csrfToken, id, direction, q: '',
  })));

  response = await request('/index.php?route=admin/pages');
  const trainingRow = rowForTitle(response.text, 'Training');
  const palamosRow = rowForTitle(response.text, 'Foilingcamps Palamos mit Skeeta und Onefly');
  const gardaseeRow = rowForTitle(response.text, 'Foilingcamps Gardasee');
  const skeetaRow = rowForTitle(response.text, 'SKEETA Events 2026 mit HessSailcoaching');
  const palamosId = pageIdForTitle(response.text, 'Foilingcamps Palamos mit Skeeta und Onefly');
  const gardaseeId = pageIdForTitle(response.text, 'Foilingcamps Gardasee');
  check(response.httpStatusCode === 200 && trainingRow.includes('data-depth="0"')
    && palamosRow.includes('data-depth="1"') && gardaseeRow.includes('data-depth="1"')
    && skeetaRow.includes('data-depth="1"') && Boolean(palamosId) && Boolean(gardaseeId),
  'Admin-Liste bildet die Seitenhierarchie mit Einrückungstiefen ab');
  check(titlePosition(response.text, 'Training') >= 0
    && titlePosition(response.text, 'Training') < titlePosition(response.text, 'Foilingcamps Palamos mit Skeeta und Onefly')
    && titlePosition(response.text, 'Foilingcamps Palamos mit Skeeta und Onefly') < titlePosition(response.text, 'Foilingcamps Gardasee')
    && titlePosition(response.text, 'Foilingcamps Gardasee') < titlePosition(response.text, 'SKEETA Events 2026 mit HessSailcoaching'),
  'Unterseiten stehen in der richtigen Reihenfolge unter ihrer Elternseite');
  check(!palamosRow.includes('name="direction" value="up"')
    && palamosRow.includes('name="direction" value="down"')
    && gardaseeRow.includes('name="direction" value="up"')
    && gardaseeRow.includes('name="direction" value="down"')
    && skeetaRow.includes('name="direction" value="up"')
    && !skeetaRow.includes('name="direction" value="down"'),
  'Sortierpfeile fehlen an der ersten und letzten Geschwisterposition');
  check(!response.text.includes(ids.event_en_slug) && !response.text.includes('<th>Titel EN</th>')
    && response.text.includes('<em class="page-title-en">'),
  'Slugs sind ausgeblendet und der englische Titel steht kursiv unter dem deutschen');
  check(response.text.includes('class="status-icons"') && response.text.includes('icon-button edit-button')
    && response.text.includes('icon-button delete-button'),
  'Status und Bearbeiten/Löschen verwenden kompakte nebeneinanderliegende Symbole');

  response = await request(`/index.php?route=admin/pages/edit&id=${ids.home_id}`);
  check(response.text.includes('data-depth="1"') && response.text.includes('↳'),
    'Parent-Dropdown rückt untergeordnete Seiten sichtbar ein');

  response = await movePage(gardaseeId, 'up', '');
  check(response.httpStatusCode === 419, 'Sortierung ohne CSRF-Token wird abgelehnt');
  response = await request('/index.php?route=admin/pages');
  const moveCsrf = token(response.text);
  response = await movePage(gardaseeId, 'up', moveCsrf);
  check(response.httpStatusCode === 302, 'Unterseite kann innerhalb ihrer Ebene nach oben verschoben werden', `${response.httpStatusCode} ${response.errors}`);
  response = await request('/index.php?route=admin/pages');
  check(titlePosition(response.text, 'Foilingcamps Gardasee') < titlePosition(response.text, 'Foilingcamps Palamos mit Skeeta und Onefly')
    && titlePosition(response.text, 'Training') < titlePosition(response.text, 'Foilingcamps Gardasee'),
  'Verschieben verändert nur die Geschwisterreihenfolge und erhält die Hierarchie');
  const restoreCsrf = token(response.text);
  response = await movePage(gardaseeId, 'down', restoreCsrf);
  check(response.httpStatusCode === 302, 'Verschieben kann direkt wieder rückgängig gemacht werden', `${response.httpStatusCode} ${response.errors}`);
  response = await request('/index.php?route=admin/pages');
  check(titlePosition(response.text, 'Foilingcamps Palamos mit Skeeta und Onefly') < titlePosition(response.text, 'Foilingcamps Gardasee')
    && titlePosition(response.text, 'Foilingcamps Gardasee') < titlePosition(response.text, 'SKEETA Events 2026 mit HessSailcoaching'),
  'Ausgangsreihenfolge der Unterseiten ist nach dem Rückverschieben wiederhergestellt');

  const rowForEvent = (html) => html.split('<tr').slice(1)
    .map((row) => `<tr${row.split('</tr>')[0]}</tr>`)
    .find((row) => row.includes(`name="id" value="${ids.event_id}"`)) ?? '';
  response = await request('/index.php?route=admin/pages');
  const visibilityCsrf = token(response.text);
  const visibleRow = rowForEvent(response.text);
  check(response.httpStatusCode === 200 && visibleRow.includes('visibility-toggle')
    && visibleRow.includes('title="Seite ausblenden"') && visibleRow.includes('name="published" value="0"'),
  'Seitenliste bietet ein Auge-Symbol zum Ausblenden');
  check(adminCss.includes('tr.page-hidden') && adminCss.includes('color: #7b8794'),
    'Ausgeblendete Listenzeilen haben eine graue Formatierung');

  response = await request('/index.php?route=admin/pages/visibility', post(new URLSearchParams({
    id: String(ids.event_id), published: '0',
  })));
  check(response.httpStatusCode === 419, 'Sichtbarkeitswechsel ohne CSRF-Token wird abgelehnt');

  response = await request('/index.php?route=admin/pages/visibility', post(new URLSearchParams({
    csrf_token: visibilityCsrf, id: String(ids.event_id), published: '0', q: 'Event Test',
  })));
  check(response.httpStatusCode === 302 && (response.headers.location?.[0] ?? '').includes('admin/pages?q=Event%20Test'),
    'Ausblenden speichert und erhält die Admin-Suche', `${response.httpStatusCode} ${response.errors}`);

  response = await request('/index.php?route=admin/pages&q=Event%20Test');
  const hiddenRow = rowForEvent(response.text);
  check(response.httpStatusCode === 200 && hiddenRow.includes('page-hidden')
    && hiddenRow.includes('ausgeblendet') && hiddenRow.includes('title="Seite einblenden"')
    && hiddenRow.includes('name="published" value="1"') && response.text.includes('Die Seite wurde ausgeblendet.'),
  'Ausgeblendete Seite erscheint als graue Zeile mit Einblenden-Symbol');

  response = await request(`/index.php?route=de/${eventDeSlug}`);
  check(response.httpStatusCode === 404, 'Ausgeblendete Seite ist öffentlich nicht mehr erreichbar');

  response = await request('/index.php?route=admin/pages/visibility', post(new URLSearchParams({
    csrf_token: visibilityCsrf, id: String(ids.event_id), published: '1', q: 'Event Test',
  })));
  check(response.httpStatusCode === 302, 'Wiederherstellen der Sichtbarkeit wird gespeichert', `${response.httpStatusCode} ${response.errors}`);

  response = await request(`/index.php?route=de/${eventDeSlug}`);
  check(response.httpStatusCode === 200 && response.text.includes('Event Test'),
    'Eingeblendete Seite ist öffentlich wieder erreichbar');

  response = await request('/index.php?route=admin/pages&q=Event%20Test');
  check(!rowForEvent(response.text).includes('page-hidden'),
    'Wieder eingeblendete Zeile ist nicht mehr als ausgeblendet markiert');

  const createSetupAdmin = (email, name, password, tokenValue = setupToken) => request('/setup.php', post(new URLSearchParams({
    setup_token: tokenValue,
    action: 'create_admin',
    admin_email: email,
    admin_name: name,
    admin_password: password,
    admin_password_confirm: password,
  })));
  const logoutAdmin = async () => {
    const page = await request('/index.php?route=admin');
    return request('/index.php?route=admin/logout', post(new URLSearchParams({ csrf_token: token(page.text) })));
  };
  const loginAdmin = async (email, password) => {
    const page = await request('/index.php?route=admin/login');
    return request('/index.php?route=admin/login', post(new URLSearchParams({
      csrf_token: token(page.text), email, password,
    })));
  };

  response = await request('/setup.php');
  check(response.httpStatusCode === 200 && response.text.includes('4. Admin-Benutzer anlegen'),
    'Setup bietet den wiederholbaren Admin-Schritt', `${response.httpStatusCode} ${response.errors}`);
  const setupButton = (action) => response.text.match(new RegExp(`<button[^>]*name="action" value="${action}"[^>]*>`))?.[0] ?? '';
  check(['diagnose', 'migrate', 'import', 'disable'].every((action) => setupButton(action).includes('formnovalidate'))
    && !setupButton('create_admin').includes('formnovalidate'),
  'Nur der Admin-Schritt erzwingt die Browser-Validierung der Admin-Felder');

  response = await request('/setup.php', post(new URLSearchParams({
    setup_token: setupToken, action: 'migrate', admin_email: '', admin_name: '', admin_password: '', admin_password_confirm: '',
  })));
  check(response.httpStatusCode === 200 && response.text.includes('Datenbankschema ist angelegt beziehungsweise aktuell.'),
    'Migration funktioniert ohne Daten aus dem Admin-Schritt', `${response.httpStatusCode} ${response.errors}`);

  response = await createSetupAdmin('wrong@example.com', 'Wrong Token', 'wrong-password-123', 'wrong-setup-token');
  check(response.httpStatusCode === 403, 'Setup-Admin ohne korrektes Token wird abgelehnt');

  response = await createSetupAdmin('noname@example.com', '', 'noname-password-123');
  check(response.text.includes('Bitte geben Sie einen Namen ein.'),
    'Admin-Anlage ohne Namen wird serverseitig abgelehnt', `${response.httpStatusCode} ${response.errors}`);

  response = await createSetupAdmin('second@example.com', 'Second Admin', 'second-password-123');
  check(response.httpStatusCode === 200 && response.text.includes('Admin-Benutzer wurde angelegt'),
    'Erster zusätzlicher Admin wird trotz vorhandenem Admin angelegt', `${response.httpStatusCode} ${response.errors}`);

  response = await createSetupAdmin('third@example.com', 'Third Admin', 'third-password-123');
  check(response.httpStatusCode === 200 && response.text.includes('Admin-Benutzer wurde angelegt'),
    'Weiterer Admin wird im selben Setup angelegt', `${response.httpStatusCode} ${response.errors}`);

  response = await createSetupAdmin('second@example.com', 'Duplicate Admin', 'replacement-password-123');
  check(response.text.includes('Für diese E-Mail-Adresse existiert bereits ein Admin-Benutzer'),
    'Doppelte E-Mail-Adresse wird nicht überschrieben', `${response.httpStatusCode} ${response.errors}`);

  await logoutAdmin();
  response = await loginAdmin('second@example.com', 'second-password-123');
  check(response.httpStatusCode === 302, 'Erster zusätzlicher Admin kann sich anmelden', `${response.httpStatusCode} ${response.errors}`);

  await logoutAdmin();
  response = await loginAdmin('second@example.com', 'replacement-password-123');
  check(response.httpStatusCode !== 302 && response.text.includes('E-Mail-Adresse oder Passwort ist falsch'),
    'Dublette überschreibt das vorhandene Passwort nicht', `${response.httpStatusCode} ${response.errors}`);

  response = await loginAdmin('third@example.com', 'third-password-123');
  check(response.httpStatusCode === 302, 'Zweiter zusätzlicher Admin kann sich anmelden', `${response.httpStatusCode} ${response.errors}`);

  await logoutAdmin();
  response = await loginAdmin('admin@example.com', 'test-password-123');
  check(response.httpStatusCode === 302, 'Ursprünglicher Admin-Zugang bleibt unverändert', `${response.httpStatusCode} ${response.errors}`);

  const saveProfile = (csrfToken, name, email, password = '') => request('/index.php?route=admin/profile', post(new URLSearchParams({
    csrf_token: csrfToken, name, email, password,
  })));

  response = await request('/index.php?route=admin/profile');
  const profileCsrf = token(response.text);
  check(response.httpStatusCode === 200 && response.text.includes('class="admin-user-name"')
    && response.text.includes('name="name"') && response.text.includes('name="email"')
    && response.text.includes('name="password"') && response.text.includes('value="Test Admin"'),
  'Benutzername öffnet die Profilseite mit allen Bearbeitungsfeldern', `${response.httpStatusCode} ${response.errors}`);
  check(!response.text.includes('name="password_confirm"') && !response.text.includes('data-confirm'),
    'Profilbearbeitung erfolgt ohne separates Bestätigungsfeld');

  response = await saveProfile('', 'Profile Admin', 'profile@example.com');
  check(response.httpStatusCode === 419, 'Profiländerung ohne CSRF-Token wird abgelehnt');

  response = await saveProfile(profileCsrf, 'Profile Admin', 'profile@example.com');
  check(response.httpStatusCode === 302 && (response.headers.location?.[0] ?? '').includes('admin/profile'),
    'Name und E-Mail werden direkt gespeichert', `${response.httpStatusCode} ${response.errors}`);
  response = await request('/index.php?route=admin/profile');
  check(response.text.includes('value="Profile Admin"') && response.text.includes('value="profile@example.com"')
    && response.text.includes('Ihr Profil wurde aktualisiert.'),
  'Profilseite zeigt die gespeicherten Daten und Erfolgsmeldung');

  await logoutAdmin();
  response = await loginAdmin('profile@example.com', 'test-password-123');
  check(response.httpStatusCode === 302, 'Leeres Passwortfeld erhält das bisherige Passwort', `${response.httpStatusCode} ${response.errors}`);

  response = await request('/index.php?route=admin/profile');
  const passwordCsrf = token(response.text);
  response = await saveProfile(passwordCsrf, 'Profile Admin', 'profile@example.com', 'new-profile-password-123');
  check(response.httpStatusCode === 302, 'Neues Passwort wird direkt gespeichert', `${response.httpStatusCode} ${response.errors}`);
  await logoutAdmin();
  response = await loginAdmin('profile@example.com', 'new-profile-password-123');
  check(response.httpStatusCode === 302, 'Login mit neuer E-Mail und neuem Passwort funktioniert', `${response.httpStatusCode} ${response.errors}`);

  await logoutAdmin();
  response = await loginAdmin('profile@example.com', 'test-password-123');
  check(response.httpStatusCode !== 302 && response.text.includes('E-Mail-Adresse oder Passwort ist falsch'),
    'Das alte Passwort wird nach der Änderung abgelehnt');

  response = await loginAdmin('profile@example.com', 'new-profile-password-123');
  check(response.httpStatusCode === 302, 'Profil-Admin kann für die Dublettenprüfung wieder anmelden');
  response = await request('/index.php?route=admin/profile');
  const duplicateProfileCsrf = token(response.text);
  response = await saveProfile(duplicateProfileCsrf, 'Profile Admin', 'second@example.com');
  check(response.text.includes('Diese E-Mail-Adresse wird bereits von einem anderen Admin-Benutzer verwendet')
    && response.text.includes('value="second@example.com"'),
  'Doppelte E-Mail-Adresse wird mit Formularfehler abgelehnt');
  response = await request('/index.php?route=admin/profile');
  check(response.text.includes('value="profile@example.com"'),
    'Fehlerhafte Profiländerung lässt die gespeicherte E-Mail unverändert');

  response = await request('/setup.php', post(new URLSearchParams({ setup_token: setupToken, action: 'disable' })));
  check(response.httpStatusCode === 200 && response.text.includes('Setup ist deaktiviert'),
    'Setup kann nach allen Admin-Anlagen deaktiviert werden', `${response.httpStatusCode} ${response.errors}`);
  response = await request('/setup.php');
  check(response.httpStatusCode === 404, 'Deaktiviertes Setup ist nicht mehr erreichbar');
} catch (error) {
  failures++;
  console.error('FAIL Content-HTTP-Test abgebrochen:', error);
  if (error.stdout) console.error(error.stdout);
  if (error.stderr) console.error(error.stderr);
} finally {
  if (server) { try { await server[Symbol.asyncDispose](); } catch {} }
  if (uploadedTestImage) {
    const uploadPath = path.join(root, 'public/uploads/headers', uploadedTestImage);
    if (fs.existsSync(uploadPath)) fs.unlinkSync(uploadPath);
  }
  if (fs.existsSync(ogDirectory)) {
    for (const entry of fs.readdirSync(ogDirectory, { withFileTypes: true })) {
      if (!entry.isFile()) continue;
      const filePath = path.join(ogDirectory, entry.name);
      if (!previousOgFiles.has(entry.name)) {
        fs.unlinkSync(filePath);
      } else {
        const previousContent = previousOgFiles.get(entry.name);
        if (!fs.readFileSync(filePath).equals(previousContent)) fs.writeFileSync(filePath, previousContent);
      }
    }
    for (const [filename, previousContent] of previousOgFiles) {
      const filePath = path.join(ogDirectory, filename);
      if (!fs.existsSync(filePath)) fs.writeFileSync(filePath, previousContent);
    }
    if (!ogDirectoryExisted && fs.readdirSync(ogDirectory).length === 0) fs.rmdirSync(ogDirectory);
  }
  if (fs.existsSync(documentsDirectory)) {
    for (const entry of fs.readdirSync(documentsDirectory, { withFileTypes: true })) {
      if (!entry.isFile()) continue;
      const filePath = path.join(documentsDirectory, entry.name);
      if (!previousDocumentFiles.has(entry.name)) {
        fs.unlinkSync(filePath);
      } else {
        const previousContent = previousDocumentFiles.get(entry.name);
        if (!fs.readFileSync(filePath).equals(previousContent)) fs.writeFileSync(filePath, previousContent);
      }
    }
    for (const [filename, previousContent] of previousDocumentFiles) {
      const filePath = path.join(documentsDirectory, filename);
      if (!fs.existsSync(filePath)) fs.writeFileSync(filePath, previousContent);
    }
    if (!documentsDirectoryExisted && fs.readdirSync(documentsDirectory).length === 0) fs.rmdirSync(documentsDirectory);
  }
  restoreEnv();
  restoreSetupLock();
}

console.log(`\n${checks} Content-HTTP-Prüfungen, ${failures} Fehler.`);
process.exit(failures > 0 ? 1 : 0);
