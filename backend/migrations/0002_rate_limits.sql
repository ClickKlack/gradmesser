-- Zähler für die Begrenzung der Fehlversuche bei Code und Passwort (SPEC 11).
-- Liegt in der Datenbank, weil der Hoster keinen Cache-Dienst bietet und jeder
-- Aufruf ein eigener PHP-Prozess ist.
CREATE TABLE rate_limits (
  id          TEXT PRIMARY KEY,               -- Art und Hash der IP, nie die IP selbst
  state       TEXT NOT NULL,                  -- Zustand der Bibliothek, serialisiert
  expires_at  REAL NOT NULL                   -- Unix-Zeit in Sekunden
);

CREATE INDEX rate_limits_expires ON rate_limits (expires_at);
