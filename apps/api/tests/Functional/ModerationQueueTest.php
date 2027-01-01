<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CitizenReport;
use App\Entity\Enum\ModerationStatus;
use App\Entity\Enum\SeverityLevel;
use App\Entity\Enum\ValidationStatus;
use App\Entity\ModerationQueue;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Uid\Uuid;

class ModerationQueueTest extends IsolatedWebTestCase
{
    use AuthenticationHelperTrait;

    /**
     * @param array<string, mixed>|null $payload
     */
    private function requestWithToken(KernelBrowser $client, string $method, string $uri, ?array $payload = null): void
    {
        $token = $this->authenticateAsModerator($client);

        $server = [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'CONTENT_TYPE' => 'application/json',
        ];

        $content = null !== $payload ? json_encode($payload, JSON_THROW_ON_ERROR) : null;

        $client->request($method, $uri, [], [], $server, $content);
    }

    private function createQueueItem(?string $status = null): ModerationQueue
    {
        $container = static::getContainer();

        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);

        $report = new CitizenReport();
        $report->setReporterPhoneHash(hash('sha256', 'queue_test_phone'));
        $report->setReportedLatitude(42.8778);
        $report->setReportedLongitude(-8.5472);
        $report->setSeverityLevel(SeverityLevel::HIGH);
        $report->setReportDescription('Lume detectado dende a estrada principal');
        $report->setTechnicalScore(0.90);
        $report->setAiScore(0.75);

        $em->persist($report);
        $em->flush();

        $queueItem = new ModerationQueue();
        $queueItem->setReport($report);
        $queueItem->setStatus(ModerationStatus::PENDING);
        $queueItem->setPriority(4);

        if (null !== $status) {
            $queueItem->setStatus(ModerationStatus::from($status));
        }

        $em->persist($queueItem);
        $em->flush();

