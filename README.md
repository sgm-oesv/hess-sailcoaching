# Hess Sailcoaching – Mini-CMS

Responsiver Relaunch der öffentlichen Website **hess-sailcoaching.com** als eigenständiges PHP/MySQL-Mini-CMS. Die vorhandenen öffentlichen Inhalte wurden als DE/EN-Seitenpaare übernommen und werden lokal aus dieser Anwendung ausgeliefert.

## Funktionsumfang

- **19 kanonische Seiten mit 38 Sprachversionen** (DE/EN), davon 12 Veranstaltungen.
- Seitentitel, Slug, Meta-Beschreibung, HTML-Inhalt und **eigenes Headerbild je Seite und Sprache**.
- Veranstaltungen mit Start, Ende, Ort und optionaler, separat gerenderter **Anmeldemaske**.
- Anmeldefelder entsprechend der Bestandsseite: Name, Adresse, E-Mail, Geburtsdatum, Bootsklasse, Charterboot und Wunschtermin – ergänzt um eine Pflicht-Einwilligung.
- Anmeldungen werden **zuerst in MySQL gespeichert**. Danach werden eine Benachrichtigung an die im Admin hinterlegte Adresse und eine Bestätigung an die anmeldende Person versendet.
- Admin-Übersicht mit Filter, Detailansicht, **CSV-Export** und erneutem E-Mail-Versand. Fehler werden pro E-Mail protokolliert.
- Allgemeine Einstellungen für **Footer DE/EN**, Einwilligungstexte, Standard-Headerbild, Anmelde-Empfänger und beliebig viele **Social-Media-Symbole rechts unten**.
- Lokal importierte Bilder, Logo, Favicon und **19 PDF-Ausschreibungen**. Die neue Website benötigt die alte TYPO3-Installation für diese Assets nicht mehr.
- Responsive Navigation, Dropdowns, Veranstaltungskarten und mobiles Menü ohne externe Frontend-Bibliotheken.

## Anforderungen für den Produktivbetrieb

- PHP **8.1 oder neuer** (empfohlen: 8.3) mit `pdo_mysql`, `pdo`, `openssl`, `mbstring`, `dom`, `fileinfo` und `session`.
- Optional `tidy` für die HTML-Tidy-Erweiterung; ohne sie übernimmt die vorhandene DOM-Verarbeitung die Reparatur.
- Optional `gd` oder `imagick` für die generierten Open-Graph-Bildvarianten; ohne beide wird das jeweilige Originalbild verwendet.
- MySQL **8+** oder MariaDB **10.4+**.
- Composer für `phpmailer/phpmailer`.
- Apache mit `mod_rewrite` oder eine equivalente Rewrite-Regel.
- SMTP-Postfach oder transaktionaler SMTP-Dienst.
- HTTPS im Produktivbetrieb.

Node.js wird **nicht** für die Produktivwebsite benötigt. Es wird nur für optionale HTTP-Tests und die lokale WASM-Preview verwendet.

## Installation

1. Abhängigkeiten installieren:

   ```bash
   composer install --no-dev --optimize-autoloader
   ```

2. Konfiguration anlegen und Werte eintragen:

   ```bash
   cp .env.example .env
   ```

   Wichtig sind insbesondere `APP_BASE_URL`, die MySQL-Zugangsdaten sowie die SMTP-Einstellungen. `.env` ist in `.gitignore` enthalten und darf nicht veröffentlicht werden.

3. Den **Document Root des Webservers auf `public/`** zeigen lassen. Bei Apache ist die mitgelieferte `public/.htaccess` für saubere URLs vorgesehen. Nur `public/` soll öffentlich erreichbar sein; `src/`, `config/`, `database/`, `storage/` und `.env` gehören nicht in einen öffentlichen Pfad.

4. Schreibrechte für den PHP-Prozess setzen:

   ```text
   public/uploads/headers/
   public/uploads/og/
   storage/logs/
   storage/cache/
   ```

