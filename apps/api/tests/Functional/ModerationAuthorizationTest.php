<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\AuditEvent;
use App\Entity\Enum\ModerationStatus;
use App\Entity\Enum\ValidationStatus;
use App\Entity\ModerationQueue;
use App\Entity\User;
use App\Repository\ModerationQueueRepository;
use App\Service\Storage\S3StorageServiceInterface;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class ModerationAuthorizationTest extends IsolatedWebTestCase
{
    use AuthenticationHelperTrait;

    /** @param array<string,mixed>|null $payload */
    private function request(KernelBrowser $client, string $token, string $method, string $path, ?array $payload = null): void
    {
        $client->request($method, $path, [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'CONTENT_TYPE' => 'application/json',
        ], null === $payload ? null : json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function assign(ModerationQueue $item, User $owner): void
    {
        $item->markInReview($owner);
        static::entityManager()->flush();
    }

    public function testUnclaimedQueueShowsOnlySummaryAndRequiresClaimBeforeReview(): void
    {
        $client = static::createClient();
        $item = $this->createReportWithQueueItem()['queueItem'];
        $id = $item->getId()->toRfc4122();
        $token = $this->authenticateAsModerator($client);
        $this->request($client, $token, 'GET', '/api/moderator/queue?status=pending');
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertCount(1, $data['items']);
        $summary = $data['items'][0];
        self::assertSame($id, $summary['id']);
        self::assertTrue($summary['can_claim']);
        foreach (['latitude', 'longitude', 'description', 'photo_url', 'report_id', 'assigned_to'] as $private) {
            self::assertArrayNotHasKey($private, $summary);
        }
        $this->request($client, $token, 'GET', '/api/moderator/queue/'.$id);
        self::assertResponseStatusCodeSame(404);
        $this->request($client, $token, 'POST', '/api/moderator/queue/'.$id.'/review', ['action' => 'approve']);
        self::assertResponseStatusCodeSame(404);
        $stored = static::entityManager()->getRepository(ModerationQueue::class)->find($id);
        self::assertNotNull($stored);
        self::assertSame(ModerationStatus::PENDING, $stored->getStatus());
        self::assertSame(ValidationStatus::PENDING, $stored->getReport()->getValidationStatus());
    }

    public function testAnotherModeratorCannotReadReviewOrClaimAssignedItem(): void
    {
        $client = static::createClient();
        $item = $this->createReportWithQueueItem()['queueItem'];
        $owner = $this->createModeratorUser('owner@example.invalid');
        $this->assign($item, $owner);
        $id = $item->getId()->toRfc4122();
        $token = $this->authenticateAsModerator($client, 'intruder@example.invalid');
        $this->request($client, $token, 'GET', '/api/moderator/queue?status=active');
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame([], $data['items']);
        $this->request($client, $token, 'GET', '/api/moderator/queue/'.$id.'?override=1');
        self::assertResponseStatusCodeSame(404);
        $this->request($client, $token, 'POST', '/api/moderator/queue/'.$id.'/review', ['action' => 'approve', 'override' => true, 'public_description' => 'Unauthorized text', 'public_description_reviewed' => true]);
        self::assertResponseStatusCodeSame(404);
        $this->request($client, $token, 'POST', '/api/moderator/queue/'.$id.'/claim');
        self::assertResponseStatusCodeSame(409);
        $stored = static::entityManager()->getRepository(ModerationQueue::class)->find($id);
        self::assertNotNull($stored);
        self::assertSame(ModerationStatus::IN_REVIEW, $stored->getStatus());
        self::assertNull($stored->getReport()->getPublicDescription());
        self::assertTrue($stored->getAssignedTo()?->getId()->equals($owner->getId()));
    }

    public function testClaimMakesDetailsAccessibleAndTerminalReviewCannotBeOverwritten(): void
    {
        $client = static::createClient();
        $item = $this->createReportWithQueueItem()['queueItem'];
        $id = $item->getId()->toRfc4122();
        $token = $this->authenticateAsModerator($client);
        $this->request($client, $token, 'POST', '/api/moderator/queue/'.$id.'/claim');
        self::assertResponseIsSuccessful();
        $this->request($client, $token, 'GET', '/api/moderator/queue/'.$id);
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('in_review', $data['status']);
        self::assertArrayHasKey('latitude', $data['report']);
        $this->request($client, $token, 'POST', '/api/moderator/queue/'.$id.'/review', ['action' => 'approve', 'notes' => 'first decision', 'public_description' => 'Reviewed original summary', 'public_description_reviewed' => true]);
        self::assertResponseIsSuccessful();
        $this->request($client, $token, 'POST', '/api/moderator/queue/'.$id.'/review', ['action' => 'reject', 'notes' => 'stale decision']);
        self::assertResponseStatusCodeSame(409);
        $this->request($client, $token, 'POST', '/api/moderator/queue/'.$id.'/review', ['action' => 'approve', 'public_description' => 'Stale replacement', 'public_description_reviewed' => true]);
        self::assertResponseStatusCodeSame(409);
        $stored = static::entityManager()->getRepository(ModerationQueue::class)->find($id);
        self::assertNotNull($stored);
        self::assertSame(ModerationStatus::APPROVED, $stored->getStatus());
        self::assertSame('first decision', $stored->getReviewNotes());
        self::assertSame(ValidationStatus::VALIDATED, $stored->getReport()->getValidationStatus());
        self::assertSame('Reviewed original summary', $stored->getReport()->getPublicDescription());
    }

    public function testQueueLockPreventsConcurrentRowAcquisitionUntilCommit(): void
    {
        static::createClient();
        $item = $this->createReportWithQueueItem()['queueItem'];
        $em = static::entityManager();
        $first = $em->getConnection();
        $second = DriverManager::getConnection($first->getParams());
        $id = $item->getId();
        /** @var ModerationQueueRepository $repository */
        $repository = $em->getRepository(ModerationQueue::class);
        $first->beginTransaction();

        try {
            self::assertNotNull($repository->findForUpdate($id));
            $second->beginTransaction();

            try {
                $second->fetchOne('SELECT id FROM moderation_queues WHERE id = ? FOR UPDATE NOWAIT', [$id->toRfc4122()]);
                self::fail('Concurrent lock acquisition should be refused while the first transaction holds the row');
            } catch (DriverException $e) {
                self::assertSame('55P03', $e->getSQLState());
            } finally {
                $second->rollBack();
            }
        } finally {
            $first->rollBack();
        }

        try {
            $second->beginTransaction();
            self::assertSame($id->toRfc4122(), $second->fetchOne('SELECT id FROM moderation_queues WHERE id = ? FOR UPDATE NOWAIT', [$id->toRfc4122()]));
            $second->rollBack();
        } finally {
            $second->close();
        }
    }

    public function testOversizedReviewNotesDoNotModifyTheReport(): void
    {
        $client = static::createClient();
        $item = $this->createReportWithQueueItem()['queueItem'];
        $owner = $this->createModeratorUser('owner@example.invalid');
        $this->assign($item, $owner);
        $id = $item->getId()->toRfc4122();
        $token = $this->authenticateAsModerator($client, 'owner@example.invalid');
        $this->request($client, $token, 'POST', '/api/moderator/queue/'.$id.'/review', ['action' => 'approve', 'notes' => str_repeat('x', 2001)]);
        self::assertResponseStatusCodeSame(400);
        $stored = static::entityManager()->getRepository(ModerationQueue::class)->find($id);
        self::assertNotNull($stored);
        self::assertSame(ModerationStatus::IN_REVIEW, $stored->getStatus());
    }

    public function testAdministratorOverrideMustBeExplicitAndAudited(): void
    {
        $client = static::createClient();
        $item = $this->createReportWithQueueItem()['queueItem'];
        $owner = $this->createModeratorUser('owner@example.invalid');
        $this->assign($item, $owner);
        $id = $item->getId()->toRfc4122();
        $token = $this->authenticateAsModerator($client, 'admin@example.invalid', roles: ['ROLE_ADMIN']);
        $this->request($client, $token, 'GET', '/api/moderator/queue/'.$id);
        self::assertResponseStatusCodeSame(404);
        $this->request($client, $token, 'GET', '/api/moderator/queue/'.$id.'?override=1');
        self::assertResponseIsSuccessful();
        $viewAudit = static::entityManager()->getRepository(AuditEvent::class)->findOneBy(['eventType' => 'moderation.view_override']);
        self::assertNotNull($viewAudit);
        self::assertSame($id, $viewAudit->getEventData()['queue_id']);
        $this->request($client, $token, 'POST', '/api/moderator/queue/'.$id.'/review', ['action' => 'approve']);
        self::assertResponseStatusCodeSame(404);
        $this->request($client, $token, 'POST', '/api/moderator/queue/'.$id.'/review', ['action' => 'approve', 'override' => true]);
        self::assertResponseStatusCodeSame(400);
        $this->request($client, $token, 'POST', '/api/moderator/queue/'.$id.'/review', ['action' => 'approve', 'override' => true, 'notes' => 'explicit supervisory review']);
        self::assertResponseIsSuccessful();
        $audit = static::entityManager()->getRepository(AuditEvent::class)->findOneBy(['eventType' => 'moderation.review_override']);
        self::assertNotNull($audit);
        self::assertSame($id, $audit->getEventData()['queue_id']);
        self::assertSame($owner->getId()->toRfc4122(), $audit->getEventData()['assigned_to_id']);
    }

    public function testPrivatePhotoOnlyAvailableToAssignedModeratorAndNeverReturnsLegacyUrl(): void
    {
        $client = static::createClient();
        $item = $this->createReportWithQueueItem()['queueItem'];
        $owner = $this->createModeratorUser('owner@example.invalid');
        $this->assign($item, $owner);
        ob_start();
        imagejpeg(imagecreatetruecolor(640, 480));
        $bytes = ob_get_clean();
        self::assertIsString($bytes);
        /** @var S3StorageServiceInterface $storage */
        $storage = static::getContainer()->get(S3StorageServiceInterface::class);
        $key = $storage->storeOriginal($bytes);
        $item->getReport()->setPhotoS3Key($key);
        $item->getReport()->setPhotoUrl('https://example.invalid/legacy');
        static::entityManager()->flush();
        $id = $item->getId()->toRfc4122();
        $client->request('GET', '/api/moderator/queue/'.$id.'/photo');
        self::assertResponseStatusCodeSame(401);
        $other = $this->authenticateAsModerator($client, 'intruder@example.invalid');
        $this->request($client, $other, 'GET', '/api/moderator/queue/'.$id.'/photo');
        self::assertResponseStatusCodeSame(404);
        $token = $this->authenticateAsModerator($client, 'owner@example.invalid');
        $this->request($client, $token, 'GET', '/api/moderator/queue/'.$id);
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($data['report']['has_photo']);
        self::assertArrayNotHasKey('photo_url', $data['report']);
        self::assertStringNotContainsString('example.invalid/legacy', (string) $client->getResponse()->getContent());
        $this->request($client, $token, 'GET', '/api/moderator/queue/'.$id.'/photo');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('content-type', 'image/jpeg');
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('cache-control'));
        self::assertSame($bytes, $client->getResponse()->getContent());
    }
}
