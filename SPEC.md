# SPEC: Gradmesser

Web-App zur Erfassung und Auswertung privater Temperaturmessungen.
Projekt- und App-Name „Gradmesser“, Untertitel „Temperaturen seit 1979“, Slug `gradmesser` (Repository und Datenbankdatei). Stand: 26.12.2026, Fassung 13.

**Auftrag an die Coding-KI:** Setze diese Spezifikation in den Etappen aus Kapitel 13 um. MUSS ist verbindlich, SOLL ist erwünscht, KANN ist optional. Triffst du auf einen Widerspruch oder eine Lücke, die das Verhalten für den Nutzer ändert, frage nach. Getroffene Entscheidungen stehen in Kapitel 14. Die verbindlichen Entwicklungsregeln stehen in `CLAUDE.md` im Wurzelverzeichnis.

---

## 1. Ausgangslage

Der Nutzer liest seit 1979 zu festen Stichtagen sein Außenthermometer ab. Er notiert die Werte auf einem Zettel und überträgt sie später in eine Excel-Liste.

**Ablauf je Stichtag**

1. Aktuelle Temperatur, Tiefstwert (NT) und Höchstwert (HT) ablesen
2. Mit der Uhrzeit aufschreiben
3. Min/Max-Speicher des Thermometers zurücksetzen

**Stichtage:** 5., 10., 15., 20., 25. und der letzte Tag jedes Monats, also 72 pro Jahr.

NT und HT gelten für den **Zeitraum seit der letzten Ablesung**, nicht für den Stichtag allein. Beispiel: Die Werte vom 20.12. gelten für den 16.12. bis 20.12. Texte in der App und in Exporten dürfen NT/HT deshalb nie als „Tagestief“ oder „Tageshöchstwert“ bezeichnen.

### Ziele

- Der Zettel und das Abtippen entfallen.
- Die Erfassung am Handy gelingt ohne Hilfe, in unter einer Minute.
- 48 Jahre Historie sind vollständig übernommen und auswertbar.
- Jeden Monat bekommt der Vater automatisch seine gewohnte Excel-Liste per Mail.
- Die eigenen Werte lassen sich neben die der amtlichen Wetterstation legen.

### Grundsatz

Die Messreihe gehört dem Vater und gilt, wie sie ist. Die App bewertet oder korrigiert seine Werte nicht. Der Vergleich mit der Wetterstation zeigt zwei Messreihen nebeneinander, nicht „richtig“ und „falsch“.

### Nicht-Ziele

- Keine Sensoranbindung, keine Wettervorhersage
- Kein Mehrmandantenbetrieb, keine öffentliche Registrierung
- Keine Texterkennung für Zettel

---

## 2. Nutzer und Rollen

| Rolle | Wer | Darf |
|---|---|---|
| `recorder` | Vater | Werte erfassen, nachtragen, ändern; alle Auswertungen; Exporte; eigene Geräte hinzufügen und entfernen |
| `admin` | Sohn | alles davon, dazu Geräte koppeln, Versand einstellen, Import, Wetterstation einstellen, Sicherungen |

Alle Seiten sind nur nach Anmeldung erreichbar. Suchmaschinen werden ausgeschlossen.

---

## 3. Technik

### 3.1 Zielumgebung

Einfaches Shared Webhosting. Die App MUSS ohne Anpassung am Code auf verschiedenen Anbietern laufen. Konkrete Angaben zur Zielumgebung stehen nur in `local/environment.md`, das nicht ins Git kommt. Daraus folgt:

- kein Docker, keine dauerhaft laufenden Prozesse, keine Queue-Worker, kein Root
- **Auslieferung per rsync über SSH** durch das Deployskript (Kapitel 13.7), inklusive `vendor/` und gebautem Frontend. Auf dem Server braucht es dafür nur SSH-Zugang und rsync, keine Kommandozeilenbefehle der App
- **genau ein Cron-Eintrag für alle Funktionen** (Cronjobs sind beim Hoster knapp): ein Skript verteilt alle geplanten Aufgaben, siehe Kapitel 9a
- Speicherbedarf je Anfrage unter 128 MB, Laufzeit unter 30 s
- Node.js nur lokal zum Bauen

### 3.2 Stack

| Bereich | Festlegung |
|---|---|
| Backend | PHP ab 8.2, **Slim 4** als schlankes Framework, PDO, keine ORM-Schicht |
| Backend-Bausteine | `php-di/php-di` (Abhängigkeiten), `slim/csrf`, `symfony/rate-limiter`, `monolog/monolog`; für das Deployment `rsync` und `ssh` des Systems mit einem Host-Eintrag aus der SSH-Konfiguration |
| Datenbank | **SQLite** |
| Frontend | **Vue 3**, Vite, TypeScript, Vue Router; eigenes CSS nach Styleguide, kein CSS-Framework |
| PWA | Web App Manifest (`name` und `short_name`: „Gradmesser“), Service Worker (Workbox), IndexedDB |
| Diagramme | Apache ECharts, nur benötigte Module |
| Excel | PhpSpreadsheet |
| Mail | PHPMailer über SMTP mit TLS |
| Push | Web Push mit VAPID, PHP-Bibliothek `minishlink/web-push` |
| Tests | PHPUnit oder Pest, Vitest, Playwright |

**Warum Slim und nicht Laravel:** Das Backend besteht aus einer überschaubaren JSON-Schnittstelle, die Oberfläche ist eine eigenständige PWA. Slim bringt wenige Dateien mit, braucht keine Kommandozeile auf dem Server und muss selten aktualisiert werden. Fachlogik und Statistik bleiben frei von Framework-Klassen.

**Warum SQLite:** Es gibt faktisch einen Schreiber und rund 10.000 Werte, dazu kommen 216 pro Jahr. Eine Datei lässt sich einfach sichern und zwischen den Hostern umziehen. MariaDB und PostgreSQL brächten hier nur zusätzlichen Betriebsaufwand.

**Vorgaben zu SQLite**

- Die Datei liegt außerhalb des Webroots. Geht das nicht, ist der Ordner per `.htaccess` gesperrt, und ein Test prüft, dass der Abruf 403 oder 404 liefert.
- SQLite ab 3.38 (JSON-Funktionen, Upsert, `VACUUM INTO`). Beim Öffnen der Datenbank bricht die App mit einer klaren Meldung ab, wenn das PHP eine ältere SQLite mitbringt.
- `foreign_keys=ON`, `busy_timeout=5000`, Schreibzugriffe in Transaktionen
- `journal_mode` konfigurierbar, Standard `DELETE` (WAL ist auf Netzlaufwerken unsicher)
- Migrationen als nummerierte SQL-Dateien, ausführbar über die Admin-Oberfläche und die Kommandozeile
- SQL nur in Repository-Klassen, damit ein Wechsel zu MariaDB überschaubar bleibt

**Umgebungsprüfung:** Eine Admin-Seite prüft PHP-Version, `pdo_sqlite`, SQLite-Version, `zip`, `mbstring`, `gd`, `xml`, `intl`, `curl`, `openssl`, Schreibrechte, HTTPS, ausgehende HTTPS-Verbindung zu `opendata.dwd.de`, den letzten Cronlauf und den Mailversand (Testmail).

### 3.3 Grundregeln

- Temperaturen als **ganze Zehntelgrad** speichern (`-37` bedeutet −3,7 °C). Nie als Float.
- Leere Werte sind `NULL`, niemals 0. Die 0 ist ein echter Messwert.
- Zeitzone `Europe/Berlin`. Stichtage sind reine Datumswerte ohne Zeitzonenumrechnung.
- Anzeige deutsch: `−3,7 °C`, `20.12.2026`, `17:00 Uhr`
- Erst rechnen, dann runden. Anzeige mit einer Nachkommastelle, kaufmännisch gerundet.
- Zugangsdaten und Umgebungsangaben liegen in einer Konfigurationsdatei außerhalb des Webroots und nie im Repository.
- Bezeichner in Code, Datenbank und Schnittstelle sind englisch, die Oberfläche ist deutsch. Die Zuordnung der Fachbegriffe steht in `CLAUDE.md`.

---

## 4. Datenmodell

```sql
CREATE TABLE readings (
  id              INTEGER PRIMARY KEY,
  reading_date    TEXT NOT NULL UNIQUE,        -- Stichtag, YYYY-MM-DD
  year            INTEGER NOT NULL,
  month           INTEGER NOT NULL CHECK (month BETWEEN 1 AND 12),
  slot            INTEGER NOT NULL CHECK (slot BETWEEN 1 AND 6),
  read_on         TEXT,                        -- echter Tag der Ablesung, NULL = unbekannt
  reading_time    TEXT,                        -- HH:MM, NULL = unbekannt
  current_tenths  INTEGER CHECK (current_tenths BETWEEN -400 AND 600),  -- Stichtagswert
  min_tenths      INTEGER CHECK (min_tenths     BETWEEN -400 AND 600),  -- NT
  max_tenths      INTEGER CHECK (max_tenths     BETWEEN -400 AND 600),  -- HT
  note            TEXT,
  source          TEXT NOT NULL CHECK (source IN ('import','app')),
  version         INTEGER NOT NULL DEFAULT 1,
  created_at      TEXT NOT NULL,
  updated_at      TEXT NOT NULL,
  UNIQUE (year, month, slot),
  CHECK (current_tenths IS NOT NULL OR min_tenths IS NOT NULL OR max_tenths IS NOT NULL)
);
```

**Slots:** 1 = 5., 2 = 10., 3 = 15., 4 = 20., 5 = 25., 6 = Monatsletzter.

- Im Februar ist Slot 6 der 28. oder in Schaltjahren der 29. Vergleiche über Jahre laufen immer über `(month, slot)`, nie über das Datum.
- **Zeitraum** eines Slots: Tag nach dem vorigen Stichtag bis zum Stichtag. Er wird berechnet und nicht gespeichert.
- **Stichtag und Ablesung sind getrennt:** Der Stichtag sagt, für welchen Tag die Werte gelten. `read_on` und `reading_time` halten fest, wann vor Ort wirklich abgelesen wurde. Beide sind gesetzt oder beide `NULL`. Bei der Historie gilt der Stichtag als Ablesetag, wenn eine Uhrzeit vom Zettel bekannt ist.
- **Zeitfenster:** Eine Ablesung gehört zu dem Stichtag, dem ihr Tag am nächsten liegt. Das Fenster reicht von der Mitte zum vorigen bis zur Mitte zum nächsten Stichtag. Der Tag genau in der Mitte zählt zum früheren Stichtag. Beispiel: Der 25. Dezember umfasst den 23. bis 28. Dezember. Wer zu spät abliest, liest schon für den nächsten Stichtag; der verpasste bleibt ohne Wert.
- Fehlt die vorige Ablesung, können NT/HT einen längeren Zeitraum abdecken. Die Detailansicht weist darauf hin.

**Weitere Tabellen**

| Tabelle | Zweck | Wichtige Spalten |
|---|---|---|
| `reading_history` | jede Änderung nachvollziehbar | `reading_id`, `old_values`, `new_values` (JSON), `changed_at`, `actor` (`user`, `maintenance`), `user_id`, `device_id`, `reason` |
| `sync_operations` | doppelte Übertragung verhindern | `client_uuid` UNIQUE, `result` |
| `users` | Rollen | `display_name`, `role`, `password_hash` (nur Admin) |
| `devices` | gekoppelte Geräte | `user_id`, `token_hash`, `label`, `last_used_at`, `revoked_at` |
| `pairing_codes` | Gerätekopplung | `user_id`, `code_hash`, `created_by_device_id`, `expires_at`, `used_at` |
| `push_subscriptions` | Push-Anmeldung je Gerät | `device_id`, `endpoint`, `keys`, `last_success_at` |
| `reminders` | jede Erinnerung nur einmal | `reading_date`, `kind` (`before`, `after`), `device_id`, `status`; eindeutig je Kombination |
| `scheduled_tasks` | Stand der geplanten Aufgaben | `name`, `last_started_at`, `last_success_at`, `last_error` |
| `report_deliveries` | Monatsversand | `year`, `month`, `recipient`, `status`, `attempts`, `last_error`, `sent_at` |
| `settings` | Konfiguration | `key`, `value` |
| `maintenance_plans` | geprüfte Korrekturen vor dem Schreiben | `plan_hash`, `changes` (JSON), `reason`, `created_at`, `expires_at`, `applied_at` |
| `station_daily_values` | Tageswerte der Wetterstation | `station_id`, `value_date`, `max_tenths`, `min_tenths`, `updated_at`; eindeutig je Station und Datum |
| `station_hourly_values` | Stundenwerte, nur für Ablesetage mit bekannter Uhrzeit | `station_id`, `measured_at_utc`, `temperature_tenths` |