5. Datenbankschema und mitgelieferte Inhalte importieren:

   ```bash
   php scripts/migrate.php
   php scripts/seed.php
   ```

   Der Seed ist für unveränderte Input-Daten wiederholbar: Vorhandene Seiten werden über ihren DE-Slug aktualisiert statt dupliziert.

6. Ersten Admin anlegen:

   ```bash
   php scripts/create-admin.php admin@example.com "Stefan Hess"
   ```

   Ohne `ADMIN_PASSWORD` wird ein einmaliges zufälliges Passwort ausgegeben. Alternativ kann `ADMIN_PASSWORD` in der Server-Umgebung gesetzt werden. Der Login liegt unter `/admin`.

   Alternativ kann das ausdrücklich bereitgestellte, token-geschützte Web-Setup unter `/setup.php` verwendet werden. Voraussetzung ist ein `SETUP_TOKEN` mit mindestens 32 Zeichen in der `.env` und eine nicht vorhandene `storage/setup.lock`. Unter **„4. Admin-Benutzer anlegen“** können mehrere Benutzer nacheinander erstellt werden; eine bereits vorhandene E-Mail-Adresse wird nicht überschrieben. Erst nach dem Anlegen aller gewünschten Zugänge das Setup deaktivieren und anschließend `public/setup.php` sowie `SETUP_TOKEN` entfernen.

   Passwort zurücksetzen:

   ```bash
   php scripts/create-admin.php admin@example.com "Stefan Hess" --reset-password
   ```

## SMTP und E-Mail-Versand

Die Empfängeradresse für neue Anmeldungen wird im Admin unter **Einstellungen** gepflegt. Absender und SMTP-Zugang gehören aus Sicherheitsgründen in `.env` beziehungsweise in die Server-Umgebung:

| Variable | Bedeutung |
|---|---|
| `MAIL_TRANSPORT` | `smtp` für Produktivbetrieb; `log` nur für lokale Entwicklung |
| `MAIL_FROM_ADDRESS` | Vom SMTP-Anbieter freigegebene Absenderadresse |
| `MAIL_FROM_NAME` | Angezeigter Absendername |
| `SMTP_HOST` | SMTP-Server |
| `SMTP_PORT` | Üblicherweise 587 für STARTTLS oder 465 für SSL |
| `SMTP_SECURE` | `tls`, `ssl` oder leer/`none` |
| `SMTP_USERNAME` | SMTP-Benutzername, falls Authentifizierung nötig |
| `SMTP_PASSWORD` | SMTP-Passwort, niemals in Git committen |
| `MAIL_LOG_PATH` | Zieldatei bei `MAIL_TRANSPORT=log` |

**Wichtig:** `log` und `array` versenden keine echten E-Mails. Vor dem Go-live einen Test mit echtem SMTP auf einer Staging-Umgebung durchführen. Absenderdomain, SPF/DKIM und die Freigabe der Absenderadresse beim Provider prüfen.

## Admin-Bedienung

