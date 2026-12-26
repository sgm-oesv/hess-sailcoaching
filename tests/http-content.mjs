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
let failures = 0;
let checks = 0;
let server;
let uploadedTestImage = null;
const check = (condition, message, details = '') => {
  checks++;
  if (condition) console.log(`OK   ${message}`);
  else { failures++; console.log(`FAIL ${message}${details ? ` – ${details}` : ''}`); }
};
const restoreEnv = () => {
  if (previousEnv === null) { if (fs.existsSync(envPath)) fs.unlinkSync(envPath); }
  else fs.writeFileSync(envPath, previousEnv);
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
  fs.writeFileSync(envPath, [
    'APP_ENV=testing',
    'APP_BASE_URL=http://localhost',
    'DB_DRIVER=sqlite',
    'DB_SQLITE_PATH=storage/content-test.sqlite',
    'MAIL_TRANSPORT=log',
    'MAIL_LOG_PATH=storage/content-mail.log',
    'MAIL_FROM_ADDRESS=no-reply@example.com',
    'MAIL_FROM_NAME=Hess Sailcoaching',
    '',
  ].join('\n'));
  runPhp('scripts/seed.php');
  runPhp('tests/content-admin.php');

  const php = new PHP(await loadNodeRuntime('8.3', { emscriptenOptions: { processId: process.pid } }));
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

  response = await request('/index.php?route=de/training');
  check(response.httpStatusCode === 200 && response.text.includes('Foilingcamps Palamos') && response.text.includes('Foilingcamps Gardasee'), 'Trainingsseite zeigt ihre Unterseiten');

  const eventRoute = `en/${ids.event_en_slug}`;
  response = await request(`/index.php?route=${eventRoute}`);
  check(response.httpStatusCode === 200 && response.text.includes('Notice for Palamos November 15,2026 to May 17, 2027'), 'Originalseite EN mit langem Slug wird gerendert', response.errors);
  check(response.text.includes('Palamos, Club de Vela Palamos') && response.text.includes('Nov 15, 2026'), 'Veranstaltungsort und Termin erscheinen');
  check(response.text.includes('Event registration') && response.text.includes('name="consent"'), 'Anmeldemaske ist auf der Originalseite aktiv');
  check(response.text.includes('assets/documents/') && response.text.includes('.pdf'), 'PDF-Ausschreibung ist lokal verlinkt');
  check(!response.text.match(/<title>[^<]*Zoom8 Sailing \/ Hess Sail Coaching/), 'Alter TYPO3-Titelzusatz ist nicht mehr im Seitentitel');
  const registrationToken = token(response.text);
  const started = response.text.match(/name="form_started" value="(\d+)"/)?.[1] ?? '';

  await new Promise((resolve) => setTimeout(resolve, 2100));
  const registration = new URLSearchParams({
    csrf_token: registrationToken, page_id: String(ids.event_id), language: 'en', form_started: started,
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
  response = await request('/index.php?route=admin/pages');
  check(response.httpStatusCode === 200 && response.text.includes('Ausschreibung Reschensee') && response.text.includes('About Stefan Hess'), 'Seitenübersicht enthält importierte DE/EN-Inhalte');

  response = await request('/index.php?route=admin/settings');
  check(response.httpStatusCode === 200 && response.text.includes('hess_sailcoaching@icloud.com'), 'Einstellungsformular enthält Import-Empfänger');
  csrf = token(response.text);
  const settings = new URLSearchParams();
  settings.append('csrf_token', csrf);
  settings.append('registration_recipient', 'new-office@example.com');
  settings.append('footer_de', '<p>Neuer Testfooter</p><script>alert(1)</script>');
  settings.append('footer_en', '<p>New test footer</p>');
  settings.append('consent_text_de', 'Test-Einwilligung DE *');
  settings.append('consent_text_en', 'Test consent EN *');
  settings.append('social_platform[]', 'facebook');
  settings.append('social_url[]', 'https://www.facebook.com/HessSailcoaching');
  settings.append('social_platform[]', 'instagram');
  settings.append('social_url[]', 'https://www.instagram.com/hesssailcoaching');
  response = await request('/index.php?route=admin/settings', post(settings));
  check(response.httpStatusCode === 302 && (response.headers.location?.[0] ?? '').includes('admin/settings'), 'Allgemeine Einstellungen werden gespeichert', `${response.httpStatusCode} ${response.errors}`);

  response = await request('/index.php?route=de/home');
  check(response.text.includes('Neuer Testfooter') && !response.text.includes('<script>alert(1)</script>'), 'Footer wird aktualisiert und Skripte werden entfernt');
  check(response.text.includes('instagram.com/hesssailcoaching'), 'Neues Social-Media-Symbol erscheint rechts unten');

  response = await request(`/index.php?route=admin/pages/edit&id=${ids.home_id}`);
  check(response.httpStatusCode === 200 && response.text.includes('name="content_de"') && response.text.includes('name="header_en"'), 'Seiteneditor enthält DE/EN-Inhalt und Header-Uploads');
  csrf = token(response.text);
  const page = new URLSearchParams({
    csrf_token: csrf, id: String(ids.home_id), parent_id: '', page_type: 'page', position: '1',
    is_published: '1', show_in_menu: '1', event_start: '', event_end: '', location: '',
    title_de: 'Home Test', slug_de: 'home', meta_description_de: 'Test DE',
    content_de: '<p>Aktualisiert im Admin</p><script>alert(2)</script>',
    title_en: 'Home Test EN', slug_en: 'home', meta_description_en: 'Test EN',
    content_en: '<p>Updated in admin</p>',
  });
  response = await request('/index.php?route=admin/pages/save', post(page));
  check(response.httpStatusCode === 302 && (response.headers.location?.[0] ?? '').includes('admin/pages/edit'), 'Seite wird über den Admin-Editor gespeichert', `${response.httpStatusCode} ${response.errors} ${response.text.slice(0, 200)}`);

  response = await request('/index.php?route=de/home');
  check(response.text.includes('Home Test') && response.text.includes('Aktualisiert im Admin') && !response.text.includes('<script>alert(2)</script>'), 'Geänderte DE-Inhalte erscheinen sicher auf der Website');
  response = await request('/index.php?route=en/home');
  check(response.text.includes('Home Test EN') && response.text.includes('Updated in admin'), 'Geänderte EN-Inhalte erscheinen auf der Website');

  response = await request(`/index.php?route=admin/pages/edit&id=${ids.home_id}`);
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
  restoreEnv();
}

console.log(`\n${checks} Content-HTTP-Prüfungen, ${failures} Fehler.`);
process.exit(failures > 0 ? 1 : 0);