---

## 5. Erfassung am Handy (Kernfunktion)

### 5.1 Startbildschirm

Oben stehen klein der Name „Gradmesser“ und darunter „Temperaturen seit 1979“.

Beim Öffnen erscheint sofort der Zustand, ohne Menü davor:

| Zustand | Anzeige | Hauptknopf |
|---|---|---|
| Heute ist Stichtag, noch offen | „Heute ist Ablesetag“ | **Werte eintragen** |
| Nach dem Stichtag, Fenster läuft noch | „Die Werte vom 20. Dezember fehlen noch. Möglich bis Dienstag, 22. Dezember.“ | **Jetzt nachtragen** |
| Ab der Mitte vor dem Stichtag | „Bald ist Ablesetag. Nächste Ablesung: Freitag, 25. Dezember, gegen 17 Uhr“ | **Werte für den 25. Dezember eintragen** |
| Nichts fällig | „Alles eingetragen. Nächste Ablesung: Freitag, 25. Dezember, gegen 17 Uhr“ | **Letzte Werte ansehen** |

- Maßgeblich ist der Stichtag, in dessen Zeitfenster heute liegt (Kapitel 4).
- Offene Stichtage der letzten 30 Tage, deren Fenster vorbei ist, stehen klein unter „Ohne Wert“ mit dem Knopf **Vom Zettel nachtragen**. Der älteste kommt zuerst.
- Über allem steht das heutige Datum, darunter die zuletzt eingetragene Ablesung.
- **Abstand zur Ablesezeit:** An einem offenen Ablesetag zeigt die Startseite die aktuelle Uhrzeit und den Abstand zu 17:00 Uhr: „Noch 1 Std. 5 Min. bis 17 Uhr“, „Genau 17 Uhr“ oder „20 Min. nach 17 Uhr“. Die Anzeige läuft mit, ist neutral gestaltet und sperrt nichts: Eintragen geht jederzeit.
- Die Ablesezeit ist in den Einstellungen änderbar, Standard 17:00.
- Oben rechts steht der Knopf **Einstellungen** (Erinnerung, weiteres Gerät, meine Geräte, Über Gradmesser).
- Darunter zwei weitere große Knöpfe: **Frühere Werte** und **Auswertung**

### 5.2 Eingabe in Schritten

Ein Wert pro Bildschirm, immer in dieser Reihenfolge:

1. **Temperatur jetzt**
2. **Tiefster Wert (NT)** mit Zusatz „seit dem 21. Dezember“
3. **Höchster Wert (HT)** mit demselben Zusatz
4. **Kontrolle**: alle drei Werte groß, dazu Datum und Uhrzeit. Jede Zeile ist antippbar und führt zur Korrektur.
5. **Gespeichert**: Bestätigung mit Erinnerung „Jetzt das Thermometer zurücksetzen“

**Eigener Ziffernblock statt Handytastatur**

- Tasten: 0–9, Komma, **Plus/Minus**, Löschen
- Die Vorzeichentaste ist breit und beschriftet. Der Wert zeigt immer ein großes Vorzeichen, sobald er negativ ist.
- Unter der Zahl steht der Klartext: „Minus 3,7 Grad“
- `6` gilt als 6,0. Höchstens eine Nachkommastelle.
- „Weiter“ ist erst aktiv, wenn ein gültiger Wert eingegeben ist.
- Knopf **Wert fehlt** erlaubt eine Lücke. Mindestens ein Wert ist nötig.

**Zeitpunkt:** Gespeichert werden immer **echtes Datum und echte Uhrzeit** der Ablesung, minutengenau. 17:00 Uhr ist nur die übliche Ablesezeit und wird nie als Messzeit eingesetzt.

- Datum und Uhrzeit sind mit dem Moment vorbelegt, in dem „Werte eintragen“ angetippt wird, nicht mit dem Zeitpunkt des Speicherns oder Übertragens.
- Auf der Kontrollseite sind beide änderbar, die Uhrzeit auch in 5-Minuten-Schritten. Wählbar sind nur Tage im Zeitfenster des Stichtags und nicht in der Zukunft.
- Beim Nachtragen vom Zettel, also außerhalb des Fensters, fragt die App „Wann hast du abgelesen?“ ohne Vorbelegung. Der Knopf „Weiß ich nicht“ speichert für Datum und Uhrzeit `NULL`.
- Abweichungen von der Ablesezeit lösen keine Rückfrage aus.

**Abbruch:** Ein angefangener Eintrag bleibt auf dem Gerät erhalten. Beim nächsten Öffnen geht es an derselben Stelle weiter.

### 5.3 Plausibilitätsprüfung

Prüfungen laufen im Frontend **und** im Backend. Ausgelöst wird eine Rückfrage auf eigenem Bildschirm mit den Knöpfen **Ändern** und **Stimmt so**.

| Regel | Text (Beispiel) |
|---|---|
| Stichtag > HT | „Jetzt sind es 9,6 Grad, der höchste Wert ist aber nur 4,9 Grad. Stimmt das?“ |
| Stichtag < NT | sinngemäß |
| NT > HT | „Der tiefste Wert liegt über dem höchsten. Vielleicht vertauscht?“ |
| Wert mehr als 5 °C außerhalb der bisherigen Spanne dieses Stichtags | „So warm war es an einem 20. Dezember noch nie. Stimmt das?“ |
| Wert kleiner als −40 oder größer als +60 | nicht speicherbar, Hinweis auf Tippfehler |

Die Rückfrage soll nur Tippfehler abfangen. „Stimmt so“ speichert den Wert ohne weiteren Vermerk. Bis auf die letzte Regel wird nichts blockiert. Werte der Wetterstation spielen bei der Eingabe keine Rolle.

### 5.4 Nach dem Speichern

Kurze Einordnung als Belohnung, höchstens drei Zeilen:

- Stichtagswert vor einem Jahr am selben Stichtag
- Langjähriges Mittel des Stichtagswerts für diesen Stichtag im Referenzzeitraum (7.1)
- Rekordhinweis, falls einer der drei Werte wärmer oder kälter ist als in jedem anderen Jahr an diesem Stichtag; Gleichstand zählt nicht

### 5.5 Ändern und Löschen

- Jeder Wert ist über **Frühere Werte** änderbar, mit derselben Eingabemaske.
- Löschen darf nur der Admin.
- Jede Änderung landet in `reading_history`.

### 5.6 Offline

- Erfassung MUSS ohne Netz funktionieren. Der Eintrag liegt in IndexedDB und wird später übertragen.
- Übertragen wird beim Öffnen der App, beim Ereignis `online` und nach jedem Speichern. Zusätzlich Background Sync, wo der Browser es anbietet.
- Jeder Vorgang trägt eine `client_uuid`. Mehrfaches Senden erzeugt keinen doppelten Eintrag.
- Anzeige in Klartext: „Gespeichert. Wird übertragen, sobald Internet da ist.“
- **Konflikt:** Hat der Server für den Stichtag bereits andere Werte (`version` passt nicht), zeigt die App beide Stände und fragt, welcher gilt. Nie stillschweigend überschreiben.
- Offline lesbar sind mindestens die letzten 24 Monate.

### 5.7 Erinnerung per Push

| Art | Zeitpunkt (Ortszeit) | Text | Bedingung |
|---|---|---|---|
| `before` | 15 Minuten vor der Ablesezeit, also 16:45 | „In 15 Minuten ist Ablesezeit“ | Ablesetag, noch nichts eingetragen |
| `after` | ab 19:00 | „Die Werte von heute fehlen noch“ | Ablesetag, noch nichts eingetragen |

- Antippen öffnet direkt die Eingabe für diesen Stichtag.
- Beide Erinnerungen sind einzeln abschaltbar. Vorlauf und Uhrzeit der zweiten sind einstellbar. Der Vorlauf folgt dem Takt des Crons: 15, 30, 45 oder 60 Minuten. Der Text nennt die echte Restzeit bis zur Ablesezeit, falls diese zwischen zwei Cronläufen liegt.
- Die Erlaubnis wird erst nach Antippen von **Erinnerung einschalten** abgefragt, nie automatisch beim Start. Der Knopf steht in den Einstellungen und einmalig nach der Kopplung. Danach folgt eine Testnachricht.
- Gesendet wird nur an gekoppelte, nicht gesperrte Geräte mit Rolle `recorder`.
- Versand mit hoher Dringlichkeit (`Urgency: high`). Die Lebensdauer (TTL) endet bei `before` zur Ablesezeit, damit keine veraltete Nachricht ankommt. Bei `after` endet sie um 21:00 Uhr.
- Verpasste Erinnerungen werden nicht nachgeholt: `before` nur bis zur Ablesezeit, `after` nur bis 21:00 Uhr.
- Liegt der Eintrag schon auf dem Handy, ist aber noch nicht übertragen, zeigt der Service Worker stattdessen: „Werte sind eingetragen und werden noch übertragen“.
- Antwortet der Push-Dienst mit 404 oder 410, wird die Anmeldung gelöscht. Die App bietet das Einschalten beim nächsten Öffnen wieder an.
- Ist die Erlaubnis verweigert, funktioniert die App ohne Einschränkung weiter.
- Android kann Nachrichten im Energiesparmodus verzögern. Die Anleitung beschreibt die Akku-Ausnahme für Chrome.

---

## 6. Bedienbarkeit und Gestaltung

### 6.1 Grundregeln

Diese Regeln gelten für alle Ansichten, die der Vater nutzt.

| Thema | Vorgabe |
|---|---|
| Schrift | Fließtext mindestens 20 px, Achsenbeschriftung mindestens 18 px, Hilfetexte und Quellenangaben zu Diagrammen mindestens 16 px (Quelle kursiv), Messwerte in der Eingabe mindestens 56 px |
| Knöpfe | mindestens 64 px hoch, Zifferntasten mindestens 72 × 64 px, Abstand mindestens 8 px |
| Kontrast | Text mindestens 7:1 |
| Hauptaktion | genau eine je Bildschirm, unten, volle Breite |
| Navigation | sichtbare, beschriftete Knöpfe mit einem schlichten Symbol vor dem Text; kein Hamburger-Menü, keine Symbole ohne Text |
| Gesten | keine Funktion nur per Wischen, langem Drücken oder Doppeltipp |
| Meldungen | bleiben stehen, bis sie bestätigt werden; keine verschwindenden Hinweise |
| Sprache | deutsch, Alltagsworte: „Übertragen“ statt „Synchronisieren“ |
| Farbe | nie alleiniger Informationsträger; Vorzeichen und Text immer dazu |
| Vergrößerung | bei 200 % Systemschrift vollständig bedienbar |
| Zurück | überall ein beschrifteter Knopf; die Zurück-Taste verliert keine Eingaben |

Der Ziffernblock MUSS bei 360 × 640 px ohne Scrollen vollständig sichtbar sein. Kollidiert das mit einer Mindestgröße, wird zuerst Beiwerk entfernt und nicht die Tastengröße verkleinert.

### 6.2 Styleguide

**Charakter:** ruhig, klar, wie ein gutes Messgerät. Viel Fläche, große Zahlen, wenige Farben. Keine Verläufe, keine Fotos, keine Zierelemente, keine Emojis. Einzige Ausnahme ist das Herz auf der Über-Seite (6.5).

**Farben**

| Token | Wert | Verwendung | Kontrast |
|---|---|---|---|
| `--color-background` | `#eef4f7` | Seitenhintergrund | – |
| `--color-surface` | `#ffffff` | Karten, Zifferntasten, zweite Knöpfe | – |
| `--color-text` | `#10222e` | Text, Nulllinie, Fokusrahmen | 14,7:1 auf Grund |
| `--color-primary` | `#0b4a6f` | Hauptknopf, Stichtagswert, Knopfrahmen, App-Symbol | 8,5:1 auf Grund, 9,5:1 zu Weiß |
| `--color-primary-dark` | `#07324c` | gedrückter Hauptknopf | 13,4:1 zu Weiß |
| `--color-min` | `#184f94` | NT und Kälte | 7,3:1 auf Grund |
| `--color-max` | `#8a3600` | HT und Wärme | 7,3:1 auf Grund |
| `--color-secondary` | `#cfe0ea` | Vorzeichentaste, kleine Hilfstasten | Text 12,0:1 |
| `--color-notice` | `#ffe2b8` | Aufforderung, etwa „Thermometer zurücksetzen“ | Text 13,0:1 |
| `--color-error` | `#8f1d14` | nur echte Fehler, immer mit Text | 8,0:1 auf Grund |
| `--color-disabled` | `#cbd6dc` | gesperrter Knopf, Textfarbe `--color-text` | 11,0:1 |
| `--color-line` | `#d5e0e6` | Tabellen- und Gitterlinien | Dekor |
| `--color-comparison` | `#6b7f8b` | Vergleichslinien und Wetterstation im Diagramm, nie für Text | 4,2:1 zu Weiß |

