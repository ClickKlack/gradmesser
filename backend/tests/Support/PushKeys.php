<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Support;

use Gradmesser\Push\VapidKeys;
use RuntimeException;

/**
 * Schlüssel für Tests, zur Laufzeit erzeugt: So steht nie ein Schlüssel im Git,
 * auch kein Testschlüssel.
 */
final class PushKeys
{
    /** @var array{publicKey: string, privateKey: string}|null */
    private static ?array $vapid = null;

    /**
     * @return array{vapid_public_key: string, vapid_private_key: string, vapid_subject: string}
     */
    public static function config(): array
    {
        self::$vapid ??= VapidKeys::create();

        return [
            'vapid_public_key' => self::$vapid['publicKey'],
            'vapid_private_key' => self::$vapid['privateKey'],
            'vapid_subject' => 'mailto:admin@example.org',
        ];
    }

    /**
     * Schlüssel einer Push-Anmeldung, wie sie ein Browser liefert.
     *
     * @return array{p256dh: string, auth: string}
     */
    public static function subscriptionKeys(): array
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $details = $key === false ? false : openssl_pkey_get_details($key);
        if ($details === false || !isset($details['ec']['x'], $details['ec']['y'])) {
            throw new RuntimeException('EC-Schlüssel ließ sich nicht erzeugen.');
        }
        $point = "\x04" . str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT)
            . str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);

        return ['p256dh' => self::base64Url($point), 'auth' => self::base64Url(random_bytes(16))];
    }

    public static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
