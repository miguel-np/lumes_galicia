<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\ReviewDto;
use App\Entity\Enum\ValidationStatus;
use App\Entity\ModerationQueue;
use App\Entity\User;
use App\Repository\ModerationQueueRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;
use Doctrine\ORM\LockMode;
use Symfony\Component\Validator\Validator\ValidatorInterface;

use function count;
use function is_array;
use function in_array;
use Throwable;

class ModerationController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ModerationQueueRepository $moderationQueueRepository,
        private readonly ValidatorInterface $validator,
        private readonly RateLimiterFactory $moderatorActionsLimiter,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function queue(#[CurrentUser] ?User $user, Request $request): JsonResponse
    {
        if ($user === null) {
            return new JsonResponse(['error' => 'Authentication required'], Response::HTTP_UNAUTHORIZED);
        }

        $status = $request->query->get('status', 'pending');
        $limit  = min((int)$request->query->get('limit', '20'), 100);

        $queueItems = match ($status) {
            'pending'   => $this->moderationQueueRepository->findPendingByPriority($limit),
            'in_review' => $this->moderationQueueRepository->findAssignedToUser($user->getId()),
            default     => $this->moderationQueueRepository->findPendingByPriority($limit),
        };

        $items = array_map(static function (ModerationQueue $item) {
            $report = $item->getReport();

            return [
                'id'              => $item->getId()->toRfc4122(),
                'report_id'       => $report->getId()->toRfc4122(),
                'status'          => $item->getStatus()->value,
                'priority'        => $item->getPriority(),
                'severity'        => $report->getSeverityLevel()->value,
                'photo_url'       => $report->getPhotoUrl(),
                'description'     => $report->getReportDescription(),
                'latitude'        => $report->getReportedLatitude(),
                'longitude'       => $report->getReportedLongitude(),
                'ai_score'        => $report->getAiScore(),
                'technical_score' => $report->getTechnicalScore(),
                'assigned_to'     => $item->getAssignedTo()?->getEmail(),
                'created_at'      => $item->getCreatedAt()->format('c'),
            ];
        }, $queueItems);

        $counts = $this->moderationQueueRepository->countByStatus();

        return new JsonResponse([
            'items'  => $items,
            'counts' => $counts,
            'total'  => count($items),
        ]);
    }

    public function queueItem(#[CurrentUser] ?User $user, string $id): JsonResponse
    {
        if ($user === null) {
            return new JsonResponse(['error' => 'Authentication required'], Response::HTTP_UNAUTHORIZED);
        }

        $uuid = Uuid::fromString($id);
        $item = $this->moderationQueueRepository->find($uuid);

        if ($item === null) {
            throw new NotFoundHttpException('Queue item not found');
        }

        $isAdmin = in_array('ROLE_ADMIN', $user->getRoles(), true);
        if (!$isAdmin && ($item->getAssignedTo() === null || !$item->getAssignedTo()->getId()->equals($user->getId()))) {
            throw new AccessDeniedHttpException('This moderation item is assigned to another moderator');
        }

        $report = $item->getReport();

        return new JsonResponse([
            'id'        => $item->getId()->toRfc4122(),
            'report_id' => $report->getId()->toRfc4122(),
            'status'    => $item->getStatus()->value,
            'priority'  => $item->getPriority(),
            'report'    => [
                'severity'        => $report->getSeverityLevel()->value,
                'photo_url'       => $report->getPhotoUrl(),
                'description'     => $report->getReportDescription(),
                'latitude'        => $report->getReportedLatitude(),
                'longitude'       => $report->getReportedLongitude(),
                'exif_latitude'   => $report->getExifLatitude(),
                'exif_longitude'  => $report->getExifLongitude(),
                'exif_timestamp'  => $report->getExifTimestamp()?->format('c'),
                'device_info'     => $report->getDeviceInfo(),
                'ai_score'        => $report->getAiScore(),
                'technical_score' => $report->getTechnicalScore(),
                'ai_labels'       => $report->getAiLabels(),
            ],
            'review_notes' => $item->getReviewNotes(),
            'assigned_to'  => $item->getAssignedTo()?->getEmail(),
            'created_at'   => $item->getCreatedAt()->format('c'),
            'updated_at'   => $item->getUpdatedAt()->format('c'),
            'reviewed_at'  => $item->getReviewedAt()?->format('c'),
        ]);
    }

    public function review(#[CurrentUser] ?User $user, string $id, Request $request): JsonResponse
    {
        if ($user === null) {
            return new JsonResponse(['error' => 'Authentication required'], Response::HTTP_UNAUTHORIZED);
        }

        $limiter = $this->moderatorActionsLimiter->create($user->getUserIdentifier());
        $limit = $limiter->consume();

        if (!$limit->isAccepted()) {
            return new JsonResponse(
                ['error' => 'Too many moderation actions', 'retry_after' => $limit->getRetryAfter()->getTimestamp()],
                Response::HTTP_TOO_MANY_REQUESTS
            );
        }

        $uuid = Uuid::fromString($id);
        $data = json_decode($request->getContent(), true);

        if (!is_array($data)) {
            throw new BadRequestHttpException('Invalid JSON body');
        }

        $dto = ReviewDto::fromRequest($data);
        $violations = $this->validator->validate($dto);

        if (count($violations) > 0) {
            $errors = [];
            foreach ($violations as $violation) {
                $errors[] = [
                    'property' => $violation->getPropertyPath(),
                    'message' => $violation->getMessage(),
                ];
            }

            return new JsonResponse(['error' => 'Validation failed', 'violations' => $errors], Response::HTTP_BAD_REQUEST);
        }

        if ($dto->isReject() && !$dto->hasNotes()) {
            throw new BadRequestHttpException('Notes are required when rejecting');
        }

        $this->entityManager->beginTransaction();

        try {
            $item = $this->moderationQueueRepository->find($uuid, LockMode::PESSIMISTIC_WRITE);

            if ($item === null) {
                throw new NotFoundHttpException('Queue item not found');
            }

            $isAdmin = in_array('ROLE_ADMIN', $user->getRoles(), true);
            $assignedTo = $item->getAssignedTo();

            if (!$isAdmin && ($assignedTo === null || !$assignedTo->getId()->equals($user->getId()))) {
                throw new AccessDeniedHttpException('This moderation item is assigned to another moderator');
            }

            if (in_array($item->getStatus()->value, ['approved', 'rejected'], true)) {
                throw new ConflictHttpException('Moderation item has already been reviewed');
            }

            if (!$isAdmin && $item->getStatus()->value !== 'in_review') {
                throw new ConflictHttpException('Moderation item is not assigned for review');
            }

            $report = $item->getReport();

            if ($dto->isReject()) {
                $item->reject($dto->notes);
                $report->setValidationStatus(ValidationStatus::REJECTED);
            } else {
                $item->approve($dto->notes);
                $report->setValidationStatus(ValidationStatus::VALIDATED);
                $report->setPublishedAt(new DateTimeImmutable());
            }

            $report->setModerator($user);
            $report->setModerationNotes($dto->notes);
            $report->setUpdatedAt(new DateTimeImmutable());

            $this->entityManager->persist($item);
            $this->entityManager->persist($report);
            $this->entityManager->flush();
            $this->entityManager->commit();
        } catch (Throwable $e) {
            if ($this->entityManager->getConnection()->isTransactionActive()) {
                $this->entityManager->rollback();
            }

            throw $e;
        }

        $this->logger?->info('ModerationController: report {action}d by {moderator}', [
            'action' => $dto->action,
            'moderator' => $user->getUserIdentifier(),
            'report_id' => $report->getId()->toRfc4122(),
        ]);

        return new JsonResponse([
            'id' => $item->getId()->toRfc4122(),
            'report_id' => $report->getId()->toRfc4122(),
            'status' => $item->getStatus()->value,
            'action' => $dto->action,
            'reviewed_at' => $item->getReviewedAt()?->format('c'),
        ]);
    }
}
