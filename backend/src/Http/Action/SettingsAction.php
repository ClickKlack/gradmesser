<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use Gradmesser\Config\Config;
use Gradmesser\Http\JsonResponder;
use Gradmesser\Http\RequestData;
use Gradmesser\Push\PushSubscriptionService;
use Gradmesser\Settings\AnalysisSetting;
use Gradmesser\Settings\ReminderSetting;
use Gradmesser\Settings\ReportRecipientSetting;
use Gradmesser\Settings\TargetTimeSetting;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /settings, PUT /settings/target-time, /settings/reminders, /settings/report-recipient
 * und /settings/analysis:
 * Einstellungen für alle angemeldeten Geräte. Zur Erinnerung kommt der Stand
 * dieses Geräts dazu, damit die App das Einschalten anbieten kann.
 */
final class SettingsAction
{
    public function __construct(
        private readonly TargetTimeSetting $targetTime,
        private readonly ReminderSetting $reminders,
        private readonly ReportRecipientSetting $reportRecipient,
        private readonly AnalysisSetting $analysis,
        private readonly PushSubscriptionService $push,
        private readonly Config $config,
        private readonly JsonResponder $responder,
    ) {
    }

    public function show(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->responder->respond($response, $this->payload($request));
    }

    public function updateReminders(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $this->reminders->set($request->getParsedBody());
        } catch (InvalidArgumentException $exception) {
            return $this->responder->respond($response, ['code' => $exception->getMessage()], 422);
        }

        return $this->responder->respond($response, $this->payload($request));
    }

    /** Ableser und Admin dürfen die Adresse für die Monatsliste ändern (SPEC 9.2). */
    public function updateReportRecipient(
        ServerRequestInterface $request,
        ResponseInterface $response,
    ): ResponseInterface {
        try {
            $this->reportRecipient->set(RequestData::field($request, 'report_recipient'));
        } catch (InvalidArgumentException $exception) {
            return $this->responder->respond($response, ['code' => $exception->getMessage()], 422);
        }

        return $this->responder->respond($response, $this->payload($request));
    }

    /** Referenzzeitraum und Schwellwert gelten überall; Ableser und Admin dürfen sie ändern (SPEC 7.1). */
    public function updateAnalysis(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $this->analysis->set($request->getParsedBody());
        } catch (InvalidArgumentException $exception) {
            return $this->responder->respond($response, ['code' => $exception->getMessage()], 422);
        }

        return $this->responder->respond($response, $this->payload($request));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(ServerRequestInterface $request): array
    {
        return [
            'target_time' => $this->targetTime->get()->toString(),
            'reminders' => $this->reminders->get()->toArray(),
            'report_recipient' => $this->reportRecipient->get(),
            'analysis' => $this->analysis->toArray(),
            'push' => [
                'public_key' => $this->config->pushSettings()?->publicKey,
                'subscribed' => $this->push->isSubscribed(RequestData::identity($request)),
            ],
        ];
    }

    public function updateTargetTime(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $time = RequestData::field($request, 'target_time');
        try {
            $target = $this->targetTime->set(is_string($time) ? $time : '');
        } catch (InvalidArgumentException) {
            return $this->responder->respond($response, ['code' => 'target_time_invalid'], 422);
        }

        return $this->responder->respond($response, ['target_time' => $target->toString()]);
    }
}
