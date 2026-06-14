<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\User;
use App\Repository\CitizenReportRepository;
use App\Repository\ModerationQueueRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final readonly class AdminController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $userRepository,
        private CitizenReportRepository $reportRepository,
        private ModerationQueueRepository $moderationQueueRepository,
    ) {
    }

    public function dashboard(#[CurrentUser] ?User $user): JsonResponse
    {
        $userCount = $this->userRepository->count([]);
        $reportCount = $this->reportRepository->count([]);
        $counts = $this->moderationQueueRepository->countByStatus();

        return new JsonResponse([
            'total_users' => $userCount,
            'total_reports' => $reportCount,
            'pending_reviews' => $counts['pending'] ?? 0,
            'approved_reports' => $counts['approved'] ?? 0,
            'rejected_reports' => $counts['rejected'] ?? 0,
        ]);
    }

    public function listUsers(Request $request, #[CurrentUser] ?User $user): JsonResponse
    {
        $page = max(1, (int) $request->query->get('page', '1'));
        $limit = min((int) $request->query->get('limit', '20'), 100);

        $qb = $this->userRepository->createQueryBuilder('u');
        $total = (int) (clone $qb)->select('COUNT(u.id)')->getQuery()->getSingleScalarResult();

        $users = $qb->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->orderBy('u.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        $items = array_map(static fn (User $u) => [
            'id' => $u->getId()->toRfc4122(),
            'email' => $u->getEmail(),
            'roles' => $u->getRoles(),
            'reputationScore' => $u->getReputationScore(),
            'totalReports' => $u->getTotalReports(),
            'createdAt' => $u->getCreatedAt()->format('c'),
        ], $users);

        return new JsonResponse([
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'totalPages' => (int) ceil($total / $limit),
        ]);
    }
}
