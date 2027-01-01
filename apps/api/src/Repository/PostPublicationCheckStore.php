<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CitizenReport;
use Doctrine\DBAL\Connection;

final readonly class PostPublicationCheckStore
{
    public function __construct(private Connection $connection)
    {
    }

    /** @return array<string, mixed>|null */
    public function forCurrentPublication(CitizenReport $report): ?array
    {
        $published = $report->getPublishedAt();
        if (null === $published) {
            return null;
        }

        $row = $this->connection->fetchAssociative(<<<'SQL'
            SELECT status,due_at,checked_at,nearby_published_count,stored_firms_matches
            FROM post_publication_checks WHERE report_id = CAST(? AS uuid) AND published_at = CAST(? AS timestamptz)
            SQL, [$report->getId()->toRfc4122(), $published->format(\DATE_ATOM)]);
        if (false === $row) {
            return null;
        }

        $matches = null === $row['stored_firms_matches'] ? null : (int) $row['stored_firms_matches'];

        return [
            'status' => (string) $row['status'],
            'due_at' => (new \DateTimeImmutable((string) $row['due_at']))->format(\DATE_ATOM),
            'checked_at' => null === $row['checked_at'] ? null : (new \DateTimeImmutable((string) $row['checked_at']))->format(\DATE_ATOM),
            'nearby_published_count' => null === $row['nearby_published_count'] ? null : (int) $row['nearby_published_count'],
            'stored_firms_matches' => $matches,
            'firms_matches_capped' => 100 === $matches,
            'coverage' => 'historical_stored_only',
        ];
    }
}
