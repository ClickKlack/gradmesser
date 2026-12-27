# HTTPS für den Test im WLAN

Auf dem Handy laufen Service Worker (Offline-Start, Updates, Background Sync) und
das Kopieren in die Zwischenablage nur über HTTPS. Auf `localhost` am Rechner ist
das nicht nötig.

`bin/dev-server --lan` nutzt HTTPS, sobald in `local/certs/` ein Zertifikat liegt.
Der Ordner `local/` ist nicht im Git.

## Einmal einrichten

1. [mkcert](https://github.com/FiloSottile/mkcert) installieren und die lokale
   Zertifizierungsstelle anlegen:

   ```sh
   mkcert -install
   ```

2. Zertifikat für den Rechner erzeugen. Statt `192.0.2.10` die Adresse des Rechners
   im WLAN einsetzen (bei Vite in der Zeile „Network“):

   ```sh
   mkdir -p local/certs
   mkcert -cert-file local/certs/dev-cert.pem -key-file local/certs/dev-key.pem \
     localhost 127.0.0.1 192.0.2.10
   ```

3. Die Zertifizierungsstelle dem Handy bekannt machen. Die Datei liegt im Ordner,
   den `mkcert -CAROOT` nennt, und heißt `rootCA.pem`. Nur diese Datei übertragen,
   nie `rootCA-key.pem`.
   - **iPhone:** Datei per AirDrop senden, unter Einstellungen → Allgemein →
     VPN und Geräteverwaltung das Profil installieren, dann unter Einstellungen →
     Allgemein → Info → Zertifikatsvertrauenseinstellungen voll vertrauen.
   - **Android:** Datei aufs Handy kopieren, unter Einstellungen → Sicherheit →
     Verschlüsselung und Anmeldedaten → Zertifikat installieren → CA-Zertifikat.
     Danach Chrome unter Einstellungen → Apps → Chrome → Beenden erzwingen ganz
     beenden. Sonst bleibt die Zertifikatswarnung, obwohl das Zertifikat installiert ist.

Ändert sich die Adresse des Rechners im WLAN, Schritt 2 wiederholen.

## Starten

```sh
bin/dev-server --lan            # Entwicklung mit sofortigem Neuladen, ohne Service Worker
bin/dev-server --lan --preview  # gebauter Stand mit Service Worker, wie in der Produktion
```

Der Service Worker läuft nur mit `--preview`. Nach einer Codeänderung dort neu starten,
damit neu gebaut wird.

Beide Varianten nutzen denselben Port. Damit ein Service Worker aus `--preview` danach
nicht den alten, gebauten Stand weiter ausliefert, liefert der Entwicklungsserver unter
`/sw.js` einen Ersatz, der sich abmeldet, seine Caches leert und die Seite neu lädt.
Das geschieht beim nächsten Seitenaufruf von selbst.
