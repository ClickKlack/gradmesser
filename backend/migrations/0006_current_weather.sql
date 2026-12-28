-- Aktuelles Wetter auf der Startseite (SPEC 7.5).
--
-- Zehnminutenwerte der Station aus 10_minutes/…/now/, in UTC. Lufttemperatur
-- und Extreme kommen aus zwei Dateien und füllen dieselbe Zeile. Gehalten
-- werden nur die letzten Tage; ältere Tage decken die Tageswerte ab.
CREATE TABLE station_ten_minute_values (
  id                  INTEGER PRIMARY KEY,
  station_id          TEXT NOT NULL,
  measured_at_utc     TEXT NOT NULL,
  temperature_tenths  INTEGER,                 -- TT_10, NULL bei Fehlwert
  max_tenths          INTEGER,                 -- TX_10
  min_tenths          INTEGER,                 -- TN_10
  updated_at          TEXT NOT NULL,
  UNIQUE (station_id, measured_at_utc)
);

-- Stündliche Wettermeldungen des DWD (weather_reports/poi), nur der Wettercode
-- „aktuelles Wetter“ (1 bis 31 laut DWD-Zuordnung present_weather).
CREATE TABLE weather_reports (
  id                 INTEGER PRIMARY KEY,
  weather_report_id  TEXT NOT NULL,
  observed_at_utc    TEXT NOT NULL,
  present_weather    INTEGER CHECK (present_weather BETWEEN 1 AND 31),
  updated_at         TEXT NOT NULL,
  UNIQUE (weather_report_id, observed_at_utc)
);