- Das Rot des App-Symbols (`#e0552b`) kommt nur im Symbol vor.
- Bedeutung ist fest: Blau ist immer NT, Rostbraun immer HT, Petrolblau immer der Stichtagswert und Bedienung.
- Nur helles Design. Ein dunkles ist nicht Teil der ersten Version; `color-scheme: only light` verhindert automatisches Umfärben.

**Schrift:** Source Sans 3 (SIL Open Font License), Schnitte 400 und 700, als WOFF2 lokal ausgeliefert. Ersatz: `Verdana, sans-serif`. Die Null hat keinen Schrägstrich. In Tabellen gleich breite Ziffern (`font-variant-numeric: tabular-nums`).

| Rolle | Größe | Schnitt | Zeilenhöhe |
|---|---|---|---|
| Messwert in der Eingabe | 64 px | 700 | 1,0 |
| Großer Titel (Startseite, Gespeichert) | 44 px | 700 | 1,1 |
| Messwert auf Karten | 40 bis 48 px | 700 | 1,1 |
| Seitentitel | 32 bis 34 px | 700 | 1,2 |
| Zifferntasten | 34 px | 700 | 1,0 |
| Hauptknopf | 28 bis 30 px | 700 | 1,2 |
| Zweiter Knopf | 24 bis 26 px | 700 | 1,2 |
| Fließtext, Beschriftung | 20 bis 26 px | 400 | 1,35 |
| Diagrammachsen | 18 px | 400 | – |

Größen werden in `rem` umgesetzt (16 px = 1 rem), damit die Systemschriftgröße wirkt.

**Abstände und Formen**

- Abstände: 8, 12, 16, 20, 24, 32 px. Seitenrand am Handy 20 px.
- Rundung: 16 px für Karten und große Knöpfe, 12 px für kleine Knöpfe und Zifferntasten
- Keine Schatten außer der 2-px-Kante unter Zifferntasten (`#b5c8d3`)
- Handy einspaltig, Desktop über die volle Fensterbreite (siehe 6.4)

**Bausteine**

| Baustein | Aussehen |
|---|---|
| Hauptknopf | Fläche `--color-primary`, weiße Schrift, 76 bis 112 px hoch, volle Breite |
| Zweiter Knopf | weiß, 3 px Rahmen und Schrift in `--color-primary`, 80 bis 88 px hoch |
| Kleiner Knopf | weiß, 2 px Rahmen in `--color-primary`, mindestens 64 px hoch |
| Zifferntaste | weiß, 70 px hoch, drei Spalten, 8 px Abstand |
| Wertfeld | weiß, 3 px Rahmen in der Farbe der Messgröße, Klartext darunter |
| Karte | weiß, ohne Rahmen, 16 bis 24 px Innenabstand |
| Umschalter (Desktop) | aktiv wie Hauptknopf, inaktiv wie kleiner Knopf |
| Fokus | 4 px Rahmen in `--color-text`, 2 px Abstand |

- Gedrückte Tasten reagieren sofort sichtbar durch dunklere Fläche. Keine Animation länger als 150 ms, bei „Bewegung reduzieren“ keine.
- Diagramme: Hauptlinie 4 px, Vergleich gepunktet 3 px in `--color-comparison`, Wetterstation gestrichelt 3 px in `--color-comparison`, jeweils beschriftet.

**Sprache:** kurze Sätze, Alltagsworte, Aufforderung mit „bitte“. Zahlen mit Komma, echtes Minuszeichen (`−`), Einheit mit Leerzeichen: `−3,7 °C`.

**Referenz:** Die Mockups „Gradmesser Mockups“ zeigen die Umsetzung. Bei Widerspruch gilt diese Spezifikation.

### 6.3 App-Symbol

Weißes Thermometer mit roter Säule auf Petrolblau. Die folgende SVG-Datei ist die verbindliche Quelle (`icon-maskable.svg`):

```svg
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">
  <rect width="512" height="512" fill="#0b4a6f"/>
  <g transform="translate(-26 -8)">
    <rect x="206" y="90" width="100" height="260" rx="50" fill="#ffffff"/>
    <circle cx="256" cy="366" r="76" fill="#ffffff"/>
    <rect x="237" y="186" width="38" height="180" rx="19" fill="#e0552b"/>
    <circle cx="256" cy="366" r="48" fill="#e0552b"/>
    <path d="M336 140H384M336 192H366M336 244H384M336 296H366" stroke="#ffffff" stroke-width="16" stroke-linecap="round" fill="none"/>
  </g>
</svg>
```

| Datei | Größe | Verwendung |
|---|---|---|
| `icon.svg` | Vektor, Ecken mit `rx="96"` | Browser-Tab |
| `icon-192.png`, `icon-512.png` | 192, 512 px | Manifest, `purpose: "any"` |
| `icon-maskable-192.png`, `icon-maskable-512.png` | 192, 512 px, randlos | Manifest, `purpose: "maskable"` |
| `favicon-32.png`, `favicon-48.png` | 32, 48 px | ältere Browser |
| `badge-96.png` | 96 px, weiß auf transparent | Symbol in der Statusleiste bei Push |

- Die Dateien liegen in `gradmesser-icons.zip` bei und kommen nach `public/app-icons/`. Nicht `public/icons/`: Apache belegt `/icons/` in seiner Standardkonfiguration selbst.
- Das Motiv liegt vollständig in der sicheren Zone für runde Android-Symbole (Kreis mit 80 % Durchmesser).
- Manifest: `theme_color` `#0b4a6f`, `background_color` `#eef4f7`, `display` `standalone`, `lang` `de`

### 6.4 Desktop-Layout

Der Monitor des Vaters hat **2560 × 1080 px**. Die Oberfläche nutzt die **volle Breite**, ohne maximale Breite und ohne leere Seitenränder. Maßgeblich ist das maximierte Browserfenster mit rund 2560 × 940 px Innenfläche.

**Übersicht ab 2.200 px Breite: vier Spalten, ohne Scrollen**

| Spalte | Breite | Inhalt |
|---|---|---|
| 1 Navigation | etwa 240 px | Symbol, Name, die Hauptansichten als beschriftete Knöpfe mit Symbol vor dem Text, immer sichtbar: Übersicht, Zahlentabellen, Ein Tag, Dieser Monat, Dieses Jahr, Rekorde, Frost und Hitze, Mehr Auswertungen, Einstellungen; ganz unten Über Gradmesser mit der Version |
| 2 Hauptbereich | restliche Breite | oben Jahresverlauf mit Umschaltern, darunter „Alle Monate seit 1979“ |
| 3 Aktuelles | etwa 380 px | Ablesestatus mit dem Knopf zum Eintragen, letzte Ablesung, laufender Monat, Jahresmittel bisher |
| 4 Überblick | etwa 380 px | aktuelles Wetter der Station (7.5), Rekorde (drei höchste HT, drei tiefste NT), Frost und Hitze der letzten zehn Jahre |

- **Alle Monate seit 1979:** 48 Jahre als Spalten, 12 Monate als Zeilen. Die Farbe zeigt die mittlere Slot-Abweichung des Monats vom Referenzzeitraum, von Blau (kälter) über neutral bis Rostbraun (wärmer), begrenzt bei ±6 °C. Monate mit weniger als drei Werten bleiben weiß. Zeigen oder Antippen nennt Monat, Jahr und Abweichung in Klartext. Die Umschalter für Stichtag, NT und HT gelten für beide Diagramme.
- **Jahresmittel bisher:** Der Vorjahreswert umfasst nur dieselben Stichtage, sonst wäre der Vergleich verzerrt.
- **Zahlentabellen (T1 bis T3):** nutzen die gesamte Breite rechts der Navigation, siehe 7.6.
- **Einzelansichten (A1 bis A15):** Navigation bleibt links. Diagramm und zugehörige Tabelle stehen **nebeneinander**, nicht untereinander. A4 und A5 zeigen die Vergleiche in parallelen Spalten. Die Heatmap A9 nutzt die 72 Stichtage als Spalten.
- Zusätzliche Breite bekommt immer das Diagramm. Textzeilen werden höchstens 75 Zeichen lang, Schrift und Knöpfe werden nicht kleiner als in 6.1.

**Schmalere Fenster**

| Breite | Verhalten |
|---|---|
| 1.600 bis 2.199 px | rechts nur Spalte 3; die Karten von Spalte 4 stehen nebeneinander unter dem Hauptbereich; die Seite darf scrollen |
| 1.000 bis 1.599 px | Navigation links, alle Karten darunter in ein bis zwei Spalten |
| unter 1.000 px | Handy-Ansicht |

### 6.5 Über-Seite und Version

**Zugang:** am Handy unter **Einstellungen**, dort **Über Gradmesser**. Am Desktop ganz unten in der Navigation, mit der Versionsnummer darunter.

**Inhalt in dieser Reihenfolge**

1. Symbol, Name und Version: „Version 1.9.0 vom 14. März 2027“, darunter klein das Commit-Kürzel
2. **Was ist das?** „Gradmesser sammelt Temperaturen, die seit 1979 an festen Tagen von Hand abgelesen werden: sechsmal im Monat, immer der aktuelle, der tiefste und der höchste Wert. Die App ersetzt den Zettel und macht die Reihe über alle Jahre vergleichbar.“
3. Genau dieser Satz: **„Made with ❤️ für Wolfgang.“**
4. **Was ist neu?** Die letzten fünf Einträge aus `CHANGELOG.md` in Alltagssprache
5. **Quellen**
6. **Quellcode:** Verweis zum Git-Repository, bezogen auf die laufende Version

**Quellen**

| Quelle | Angabe |
|---|---|
| Messwerte | eigene Ablesungen seit 1979 |
| Vergleichswerte | „Deutscher Wetterdienst, Climate Data Center, Daten bearbeitet“, Name der Station, Verweis zum DWD und zur Lizenz CC BY 4.0 |
| Schrift | Source Sans 3, SIL Open Font License |
| App-Symbol | eigene Gestaltung |
| Software | alle ausgelieferten Bibliotheken mit Version, Lizenz und Lizenztext |

- Die Liste der Bibliotheken wird beim Bauen aus den Lockfiles von Composer und npm erzeugt, nie von Hand gepflegt. Fehlt eine Lizenzangabe, bricht der Build ab.
- Die Adresse des Repositorys kommt aus der Konfiguration (`repository_url`), weil sie einen Namen enthalten kann. Ist sie leer, entfällt der Verweis.
- Das Repository ist öffentlich. Der Verweis führt direkt zum Stand der laufenden Version.
- Die Seite ist offline lesbar. Externe Verweise öffnen sich in einem neuen Fenster.

**Version**

- Einzige Quelle ist die Datei `VERSION` im Format `Major.Minor.Patch`. Regeln zur Vergabe stehen in `CLAUDE.md`, Kapitel 6.
- Beim Bauen entsteht daraus zusammen mit Datum und Commit-Kürzel eine Datei `build-info.json`. Oberfläche, Schnittstelle (`/status`), Excel-Mail (Fußzeile) und Logs zeigen dieselbe Version.
- Läuft auf dem Gerät noch eine ältere Version als auf dem Server, lädt die App die neue beim nächsten Start. Eine angefangene Eingabe geht dabei nicht verloren.
- Umsetzung: Die App fragt beim Start und bei jeder Rückkehr in den Vordergrund nach einem neuen Service Worker und übernimmt ihn sofort, außer während der Erfassung. Dann geschieht es beim Verlassen der Erfassung. Startseite, Service Worker und Manifest werden nie zwischengespeichert, gebaute Dateien tragen eine Prüfsumme im Namen. Die Schnittstelle speichert der Service Worker nie zwischen.

---

## 7. Auswertungen

