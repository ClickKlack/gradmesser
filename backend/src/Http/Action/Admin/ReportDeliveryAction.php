<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action\Admin;

use Gradmesser\Clock\Clock;
use Gradmesser\Config\Config;
use Gradmesser\Http\JsonResponder;
use Gradmesser\Http\RequestData;
use Gradmesser\Mail\MailException;
use Gradmesser\Report\ReportDeliveryService;
use Gradmesser\Report\ReportMonth;
use Gradmesser\Settings\ReportRecipientSetting;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * GET /admin/report/status und POST /admin/report/send: Stand des Monatsversands
 * und „Jetzt senden“ oder „Erneut senden“ (SPEC 9.2).
 */
final class ReportDeliveryAction
{
    public function __construct(
        private readonly ReportDeliveryService $deliveries,
        private readonly ReportRecipientSetting $recipient,
        private readonly Config $config,
        private readonly Clock $clock,
        private readonly JsonResponder $responder,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function status(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->responder->respond($response, $this->payload());
    }

    public function send(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $now = $this->clock->now();
        $month = ReportMonth::parse(RequestData::field($request, 'month'), $now);
        if ($month === null) {
            return $this->responder->respond($response, ['code' => 'report_month_invalid'], 422);
        }
        if ($this->config->mailSettings() === null) {
            return $this->responder->respond($response, ['code' => 'mail_not_configured'], 409);
        }
        if ($this->recipient->get() === null) {
            return $this->responder->respond($response, ['code' => 'report_recipient_missing'], 409);
        }
        try {
            $this->deliveries->send($month[0], $month[1], $now);
        } catch (MailException $exception) {
            $this->logger->warning('Monatsliste nicht verschickt', ['error' => $exception->getMessage()]);

            return $this->responder->respond(
                $response,
                ['code' => 'mail_failed', 'detail' => $exception->getMessage(), ...$this->payload()],
                502,
            );
        }
        $this->logger->info('Monatsliste verschickt', ['year' => $month[0], 'month' => $month[1]]);

        return $this->responder->respond($response, $this->payload());
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return [...$this->deliveries->status(), 'max_attempts' => ReportDeliveryService::MAX_ATTEMPTS];
    }
}