- **Mein Profil:** Ein Klick auf den Benutzernamen im Admin-Header öffnet die Profilseite. Name und E-Mail-Adresse sowie optional ein neues Passwort können dort direkt gespeichert werden; ein leeres Passwortfeld lässt das bisherige Passwort unverändert. Die Aktion verwendet den vorhandenen Login und CSRF-Schutz, ohne separates Bestätigungsfenster.
- **Seiten:** neue Seiten/Veranstaltungen anlegen, Hierarchie und Menüposition pflegen und DE/EN-Inhalte getrennt bearbeiten. Parent-Dropdown und Admin-Liste zeigen untergeordnete Seiten eingerückt unter ihrer Elternseite. Die Liste zeigt den deutschen Titel mit kursivem englischem Titel darunter, keine Slugs und kompakte Symbolaktionen. Das Auge-Symbol blendet eine Seite direkt ein oder aus; ausgeblendete Zeilen werden grau dargestellt. Über Auf-/Ab-Pfeile lassen sich Seiten innerhalb ihrer Geschwisterebene sortieren; an der ersten beziehungsweise letzten Position entfällt der jeweilige Pfeil. Der Checkbox-Status im Bearbeitungsformular bleibt ebenfalls verfügbar.
- **Editor:** Seiteninhalte und Footer DE/EN haben einen einfachen Rich-Text-Editor mit Fett, Kursiv, Links, geordneten/ungeordneten Listen und einfachen Tabellen; die Formatierungsleiste bleibt beim Scrollen unterhalb des Admin-Headers sichtbar; ohne JavaScript bleibt das HTML-Textarea nutzbar. Datumsfelder, Ort und die Anmeldeoption erscheinen nur bei einer **Veranstaltungsseite** und werden beim Speichern einer Inhaltsseite serverseitig verworfen. Seiteninhalte werden beim Speichern zuerst mit der Allowlist bereinigt und danach mit PHP Tidy beziehungsweise dem DOM-Fallback repariert und formatiert.
- **Admin-Suche:** Die Seitenliste filtert über das Suchfeld nach DE/EN-Titel, Slug, Seitentyp, Ort und Status.
- **Teilnahmehinweise:** Der Button **„HG:orange“** im Seiteninhalt-Editor rahmt den aktuellen Absatz mit `class="participation-guidelines"` ein und entfernt die Markierung bei erneuter Auswahl.
- **Headerbilder:** pro Sprachversion hochladen; JPEG, PNG, WebP und GIF bis 5 MB. Dateiname und MIME-Typ werden serverseitig geprüft. Für Social Sharing werden nach Möglichkeit JPEG-Varianten mit **1200×630** (Open Graph) und **1200×675** (Twitter/X) erzeugt.
- **Anmeldemaske:** bei einer Veranstaltung die Checkbox **„Anmeldeformular auf dieser Seite anzeigen“** aktivieren.
- **Einstellungen:** Footer, Einwilligungstext, Standard-Header, Anmelde-Empfänger und Social-Media-Linkliste ändern. Der Bereich **Open Graph & Social Sharing** enthält Site-Name, Standard-Titel, Standard-Beschreibung, optionalen Twitter/X-Namen und ein Standard-OG-Bild.
- **Anmeldungen:** suchen/filtern, Details lesen, CSV exportieren und bei einem Mailfehler erneut senden.

Redaktionelles HTML wird mit einer Allowlist bereinigt. Skripte, Event-Handler, iframes und gefährliche URL-Schemata werden entfernt.

### Open Graph und Social Sharing

Die öffentlichen Seiten geben kanonische URLs sowie Open-Graph- und Twitter/X-Meta-Tags aus. Die Bildauswahl folgt dieser Reihenfolge: **Headerbild der Seite → Standard-OG-Bild → Standard-Headerbild → Logo**. Fehlende oder ungültige lokale Bilder werden übersprungen. Externe HTTP(S)-Bilder werden nicht vom Server geladen.

Lokale Bilder werden bei Bedarf unter `public/uploads/og/` als zentriert zugeschnittene JPEG-Dateien mit 1200×630 beziehungsweise 1200×675 Pixeln erzeugt. Dafür wird GD oder Imagick verwendet; ist keins davon verfügbar oder schlägt die Verarbeitung fehl, bleibt das Originalbild mit seinen tatsächlichen Abmessungen als Fallback erhalten. Die generierten Dateien sind keine Datenbankänderungen und können bei Bedarf neu erzeugt werden.

## Tests

### PHP und Fachlogik

```bash
php tests/lint.php
php tests/run.php
```

