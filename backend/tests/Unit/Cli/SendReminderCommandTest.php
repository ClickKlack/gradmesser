<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Cli;

use Gradmesser\Cli\SendReminderCommand;
use Gradmesser\Push\PushOutcome;
use Gradmesser\Push\PushResult;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Unit\Reminders\ReminderFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SendReminderCommandTest extends TestCase
{
    private string $output = '';
    private ReminderFixture $fixture;

    protected function setUp(): void
    {
        // 23:30 Z ist in Berlin schon der 15.01., ein Stichtag.
        $this->fixture = new ReminderFixture(FixedClock::at('2027-01-14T23:30:00Z'));
    }

    /**
     * @param list<string> $arguments
     */
    private function execute(array $arguments): int
    {
        return (new SendReminderCommand($this->fixture->service, $this->fixture->clock, function (string $text): void {
            $this->output .= $text;
        }))->run($arguments);
    }

    public function testSendsToTodayInBerlinByDefault(): void
    {
        self::assertSame(0, $this->execute(['before']));

        self::assertSame("Gerät 1: gesendet\nGerät 2: gesendet\n", $this->output);
        self::assertSame('2027-01-15', $this->fixture->sender->sent[0][1]->readingDate);
        self::assertSame('before', $this->fixture->sender->sent[0][1]->kind);
    }

    public function testTakesDateAfterKind(): void
    {
        self::assertSame(0, $this->execute(['after', '--date=2028-02-29']));

        self::assertSame('2028-02-29', $this->fixture->sender->sent[0][1]->readingDate);
        self::assertSame('after', $this->fixture->sender->sent[0][1]->kind);
    }

    /**
     * @return array<string, array{list<string>}>
     */
    public static function invalidArguments(): array
    {
        return [
            'nichts' => [[]],
            'unbekannte Art' => [['test']],
            'zwei Arten' => [['before', 'after']],
            'kein Stichtag' => [['before', '--date=2027-01-16']],
            'ungültiges Datum' => [['before', '--date=2027-02-30']],
            'falsches Format' => [['before', '--date=15.01.2027']],
        ];
    }

    /**
     * @param list<string> $arguments
     */
    #[DataProvider('invalidArguments')]
    public function testRejectsInvalidArguments(array $arguments): void
    {
        self::assertSame(2, $this->execute($arguments));

        self::assertStringStartsWith(SendReminderCommand::USAGE, $this->output);
        self::assertSame([], $this->fixture->sender->sent);
    }

    public function testReportsMissingDevices(): void
    {
        $this->fixture->subscriptions->deleteForDevice(1);
        $this->fixture->subscriptions->deleteForDevice(2);

        self::assertSame(1, $this->execute(['before']));
        self::assertSame("Kein Gerät des Ablesers hat die Erinnerung eingeschaltet.\n", $this->output);
    }

    public function testReportsFailedAndExpiredDevices(): void
    {
        $this->fixture->sender->outcomes[1] = new PushOutcome(PushResult::Expired);
        $this->fixture->sender->outcomes[2] = new PushOutcome(PushResult::Failed, 'HTTP 500');

        self::assertSame(1, $this->execute(['before']));

        self::assertSame(
            "Gerät 1: Anmeldung abgelaufen, entfernt\nGerät 2: fehlgeschlagen: HTTP 500\n",
            $this->output,
        );
        self::assertNull($this->fixture->subscriptions->findForDevice(1));
    }
}
