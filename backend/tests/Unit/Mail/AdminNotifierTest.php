<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Mail;

use DateTimeImmutable;
use Gradmesser\Auth\Device;
use Gradmesser\Auth\Role;
use Gradmesser\Auth\User;
use Gradmesser\Build\BuildInfo;
use Gradmesser\Config\Config;
use Gradmesser\Mail\AdminNotifier;
use Gradmesser\Mail\MailException;
use Gradmesser\Translator;
use Gradmesser\Tests\Support\FakeMailer;
use Gradmesser\Tests\Support\MailConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;

final class AdminNotifierTest extends TestCase
{
    private FakeMailer $mailer;
    /** @var list<array{string, string, array<mixed>}> */
    private array $logged = [];

    protected function setUp(): void
    {
        $this->mailer = new FakeMailer();
    }

    private function notifier(bool $configured = true): AdminNotifier
    {
        $logged = &$this->logged;
        $logger = new class ($logged) extends AbstractLogger {
            /** @param list<array{string, string, array<mixed>}> $logged */
            public function __construct(private array &$logged)
            {
            }

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->logged[] = [(string) $level, (string) $message, $context];
            }
        };
        $values = ['log_path' => '/l', 'database_path' => '/d.sqlite'] + ($configured ? MailConfig::VALUES : []);

        return new AdminNotifier(
            $this->mailer,
            Config::fromArray($values),
            Translator::fromFile(dirname(__DIR__, 3) . '/resources/lang/de.php'),
            BuildInfo::fromArray(['version' => '1.9.0', 'build_date' => '2027-03-14', 'commit' => 'abc1234']),
            $logger,
        );
    }

    private static function device(): Device
    {
        $at = new DateTimeImmutable('2027-03-14T23:30:00Z');

        return new Device(7, 2, 'Handy', $at, null, $at->modify('+400 days'), null);
    }

    private static function user(): User
    {
        return new User(2, 'recorder', Role::Recorder, null);
    }

    public function testTestMailGoesToAdminWithVersion(): void
    {
        $this->notifier()->sendTest();

        self::assertCount(1, $this->mailer->sent);
        $mail = $this->mailer->sent[0];
        self::assertSame('admin@example.org', $mail->to);
        self::assertSame('Gradmesser: Testmail', $mail->subject);
        self::assertStringContainsString('Gradmesser 1.9.0', $mail->body);
    }

    public function testTestMailNeedsConfiguration(): void
    {
        $this->expectException(MailException::class);
        $this->expectExceptionMessage(MailException::NOT_CONFIGURED);

        $this->notifier(false)->sendTest();
    }

    public function testTestMailFailureReachesCaller(): void
    {
        $this->mailer->failWith = 'Server antwortet nicht';

        $this->expectException(MailException::class);

        $this->notifier()->sendTest();
    }

    public function testPairingMailNamesUserDeviceAndBerlinTime(): void
    {
        $this->notifier()->devicePaired(self::user(), self::device(), self::device()->createdAt);

        $mail = $this->mailer->sent[0];
        self::assertSame('admin@example.org', $mail->to);
        self::assertSame('Gradmesser: Neues Gerät gekoppelt', $mail->subject);
        // 23:30 UTC ist in Berlin schon der nächste Tag.
        self::assertStringStartsWith(
            'recorder hat am 15.03.2027 um 00:30 Uhr das Gerät „Handy“ gekoppelt.',
            $mail->body,
        );
        self::assertStringContainsString('Einstellungen, Verwaltung sperren', $mail->body);
    }

    public function testPairingMailFailureIsOnlyLoggedWithoutAddress(): void
    {
        $this->mailer->failWith = 'Server antwortet nicht';

        $this->notifier()->devicePaired(self::user(), self::device(), self::device()->createdAt);

        self::assertSame(
            [['warning', 'Mail zur Kopplung fehlgeschlagen', ['device_id' => 7, 'error' => 'Server antwortet nicht']]],
            $this->logged,
        );
        self::assertStringNotContainsString('example.org', (string) json_encode($this->logged));
    }

    public function testPairingWithoutMailConfigurationSendsNothing(): void
    {
        $this->notifier(false)->devicePaired(self::user(), self::device(), self::device()->createdAt);

        self::assertSame([], $this->mailer->sent);
        self::assertSame('info', $this->logged[0][0]);
    }

    public function testMaintenanceMailNamesPlanReasonAndBerlinTime(): void
    {
        $this->notifier()->maintenanceApplied(
            'abcdef0123456789',
            'Tippfehler',
            3,
            new DateTimeImmutable('2026-12-28T23:30:00Z'),
        );

        $mail = $this->mailer->sent[0];
        self::assertSame('admin@example.org', $mail->to);
        self::assertSame('Gradmesser: Korrektur ausgeführt', $mail->subject);
        self::assertStringStartsWith(
            'Am 29.12.2026 um 00:30 Uhr wurde der Plan abcdef0123456789 mit 3 Änderungen ausgeführt.',
            $mail->body,
        );
        self::assertStringContainsString('Begründung: Tippfehler', $mail->body);
    }

    public function testMaintenanceMailFailureIsOnlyLogged(): void
    {
        $this->mailer->failWith = 'Server antwortet nicht';

        $this->notifier()->maintenanceApplied('abcdef0123456789', 'x', 1, new DateTimeImmutable());

        self::assertSame(
            [['warning', 'Mail zur Korrektur fehlgeschlagen', ['plan' => 'abcdef0123456789',
                'error' => 'Server antwortet nicht']]],
            $this->logged,
        );
    }

    public function testMaintenanceWithoutMailConfigurationSendsNothing(): void
    {
        $this->notifier(false)->maintenanceApplied('abcdef0123456789', 'x', 1, new DateTimeImmutable());

        self::assertSame([], $this->mailer->sent);
        self::assertSame('info', $this->logged[0][0]);
    }
}
