<?php

declare(strict_types=1);

return [
    'startup_failed' => 'Gradmesser ist gerade nicht erreichbar. Bitte später noch einmal versuchen.',
    'mail_test_subject' => 'Gradmesser: Testmail',
    'mail_test_body' => "Diese Testmail zeigt, dass der Mailversand von Gradmesser funktioniert.\n\n"
        . "Gradmesser {version}",
    'mail_pairing_subject' => 'Gradmesser: Neues Gerät gekoppelt',
    'mail_pairing_body' => "{name} hat am {date} um {time} Uhr das Gerät „{label}“ gekoppelt.\n\n"
        . "War das nicht abgesprochen, lässt sich das Gerät in Gradmesser unter Einstellungen, "
        . "Verwaltung sperren.",
    'mail_maintenance_subject' => 'Gradmesser: Korrektur ausgeführt',
    'mail_maintenance_body' => "Am {date} um {time} Uhr wurde der Plan {plan} mit {count} Änderungen ausgeführt.\n\n"
        . "Begründung: {reason}\n\n"
        . "Vorher wurde eine Sicherung angelegt. Die Änderungen stehen im Verlauf der Ablesungen.",
    'month_1' => 'Januar',
    'month_2' => 'Februar',
    'month_3' => 'März',
    'month_4' => 'April',
    'month_5' => 'Mai',
    'month_6' => 'Juni',
    'month_7' => 'Juli',
    'month_8' => 'August',
    'month_9' => 'September',
    'month_10' => 'Oktober',
    'month_11' => 'November',
    'month_12' => 'Dezember',
    'report_subject' => 'Temperaturen {month} {year}',
    'report_mean' => 'Im {month} {year} lag der Stichtagswert im Mittel bei {mean}.',
    'report_warmer' => 'Das ist {difference} Grad wärmer als im {month} {previous_year}.',
    'report_colder' => 'Das ist {difference} Grad kälter als im {month} {previous_year}.',
    'report_same' => 'Das ist genauso warm wie im {month} {previous_year}.',
    'report_no_values' => 'Für {month} {year} sind keine Stichtagswerte erfasst.',
    'report_missing' => 'Noch nicht erfasst: {dates}.',
    'report_read_on' => 'Abgelesen am {date}',
    'report_leap_day' => '29. Februar',
    'report_attachment' => 'Die Liste mit allen Werten hängt an.',
    'export_reading_date' => 'Stichtag',
    'export_reading_time' => 'Uhrzeit',
    'export_field_current' => 'Abgelesen',
    'export_field_min' => 'NT',
    'export_field_max' => 'HT',
    'export_read_on' => 'Abgelesen am',
    'export_note' => 'Bemerkung',
    'report_footer' => '-- ' . "\n" . 'Gradmesser {version}',
];
