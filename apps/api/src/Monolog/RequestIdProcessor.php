<?php

declare(strict_types=1);

namespace App\Monolog;

use Symfony\Component\HttpFoundation\RequestStack;

final readonly class RequestIdProcessor
{
    public function __construct(
        private RequestStack $requestStack,
    ) {
    }

    public function __invoke(array $record): array
    {
        $request = $this->requestStack->getCurrentRequest();

        if ($request === null) {
            return $record;
        }

        $requestId = $request->attributes->get('request_id');

        if ($requestId === null) {
            return $record;
        }

        $record['extra']['request_id'] = $requestId;

        return $record;
    }
}
