<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\PublicReportDto;
use App\Entity\CitizenReport;
use App\Entity\Enum\SeverityLevel;
use App\Entity\Enum\ValidationStatus;
use App\Repository\CitizenReportRepository;
use Doctrine\DBAL\Types\Types;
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

        $query = $request->query->all();
        foreach (['contract', 'page', 'limit', 'severity', 'status', 'municipality', 'province', 'startDate', 'endDate', 'sortBy', 'sortOrder'] as $name) {
            if (isset($query[$name]) && !is_string($query[$name])) {
                return new JsonResponse(['error' => 'Invalid report query parameter'], Response::HTTP_BAD_REQUEST);
            }
        }

        $contract = $request->query->get('contract', '1');
        if (!in_array($contract, ['1', '2'], true)) {
            return new JsonResponse(['error' => 'Unsupported report contract'], Response::HTTP_BAD_REQUEST);
        }
        $canonical = '2' === $contract;

        $page = filter_var($request->query->get('page', '1'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $requestedLimit = filter_var($request->query->get('limit', '20'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (false === $page || false === $requestedLimit) {
            return new JsonResponse(['error' => 'Invalid pagination'], Response::HTTP_BAD_REQUEST);
        }
        $limit = min($requestedLimit, 100);
        $severity = $request->query->get('severity');
        $status = $request->query->get('status');
        $municipality = $request->query->get('municipality');
        $province = $request->query->get('province');
        $startDate = $request->query->get('startDate');
        $endDate = $request->query->get('endDate');
        $sortBy = $request->query->get('sortBy', 'created_at');
        $sortOrder = $request->query->get('sortOrder', 'desc');

        $qb = $this->entityManager->getRepository(CitizenReport::class)->createQueryBuilder('r');

        if (null !== $status && '' !== $status && ($canonical ? ValidationStatus::VALIDATED->value : 'verificado') !== $status) {
            return new JsonResponse(['error' => 'Only published reports are available publicly'], Response::HTTP_BAD_REQUEST);
        }
        $qb->andWhere('r.validationStatus = :status')
            ->setParameter('status', ValidationStatus::VALIDATED);

        if (null !== $severity && '' !== $severity) {
            $severityEnum = $canonical ? SeverityLevel::tryFrom($severity) : (self::FRONTEND_SEVERITY_MAP[$severity] ?? null);
            if (null === $severityEnum) {
                return new JsonResponse(['error' => 'Unknown report severity'], Response::HTTP_BAD_REQUEST);
            }
            $qb->andWhere('r.severityLevel = :severity')
                ->setParameter('severity', $severityEnum);
        }

        if (null !== $municipality && '' !== $municipality) {
            $qb->andWhere('r.resolvedMunicipality = :municipality')->setParameter('municipality', $municipality);
        }
        if (null !== $province && '' !== $province) {
            $qb->andWhere('r.resolvedProvince = :province')->setParameter('province', $province);
        }

        try {
            [$from] = self::parseDateBoundary($startDate, false);
            [$to, $exclusiveEnd] = self::parseDateBoundary($endDate, true);
        } catch (\InvalidArgumentException|\DateMalformedStringException) {
            return new JsonResponse(['error' => 'Invalid report date'], Response::HTTP_BAD_REQUEST);
        }

        if (null !== $from && null !== $to && ($from > $to || ($exclusiveEnd && $from == $to))) {
            return new JsonResponse(['error' => 'Invalid report date range'], Response::HTTP_BAD_REQUEST);
        }
        if (null !== $from) {
            $qb->andWhere('r.createdAt >= :startDate')->setParameter('startDate', $from, Types::DATETIMETZ_IMMUTABLE);
        }
        if (null !== $to) {
            $qb->andWhere($exclusiveEnd ? 'r.createdAt < :endDate' : 'r.createdAt <= :endDate')
                ->setParameter('endDate', $to, Types::DATETIMETZ_IMMUTABLE);
        }

        $sortField = self::SORT_FIELD_MAP[$sortBy] ?? 'r.createdAt';
        $sortDir = 'asc' === $sortOrder ? 'ASC' : 'DESC';
        $qb->orderBy($sortField, $sortDir)->addOrderBy('r.id', 'ASC');

        $total = (int) (clone $qb)->resetDQLPart('orderBy')->select('COUNT(r.id)')->getQuery()->getSingleScalarResult();
        $totalPages = intdiv($total, $limit) + (0 === $total % $limit ? 0 : 1);

        // Bound the offset by the actual public result set before multiplying.
        /** @var CitizenReport[] $reports */
        $reports = $page > $totalPages ? [] : $qb->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $items = [];
        foreach ($reports as $report) {
            $items[] = PublicReportDto::fromEntity(
                $report,
                $canonical ? $report->getSeverityLevel()->value : self::SEVERITY_TO_FRONTEND[$report->getSeverityLevel()->value],
                $canonical ? $report->getValidationStatus()->value : self::STATUS_TO_FRONTEND[$report->getValidationStatus()->value],
            );
        }

        return new JsonResponse([
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'totalPages' => $totalPages,
        ]);
    }

    /**
     * Date-only input is a Galician calendar day; explicit RFC3339 timestamps
     * retain inclusive instant semantics. Normalize to UTC for database comparison.
     *
     * @return array{?\DateTimeImmutable, bool}
     */
    private static function parseDateBoundary(?string $value, bool $isEnd): array
    {
        if (null === $value || '' === $value) {
            return [null, false];
        }

        if (str_starts_with($value, '0000-')) {
            throw new \InvalidArgumentException('Invalid calendar year');
        }

        $isDay = 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value);
        if ($isDay) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('Europe/Madrid'));
        } elseif (1 === preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-](?:[01]\d|2[0-3]):[0-5]\d)$/D', $value)) {
            $date = new \DateTimeImmutable($value);
        } else {
            throw new \InvalidArgumentException('Invalid date format');
        }

        $errors = \DateTimeImmutable::getLastErrors();
        if (false === $date || (false !== $errors && ($errors['error_count'] > 0 || $errors['warning_count'] > 0))) {
            throw new \InvalidArgumentException('Invalid calendar date');
        }

        $exclusive = $isDay && $isEnd;
        if ($exclusive) {
            $date = $date->modify('+1 day');
        }

        return [$date->setTimezone(new \DateTimeZone('UTC')), $exclusive];
    }
}
