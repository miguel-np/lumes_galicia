<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Enum\ValidationStatus;
use App\Event\ReportModeratedEvent;
use App\Message\Command\PostPublicationWatchCommand;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

#[AsEventListener]
final readonly class ReportModeratedSubscriber
{
    public const int REVIEW_DELAY_SECONDS = 72 * 60 * 60;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private MessageBusInterface $messageBus,
    ) {
    }

    public function __invoke(ReportModeratedEvent $event): void
    {
        $report = $event->report;
        $publishedAt = $report->getPublishedAt();
        if ('approve' !== $event->action || ValidationStatus::VALIDATED !== $report->getValidationStatus() || null === $publishedAt) {
            return;
        }

        $connection = $this->entityManager->getConnection();
        $published = \DateTimeImmutable::createFromInterface($publishedAt);
        $parameters = [$report->getId()->toRfc4122(), $published->format(\DATE_ATOM)];
        if (!$connection->isTransactionActive()) {
            if (false !== $connection->fetchOne('SELECT 1 FROM post_publication_checks WHERE report_id = CAST(? AS uuid) AND published_at = CAST(? AS timestamptz)', $parameters)) {
                return;
            }

            throw new \LogicException('New post-publication checks require the moderation transaction.');
        }

        $inserted = $connection->executeStatement(<<<'SQL'
            INSERT INTO post_publication_checks (report_id,published_at,due_at)
            VALUES (CAST(? AS uuid),CAST(? AS timestamptz),CAST(? AS timestamptz) + INTERVAL '72 hours')
            ON CONFLICT (report_id,published_at) DO NOTHING
            SQL, [...$parameters, $parameters[1]]);
        if (1 !== $inserted) {
            return;
        }

        $this->messageBus->dispatch(
            new PostPublicationWatchCommand($report->getId(), $published),
            [new DelayStamp(self::REVIEW_DELAY_SECONDS * 1000)],
        );
    }
}