### 7.1 Gemeinsame Regeln

- Drei Messgrößen: **Stichtagswert**, **NT**, **HT**. Abgeleitet: **Spanne** = HT − NT.
- Zu jeder Kennzahl steht, **auf wie vielen Werten sie beruht** (`n`).
- **Referenzzeitraum** wählbar, Standard **1996–2025**. Begründung: 30 Jahre, nahezu lückenlos, vollständig nach dem Thermometerwechsel und auf Zehntelgrad erfasst.
- **Vollständigkeit:** Jahreswerte gelten je Messgröße ab 58 von 72 Stichtagen (80 %) als belastbar. Andere Jahre erscheinen ausgegraut und fließen nicht in Trend und Jahresranglisten ein. Der Schwellwert ist einstellbar.
- Das laufende Jahr ist als „läuft noch“ markiert und zählt nicht zu Trend und Jahresranglisten.
- Alle Werte des Vaters gehen in die Auswertung ein. Es gibt keine Kennzeichnung als „fehlerhaft“ und keinen Filter dafür.
- Um 1996 wurde das Thermometer gewechselt. Langzeitdiagramme zeigen bei 1996 eine dünne senkrechte Linie mit der Beschriftung „neues Thermometer“.

### 7.2 Definitionen

| Begriff | Definition |
|---|---|
| Mittelwert | arithmetisches Mittel der vorhandenen Werte |
| Median | mittlerer Wert; bei gerader Anzahl Mittel der beiden mittleren |
| Quantile (P10, P25, P75, P90) | lineare Interpolation, Typ 7 (wie Excel `QUANTIL.INKL`) |
| Standardabweichung | Stichprobe, Teiler n − 1 |
| Abweichung eines Slots | Wert minus Mittel desselben `(month, slot)` im Referenzzeitraum |
| Jahresabweichung | Mittel der Slot-Abweichungen des Jahres; verhindert Verzerrung durch Lücken |
| Trend | Theil-Sen-Steigung der Jahresabweichungen, in °C pro Jahrzehnt |
| Rang | 1 + Anzahl der Werte, die strikt wärmer (oder kälter) sind |
| Jahreszeiten | meteorologisch; der Winter 2026 umfasst Dez 2025 bis Feb 2026 |
| Frostzeitraum | NT < 0 °C |
| Dauerfrostzeitraum | HT < 0 °C |
| Warm- und Hitzezeitraum | HT ≥ 25 °C beziehungsweise HT ≥ 30 °C |

„Zeitraum“ ist bewusst gewählt. „Frosttage“ oder „Hitzetage“ wären falsch, weil ein Slot mehrere Tage abdeckt.

### 7.3 Ansichten

| Nr. | Ansicht | Inhalt | Handy |
|---|---|---|---|
| A1 | **Ein Stichtag** | Datum wählen: drei Werte, Uhrzeit, Zeitraum, Bemerkung; Vorjahr, Mittel, Median, Rang, Rekorde; Verlauf über alle Jahre | ja |
| A2 | **Monat** | sechs Stichtage als Tabelle und Diagramm; Mittel, Median, Min, Max; Vergleich mit Vorjahr und Referenz | ja |
| A3 | **Jahr** | Jahresverlauf mit P10–P90-Band und Median; Monatstabelle; Kennzahlen | ja |
| A4 | **Jahre vergleichen** | 2 bis 5 Jahre übereinander, Differenztabelle je Monat | 2 Jahre |
| A5 | **Zeiträume vergleichen** | zwei frei wählbare Spannen, etwa 1979–1988 und 2017–2026: Mittel, Median, Streuung, Differenz je Monat | vereinfacht |
| A6 | **Monate über die Jahre** | „Alle Julis seit 1979“: Zeitreihe, Rangliste, Mittel, Median | ja |
| A7 | **Jahreszeiten** | vier Jahreszeiten über alle Jahre, Rangliste | vereinfacht |
| A8 | **Jahrzehnte** | Kennzahlen je Jahrzehnt mit Anzahl und Vollständigkeit | vereinfacht |
| A9 | **Heatmap** | Jahre × 72 Stichtage, Farbe als Wert oder Abweichung; Lücken sichtbar | nein |
| A10 | **Rekorde** | Top 10 warm und kalt je Messgröße, gesamt und je Monat; größte Spanne; größte Sprünge zwischen Stichtagen | ja |
| A11 | **Frost und Hitze** | Anzahl je Jahr; erster und letzter Frostzeitraum je Winter (1.7.–30.6.); längste Folgen | ja |
| A12 | **Trend** | Jahresabweichungen als Balken, Trendlinie, Steigung ab 1996 (Standard) und ab 1979 | vereinfacht |
| A13 | **Verteilung** | Histogramm und Boxplot je Monat | nein |
| A14 | **Vollständigkeit** | erfasste Stichtage je Jahr, Lücken | nein |
| A15 | **Vergleich mit der Wetterstation** | siehe 7.5 | vereinfacht |

**Startseite der Auswertung**

- Handy: fünf große Knöpfe: *Ein Tag*, *Dieser Monat*, *Dieses Jahr*, *Rekorde*, *Frost und Hitze*. Darunter „Mehr Auswertungen“.
- Desktop: Übersicht nach 6.4. Sie ist dort zugleich die Startseite „/“.

### 7.4 Diagramme

- Achsen beschriftet mit °C, Nulllinie hervorgehoben
- Antippen eines Punkts zeigt Datum und Wert in einer festen Zeile unter dem Diagramm
- Zu jedem Diagramm gibt es die Daten als Tabelle
- Lücken bleiben Lücken und werden nicht durch Linien überbrückt
- Farben aus dem Styleguide (6.2): Blau für NT, Rostbraun für HT. Auch bei Rot-Grün-Schwäche unterscheidbar.

### 7.5 Vergleich mit der Wetterstation

**Quelle:** Deutscher Wetterdienst (DWD), Climate Data Center, nächstgelegene Station zum Standort des Thermometers. Stations-ID und Anzeigename stehen in den Einstellungen (`settings`), nie im Code. Welche Station gilt, steht in `local/environment.md`.

| Daten | Abdeckung der gewählten Station | Verwendung |
|---|---|---|
| Tageswerte `daily/kl`: `TXK` (Maximum), `TNK` (Minimum) | seit 01.01.1881 | Vergleich für HT und NT ab 1979 |
| Stundenwerte `hourly/air_temperature`: `TT_TU` | seit 01.01.1955 | Vergleich für den Stichtagswert, nur bei bekannter Uhrzeit |

Basisadresse: `https://opendata.dwd.de/climate_environment/CDC/observations_germany/climate/`

**Berechnung je Stichtag**

- Stations-HT = höchstes `TXK` im Zeitraum des Slots, Stations-NT = niedrigstes `TNK` im Zeitraum. Beispiel 20.12.: Tage 16.12. bis 20.12.
- Nie den Einzeltag vergleichen, weil NT/HT des Vaters mehrere Tage abdecken.
- Fehlt an einem Tag des Zeitraums der Stationswert, gibt es für diesen Slot keinen Vergleich.
- Fehlt die vorige Ablesung des Vaters, wird der Slot angezeigt, geht aber nicht in Durchschnitte ein. Sein Wert kann dann einen längeren Zeitraum abdecken.
- Stichtagswert: Stundenwert, der der Ablesezeit am nächsten liegt. Ortszeit nach UTC umrechnen. Den Zeitbezug älterer Stundenwerte anhand der Metadaten im ZIP prüfen.
- Abweichung = eigener Wert minus Stationswert
- Der Vergleich ist auf Tage genau. Die Ablesung mitten am Tag kann den Zeitraum leicht verschieben. Das wird hingenommen.

**Anzeige**

- **A1 Ein Stichtag:** zusätzliche Zeile „Wetterstation [Ort]: 9,8 °C (eigener Wert 2,2 °C höher)“
- **A2, A3, A6:** Schalter „Wetterstation einblenden“, Standard aus; die Station erscheint als graue, gestrichelte Linie
- A1 zeigt die Station als eigene Karte: Überschrift „Wetterstation [Ort]“, darunter je Messgröße eine Zeile wie „HT: 9,8 °C (eigener Wert 2,2 °C höher)“. Fehlt der Stationswert: „kein Vergleich“.
- Der Schalter gilt für A2, A3 und A6 gemeinsam, bis die App neu lädt. In A2 kommt mit ihm eine Spalte „Station“ in die Tabelle, in allen drei Ansichten der Stationswert in die Zeile unter dem Diagramm. Beim Stichtagswert steht zusätzlich der Hinweis „Für den Stichtagswert gibt es den Vergleich nur, wenn die Ablesezeit bekannt ist.“, weil importierte Ablesungen keine Uhrzeit haben.
- A6 vergleicht je Jahr das Mittel der Station über dieselben Stichtage, an denen auch ein eigener Wert vorliegt.
- **A15:** beide Reihen übereinander, Abweichung je Stichtag, mittlere und mediane Abweichung je Monat und je Jahr, größte Abweichungen, jeweils mit `n`
- A15 zeigt ein Jahr (`GET /statistics/station?year=`), blättert wie A3 und ist unter „Mehr Auswertungen“ erreichbar. Monate gelten für das gewählte Jahr, Jahre und die zehn größten Unterschiede (nach Betrag) für alle Jahre seit 1979. Stichtage ohne vorige Ablesung stehen mit * in der Tabelle, zählen aber weder für Mittel und Median noch für die größten Unterschiede. Ohne Station verweist die Ansicht auf den Admin-Bereich.
- Exporte: „Als Excel“ schreibt die Quelle kursiv unter jede Tabelle, sobald die Seite eine zeigt; „Als Bild“ setzt sie als Fußzeile unter das Diagramm; „Drucken“ übernimmt sie von der Seite.
- Neutrale Worte: „höher“, „niedriger“, „Unterschied“. Nicht: „Fehler“, „falsch“, „unplausibel“. Keine Warnfarben.
- Hilfetext: „Eine Wetterstation misst an einem anderen Ort und unter genormten Bedingungen. Unterschiede sind normal.“
- Quellenangabe bei jeder Anzeige und in Exporten: „Quelle: Deutscher Wetterdienst, eigene Auswertung“ (Lizenz CC BY 4.0)

**Abruf**

- Erstbefüllung: ZIP der Station aus `historical/`, danach `recent/`. Der historische Dateiname enthält das Enddatum und wird über die Verzeichnisliste ermittelt, nicht fest eingetragen.
- Laufend: einmal täglich über den gemeinsamen Cron mit `recent/`. Dieses Archiv umfasst rollierend etwa die letzten 500 Tage bis gestern.
- Werte aus `recent/` sind noch nicht endgültig geprüft und dürfen sich ändern. Sie werden deshalb aktualisiert.
- Einmal im Jahr wird `historical/` neu geladen.
- Fehlwerte (laut DWD-Format `-999`) werden `NULL`. Vor der Umsetzung an einer echten Datei prüfen.
- Dateien zeilenweise lesen, nur Daten ab 1979 speichern. Kein Entpacken in einen öffentlichen Ordner.
- Ein Ausfall des DWD-Servers darf Erfassung, Statistik und Monatsversand nie stören. Abruf mit Zeitlimit von 20 s, Fehler nur im Admin-Bereich anzeigen.
- Die Daten werden immer vom eigenen Server geladen, nie direkt vom Handy.
- Eingetragen wird im Admin-Bereich nur die Stations-ID (bis zu fünf Ziffern, gespeichert fünfstellig). Den Namen liefern die Metadaten im Tages-ZIP. Leeres Feld entfernt die Station, die gespeicherten Werte bleiben.
- Nach dem Eintragen einer neuen ID lädt der nächste Cronlauf `historical/` und `recent/`, auch außerhalb der 05:00-Regel. Danach läuft der Abruf täglich ab 05:00 Uhr. Wiederholung und Fehlergrenze wie bei den anderen Aufgaben (Kapitel 9a).
- Stundenwerte werden nur für die Tage gespeichert, auf die bei einer Ablesung mit Uhrzeit die nächstgelegene Stunde fällt, gerechnet in UTC. Gespeichert wird in UTC. Liegen die Stundenwerte laut Metadaten in MEZ, wird eine Stunde abgezogen. Fehlt der Zeitbezug, wird die Stunde verworfen.
- Fehlt beim DWD das Tagesarchiv der Station, gilt der Abruf als fehlgeschlagen. Fehlen nur die Stundenwerte, wird ohne sie weitergemacht.

