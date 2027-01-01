<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\User;
use App\Repository\CitizenReportRepository;
use App\Repository\ModerationQueueRepository;
use App\Repository\UserRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final readonly class AdminController
{
    public function __construct(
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
        ], Response::HTTP_OK, ['Cache-Control' => 'private, no-store']);
    }

    public function listUsers(Request $request, #[CurrentUser] ?User $user): JsonResponse
    {
        $query = $request->query->all();
        foreach (['page', 'limit'] as $name) {
            if (isset($query[$name]) && !is_string($query[$name])) {
                return new JsonResponse(['error' => 'Invalid pagination'], Response::HTTP_BAD_REQUEST, ['Cache-Control' => 'private, no-store']);
            }
        }

        $page = filter_var($request->query->get('page', '1'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $requestedLimit = filter_var($request->query->get('limit', '20'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (false === $page || false === $requestedLimit) {
            return new JsonResponse(['error' => 'Invalid pagination'], Response::HTTP_BAD_REQUEST, ['Cache-Control' => 'private, no-store']);
        }
        $limit = min($requestedLimit, 100);

        $qb = $this->userRepository->createQueryBuilder('u');
        $total = (int) (clone $qb)->select('COUNT(u.id)')->getQuery()->getSingleScalarResult();
        $totalPages = intdiv($total, $limit) + (0 === $total % $limit ? 0 : 1);

        // A page outside the result set is empty; never calculate an unbounded offset.
        $users = $page > $totalPages ? [] : $qb->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->orderBy('u.createdAt', 'DESC')
            ->addOrderBy('u.id', 'ASC')
            ->getQuery()
            ->getResult();

        $items = array_map(static fn (User $u) => [
            'id' => $u->getId()->toRfc4122(),
            'email' => $u->getEmail(),
            'roles' => $u->getRoles(),
            'reputationScore' => $u->getReputationScore(),
            'reputationActive' => false,
            'totalReports' => $u->getTotalReports(),
            'createdAt' => $u->getCreatedAt()->format('c'),
        ], $users);

        return new JsonResponse([
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'totalPages' => $totalPages,
        ], Response::HTTP_OK, ['Cache-Control' => 'private, no-store']);
    }
}
