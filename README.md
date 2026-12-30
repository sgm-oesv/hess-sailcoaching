# Hess Sailcoaching – Mini-CMS

Responsiver Relaunch der öffentlichen Website **hess-sailcoaching.com** als eigenständiges PHP/MySQL-Mini-CMS. Die vorhandenen öffentlichen Inhalte wurden als DE/EN-Seitenpaare übernommen und werden lokal aus dieser Anwendung ausgeliefert.

## Funktionsumfang

- **19 kanonische Seiten mit 38 Sprachversionen** (DE/EN), davon 12 Veranstaltungen.
- Seitentitel, Slug, Meta-Beschreibung, HTML-Inhalt und **eigenes Headerbild je Seite und Sprache**.
- Veranstaltungen mit Start, Ende, Ort, optionaler **Anmeldemaske** und **PDF-Ausschreibung je Sprache**. Fehlt das EN-PDF, wird das DE-PDF als Fallback verwendet.
- PDF-Buttons mit PDF-Symbol erscheinen in der Veranstaltungs-Fact-Box und direkt vor den Teilnehmerrichtlinien. Der Inhalts-Marker `###AUSSCHREIBUNG###` erzeugt den Button zusätzlich an einer frei wählbaren Stelle; ohne PDF bleibt er unsichtbar.
- Anmeldefelder entsprechend der Bestandsseite: Name, Adresse, E-Mail, Geburtsdatum, Bootsklasse, Charterboot und Wunschtermin – ergänzt um eine Pflicht-Einwilligung.
- Anmeldungen werden **zuerst in MySQL gespeichert**. Danach werden eine Benachrichtigung an die im Admin hinterlegte Adresse und eine Bestätigung an die anmeldende Person über PHP `mail()`, PHPMailer-SMTP oder Symfony Mailer versendet. Im Anmeldebereich erscheint die Bestätigung anschließend statt der Formularfelder.
- Admin-Übersicht mit Filter, Detailansicht, **CSV-Export**, erneutem E-Mail-Versand und **Löschen mit Bestätigungsdialog**. Fehler werden pro E-Mail protokolliert.
- Allgemeine Einstellungen für **Footer DE/EN**, Einwilligungstexte, Standard-Headerbild, Anmelde-Empfänger und beliebig viele **Social-Media-Symbole rechts unten**.
- Lokal importierte Bilder, Logo, Favicon und **19 PDF-Ausschreibungen**. Die neue Website benötigt die alte TYPO3-Installation für diese Assets nicht mehr.
- Responsive Navigation, Dropdowns, Veranstaltungskarten und mobiles Menü ohne externe Frontend-Bibliotheken.

## Anforderungen für den Produktivbetrieb

- PHP **8.1 oder neuer** (empfohlen: 8.3) mit `pdo_mysql`, `pdo`, `openssl`, `mbstring`, `dom`, `fileinfo` und `session`.
- Optional `tidy` für die HTML-Tidy-Erweiterung; ohne sie übernimmt die vorhandene DOM-Verarbeitung die Reparatur.
- Optional `gd` oder `imagick` für die generierten Open-Graph-Bildvarianten; ohne beide wird das jeweilige Originalbild verwendet.
- MySQL **8+** oder MariaDB **10.4+**.
- Apache mit `mod_rewrite` oder eine equivalente Rewrite-Regel.
- Für `MAIL_TRANSPORT=mail` einen auf dem Server konfigurierten Sendmail- beziehungsweise SMTP-Transport gemäß `php.ini`; für `MAIL_TRANSPORT=smtp` oder `symfony` zusätzlich die jeweilige Composer-Bibliothek und einen erreichbaren SMTP-Server.
- Ausreichende PHP-Upload-Limits für PDF-Dateien bis 20 MB, beispielsweise `upload_max_filesize=25M` und `post_max_size=25M`.
- HTTPS im Produktivbetrieb.

Node.js wird **nicht** für die Produktivwebsite benötigt. Es wird nur für optionale HTTP-Tests und die lokale WASM-Preview verwendet.

## Installation

