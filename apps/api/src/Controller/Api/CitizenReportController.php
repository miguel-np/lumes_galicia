<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\CreateReportDto;
use App\Entity\CitizenReport;
use App\Message\Command\ScoreReportCommand;
use App\Service\Anonymization\AnonymizationServiceInterface;
use App\Service\Geocoding\GeocodingServiceInterface;
use App\Service\Reputation\ReputationServiceInterface;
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
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class CitizenReportController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ValidatorInterface $validator,
        private readonly MessageBusInterface $bus,
        private readonly ExifValidationService $exifValidationService,
        private readonly PerceptualHashService $perceptualHashService,
        private readonly ResolutionValidationService $resolutionValidationService,
        private readonly ReputationServiceInterface $reputationService,
        private readonly RateLimiterFactory $anonymousReportLimiter,
        private readonly RateLimiterFactory $authenticatedReportLimiter,
        private readonly S3StorageServiceInterface $storageService,
        private readonly AnonymizationServiceInterface $anonymizationService,
        private readonly GeocodingServiceInterface $geocodingService,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function submit(Request $request): JsonResponse
    {
        $hasAuth = $request->headers->has('Authorization');
        $limiter = $hasAuth
            ? $this->authenticatedReportLimiter->create($request->getClientIp())
            : $this->anonymousReportLimiter->create($request->getClientIp());
        $limit = $limiter->consume();

        if (!$limit->isAccepted()) {
            return new JsonResponse(
                ['error' => 'Too many reports', 'retry_after' => $limit->getRetryAfter()->getTimestamp()],
                Response::HTTP_TOO_MANY_REQUESTS,
                ['Retry-After' => $limit->getRetryAfter()->getTimestamp(), 'X-RateLimit-RetryAfter' => $limit->getRetryAfter()->getTimestamp()],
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
        if (!isset($data['phone_hash']) || !is_string($data['phone_hash']) || '' === trim($data['phone_hash'])) {
            return new JsonResponse(['error' => 'Phone hash is required'], Response::HTTP_BAD_REQUEST);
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
        $report->setReporterPhoneHash(hash('sha256', $dto->phoneHash));
        $report->setReportedLatitude($dto->latitude);
        $report->setReportedLongitude($dto->longitude);
        $report->setSeverityLevel($severityEnum);

        if (null !== $dto->description) {
            $report->setReportDescription($dto->description);
        }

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

                $anonymizedS3Key = $this->storageService->storeAnonymized($anonymizedResult['anonymizedBytes']);
                $report->setPublishedPhotoUrl($this->storageService->getPublicUrl($anonymizedS3Key));
                $report->setPhotoUrl($this->storageService->getTemporaryUrl($originalS3Key));
            } catch (\Throwable $e) {
                $this->logger?->warning('Image processing from base64 failed: {message}', [
                    'message' => $e->getMessage(),
                ]);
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
            $errors = [];

            foreach ($violations as $violation) {
                $errors[] = [
                    'property' => $violation->getPropertyPath(),
                    'message' => $violation->getMessage(),
                ];
            }

            return new JsonResponse(['error' => 'Validation failed', 'violations' => $errors], Response::HTTP_BAD_REQUEST);
        }

        $this->entityManager->persist($report);
        $this->entityManager->flush();

        $this->bus->dispatch(new ScoreReportCommand($report->getId()));

        $this->logger?->info('CitizenReportController: report submitted', [
            'report_id' => $report->getId()->toRfc4122(),
        ]);

        return new JsonResponse([
            'id' => $report->getId()->toRfc4122(),
            'status' => $report->getValidationStatus()->value,
            'created_at' => $report->getCreatedAt()->format('c'),
        ], Response::HTTP_CREATED);
    }

    public function status(string $id): JsonResponse
    {
        $uuid = Uuid::fromString($id);
        $report = $this->entityManager->getRepository(CitizenReport::class)->find($uuid);

        if (!$report instanceof CitizenReport) {
            throw new NotFoundHttpException('Report not found');
        }

        $geo = $this->geocodingService->resolve(
            $report->getReportedLatitude(),
            $report->getReportedLongitude(),
        );

        return new JsonResponse([
            'id' => $report->getId()->toRfc4122(),
            'status' => $report->getValidationStatus()->value,
            'severity' => $report->getSeverityLevel()->value,
            'scores' => [
                'technical' => $report->getTechnicalScore(),
                'ai' => $report->getAiScore(),
                'combined' => $report->getCombinedScore(),
            ],
            'ai_labels' => $report->getAiLabels(),
            'municipality' => $geo['municipality'],
            'province' => $geo['province'],
            'created_at' => $report->getCreatedAt()->format('c'),
            'updated_at' => $report->getUpdatedAt()->format('c'),
        ]);
    }
}
