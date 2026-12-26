-- Geplante Aufgaben über den gemeinsamen Cron (SPEC 9a).
--
-- Eine fehlgeschlagene tägliche Aufgabe wird frühestens nach einer Stunde und
-- höchstens dreimal am Tag erneut versucht. Dafür zählt failures_today die
-- Fehlschläge am Tag von last_failure_at.
ALTER TABLE scheduled_tasks ADD COLUMN last_failure_at TEXT;
ALTER TABLE scheduled_tasks ADD COLUMN failures_today INTEGER NOT NULL DEFAULT 0 CHECK (failures_today >= 0);

-- Sperre gegen parallele Läufe. Eine Zeile; verfällt nach locked_until, damit
-- ein abgebrochener Lauf den Cron nicht dauerhaft blockiert.
CREATE TABLE cron_lock (
  id            INTEGER PRIMARY KEY CHECK (id = 1),
  locked_until  TEXT NOT NULL
);
