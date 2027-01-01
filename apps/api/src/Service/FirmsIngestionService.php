<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\FirmsSnapshotStore;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;

final readonly class FirmsIngestionService
{
    public function __construct(private FirmsServiceInterface $provider, private FirmsSnapshotStore $store, private ClockInterface $clock = new NativeClock('UTC'))
    {
    }

    public function ingest(int $daysBack = 1): string
    {
        $startedAt = $this->clock->now();

        try {
            $detections = $this->provider->fetchActiveFires($daysBack);
        } catch (FirmsUnavailableException $e) {
            return $this->store->recordFailure($daysBack, $startedAt, $e->state) ? $e->state : 'superseded';
        }
        if (!$this->store->recordSuccess($daysBack, $startedAt, $this->clock->now(), $detections)) {
            return 'superseded';
        }

        return [] === $detections ? 'empty' : 'available';
    }
}
