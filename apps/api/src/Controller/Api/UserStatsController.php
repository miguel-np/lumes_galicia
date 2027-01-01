<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\UserStatsDto;
use App\Entity\User;
use App\Repository\UserReputationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;

final readonly class UserStatsController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserReputationRepository $reputationRepository,
    ) {
    }

    public function stats(#[CurrentUser] ?User $user, string $id): JsonResponse
    {
        if (null === $user) {
            return new JsonResponse(['error' => 'Autenticación requerida'], Response::HTTP_UNAUTHORIZED);
        }

        if (!Uuid::isValid($id)) {
            throw new NotFoundHttpException('Usuario no encontrado');
        }
        $uuid = Uuid::fromString($id);
        if (!$user->getId()->equals($uuid) && !$user->hasRole('ROLE_ADMIN')) {
            throw new NotFoundHttpException('Usuario no encontrado');
        }
        $targetUser = $this->entityManager->getRepository(User::class)->find($uuid);

        if (null === $targetUser) {
            throw new NotFoundHttpException('Usuario no encontrado');
        }

        $reputation = $this->reputationRepository->findOneBy(['user' => $targetUser]);
        $dto = UserStatsDto::fromEntities($targetUser, $reputation);

        return new JsonResponse($dto->toArray());
    }
}
