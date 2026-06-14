<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Enum\ModerationStatus;
use App\Entity\ModerationQueue;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\Event\LifecycleEventArgs;
use Symfony\Bridge\Doctrine\Attribute\AsDoctrineListener;

#[AsDoctrineListener(event: 'postPersist')]
final class ModerationQueueAutoAssignSubscriber
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(LifecycleEventArgs $args): void
    {
        $entity = $args->getObject();

        if (!$entity instanceof ModerationQueue) {
            return;
        }

        if ($entity->getStatus() !== ModerationStatus::PENDING || $entity->getAssignedTo() !== null) {
            return;
        }

        $moderators = $this->entityManager->createQueryBuilder()
            ->select('u')
            ->from(User::class, 'u')
            ->where('u.roles LIKE :role')
            ->setParameter('role', '%ROLE_MODERATOR%')
            ->getQuery()
            ->getResult();

        if ($moderators === []) {
            return;
        }

        $leastLoaded = null;
        $minCount    = PHP_INT_MAX;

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
                $minCount    = $count;
                $leastLoaded = $moderator;
            }
        }

        if ($leastLoaded !== null) {
            $entity->markInReview($leastLoaded);
            $this->entityManager->flush();
        }
    }
}