1. Für den Standardversand mit PHP `mail()` werden PHPMailer und Symfony Mailer nicht geladen. Für die optionalen Transporte `smtp` und `symfony` sind die in `composer.json` eingetragenen Bibliotheken erforderlich; dafür einmal `composer install` ausführen.

2. Konfiguration anlegen und Werte eintragen:

   ```bash
   cp .env.example .env
   ```

   Wichtig sind insbesondere `APP_BASE_URL`, die MySQL-Zugangsdaten sowie `MAIL_TRANSPORT=mail` (Standard), `MAIL_TRANSPORT=smtp` (PHPMailer) oder `MAIL_TRANSPORT=symfony` (Symfony Mailer), Absenderadresse und Absendername. SMTP-Server und Zugangsdaten werden über die Variablen `SMTP_*` konfiguriert. `.env` ist in `.gitignore` enthalten und darf nicht veröffentlicht werden.

3. Den **Document Root des Webservers auf `public/`** zeigen lassen. Bei Apache ist die mitgelieferte `public/.htaccess` für saubere URLs vorgesehen. Nur `public/` soll öffentlich erreichbar sein; `src/`, `config/`, `database/`, `storage/` und `.env` gehören nicht in einen öffentlichen Pfad.

4. Schreibrechte für den PHP-Prozess setzen:

   ```text
   public/uploads/headers/
   public/uploads/og/
   public/uploads/documents/
   storage/logs/
   storage/cache/
   ```

5. Datenbankschema und mitgelieferte Inhalte importieren:

   ```bash
   php scripts/migrate.php
   php scripts/seed.php
   ```

   Der Seed ist für unveränderte Input-Daten wiederholbar: Vorhandene Seiten werden über ihren DE-Slug aktualisiert statt dupliziert. Bei einer bestehenden Installation nach einem Update ist `php scripts/migrate.php` erforderlich; die Migration ergänzt `page_translations.pdf_file` nachträglich und ist wiederholbar.

6. Ersten Admin anlegen:

   ```bash
   php scripts/create-admin.php admin@example.com "Stefan Hess"
   ```

   Ohne `ADMIN_PASSWORD` wird ein einmaliges zufälliges Passwort ausgegeben. Alternativ kann `ADMIN_PASSWORD` in der Server-Umgebung gesetzt werden. Der Login liegt unter `/admin`.

   Alternativ kann das ausdrücklich bereitgestellte, token-geschützte Web-Setup unter `/setup.php` verwendet werden. Voraussetzung ist ein `SETUP_TOKEN` mit mindestens 32 Zeichen in der `.env` und eine nicht vorhandene `storage/setup.lock`. Unter **„4. Admin-Benutzer anlegen“** können mehrere Benutzer nacheinander erstellt werden; eine bereits vorhandene E-Mail-Adresse wird nicht überschrieben. Diagnose, Migration, Import und Deaktivierung sind unabhängig von den Admin-Feldern; diese werden nur bei der Admin-Anlage validiert. Erst nach dem Anlegen aller gewünschten Zugänge das Setup deaktivieren und anschließend `public/setup.php` sowie `SETUP_TOKEN` entfernen.

   Passwort zurücksetzen:

   ```bash
   php scripts/create-admin.php admin@example.com "Stefan Hess" --reset-password
   ```

## E-Mail-Versand mit `mail()`, PHPMailer oder Symfony Mailer

Die Empfängeradresse für neue Anmeldungen wird im Admin unter **Einstellungen** gepflegt. Standard ist die native PHP-Funktion `mail()` mit UTF-8-Betreff und Text-Headern. Bei `MAIL_TRANSPORT=smtp` übernimmt PHPMailer den SMTP-Versand, bei `MAIL_TRANSPORT=symfony` übernimmt Symfony Mailer denselben konfigurierten SMTP-Server. Beide Bibliotheken sind optional; `mail()` bleibt unverändert verfügbar.

