# Gradmesser

Web-App zur Erfassung und Auswertung privater Temperaturmessungen, sechsmal im Monat seit 1979. Backend in PHP (Slim 4, SQLite), Oberfläche in Vue 3 als PWA. Was gebaut wird, steht in [SPEC.md](SPEC.md), wie gebaut wird, in [CLAUDE.md](CLAUDE.md).

## Voraussetzungen

- PHP ab 8.2 mit `pdo_sqlite` (SQLite ab 3.38), `mbstring`, `intl`, `zip`, `gd`, `xml`, `curl`, `openssl`; für die Testabdeckung Xdebug oder PCOV
- Composer 2
- Node.js mit npm (nur zum Bauen und Testen)
- [gitleaks](https://github.com/gitleaks/gitleaks) für den Hook vor dem Commit

## Einrichten

```sh
composer install          # setzt auch core.hooksPath auf .githooks
npm install
cp config.example.php local/config.php   # Werte anpassen
```

Danach die Datenbank anlegen oder auf den neuesten Stand bringen:

```sh
mkdir -p local/data      # Ordner aus database_path, außerhalb von public/
mkdir -p local/logs      # Ordner aus log_path
bin/migrate              # führt ausstehende Migrationen aus
bin/migrate --status     # zeigt nur, was aussteht
```

Danach die Benutzer anlegen: den Admin mit Passwort (mindestens 8 Zeichen, wird verdeckt abgefragt) und den Vater als `recorder` ohne Passwort.

```sh
bin/create-user --role=admin --name=<Anzeigename>
bin/create-user --role=recorder --name=<Anzeigename>
```

Ob die Umgebung passt, zeigt `bin/check-environment`: PHP-Version und Erweiterungen, beschreibbare Ordner für Log und Datenbank, ausstehende Migrationen und die Erreichbarkeit des Deutschen Wetterdienstes. HTTPS, Cron und Mailversand lassen sich erst auf dem Server prüfen und erscheinen als übersprungen. Der Befehl endet mit Status 1, wenn eine Prüfung fehlschlägt.

In `local/denylist.txt` gehören, je Zeile ein Begriff, alle Namen, Domains und Adressen, die nie ins Repository dürfen. Ohne diese Datei bricht der Hook vor dem Commit ab.

## Entwickeln

```sh
bin/dev-server   # oder: composer dev
```

Erzeugt `build-info.json` und startet die Schnittstelle (PHP-Server, Port 8080) und die Oberfläche (Vite, http://localhost:5173, leitet `/api` an die Schnittstelle weiter). Strg+C beendet beide. Andere Ports: `bin/dev-server --api-port=9000 --web-port=3000`. Für Tests am Handy im selben WLAN: `bin/dev-server --lan`, dann die Adresse aus der Vite-Zeile „Network“ auf dem Handy öffnen. Mit einem Zertifikat in `local/certs/` läuft das über HTTPS, Einrichtung in [docs/dev-https.md](docs/dev-https.md). Ohne HTTPS gehen Service Worker, Kopieren und Push nicht, und die Anmelde-Cookies verlangen dann in `local/config.php` vorübergehend `'secure_cookies' => false`. Den gebauten Stand mit Service Worker startet `bin/dev-server --preview`, wie in der Produktion. Die Konfiguration kommt aus `GRADMESSER_CONFIG` oder `local/config.php`.

## Prüfen

```sh
composer check   # PSR-12, PHPStan Level 8, PHPUnit mit Abdeckung
npm run check    # Prettier, ESLint, Typprüfung, Vitest mit Abdeckung
```

Mindestabdeckung: 90 % insgesamt, 100 % für die Bereiche in `coverage-thresholds.json`.

## Bauen

```sh
npm run build
```

Erzeugt `build-info.json` (Version, Datum, Commit-Kürzel) und die Oberfläche in `public/`, dazu `public/about.json` für die Über-Seite: die letzten fünf Einträge aus `CHANGELOG.md` und alle ausgelieferten Bibliotheken mit Version, Lizenz und Lizenztext. PHP-Pakete kommen aus `composer.lock` ohne Entwicklungspakete, npm-Pakete aus dem fertigen Bundle. Fehlt bei einer Bibliothek eine Angabe, bricht der Build ab. Der Webroot ist `public/`, die Konfiguration liegt außerhalb davon. Ihr Pfad kommt aus der Umgebungsvariablen `GRADMESSER_CONFIG`, sonst gilt `local/config.php` neben `public/`.

## Anmeldung

Alle Seiten und Schnittstellen außer `/api/v1/status` verlangen ein angemeldetes Gerät. Der Admin meldet sich unter „Als Admin anmelden“ mit Passwort an und erzeugt unter Einstellungen, Verwaltung einen Code mit acht Ziffern. Auf dem Gerät des Vaters wird dieser Code eingegeben; das Gerät bleibt dann 400 Tage angemeldet, verlängert bei jeder Nutzung. Weitere Geräte fügt der Vater selbst hinzu: Einstellungen, Weiteres Gerät hinzufügen zeigt Adresse, Code und einen QR-Code mit dem Code im URL-Fragment. Unter „Meine Geräte“ lassen sich Geräte umbenennen und andere Geräte entfernen, höchstens fünf sind gekoppelt. Der Admin sieht in der Verwaltung alle Geräte und kann sie sperren. Codes sind 15 Minuten gültig und einmalig, Fehlversuche sind auf 5 je 15 Minuten und IP begrenzt. Schreibende Anfragen tragen ein CSRF-Token aus `GET /api/v1/csrf` im JSON-Rumpf.

## Datenbank

SQLite, eine Datei außerhalb des Webroots. Migrationen liegen als nummerierte SQL-Dateien in `backend/migrations/` (`0001_name.sql`) und sind nach dem Merge unveränderlich: `bin/migrate` bricht ab, wenn sich eine ausgeführte Datei geändert hat. Korrekturen kommen als neue Migration. Zeitpunkte stehen in UTC (`2026-12-20T16:00:00Z`), Stichtage als reines Datum, Temperaturen als ganze Zehntelgrad.

## Import der Historie

Die Excel-Liste und die Uhrzeiten vom Zettel liegen nur lokal (`local/Temperaturen.xlsx`, `local/reading-times.csv`).

```sh
bin/import           # Vorschau: Anzahl, Lücken, was neu ist, was bleibt
bin/import --apply   # schreibt in einer Transaktion
```

Andere Dateien: `--file=<xlsx>`, `--times=<csv>`. Ein erneuter Import überschreibt nie Werte, die in der App erfasst oder geändert wurden. Abweichungen zeigt die Vorschau. Die Werte werden unverändert übernommen, ohne Plausibilitätsprüfung.

Der Referenztest (`backend/tests/Reference`) prüft den Import gegen `local/reference-values.md` und wird übersprungen, wenn die Dateien fehlen, etwa in der CI.

## Cron und Sicherung

Es gibt genau einen Cron-Eintrag. `bin/cron.php` prüft selbst, was fällig ist, und endet sofort, wenn nichts zu tun ist. Fälligkeit gilt in Berliner Zeit, unabhängig von der Zeitzone des Servers.

```sh
*/15 * * * * php /pfad/zu/gradmesser/bin/cron.php   # Standard
45 * * * *   php /pfad/zu/gradmesser/bin/cron.php   # Ersatz, wenn nur stündlich möglich
```

Kann der Hoster nur URLs aufrufen: `cron_token` in `local/config.php` setzen und `https://<adresse>/api/v1/cron?token=<token>` aufrufen lassen. Ohne Token gibt es diesen Weg nicht.

Die Sicherung läuft täglich ab 03:00 per `VACUUM INTO` in den Ordner `backup_path` (`gradmesser-JJJJ-MM-TT.sqlite`). Aufbewahrt werden die 30 neuesten Tage und für die 12 neuesten Monate jeweils der erste Stand des Monats. Den Stand aller Aufgaben zeigt Einstellungen, Verwaltung. Dort steht auch eine Warnung, wenn der Cron seit mehr als zwei Stunden nicht gelaufen ist. Fehlgeschlagene Aufgaben werden frühestens nach einer Stunde wiederholt, höchstens dreimal am Tag.

Zurückspielen, am besten während niemand die App benutzt:

```sh
bin/restore <ordner>/gradmesser-2027-01-10.sqlite         # zeigt nur, was passiert
bin/restore <ordner>/gradmesser-2027-01-10.sqlite --yes   # spielt zurück
```

Vorher wird die Sicherung geprüft und der aktuelle Stand als `before-restore-….sqlite` im selben Ordner abgelegt.

## Mail

Der Versand läuft per SMTP mit PHPMailer, immer verschlüsselt. Die Zugangsdaten stehen in `local/config.php` (Schlüssel `mail_*` und `admin_email`, siehe `config.example.php`). Ohne `mail_host` ist der Mailversand aus. Zum Entwickeln einen lokalen Mailfänger wie Mailpit nutzen, nie einen echten Zugang: `'mail_host' => '127.0.0.1'`, `'mail_port' => 1025`, `'mail_encryption' => 'none'`, Benutzer und Passwort leer. Unverschlüsselt und ohne Anmeldung geht es nur auf dem eigenen Rechner. Ist er halb eingerichtet, startet die App nicht und nennt die fehlenden Schlüssel. Unter Einstellungen, Verwaltung verschickt „Testmail senden“ eine Mail an `admin_email` und zeigt bei einem Fehler den Grund. Bei jeder neuen Kopplung bekommt der Admin eine kurze Mail; schlägt sie fehl, ist das Gerät trotzdem gekoppelt und der Fehler steht im Log.

## Erinnerungen

Push mit VAPID über `minishlink/web-push`. Einmal je Installation `bin/generate-vapid-keys` ausführen und die ausgegebenen Zeilen in `local/config.php` eintragen. Ohne `vapid_public_key` ist Push aus. Eingeschaltet wird je Gerät unter Einstellungen, Erinnerung; danach kommt sofort eine Testnachricht. Nach der Kopplung bietet die Startseite das Einschalten einmal an. Erinnerungen gehen nur an Geräte des Ablesers. Dort lassen sich auch beide Erinnerungen einzeln abschalten, der Vorlauf (15, 30, 45 oder 60 Minuten, im Takt des Crons) und die Uhrzeit der zweiten (12:00 bis 20:45 Uhr) einstellen. Push braucht den Service Worker, lokal also `bin/dev-server --preview`. Die Nachrichten laufen immer über den Push-Dienst des Browsers.

Verschickt werden die Erinnerungen vom Cron (siehe oben, ein Lauf muss ins Fenster fallen): an Stichtagen ohne eingetragene Werte vor der Ablesezeit und ab der eingestellten Uhrzeit bis 21:00 Uhr, je Gerät nur einmal. Abgelaufene Anmeldungen werden entfernt, beim nächsten Öffnen bietet die App das Einschalten wieder an. Zum Ausprobieren schickt `bin/send-reminder before` (oder `after`, wahlweise mit `--date=JJJJ-MM-TT`) sofort eine Erinnerung an alle Geräte des Ablesers, ohne Zeitfenster und ohne Vermerk.

## Monatsliste

Die gewohnte Excel-Liste (Blätter `Sichtag`, `nT`, `hT`) wird im Code nachgebaut, es gibt keine Vorlagendatei. Die Seite „Daten exportieren“ lädt sie mit gewählten Jahren und Werten (`GET /api/v1/export/xlsx`), dazu eine CSV-Datei (`GET /api/v1/export/csv`). Unter Verwaltung, Monatsliste lädt der Admin die Liste für einen gewählten Monat, wie sie verschickt wird; sie enthält alle Werte bis zu dessen Ende. Weicht der echte Ablesetag vom Stichtag ab, ist der Wert auf allen drei Blättern hellgelb hinterlegt und trägt einen Kommentar „Abgelesen am …“; der 29. Februar bleibt hellblau und bekommt den Kommentar „29. Februar“. Ein Referenztest vergleicht sie mit der Originaldatei in `local/`, falls vorhanden.

Am Anfang jedes Monats verschickt der Cron die Liste des Vormonats per Mail (ab 07:00 Uhr, sobald alle sechs Stichtage erfasst sind, spätestens am 5. auch unvollständig). Die Adresse tragen Ableser oder Admin in den Einstellungen bzw. der Verwaltung ein; ohne Adresse oder ohne Mailversand wird nichts verschickt. Je Monat geht genau eine automatische Mail raus, nach einem Fehler gibt es einen neuen Versuch pro Tag, höchstens fünf. In der Verwaltung zeigt die Karte Monatsliste den Stand und bietet „Jetzt senden“ bzw. „Erneut senden“. Lokal landen die Mails in Mailpit.

## Deployment

Ausgeliefert wird per rsync über SSH (SPEC 13.7). Auf dem Server braucht es SSH-Zugang, rsync und PHP ab 8.2 mit `pdo_sqlite` und SQLite ab 3.38. Manche Hoster bieten mehrere PHP-Builds an, von denen nur einige eine aktuelle SQLite haben; `bin/check-environment` zeigt die Version. `DEPLOY_PHP`, Cron und PHP der Domain müssen denselben Build nutzen; der Webroot der Domain zeigt auf den Unterordner `public/`.

**Einmal einrichten:**

1. Lokal einen Host-Eintrag in `~/.ssh/config` anlegen, sodass `ssh <host>` ohne Passwortabfrage klappt.
2. `cp deploy.env.example local/deploy.env` und die Werte eintragen.
3. Auf dem Server im Basisordner `local/` mit `data/`, `backups/` und `logs/` anlegen und `config.example.php` als `local/config.php` mit den echten Pfaden ablegen.
4. Den Cron-Eintrag aus „Cron und Sicherung“ mit dem Basisordner einrichten.

**Ausliefern:**

```sh
bin/deploy-check v<Version>          # prüft, baut und zeigt, was sich ändern würde
bin/deploy v<Version> --first        # nur beim allerersten Mal
bin/deploy v<Version>                # danach
```

Ausgeliefert wird der Tag der Version. `bin/deploy` verlangt einen sauberen Stand auf `main` mit denselben Dateien wie der Tag (der Merge-Commit ändert keine), eine höhere Version als auf dem Server und grüne Prüfungen. Dann setzt es den Aktualisierungsmodus, sichert per `bin/deploy-backup`, gleicht die Dateien ab, migriert, hebt den Modus auf und vergleicht `/api/v1/status` mit dem gebauten Stand. `local/` und `.deploy/` auf dem Server fasst es nie an.

Nach dem ersten Deployment auf dem Server die Benutzer anlegen:

```sh
ssh <host>
cd <basisordner>
php bin/create-user --role=admin --name=<Anzeigename>
php bin/create-user --role=recorder --name=<Anzeigename>
```

**Zurück zur vorigen Version:**

```sh
bin/deploy --rollback                # nur die Programmversion
bin/deploy --rollback --restore-db   # zusätzlich die Datenbank vom letzten Deployment, nach Eingabe von „ja“
```

Bleibt ein Deployment hängen, steht die App im Aktualisierungsmodus: Die Erfassung läuft am Handy weiter und wird später übertragen. Ursache beheben und `bin/deploy` mit demselben Stand erneut ausführen (beim ersten Mal wieder mit `--first`) oder zurückrollen.

## Produktionsdaten lesen und korrigieren

`bin/prod-read` fragt per SSH `bin/maintenance` auf dem Server (SPEC 13.8), mit dem Zugang aus `local/deploy.env`. Es ändert nichts.

```sh
bin/prod-read status                                   # Version, Aktualisierungsmodus, Migrationen, Ablesungen
bin/prod-read readings --from=2026-12-01 --limit=20    # Ablesungen, neueste zuerst
bin/prod-read history --json                           # Änderungen als JSON
```

Bereiche: `status`, `readings`, `history`, `tasks`, `deliveries`, `reminders`, `settings`, `logs`, `backups`. Die Datenbank wird nur lesend geöffnet; Tokens, Hashes und Push-Schlüssel kommen nie mit.

Sicherungen vom Server landen in `local/prod-backups/`. `bin/deploy` holt die Sicherung vor jedem Deployment automatisch, `bin/prod-backup` holt die neueste auf Abruf:

```sh
bin/prod-read backups                    # Sicherungen auf dem Server
bin/prod-backup                          # neueste holen und prüfen
bin/prod-backup gradmesser-2026-12-28.sqlite
```

Korrigiert wird in zwei Schritten. Zuerst beschreibt eine Plandatei, was sich ändern soll:

```json
{
  "reason": "Tippfehler beim Ablesen",
  "changes": [
    {"reading": "2026-12-25", "set": {"current_tenths": -12, "note": "Glätte"}},
    {"reading": "2026-12-20", "delete": true},
    {"setting": "target_time", "value": "17:30"}
  ]
}
```

```sh
bin/prod-plan plan.json                  # prüft auf dem Server, zeigt Vorher/Nachher und die Prüfsumme
bin/prod-write <prüfsumme>               # führt genau diesen Plan aus, nur nach Freigabe
bin/prod-plan --revert <prüfsumme>       # Gegenplan, der den Stand vorher wiederherstellt
```

`bin/prod-plan` ändert keine Fachdaten. `bin/prod-write` legt vorher eine Sicherung `gradmesser-maintenance-…sqlite` in `backup_path` an und schreibt alles in einer Transaktion. Ein Plan gilt 60 Minuten, läuft nur einmal und schreibt nichts, wenn sich ein betroffener Datensatz inzwischen geändert hat.

## Versionen

Einzige Quelle ist die Datei `VERSION`. Eine neue Nummer gibt es je Auslieferung: Der letzte Commit eines Bündels erhöht sie genau einmal, bekommt einen Eintrag in `CHANGELOG.md` und automatisch den Tag `v<Version>`. Zwischencommits lassen `VERSION` unverändert und beginnen ohne Nummer. Einzelheiten in [CLAUDE.md](CLAUDE.md), Kapitel 6.

## Lizenz

[MIT](LICENSE)
