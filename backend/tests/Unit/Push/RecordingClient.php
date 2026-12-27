<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Push;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Slim\Psr7\Factory\ResponseFactory;

/** PSR-18-Client ohne Netz: merkt sich Anfragen und antwortet mit festem Status. */
final class RecordingClient implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];
    public int $status = 201;
    public bool $fail = false;

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        if ($this->fail) {
            throw new class ('Netz weg', $request) extends RuntimeException implements NetworkExceptionInterface {
                public function __construct(string $message, private readonly RequestInterface $request)
                {
                    parent::__construct($message);
                }

                public function getRequest(): RequestInterface
                {
                    return $this->request;
                }
            };
        }

        return (new ResponseFactory())->createResponse($this->status);
    }
}