**Aktuelles Wetter auf der Startseite**

- Ist eine Station eingetragen, zeigt die Startseite unter der letzten Ablesung eine Karte „Wetterstation [Ort]“ (am Desktop oben im Überblick, siehe 6.4): Wettersymbol mit Text, „Jetzt“ mit der jüngsten Lufttemperatur, „Tief seit [Tag]“ und „Hoch seit [Tag]“ für den laufenden Zeitraum, „Stand [Uhrzeit] Uhr“ und die Quellenangabe. In der Erfassung steht der Block bewusst nicht, damit der Stationswert die Ablesung nicht beeinflusst.
- Zeitraum: ab dem Tag nach dem letzten Stichtag bis heute, wie beim Vergleich je Stichtag. Ist heute Stichtag, gehört heute noch dazu.
- Temperatur und Extreme kommen aus den Zehnminutenwerten `10_minutes/air_temperature/now/10minutenwerte_TU_{ID}_now.zip` (`TT_10`) und `10_minutes/extreme_temperature/now/10minutenwerte_extrema_temp_{ID}_now.zip` (`TX_10`, `TN_10`). Die Zeitstempel liegen in UTC und enthalten nur den heutigen UTC-Tag; gespeichert wird deshalb jeder Abruf, gehalten werden 14 Tage.
- Tief und Hoch je Tag: Tageswerte aus `recent/` gehen vor, sonst die Zehnminutenwerte des Ortstags. Fehlt für einen vergangenen Tag beides, entfällt die Angabe. Heute darf noch fehlen.
- Das Wettersymbol kommt aus der Wettermeldung `https://opendata.dwd.de/weather/weather_reports/poi/{Kennung}-BEOB.csv`, Spalte `present_weather` (stündlich, UTC, Fehlwert `---`). Die Codes 1 bis 31 und ihre Texte folgen der DWD-Zuordnung „present_weather (aktuelles Wetter)“, von „wolkenlos“ bis „Böen“. Unbekannte Codes zeigen kein Symbol. Bei klarem oder heiterem Himmel zeigt das Symbol nachts den Mond; Tag und Nacht werden für die Mitte Deutschlands berechnet.
- Die Kennung der Wettermeldung trägt der Admin freiwillig neben der Stations-ID ein (fünf Zeichen aus Ziffern, Großbuchstaben und `_`, etwa `10488`). Ohne sie gibt es kein Symbol, die Temperaturen bleiben.
- Werte älter als drei Stunden zeigt die Startseite nicht. Gibt es nichts anzuzeigen, fehlt die Karte, ebenso ohne Netz.
- Abgerufen wird über den gemeinsamen Cron etwa jede halbe Stunde (frühestens 25 Minuten nach dem letzten Start), mit demselben Zeitlimit von 20 s. Fällt nur die Wettermeldung aus, bleiben die Temperaturen gespeichert. Die Startseite fragt nie selbst beim DWD.

**Geprüfte Alternativen**

| Quelle | Warum nicht |
|---|---|
| Bright Sky | bequeme JSON-Schnittstelle zu DWD-Daten, aber ein zusätzlicher Dienst ohne Vorteil für Tageswerte |
| Open-Meteo, ERA5 | lückenlos ab 1940, aber berechnete Gitterwerte statt Messungen; brauchbar, falls keine Station in der Nähe liegt |

### 7.6 Zahlentabellen

Der Vater stöbert gern in seinen Zahlen, wie bisher in Excel. Die Tabellen sind deshalb eine **eigene Hauptansicht** am Desktop, in der Navigation direkt nach „Übersicht“, und kein Anhängsel der Diagramme.

| Nr. | Tabelle | Zeilen | Spalten |
|---|---|---|---|
| T1 | **Monate** (Standard) | 12 Monate, darunter Zeile „Jahr“ | Jahre |
| T2 | **Alle Ablesetage** | 72 Stichtage, mit Trennlinie je Monat | Jahre |
| T3 | **Jahresliste** | Jahre, neueste oben | Mittel, Median, kleinster und größter Wert je Messgröße; Anzahl Ablesungen; Zeiträume mit Frost und ab 30 °C |

**Umschalter** (große Knöpfe, immer sichtbar)

- **Messwert:** Abgelesen, Tiefster, Höchster
- **Monatswert** (nur T1): **Durchschnitt** (Standard), Median, Kleinster, Größter
- **Jahre** (T1, T2): Alle, ältere Hälfte, neuere Hälfte. Bei einer Hälfte werden Schrift und Spalten größer.
- **Farben:** aus (Standard) oder an. Eingeschaltet färben sich die Zellen zart blau oder braun, je nach Abstand zu „Üblich“.

**Berechnung**

- Zelle in T1 = gewählte Kennzahl über die bis zu sechs Einzelwerte des Monats
- Zeile „Jahr“ = Kennzahl über alle Einzelwerte des Jahres, nicht über die Monatswerte
- Spalte **Gesamt** = Kennzahl über alle Einzelwerte der Zeile in den angezeigten Jahren
- Spalte **Üblich** = dieselbe Kennzahl im Referenzzeitraum
- In T2 steht in der Zelle der Einzelwert, „Gesamt“ und „Üblich“ sind Mittelwerte.
- Monate mit weniger als drei und Jahre mit weniger als 58 Werten erscheinen *schräg* und zählen nicht für die Hervorhebung. Leere Zellen bleiben leer.
- Je Zeile sind das wärmste Jahr (braun, fett) und das kälteste (blau, fett) hervorgehoben, bei Gleichstand alle.

**Bedienung wie in Excel**

- Kopfzeile und erste Spalte bleiben beim Scrollen stehen. Bei 2560 px passt T1 mit allen Jahren ohne Scrollen auf den Schirm, T2 scrollt nur senkrecht.
- Zeigen auf eine Zelle hebt Zeile und Jahr hervor. Eine feste Zeile über der Tabelle nennt den Wert im Klartext: „Juli 2010: Durchschnitt 22,4 °C aus 6 Ablesungen, üblich 21,9 °C“ (Beispielwerte).
- Pfeiltasten bewegen die Markierung. Enter oder Klick öffnet die Einzelwerte: aus T1 den Monat (A2), aus T2 den Stichtag (A1). „Zurück“ führt an dieselbe Stelle.
- Klick auf eine Jahreszahl öffnet das Jahr (A3).
- **Kopieren** legt die Tabelle so in die Zwischenablage, dass sie sich in Excel einfügen lässt. **Als Excel** unter der Tabelle exportiert genau die angezeigte Tabelle (8).
- Die gewählten Umschalter bleiben je Gerät gespeichert.
- Es wird nichts versehentlich geändert: Die Tabellen sind nur zum Lesen. Ändern geht über den geöffneten Stichtag.

**Darstellung**

- Zahlen rechtsbündig, eine Nachkommastelle, gleich breite Ziffern. Schrift 18 px bei „Alle“, 24 px bei einer Hälfte. Das ist die einzige Ausnahme von der Mindestgröße 20 px in 6.1.
- Passen die Jahre bei 18 px nicht mehr in die Breite (kleinere Fenster oder ab etwa 2030), scrollt die Tabelle waagerecht und startet beim neuesten Jahr. Die Schrift wird nie kleiner.
- **Handy:** T1 mit drei Jahren nebeneinander und den Knöpfen „Früher“ und „Später“. T2 und T3 nur am Desktop.

---

## 8. Export

| Format | Inhalt |
|---|---|
| **Excel (.xlsx)** | gewohnte Liste wie in Kapitel 9 oder nur die aktuelle Ansicht |
| **CSV** | flache Datenliste, eine Zeile je Stichtag mit Uhrzeit und Bemerkung; UTF-8 mit BOM, Semikolon, Dezimalkomma |
| **PDF** | über eine Druckansicht des Browsers, A4, mit Diagramm und Tabelle |
| **PNG** | einzelnes Diagramm |
| **JSON** | vollständige Daten für Umzug und Sicherung, nur Admin |

- Filter: Zeitraum, Messgröße
- Auf dem Handy öffnet der Export den Teilen-Dialog, sonst den Download.
- Texte in Exporten, die mit `=`, `+`, `-` oder `@` beginnen, werden als Text geschrieben.

**Wo die Exporte liegen**

- **Daten exportieren** ist eine eigene Seite: Jahre von bis und Werte wählen, darunter die Knöpfe „Als CSV-Datei“ und „Als Excel-Liste“. Erreichbar unter „Auswertung“ und „Mehr Auswertungen“.
- Unter jeder Auswertung steht eine Knopfzeile mit **Als Excel** (genau die angezeigten Tabellen, je Tabelle ein Blatt) und **Drucken** (Druckansicht A4 quer, ohne Navigation und Bedienknöpfe). Ohne Tabelle, etwa bei der Heatmap, gibt es nur „Drucken“.
- Unter jedem Diagramm einer Auswertung steht **Als Bild**: ein PNG mit dem Namen des Diagramms als Titel.
- Der JSON-Export liegt im Admin-Bereich unter „Umzug und Sicherung“. Er enthält Ablesungen, Änderungsverlauf und Einstellungen, aber keine Zugänge, Geräte oder Push-Anmeldungen.

---

## 9. Monatlicher Excel-Versand

### 9.1 Aufbau der Mappe

Der Vater bekommt **seine Liste in der ihm bekannten Form**, ohne zusätzliche Blätter. Dateiname `Temperaturen_2026-12.xlsx`.

- Die App **baut die Mappe im Code nach**, es gibt keine Vorlagendatei: So kann nichts aus der echten Datei ins öffentliche Git gelangen. Schrift (Tahoma 12), Spaltenbreiten, Farben, Zahlenformate, fixierte erste Zeile und Spalte sowie die Beschriftung der Stichtage entsprechen dem Original. Dateieigenschaften wie Autor oder Firma bleiben leer. Uneinheitliche Einzelformate des Originals (zentrierte oder rote Zellen in einzelnen Jahren) werden nicht nachgebaut; Minuswerte sind über das Zahlenformat rot.
- Blätter `Sichtag`, `nT`, `hT` mit unveränderten Namen und in dieser Reihenfolge. Die leeren Blätter `Tabelle4` und `Tabelle5` entfallen.
- Jahre als Spalten ab `C`, Stichtage als Zeilen 2 bis 78 in sechs Blöcken mit Leerzeile
- Beide Mittelwertspalten bleiben an ihrem Platz und reichen in **allen** Zeilen von 1979 bis zum laufenden Jahr:
  - Spalte `B` auf `Sichtag`. Im Original endet sie überall 2013 (`=AVERAGE(C2:AK2)`), das ist nicht beabsichtigt.
  - Die Spalte rechts auf allen drei Blättern (heute `BA`). Im Original endet sie in 41 von 216 Zellen zu früh.
- Auf `Sichtag` zeigen beide Spalten danach dieselben Werte.
- Ab 2028 wird vor der Leerspalte je Jahr eine Spalte eingefügt. Die Mittelwertspalte rückt mit.
- Zeilen ohne Werte dürfen kein `#DIV/0!` zeigen.
- Uhrzeiten, Stationswerte und Auswertungen gehören nicht in diese Datei.
- Weicht der echte Tag der Ablesung vom Stichtag ab, trägt jede Zelle dieses Stichtags mit Wert auf allen drei Blättern einen Excel-Kommentar „Abgelesen am 26.12.2026“ und einen hellgelben Hintergrund.
- Der 29. Februar behält den hellblauen Hintergrund des Originals und bekommt an Zellen mit Wert zusätzlich den Kommentar „29. Februar“. Weicht dort auch der Ablesetag ab, stehen beide Hinweise im Kommentar, und Gelb geht vor Blau.

### 9.2 Ablauf

- Geprüft wird täglich ab 07:00 Uhr über den gemeinsamen Cron (Kapitel 9a).
- Ab dem 1. wird der Vormonat verschickt, sobald alle sechs Stichtage erfasst sind.
- Spätestens am **5.** geht die Mail auch unvollständig raus, mit klarer Liste der fehlenden Stichtage.
- Je Monat und Empfänger genau ein automatischer Versand. Die Eindeutigkeit sichert die Tabelle `report_deliveries`.
- Bei einem Fehler wird es an den folgenden Tagen erneut versucht, höchstens fünfmal. Danach sieht der Admin einen deutlichen Hinweis in der App.
- War der Cronjob ausgefallen, wird nur der letzte Monat nachgeholt.
- Admin-Knöpfe: **Vorschau herunterladen**, **Jetzt senden**, **Erneut senden**
- **Einziger Empfänger ist der Vater.** Die Adresse steht in den Einstellungen; der Vater und der Admin können sie sehen und ändern. Ohne Adresse wird nichts verschickt.

