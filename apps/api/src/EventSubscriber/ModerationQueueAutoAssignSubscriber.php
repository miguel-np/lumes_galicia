<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Enum\ModerationStatus;
use App\Entity\ModerationQueue;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

final class ModerationQueueAutoAssignSubscriber
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /** Explicit pre-flush assignment, to be called by the queue workflow; never flush inside Doctrine postPersist. */
    public function assign(ModerationQueue $entity): void
    {
        if (ModerationStatus::PENDING !== $entity->getStatus() || null !== $entity->getAssignedTo()) {
            return;
        }

        $moderators = $this->entityManager->getRepository(User::class)->findAll();
        $moderators = array_values(array_filter($moderators, static fn (User $user): bool => $user->hasRole('ROLE_MODERATOR')));

        if ([] === $moderators) {
            return;
        }

        $leastLoaded = null;
        $minCount = PHP_INT_MAX;

        foreach ($moderators as $moderator) {
            $count = (int) $this->entityManager->createQueryBuilder()
                ->select('COUNT(q.id)')
                ->from(ModerationQueue::class, 'q')
                ->where('q.assignedTo = :moderator')
                ->andWhere('q.status = :status')
                ->setParameter('moderator', $moderator)
                ->setParameter('status', ModerationStatus::IN_REVIEW)
                ->getQuery()
                ->getSingleScalarResult();

            if ($count < $minCount) {
                $minCount = $count;
                $leastLoaded = $moderator;
            }
        }

        if (null !== $leastLoaded) {
            $entity->markInReview($leastLoaded);
        }
    }
}
