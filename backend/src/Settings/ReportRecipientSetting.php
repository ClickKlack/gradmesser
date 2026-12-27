<?php

declare(strict_types=1);

namespace Gradmesser\Settings;

use Gradmesser\Repository\SettingsRepository;
use InvalidArgumentException;

/**
 * Mailadresse für die Monatsliste (SPEC 9.2). Einziger Empfänger ist der
 * Ableser; er und der Admin dürfen sie ändern. Leer heißt: kein Versand.
 */
final class ReportRecipientSetting
{
    public const KEY = 'report_recipient';
    /** Längste zulässige Mailadresse nach RFC 5321. */
    public const MAX_LENGTH = 254;

    public function __construct(private readonly SettingsRepository $settings)
    {
    }

    public function get(): ?string
    {
        $value = $this->settings->get(self::KEY);

        return $value === null || $value === '' ? null : $value;
    }

    /**
     * @throws InvalidArgumentException mit dem Fehlercode report_recipient_invalid
     */
    public function set(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            $this->settings->set(self::KEY, '');

            return null;
        }
        $address = is_string($value) ? trim($value) : '';
        if (
            $address === ''
            || strlen($address) > self::MAX_LENGTH
            || filter_var($address, FILTER_VALIDATE_EMAIL) === false
        ) {
            throw new InvalidArgumentException('report_recipient_invalid');
        }
        $this->settings->set(self::KEY, $address);

        return $address;
    }
}
