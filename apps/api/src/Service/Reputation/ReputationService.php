<?php

declare(strict_types=1);

namespace App\Service\Reputation;

use App\Entity\User;
use App\Entity\UserReputation;
use App\Repository\UserReputationRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

final class ReputationService implements ReputationServiceInterface
{
    private const float DEFAULT_SCORE                 = 1.0;
    private const float PRIOR_WEIGHT                  = 2.0;
    private const float NEW_EVIDENCE_WEIGHT           = 1.0;
    private const float VALIDATED_REPORT_SCORE        = 1.0;
    private const float REJECTED_REPORT_PENALTY       = -0.5;
    private const int MIN_REPORTS_FOR_HIGH_CONFIDENCE = 10;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserReputationRepository $reputationRepository,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function calculateUserScore(User $user): float
    {
        $total     = $user->getTotalReports();
        $validated = $user->getValidatedReports();
        $rejected  = $user->getRejectedReports();

        if ($total === 0) {
            return self::DEFAULT_SCORE;
        }

        $baseScore = ($validated * self::VALIDATED_REPORT_SCORE + $rejected * self::REJECTED_REPORT_PENALTY) / max($total, 1);

        $priorAlpha    = self::PRIOR_WEIGHT;
        $evidenceAlpha = self::NEW_EVIDENCE_WEIGHT * $total;

        $bayesianScore = ($priorAlpha * self::DEFAULT_SCORE + $evidenceAlpha * $baseScore) / ($priorAlpha + $evidenceAlpha);

        $confidenceMultiplier = min(1.0, $total / self::MIN_REPORTS_FOR_HIGH_CONFIDENCE);
        $adjustedScore        = $bayesianScore * (0.5 + 0.5 * $confidenceMultiplier);

        return round(max(0.1, $adjustedScore), 4);
    }

    public function updateReputation(User $user): UserReputation
    {
        $score = $this->calculateUserScore($user);

        $reputation = $this->reputationRepository->findOneBy(['user' => $user]);

        if ($reputation === null) {
            $reputation = new UserReputation();
            $reputation->setUser($user);
        }

        $reputation->setScore($score);
        $reputation->setReportCount($user->getTotalReports());
        $reputation->setTotalWeight($user->getValidatedReports() * self::VALIDATED_REPORT_SCORE);
        $reputation->setLastUpdated(new DateTimeImmutable());

        $user->setReputationScore($score);

        $this->entityManager->persist($reputation);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $this->logger?->info('ReputationService: updated reputation for user {userId}', [
            'userId' => $user->getId()->toRfc4122(),
            'score'  => $score,
        ]);

        return $reputation;
    }

    public function recordValidatedReport(User $user): void
    {
        $user->setTotalReports($user->getTotalReports() + 1);
        $user->setValidatedReports($user->getValidatedReports() + 1);
        $this->updateReputation($user);
    }

    public function recordRejectedReport(User $user): void
    {
        $user->setTotalReports($user->getTotalReports() + 1);
        $user->setRejectedReports($user->getRejectedReports() + 1);
        $this->updateReputation($user);
    }

    public function getReputationWeight(float $reputationScore): float
    {
        return 0.5 + 0.5 * $reputationScore;
    }
}
