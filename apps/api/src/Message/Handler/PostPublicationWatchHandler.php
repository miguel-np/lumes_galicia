<?php

declare(strict_types=1);

namespace App\Message\Handler;

use App\Entity\Enum\ValidationStatus;
use App\EventSubscriber\ReportModeratedSubscriber;
use App\Message\Command\PostPublicationWatchCommand;
use App\Repository\FirmsSnapshotStore;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;

#[AsMessageHandler]
final readonly class PostPublicationWatchHandler
{
    private const int RADIUS_METERS = 1000;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private FirmsSnapshotStore $firms,
    ) {
    }

    public function __invoke(PostPublicationWatchCommand $command): void
    {
        $this->entityManager->wrapInTransaction(function () use ($command): void {
            $connection = $this->entityManager->getConnection();
            $id = $command->reportId->toRfc4122();
            $published = $command->publishedAt->format(\DATE_ATOM);

            // Lock in a consistent order. Only the scheduled publication can
            // acquire a completed check; legacy unscheduled messages do nothing.
            $report = $connection->fetchAssociative(<<<'SQL'
                SELECT validation_status, CASE WHEN published_at = CAST(? AS timestamptz) THEN 1 ELSE 0 END AS current_publication
                FROM citizen_reports WHERE id = CAST(? AS uuid) FOR UPDATE
                SQL, [$published, $id]);
            if (false === $report) {
                return;
            }

            $check = $connection->fetchAssociative(<<<'SQL'
                SELECT status, EXTRACT(EPOCH FROM (due_at - CURRENT_TIMESTAMP)) AS remaining_seconds
                FROM post_publication_checks WHERE report_id = CAST(? AS uuid) AND published_at = CAST(? AS timestamptz) FOR UPDATE
                SQL, [$id, $published]);
            if (false === $check || 'scheduled' !== $check['status']) {
                return;
            }

            if (ValidationStatus::VALIDATED->value !== $report['validation_status'] || 1 !== (int) $report['current_publication']) {
                $connection->executeStatement("UPDATE post_publication_checks SET status = 'obsolete', checked_at = CURRENT_TIMESTAMP WHERE report_id = CAST(? AS uuid) AND published_at = CAST(? AS timestamptz)", [$id, $published]);

                return;
            }

            $remaining = (float) $check['remaining_seconds'];
            if ($remaining > 0) {
                throw new RecoverableMessageHandlingException('Local evidence check is not due yet.', retryDelay: (int) ceil($remaining * 1000));
            }

            // Stored evidence counts only. No raw photos, image scoring,
            // external APIs, public state mutation or reputation.
            $nearby = (int) $connection->fetchOne(<<<'SQL'
                SELECT COUNT(*)
                FROM citizen_reports reference
                JOIN citizen_reports nearby ON nearby.id <> reference.id
                    AND nearby.validation_status = 'validated'
                    AND nearby.published_at IS NOT NULL
                    AND ABS(EXTRACT(EPOCH FROM (nearby.created_at - reference.created_at))) <= ?
                    AND ST_DWithin(
                        ST_SetSRID(ST_MakePoint(nearby.reported_longitude, nearby.reported_latitude),4326)::geography,
                        ST_SetSRID(ST_MakePoint(reference.reported_longitude, reference.reported_latitude),4326)::geography,
                        ?
                    )
                WHERE reference.id = CAST(? AS uuid)
                SQL, [ReportModeratedSubscriber::REVIEW_DELAY_SECONDS, self::RADIUS_METERS, $id]);
            $matches = \count($this->firms->findNearReport($id, self::RADIUS_METERS, ReportModeratedSubscriber::REVIEW_DELAY_SECONDS));
            $connection->executeStatement(<<<'SQL'
                UPDATE post_publication_checks
                SET status = 'completed', checked_at = CURRENT_TIMESTAMP, nearby_published_count = ?, stored_firms_matches = ?
                WHERE report_id = CAST(? AS uuid) AND published_at = CAST(? AS timestamptz)
                SQL, [$nearby, $matches, $id, $published]);
        });
    }
}
