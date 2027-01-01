<?php

declare(strict_types=1);

namespace App\Service\Observability;

/** External non-error telemetry remains off, even if a future API records it. */
final class SentryDiscardTelemetry
{
    public function __invoke(mixed $event): null
    {
        return null;
    }
}
