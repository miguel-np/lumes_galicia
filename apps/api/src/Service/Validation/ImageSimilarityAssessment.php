<?php

declare(strict_types=1);

namespace App\Service\Validation;

use App\Entity\CitizenReport;
use App\Repository\CitizenReportRepository;
use Psr\Log\LoggerInterface;

final readonly class ImageSimilarityAssessment
{
    public const WINDOW_HOURS = 72;

    public function __construct(
        private CitizenReportRepository $repository,
        private PerceptualHashServiceInterface $hashes,
        private int $maxDistance = 8,
        private int $radiusMeters = 1000,
        private ?LoggerInterface $logger = null,
    ) {
        if ($maxDistance < 0 || $maxDistance > 256 || $radiusMeters < 1 || $radiusMeters > 10000) {
            throw new \InvalidArgumentException('Invalid similarity assessment configuration.');
        }
    }

    /** @return array{status: 'not_checked'|'no_match'|'possible_match', nearest_distance: ?int, window_hours: int, radius_meters: int, max_distance: int} */
    public function assess(CitizenReport $report): array
    {
        $result = [
            'status' => 'not_checked',
            'nearest_distance' => null,
            'window_hours' => self::WINDOW_HOURS,
            'radius_meters' => $this->radiusMeters,
            'max_distance' => $this->maxDistance,
        ];
        $hash = $report->getPerceptualHash();
        // Missing, malformed and uninformative flat-image hashes are not evidence.
        if (null === $hash || 1 !== preg_match('/^[0-9a-f]{64}$/iD', $hash)
            || in_array(strtolower($hash), [str_repeat('0', 64), str_repeat('f', 64)], true)) {
            return $result;
        }

        try {
            $matches = $this->repository->findDuplicatesByPerceptualHash($hash, $this->maxDistance, $report, $this->radiusMeters, 1);
            if ([] === $matches) {
                $result['status'] = 'no_match';

                return $result;
            }
            $candidate = $matches[0]->getPerceptualHash();
            if (null !== $candidate) {
                $distance = $this->hashes->hammingDistance($hash, $candidate);
                if ($distance <= $this->maxDistance) {
                    $result['status'] = 'possible_match';
                    $result['nearest_distance'] = $distance;
                }
            }
        } catch (\Throwable) {
            $this->logger?->warning('Image similarity assessment unavailable.');
        }

        return $result;
    }
}
