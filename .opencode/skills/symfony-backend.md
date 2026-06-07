# Symfony Backend Skill — Lume Galicia

## Context

The backend is a **Symfony 7.x / PHP 8.3** REST API under `apps/api/`. It handles citizen reports, moderation, spatial queries (PostGIS), image processing pipelines, and external API integrations. Always follow these conventions when writing backend code.

---

## Creating Entities

```php
declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\UuidV7;

#[ORM\Entity(repositoryClass: CitizenReportRepository::class)]
#[ORM\Table(name: 'citizen_report')]
class CitizenReport
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UuidV7Generator::class)]
    private UuidV7 $id;

    #[ORM\Column(type: 'geometry', options: ['srid' => 4326])]
    private ?string $location = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $reportedAt;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private User $reporter;

    #[ORM\Column(type: 'string', length: 20, enumType: ReportStatus::class)]
    private ReportStatus $status;

    public function getId(): UuidV7 { return $this->id; }
}
```

**Rules:**
- UUID v7 for all primary keys (`UuidV7Generator`).
- Use PHP 8.3 native enums (`enumType` in Column attribute for backed enums).
- PostGIS geometry columns use `type: 'geometry'` with SRID 4326.
- Timestamps use `datetime_immutable` (never mutable `datetime`).
- Always use attributes, never annotations.

## Creating Migrations

```bash
php bin/console make:migration
```

Always review the generated migration for correctness, especially:
- Spatial index creation (`CREATE INDEX ... USING GIST` for geometry columns).
- Enum tables/casts if using DB-level enums.
- Ensure `uuid` type for IDs, not `binary(16)` or `char(36)`.

Never edit existing migrations — create new ones instead.

## Creating Services

```php
declare(strict_types=1);

namespace App\Service\Moderation;

use App\Repository\CitizenReportRepository;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class ContentModerationService
{
    public function __construct(
        private HttpClientInterface $hiveClient,
        private CitizenReportRepository $reportRepository,
    ) {}

    public function moderateReport(UuidV7 $reportId): ModerationResult
    {
        // ...
    }
}
```

**Rules:**
- Services are `final` and `readonly` (immutable after construction).
- Always use constructor injection (autowiring).
- Use interfaces for external API clients (testability).
- Return typed DTOs, never arrays.
- All business logic lives in services; controllers are thin.

## Creating Controllers

```php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\ReportInput;
use App\Service\ReportService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/reports')]
final class ReportController extends AbstractController
{
    #[Route('', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function create(
        #[MapRequestPayload] ReportInput $input,
        ReportService $reportService,
    ): JsonResponse {
        $report = $reportService->submit($input, $this->getUser());

        return $this->json($report, 201, [], ['groups' => 'report:read']);
    }
}
```

**Rules:**
- Controllers are `final`.
- Use `#[MapRequestPayload]` for automatic DTO deserialization + validation.
- Serializer groups (`['groups' => '...']`) control API output.
- `#[IsGranted]` for authorization; never check roles manually.
- Always return `JsonResponse`; no Twig in API controllers.
- Use `$this->getUser()` typed to your User entity.

## Testing Patterns

```php
// Unit test — mock external services
public function testReportIsEnqueuedForModeration(): void
{
    $moderationMock = $this->createMock(ModerationService::class);
    $moderationMock->expects($this->once())->method('enqueue');
    $service = new ReportService($moderationMock, /* ... */);
    $service->submit($this->createReportInput(), $this->createUser());
}

// Integration test — real DB via test container
public function testReportPersistsCorrectly(): void
{
    $client = static::createClient();
    $client->request('POST', '/api/v1/reports', [
        'json' => ['title' => 'Lume en Ourense', 'latitude' => 42.34, 'longitude' => -7.86],
    ]);
    self::assertResponseStatusCodeSame(201);
    self::assertJson($client->getResponse()->getContent());
}
```

**Testing requirements:**
- 14 acceptance criteria from Issue #023 must have coverage.
- Unit tests mock external services; integration tests use real DB.
- Use `Zenstruck\Foundry` for test fixtures where appropriate.
- Data providers for validation edge cases.

## Messenger / Queue Patterns

```php
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class ProcessImageHandler
{
    public function __invoke(ProcessImageMessage $message): void
    {
        // Image processing logic
    }
}
```

- Messages are simple DTOs in `src/Message/`.
- Handlers in `src/MessageHandler/` implement `__invoke()`.
- Configure transport routing by priority: `high` (urgent fires), `normal` (reports), `low` (monitoring).
- All handlers must be idempotent (safe to retry).
- Use `messenger:consume` with `--limit=` and `--memory-limit=` for supervisor.

## Common Pitfalls to Avoid

- Do NOT use entity managers or repositories directly in controllers.
- Do NOT skip `declare(strict_types=1);`.
- Do NOT use raw SQL — always use Doctrine ORM or DBAL query builder.
- Do NOT log `user_id` in audit events — use `AuditIdentity` separation.
- Do NOT store GPS coordinates as separate float columns — use PostGIS `geometry(Point, 4326)`.
- Do NOT expose entity internals — use serializer groups or DTOs.
- Do NOT handle file uploads synchronously in the request cycle — dispatch to messenger.
