<?php

declare(strict_types=1);

namespace Gradmesser\Auth;

use DateInterval;
use DateTimeImmutable;
use Gradmesser\Clock\Clock;
use Gradmesser\Database\Timestamp;
use Gradmesser\Repository\DeviceRepository;
use Gradmesser\Repository\PairingCodeRepository;
use Gradmesser\Repository\TransactionRunner;
use Gradmesser\Repository\UserRepository;
use Gradmesser\Security\PasswordHasher;
use Gradmesser\Security\RandomSource;

/**
 * Kopplung von Geräten über einen achtstelligen Code (SPEC 11).
 *
 * Der Code ist nur 15 Minuten gültig und einmalig. Er steht als Passwort-Hash
 * in der Datenbank: Bei nur 10^8 Möglichkeiten wäre ein schneller Hash nach
 * einem Datenbankleck sofort zurückzurechnen.
 */
final class PairingService
{
    public const CODE_LIFETIME = 'PT15M';
    public const CODE_DIGITS = 8;
    public const MAX_RECORDER_DEVICES = 5;

    public function __construct(
        private readonly PairingCodeRepository $codes,
        private readonly DeviceRepository $devices,
        private readonly UserRepository $users,
        private readonly DeviceIssuer $issuer,
        private readonly TransactionRunner $transactions,
        private readonly RandomSource $random,
        private readonly PasswordHasher $hasher,
        private readonly Clock $clock,
    ) {
    }

    /**
     * Erzeugt einen Code für den Benutzer. Ein älterer aktiver Code wird dabei ungültig.
     * Sind schon fünf Geräte gekoppelt, gibt es keinen Code, der dann doch nicht ginge.
     */
    public function createCode(User $user, ?Device $createdBy): IssuedPairingCode
    {
        $now = $this->clock->now();
        if ($this->limitReached($user, $now)) {
            throw new AuthException(AuthException::DEVICE_LIMIT_REACHED);
        }
        $code = $this->generateCode();
        $expiresAt = $now->add(new DateInterval(self::CODE_LIFETIME));
        $id = $this->transactions->run(function () use ($user, $createdBy, $code, $now, $expiresAt): int {
            $this->codes->invalidateActive($user->id, $now);

            return $this->codes->insert($user->id, $this->hasher->hash($code), $createdBy?->id, $now, $expiresAt);
        });

        return new IssuedPairingCode($id, $code, $now, $expiresAt);
    }

    public function status(User $user): PairingCodeStatus
    {
        $latest = $this->codes->findLatest($user->id);
        if ($latest === null) {
            return new PairingCodeStatus(PairingCodeStatus::NONE);
        }
        $state = match (true) {
            $latest['used_at'] !== null => PairingCodeStatus::USED,
            $latest['invalidated_at'] !== null => PairingCodeStatus::CANCELLED,
            $latest['expires_at'] <= Timestamp::format($this->clock->now()) => PairingCodeStatus::EXPIRED,
            default => PairingCodeStatus::PENDING,
        };

        return new PairingCodeStatus(
            $state,
            $latest['id'],
            $state === PairingCodeStatus::USED ? $latest['device_label'] : null,
        );
    }

    public function cancelCode(User $user): void
    {
        $this->codes->invalidateActive($user->id, $this->clock->now());
    }

    /**
     * Löst einen Code ein und koppelt das Gerät mit dem Benutzer, dem der Code gehört.
     * Die Rolle kommt allein vom Benutzer; über einen Code des Vaters entsteht nie ein Admin-Gerät.
     */
    public function redeem(string $code, mixed $label): IssuedDevice
    {
        $label = DeviceLabel::normalize($label);
        $code = (string) preg_replace('/\s+/', '', $code);
        if (preg_match('/^\d{' . self::CODE_DIGITS . '}$/', $code) !== 1) {
            throw new AuthException(AuthException::PAIRING_CODE_INVALID);
        }
        $now = $this->clock->now();

        return $this->transactions->run(function () use ($code, $label, $now): IssuedDevice {
            foreach ($this->codes->findRedeemable($now) as $row) {
                if (!$this->hasher->verify($code, $row['code_hash'])) {
                    continue;
                }
                $user = $this->users->find($row['user_id']);
                if ($user === null) {
                    break;
                }
                if ($this->limitReached($user, $now)) {
                    throw new AuthException(AuthException::DEVICE_LIMIT_REACHED);
                }
                $issued = $this->issuer->issue($user, $label, $now);
                // Hat eine parallele Anfrage den Code schon benutzt, rollt die Transaktion das Gerät zurück.
                if (!$this->codes->markUsed($row['id'], $now, $issued->identity->device->id)) {
                    break;
                }

                return $issued;
            }
            throw new AuthException(AuthException::PAIRING_CODE_INVALID);
        });
    }

    private function limitReached(User $user, DateTimeImmutable $now): bool
    {
        return $user->role === Role::Recorder
            && $this->devices->countActive($user->id, $now) >= self::MAX_RECORDER_DEVICES;
    }

    private function generateCode(): string
    {
        $code = '';
        for ($i = 0; $i < self::CODE_DIGITS; $i++) {
            $code .= (string) $this->random->int(0, 9);
        }

        return $code;
    }
}