`tests/run.php` verwendet eine separate SQLite-Testdatenbank und den `array`-Mailtransport. Dafür wird lokal `pdo_sqlite` benötigt; produktiv bleibt MySQL die Ziel-Datenbank. Die Tests decken auch HTML-Tidy, die OG-Bildgenerierung und -Fallbacks, Meta-Tags sowie die Bereinigung eigener temporärer Testdateien ab.

### Content und Assets

```bash
node tests/validate-content.mjs
node --check public/assets/js/app.js
```

### HTTP-Abläufe

Voraussetzung: Node.js 24.18+ und die dev-Abhängigkeiten aus `package.json`:

```bash
npm install
node tests/http.mjs
node tests/http-content.mjs
```

Die HTTP-Tests sichern eine vorhandene `.env` und stellen sie danach wieder her. Sie decken unter anderem Login, CSRF, DE/EN-Seiten, Registrierung, beide E-Mail-Wege, Admin-Einstellungen einschließlich OG-Validierung, Seiten speichern, CSV-Export, Meta-Tags und den echten multipart-Header-Upload ab. E-Mails werden dabei nur protokolliert. Vorhandene OG-Dateien werden gesichert; nur von den Tests neu erzeugte Varianten werden entfernt.

### Lokaler Stand dieser Umsetzung

- PHP-Syntaxprüfung: **49 Dateien, 0 Fehler**.
- Fachlogik mit SQLite einschließlich HTML-Tidy und Open Graph: **50 Prüfungen, 0 Fehler**.
- HTTP-Abläufe: **17 Fixture- und 90 Content-Prüfungen, 0 Fehler**.
- Content und Assets: **20 Prüfungen, 0 Fehler** für 19 Seiten, 38 Sprachversionen und 58 Assets.
- Editor-JavaScript: **11 Prüfungen, 0 Fehler**; `git diff --check` ohne Fehler.

**Nicht lokal verifiziert:** ein echter MySQL-Server, ein echter SMTP-Versand sowie ein Browser-/Produktivtest. Das MySQL-Schema und die PDO-Konfiguration sind für das Zielhosting vorhanden; Migration und SMTP müssen dort mit den realen Zugangsdaten abgenommen werden.

## Optionaler erneuter Content-Import

Der produktive Seed benötigt nur `database/content/site-content.json` und die Dateien unter `public/assets/`. Für einen erneuten Abgleich mit dem öffentlichen TYPO3-Stand:

```bash
php scripts/prepare-content.php
node scripts/download-assets.mjs
php scripts/seed.php
```

Dafür wird `research/site-content.json` aus dem öffentlichen Crawl benötigt. `prepare-content.php` übernimmt die 19 kanonischen DE/EN-Paare, entfernt alte Navigations-/Footer-/Powermail-Reste und TYPO3-Backend-Links. `download-assets.mjs` lädt referenzierte Dateien lokal und schreibt die URLs um.

## Sicherheit und Go-live-Checkliste

- CSRF-Schutz für alle schreibenden Aktionen, prepared Statements und escaped Ausgaben.
- `password_hash`/`password_verify`, HttpOnly-Session-Cookies mit `SameSite=Lax` und `Secure` unter HTTPS.
- Login-Drosselung nach fünf Fehlversuchen innerhalb von 15 Minuten.
- Honeypot und Zeitprüfung im Anmeldeformular.
- Upload-Begrenzung, MIME-Prüfung und zufällige Dateinamen.
- CSV-Formel-Injection wird beim Export entschärft.
- Vor dem Go-live: Termine und Orte redaktionell gegenprüfen, Empfängeradresse bestätigen, Impressum/Datenschutz und Einwilligungstexte rechtlich prüfen, MySQL-Migration sowie echten SMTP-Versand auf Staging testen.
- Backups für MySQL, `.env` und `public/uploads/headers/` einrichten.

Die aus der Bestandsseite übernommenen Teilnehmerrichtlinien und der vorkonfigurierte Einwilligungstext ersetzen keine rechtliche Prüfung. Die großen PDF-Dateien wurden bewusst unverändert übernommen.
