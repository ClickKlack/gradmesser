<?php

declare(strict_types=1);

namespace Gradmesser\Deploy;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Die öffentliche Statusseite /api/v1/status: welche Version läuft und ob der
 * Aktualisierungsmodus gesetzt ist. Mehr fragt das Deployskript per HTTP nicht.
 */
final class StatusPage
{
    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly DeployEnvironment $environment,
    ) {
    }

    /**
     * Stand des Servers, oder null, wenn dort (noch) keine App antwortet.
     *
     * @return array{version: string, commit: string, updating: bool}|null
     */
    public function read(): ?array
    {
        try {
            $response = $this->http->request('GET', $this->environment->siteUrl . '/api/v1/status');
            if ($response->getStatusCode() !== 200) {
                return null;
            }
            $data = json_decode($response->getContent(), true);
        } catch (ExceptionInterface) {
            return null;
        }
        if (!is_array($data) || !is_string($data['version'] ?? null) || !is_string($data['commit'] ?? null)) {
            return null;
        }

        return [
            'version' => $data['version'],
            'commit' => $data['commit'],
            'updating' => ($data['updating'] ?? false) === true,
        ];
    }
}
