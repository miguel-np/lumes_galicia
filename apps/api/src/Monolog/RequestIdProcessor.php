<?php

declare(strict_types=1);

namespace App\Monolog;

use Monolog\LogRecord;
use Symfony\Component\HttpFoundation\RequestStack;

final readonly class RequestIdProcessor
{
    public function __construct(
        private RequestStack $requestStack,
    ) {
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        $request = $this->requestStack->getCurrentRequest();

        if (null === $request) {
            return $record;
        }

        $requestId = $request->attributes->get('request_id');

        if (null === $requestId) {
            return $record;
        }

        $record->extra['request_id'] = $requestId;

        return $record;
    }
}
