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

    // Optional. Öffentliche Adresse des Git-Repositorys für die Über-Seite.
    // Leer lassen, wenn kein Verweis erscheinen soll.
    'repository_url' => 'https://github.com/example/gradmesser',
];
