<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\ReviewDto;
use App\Entity\AuditEvent;
use App\Entity\Enum\ModerationStatus;
use App\Entity\Enum\ValidationStatus;
use App\Entity\ModerationQueue;
use App\Entity\User;
use App\Event\ReportModeratedEvent;
use App\Repository\ModerationQueueRepository;
use App\Repository\PostPublicationCheckStore;
use App\Security\Voter\ModerationQueueVoter;
use App\Service\Storage\S3StorageServiceInterface;
use App\Service\Validation\ImageSimilarityAssessment;
use App\Service\Validation\ResolutionValidationServiceInterface;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class ModerationController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ModerationQueueRepository $moderationQueueRepository,
        private readonly ValidatorInterface $validator,
        private readonly RateLimiterFactory $moderatorActionsLimiter,
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly S3StorageServiceInterface $storage,
        private readonly ResolutionValidationServiceInterface $resolutionValidator,
        private readonly ImageSimilarityAssessment $similarityAssessment,
        private readonly EventDispatcherInterface $events,
        private readonly PostPublicationCheckStore $postPublicationChecks,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function queue(#[CurrentUser] ?User $user, Request $request): JsonResponse
    {
        if (null === $user) {
            return new JsonResponse(['error' => 'Authentication required'], Response::HTTP_UNAUTHORIZED);
        }

        $status = $request->query->getString('status', 'pending');
        $supervision = 'supervision' === $status;
        if ($supervision && !$user->hasRole('ROLE_ADMIN')) {
            return new JsonResponse(['error' => 'Forbidden'], Response::HTTP_FORBIDDEN);
        }
        if (!in_array($status, ['active', 'pending', 'in_review', 'approved', 'rejected', 'supervision'], true)) {
            return new JsonResponse(['error' => 'Invalid moderation status'], Response::HTTP_BAD_REQUEST);
        }
        $limit = max(1, min($request->query->getInt('limit', 20), 100));
        $queueItems = $this->moderationQueueRepository->findAccessibleForModerator($user->getId(), $status, $limit, $supervision);
        $items = array_map(fn (ModerationQueue $item): array => $this->summary($item), $queueItems);

        return new JsonResponse([
            'items' => $items,
            'counts' => $this->moderationQueueRepository->countByStatus(),
            'total' => \count($items),
        ], headers: ['Cache-Control' => 'private, no-store']);
    }

    /** @return array<string,mixed> */
    private function summary(ModerationQueue $item): array
    {
        $report = $item->getReport();
        $own = $this->authorization->isGranted(ModerationQueueVoter::VIEW, $item);
        $summary = [
            'id' => $item->getId()->toRfc4122(),
            'status' => $item->getStatus()->value,
            'priority' => $item->getPriority(),
            'severity' => $report->getSeverityLevel()->value,
            'created_at' => $item->getCreatedAt()->format('c'),
            'can_claim' => $this->authorization->isGranted(ModerationQueueVoter::ASSIGN, $item),
            'can_view' => $own,
            'can_review' => $own && $this->isActive($item),
            'can_override' => !$own && $this->authorization->isGranted(ModerationQueueVoter::OVERRIDE, $item),
        ];
        if ($own) {
            $summary += [
                'report_id' => $report->getId()->toRfc4122(),
                'has_photo' => null !== $report->getPhotoS3Key(),
                'description' => $report->getReportDescription(),
                'latitude' => $report->getReportedLatitude(),
                'longitude' => $report->getReportedLongitude(),
                'ai_score' => $report->getAiScore(),
                'technical_score' => $report->getTechnicalScore(),
            ];
        }

        return $summary;
    }

    public function queueItem(#[CurrentUser] ?User $user, string $id, Request $request): JsonResponse
    {
        if (null === $user) {
            return new JsonResponse(['error' => 'Authentication required'], Response::HTTP_UNAUTHORIZED);
        }
        $item = $this->find($id);
        $override = $this->checkView($item, $request);
        if ($override) {
            $this->recordAudit('moderation.view_override', $item, $user);
            $this->entityManager->flush();
        }
        $report = $item->getReport();

        return new JsonResponse([
            'id' => $item->getId()->toRfc4122(),
            'report_id' => $report->getId()->toRfc4122(),
            'status' => $item->getStatus()->value,
            'priority' => $item->getPriority(),
            'report' => [
                'severity' => $report->getSeverityLevel()->value,
                'has_photo' => null !== $report->getPhotoS3Key(),
                'description' => $report->getReportDescription(),
                'latitude' => $report->getReportedLatitude(),
                'longitude' => $report->getReportedLongitude(),
                'exif_latitude' => $report->getExifLatitude(),
                'exif_longitude' => $report->getExifLongitude(),
                'exif_timestamp' => $report->getExifTimestamp()?->format('c'),
                'device_info' => $report->getDeviceInfo(),
                'ai_score' => $report->getAiScore(),
                'technical_score' => $report->getTechnicalScore(),
                'ai_labels' => $report->getAiLabels(),
            ],
            'similarity_assessment' => $this->similarityAssessment->assess($report),
            'post_publication_check' => $this->postPublicationChecks->forCurrentPublication($report),
            'review_notes' => $item->getReviewNotes(),
            'created_at' => $item->getCreatedAt()->format('c'),
            'updated_at' => $item->getUpdatedAt()->format('c'),
            'reviewed_at' => $item->getReviewedAt()?->format('c'),
            'can_review' => $this->isActive($item),
            'override' => $override,
        ], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function photo(#[CurrentUser] ?User $user, string $id, Request $request): Response
    {
        if (null === $user) {
            return new JsonResponse(['error' => 'Authentication required'], Response::HTTP_UNAUTHORIZED);
        }
        $item = $this->find($id);
        $override = $this->checkView($item, $request);
        $key = $item->getReport()->getPhotoS3Key();
        if (null === $key) {
            throw new NotFoundHttpException('Photo not found');
        }

        try {
            $bytes = $this->storage->readOriginal($key);
        } catch (\InvalidArgumentException) {
            throw new NotFoundHttpException('Photo not found');
        } catch (\Throwable) {
            $this->logger?->warning('Moderator photo storage unavailable');

            return new JsonResponse(['error' => 'Photo temporarily unavailable'], Response::HTTP_SERVICE_UNAVAILABLE);
        }
        $metadata = @getimagesizefromstring($bytes);
        if (false === $metadata || !$this->resolutionValidator->validate($bytes)->isValid) {
            return new JsonResponse(['error' => 'Photo unavailable or invalid'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ($override) {
            $this->recordAudit('moderation.photo_override', $item, $user);
            $this->entityManager->flush();
        }

        return new Response($bytes, Response::HTTP_OK, [
            'Content-Type' => $metadata['mime'],
            'Content-Length' => (string) \strlen($bytes),
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function claim(#[CurrentUser] ?User $user, string $id): JsonResponse
    {
        if (null === $user) {
            return new JsonResponse(['error' => 'Authentication required'], Response::HTTP_UNAUTHORIZED);
        }
        if (null !== $response = $this->consumeAction($user)) {
            return $response;
        }

        return $this->entityManager->wrapInTransaction(function () use ($user, $id): JsonResponse {
            $item = $this->find($id, true);
            if (!$this->authorization->isGranted(ModerationQueueVoter::ASSIGN, $item)) {
                return new JsonResponse(['error' => 'Queue item is no longer available'], Response::HTTP_CONFLICT);
            }
            $item->markInReview($user);
            $this->recordAudit('moderation.claim', $item, $user);

            return new JsonResponse(['id' => $item->getId()->toRfc4122(), 'status' => $item->getStatus()->value]);
        });
    }

    public function review(#[CurrentUser] ?User $user, string $id, Request $request): JsonResponse
    {
        if (null === $user) {
            return new JsonResponse(['error' => 'Authentication required'], Response::HTTP_UNAUTHORIZED);
        }
        if (null !== $response = $this->consumeAction($user)) {
            return $response;
        }

        $content = $request->getContent();
        if (\strlen($content) > 32768) {
            return new JsonResponse(['error' => 'Review payload too large'], Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }
        $data = json_decode($content, true);
        if (!\is_array($data)) {
            return new JsonResponse(['error' => 'Invalid JSON body'], Response::HTTP_BAD_REQUEST);
        }
        if (isset($data['override']) && !\is_bool($data['override'])) {
            return new JsonResponse(['error' => 'Invalid override flag'], Response::HTTP_BAD_REQUEST);
        }
        if ((isset($data['action']) && !\is_string($data['action']))
            || (isset($data['notes']) && !\is_string($data['notes']))
            || (isset($data['public_description']) && !\is_string($data['public_description']))
            || (isset($data['public_description_reviewed']) && !\is_bool($data['public_description_reviewed']))) {
            return new JsonResponse(['error' => 'Invalid review data'], Response::HTTP_BAD_REQUEST);
        }
        $dto = ReviewDto::fromRequest($data);
        if ($dto->hasPublicDescription() && ($dto->isReject() || !$dto->publicDescriptionReviewed)) {
            return new JsonResponse(['error' => 'Public description requires explicit review on approval'], Response::HTTP_BAD_REQUEST);
        }
        $violations = $this->validator->validate($dto);
        if (\count($violations) > 0) {
            $errors = [];
            foreach ($violations as $violation) {
                $errors[] = ['property' => $violation->getPropertyPath(), 'message' => $violation->getMessage()];
            }

            return new JsonResponse(['error' => 'Validation failed', 'violations' => $errors], Response::HTTP_BAD_REQUEST);
        }

        try {
            return $this->entityManager->wrapInTransaction(function () use ($user, $id, $dto, $data): JsonResponse {
                $item = $this->find($id, true);
                $attribute = $dto->isReject() ? ModerationQueueVoter::REJECT : ModerationQueueVoter::APPROVE;
                $own = $this->authorization->isGranted($attribute, $item);
                $override = !$own && true === ($data['override'] ?? false) && $this->authorization->isGranted(ModerationQueueVoter::OVERRIDE, $item);
                if (!$own && !$override) {
                    throw new NotFoundHttpException('Queue item not found');
                }
                if (!$this->isActive($item)) {
                    return new JsonResponse(['error' => 'Queue item has already been reviewed'], Response::HTTP_CONFLICT);
                }
                if ($override && !$dto->hasNotes()) {
                    return new JsonResponse(['error' => 'Notes are required for an administrator override'], Response::HTTP_BAD_REQUEST);
                }
                if ($dto->isReject() && !$dto->hasNotes()) {
                    return new JsonResponse(['error' => 'Notes are required when rejecting'], Response::HTTP_BAD_REQUEST);
                }
                $report = $item->getReport();
                if (!$dto->isReject()) {
                    $item->approve($dto->notes);
                    $report->setValidationStatus(ValidationStatus::VALIDATED);
                    $report->setPublishedAt(new \DateTimeImmutable());
                    $report->setPublicDescription($dto->publicDescription);
                } else {
                    $item->reject((string) $dto->notes);
                    $report->setValidationStatus(ValidationStatus::REJECTED);
                    $report->setPublishedAt(null);
                    $report->setPublicDescription(null);
                }
                $report->setModerator($user);
                $report->setModerationNotes($dto->notes);
                $report->setUpdatedAt(new \DateTimeImmutable());
                $this->recordAudit($override ? 'moderation.review_override' : 'moderation.review', $item, $user, $dto->action);
                $this->events->dispatch(new ReportModeratedEvent($report, $user, $dto->action));

                return new JsonResponse([
                    'id' => $item->getId()->toRfc4122(),
                    'report_id' => $report->getId()->toRfc4122(),
                    'status' => $item->getStatus()->value,
                    'action' => $dto->action,
                    'reviewed_at' => $item->getReviewedAt()?->format('c'),
                ]);
            });
        } catch (TransportException) {
            $this->logger?->error('Moderation review transport unavailable');

            return new JsonResponse(['error' => 'Review temporarily unavailable, please retry'], Response::HTTP_SERVICE_UNAVAILABLE);
        }
    }

    private function find(string $id, bool $lock = false): ModerationQueue
    {
        if (!Uuid::isValid($id)) {
            throw new NotFoundHttpException('Queue item not found');
        }
        $item = $lock
            ? $this->moderationQueueRepository->findForUpdate(Uuid::fromString($id))
            : $this->moderationQueueRepository->find(Uuid::fromString($id));
        if (!$item instanceof ModerationQueue) {
            throw new NotFoundHttpException('Queue item not found');
        }

        return $item;
    }

    private function checkView(ModerationQueue $item, Request $request): bool
    {
        if ($this->authorization->isGranted(ModerationQueueVoter::VIEW, $item)) {
            return false;
        }
        if ('1' === $request->query->getString('override') && $this->authorization->isGranted(ModerationQueueVoter::OVERRIDE, $item)) {
            return true;
        }

        throw new NotFoundHttpException('Queue item not found');
    }

    private function isActive(ModerationQueue $item): bool
    {
        return in_array($item->getStatus(), [ModerationStatus::PENDING, ModerationStatus::IN_REVIEW], true);
    }

    private function consumeAction(User $user): ?JsonResponse
    {
        $limit = $this->moderatorActionsLimiter->create($user->getUserIdentifier())->consume();
        if (!$limit->isAccepted()) {
            return new JsonResponse(['error' => 'Too many moderation actions', 'retry_after' => $limit->getRetryAfter()->getTimestamp()], Response::HTTP_TOO_MANY_REQUESTS);
        }

        return null;
    }

    private function recordAudit(string $type, ModerationQueue $item, User $actor, ?string $action = null): void
    {
        $event = (new AuditEvent())
            ->setSessionHash(hash('sha256', 'moderation:'.$actor->getId()->toRfc4122()))
            ->setEventType($type)
            ->setEventData([
                'queue_id' => $item->getId()->toRfc4122(),
                'report_id' => $item->getReport()->getId()->toRfc4122(),
                'actor_id' => $actor->getId()->toRfc4122(),
                'assigned_to_id' => $item->getAssignedTo()?->getId()->toRfc4122(),
                'action' => $action,
            ]);
        $this->entityManager->persist($event);
    }
}