| Variable | Bedeutung |
|---|---|
| `MAIL_TRANSPORT` | `mail` (Standard), `smtp` für PHPMailer oder `symfony` für Symfony Mailer; `log` und `array` nur für lokale Tests |
| `MAIL_FROM_ADDRESS` | Absenderadresse für alle Transporte; muss vom Server beziehungsweise Provider akzeptiert werden |
| `MAIL_FROM_NAME` | Angezeigter Absendername |
| `MAIL_LOG_PATH` | Zieldatei bei `MAIL_TRANSPORT=log` |
| `SMTP_HOST` | SMTP-Servername; bei `smtp` und `symfony` erforderlich |
| `SMTP_PORT` | SMTP-Port, standardmäßig `587` |
| `SMTP_SECURE` | `tls` für STARTTLS (Standard), `ssl` für direkte TLS-Verbindung (SMTPS) oder `none`; bei Symfony ist `none` versionsabhängig |
| `SMTP_USERNAME` | Optionaler SMTP-Benutzername; leer bedeutet keine Authentifizierung |
| `SMTP_PASSWORD` | Zugehöriges SMTP-Passwort; nur in `.env` oder der Serverumgebung setzen |
| `SMTP_TIMEOUT` | Verbindungs-Timeout in Sekunden, standardmäßig `20` |

Für PHP 8.1 wird Symfony Mailer 6.4 verwendet; auf neueren PHP-Versionen kann Composer eine 7.x-Version installieren. Symfony 6.4 handelt STARTTLS automatisch aus, sofern der Server es anbietet. Neuere Versionen können STARTTLS über den Adapter ausdrücklich verlangen. Wird `none` von der installierten Symfony-Version nicht unterstützt, bricht der Versand mit einer verständlichen Fehlermeldung ab, statt stillschweigend unverschlüsselt zu senden.

**Wichtig:** Für `smtp` und `symfony` zuerst `composer install` ausführen und die `SMTP_*`-Variablen in der nicht öffentlichen `.env` oder Serverumgebung setzen. Ob `mail()` tatsächlich zustellt, hängt von der Serverkonfiguration in `php.ini` ab (Sendmail unter Linux beziehungsweise SMTP unter Windows). `log` und `array` versenden keine echten E-Mails. Fehler beider SMTP-Varianten werden in der jeweiligen Anmeldung im Admin angezeigt; Benutzername und Passwort werden in diesen Fehlermeldungen maskiert. Vor dem Go-live einen echten Versand auf Staging testen und Absenderdomain, SPF/DKIM sowie die Freigabe der Absenderadresse beim Provider prüfen.

Unter **Einstellungen → E-Mail-Vorlagen** lassen sich vier reine Textvorlagen pflegen: DE/EN jeweils für die Benachrichtigung an den Formularempfänger und die Bestätigung an den Formularabsender. Dynamische Inhalte werden über Marker wie `###EVENT_TITLE###` oder `###NAME###` eingefügt. Die vollständige Liste aller zwölf Marker mit Kurzbeschreibung steht direkt unter den Textfeldern. Leere Vorlagen verwenden die mitgelieferten Standardtexte; für diese Settings ist keine Datenbankschema-Änderung nötig.

## Admin-Bedienung

