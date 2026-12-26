-- Echter Tag der Ablesung, getrennt vom Stichtag (SPEC 4).
--
-- Gemeint ist der Moment vor Ort, der im Zeitfenster des Stichtags liegt. Zusammen
-- mit reading_time ergibt er Datum und Uhrzeit der Ablesung; beide sind gesetzt
-- oder beide NULL („Weiß ich nicht“). Bei der Historie stand auf dem Zettel nur die
-- Uhrzeit, gemeint war der Stichtag selbst.
ALTER TABLE readings ADD COLUMN read_on TEXT;

UPDATE readings SET read_on = reading_date WHERE reading_time IS NOT NULL;