        return $queueItem;
    }

    private function createAssignedQueueItem(): ModerationQueue
    {
        $item = $this->createQueueItem();
        $em = static::entityManager();
        $email = $this->fixtureEmail('moderator@test.lumesgalicia.local');
        $owner = $em->getRepository(User::class)->findOneBy(['email' => $email]) ?? $this->createModeratorUser();
        $item->markInReview($owner);
        $em->flush();

        return $item;
    }

    public function testItRequiresAuthenticationForQueue(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/moderator/queue');

        self::assertResponseStatusCodeSame(401);
    }

    public function testItRequiresAuthenticationForReview(): void
    {
        $client = static::createClient();
        $client->request('POST', '/api/moderator/queue/'.Uuid::v7()->toRfc4122().'/review', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['action' => 'approve'], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(401);
    }

    public function testItRequiresAuthenticationForQueueItem(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/moderator/queue/'.Uuid::v7()->toRfc4122());

        self::assertResponseStatusCodeSame(401);
    }

    public function testItListsQueueForAuthenticatedModerator(): void
    {
        $client = static::createClient();
        $this->createQueueItem();

        $this->requestWithToken($client, 'GET', '/api/moderator/queue');

        self::assertResponseStatusCodeSame(200);
        self::assertResponseHeaderSame('content-type', 'application/json');

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('counts', $data);
        $this->assertArrayHasKey('total', $data);

        $this->assertIsArray($data['items']);
        $this->assertGreaterThan(0, $data['total']);
    }

    public function testItFiltersQueueByStatus(): void
    {
        $client = static::createClient();
        $this->createQueueItem();

        $token = $this->authenticateAsModerator($client);
        $server = [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'CONTENT_TYPE' => 'application/json',
        ];

        $client->request('GET', '/api/moderator/queue?status=pending', [], [], $server);

        self::assertResponseStatusCodeSame(200);

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        foreach ($data['items'] as $item) {
            $this->assertSame('pending', $item['status']);
        }
    }

    public function testItReturnsQueueItem(): void
    {
        $client = static::createClient();
        $queueItem = $this->createAssignedQueueItem();

        $this->requestWithToken($client, 'GET', '/api/moderator/queue/'.$queueItem->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(200);

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame($queueItem->getId()->toRfc4122(), $data['id']);
        $this->assertArrayHasKey('report', $data);
        $this->assertArrayHasKey('status', $data);
        $this->assertArrayHasKey('priority', $data);
        $this->assertArrayHasKey('created_at', $data);
        $this->assertArrayHasKey('report_id', $data);
    }

    public function testItReturnsQueueItemReportDetails(): void
    {
        $client = static::createClient();
        $queueItem = $this->createAssignedQueueItem();

        $this->requestWithToken($client, 'GET', '/api/moderator/queue/'.$queueItem->getId()->toRfc4122());

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('severity', $data['report']);
        $this->assertArrayHasKey('latitude', $data['report']);
        $this->assertArrayHasKey('longitude', $data['report']);
        $this->assertArrayHasKey('description', $data['report']);
        $this->assertArrayHasKey('ai_score', $data['report']);
        $this->assertArrayHasKey('technical_score', $data['report']);
    }

    public function testItApprovesReport(): void
    {
        $client = static::createClient();
        $queueItem = $this->createAssignedQueueItem();

        $this->requestWithToken($client, 'POST', '/api/moderator/queue/'.$queueItem->getId()->toRfc4122().'/review', [
            'action' => 'approve',
            'notes' => 'Report verificado, lume confirmado',
        ]);

        self::assertResponseStatusCodeSame(200);

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame($queueItem->getId()->toRfc4122(), $data['id']);
        $this->assertSame('approved', $data['status']);
        $this->assertSame('approve', $data['action']);
        $this->assertNotNull($data['reviewed_at']);
    }

    public function testHistoricalPublicReportHidesOriginalTextAndRoundsBothCoordinates(): void
    {
        $client = static::createClient();
        $queue = $this->createAssignedQueueItem();
        $report = $queue->getReport();
        $report->setReportDescription('Synthetic private address and phone 600000000');
        $report->setValidationStatus(ValidationStatus::VALIDATED);
        static::entityManager()->flush();

        foreach (['1', '2'] as $contract) {
            $client->request('GET', '/api/reports?contract='.$contract);
            self::assertResponseIsSuccessful();
            $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
            $public = $data['items'][0];
            self::assertSame(42.88, $public['latitude']);
            self::assertSame(-8.55, $public['longitude']);
            self::assertTrue($public['locationApproximate']);
            self::assertSame(0.01, $public['locationGridDegrees']);
            self::assertSame('', $public['description']);
            self::assertStringNotContainsString('600000000', (string) $client->getResponse()->getContent());
        }
    }

    public function testApprovalPublishesOnlyExplicitlyReviewedTextAndKeepsOriginal(): void
    {
        $client = static::createClient();
        $queue = $this->createAssignedQueueItem();
        $id = $queue->getReport()->getId();
        $this->requestWithToken($client, 'POST', '/api/moderator/queue/'.$queue->getId()->toRfc4122().'/review', [
            'action' => 'approve',
            'notes' => 'Synthetic internal note',
            'public_description' => '  Fume observado na zona  ',
            'public_description_reviewed' => true,
        ]);
        self::assertResponseStatusCodeSame(200);

        $client->request('GET', '/api/reports?contract=2');
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('Fume observado na zona', $data['items'][0]['description']);
        self::assertStringNotContainsString('Synthetic internal note', (string) $client->getResponse()->getContent());
        self::assertStringNotContainsString('Lume detectado dende a estrada principal', (string) $client->getResponse()->getContent());
        $original = static::entityManager()->find(CitizenReport::class, $id);
        self::assertInstanceOf(CitizenReport::class, $original);
        self::assertSame('Lume detectado dende a estrada principal', $original->getReportDescription());
        self::assertSame(42.8778, $original->getReportedLatitude());
        self::assertSame(-8.5472, $original->getReportedLongitude());
    }

    public function testUnconfirmedPublicTextDoesNotApproveReport(): void
    {
        $client = static::createClient();
        $queue = $this->createAssignedQueueItem();
        $id = $queue->getReport()->getId();
        $this->requestWithToken($client, 'POST', '/api/moderator/queue/'.$queue->getId()->toRfc4122().'/review', [
            'action' => 'approve',
            'public_description' => 'Unreviewed text',
        ]);
        self::assertResponseStatusCodeSame(400);
        $report = static::entityManager()->find(CitizenReport::class, $id);
        self::assertInstanceOf(CitizenReport::class, $report);
        self::assertSame(ValidationStatus::PENDING, $report->getValidationStatus());
    }

    public function testMalformedOrRejectedPublicTextCannotMutateModeration(): void
    {
        $client = static::createClient();
        $queue = $this->createAssignedQueueItem();
        $endpoint = '/api/moderator/queue/'.$queue->getId()->toRfc4122().'/review';
        $id = $queue->getReport()->getId();
        foreach ([
            ['action' => 'approve', 'public_description' => ['x'], 'public_description_reviewed' => true],
            ['action' => 'approve', 'public_description' => 'x', 'public_description_reviewed' => 'true'],
            ['action' => 'approve', 'public_description' => str_repeat('x', 1001), 'public_description_reviewed' => true],
            ['action' => 'reject', 'notes' => 'Reject', 'public_description' => 'x', 'public_description_reviewed' => true],
        ] as $data) {
            $this->requestWithToken($client, 'POST', $endpoint, $data);
            self::assertResponseStatusCodeSame(400);
            $report = static::entityManager()->find(CitizenReport::class, $id);
            self::assertInstanceOf(CitizenReport::class, $report);
            self::assertSame(ValidationStatus::PENDING, $report->getValidationStatus());
            self::assertNull($report->getPublicDescription());
        }
    }

    public function testLegacyApprovalWithoutPublicTextNeverCopiesOriginal(): void
    {
        $client = static::createClient();
        $queue = $this->createAssignedQueueItem();
        $this->requestWithToken($client, 'POST', '/api/moderator/queue/'.$queue->getId()->toRfc4122().'/review', [
            'action' => 'approve',
            'notes' => 'Internal note only',
        ]);
        self::assertResponseStatusCodeSame(200);
        $client->request('GET', '/api/reports?contract=2');
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('', $data['items'][0]['description']);
    }

    public function testItRejectsReport(): void
    {
        $client = static::createClient();
        $queueItem = $this->createAssignedQueueItem();

        $this->requestWithToken($client, 'POST', '/api/moderator/queue/'.$queueItem->getId()->toRfc4122().'/review', [
            'action' => 'reject',
            'notes' => 'Non se aprecia lume na imaxe, posible falsa alarma',
        ]);

        self::assertResponseStatusCodeSame(200);

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('rejected', $data['status']);
        $this->assertSame('reject', $data['action']);
        $this->assertNotNull($data['reviewed_at']);
    }

    public function testItRequiresNotesWhenRejecting(): void
    {
        $client = static::createClient();
        $queueItem = $this->createAssignedQueueItem();

        $this->requestWithToken($client, 'POST', '/api/moderator/queue/'.$queueItem->getId()->toRfc4122().'/review', [
            'action' => 'reject',
        ]);

        self::assertResponseStatusCodeSame(400);

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('error', $data);
        $this->assertStringContainsString('Notes are required when rejecting', $data['error']);
    }

    public function testItRejectsEmptyNotesWhenRejecting(): void
    {
        $client = static::createClient();
        $queueItem = $this->createAssignedQueueItem();

        $this->requestWithToken($client, 'POST', '/api/moderator/queue/'.$queueItem->getId()->toRfc4122().'/review', [
            'action' => 'reject',
            'notes' => '   ',
        ]);

        self::assertResponseStatusCodeSame(400);
    }

    public function testItRejectsInvalidAction(): void
    {
        $client = static::createClient();
        $queueItem = $this->createAssignedQueueItem();

        $this->requestWithToken($client, 'POST', '/api/moderator/queue/'.$queueItem->getId()->toRfc4122().'/review', [
            'action' => 'invalid',
        ]);

        self::assertResponseStatusCodeSame(400);

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('Validation failed', $data['error']);
        $this->assertContains('action', array_column($data['violations'], 'property'));
    }

    public function testItRejectsMissingAction(): void
    {
        $client = static::createClient();
        $queueItem = $this->createAssignedQueueItem();

        $this->requestWithToken($client, 'POST', '/api/moderator/queue/'.$queueItem->getId()->toRfc4122().'/review', [
            'notes' => 'Some notes',
        ]);

        self::assertResponseStatusCodeSame(400);
    }

    public function testItAllowsApproveWithoutNotes(): void
    {
        $client = static::createClient();
        $queueItem = $this->createAssignedQueueItem();

        $this->requestWithToken($client, 'POST', '/api/moderator/queue/'.$queueItem->getId()->toRfc4122().'/review', [
            'action' => 'approve',
        ]);

        self::assertResponseStatusCodeSame(200);

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('approved', $data['status']);
    }

    public function testItRateLimitsModeratorActions(): void
    {
        $client = static::createClient();
        $token = $this->authenticateAsModerator($client);
        $server = [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'CONTENT_TYPE' => 'application/json',
        ];

        for ($i = 0; $i < 301; ++$i) {
            $newQueueItem = $this->createAssignedQueueItem();

            $client->request('POST', '/api/moderator/queue/'.$newQueueItem->getId()->toRfc4122().'/review', [], [], $server, json_encode([
                'action' => 'approve',
            ], JSON_THROW_ON_ERROR));

            if ($i < 300) {
                self::assertResponseStatusCodeSame(200);
                continue;
            }
            if (429 === $client->getResponse()->getStatusCode()) {
                $content = (string) $client->getResponse()->getContent();
                $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

                $this->assertArrayHasKey('error', $data);
                $this->assertSame('Too many moderation actions', $data['error']);

                return;
            }
        }

        self::fail('Rate limiter did not reject request 301');
    }

    public function testItReturnsNotFoundForNonexistentQueueItem(): void
    {
        $client = static::createClient();
        $bogusId = Uuid::v7()->toRfc4122();

        $this->requestWithToken($client, 'GET', '/api/moderator/queue/'.$bogusId);

        self::assertResponseStatusCodeSame(404);
    }

    public function testItReturnsNotFoundForNonexistentQueueItemReview(): void
    {
        $client = static::createClient();
        $bogusId = Uuid::v7()->toRfc4122();

        $this->requestWithToken($client, 'POST', '/api/moderator/queue/'.$bogusId.'/review', [
            'action' => 'approve',
        ]);

        self::assertResponseStatusCodeSame(404);
    }

    public function testItRejectsInvalidJsonInReview(): void
    {
        $client = static::createClient();
        $queueItem = $this->createAssignedQueueItem();

        $token = $this->authenticateAsModerator($client);

        $client->request('POST', '/api/moderator/queue/'.$queueItem->getId()->toRfc4122().'/review', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'CONTENT_TYPE' => 'application/json',
        ], 'invalid json{{{');

        self::assertResponseStatusCodeSame(400);
    }

    public function testItUpdatesReportStatusOnApproval(): void
    {
        $client = static::createClient();
        $queueItem = $this->createAssignedQueueItem();

        $this->requestWithToken($client, 'POST', '/api/moderator/queue/'.$queueItem->getId()->toRfc4122().'/review', [
            'action' => 'approve',
            'notes' => 'Confirmado',
        ]);

        self::assertResponseStatusCodeSame(200);

        $container = static::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);

        $report = $em->getRepository(CitizenReport::class)->find($queueItem->getReport()->getId());

        $this->assertNotNull($report);
        $this->assertSame(ValidationStatus::VALIDATED, $report->getValidationStatus());
        $this->assertNotNull($report->getPublishedAt());
    }

    public function testItUpdatesReportStatusOnRejection(): void
    {
        $client = static::createClient();
        $queueItem = $this->createAssignedQueueItem();

        $this->requestWithToken($client, 'POST', '/api/moderator/queue/'.$queueItem->getId()->toRfc4122().'/review', [
            'action' => 'reject',
            'notes' => 'Imaxe non concluínte',
        ]);

        self::assertResponseStatusCodeSame(200);

        $container = static::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);

        $report = $em->getRepository(CitizenReport::class)->find($queueItem->getReport()->getId());

        $this->assertNotNull($report);
        $this->assertSame(ValidationStatus::REJECTED, $report->getValidationStatus());
    }

    public function testItPreservesModerationNotesOnReportEntity(): void
    {
        $client = static::createClient();
        $queueItem = $this->createAssignedQueueItem();

        $this->requestWithToken($client, 'POST', '/api/moderator/queue/'.$queueItem->getId()->toRfc4122().'/review', [
            'action' => 'approve',
            'notes' => 'Verificado por Cruz Roja',
        ]);

        self::assertResponseStatusCodeSame(200);

        $container = static::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);

        $report = $em->getRepository(CitizenReport::class)->find($queueItem->getReport()->getId());

        self::assertNotNull($report);
        $this->assertSame('Verificado por Cruz Roja', $report->getModerationNotes());
    }

    public function testItShowsEmptyQueueWhenNoItemsExist(): void
    {
        $client = static::createClient();
        $this->requestWithToken($client, 'GET', '/api/moderator/queue');

        self::assertResponseStatusCodeSame(200);

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(0, $data['total']);
        $this->assertEmpty($data['items']);
    }

    public function testItReturnsQueueItemWithCorrectContentType(): void
    {
        $client = static::createClient();
        $queueItem = $this->createAssignedQueueItem();

        $this->requestWithToken($client, 'GET', '/api/moderator/queue/'.$queueItem->getId()->toRfc4122());

        self::assertResponseHeaderSame('content-type', 'application/json');
    }

    public function testAssignedReviewShowsOnlyNonBindingImageSimilarityEvidence(): void
    {
        $client = static::createClient();
        $item = $this->createAssignedQueueItem();
        $hash = str_repeat('a', 64);
        $item->getReport()->setPerceptualHash($hash);
        $previous = new CitizenReport();
        $previous->setReporterPhoneHash(hash('sha256', 'other-synthetic'));
        $previous->setReportedLatitude(42.8779);
        $previous->setReportedLongitude(-8.5472);
        $previous->setPerceptualHash('b'.substr($hash, 1));
        $previous->setCreatedAt(new \DateTimeImmutable('-2 hours'));
        $em = static::entityManager();
        $em->persist($previous);
        $em->flush();
        $id = $item->getId()->toRfc4122();

        $this->requestWithToken($client, 'GET', '/api/moderator/queue/'.$id);
        self::assertResponseIsSuccessful();
        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame([
            'status' => 'possible_match',
            'nearest_distance' => 1,
            'window_hours' => 72,
            'radius_meters' => 1000,
            'max_distance' => 8,
        ], $data['similarity_assessment'] ?? null);
        self::assertStringNotContainsString($previous->getId()->toRfc4122(), $content);
        self::assertStringNotContainsString($previous->getPerceptualHash() ?? 'impossible', $content);

        $this->requestWithToken($client, 'POST', '/api/moderator/queue/'.$id.'/review', ['action' => 'approve']);
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('approved', $data['status']);
    }

    public function testUninformativeImageHashIsNotPresentedAsUniqueOrDuplicate(): void
    {
        $client = static::createClient();
        $item = $this->createAssignedQueueItem();
        $item->getReport()->setPerceptualHash(str_repeat('f', 64));
        static::entityManager()->flush();
        $this->requestWithToken($client, 'GET', '/api/moderator/queue/'.$item->getId()->toRfc4122());
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('not_checked', $data['similarity_assessment']['status'] ?? null);
        self::assertNull($data['similarity_assessment']['nearest_distance'] ?? null);
    }
}
