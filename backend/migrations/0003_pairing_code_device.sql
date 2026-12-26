-- Welches Gerät mit einem Code gekoppelt wurde. Damit zeigt das erzeugende
-- Gerät „Neues Gerät hinzugefügt: Computer“ (SPEC 11, Schritt 4).
ALTER TABLE pairing_codes ADD COLUMN used_by_device_id INTEGER REFERENCES devices (id);