**Mailtext:** kurz und in Klartext, zwei bis drei Sätze mit Monatsmittel und Vergleich zum Vorjahr. Betreff: `Temperaturen Dezember 2026`.

---

## 9a. Ein Cron für alles

Es gibt **genau einen Cron-Eintrag**. Er startet `bin/cron.php`, und dieses Skript entscheidet selbst, was fällig ist. Neue geplante Funktionen kommen als Aufgabe in dieses Skript, nie als weiterer Cron-Eintrag.

| Variante | Eintrag | Wann |
|---|---|---|
| Standard | `*/15 * * * *` | wenn der Hoster 15-Minuten-Takt erlaubt |
| Ersatz | `45 * * * *` | wenn nur stündlich möglich ist; trifft 16:45 genau, die zweite Erinnerung kommt dann um 19:45 |

**Aufgaben in dieser Reihenfolge**

| Aufgabe | Fällig (Ortszeit) | Wie oft |
|---|---|---|
| Erinnerungen senden (5.7) | 16:45 bis 17:00 und 19:00 bis 21:00 | je Stichtag und Art einmal |
| Datenbank sichern | ab 03:00 | täglich |
| Wetterstation aktualisieren (7.5) | ab 05:00 | täglich |
| Aktuelles Wetter holen (7.5) | immer, wenn eine Station eingetragen ist | etwa halbstündlich |
| Monatsversand prüfen (9.2) | ab 07:00 | täglich |
| Aufräumen: Kopplungscodes, alte Sicherungen | ab 03:00 | täglich |

**Regeln**

- Fälligkeit immer in `Europe/Berlin` berechnen, unabhängig von der Zeitzone des Servers. Sommer- und Winterzeit brauchen dadurch keine Änderung am Cron.
- „Ab“-Aufgaben laufen beim ersten Start nach der genannten Zeit, wenn sie an diesem Tag noch nicht erfolgreich waren. Fällt ein Lauf aus, holt der nächste sie nach.
- Schlägt eine tägliche Aufgabe fehl, gibt es frühestens nach einer Stunde einen neuen Versuch, höchstens drei pro Tag. Für den Monatsversand gelten die eigenen Grenzen aus 9.2: ein Versuch pro Tag.
- Erinnerungen laufen immer zuerst. Jede Aufgabe ist gekapselt: Ein Fehler in einer stoppt die anderen nicht.
- Pro Lauf höchstens eine lange Aufgabe (Sicherung, Wetterstation, Monatsversand). Die nächste folgt im nächsten Lauf. So bleibt jeder Lauf unter 30 s.
- Ist nichts fällig, endet das Skript sofort nach einer kurzen Abfrage.
- Eine Sperre verhindert parallele Läufe. Eine verwaiste Sperre verfällt nach 10 Minuten.
- Aufruf als PHP-CLI, ersatzweise als URL mit geheimem Token.
- Der Admin-Bereich zeigt je Aufgabe den letzten Erfolg und warnt, wenn der Cron seit mehr als zwei Stunden nicht gelaufen ist.

**Sicherung:** konsistent über `VACUUM INTO` oder die SQLite-Backup-API. Aufbewahrt werden 30 Tages- und 12 Monatsstände.

---

## 10. Import der Historie

Quelle: `Temperaturen.xlsx`, Stand 25.12.2026. Einmaliger, wiederholbarer Import über die Admin-Oberfläche und die Kommandozeile.

### 10.1 Aufbau der Quelle

- Blätter `Sichtag` (Stichtagswert), `nT`, `hT`. `Tabelle4` und `Tabelle5` sind leer.
- Zeile 1: Jahre 1979–2027 in den Spalten `C` bis `AY`
- Zeilen 2–78: Stichtage in sechs Blöcken zu je 12 Monaten (5., 10., 15., 20., 25., Monatsletzter). Leerzeilen: 14, 27, 40, 53, 66.
- Spalte A: Datum mit dem Platzhalterjahr 2013. Nur Tag und Monat verwenden.
- Spalten `B` und `BA`: Mittelwertformeln, **nicht importieren**

### 10.2 Regeln

1. Jahr aus Zeile 1, Monat und Slot aus Spalte A. Beim Monatsletzten zählt der tatsächliche letzte Tag des Jahres, also in Schaltjahren der 29.02.
2. Leere Zelle ergibt `NULL`. Eine 0 bleibt 0.
3. Zeilen ohne jeden Wert erzeugen keinen Datensatz.
4. Umrechnung in Zehntel mit Rundung, nicht mit Abschneiden
5. `source = 'import'`, `reading_time = NULL`, außer in 10.4
6. Vor dem Schreiben gibt es eine Vorschau mit Anzahl und Lücken.
7. Ein zweiter Import überschreibt keine in der App erfassten oder geänderten Werte. Abweichungen werden gelistet.

### 10.3 Werte unverändert übernehmen

Alle Werte werden so importiert, wie sie in der Datei stehen. **Keine Korrektur, keine Markierung, keine Prüfliste.**

Zur Einordnung für Entwicklung und Tests: Bei einigen Stichtagen liegt der Stichtagswert außerhalb von NT und HT. Der Import darf daran nicht scheitern, und die Regeln aus 5.3 gelten nicht für importierte Werte. Wird ein solcher Tag in der App geändert, greift die normale Rückfrage. Enthält eine Zelle eine Formel statt einer Zahl, wird ihr Ergebnis übernommen. Die konkreten Fälle stehen in `local/reference-values.md`.

### 10.4 Uhrzeiten vom Zettel

Für einige Stichtage sind die Ablesezeiten bekannt. Der Import ergänzt sie aus `local/reading-times.csv` (Spalten `reading_date`, `reading_time`). Fehlt die Datei, bleiben die Uhrzeiten leer.

---

## 11. Anmeldung und Sicherheit

**Vater:** Er soll sich nie ein Passwort merken müssen.

**Erstes Gerät:** Der Admin erzeugt einen Code und gibt ihn auf dem Handy des Vaters ein.

**Weitere Geräte fügt der Vater selbst hinzu**, ohne Admin:

1. Auf einem angemeldeten Gerät: **Einstellungen**, dann **Weiteres Gerät hinzufügen**
2. Die App zeigt groß die Adresse, den Code in zwei Vierergruppen (`4827-1536`), die Restzeit und einen QR-Code.
3. Auf dem neuen Gerät die Adresse öffnen und den Code eintippen oder mit dem neuen Handy den QR-Code scannen.
4. Beide Geräte bestätigen: „Fertig. Dieses Gerät ist angemeldet“ und „Neues Gerät hinzugefügt: Computer“.

**Regeln für Codes**

- 8 Ziffern aus einem kryptografisch sicheren Zufallsgenerator, 15 Minuten gültig, einmalig nutzbar, in der Datenbank nur als Hash
- Je Benutzer ist nur ein Code aktiv. Ein neuer macht den alten ungültig, ebenso **Abbrechen**.
- Ein Code vom Vater koppelt immer nur Geräte mit Rolle `recorder`. Admin-Rechte sind darüber nie erreichbar.
- Der QR-Code enthält Adresse und Code, den Code nur im URL-Fragment (`#`), damit er in keinem Server-Log landet. Eingelöst wird erst nach Antippen von **Dieses Gerät anmelden**, nicht durch das bloße Öffnen.
- Zum Erzeugen ist Internet nötig. Ohne Netz erscheint ein Hinweis in Klartext.
- Falscher oder abgelaufener Code: „Der Code passt nicht oder ist abgelaufen. Bitte einen neuen erzeugen.“

**Meine Geräte** (in den Einstellungen)

- Liste mit Name (automatisch „Handy“ oder „Computer“, änderbar), Tag der Anmeldung und letzter Nutzung. Das aktuelle Gerät ist markiert.
- Andere Geräte kann der Vater nach einer Rückfrage entfernen, das aktuelle nicht. So sperrt er sich nicht aus.
- Höchstens fünf Geräte. Danach muss erst eines entfernt werden.
- Der Admin sieht alle Geräte, kann sie sperren und bekommt bei jeder neuen Kopplung eine kurze Mail.

**Dauer:** Das Gerät bleibt gekoppelt. Die Gültigkeit von 400 Tagen verlängert sich bei jeder Nutzung.

Läuft eine Kopplung ab, bleiben noch nicht übertragene Einträge auf dem Gerät erhalten.

**Admin:** Passwort, mindestens 8 Zeichen, `password_hash()`.

**Vorgaben**

- HTTPS erzwungen, HSTS
- Token im Cookie mit `HttpOnly`, `Secure`, `SameSite=Lax`; in der Datenbank nur als Hash
- CSRF-Schutz bei allen schreibenden Anfragen
- Begrenzung der Fehlversuche bei Code und Passwort: 5 pro 15 Minuten je IP, dazu eine globale Grenze für Codes
- ausschließlich Prepared Statements
- Content Security Policy ohne externe Quellen. Schriften und Bibliotheken liegen lokal, es gibt kein Tracking.
- Fehlerdetails nur im Log, nie in der Ausgabe

---

## 12. Schnittstelle

JSON unter `/api/v1`. Temperaturen als ganze Zehntel, Datumswerte im ISO-Format.

| Methode | Pfad | Zweck |
|---|---|---|
| POST | `/pairing` | Code einlösen |
| POST, DELETE | `/pairing/code` | Code für weiteres Gerät erzeugen oder verwerfen |
| GET, PATCH, DELETE | `/devices`, `/devices/{id}` | eigene Geräte anzeigen, umbenennen, entfernen |
| POST, DELETE | `/session` | Admin an- und abmelden |
| GET | `/status` | Version, Stand des Servers und laufende Aktualisierung (`updating`), ohne Anmeldung |
| GET | `/due` | fällige und überfällige Stichtage, nächste Ablesung, Ablesezeit, letzte Ablesung, erfasste Stichtage der letzten 30 Tage (für die Rechnung ohne Netz) |
| GET | `/readings?from=&to=` | Liste |
| GET | `/readings/ranges` | bisherige Spanne je Stichtag (Monat und Slot) für die Plausibilität ohne Netz |
| GET | `/readings/{date}` | ein Stichtag mit Vergleichswerten |
| PUT | `/readings/{date}` | anlegen oder ändern, mit `client_uuid` und `version` |
| DELETE | `/readings/{date}` | nur Admin |
| GET | `/settings` | Einstellungen, etwa die Ablesezeit |
| PUT | `/settings/target-time` | Ablesezeit ändern |
| PUT | `/settings/analysis` | Referenzzeitraum und Schwellwert ändern |
| POST, DELETE | `/push/subscription` | Erinnerung ein- und ausschalten |
| GET | `/statistics/{view}` | Auswertungen A1–A15 |
| GET | `/tables/{view}?metric=&statistic=&from=&to=` | Zahlentabellen T1–T3 |
| GET | `/export/csv`, `/export/xlsx` mit `?from=&to=&fields=` | Datenexport als CSV oder gewohnte Liste |
| GET | `/export/json` | vollständige Daten, nur Admin |
| POST | `/export/table` | Excel der aktuellen Ansicht aus den angezeigten Tabellen |
| * | `/admin/...` | Geräte, Import, Wetterstation, Versand, Sicherungen, Umgebungsprüfung |

`PUT /readings/{date}` antwortet mit:

- `200` oder `201`: gespeichert
- `409`: Versionskonflikt, mit dem Serverstand im Rumpf
- `422`: ungültig, etwa kein gültiger Stichtag, ein Stichtag, dessen Zeitfenster noch nicht begonnen hat, oder ein Ablesetag außerhalb des Fensters

Plausibilitätswarnungen kommen als `200`/`201` mit Feld `warnings`, wenn `confirmed: true` gesetzt ist. Sonst kommt `422` mit `code: "confirmation_required"`. Die Schnittstelle liefert Codes, die deutschen Texte dazu stehen in der Oberfläche.

Alle Kennzahlen berechnet das Backend, damit App, Export und Mail dieselben Zahlen zeigen.

---

## 13. Umsetzung in Etappen

Jede Etappe endet mit grünen Tests und einem lauffähigen Stand.

