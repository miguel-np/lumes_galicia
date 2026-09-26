<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\Uid\Uuid;

final readonly class RequestIdSubscriber
{
    private const string REQUEST_ID_ATTRIBUTE = 'request_id';
    private const string REQUEST_ID_HEADER = 'X-Request-Id';

    public function __construct(
        private LoggerInterface $logger,
    ) {
    }

    #[AsEventListener(event: 'kernel.request', priority: 255)]
    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $requestId = Uuid::v7()->toRfc4122();

        $request->attributes->set(self::REQUEST_ID_ATTRIBUTE, $requestId);

        $this->logger->info('Request started', [
            'request_id' => $requestId,
            'method' => $request->getMethod(),
            'uri' => $request->getRequestUri(),
        ]);
    }

    #[AsEventListener(event: 'kernel.response')]
    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $requestId = $request->attributes->get(self::REQUEST_ID_ATTRIBUTE);

        if (null === $requestId) {
            return;
        }

        $response = $event->getResponse();
        $response->headers->set(self::REQUEST_ID_HEADER, $requestId);
    }
}
