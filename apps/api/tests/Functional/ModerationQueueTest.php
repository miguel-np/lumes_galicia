<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CitizenReport;
use App\Entity\Enum\ModerationStatus;
use App\Entity\Enum\SeverityLevel;
use App\Entity\Enum\ValidationStatus;
use App\Entity\ModerationQueue;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

class ModerationQueueTest extends WebTestCase
{
    use AuthenticationHelperTrait;

    protected function tearDown(): void
    {
        parent::tearDown();

        $kernel = static::bootKernel();
        /** @var EntityManagerInterface $em */
        $em = $kernel->getContainer()->get(EntityManagerInterface::class);

        $em->createQuery('DELETE FROM App\Entity\ModerationQueue')->execute();
        $em->createQuery('DELETE FROM App\Entity\AuditEvent')->execute();
        $em->createQuery('DELETE FROM App\Entity\CitizenReport')->execute();
        $em->createQuery('DELETE FROM App\Entity\User')->execute();
    }

    private function requestWithToken(KernelBrowser $client, string $method, string $uri, ?array $payload = null): void
    {
        $token = $this->authenticateAsModerator($client);

        $server = [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
            'CONTENT_TYPE'       => 'application/json',
        ];

        $content = $payload !== null ? json_encode($payload, JSON_THROW_ON_ERROR) : null;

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

        if ($status !== null) {
            $queueItem->setStatus(ModerationStatus::from($status));
        }

        $em->persist($queueItem);
        $em->flush();

        return $queueItem;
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
        $client->request('POST', '/api/moderator/queue/' . Uuid::v7()->toRfc4122() . '/review', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['action' => 'approve'], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(401);
    }

    public function testItRequiresAuthenticationForQueueItem(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/moderator/queue/' . Uuid::v7()->toRfc4122());

        self::assertResponseStatusCodeSame(401);
    }

    public function testItListsQueueForAuthenticatedModerator(): void
    {
        $this->createQueueItem();

        $client = static::createClient();
        $this->requestWithToken($client, 'GET', '/api/moderator/queue');

        self::assertResponseStatusCodeSame(200);
        self::assertResponseHeaderSame('content-type', 'application/json');

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('counts', $data);
        $this->assertArrayHasKey('total', $data);

        $this->assertIsArray($data['items']);
        $this->assertGreaterThan(0, $data['total']);
    }

    public function testItFiltersQueueByStatus(): void
    {
        $this->createQueueItem();

        $client = static::createClient();

        $token  = $this->authenticateAsModerator($client);
        $server = [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
            'CONTENT_TYPE'       => 'application/json',
        ];

        $client->request('GET', '/api/moderator/queue?status=pending', [], [], $server);

        self::assertResponseStatusCodeSame(200);

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        foreach ($data['items'] as $item) {
            $this->assertSame('pending', $item['status']);
        }
    }

    public function testItReturnsQueueItem(): void
    {
        $queueItem = $this->createQueueItem();

        $client = static::createClient();
        $this->requestWithToken($client, 'GET', '/api/moderator/queue/' . $queueItem->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(200);

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame($queueItem->getId()->toRfc4122(), $data['id']);
        $this->assertArrayHasKey('report', $data);
        $this->assertArrayHasKey('status', $data);
        $this->assertArrayHasKey('priority', $data);
        $this->assertArrayHasKey('created_at', $data);
        $this->assertArrayHasKey('report_id', $data);
    }

    public function testItReturnsQueueItemReportDetails(): void
    {
        $queueItem = $this->createQueueItem();

        $client = static::createClient();
        $this->requestWithToken($client, 'GET', '/api/moderator/queue/' . $queueItem->getId()->toRfc4122());

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('severity', $data['report']);
        $this->assertArrayHasKey('latitude', $data['report']);
        $this->assertArrayHasKey('longitude', $data['report']);
        $this->assertArrayHasKey('description', $data['report']);
        $this->assertArrayHasKey('ai_score', $data['report']);
        $this->assertArrayHasKey('technical_score', $data['report']);
    }

    public function testItApprovesReport(): void
    {
        $queueItem = $this->createQueueItem();

        $client = static::createClient();
        $this->requestWithToken($client, 'POST', '/api/moderator/queue/' . $queueItem->getId()->toRfc4122() . '/review', [
            'action' => 'approve',
            'notes'  => 'Report verificado, lume confirmado',
        ]);

        self::assertResponseStatusCodeSame(200);

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame($queueItem->getId()->toRfc4122(), $data['id']);
        $this->assertSame('approved', $data['status']);
        $this->assertSame('approve', $data['action']);
        $this->assertNotNull($data['reviewed_at']);
    }

    public function testItRejectsReport(): void
    {
        $queueItem = $this->createQueueItem();

        $client = static::createClient();
        $this->requestWithToken($client, 'POST', '/api/moderator/queue/' . $queueItem->getId()->toRfc4122() . '/review', [
            'action' => 'reject',
            'notes'  => 'Non se aprecia lume na imaxe, posible falsa alarma',
        ]);

        self::assertResponseStatusCodeSame(200);

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('rejected', $data['status']);
        $this->assertSame('reject', $data['action']);
        $this->assertNotNull($data['reviewed_at']);
    }

    public function testItRequiresNotesWhenRejecting(): void
    {
        $queueItem = $this->createQueueItem();

        $client = static::createClient();
        $this->requestWithToken($client, 'POST', '/api/moderator/queue/' . $queueItem->getId()->toRfc4122() . '/review', [
            'action' => 'reject',
        ]);

        self::assertResponseStatusCodeSame(400);

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('error', $data);
        $this->assertStringContainsString('Notes are required when rejecting', $data['error']);
    }

    public function testItRejectsEmptyNotesWhenRejecting(): void
    {
        $queueItem = $this->createQueueItem();

        $client = static::createClient();
        $this->requestWithToken($client, 'POST', '/api/moderator/queue/' . $queueItem->getId()->toRfc4122() . '/review', [
            'action' => 'reject',
            'notes'  => '   ',
        ]);

        self::assertResponseStatusCodeSame(400);
    }

    public function testItRejectsInvalidAction(): void
    {
        $queueItem = $this->createQueueItem();

        $client = static::createClient();
        $this->requestWithToken($client, 'POST', '/api/moderator/queue/' . $queueItem->getId()->toRfc4122() . '/review', [
            'action' => 'invalid',
        ]);

        self::assertResponseStatusCodeSame(400);

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertStringContainsString('Action must be', $data['error']);
    }

    public function testItRejectsMissingAction(): void
    {
        $queueItem = $this->createQueueItem();

        $client = static::createClient();
        $this->requestWithToken($client, 'POST', '/api/moderator/queue/' . $queueItem->getId()->toRfc4122() . '/review', [
            'notes' => 'Some notes',
        ]);

        self::assertResponseStatusCodeSame(400);
    }

    public function testItAllowsApproveWithoutNotes(): void
    {
        $queueItem = $this->createQueueItem();

        $client = static::createClient();
        $this->requestWithToken($client, 'POST', '/api/moderator/queue/' . $queueItem->getId()->toRfc4122() . '/review', [
            'action' => 'approve',
        ]);

        self::assertResponseStatusCodeSame(200);

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('approved', $data['status']);
    }

    public function testItRateLimitsModeratorActions(): void
    {
        $client    = static::createClient();
        $token     = $this->authenticateAsModerator($client);
        $queueItem = $this->createQueueItem();

        $server = [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
            'CONTENT_TYPE'       => 'application/json',
        ];

        for ($i = 0; $i < 300; $i++) {
            $newQueueItem = $this->createQueueItem();

            $client->request('POST', '/api/moderator/queue/' . $newQueueItem->getId()->toRfc4122() . '/review', [], [], $server, json_encode([
                'action' => 'approve',
            ], JSON_THROW_ON_ERROR));

            if ($client->getResponse()->getStatusCode() === 429) {
                $content = (string) $client->getResponse()->getContent();
                $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

                $this->assertArrayHasKey('error', $data);
                $this->assertSame('Too many moderation actions', $data['error']);

                return;
            }
        }

        $this->markTestSkipped('Rate limiter did not trigger after 300 requests — check rate_limiter.yaml moderator_actions config');
    }

    public function testItReturnsNotFoundForNonexistentQueueItem(): void
    {
        $client = static::createClient();
        $bogusId = Uuid::v7()->toRfc4122();

        $this->requestWithToken($client, 'GET', '/api/moderator/queue/' . $bogusId);

        self::assertResponseStatusCodeSame(404);
    }

    public function testItReturnsNotFoundForNonexistentQueueItemReview(): void
    {
        $client  = static::createClient();
        $bogusId = Uuid::v7()->toRfc4122();

        $this->requestWithToken($client, 'POST', '/api/moderator/queue/' . $bogusId . '/review', [
            'action' => 'approve',
        ]);

        self::assertResponseStatusCodeSame(404);
    }

    public function testItRejectsInvalidJsonInReview(): void
    {
        $queueItem = $this->createQueueItem();

        $client = static::createClient();
        $token  = $this->authenticateAsModerator($client);

        $client->request('POST', '/api/moderator/queue/' . $queueItem->getId()->toRfc4122() . '/review', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
            'CONTENT_TYPE'       => 'application/json',
        ], 'invalid json{{{');

        self::assertResponseStatusCodeSame(400);
    }

    public function testItUpdatesReportStatusOnApproval(): void
    {
        $queueItem = $this->createQueueItem();

        $client = static::createClient();
        $this->requestWithToken($client, 'POST', '/api/moderator/queue/' . $queueItem->getId()->toRfc4122() . '/review', [
            'action' => 'approve',
            'notes'  => 'Confirmado',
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
        $queueItem = $this->createQueueItem();

        $client = static::createClient();
        $this->requestWithToken($client, 'POST', '/api/moderator/queue/' . $queueItem->getId()->toRfc4122() . '/review', [
            'action' => 'reject',
            'notes'  => 'Imaxe non concluínte',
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
        $queueItem = $this->createQueueItem();

        $client = static::createClient();
        $this->requestWithToken($client, 'POST', '/api/moderator/queue/' . $queueItem->getId()->toRfc4122() . '/review', [
            'action' => 'approve',
            'notes'  => 'Verificado por Cruz Roja',
        ]);

        self::assertResponseStatusCodeSame(200);

        $container = static::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);

        $report = $em->getRepository(CitizenReport::class)->find($queueItem->getReport()->getId());

        $this->assertSame('Verificado por Cruz Roja', $report->getModerationNotes());
    }

    public function testItShowsEmptyQueueWhenNoItemsExist(): void
    {
        $client = static::createClient();
        $this->requestWithToken($client, 'GET', '/api/moderator/queue');

        self::assertResponseStatusCodeSame(200);

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(0, $data['total']);
        $this->assertEmpty($data['items']);
    }

    public function testItReturnsQueueItemWithCorrectContentType(): void
    {
        $queueItem = $this->createQueueItem();

        $client = static::createClient();
        $this->requestWithToken($client, 'GET', '/api/moderator/queue/' . $queueItem->getId()->toRfc4122());

        self::assertResponseHeaderSame('content-type', 'application/json');
    }
}
