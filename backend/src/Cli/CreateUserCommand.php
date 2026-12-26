<?php

declare(strict_types=1);

namespace Gradmesser\Cli;

use Closure;
use Gradmesser\Auth\Role;
use Gradmesser\Auth\UserAdministration;
use InvalidArgumentException;

/**
 * Logik von bin/create-user: Benutzer anlegen, beim Admin mit Passwort.
 *
 * Das Passwort kommt nie als Argument, weil es sonst in der Shell-Historie und
 * in der Prozessliste stünde. Es wird verdeckt abgefragt.
 */
final class CreateUserCommand
{
    public const USAGE = 'Aufruf: bin/create-user --role=admin|recorder --name=<Anzeigename>';

    /**
     * @param Closure(string): string $readSecret liest eine Eingabe ohne Echo
     * @param Closure(string): void $write
     */
    public function __construct(
        private readonly UserAdministration $administration,
        private readonly Closure $readSecret,
        private readonly Closure $write,
    ) {
    }

    /**
     * @param list<string> $arguments ohne Programmnamen
     * @return int Exit-Code
     */
    public function run(array $arguments): int
    {
        $options = self::parse($arguments);
        if ($options === null) {
            ($this->write)(self::USAGE . "\n");

            return 2;
        }
        [$role, $name] = $options;

        $password = null;
        if ($role === Role::Admin) {
            $password = ($this->readSecret)(
                sprintf('Passwort (mindestens %d Zeichen): ', UserAdministration::MIN_PASSWORD_LENGTH)
            );
            if (($this->readSecret)('Passwort wiederholen: ') !== $password) {
                ($this->write)("Die Passwörter stimmen nicht überein.\n");

                return 1;
            }
        }

        try {
            $user = $this->administration->create($name, $role, $password);
        } catch (InvalidArgumentException $exception) {
            ($this->write)($exception->getMessage() . "\n");

            return 1;
        }
        ($this->write)(sprintf("Angelegt: %s (%s), Nummer %d.\n", $user->displayName, $role->value, $user->id));
        if ($role === Role::Recorder) {
            ($this->write)("Den Code für das erste Gerät erzeugt der Admin in der App: Einstellungen, Verwaltung.\n");
        }

        return 0;
    }

    /**
     * @param list<string> $arguments
     * @return array{Role, string}|null
     */
    private static function parse(array $arguments): ?array
    {
        $role = null;
        $name = null;
        foreach ($arguments as $argument) {
            if (preg_match('/^--role=(.+)$/u', $argument, $match) === 1) {
                $role = Role::tryFrom($match[1]);
                if ($role === null) {
                    return null;
                }
            } elseif (preg_match('/^--name=(.*)$/us', $argument, $match) === 1) {
                $name = $match[1];
            } else {
                return null;
            }
        }

        return $role === null || $name === null ? null : [$role, $name];
    }
}
