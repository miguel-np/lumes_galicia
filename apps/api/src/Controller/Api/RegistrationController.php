<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\RegisterUserDto;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\Notification\EmailServiceInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final readonly class RegistrationController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $passwordHasher,
        private UserRepository $userRepository,
        private ValidatorInterface $validator,
        private RateLimiterFactory $registrationLimiter,
        private EmailServiceInterface $emailService,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function register(Request $request): JsonResponse
    {
        try {
            $limit = $this->registrationLimiter->create($request->getClientIp())->consume();
        } catch (\Throwable) {
            $this->logger?->warning('Registration rate limiter unavailable');

            return new JsonResponse(['error' => 'Registro temporalmente no disponible'], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        if (!$limit->isAccepted()) {
            return new JsonResponse(
                ['error' => 'Demasiadas solicitudes. Inténtalo más tarde.'],
                Response::HTTP_TOO_MANY_REQUESTS,
                ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())],
            );
        }

        $content = $request->getContent();
        if (\strlen($content) > 32768) {
            return new JsonResponse(['error' => 'Solicitud demasiado grande'], Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }

        try {
            $data = json_decode($content, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return new JsonResponse(['error' => 'Cuerpo JSON no válido'], Response::HTTP_BAD_REQUEST);
        }

        if (!\is_array($data) || !is_string($data['email'] ?? null) || !is_string($data['password'] ?? null)) {
            return new JsonResponse(['error' => 'Cuerpo JSON no válido'], Response::HTTP_BAD_REQUEST);
        }

        if (\strlen($data['password']) > \Symfony\Component\PasswordHasher\PasswordHasherInterface::MAX_PASSWORD_LENGTH) {
            return new JsonResponse(['error' => 'Error de validación', 'violations' => [
                ['property' => 'password', 'message' => 'La contraseña es demasiado larga'],
            ]], Response::HTTP_BAD_REQUEST);
        }

        $dto = RegisterUserDto::fromRequest($data);

        $violations = $this->validator->validate($dto);

        if (\count($violations) > 0) {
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

        if (null !== $existingUser) {
            return new JsonResponse(['error' => 'Este email ya está registrado'], Response::HTTP_CONFLICT);
        }

        $user = new User();
        $user->setEmail($dto->email);
        $user->setPassword($this->passwordHasher->hashPassword($user, $dto->password));
        $user->setRoles(['ROLE_USER']);

        try {
            $this->entityManager->persist($user);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            // The unique index is authoritative if another request inserted
            // the same email between our lookup and flush.
            return new JsonResponse(['error' => 'Este email ya está registrado'], Response::HTTP_CONFLICT);
        }

        try {
            $this->emailService->sendRegistrationConfirmation($user->getEmail(), $user->getId()->toRfc4122());
        } catch (\Throwable) {
            // A notification outage must not turn a committed registration
            // into a misleading failure. Never log email or exception text.
            $this->logger?->warning('Registration notification unavailable');
        }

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