| Etappe | Inhalt | Fertig, wenn |
|---|---|---|
| 1 | Repository mit CI, Hooks und Versionierung aus `CLAUDE.md`, Deployskript, Über-Seite, Grundgerüst, Datenbank, Umgebungsprüfung, Import | Importzahlen aus 13.1 stimmen; läuft auf dem echten Hoster |
| 2 | Kopplung samt Geräteverwaltung, Erfassung, Plausibilität, Offline, PWA | Vater hat eine Ablesung ohne Hilfe erfasst |
| 3 | Zugriff auf Produktionsdaten (13.8), Frühere Werte, Zahlentabellen T1–T3, Ansichten A1–A3, A10, A11 | Referenzwerte aus 13.2 stimmen |
| 4 | gemeinsamer Cron, Erinnerungen, Excel-Liste, Versand, Sicherung | Push kommt auf seinem Handy an; Testmail kommt an; Sicherung ist erfolgreich zurückgespielt |
| 5 | übrige Auswertungen, Desktop-Übersicht, Exporte | Referenzwerte aus 13.3 stimmen |
| 6 | Wetterstation: Abruf, Vergleich, A15 | Tests aus 13.5 grün; Abruf läuft auf dem echten Hoster |

Das Repository ist öffentlich. Messwerte, Referenzwerte und Originaldatei liegen deshalb nur in `local/`. Die Referenztests lesen sie dort und werden übersprungen, wenn sie fehlen. Alle anderen Tests nutzen erfundene Werte. Die Referenzwerte wurden unabhängig von der App aus der Originaldatei berechnet.

### 13.1 bis 13.3 Referenzwerte

Die Sollwerte stehen in `local/reference-values.md`: 13.1 Import, 13.2 Grundkennzahlen und Zahlentabelle, 13.3 Referenz und Trend. Zusätzlich gibt es für jede Kennzahl aus 7.2 und jede Tabelle aus 7.6 einen Unittest mit kleinen erfundenen Reihen, deren Ergebnis von Hand nachgerechnet ist.

### 13.4 Abnahme der Erfassung

- [ ] −3,7 lässt sich ohne Handytastatur eingeben und wird als „Minus 3,7 Grad“ angezeigt.
- [ ] Eintrag im Flugmodus, App schließen, Netz einschalten, App öffnen: Der Wert ist genau einmal auf dem Server.
- [ ] Stichtag 9,6 mit HT 4,9 löst die Rückfrage aus.
- [ ] Beginn der Eingabe um 16:42, Speichern um 16:45, Übertragung um 19:00: Gespeichert ist 16:42.
- [ ] Die Startseite zeigt um 15:55 „Noch 1 Std. 5 Min. bis 17 Uhr“ und um 17:20 „20 Min. nach 17 Uhr“.
- [ ] Am 29.02.2028 ist Slot 6 fällig und wird mit dem 28.02. anderer Jahre verglichen.
- [ ] Ein paralleler Eintrag auf zwei Geräten führt zur Konfliktanzeige.
- [ ] Alle Bildschirme der Erfassung sind bei 360 × 640 px und bei 200 % Schriftgröße bedienbar.
- [ ] Farben, Schriftgrößen und Tastenmaße entsprechen dem Styleguide; ein automatischer Test prüft die Kontraste.
- [ ] Bei 2560 × 940 px füllt die Übersicht die ganze Breite und passt ohne Scrollen auf den Bildschirm.
- [ ] Tabelle T1 zeigt bei 2560 × 940 px alle Jahre ohne Scrollen. Kopfzeile und erste Spalte bleiben in T2 stehen.
- [ ] Eine kopierte Tabelle landet in Excel als Zahlen in den richtigen Zellen.
- [ ] Mit dem Leseschlüssel ist kein Schreiben möglich. Kein Lesebefehl liefert Token, Hashes oder vollständige Mailadressen.
- [ ] Ein abgelaufener, bereits ausgeführter oder veränderter Plan wird abgelehnt. Schlägt eine Änderung fehl, bleibt der ganze Plan ohne Wirkung.
- [ ] Die Über-Seite enthält Erklärung, den Satz „Made with ❤️ für Wolfgang.“, alle Quellen und den Verweis zum Git.
- [ ] Version in App, `/status`, `VERSION` und Git-Tag sind identisch.
- [ ] Jede ausgelieferte Bibliothek steht mit Lizenz auf der Über-Seite.
- [ ] Bei 1920, 1366 und 1100 px Breite ist nichts abgeschnitten und nichts überlappt.
- [ ] Das App-Symbol erscheint auf dem Startbildschirm unbeschnitten.
- [ ] Der Vater meldet seinen PC selbst an: Code am Handy erzeugen, am PC eintippen, ohne Hilfe des Admins.
- [ ] Ein benutzter, abgelaufener oder ersetzter Code funktioniert nicht mehr. Ein entferntes Gerät hat beim nächsten Aufruf keinen Zugriff mehr.
- [ ] Mit einem Code des Vaters entsteht nie ein Gerät mit Admin-Rechten.
- [ ] Installation und Betrieb auf Android (Chrome) funktionieren. Das ist das Zielgerät.
- [ ] Viele Cronläufe am selben Tag verschicken nur eine Mail und je Art nur eine Erinnerung.
- [ ] Um 16:45 kommt am Ablesetag ein Push bei geschlossener App. Antippen öffnet die Eingabe.
- [ ] Sind die Werte schon eingetragen oder ist kein Ablesetag, kommt kein Push.
- [ ] Die Erinnerung kommt im Sommer und im Winter um 16:45 Ortszeit, auch wenn der Server in UTC läuft.
- [ ] Ist der DWD-Server nicht erreichbar, kommen Erinnerung und Monatsmail trotzdem.
- [ ] Beim Hoster ist genau ein Cron-Eintrag angelegt.

### 13.5 Wetterstation und Excel-Liste

- [ ] Für den 20.12. gehen genau die Tage 16. bis 20.12. ein, für den 05.01. die Tage 1. bis 5.1., für den 28.02.2026 die Tage 26. bis 28.2.
- [ ] Fehlt ein Tageswert der Station, erscheint kein Vergleich statt eines falschen.
- [ ] Bei Stichtagen ohne Uhrzeit gibt es keinen Vergleich für den Stichtagswert.
- [ ] 17:00 Uhr Ortszeit wird im Winter zu 16:00 UTC, im Sommer zu 15:00 UTC.
- [ ] DWD-Server nicht erreichbar: Erfassung, Auswertung und Monatsmail laufen weiter.
- [ ] Die erzeugte Excel-Liste enthält für alle importierten Stichtage dieselben Werte wie das Original und denselben Aufbau.
- [ ] Alle Mittelwertformeln der Liste reichen bis zum laufenden Jahr. Auf `Sichtag` stimmen beide Mittelwertspalten überein.

### 13.6 Lieferumfang

- **Öffentliches** Repository auf GitHub mit Quellcode, Tests, CI und Deployskript nach den Regeln in `CLAUDE.md`
- `README.md`: lokale Entwicklung, Bauen, Deployment, Einrichten des Cron-Eintrags, Rücksicherung. Alles allgemein, ohne Angaben zur echten Umgebung
- Beispielkonfigurationen mit Platzhaltern
- Einseitige Anleitung für den Vater, große Schrift, zum Ausdrucken, ohne Namen und echte Adresse

### 13.7 Deployskript

`bin/deploy` liegt im Git, seine Umgebungsangaben nicht. Die Coding-KI darf es nach ausdrücklicher Freigabe selbst ausführen (Regeln in `CLAUDE.md`, Kapitel 7). Es liest Host-Eintrag, Basisordner, Adresse und PHP-Befehl aus `local/deploy.env` und bricht mit klarer Meldung ab, wenn etwas fehlt. Zugangsdaten braucht es keine: Die Anmeldung regelt SSH.

1. **Prüfen:** sauberer Arbeitsstand auf `main`, Version mit passendem Git-Tag, höher als auf dem Server, alle Tests grün, Konfiguration vollständig
2. **Bauen:** Frontend und `vendor/` ohne Entwicklungspakete in einen frischen Ordner
3. **Sichern:** Aktualisierungsmodus setzen, dann per SSH `bin/deploy-backup` auf dem Server ausführen und dessen Erfolg abwarten. Danach eine Kopie der Sicherung nach `local/prod-backups/` auf dem Rechner holen
4. **Hochladen:** per rsync über SSH nur geänderte Dateien, alle erst am Ende auf einmal ersetzt; Hostschlüssel wird geprüft
5. **Migrieren:** per SSH `bin/migrate` auf dem Server, danach Aktualisierungsmodus aufheben
6. **Kontrollieren:** Statusseite abrufen, Version und Commit vergleichen, Ergebnis melden

- `bin/deploy-check` ist ein eigener Befehl für Schritt 1 und 2. Er zeigt Version, Änderungen seit dem letzten Deployment, anstehende Migrationen und die Dateiliste, ohne auf dem Server etwas zu ändern.
- `bin/deploy <commit>` verlangt den geprüften Commit als Argument, in der Regel den Tag der Version, und bricht ab, wenn die Dateien des Arbeitsstands davon abweichen. Verglichen wird der Dateibaum, weil auf `main` der Merge-Commit steht und der Tag auf dem Versionscommit. Beim ersten Deployment kommt `--first` dazu: Dann gibt es noch keine Sicherung, und `local/config.php` muss auf dem Server schon liegen.
- `--rollback` stellt die vorige Programmversion wieder her, frühestens 0.9.0. Mit `--restore-db` spielt es nach Eingabe von „ja“ auch die Sicherung vom letzten Deployment zurück; ohne bleibt die Datenbank, wie sie ist.
- Bis zum Setzen des Aktualisierungsmodus ändert das Skript nichts auf dem Server. Läuft dort schon eine App, liest es vorher per `bin/migrate --status` Konfiguration und Datenbank; scheitert das, bricht es ab. Scheitert die Sicherung, hebt es den Modus wieder auf. Scheitern Hochladen oder Migration, bleibt er stehen, damit niemand einen halben Stand benutzt.
- Ein abgebrochenes Deployment lässt sich wiederholen: Steht der Server im Aktualisierungsmodus auf demselben Commit, gilt die gleiche Version als „abgebrochenes Deployment wird fortgesetzt“. `--first` gilt dabei weiter, solange auf dem Server noch keine Migration gelaufen ist.
- Konfiguration, Datenbank und Sicherungen auf dem Server werden nie überschrieben oder gelöscht.
- Während Hochladen und Migration zeigt die App einen Wartungshinweis. Die Erfassung läuft offline weiter.
- Zugangsdaten erscheinen nie in der Ausgabe.

**Aufbau auf dem Server.** Der Webroot zeigt auf `public/`. Daneben liegen `backend/`, `vendor/`, `bin/` und `build-info.json`, die das Skript pflegt. `.deploy/` gehört dem Skript: Dort liegt während eines Deployments die Datei `updating`. `local/` mit `config.php`, Datenbank, Sicherungen und Logs legt der Mensch an; das Skript fasst es nie an.

**Aktualisierungsmodus.** Solange `.deploy/updating` existiert, antworten die Schnittstelle und der Cron-Aufruf mit `503` und `code: "updating"` samt `Retry-After`, `bin/cron.php` überspringt seinen Lauf und `/status` meldet `updating: true`. Die App zeigt dann einen Hinweis, sammelt Ablesungen in der Warteschlange und fragt alle 30 Sekunden nach, bis der Server wieder bereit ist.

**Sicherung vor dem Deployment.** `bin/deploy-backup` legt `gradmesser-deploy-JJJJ-MM-TT-HHMMSS.sqlite` im Ordner der Sicherungen an; das Aufräumen der Tagessicherungen lässt diese Dateien stehen. Mit `--list` zeigt es sie, neueste zuerst, mit `--restore <datei>` spielt es eine davon zurück. Zurückspielen geht nur im Aktualisierungsmodus und nur mit diesen Dateien; der Stand davor landet als `before-restore-….sqlite` daneben.

**Kopie auf dem Rechner.** Damit eine Sicherung auch außerhalb des Hosters liegt, holt `bin/deploy` die eben angelegte Datei über `bin/maintenance backup` nach `local/prod-backups/` (Ordner nur für den Besitzer lesbar). Sie kommt erst unter ihrem Namen an, wenn sie sich als vollständige Gradmesser-Datenbank öffnen lässt; eine schon vorhandene, gültige Kopie bleibt stehen. Scheitert die Kopie, warnt das Skript nur und deployt weiter, denn die Sicherung auf dem Server ist da. `local/` ist nie im Git.

