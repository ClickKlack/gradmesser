-- Grundschema nach SPEC, Kapitel 4.
--
-- Temperaturen sind ganze Zehntelgrad (-37 = −3,7 °C), leere Werte NULL, nie 0.
-- Stichtage sind reine Datumswerte (YYYY-MM-DD). Zeitpunkte stehen in UTC
-- als YYYY-MM-DDTHH:MM:SSZ, damit die Umstellung der Uhr nichts verwechselt.
-- JSON-Spalten werden mit json_valid() geprüft.

CREATE TABLE users (
  id             INTEGER PRIMARY KEY,
  display_name   TEXT NOT NULL,
  role           TEXT NOT NULL CHECK (role IN ('recorder', 'admin')),
  password_hash  TEXT,                         -- nur Admin; der Vater meldet sich per Gerät an
  created_at     TEXT NOT NULL,
  updated_at     TEXT NOT NULL,
  CHECK (role = 'admin' OR password_hash IS NULL)
);

CREATE TABLE devices (
  id            INTEGER PRIMARY KEY,
  user_id       INTEGER NOT NULL REFERENCES users (id),
  token_hash    TEXT NOT NULL UNIQUE,
  label         TEXT NOT NULL,                 -- „Handy“ oder „Computer“, änderbar
  created_at    TEXT NOT NULL,
  last_used_at  TEXT,
  expires_at    TEXT NOT NULL,                 -- 400 Tage, verlängert sich bei Nutzung (SPEC 11)
  revoked_at    TEXT
);

CREATE INDEX devices_user ON devices (user_id);

CREATE TABLE readings (
  id              INTEGER PRIMARY KEY,
  reading_date    TEXT NOT NULL UNIQUE,        -- Stichtag, YYYY-MM-DD
  year            INTEGER NOT NULL,
  month           INTEGER NOT NULL CHECK (month BETWEEN 1 AND 12),
  slot            INTEGER NOT NULL CHECK (slot BETWEEN 1 AND 6),
  reading_time    TEXT,                        -- HH:MM, NULL = unbekannt
  current_tenths  INTEGER CHECK (current_tenths BETWEEN -400 AND 600),  -- Stichtagswert
  min_tenths      INTEGER CHECK (min_tenths     BETWEEN -400 AND 600),  -- NT
  max_tenths      INTEGER CHECK (max_tenths     BETWEEN -400 AND 600),  -- HT
  note            TEXT,
  source          TEXT NOT NULL CHECK (source IN ('import', 'app')),
  version         INTEGER NOT NULL DEFAULT 1,
  created_at      TEXT NOT NULL,
  updated_at      TEXT NOT NULL,
  UNIQUE (year, month, slot),
  CHECK (current_tenths IS NOT NULL OR min_tenths IS NOT NULL OR max_tenths IS NOT NULL)
);

-- Ohne Fremdschlüssel auf readings: Die Historie bleibt erhalten, auch wenn der
-- Admin eine Ablesung löscht. reading_date hält den Bezug lesbar.
CREATE TABLE reading_history (
  id            INTEGER PRIMARY KEY,
  reading_id    INTEGER NOT NULL,
  reading_date  TEXT NOT NULL,
  old_values    TEXT CHECK (old_values IS NULL OR json_valid(old_values)),  -- NULL beim Anlegen
  new_values    TEXT CHECK (new_values IS NULL OR json_valid(new_values)),  -- NULL beim Löschen
  changed_at    TEXT NOT NULL,
  actor         TEXT NOT NULL CHECK (actor IN ('user', 'maintenance')),
  user_id       INTEGER REFERENCES users (id),
  device_id     INTEGER REFERENCES devices (id),
  reason        TEXT,
  CHECK (old_values IS NOT NULL OR new_values IS NOT NULL),
  CHECK (actor = 'user' OR reason IS NOT NULL)  -- Wartung braucht immer eine Begründung (SPEC 13.8)
);

CREATE INDEX reading_history_reading ON reading_history (reading_id);

CREATE TABLE sync_operations (
  id           INTEGER PRIMARY KEY,
  client_uuid  TEXT NOT NULL UNIQUE,
  device_id    INTEGER REFERENCES devices (id),
  result       TEXT NOT NULL CHECK (json_valid(result)),  -- Antwort, die bei Wiederholung erneut gilt
  created_at   TEXT NOT NULL
);

