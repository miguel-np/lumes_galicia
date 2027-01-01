<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\CitizenReport;
use App\Entity\Enum\SeverityLevel;
use App\Entity\Enum\ValidationStatus;
use App\Repository\CitizenReportRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;

final readonly class PublicIncidentController
{
    private const SEVERITY_TO_FRONTEND = [
        'low' => 'bajo',
        'medium' => 'moderado',
        'high' => 'alto',
        'critical' => 'critico',
    ];

    private const STATUS_TO_FRONTEND = [
        'pending' => 'pendiente',
        'validated' => 'verificado',
        'rejected' => 'rechazado',
    ];

    private const FRONTEND_SEVERITY_MAP = [
        'bajo' => SeverityLevel::LOW,
        'moderado' => SeverityLevel::MEDIUM,
        'alto' => SeverityLevel::HIGH,
        'extremo' => SeverityLevel::CRITICAL,
        'critico' => SeverityLevel::CRITICAL,
    ];

    private const SORT_FIELD_MAP = [
        'created_at' => 'r.createdAt',
        'updated_at' => 'r.updatedAt',
        'severityLevel' => 'r.severityLevel',
        'createdAt' => 'r.createdAt',
        'updatedAt' => 'r.updatedAt',
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private RateLimiterFactory $apiGlobalLimiter,
    ) {
    }

    public function statistics(Request $request): JsonResponse
    {
        $limit = $this->apiGlobalLimiter->create($request->getClientIp())->consume();
        if (!$limit->isAccepted()) {
            return new JsonResponse(['error' => 'Demasiadas solicitudes', 'retry_after' => $limit->getRetryAfter()->getTimestamp()], Response::HTTP_TOO_MANY_REQUESTS);
        }
        $end = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $start = $end->modify('-24 hours');
        /** @var CitizenReportRepository $repository */
        $repository = $this->entityManager->getRepository(CitizenReport::class);
        $counts = $repository->countPublishedBySeverity($start, $end);

        return new JsonResponse([
            'metric' => 'published_reports',
            'window_hours' => 24,
            'window_start' => $start->format(\DATE_ATOM),
            'window_end' => $end->format(\DATE_ATOM),
            'total' => array_sum($counts),
            'by_severity' => $counts,
        ], headers: ['Cache-Control' => 'no-store']);
    }

    public function list(Request $request): JsonResponse
    {
        $limiter = $this->apiGlobalLimiter->create($request->getClientIp());
        $limit = $limiter->consume();
        if (!$limit->isAccepted()) {
            return new JsonResponse(
                ['error' => 'Demasiadas solicitudes', 'retry_after' => $limit->getRetryAfter()->getTimestamp()],
                Response::HTTP_TOO_MANY_REQUESTS,
            );
        }

        $page = max(1, (int) $request->query->get('page', '1'));
        $limit = min(max(1, (int) $request->query->get('limit', '20')), 100);
        $severity = $request->query->get('severity');
        $status = $request->query->get('status');
        $municipality = $request->query->get('municipality');
        $province = $request->query->get('province');
        $startDate = $request->query->get('startDate');
        $endDate = $request->query->get('endDate');
        $sortBy = $request->query->get('sortBy', 'created_at');
        $sortOrder = $request->query->get('sortOrder', 'desc');

        $qb = $this->entityManager->getRepository(CitizenReport::class)->createQueryBuilder('r');

        if (null !== $status && '' !== $status && 'verificado' !== $status) {
            return new JsonResponse(['error' => 'Only published reports are available publicly'], Response::HTTP_BAD_REQUEST);
        }
        $qb->andWhere('r.validationStatus = :status')
            ->setParameter('status', ValidationStatus::VALIDATED);

        if (null !== $severity && '' !== $severity) {
            $severityEnum = self::FRONTEND_SEVERITY_MAP[$severity] ?? null;
            if (null !== $severityEnum) {
                $qb->andWhere('r.severityLevel = :severity')
                   ->setParameter('severity', $severityEnum);
            }
        }

        if (null !== $municipality && '' !== $municipality) {
            $qb->andWhere('r.resolvedMunicipality = :municipality')->setParameter('municipality', $municipality);
        }
        if (null !== $province && '' !== $province) {
            $qb->andWhere('r.resolvedProvince = :province')->setParameter('province', $province);
        }

        if (null !== $startDate && '' !== $startDate) {
            $qb->andWhere('r.createdAt >= :startDate')
               ->setParameter('startDate', new \DateTimeImmutable($startDate));
        }

        if (null !== $endDate && '' !== $endDate) {
            $qb->andWhere('r.createdAt <= :endDate')
               ->setParameter('endDate', new \DateTimeImmutable($endDate));
        }

        $sortField = self::SORT_FIELD_MAP[$sortBy] ?? 'r.createdAt';
        $sortDir = 'asc' === $sortOrder ? 'ASC' : 'DESC';
        $qb->orderBy($sortField, $sortDir);

        $total = (int) (clone $qb)->resetDQLPart('orderBy')->select('COUNT(r.id)')->getQuery()->getSingleScalarResult();

        $qb->setFirstResult(($page - 1) * $limit)
           ->setMaxResults($limit);

        /** @var CitizenReport[] $reports */
        $reports = $qb->getQuery()->getResult();

        $items = [];
        foreach ($reports as $report) {
            $geo = $report->getResolvedLocation();

            $items[] = [
                'id' => $report->getId()->toRfc4122(),
                'latitude' => $report->getReportedLatitude(),
                'longitude' => $report->getReportedLongitude(),
                'severity' => self::SEVERITY_TO_FRONTEND[$report->getSeverityLevel()->value],
                'status' => self::STATUS_TO_FRONTEND[$report->getValidationStatus()->value],
                'description' => $report->getReportDescription() ?? '',
                'photoUrl' => $report->getPublishedPhotoUrl(),
                'thumbnailUrl' => null,
                'municipality' => $geo['municipality'],
                'province' => $geo['province'],
                'locationSource' => $geo['source_version'],
                'createdAt' => $report->getCreatedAt()->format('c'),
                'updatedAt' => $report->getUpdatedAt()->format('c'),
                'addressDescription' => null,
                'reporterName' => null,
            ];
        }

        return new JsonResponse([
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'totalPages' => (int) ceil($total / $limit),
        ]);
    }
}
