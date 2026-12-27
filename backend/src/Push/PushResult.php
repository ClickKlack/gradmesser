<?php

declare(strict_types=1);

namespace Gradmesser\Push;

/** Ausgang eines Versands an eine Push-Anmeldung. */
enum PushResult: string
{
    case Sent = 'sent';
    /** Der Push-Dienst kennt die Anmeldung nicht mehr (404 oder 410). */
    case Expired = 'expired';
    case Failed = 'failed';
}