- **Mein Profil:** Ein Klick auf den Benutzernamen im Admin-Header öffnet die Profilseite. Name und E-Mail-Adresse sowie optional ein neues Passwort können dort direkt gespeichert werden; ein leeres Passwortfeld lässt das bisherige Passwort unverändert. Die Aktion verwendet den vorhandenen Login und CSRF-Schutz, ohne separates Bestätigungsfenster.
- **Seiten:** neue Seiten/Veranstaltungen anlegen, Hierarchie und Menüposition pflegen und DE/EN-Inhalte getrennt bearbeiten. Parent-Dropdown und Admin-Liste zeigen untergeordnete Seiten eingerückt unter ihrer Elternseite. Die Liste zeigt den deutschen Titel mit kursivem englischem Titel darunter, keine Slugs und kompakte Symbolaktionen. Das Auge-Symbol blendet eine Seite direkt ein oder aus; ausgeblendete Zeilen werden grau dargestellt. Über Auf-/Ab-Pfeile lassen sich Seiten innerhalb ihrer Geschwisterebene sortieren; an der ersten beziehungsweise letzten Position entfällt der jeweilige Pfeil. Der Checkbox-Status im Bearbeitungsformular bleibt ebenfalls verfügbar.
- **Editor:** Seiteninhalte und Footer DE/EN haben einen einfachen Rich-Text-Editor mit Fett, Kursiv, Links, geordneten/ungeordneten Listen und einfachen Tabellen; die Formatierungsleiste bleibt beim Scrollen unterhalb des Admin-Headers sichtbar; ohne JavaScript bleibt das HTML-Textarea nutzbar. Datumsfelder, Ort und die Anmeldeoption erscheinen nur bei einer **Veranstaltungsseite** und werden beim Speichern einer Inhaltsseite serverseitig verworfen. Seiteninhalte werden beim Speichern zuerst mit der Allowlist bereinigt und danach mit PHP Tidy beziehungsweise dem DOM-Fallback repariert und formatiert.
- **Admin-Suche:** Die Seitenliste filtert über das Suchfeld nach DE/EN-Titel, Slug, Seitentyp, Ort und Status.
- **Teilnahmehinweise:** Der Button **„HG:orange“** im Seiteninhalt-Editor rahmt den aktuellen Absatz mit `class="participation-guidelines"` ein und entfernt die Markierung bei erneuter Auswahl.
- **PDF-Marker im Editor:** Der Button **„PDF-Ausschreibung“** fügt `###AUSSCHREIBUNG###` an der aktuellen Cursorposition ein. Er ist nur im Seiteninhalt-Editor verfügbar, nicht in den Footer-/Settings-Editoren.
- **Headerbilder:** pro Sprachversion hochladen; JPEG, PNG, WebP und GIF bis 5 MB. Dateiname und MIME-Typ werden serverseitig geprüft. Für Social Sharing werden nach Möglichkeit JPEG-Varianten mit **1200×630** (Open Graph) und **1200×675** (Twitter/X) erzeugt.
- **PDF-Ausschreibungen:** bei Veranstaltungen pro Sprache ein PDF bis 20 MB hochladen. MIME-Typ und PDF-Signatur werden geprüft. Vorhandene PDFs lassen sich je Sprache über das Löschen-Symbol entfernen. Das Frontend zeigt den Button **„PDF-Ausschreibung“** mit PDF-Symbol in der Fact-Box und vor den Teilnehmerrichtlinien. Der Marker `###AUSSCHREIBUNG###` im Inhalt platziert ihn zusätzlich an der gewünschten Stelle und wird ohne PDF entfernt. Ohne EN-PDF wird das DE-PDF verwendet; ein eigenes EN-PDF hat Vorrang.
- **Anmeldemaske:** bei einer Veranstaltung die Checkbox **„Anmeldeformular auf dieser Seite anzeigen“** aktivieren. Nach dem Absenden erscheint die Bestätigung oder der Mailfehlerhinweis in der Anmeldekarte statt der Formularfelder und bleibt beim Neuladen erhalten.
- **Einstellungen:** Footer, Einwilligungstext, Standard-Header, Anmelde-Empfänger und Social-Media-Linkliste ändern. Vier DE/EN-Mailvorlagen für Formularempfänger und Formularabsender unterstützen dynamisch ersetzte Marker; alle möglichen Marker sind dort mit Kurzbeschreibung aufgelistet. Der Bereich **Open Graph & Social Sharing** enthält Site-Name, Standard-Titel, Standard-Beschreibung, optionalen Twitter/X-Namen und ein Standard-OG-Bild.
- **Anmeldungen:** suchen/filtern, Details lesen, CSV exportieren und bei einem Mailfehler erneut senden. Über die Liste oder Detailansicht lassen sie sich nach einem Bestätigungsdialog endgültig löschen; die Löschaktion erfordert POST und ein gültiges CSRF-Token.

Redaktionelles HTML wird mit einer Allowlist bereinigt. Skripte, Event-Handler, iframes und gefährliche URL-Schemata werden entfernt.

### Open Graph und Social Sharing

Die öffentlichen Seiten geben kanonische URLs sowie Open-Graph- und Twitter/X-Meta-Tags aus. Die Bildauswahl folgt dieser Reihenfolge: **Headerbild der Seite → Standard-OG-Bild → Standard-Headerbild → Logo**. Fehlende oder ungültige lokale Bilder werden übersprungen. Externe HTTP(S)-Bilder werden nicht vom Server geladen.

