import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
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
const ogDirectory = path.join(root, 'public/uploads/og');
const ogDirectoryExisted = fs.existsSync(ogDirectory);
const previousOgFiles = new Map();
if (ogDirectoryExisted) {
  for (const entry of fs.readdirSync(ogDirectory, { withFileTypes: true })) {
    if (entry.isFile()) previousOgFiles.set(entry.name, fs.readFileSync(path.join(ogDirectory, entry.name)));
  }
}
let failures = 0;
let checks = 0;
let server;

const check = (condition, message, details = '') => {
  checks++;
  if (condition) {
    console.log(`OK   ${message}`);
  } else {
    failures++;
    console.log(`FAIL ${message}${details ? ` – ${details}` : ''}`);
  }
};

const writeTestEnv = () => {
  fs.writeFileSync(envPath, [
    'APP_ENV=testing',
    'APP_BASE_URL=http://localhost',
    'DB_DRIVER=sqlite',
    'DB_SQLITE_PATH=storage/http-test.sqlite',
    'MAIL_TRANSPORT=log',
    'MAIL_LOG_PATH=storage/http-mail.log',
    'MAIL_FROM_ADDRESS=no-reply@example.com',
    'MAIL_FROM_NAME=Hess Sailcoaching',
    'SESSION_LIFETIME=3600',
    '',
  ].join('\n'));
};

const restoreEnv = () => {
  if (previousEnv === null) {
    if (fs.existsSync(envPath)) fs.unlinkSync(envPath);
  } else {
    fs.writeFileSync(envPath, previousEnv);
  }
};

const post = (fields) => ({
  method: 'POST',
  headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
  body: new TextEncoder().encode(new URLSearchParams(fields).toString()),
});

const token = (html) => html.match(/name="csrf_token" value="([a-f0-9]+)"/)?.[1] ?? '';

