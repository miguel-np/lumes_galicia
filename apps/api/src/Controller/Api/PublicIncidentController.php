<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\CitizenReport;
use App\Entity\Enum\SeverityLevel;
use App\Entity\Enum\ValidationStatus;
use App\Service\Geocoding\GeocodingServiceInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;

final readonly class PublicIncidentController
{
    private const SEVERITY_TO_FRONTEND = [
        'low'      => 'bajo',
        'medium'   => 'moderado',
        'high'     => 'alto',
        'critical' => 'critico',
    ];

    private const STATUS_TO_FRONTEND = [
        'pending'   => 'pendiente',
        'validated' => 'verificado',
        'rejected'  => 'rechazado',
    ];

    private const FRONTEND_SEVERITY_MAP = [
        'bajo'      => SeverityLevel::LOW,
        'moderado'  => SeverityLevel::MEDIUM,
        'alto'      => SeverityLevel::HIGH,
        'extremo'   => SeverityLevel::CRITICAL,
        'critico'   => SeverityLevel::CRITICAL,
    ];

    private const FRONTEND_STATUS_MAP = [
        'pendiente'  => ValidationStatus::PENDING,
        'verificado' => ValidationStatus::VALIDATED,
        'rechazado'  => ValidationStatus::REJECTED,
    ];

    private const SORT_FIELD_MAP = [
        'created_at'     => 'r.createdAt',
        'updated_at'     => 'r.updatedAt',
        'severityLevel'  => 'r.severityLevel',
        'createdAt'      => 'r.createdAt',
        'updatedAt'      => 'r.updatedAt',
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private GeocodingServiceInterface $geocodingService,
        private RateLimiterFactory $apiGlobalLimiter,
    ) {
    }

    public function list(Request $request): JsonResponse
    {
        $limiter = $this->apiGlobalLimiter->create($request->getClientIp());
        $limit = $limiter->consume();
        if (!$limit->isAccepted()) {
            return new JsonResponse(
                ['error' => 'Demasiadas solicitudes', 'retry_after' => $limit->getRetryAfter()->getTimestamp()],
                Response::HTTP_TOO_MANY_REQUESTS
            );
        }

        $page       = max(1, (int) $request->query->get('page', '1'));
        $limit      = min(max(1, (int) $request->query->get('limit', '20')), 100);
        $severity   = $request->query->get('severity');
        $status     = $request->query->get('status');
        $municipality = $request->query->get('municipality');
        $province   = $request->query->get('province');
        $startDate  = $request->query->get('startDate');
        $endDate    = $request->query->get('endDate');
        $sortBy     = $request->query->get('sortBy', 'created_at');
        $sortOrder  = $request->query->get('sortOrder', 'desc');

        $qb = $this->entityManager->getRepository(CitizenReport::class)->createQueryBuilder('r');

        if ($status !== null && $status !== '') {
            $statusEnum = self::FRONTEND_STATUS_MAP[$status] ?? null;
            if ($statusEnum !== null) {
                $qb->andWhere('r.validationStatus = :filterStatus')
                   ->setParameter('filterStatus', $statusEnum);
            }
        } else {
            $qb->andWhere('r.validationStatus = :status')
               ->setParameter('status', ValidationStatus::VALIDATED);
        }

        if ($severity !== null && $severity !== '') {
            $severityEnum = self::FRONTEND_SEVERITY_MAP[$severity] ?? null;
            if ($severityEnum !== null) {
                $qb->andWhere('r.severityLevel = :severity')
                   ->setParameter('severity', $severityEnum);
            }
        }

        if ($startDate !== null && $startDate !== '') {
            $qb->andWhere('r.createdAt >= :startDate')
               ->setParameter('startDate', new \DateTimeImmutable($startDate));
        }

        if ($endDate !== null && $endDate !== '') {
            $qb->andWhere('r.createdAt <= :endDate')
               ->setParameter('endDate', new \DateTimeImmutable($endDate));
        }

        $sortField = self::SORT_FIELD_MAP[$sortBy] ?? 'r.createdAt';
        $sortDir   = $sortOrder === 'asc' ? 'ASC' : 'DESC';
        $qb->orderBy($sortField, $sortDir);

        $total = (int) (clone $qb)->select('COUNT(r.id)')->getQuery()->getSingleScalarResult();

        $qb->setFirstResult(($page - 1) * $limit)
           ->setMaxResults($limit);

        /** @var CitizenReport[] $reports */
        $reports = $qb->getQuery()->getResult();

        $items = [];
        foreach ($reports as $report) {
            $geo = $this->geocodingService->resolve(
                $report->getReportedLatitude(),
                $report->getReportedLongitude()
            );

            $items[] = [
                'id'                => $report->getId()->toRfc4122(),
                'latitude'          => $report->getReportedLatitude(),
                'longitude'         => $report->getReportedLongitude(),
                'severity'          => self::SEVERITY_TO_FRONTEND[$report->getSeverityLevel()->value] ?? 'moderado',
                'status'            => self::STATUS_TO_FRONTEND[$report->getValidationStatus()->value] ?? 'pendiente',
                'description'       => $report->getReportDescription() ?? '',
                'photoUrl'          => $report->getPublishedPhotoUrl() ?? $report->getPhotoUrl(),
                'thumbnailUrl'      => null,
                'municipality'      => $geo['municipality'],
                'province'          => $geo['province'],
                'createdAt'         => $report->getCreatedAt()->format('c'),
                'updatedAt'         => $report->getUpdatedAt()->format('c'),
                'addressDescription' => null,
                'reporterName'      => null,
            ];
        }

        return new JsonResponse([
            'items'      => $items,
            'total'      => $total,
            'page'       => $page,
            'limit'      => $limit,
            'totalPages' => (int) ceil($total / $limit),
        ]);
    }
}
