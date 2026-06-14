<?php

declare(strict_types=1);

namespace App\Message\Middleware;

use App\Entity\AuditEvent;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Throwable;

class AuditMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $message      = $envelope->getMessage();
        $messageClass = $message::class;

        $auditEvent = new AuditEvent();
        $auditEvent->setSessionHash(hash('sha256', $messageClass . microtime()));
        $auditEvent->setEventType('messenger.dispatch');
        $auditEvent->setEventData([
            'message_class' => $messageClass,
            'timestamp'     => (new DateTimeImmutable())->format('c'),
        ]);
        $auditEvent->setIpAddress('127.0.0.1');

        try {
            $this->entityManager->persist($auditEvent);
            $this->entityManager->flush();
        } catch (Throwable $e) {
            $this->logger?->warning('AuditMiddleware: failed to persist dispatch audit event: {message}', [
                'message' => $e->getMessage(),
            ]);
        }

        try {
            $result = $stack->next()->handle($envelope, $stack);
        } catch (Throwable $e) {
            $failEvent = new AuditEvent();
            $failEvent->setSessionHash($auditEvent->getSessionHash());
            $failEvent->setEventType('messenger.failure');
            $failEvent->setEventData([
                'message_class' => $messageClass,
                'error'         => $e->getMessage(),
                'timestamp'     => (new DateTimeImmutable())->format('c'),
            ]);
            $failEvent->setIpAddress('127.0.0.1');

            try {
                $this->entityManager->persist($failEvent);
                $this->entityManager->flush();
            } catch (Throwable $inner) {
                $this->logger?->warning('AuditMiddleware: failed to persist failure audit event: {message}', [
                    'message' => $inner->getMessage(),
                ]);
            }

            throw $e;
        }

        $successEvent = new AuditEvent();
        $successEvent->setSessionHash($auditEvent->getSessionHash());
        $successEvent->setEventType('messenger.success');
        $successEvent->setEventData([
            'message_class' => $messageClass,
            'timestamp'     => (new DateTimeImmutable())->format('c'),
        ]);
        $successEvent->setIpAddress('127.0.0.1');

        try {
            $this->entityManager->persist($successEvent);
            $this->entityManager->flush();
        } catch (Throwable $e) {
            $this->logger?->warning('AuditMiddleware: failed to persist success audit event: {message}', [
                'message' => $e->getMessage(),
            ]);
        }

        return $result;
    }
}
