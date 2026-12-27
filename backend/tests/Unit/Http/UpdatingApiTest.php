<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http;

use Gradmesser\Tests\Support\AppHarness;
use PHPUnit\Framework\TestCase;

final class UpdatingApiTest extends TestCase
{
    public function testAppApiPausesWhileStatusStillAnswers(): void
    {
        $app = new AppHarness();
        $app->setUpdating(true);
        try {
            $due = $app->request('GET', '/api/v1/due');
            $csrf = $app->request('GET', '/api/v1/csrf');
            $status = $app->request('GET', '/api/v1/status');

            self::assertSame(503, $due->getStatusCode());
            self::assertSame(['code' => 'updating'], AppHarness::json($due));
            self::assertSame('60', $due->getHeaderLine('Retry-After'));
            self::assertSame(503, $csrf->getStatusCode());
            self::assertSame(200, $status->getStatusCode());
            self::assertTrue(AppHarness::json($status)['updating']);
        } finally {
            $app->setUpdating(false);
        }
        self::assertSame(200, $app->request('GET', '/api/v1/csrf')->getStatusCode());
        self::assertFalse(AppHarness::json($app->request('GET', '/api/v1/status'))['updating']);
    }

    public function testCronPausesWhileUpdating(): void
    {
        $app = new AppHarness(['cron_token' => 'cron-geheim']);
        $app->setUpdating(true);
        try {
            $response = $app->request('GET', '/api/v1/cron?token=cron-geheim');

            self::assertSame(503, $response->getStatusCode());
        } finally {
            $app->setUpdating(false);
        }
    }
}
