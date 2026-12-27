<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Scheduling;

use Gradmesser\Report\ReportDeliveryService;
use Gradmesser\Scheduling\ReportDeliveryTask;
use Gradmesser\Scheduling\TaskState;
use Gradmesser\Settings\ReportRecipientSetting;
use Gradmesser\Tests\Support\AppHarness;
use Gradmesser\Tests\Support\MailConfig;
use PHPUnit\Framework\TestCase;

final class ReportDeliveryTaskTest extends TestCase
{
    public function testLongTaskDueWhenServiceSaysSo(): void
    {
        $app = new AppHarness(MailConfig::VALUES, '2027-01-05T09:00:00Z');
        $task = new ReportDeliveryTask($app->service(ReportDeliveryService::class));

        self::assertSame('report', $task->name());
        self::assertTrue($task->isLong());
        self::assertFalse($task->isDue(TaskState::never('report'), $app->clock->now()));

        $app->service(ReportRecipientSetting::class)->set('recorder@example.org');
        self::assertTrue($task->isDue(TaskState::never('report'), $app->clock->now()));
        $task->run($app->clock->now());
        self::assertCount(1, $app->mailer->sent);
    }

    public function testRunsInSchedulerAfterBackup(): void
    {
        $app = new AppHarness(MailConfig::VALUES + ['cron_token' => 'richtig'], '2027-01-05T09:00:00Z');
        $app->service(ReportRecipientSetting::class)->set('recorder@example.org');

        // Je Lauf nur eine lange Aufgabe: Zuerst ist die Sicherung dran, im nächsten Lauf der Versand.
        $app->request('GET', '/api/v1/cron?token=richtig');
        self::assertCount(0, $app->mailer->sent);

        $app->clock->advance('+15 minutes');
        $app->request('GET', '/api/v1/cron?token=richtig');
        self::assertCount(1, $app->mailer->sent);
        self::assertSame('Temperaturen Dezember 2026', $app->mailer->sent[0]->subject);
    }
}
