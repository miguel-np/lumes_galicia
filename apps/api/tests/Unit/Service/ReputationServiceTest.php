<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\User;
use App\Entity\UserReputation;
use App\Repository\UserReputationRepository;
use App\Service\Reputation\ReputationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class ReputationServiceTest extends TestCase
{
    private EntityManagerInterface $entityManager;
    private UserReputationRepository $reputationRepository;
    private ReputationService $service;

    protected function setUp(): void
    {
        $this->entityManager       = $this->createMock(EntityManagerInterface::class);
        $this->reputationRepository = $this->createMock(UserReputationRepository::class);

        $this->service = new ReputationService(
            $this->entityManager,
            $this->reputationRepository,
        );
    }

    private function createUser(int $total = 0, int $validated = 0, int $rejected = 0): User
    {
        $user = new User();
        $user->setTotalReports($total);
        $user->setValidatedReports($validated);
        $user->setRejectedReports($rejected);

        return $user;
    }

    public function testItReturnsDefaultScoreForNewUser(): void
    {
        $user = $this->createUser(0, 0, 0);

        $score = $this->service->calculateUserScore($user);

        $this->assertSame(1.0, $score);
    }

    public function testItCalculatesScoreWithValidatedReports(): void
    {
        $user = $this->createUser(5, 5, 0);

        $score = $this->service->calculateUserScore($user);

        $this->assertGreaterThan(0.5, $score);
        $this->assertLessThanOrEqual(1.0, $score);
    }

    public function testItCalculatesScoreWithRejectedReports(): void
    {
        $user = $this->createUser(5, 1, 4);

        $score = $this->service->calculateUserScore($user);

        $this->assertLessThan(0.5, $score);
        $this->assertGreaterThanOrEqual(0.1, $score);
    }

    public function testItUpdatesReputationEntity(): void
    {
        $user = $this->createUser(3, 2, 1);

        $this->reputationRepository
            ->expects($this->once())
            ->method('findOneBy')
            ->with(['user' => $user])
            ->willReturn(null);

        $this->entityManager
            ->expects($this->exactly(2))
            ->method('persist');

        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $reputation = $this->service->updateReputation($user);

        $this->assertInstanceOf(UserReputation::class, $reputation);
        $this->assertSame($user, $reputation->getUser());
        $this->assertGreaterThan(0.0, $reputation->getScore());
    }

    public function testItUpdatesExistingReputation(): void
    {
        $user       = $this->createUser(4, 3, 1);
        $existing   = new UserReputation();
        $existing->setUser($user);
        $existing->setScore(0.8);

        $this->reputationRepository
            ->expects($this->once())
            ->method('findOneBy')
            ->with(['user' => $user])
            ->willReturn($existing);

        $this->entityManager
            ->expects($this->exactly(2))
            ->method('persist');

        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $reputation = $this->service->updateReputation($user);

        $this->assertSame($existing, $reputation);
    }

    public function testItRecordsValidatedReport(): void
    {
        $user = $this->createUser(2, 2, 0);

        $this->reputationRepository
            ->method('findOneBy')
            ->willReturn(null);

        $this->entityManager
            ->expects($this->exactly(2))
            ->method('persist');

        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $this->service->recordValidatedReport($user);

        $this->assertSame(3, $user->getTotalReports());
        $this->assertSame(3, $user->getValidatedReports());
    }

    public function testItRecordsRejectedReport(): void
    {
        $user = $this->createUser(2, 2, 0);

        $this->reputationRepository
            ->method('findOneBy')
            ->willReturn(null);

        $this->entityManager
            ->expects($this->exactly(2))
            ->method('persist');

        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $this->service->recordRejectedReport($user);

        $this->assertSame(3, $user->getTotalReports());
        $this->assertSame(1, $user->getRejectedReports());
    }

    public function testGetReputationWeight(): void
    {
        $weight = $this->service->getReputationWeight(0.8);

        $this->assertSame(0.9, $weight);
    }

    public function testGetReputationWeightWithLowScore(): void
    {
        $weight = $this->service->getReputationWeight(0.2);

        $this->assertSame(0.6, $weight);
    }
}