Lokale Bilder werden bei Bedarf unter `public/uploads/og/` als zentriert zugeschnittene JPEG-Dateien mit 1200×630 beziehungsweise 1200×675 Pixeln erzeugt. Dafür wird GD oder Imagick verwendet; ist keins davon verfügbar oder schlägt die Verarbeitung fehl, bleibt das Originalbild mit seinen tatsächlichen Abmessungen als Fallback erhalten. Die generierten Dateien sind keine Datenbankänderungen und können bei Bedarf neu erzeugt werden.

## Tests

### PHP und Fachlogik

```bash
php tests/lint.php
php tests/run.php
php tests/feature-run.php
```

`tests/run.php` und `tests/feature-run.php` verwenden separate SQLite-Testdatenbanken und für Bestandstests den `array`-Mailtransport. Dafür wird lokal `pdo_sqlite` benötigt; produktiv bleibt MySQL die Ziel-Datenbank. Die Tests decken HTML-Tidy, Open Graph, native `mail()`-Header und Fehlerfälle, PHPMailer- und Symfony-Konfiguration samt Fehlerbehandlung über Testdoubles ohne Netzwerkversand, alle vier Mailvorlagen samt Marker-Ersetzung, PDF-Speicherung und -Fallbacks, den Inhalts-Marker `###AUSSCHREIBUNG###` inklusive Sprach-Fallback und leerer Ausgabe, Bestätigungsanzeige sowie die wiederholbare PDF-Migration ab. Temporäre Testdateien werden aufgeräumt.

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

Die HTTP-Tests sichern eine vorhandene `.env` und stellen sie danach wieder her. Sie decken unter anderem Login, CSRF, DE/EN-Seiten, Registrierung mit der tatsächlich gerenderten Seiten-ID und Bestätigung statt Formular, beide E-Mail-Wege, Admin-Einstellungen, Seiten speichern, CSV-Export, Meta-Tags sowie echte multipart-Uploads für Headerbilder und PDFs ab. Geprüft werden auch ungültige PDFs, beide PDF-Button-Positionen, der EN→DE-Fallback, PDF-Löschungen und das Löschen von Anmeldungen mit Bestätigungsdialog. E-Mails werden dabei nur protokolliert. Vorhandene OG- und PDF-Dateien werden gesichert; nur von den Tests neu erzeugte Dateien werden entfernt.

### Lokaler Stand dieser Umsetzung

- PHP-Syntaxprüfung: **53 Dateien, 0 Fehler**.
- Fachlogik mit SQLite: **51 Bestands- und 35 Feature-Prüfungen, 0 Fehler**.
- HTTP-Abläufe: **28 Fixture- und 112 Content-Prüfungen, 0 Fehler**.
- Content und Assets: **20 Prüfungen, 0 Fehler** für 19 Seiten, 38 Sprachversionen und 58 Assets.
- Editor-JavaScript: **14 Prüfungen, 0 Fehler**; `git diff --check` ohne Fehler.

**Nicht lokal verifiziert:** ein echter MySQL-Server, die tatsächliche Zustellung über `mail()`, PHPMailer-SMTP oder Symfony Mailer sowie ein Browser-/Produktivtest. MySQL-Migration und alle Mailvarianten müssen auf der Zielumgebung mit den realen Zugangsdaten und der Serverkonfiguration abgenommen werden. Die SMTP- und Symfony-Tests verwenden Testdoubles und bauen keine Netzwerkverbindung auf.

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
- Vor dem Go-live: Termine und Orte redaktionell gegenprüfen, Empfängeradresse bestätigen, Impressum/Datenschutz und Einwilligungstexte rechtlich prüfen, MySQL-Migration sowie echten Versand über `mail()` auf Staging testen.
- Backups für MySQL, `.env`, `public/uploads/headers/` und `public/uploads/documents/` einrichten.

Die aus der Bestandsseite übernommenen Teilnehmerrichtlinien und der vorkonfigurierte Einwilligungstext ersetzen keine rechtliche Prüfung. Die großen PDF-Dateien wurden bewusst unverändert übernommen.
