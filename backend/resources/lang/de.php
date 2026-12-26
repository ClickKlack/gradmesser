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
];
