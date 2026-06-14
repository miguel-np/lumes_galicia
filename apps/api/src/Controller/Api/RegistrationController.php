<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\RegisterUserDto;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\Notification\EmailServiceInterface;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Validator\Validator\ValidatorInterface;

use function count;
use function is_array;

final readonly class RegistrationController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $passwordHasher,
        private UserRepository $userRepository,
        private ValidatorInterface $validator,
        private RateLimiterFactory $anonymousReportLimiter,
        private EmailServiceInterface $emailService,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function register(Request $request): JsonResponse
    {
        $limiter = $this->anonymousReportLimiter->create($request->getClientIp());
        $limit = $limiter->consume();

        if (!$limit->isAccepted()) {
            return new JsonResponse(
                ['error' => 'Demasiadas solicitudes. Inténtalo más tarde.'],
                Response::HTTP_TOO_MANY_REQUESTS
            );
        }

        $data = json_decode($request->getContent(), true);

        if (!is_array($data)) {
            return new JsonResponse(['error' => 'Cuerpo JSON no válido'], Response::HTTP_BAD_REQUEST);
        }

        $dto = RegisterUserDto::fromRequest($data);

        $violations = $this->validator->validate($dto);

        if (count($violations) > 0) {
            $errors = [];
            foreach ($violations as $violation) {
                $errors[] = [
                    'property' => $violation->getPropertyPath(),
                    'message' => $violation->getMessage(),
                ];
            }

            return new JsonResponse(['error' => 'Error de validación', 'violations' => $errors], Response::HTTP_BAD_REQUEST);
        }

        $existingUser = $this->userRepository->findOneByEmail($dto->email);

        if ($existingUser !== null) {
            return new JsonResponse(['error' => 'Este email ya está registrado'], Response::HTTP_CONFLICT);
        }

        $user = new User();
        $user->setEmail($dto->email);
        $user->setPassword($this->passwordHasher->hashPassword($user, $dto->password));
        $user->setRoles(['ROLE_USER']);

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $this->emailService->sendRegistrationConfirmation($user->getEmail(), $user->getId()->toRfc4122());

        $this->logger?->info('RegistrationController: user registered', [
            'userId' => $user->getId()->toRfc4122(),
        ]);

        return new JsonResponse([
            'id' => $user->getId()->toRfc4122(),
            'email' => $user->getEmail(),
            'message' => 'Usuario registrado correctamente',
        ], Response::HTTP_CREATED);
    }
}
