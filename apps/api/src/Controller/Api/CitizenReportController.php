<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\CreateReportDto;
use App\Dto\ReportStatusDto;
use App\Entity\CitizenReport;
use App\Entity\Enum\ValidationStatus;
use App\Entity\User;
use App\Event\ReportSubmittedEvent;
use App\Service\Anonymization\AnonymizationServiceInterface;
use App\Service\Geocoding\GeocodingServiceInterface;
use App\Service\Storage\S3StorageServiceInterface;
use App\Service\Validation\ExifValidationService;
use App\Service\Validation\PerceptualHashService;
use App\Service\Validation\ResolutionValidationService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class CitizenReportController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ValidatorInterface $validator,
        private readonly EventDispatcherInterface $events,
        private readonly ExifValidationService $exifValidationService,
        private readonly PerceptualHashService $perceptualHashService,
        private readonly ResolutionValidationService $resolutionValidationService,
        private readonly RateLimiterFactory $anonymousReportLimiter,
        private readonly RateLimiterFactory $authenticatedReportLimiter,
        private readonly S3StorageServiceInterface $storageService,
        private readonly AnonymizationServiceInterface $anonymizationService,
        private readonly GeocodingServiceInterface $geocodingService,
        private readonly RateLimiterFactory $apiGlobalLimiter,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function submit(Request $request, #[CurrentUser] ?User $user): JsonResponse
    {
        $limiter = null !== $user
            ? $this->authenticatedReportLimiter->create($user->getId()->toRfc4122())
            : $this->anonymousReportLimiter->create($request->getClientIp());
        $limit = $limiter->consume();

        if (!$limit->isAccepted()) {
            return new JsonResponse(
                ['error' => 'Too many reports', 'retry_after' => $limit->getRetryAfter()->getTimestamp()],
                Response::HTTP_TOO_MANY_REQUESTS,
                ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time()), 'X-RateLimit-RetryAfter' => $limit->getRetryAfter()->getTimestamp()],
            );
        }

        $content = $request->getContent();
        $maxBase64Bytes = 4 * (int) ceil($this->resolutionValidationService->getMaxSizeBytes() / 3);
        if (strlen($content) > $maxBase64Bytes + 65536) {
            return new JsonResponse(['error' => 'Report payload too large'], Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }

        $data = json_decode($content, true);

        if (!\is_array($data)) {
            throw new BadRequestHttpException('Invalid JSON body');
        }

        if (!isset($data['latitude'], $data['longitude']) || !is_numeric($data['latitude']) || !is_numeric($data['longitude'])) {
            return new JsonResponse(['error' => 'Latitude and longitude are required'], Response::HTTP_BAD_REQUEST);
        }

        // Only directly uploaded images are accepted. Never fetch a client-supplied URL.
        if (array_key_exists('photo_url', $data) && null !== $data['photo_url']) {
            return new JsonResponse(['error' => 'Image does not meet quality requirements: upload image data instead of a URL'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (isset($data['photo_base64']) && (!is_string($data['photo_base64']) || strlen($data['photo_base64']) > $maxBase64Bytes)) {
            return new JsonResponse(['error' => 'Invalid or oversized image data'], Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }

        $dto = CreateReportDto::fromRequest($data);
        $violations = $this->validator->validate($dto);

        if (\count($violations) > 0) {
            $errors = [];

            foreach ($violations as $violation) {
                $errors[] = [
                    'property' => $violation->getPropertyPath(),
                    'message' => $violation->getMessage(),
                ];
            }

            return new JsonResponse(['error' => 'Validation failed', 'violations' => $errors], Response::HTTP_BAD_REQUEST);
        }

        $severityEnum = $dto->getSeverityEnum();

        $report = new CitizenReport();
        // Keep the historical non-null column compatible without retaining or
        // deriving anything from contact details. This is random per report,
        // not an identifier of the submitter; legacy phone_hash is ignored.
        $report->setReporterPhoneHash(bin2hex(random_bytes(32)));
        $report->setReportedLatitude($dto->latitude);
        $report->setReportedLongitude($dto->longitude);
        $report->setResolvedLocation($this->geocodingService->resolve($dto->latitude, $dto->longitude));
        $report->setSeverityLevel($severityEnum);

        if (null !== $dto->description) {
            $report->setReportDescription($dto->description);
        }

        $originalS3Key = null;
        $anonymizedS3Key = null;
        if (null !== $dto->photoBase64) {
            try {
                $imageBytes = base64_decode($dto->photoBase64, true);

                if (false === $imageBytes) {
                    return new JsonResponse(['error' => 'Invalid base64 image data'], Response::HTTP_BAD_REQUEST);
                }

                $resolutionResult = $this->resolutionValidationService->validate($imageBytes);

                if (!$resolutionResult->isValid) {
                    return new JsonResponse([
                        'error' => 'Image does not meet quality requirements',
                        'details' => $resolutionResult->getErrors(),
                    ], Response::HTTP_UNPROCESSABLE_ENTITY);
                }

                $perceptualHash = $this->perceptualHashService->generateFromBytes($imageBytes);

                if (null !== $perceptualHash) {
                    $report->setPerceptualHash($perceptualHash);
                }

                $anonymizedResult = $this->anonymizationService->process($imageBytes);

                $originalS3Key = $this->storageService->storeOriginal($imageBytes);
                $report->setPhotoS3Key($originalS3Key);

                if (true === $anonymizedResult['safe'] && false === $anonymizedResult['explicitContent'] && '' !== $anonymizedResult['anonymizedBytes']) {
                    $anonymizedS3Key = $this->storageService->storeAnonymized($anonymizedResult['anonymizedBytes']);
                    $report->setPublishedPhotoUrl($this->storageService->getPublicUrl($anonymizedS3Key));
                }
                // Never persist a private object URL. Workers use the trusted private key.
            } catch (\Throwable) {
                $this->logger?->warning('Report image processing or storage failed');

                $this->cleanupFailedUpload($originalS3Key, $anonymizedS3Key);

                return new JsonResponse(['error' => 'Image storage is temporarily unavailable; please retry'], Response::HTTP_SERVICE_UNAVAILABLE);
            }
        }

        if (!empty($dto->exifData)) {
            $exifResult = $this->exifValidationService->validate($dto->exifData, $dto->latitude, $dto->longitude);

            if (null !== $exifResult->exifLatitude) {
                $report->setExifLatitude($exifResult->exifLatitude);
            }

            if (null !== $exifResult->exifLongitude) {
                $report->setExifLongitude($exifResult->exifLongitude);
            }

            if (null !== $exifResult->exifTimestamp) {
                $report->setExifTimestamp($exifResult->exifTimestamp);
            }

            $report->setDeviceInfo($exifResult->deviceInfo);
            $report->setTechnicalScore($exifResult->confidence);
        }

        $violations = $this->validator->validate($report);

        if (\count($violations) > 0) {
            $this->cleanupFailedUpload($originalS3Key, $anonymizedS3Key);
            $errors = [];

            foreach ($violations as $violation) {
                $errors[] = [
                    'property' => $violation->getPropertyPath(),
                    'message' => $violation->getMessage(),
                ];
            }

            return new JsonResponse(['error' => 'Validation failed', 'violations' => $errors], Response::HTTP_BAD_REQUEST);
        }

        try {
            $this->entityManager->wrapInTransaction(function () use ($report): void {
                $this->entityManager->persist($report);
                $this->entityManager->flush();
                $this->events->dispatch(new ReportSubmittedEvent($report));
            });
        } catch (\Throwable) {
            $this->cleanupFailedUpload($originalS3Key, $anonymizedS3Key);
            $this->logger?->error('Report submission transaction failed');

            return new JsonResponse(['error' => 'Report temporarily unavailable; please retry'], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $this->logger?->info('CitizenReportController: report submitted', [
            'report_id' => $report->getId()->toRfc4122(),
        ]);

        return new JsonResponse([
            'id' => $report->getId()->toRfc4122(),
            'status' => $report->getValidationStatus()->value,
            'created_at' => $report->getCreatedAt()->format('c'),
        ], Response::HTTP_CREATED);
    }

    private function cleanupFailedUpload(?string $originalKey, ?string $anonymizedKey): void
    {
        try {
            if (null !== $originalKey) {
                $this->storageService->deleteOriginal($originalKey);
            }
        } catch (\Throwable) {
            $this->logger?->error('Report original image cleanup failed');
        }

        try {
            if (null !== $anonymizedKey) {
                $this->storageService->deleteAnonymized($anonymizedKey);
            }
        } catch (\Throwable) {
            $this->logger?->error('Report anonymized image cleanup failed');
        }
    }

    public function status(string $id, Request $request): JsonResponse
    {
        $headers = ['Cache-Control' => 'no-store'];
        $limit = $this->apiGlobalLimiter->create($request->getClientIp())->consume();
        if (!$limit->isAccepted()) {
            return new JsonResponse(['error' => 'Too many requests'], Response::HTTP_TOO_MANY_REQUESTS, $headers);
        }

        // A report UUID identifies an object; it is not proof of permission.
        // Match the public list and never disclose private states by direct ID.
        $report = Uuid::isValid($id)
            ? $this->entityManager->getRepository(CitizenReport::class)->findOneBy([
                'id' => Uuid::fromString($id),
                'validationStatus' => ValidationStatus::VALIDATED,
            ])
            : null;
        if (!$report instanceof CitizenReport) {
            return new JsonResponse(['error' => 'Report not found'], Response::HTTP_NOT_FOUND, $headers);
        }

        return new JsonResponse(ReportStatusDto::fromEntity($report)->toArray(), headers: $headers);
    }
}
