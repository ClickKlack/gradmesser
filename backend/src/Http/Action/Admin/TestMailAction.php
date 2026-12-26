<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action\Admin;

use Gradmesser\Config\Config;
use Gradmesser\Http\JsonResponder;
use Gradmesser\Mail\AdminNotifier;
use Gradmesser\Mail\MailException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * POST /admin/mail/test: Testmail an den Admin (SPEC 3.2, Umgebungsprüfung).
 * Der Grund eines Fehlers geht an die Verwaltung, damit der Admin ihn beheben kann.
 */
final class TestMailAction
{
    public function __construct(
        private readonly AdminNotifier $notifier,
        private readonly Config $config,
        private readonly JsonResponder $responder,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        if ($this->config->mailSettings() === null) {
            return $this->responder->respond($response, ['code' => 'mail_not_configured'], 409);
        }
        try {
            $this->notifier->sendTest();
        } catch (MailException $exception) {
            $this->logger->warning('Testmail fehlgeschlagen', ['error' => $exception->getMessage()]);

            return $this->responder->respond(
                $response,
                ['code' => 'mail_failed', 'detail' => $exception->getMessage()],
                502,
            );
        }
        $this->logger->info('Testmail verschickt');

        return $this->responder->respond($response, ['sent' => true]);
    }
}