CREATE TABLE pairing_codes (
  id                    INTEGER PRIMARY KEY,
  user_id               INTEGER NOT NULL REFERENCES users (id),
  code_hash             TEXT NOT NULL,
  created_by_device_id  INTEGER REFERENCES devices (id),  -- NULL beim ersten Code vom Admin
  created_at            TEXT NOT NULL,
  expires_at            TEXT NOT NULL,
  used_at               TEXT,
  invalidated_at        TEXT                              -- ersetzt oder abgebrochen
);

-- Je Benutzer ist nur ein Code aktiv (SPEC 11).
CREATE UNIQUE INDEX pairing_codes_one_active
  ON pairing_codes (user_id) WHERE used_at IS NULL AND invalidated_at IS NULL;

CREATE TABLE push_subscriptions (
  id               INTEGER PRIMARY KEY,
  device_id        INTEGER NOT NULL UNIQUE REFERENCES devices (id),
  endpoint         TEXT NOT NULL UNIQUE,
  keys             TEXT NOT NULL CHECK (json_valid(keys)),
  created_at       TEXT NOT NULL,
  last_success_at  TEXT
);

CREATE TABLE reminders (
  id            INTEGER PRIMARY KEY,
  reading_date  TEXT NOT NULL,
  kind          TEXT NOT NULL CHECK (kind IN ('before', 'after')),
  device_id     INTEGER NOT NULL REFERENCES devices (id),
  status        TEXT NOT NULL CHECK (status IN ('pending', 'sent', 'failed')),
  created_at    TEXT NOT NULL,
  updated_at    TEXT NOT NULL,
  UNIQUE (reading_date, kind, device_id)       -- jede Erinnerung nur einmal (SPEC 5.7)
);

CREATE TABLE scheduled_tasks (
  name             TEXT PRIMARY KEY,
  last_started_at  TEXT,
  last_success_at  TEXT,
  last_error       TEXT
);

CREATE TABLE report_deliveries (
  id          INTEGER PRIMARY KEY,
  year        INTEGER NOT NULL,
  month       INTEGER NOT NULL CHECK (month BETWEEN 1 AND 12),
  recipient   TEXT NOT NULL,
  status      TEXT NOT NULL CHECK (status IN ('pending', 'sent', 'failed')),
  attempts    INTEGER NOT NULL DEFAULT 0 CHECK (attempts >= 0),
  last_error  TEXT,
  sent_at     TEXT,
  created_at  TEXT NOT NULL,
  updated_at  TEXT NOT NULL,
  UNIQUE (year, month, recipient)              -- genau ein automatischer Versand (SPEC 9.2)
);

CREATE TABLE settings (
  key         TEXT PRIMARY KEY,
  value       TEXT NOT NULL,
  updated_at  TEXT NOT NULL
);

CREATE TABLE maintenance_plans (
  id          INTEGER PRIMARY KEY,
  plan_hash   TEXT NOT NULL UNIQUE,
  changes     TEXT NOT NULL CHECK (json_valid(changes)),
  reason      TEXT NOT NULL CHECK (trim(reason) <> ''),
  created_at  TEXT NOT NULL,
  expires_at  TEXT NOT NULL,
  applied_at  TEXT
);

CREATE TABLE station_daily_values (
  id          INTEGER PRIMARY KEY,
  station_id  TEXT NOT NULL,
  value_date  TEXT NOT NULL,
  max_tenths  INTEGER,                         -- TXK, NULL bei Fehlwert
  min_tenths  INTEGER,                         -- TNK, NULL bei Fehlwert
  updated_at  TEXT NOT NULL,
  UNIQUE (station_id, value_date)
);

CREATE TABLE station_hourly_values (
  id                  INTEGER PRIMARY KEY,
  station_id          TEXT NOT NULL,
  measured_at_utc     TEXT NOT NULL,
  temperature_tenths  INTEGER,                 -- TT_TU, NULL bei Fehlwert
  updated_at          TEXT NOT NULL,
  UNIQUE (station_id, measured_at_utc)
);