**Hochladen.** Das Skript nutzt `rsync` und `ssh` des Systems mit einem Host-Eintrag aus der SSH-Konfiguration; das `openrsync` von macOS genügt, denn das Ersetzen am Ende übernimmt das rsync auf dem Server als Empfänger. Hostschlüssel und Anmeldung prüft SSH selbst, ein Passwort steht nirgends. rsync vergleicht selbst, welche Dateien sich geändert haben, legt neue Fassungen zunächst als Zwischendateien ab und ersetzt sie erst am Ende alle auf einmal (`--delay-updates`). Dateien, die es nicht mehr gibt, löscht es nur in `public/`, `backend/`, `vendor/` und `bin/`; `local/` und `.deploy/` sind ausgeschlossen. Über SSH setzt und entfernt das Skript `.deploy/updating` und ruft `bin/deploy-backup` und `bin/migrate` auf, mit demselben PHP wie der Cron-Eintrag. Ein Rollback baut den vorigen Tag neu und gleicht ihn genauso ab.

### 13.8 Zugriff auf Produktionsdaten

Die Coding-KI kann Produktionsdaten lesen und nach ausdrücklicher Freigabe korrigieren. Die Befehle laufen lokal und rufen per SSH `bin/maintenance` auf dem Server auf, mit Host-Eintrag, Basisordner und PHP-Befehl aus `local/deploy.env` wie beim Deployment. Zugangsdaten oder eigene Schlüssel braucht es keine. Einen anderen Weg in die Produktion, etwa freies SSH, die Datenbankdatei oder eigene Skripte, gibt es nicht (`CLAUDE.md`, Kapitel 7).

**Lesen: `bin/prod-read <bereich>`**

- Bereiche: `status`, `readings`, `history`, `tasks`, `deliveries`, `reminders`, `settings`, `logs`, `backups`. Filter `--from=` und `--to=` für den Zeitraum, `--limit=` für die Anzahl (Standard 100, höchstens 1000). Ausgabe als Tabelle oder mit `--json` als JSON.
- Der Zeitraum gilt bei `readings` und `reminders` für den Stichtag, bei `history` für den Tag der Änderung, bei `deliveries` für den Tag des Anlegens, bei `logs` für den Tag der Logzeile und bei `backups` für den Tag der letzten Änderung der Datei (UTC). `backups` nennt Name, Art (`daily`, `deploy`, `maintenance`), Größe und Zeitpunkt, nie den Pfad auf dem Server.
- Die Datenbank wird dafür nur lesend geöffnet. Freie SQL-Abfragen gibt es nicht; jede Abfrage nennt ihre Spalten einzeln.
- Tokens, Hashes, Push-Schlüssel und Zugangsdaten werden nie geliefert. Alle übrigen Daten kommen vollständig, auch Mailadressen.

**Sicherungen holen: `bin/prod-backup [<datei>]`**

- Holt eine Sicherung nach `local/prod-backups/`, ohne Angabe die neueste. Übertragen wird sie über `bin/maintenance backup <datei>`, das nur Dateien herausgibt, deren Name einer der drei Arten von Sicherungen entspricht.
- Die Kopie wird wie beim Deployment geprüft, eine vorhandene gültige Kopie nicht erneut geholt. Auf dem Server ändert sich nichts.

**Schreiben in zwei Schritten**

1. `bin/prod-plan <datei.json>`: Der Server prüft die gewünschten Änderungen, legt den Plan in `maintenance_plans` ab und antwortet mit Vorher/Nachher-Liste, Warnungen und einer Prüfsumme. Fachdaten bleiben unverändert.
2. `bin/prod-write <prüfsumme>`: Führt nach der Freigabe genau diesen Plan aus.

Die Plandatei ist ein JSON-Objekt mit `reason` und einer Liste `changes`. Jede Änderung hat eine dieser Formen:

- `{"reading": "JJJJ-MM-TT", "set": {…}}` legt eine Ablesung an oder ändert sie. Erlaubte Felder: `current_tenths`, `min_tenths`, `max_tenths`, `read_on`, `reading_time`, `note`. Nicht genannte Felder bleiben, wie sie sind. `read_on` und `reading_time` gehören zusammen. Mindestens einer der drei Werte bleibt gesetzt.
- `{"reading": "JJJJ-MM-TT", "delete": true}` löscht eine Ablesung.
- `{"setting": "…", "value": "…"}` ändert eine Einstellung. `null` stellt den Standardwert wieder her.

Der Stichtag muss gültig sein und sein Zeitfenster schon begonnen haben. Die Plausibilitätsprüfung (Kapitel 5.3) liefert Warnungen, ebenso ein `read_on` außerhalb des Zeitfensters; sie verhindern nichts. Eine per Wartung angelegte oder geänderte Ablesung gilt wie eine in der App geänderte: Ein erneuter Import überschreibt sie nicht.

- Erlaubt sind nur: Ablesungen anlegen, ändern und löschen, dazu die unkritischen Einstellungen `target_time` und `report_recipient`. Nie änderbar sind Benutzer, Geräte, Schlüssel, Historie und Datenbankstruktur. Strukturänderungen kommen nur als Migration per Deployment.
- Jeder Plan braucht eine Begründung, umfasst höchstens 50 Datensätze, gilt 60 Minuten und lässt sich nur einmal ausführen.
- Hat sich ein betroffener Datensatz seit der Prüfung geändert (`version`), wird nichts geschrieben.
- Vor dem Schreiben entsteht eine Datenbanksicherung `gradmesser-maintenance-<Zeitpunkt>.sqlite` in `backup_path`. Scheitert sie, wird nicht geschrieben. Während eines Deployments wird nicht geschrieben. Alle Änderungen laufen in einer Transaktion.
- Jede Änderung steht in `reading_history` mit `actor = 'maintenance'` und Begründung, geänderte Einstellungen im Log. Der Admin bekommt eine kurze Mail.
- Rückgängig machen: `bin/prod-plan --revert <prüfsumme>` erzeugt den Gegenplan, der wieder freigegeben werden muss.

**Schutz**

- Die Grenzen oben setzt `bin/maintenance` auf dem Server durch, nicht das lokale Skript.
- `.claude/settings.json` verlangt vor `bin/deploy` und `bin/prod-write` eine Rückfrage. Jede Ausführung von `bin/prod-write` braucht die ausdrückliche Freigabe des Menschen.

---

## 14. Entscheidungen

- Es bleibt bei den sechs Stichtagen im Monat.
- Das Thermometer wird nach jeder Ablesung zurückgesetzt.
- Die Monatsmail enthält nur die gewohnte Liste und geht nur an den Vater.
- Der Vater nutzt ein Android-Handy.
- Um 1996 wurde das Thermometer gewechselt.
- Gespeichert werden echtes Datum und echte Uhrzeit der Ablesung, getrennt vom Stichtag. Eine Ablesung gehört zum nächstgelegenen Stichtag; die Mitte zählt zum früheren. 17:00 Uhr ist die übliche Ablesezeit, die Startseite zeigt den Abstand dazu.
- Die Werte des Vaters werden nicht hinterfragt.
- Erinnerung per Push 15 Minuten vor der Ablesezeit, zweite ab 19:00 Uhr, falls die Werte fehlen.
- Alle geplanten Aufgaben laufen über einen einzigen Cron-Eintrag.
- App-Symbol ist das Thermometer. Gestaltung nach Styleguide in 6.2.
- Weitere Geräte fügt der Vater selbst mit einem Code hinzu.
- Desktop-Zielauflösung ist 2560 × 1080 px, volle Breite nach 6.4.
- Vergleichsstation ist die nächstgelegene DWD-Station, festgelegt in den Einstellungen.
- Beide Mittelwertspalten der Excel-Liste umfassen alle Jahre.
- Referenzzeitraum und Schwellwert für belastbare Jahre stehen in den Einstellungen und gelten für alle Geräte und Auswertungen. Vater und Admin dürfen sie ändern. Der Zeitraum liegt zwischen 1979 und dem letzten abgeschlossenen Jahr und umfasst mindestens 10 Jahre.
- Eine Jahreszeit zählt für Ranglisten mit demselben Anteil an Stichtagen wie ein Jahr, aufgerundet: bei 58 von 72 also ab 15 von 18. Ein Monat über die Jahre (A6) zählt wie in den Zahlentabellen ab 3 Werten.
- Einzige Ausnahme von „keine Symbole ohne Text“ (6.1): Der Knopf „Einstellungen“ oben rechts im Kopf der Handy-Ansicht zeigt nur das Symbol, damit er nicht zu präsent ist. Er bleibt 64 × 64 px groß und heißt für Bildschirmleser „Einstellungen“.
- Am Desktop ist die Übersicht nach 6.4 die Startseite „/“. Der Ablesestatus mit dem Knopf zum Eintragen steht dort unter „Aktuelles“. Das Jahresmittel bisher wird mit dem Vorjahr nur über Stichtage verglichen, die in beiden Jahren einen Wert haben.
- Exporte nach 8: Datenexport auf einer eigenen Seite, je Auswertung eine sichtbare Knopfzeile „Als Excel“ und „Drucken“, „Als Bild“ unter jedem Diagramm. Die ganze Excel-Liste gibt es nur noch auf der Exportseite; „Als Excel“ bei den Zahlentabellen speichert die angezeigte Tabelle.
- Die Navigation am Desktop zeigt nur die Hauptansichten, damit sie mit Knöpfen nach 6.1 ohne Scrollen passt. Die übrigen Auswertungen stehen unter „Mehr Auswertungen“.
- Heatmap (A9): Die Farbe reicht wie in 6.4 von Blau über Grau zu Rostbraun, bei der Abweichung begrenzt auf ±6 °C, beim Wert auf ±25 °C um 0 °C. Lücken sind schraffiert, Stichtage, die noch kommen, bleiben leer.
- Verteilung (A13) umfasst alle Jahre. Der Boxplot zeigt den Kasten vom unteren bis zum oberen Viertel mit dem Median und Antennen bis zum tiefsten und höchsten Wert, ohne eigene Ausreißer. Das Histogramm hat Klassen zu 1 °C.
- Zahlentabellen mit Jahren als Spalten sind eine eigene Hauptansicht. Monatswert ist standardmäßig der Durchschnitt.
- Code, Datenbank und Schnittstelle sind englisch, Kommentare und Oberfläche deutsch.
- Entwickelt wird in gebündelten Branches. Jeder Commit braucht grüne Tests und einen Smoke-Test durch den Menschen. Eine eigene Versionsnummer gibt es je Auslieferung, nicht je Commit.
- Framework ist Slim 4 mit Vue 3, nicht Laravel.
- Die Coding-KI darf nach ausdrücklicher Freigabe deployen und Produktionsdaten korrigieren. Lesen darf sie ohne Freigabe.
- Deployt wird per rsync über SSH statt per SFTP mit `phpseclib`: rsync gleicht Änderungen selbst ab und ersetzt alle Dateien fast gleichzeitig, SSH-Konfiguration und `known_hosts` regeln Host und Schlüssel, und kein Passwort muss gespeichert werden. Die Anforderung „kein SSH voraussetzen“ ist damit aufgegeben. Sicherung und Migration laufen per SSH mit dem PHP der Kommandozeile, weil der Cron-Eintrag ohnehin darauf angewiesen ist; eigene HTTP-Aufrufe mit Deployschlüssel sind dadurch überflüssig.
- Auch der Zugriff auf Produktionsdaten (13.8) läuft per SSH über `bin/maintenance` statt über eine HTTP-Wartungsschnittstelle mit eigenen Lese- und Schreibschlüsseln. Der SSH-Zugang ist für das Deployment ohnehin da; zwei weitere Schlüssel, ihre Hashes und ein Abschalter im Admin-Bereich wären zusätzlicher Aufwand ohne Gewinn. Die Grenzen für Lesen und Schreiben setzt `bin/maintenance` auf dem Server durch.
- Das Repository ist öffentlich. Messdaten und Referenzwerte liegen nur lokal.
- Umgebungsangaben, Zugangsdaten, Namen und Messdatei kommen nicht ins Git.

Es gibt keine offenen Annahmen mehr.

## 15. Mögliche Erweiterungen

Nicht Teil der ersten Version:

- Weitere Messgrößen wie Niederschlag oder Luftdruck
- Notizen mit Foto
- Nachträgliche Erfassung alter Uhrzeiten von vorhandenen Zetteln
