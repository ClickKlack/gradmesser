<?php

declare(strict_types=1);

namespace Gradmesser\Export;

use DateTimeImmutable;
use DateTimeInterface;
use Gradmesser\Build\BuildInfo;
use Gradmesser\Repository\ExportRepository;

/**
 * Vollständige Daten für Umzug und Sicherung, nur für den Admin (SPEC 8).
 */
final class DataExport
{
    public const FORMAT = 'gradmesser-export';
    public const FORMAT_VERSION = 1;
    public const MIME_TYPE = 'application/json; charset=utf-8';

    public function __construct(
        private readonly ExportRepository $repository,
        private readonly BuildInfo $buildInfo,
    ) {
    }

    public static function fileName(DateTimeImmutable $now): string
    {
        return 'Gradmesser_' . $now->format('Y-m-d') . '.json';
    }

    public function build(DateTimeImmutable $now): string
    {
        return json_encode(
            [
                'format' => self::FORMAT,
                'format_version' => self::FORMAT_VERSION,
                'app_version' => $this->buildInfo->version,
                'exported_at' => $now->format(DateTimeInterface::ATOM),
                'readings' => $this->repository->readings(),
                'reading_history' => $this->repository->history(),
                'settings' => $this->repository->settings(),
            ],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT,
        ) . "\n";
    }
}