try {
  writeTestEnv();
  execFileSync(process.execPath, ['.tools/php-wasm/run.mjs', 'tests/http-setup.php'], {
    cwd: root,
    stdio: 'pipe',
    encoding: 'utf8',
    timeout: 120000,
  });

  const php = new PHP(await loadNodeRuntime(process.env.PHP_VERSION ?? '8.3', {
    emscriptenOptions: { processId: process.pid },
  }));
  await php.mount('/workspace', createNodeFsMountHandler(root));
  php.chdir('/workspace');
  server = new PHPRequestHandler({
    php,
    documentRoot: '/workspace/public',
    absoluteUrl: 'http://localhost',
  });

  const request = async (url, options = {}) => server.request({ url, ...options });
  const ids = JSON.parse(fs.readFileSync(path.join(root, 'storage/http-test-ids.json'), 'utf8'));

  let response = await request('/index.php?route=admin');
  check(response.httpStatusCode === 302 && (response.headers.location?.[0] ?? '').includes('admin/login'), 'Adminbereich ist ohne Login geschützt');

  response = await request('/index.php?route=de/home');
  check(response.httpStatusCode === 200 && response.text.includes('Willkommen bei Hess Sailcoaching'), 'DE-Startseite wird gerendert', response.errors);
  check(response.text.includes('Gardasee Camp'), 'Veranstaltungskarte erscheint auf der Startseite');

  response = await request('/index.php?route=en/training/lake-garda');
  check(response.httpStatusCode === 200 && response.text.includes('Lake Garda Camp'), 'EN-Veranstaltungsseite wird gerendert', response.errors);
  check(response.text.includes('Event registration') && response.text.includes('name="consent"'), 'Anmeldemaske und Consent erscheinen');
  const registrationToken = token(response.text);
  const started = response.text.match(/name="form_started" value="(\d+)"/)?.[1] ?? '';
  const renderedPageId = response.text.match(/name="page_id" value="(\d+)"/)?.[1] ?? '';
  check(registrationToken.length === 64 && started !== '', 'CSRF-Token und Formular-Zeitpunkt vorhanden');
  check(renderedPageId === String(ids.event_id), 'Anmeldeformular enthält die echte Seiten-ID', `erwartet ${ids.event_id}, erhalten ${renderedPageId}`);

  response = await request('/index.php?route=register', post({ page_id: String(ids.event_id) }));
  check(response.httpStatusCode === 419, 'Registrierung ohne CSRF-Token wird abgelehnt');

  await new Promise((resolve) => setTimeout(resolve, 2100));
  response = await request('/index.php?route=register', post({
    csrf_token: registrationToken,
    page_id: renderedPageId,
    language: 'en',
    form_started: started,
    name: 'Max Mustermann',
    email: 'max@example.com',
    address: 'Musterweg 1\n1010 Wien',
    birth_date: '1990-01-01',
    boat_class: 'Skeeta',
    preferred_date: 'Entire period',
    charter_boat: '1',
    consent: '1',
    website: '',
  }));
  check(response.httpStatusCode === 302 && (response.headers.location?.[0] ?? '').includes('sent=1'), 'Gültige Anmeldung leitet zur Erfolgsseite weiter', `${response.httpStatusCode} ${response.errors} ${response.text.slice(0, 300)}`);

  response = await request('/index.php?route=en/training/lake-garda&sent=1');
  check(response.httpStatusCode === 200 && response.text.includes('Thank you! Your registration has been submitted.'), 'Erfolgsmeldung wird angezeigt', response.errors);
  check(response.text.includes('registration-confirmation') && !response.text.includes('<form class="registration-form"'),
    'Bestätigung ersetzt die Formularfelder im Anmeldebereich');
  response = await request('/index.php?route=en/training/lake-garda&sent=1');
  check(response.text.includes('registration-confirmation') && !response.text.includes('<form class="registration-form"'),
    'Bestätigung bleibt beim Neuladen erhalten, ohne das Formular wieder anzuzeigen');

  const mailLines = fs.readFileSync(path.join(root, 'storage/http-mail.log'), 'utf8').trim().split('\n').filter(Boolean);
  const mails = mailLines.map((line) => JSON.parse(line));
  check(mails.length === 2, 'Zwei E-Mails wurden protokolliert', String(mails.length));
  check(mails.some((mail) => mail.to === 'office@example.com') && mails.some((mail) => mail.to === 'max@example.com'), 'Empfänger und Bestätigungsadresse stimmen');

  response = await request('/index.php?route=admin/login');
  const loginToken = token(response.text);
  response = await request('/index.php?route=admin/login', post({
    csrf_token: loginToken,
    email: 'admin@example.com',
    password: 'test-password-123',
  }));
  check(response.httpStatusCode === 302 && (response.headers.location?.[0] ?? '').includes('/admin'), 'Admin-Login erfolgreich');

  response = await request('/index.php?route=admin');
  check(response.httpStatusCode === 200 && response.text.includes('Übersicht') && response.text.includes('Max Mustermann'), 'Admin-Dashboard zeigt die Anmeldung', response.errors);

  response = await request('/index.php?route=admin/registrations');
  check(response.httpStatusCode === 200 && response.text.includes('Max Mustermann') && response.text.includes('office@example.com') === false, 'Anmeldeübersicht wird gerendert', response.errors);

  response = await request('/index.php?route=admin/registrations/export');
  check(response.httpStatusCode === 200 && response.text.includes('Max Mustermann') && (response.headers['content-type']?.[0] ?? '').includes('text/csv'), 'CSV-Export enthält die Anmeldung');

  response = await request('/index.php?route=admin/settings');
  check(response.httpStatusCode === 200 && response.text.includes('office@example.com') && response.text.includes('facebook'), 'Einstellungsseite zeigt Empfänger und Social Media', response.errors);

  response = await request('/index.php?route=admin/registrations');
  const registrationId = response.text.match(/admin\/registrations\/view\?id=(\d+)/)?.[1] ?? '';
  const deleteToken = token(response.text);
  check(registrationId !== '' && response.text.includes('admin/registrations/delete')
    && response.text.includes('data-confirm="Anmeldung #'), 'Anmeldeliste bietet Löschen mit Bestätigungsdialog');

  response = await request(`/index.php?route=admin/registrations/view&id=${registrationId}`);
  check(response.httpStatusCode === 200 && response.text.includes('admin/registrations/delete')
    && response.text.includes('data-confirm="Anmeldung #'), 'Detailansicht bietet Löschen mit Bestätigungsdialog');

  response = await request(`/index.php?route=admin/registrations/delete&id=${registrationId}`);
  check(response.httpStatusCode === 405, 'Löschen ist nur per POST erlaubt');
  response = await request(`/index.php?route=admin/registrations/view&id=${registrationId}`);
  check(response.httpStatusCode === 200, 'Ein GET-Löschaufruf entfernt die Anmeldung nicht');

  response = await request('/index.php?route=admin/registrations/delete', post({ id: registrationId }));
  check(response.httpStatusCode === 419, 'Löschen ohne CSRF-Token wird abgelehnt');
  response = await request('/index.php?route=admin/registrations/delete', post({
    csrf_token: deleteToken,
    id: registrationId,
  }));
  check(response.httpStatusCode === 302 && (response.headers.location?.[0] ?? '').includes('admin/registrations'),
    'Anmeldung wird mit gültigem CSRF-Token gelöscht');

  response = await request('/index.php?route=admin/registrations');
  check(!response.text.includes('Max Mustermann') && response.text.includes('endgültig gelöscht'),
    'Gelöschte Anmeldung verschwindet aus der Übersicht');
  response = await request(`/index.php?route=admin/registrations/view&id=${registrationId}`);
  check(response.httpStatusCode === 404, 'Gelöschte Anmeldung ist in der Detailansicht nicht mehr erreichbar');

  response = await request('/index.php?route=de/gibt-es-nicht');
  check(response.httpStatusCode === 404 && response.text.includes('Seite nicht gefunden'), 'Unbekannte Seite liefert 404');
} catch (error) {
  failures++;
  console.error('FAIL HTTP-Testlauf abgebrochen:', error);
} finally {
  if (server) {
    try { await server[Symbol.asyncDispose](); } catch {}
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
  restoreEnv();
}

console.log(`\n${checks} HTTP-Prüfungen, ${failures} Fehler.`);
process.exit(failures > 0 ? 1 : 0);
