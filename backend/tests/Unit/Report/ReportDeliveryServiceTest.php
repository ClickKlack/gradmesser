<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Report;

use Gradmesser\Mail\MailException;
use Gradmesser\Report\ReportDeliveryService;
use Gradmesser\Report\ReportFile;
use Gradmesser\Repository\ReportDeliveryRepository;
use Gradmesser\Settings\ReportRecipientSetting;
use Gradmesser\Tests\Support\AppHarness;
use Gradmesser\Tests\Support\MailConfig;
use Gradmesser\Tests\Support\Sql;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReportDeliveryServiceTest extends TestCase
{
    private const RECIPIENT = 'recorder@example.org';
    private const DECEMBER = ['2026-12-05', '2026-12-10', '2026-12-15', '2026-12-20', '2026-12-25', '2026-12-31'];

    /**
     * @param list<string> $dates
     * @param array<string, mixed> $config
     */
    private static function app(
        string $now,
        array $dates = self::DECEMBER,
        ?string $recipient = self::RECIPIENT,
        array $config = MailConfig::VALUES,
    ): AppHarness {
        $app = new AppHarness($config, $now);
        foreach ($dates as $index => $date) {
            [$year, $month] = array_map('intval', explode('-', $date));
            $app->pdo->prepare(
                "INSERT INTO readings (reading_date, year, month, slot, current_tenths, source, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, 'app', 'x', 'x')"
            )->execute([$date, $year, $month, $index + 1, 20 + $index]);
        }
        $app->service(ReportRecipientSetting::class)->set($recipient);

        return $app;
    }

    private static function service(AppHarness $app): ReportDeliveryService
    {
        return $app->service(ReportDeliveryService::class);
    }

    /** @return array{int, int}|null */
    private static function due(AppHarness $app): ?array
    {
        return self::service($app)->due($app->clock->now());
    }

    /**
     * Berliner Zeit; der Server rechnet in UTC.
     *
     * @return array<string, array{string, list<string>, array{int, int}|null}>
     */
    public static function moments(): array
    {
        $incomplete = array_slice(self::DECEMBER, 0, 5);

        return [
            'vollständig am 1. um 07:00' => ['2027-01-01T06:00:00Z', self::DECEMBER, [2026, 12]],
            'vollständig am 1. um 06:59' => ['2027-01-01T05:59:59Z', self::DECEMBER, null],
            'unvollständig am 4.' => ['2027-01-04T10:00:00Z', $incomplete, null],
            'unvollständig am 5.' => ['2027-01-05T06:00:00Z', $incomplete, [2026, 12]],
            'nach Cronausfall am 20.' => ['2027-01-20T10:00:00Z', [], [2026, 12]],
            'Monatsletzter' => ['2027-01-31T10:00:00Z', self::DECEMBER, [2026, 12]],
            'Sommerzeit: 05:00 UTC ist 07:00 Uhr' => ['2027-07-01T05:00:00Z', [], null],
        ];
    }

    /**
     * @param list<string> $dates
     * @param array{int, int}|null $expected
     */
    #[DataProvider('moments')]
    public function testDueMonth(string $now, array $dates, ?array $expected): void
    {
        self::assertSame($expected, self::due(self::app($now, $dates)));
    }

    public function testSummerMorningAfterSevenOnFifthIsDue(): void
    {
        self::assertSame([2027, 6], self::due(self::app('2027-07-05T05:00:00Z', [])));
    }

    public function testNothingWithoutRecipientOrMail(): void
    {
        self::assertNull(self::due(self::app('2027-01-05T10:00:00Z', recipient: null)));
        self::assertNull(self::due(self::app('2027-01-05T10:00:00Z', config: [])));
    }

    public function testSendsOnceWithListAttached(): void
    {
        $app = self::app('2027-01-01T06:00:00Z');

        self::service($app)->run($app->clock->now());
        $app->clock->advance('+1 hour');
        self::service($app)->run($app->clock->now());
        $app->clock->advance('+1 day');
        self::service($app)->run($app->clock->now());

        self::assertCount(1, $app->mailer->sent);
        $mail = $app->mailer->sent[0];
        self::assertSame(self::RECIPIENT, $mail->to);
        self::assertSame('Temperaturen Dezember 2026', $mail->subject);
        self::assertSame('Temperaturen_2026-12.xlsx', $mail->attachments[0]->fileName);
        self::assertSame(ReportFile::MIME_TYPE, $mail->attachments[0]->mimeType);
        self::assertStringStartsWith('PK', $mail->attachments[0]->content);
        self::assertStringNotContainsString('Noch nicht erfasst', $mail->body);
        $delivery = $app->service(ReportDeliveryRepository::class)->find(2026, 12, self::RECIPIENT);
        self::assertSame(['sent', 1, '2027-01-01T06:00:00Z'], [
            $delivery?->status,
            $delivery?->attempts,
            $delivery?->sentAt?->format('Y-m-d\TH:i:s\Z'),
        ]);
    }

    public function testIncompleteMonthNamesMissingDates(): void
    {
        $app = self::app('2027-01-05T06:00:00Z', array_slice(self::DECEMBER, 0, 4));

        self::service($app)->run($app->clock->now());

        self::assertStringContainsString('Noch nicht erfasst: 25.12., 31.12.', $app->mailer->sent[0]->body);
    }

    public function testFailureIsRecordedRetriedDailyAndStopsAfterFive(): void
    {
        $app = self::app('2027-01-01T06:00:00Z');
        $app->mailer->failWith = 'SMTP Error: The following recipients failed: recorder@example.org';
        $service = self::service($app);

        for ($day = 1; $day <= 7; $day++) {
            if ($service->due($app->clock->now()) !== null) {
                try {
                    $service->run($app->clock->now());
                    self::fail('Fehler erwartet');
                } catch (MailException $exception) {
                    self::assertStringNotContainsString('@', $exception->getMessage());
                }
            }
            // Am selben Tag kein zweiter Versuch.
            self::assertNull($service->due($app->clock->now()->modify('+3 hours')));
            $app->clock->advance('+1 day');
        }

        $delivery = $app->service(ReportDeliveryRepository::class)->find(2026, 12, self::RECIPIENT);
        self::assertSame('failed', $delivery?->status);
        self::assertSame(5, $delivery->attempts);
        self::assertSame('SMTP Error: The following recipients failed: [Adresse]', $delivery->lastError);
    }

    public function testManualSendWorksAgainAfterAutomaticOne(): void
    {
        $app = self::app('2027-01-02T09:00:00Z');
        $service = self::service($app);

        $service->send(2026, 12, $app->clock->now());
        self::assertNull($service->due($app->clock->now()));
        $service->send(2026, 12, $app->clock->now());

        self::assertCount(2, $app->mailer->sent);
        self::assertSame(
            2,
            Sql::query($app->pdo, 'SELECT attempts FROM report_deliveries')->fetchColumn(),
        );
    }

    public function testManualSendNeedsRecipient(): void
    {
        $app = self::app('2027-01-02T09:00:00Z', recipient: null);

        $this->expectExceptionMessage('report_recipient_missing');
        self::service($app)->send(2026, 12, $app->clock->now());
    }

    public function testStatusListsRecentDeliveriesOfRecipient(): void
    {
        $app = self::app('2027-01-02T09:00:00Z');
        self::service($app)->send(2026, 11, $app->clock->now());
        self::service($app)->send(2026, 12, $app->clock->now());

        $status = self::service($app)->status();

        self::assertSame(self::RECIPIENT, $status['recipient']);
        self::assertSame([[2026, 12], [2026, 11]], array_map(
            static fn (array $d): array => [$d['year'], $d['month']],
            $status['deliveries'],
        ));
        self::assertSame(
            ['recipient' => null, 'deliveries' => []],
            self::service(self::app('2027-01-02T09:00:00Z', recipient: null))->status(),
        );
    }

    public function testMissingDatesIncludeLeapDay(): void
    {
        $app = self::app(
            '2028-03-02T09:00:00Z',
            ['2028-02-05', '2028-02-10', '2028-02-15', '2028-02-20', '2028-02-25'],
        );

        self::assertSame(['2028-02-29'], self::service($app)->missing(2028, 2));
    }

    public function testAddressesAreRemovedFromErrors(): void
    {
        self::assertSame(
            'Empfänger <[Adresse]> abgelehnt; [Adresse].',
            ReportDeliveryService::withoutAddresses('Empfänger <a.b+c@example.org> abgelehnt; x@example.org.'),
        );
    }
}
