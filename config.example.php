<?php

declare(strict_types=1);

/*
 * Vorlage für die Konfiguration von Gradmesser.
 *
 * Kopie nach local/config.php (Entwicklung) oder in den Konfigurationsordner
 * außerhalb des Webroots (Server) legen. Abweichende Orte über die
 * Umgebungsvariable GRADMESSER_CONFIG angeben. Alle Werte hier sind erfunden.
 */

return [
    // Pflicht. Ordner für gradmesser.log, außerhalb des Webroots, beschreibbar.
    'log_path' => '/srv/example/gradmesser/logs',

    // Pflicht. SQLite-Datei außerhalb des Webroots; der Ordner muss existieren und
    // beschreibbar sein. Die Datei selbst legt bin/migrate an.
    'database_path' => '/srv/example/gradmesser/data/gradmesser.sqlite',

    // Optional. DELETE (Standard), TRUNCATE, PERSIST oder WAL. WAL nur auf lokalen
    // Laufwerken, auf Netzlaufwerken mancher Hoster ist es unsicher.
    'database_journal_mode' => 'DELETE',

    // Optional. Öffentliche Adresse des Git-Repositorys für die Über-Seite.
    // Leer lassen, wenn kein Verweis erscheinen soll.
    'repository_url' => 'https://github.com/example/gradmesser',

    // Optional. Ordner für die täglichen Sicherungen, außerhalb des Webroots und
    // beschreibbar. Ohne Angabe meldet die Sicherung im Admin-Bereich einen Fehler.
    'backup_path' => '/srv/example/gradmesser/backups',

    // Optional. Geheimer Schlüssel, falls der Hoster den Cron nur per URL aufrufen
    // kann: /api/v1/cron?token=… Leer lassen, wenn bin/cron.php per Kommandozeile läuft.
    'cron_token' => '',

    // Optional. Hash des Schlüssels, mit dem bin/deploy den Server steuert (Sicherung,
    // Migration, Stand). Erzeugt mit bin/generate-deploy-token; der Schlüssel selbst
    // steht nur in local/deploy.env auf dem Rechner, von dem aus deployt wird.
    // Leer lassen, wenn nicht per bin/deploy ausgeliefert wird.
    'deploy_token_hash' => '',

    // Optional. Mailversand per SMTP. Leerer mail_host schaltet ihn ab; dann gibt
    // es keine Testmail, keine Mail bei neuer Kopplung und keinen Monatsversand.
    // Ist mail_host gesetzt, sind alle folgenden Werte Pflicht.
    'mail_host' => '',
    // 587 mit 'starttls' oder 465 mit 'tls'. Nur für einen Mailfänger auf dem
    // eigenen Rechner (mail_host 'localhost', '127.0.0.1' oder '::1') sind auch
    // 'none' und leere Werte für mail_username und mail_password erlaubt.
    'mail_port' => 587,
    'mail_encryption' => 'starttls',
    'mail_username' => 'gradmesser@example.org',
    'mail_password' => 'ein-erfundenes-passwort',
    // Absender aller Mails, meist dieselbe Adresse wie der Benutzername.
    'mail_from' => 'gradmesser@example.org',
    // Empfänger von Testmail und Hinweisen an den Admin.
    'admin_email' => 'admin@example.org',

    // Optional. Schlüssel für die Push-Erinnerungen, erzeugt mit bin/generate-vapid-keys.
    // Leerer vapid_public_key schaltet Push ab. Der private Schlüssel ist geheim;
    // wird er ersetzt, müssen alle Geräte die Erinnerung neu einschalten.
    'vapid_public_key' => '',
    'vapid_private_key' => '',
    // Kontakt für die Push-Dienste der Browser: mailto:… oder https://…
    'vapid_subject' => 'mailto:admin@example.org',

    // Optional. Untertitel unter „Gradmesser“ im App-Kopf, nur für Angemeldete
    // sichtbar. Leer lassen für den Standard „Temperaturen seit 1979“.
    'subtitle' => 'Ein Temperaturarchiv',

    // Optional, Standard true. Anmelde-Cookies nur über HTTPS. Nur zum Testen am
    // Handy über HTTP im eigenen WLAN auf false setzen, nie auf dem Server.
    'secure_cookies' => true,
];
