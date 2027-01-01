<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\FirmsSnapshotStore;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Read-only snapshot of local persisted metadata; not proof of worker or source health. */
final readonly class IngestionDiagnostics
{
    private const QUEUES = ['scoring_high_priority', 'scoring_standard', 'post_publication_watcher', 'failed'];
    private const EMPTY_QUEUE = [
        'total' => 0,
        'ready_unclaimed' => 0,
        'delayed' => 0,
        'due_previously_delivered' => 0,
        'oldest_ready_age_seconds' => null,
    ];

    public function __construct(
        private Connection $connection,
        private FirmsSnapshotStore $firms,
        #[Autowire('%kernel.environment%')]
        private string $environment,
        private ClockInterface $clock = new NativeClock('UTC'),
    ) {
    }

    /**
     * @return array{
     *     status:string, measured_at:string, queue_scope:string,
     *     queues:array<string,array{total:int,ready_unclaimed:int,delayed:int,due_previously_delivered:int,oldest_ready_age_seconds:?int}>,
     *     unknown_queue_rows:int,
     *     firms:array{metric:string,status:string,current_count:?int,last_success_at:?string,last_success_age_seconds:?int}
     * }
     */
    public function snapshot(): array
    {
        if (!\in_array($this->environment, ['dev', 'test'], true) || !\in_array($this->connection->getParams()['host'] ?? null, ['127.0.0.1', 'localhost', '::1'], true)) {
            throw new \LogicException('Diagnostics require an isolated local database.');
        }
        $now = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'));
        $queues = array_fill_keys(self::QUEUES, self::EMPTY_QUEUE);
        $unknownRows = 0;
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            WITH observation AS (SELECT CAST(? AS TIMESTAMPTZ) AS measured_at),
            categorized AS (
                SELECT CASE WHEN queue_name IN (?) THEN queue_name ELSE NULL END AS queue,
                    available_at, delivered_at
                FROM messenger_messages
            )
            SELECT queue,
                COUNT(*) AS total,
                COUNT(*) FILTER (WHERE available_at <= measured_at AND delivered_at IS NULL) AS ready_unclaimed,
                COUNT(*) FILTER (WHERE available_at > measured_at) AS delayed,
                COUNT(*) FILTER (WHERE available_at <= measured_at AND delivered_at IS NOT NULL) AS due_previously_delivered,
                FLOOR(EXTRACT(EPOCH FROM measured_at - MIN(available_at) FILTER (
                    WHERE available_at <= measured_at AND delivered_at IS NULL
                )))::BIGINT AS oldest_ready_age_seconds
            FROM categorized CROSS JOIN observation
            GROUP BY queue, measured_at
            SQL, [$now->format(DATE_ATOM), self::QUEUES], [\Doctrine\DBAL\ParameterType::STRING, ArrayParameterType::STRING]);
        foreach ($rows as $row) {
            $queue = $row['queue'];
            if (null === $queue) {
                $unknownRows = (int) $row['total'];
                continue;
            }
            if (!\is_string($queue) || !isset($queues[$queue])) {
                throw new \UnexpectedValueException('Unexpected local queue group.');
            }
            $queues[$queue] = [
                'total' => (int) $row['total'],
                'ready_unclaimed' => (int) $row['ready_unclaimed'],
                'delayed' => (int) $row['delayed'],
                'due_previously_delivered' => (int) $row['due_previously_delivered'],
                'oldest_ready_age_seconds' => null === $row['oldest_ready_age_seconds'] ? null : (int) $row['oldest_ready_age_seconds'],
            ];
        }

        $view = $this->firms->view(1, $now);
        $lastSuccess = $view['fetched_at'] ?? $view['last_known']['fetched_at'] ?? null;
        $age = null === $lastSuccess ? null : $now->getTimestamp() - (new \DateTimeImmutable($lastSuccess))->getTimestamp();

        return [
            'status' => 'measured',
            'measured_at' => $now->format(DATE_ATOM),
            'queue_scope' => 'persisted_doctrine_queue_rows_only',
            'queues' => $queues,
            'unknown_queue_rows' => $unknownRows,
            'firms' => [
                'metric' => 'satellite_thermal_detections',
                'status' => $view['status'],
                'current_count' => $view['count'],
                'last_success_at' => $lastSuccess,
                'last_success_age_seconds' => null !== $age && $age >= 0 ? $age : null,
            ],
        ];
    }
}
