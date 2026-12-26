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

In `local/denylist.txt` gehören, je Zeile ein Begriff, alle Namen, Domains und Adressen, die nie ins Repository dürfen. Ohne diese Datei bricht der Hook vor dem Commit ab.

## Entwickeln

```sh
composer serve   # Schnittstelle auf http://127.0.0.1:8080
npm run dev      # Oberfläche auf http://localhost:5173, leitet /api an Port 8080 weiter
```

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

Erzeugt `build-info.json` (Version, Datum, Commit-Kürzel) und die Oberfläche in `public/`. Der Webroot ist `public/`, die Konfiguration liegt außerhalb davon. Ihr Pfad kommt aus der Umgebungsvariablen `GRADMESSER_CONFIG`, sonst gilt `local/config.php` neben `public/`.

## Versionen

Einzige Quelle ist die Datei `VERSION`. Jeder Commit erhöht sie genau einmal, bekommt einen Eintrag in `CHANGELOG.md` und automatisch den Tag `v<Version>`. Einzelheiten in [CLAUDE.md](CLAUDE.md), Kapitel 6.

Deployment, Cron-Eintrag und Rücksicherung folgen mit den jeweiligen Etappen.

## Lizenz

[MIT](LICENSE)
