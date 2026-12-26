# Gradmesser

Web-App zur Erfassung und Auswertung privater Temperaturmessungen, sechsmal im Monat seit 1979. Backend in PHP (Slim 4, SQLite), Oberfläche in Vue 3 als PWA. Was gebaut wird, steht in [SPEC.md](SPEC.md), wie gebaut wird, in [CLAUDE.md](CLAUDE.md).

## Voraussetzungen

- PHP ab 8.2 mit `pdo_sqlite`, `mbstring`, `intl`, `zip`, `gd`, `xml`, `curl`, `openssl`; für die Testabdeckung Xdebug oder PCOV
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

Ob die Umgebung passt, zeigt `bin/check-environment`: PHP-Version und Erweiterungen, beschreibbare Ordner für Log und Datenbank, ausstehende Migrationen und die Erreichbarkeit des Deutschen Wetterdienstes. HTTPS, Cron und Mailversand lassen sich erst auf dem Server prüfen und erscheinen als übersprungen. Der Befehl endet mit Status 1, wenn eine Prüfung fehlschlägt.

In `local/denylist.txt` gehören, je Zeile ein Begriff, alle Namen, Domains und Adressen, die nie ins Repository dürfen. Ohne diese Datei bricht der Hook vor dem Commit ab.

## Entwickeln

```sh
bin/dev-server   # oder: composer dev
```

Erzeugt `build-info.json` und startet die Schnittstelle (PHP-Server, Port 8080) und die Oberfläche (Vite, http://localhost:5173, leitet `/api` an die Schnittstelle weiter). Strg+C beendet beide. Andere Ports: `bin/dev-server --api-port=9000 --web-port=3000`. Für Tests am Handy im selben WLAN: `bin/dev-server --lan`, dann die Adresse aus der Vite-Zeile „Network“ auf dem Handy öffnen. Funktionen, die HTTPS verlangen (Service Worker, Push), gehen so noch nicht. Die Konfiguration kommt aus `GRADMESSER_CONFIG` oder `local/config.php`.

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

## Versionen

Einzige Quelle ist die Datei `VERSION`. Jeder Commit erhöht sie genau einmal, bekommt einen Eintrag in `CHANGELOG.md` und automatisch den Tag `v<Version>`. Einzelheiten in [CLAUDE.md](CLAUDE.md), Kapitel 6.

Deployment, Cron-Eintrag und Rücksicherung folgen mit den jeweiligen Etappen.

## Lizenz

[MIT](LICENSE)
