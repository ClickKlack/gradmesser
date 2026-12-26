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

    // Optional. Untertitel unter „Gradmesser“ im App-Kopf, nur für Angemeldete
    // sichtbar. Leer lassen für den Standard „Temperaturen seit 1979“.
    'subtitle' => 'Ein Temperaturarchiv',

    // Optional, Standard true. Anmelde-Cookies nur über HTTPS. Nur zum Testen am
    // Handy über HTTP im eigenen WLAN auf false setzen, nie auf dem Server.
    'secure_cookies' => true,
];
