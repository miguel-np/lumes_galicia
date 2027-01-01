<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CitizenReport;
use App\Entity\Enum\ValidationStatus;
use App\Message\Command\PostPublicationWatchCommand;
use App\Service\Scoring\ImageScoringServiceInterface;
use App\Service\Storage\S3StorageServiceInterface;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Messenger\MessageBusInterface;

final class PostPublicationReviewWorkerTest extends IsolatedWebTestCase
{
    use AuthenticationHelperTrait;
    use DoctrineMessengerWorkerTrait;

    public function testRealApprovalSchedulesOneDurableDelayedDoctrineMessage(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $this->realTransport('post_publication_watcher');
        $client->jsonRequest('POST', '/api/reports', [
            'latitude' => 42.8,
            'longitude' => -8.5,
            'phone_hash' => 'synthetic-schedule',
            'severity' => 'medium',
            'description' => 'Synthetic local review schedule',
        ]);
        self::assertResponseStatusCodeSame(201);
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $reportId = $data['id'];
        $queueId = (string) static::entityManager()->getConnection()->fetchOne('SELECT id::text FROM moderation_queues WHERE report_id = CAST(? AS uuid)', [$reportId]);
        $token = $this->authenticateAsModerator($client);
        $headers = ['HTTP_AUTHORIZATION' => 'Bearer '.$token];
        $client->jsonRequest('POST', '/api/moderator/queue/'.$queueId.'/claim', [], $headers);
        self::assertResponseIsSuccessful();
        $client->jsonRequest('POST', '/api/moderator/queue/'.$queueId.'/review', ['action' => 'approve'], $headers);
        self::assertResponseIsSuccessful();

        $independent = DriverManager::getConnection(static::entityManager()->getConnection()->getParams());

        try {
            self::assertSame('validated', $independent->fetchOne('SELECT validation_status FROM citizen_reports WHERE id=CAST(? AS uuid)', [$reportId]));
            self::assertSame(1, (int) $independent->fetchOne("SELECT COUNT(*) FROM post_publication_checks WHERE status='scheduled' AND report_id=CAST(? AS uuid)", [$reportId]));
            self::assertSame(1, (int) $independent->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name='post_publication_watcher'"));
            $delay = $independent->fetchOne("SELECT EXTRACT(EPOCH FROM (available_at-created_at)) FROM messenger_messages WHERE queue_name='post_publication_watcher'");
            self::assertGreaterThanOrEqual(259199, (float) $delay);
            self::assertLessThanOrEqual(259201, (float) $delay);
            self::assertSame(0, (int) $independent->fetchOne('SELECT COUNT(*) FROM user_reputations'));
        } finally {
            $independent->close();
        }
    }

    public function testFailedRealDoctrineEnqueueLeavesPublicationUnapproved(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $this->realTransport('post_publication_watcher');
        $client->jsonRequest('POST', '/api/reports', [
            'latitude' => 42.8,
            'longitude' => -8.5,
            'phone_hash' => 'synthetic-failed-schedule',
            'severity' => 'medium',
            'description' => 'Synthetic local review schedule failure',
        ]);
        self::assertResponseStatusCodeSame(201);
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $reportId = $data['id'];
        $connection = static::entityManager()->getConnection();
        $queueId = (string) $connection->fetchOne('SELECT id::text FROM moderation_queues WHERE report_id=CAST(? AS uuid)', [$reportId]);
        $token = $this->authenticateAsModerator($client);
        $headers = ['HTTP_AUTHORIZATION' => 'Bearer '.$token];
        $client->jsonRequest('POST', '/api/moderator/queue/'.$queueId.'/claim', [], $headers);
        self::assertResponseIsSuccessful();
        $independent = DriverManager::getConnection($connection->getParams());
        $independent->executeStatement("CREATE FUNCTION synthetic_fail_watcher_insert() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'synthetic watcher transport failure'; END; $$");
        $independent->executeStatement("CREATE TRIGGER synthetic_fail_watcher_insert BEFORE INSERT ON messenger_messages FOR EACH ROW WHEN (NEW.queue_name='post_publication_watcher') EXECUTE FUNCTION synthetic_fail_watcher_insert()");

        try {
            $client->jsonRequest('POST', '/api/moderator/queue/'.$queueId.'/review', ['action' => 'approve'], $headers);
            self::assertResponseStatusCodeSame(503);
            self::assertSame('pending', $independent->fetchOne('SELECT validation_status FROM citizen_reports WHERE id=CAST(? AS uuid)', [$reportId]));
            self::assertSame(0, (int) $independent->fetchOne('SELECT COUNT(*) FROM post_publication_checks'));
            self::assertSame(0, (int) $independent->fetchOne('SELECT COUNT(*) FROM messenger_messages'));
        } finally {
            $independent->executeStatement('DROP TRIGGER synthetic_fail_watcher_insert ON messenger_messages');
            $independent->executeStatement('DROP FUNCTION synthetic_fail_watcher_insert()');
            $independent->close();
        }
    }

    /** @return iterable<string, array{ValidationStatus, bool, string}> */
    public static function watchCases(): iterable
    {
        yield 'pending' => [ValidationStatus::PENDING, false, 'obsolete'];
        yield 'rejected' => [ValidationStatus::REJECTED, false, 'obsolete'];
        yield 'stale publication' => [ValidationStatus::VALIDATED, false, 'obsolete'];
        yield 'current, unassessed publication' => [ValidationStatus::VALIDATED, true, 'completed'];
    }

    #[DataProvider('watchCases')]
    public function testRealWatcherConsumesCommandWithoutUnsafeReadOrFabricatedScore(ValidationStatus $status, bool $current, string $expectedCheck): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $container = static::getContainer();
        $transport = $this->realTransport('post_publication_watcher');
        $em = static::entityManager();

        $report = new CitizenReport();
        $report->setReporterPhoneHash(hash('sha256', 'synthetic-watcher'));
        $report->setReportedLatitude(42.8);
        $report->setReportedLongitude(-8.5);
        $report->setValidationStatus($status);
        $published = new \DateTimeImmutable('-4 days', new \DateTimeZone('UTC'));
        if (ValidationStatus::VALIDATED === $status) {
            $report->setPublishedAt($published);
        }
        $oldUpdate = $published->modify('+1 second');
        $report->setUpdatedAt($oldUpdate);
        $key = 'originals/2026/12/30/0189c5d5-6f33-7c1d-8ace-120000000001.jpg';
        $report->setPhotoS3Key($key);
        $em->persist($report);
        $em->flush();
        $id = $report->getId();

        $commandPublished = $current ? $published : $published->modify('-1 hour');
        $em->getConnection()->executeStatement("INSERT INTO post_publication_checks(report_id,published_at,due_at) VALUES(CAST(? AS uuid),CAST(? AS timestamptz),CAST(? AS timestamptz) + INTERVAL '72 hours')", [$id->toRfc4122(), $commandPublished->format(\DATE_ATOM), $commandPublished->format(\DATE_ATOM)]);

        $storage = $this->createMock(S3StorageServiceInterface::class);
        $storage->expects(self::never())->method('readOriginal');
        $container->set(S3StorageServiceInterface::class, $storage);
        $scoring = $this->createMock(ImageScoringServiceInterface::class);
        $scoring->expects(self::never())->method('scoreBytes');
        $container->set(ImageScoringServiceInterface::class, $scoring);

        /** @var MessageBusInterface $bus */
        $bus = $container->get(MessageBusInterface::class);
        $bus->dispatch(new PostPublicationWatchCommand($id, $commandPublished));
        $this->consumeExactlyOne('post_publication_watcher', $transport);
        self::assertSame($expectedCheck, $em->getConnection()->fetchOne('SELECT status FROM post_publication_checks WHERE report_id = CAST(? AS uuid)', [$id->toRfc4122()]));
        $em->clear();
        $saved = $em->getRepository(CitizenReport::class)->find($id);
        self::assertNotNull($saved);
        self::assertSame($status, $saved->getValidationStatus());
        self::assertNull($saved->getAiScore());
        self::assertNull($saved->getAiLabels());
        self::assertSame($oldUpdate->getTimestamp(), $saved->getUpdatedAt()->getTimestamp());
    }

    public function testLocalWatcherStoresOnlyLocalEvidenceAndIsIdempotent(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $container = static::getContainer();
        $transport = $this->realTransport('post_publication_watcher');
        $em = static::entityManager();
        $published = new \DateTimeImmutable('-4 days', new \DateTimeZone('UTC'));
        $report = new CitizenReport();
        $report->setReporterPhoneHash(hash('sha256', 'synthetic-local-review'));
        $report->setReportedLatitude(42.8);
        $report->setReportedLongitude(-8.5);
        $report->setValidationStatus(ValidationStatus::VALIDATED);
        $report->setCreatedAt($published);
        $report->setPublishedAt($published);
        $report->setUpdatedAt($published);
        $report->setPhotoS3Key('originals/2026/12/30/0189c5d5-6f33-7c1d-8ace-120000000001.jpg');
        $em->persist($report);
        $em->flush();
        $id = $report->getId();
        $parameters = [$id->toRfc4122(), $published->format(\DATE_ATOM), $published->format(\DATE_ATOM)];
        $em->getConnection()->executeStatement("INSERT INTO post_publication_checks(report_id,published_at,due_at) VALUES(CAST(? AS uuid),CAST(? AS timestamptz),CAST(? AS timestamptz) + INTERVAL '72 hours')", $parameters);
        foreach ([ValidationStatus::VALIDATED, ValidationStatus::PENDING] as $status) {
            $nearby = new CitizenReport();
            $nearby->setReporterPhoneHash(hash('sha256', 'synthetic-nearby-'.$status->value));
            $nearby->setReportedLatitude(42.8001);
            $nearby->setReportedLongitude(-8.5001);
            $nearby->setCreatedAt($published);
            $nearby->setValidationStatus($status);
            if (ValidationStatus::VALIDATED === $status) {
                $nearby->setPublishedAt($published);
            }
            $em->persist($nearby);
        }
        $em->flush();
        $instant = $published->format(\DATE_ATOM);
        $em->getConnection()->executeStatement("INSERT INTO fire_detections(detection_id,source,satellite,observed_at,latitude,longitude,frp,confidence,position,first_seen_at,last_seen_at) VALUES(?, 'VIIRS_NOAA20_NRT', 'NOAA-20', CAST(? AS timestamptz), 42.8001,-8.5001,1,'n',ST_SetSRID(ST_MakePoint(-8.5001,42.8001),4326)::geography,CAST(? AS timestamptz),CAST(? AS timestamptz))", [hash('sha256', 'stored-local-fixture'), $instant, $instant, $instant]);
        $storage = $this->createMock(S3StorageServiceInterface::class);
        $storage->expects(self::never())->method('readOriginal');
        $container->set(S3StorageServiceInterface::class, $storage);
        $scoring = $this->createMock(ImageScoringServiceInterface::class);
        $scoring->expects(self::never())->method('scoreBytes');
        $container->set(ImageScoringServiceInterface::class, $scoring);

        /** @var MessageBusInterface $bus */
        $bus = $container->get(MessageBusInterface::class);
        $bus->dispatch(new PostPublicationWatchCommand($id, $published));
        $this->consumeExactlyOne('post_publication_watcher', $transport);
        $result = $em->getConnection()->fetchAssociative('SELECT status,nearby_published_count,stored_firms_matches,checked_at FROM post_publication_checks WHERE report_id = CAST(? AS uuid)', [$id->toRfc4122()]);
        self::assertIsArray($result);
        self::assertSame('completed', $result['status']);
        self::assertSame(1, (int) $result['nearby_published_count']);
        self::assertSame(1, (int) $result['stored_firms_matches']);
        self::assertNotNull($result['checked_at']);
        $bus->dispatch(new PostPublicationWatchCommand($id, $published));
        $this->consumeExactlyOne('post_publication_watcher', $transport);
        self::assertSame($result, $em->getConnection()->fetchAssociative('SELECT status,nearby_published_count,stored_firms_matches,checked_at FROM post_publication_checks WHERE report_id = CAST(? AS uuid)', [$id->toRfc4122()]));
        $em->clear();
        $stored = $em->find(CitizenReport::class, $id);
        self::assertInstanceOf(CitizenReport::class, $stored);
        self::assertSame(ValidationStatus::VALIDATED, $stored->getValidationStatus());
        self::assertNull($stored->getAiScore());
        self::assertSame($published->getTimestamp(), $stored->getUpdatedAt()->getTimestamp());
    }

    public function testEarlyLocalReviewIsDeferredWithoutRecordingEvidence(): void
    {
        static::createClient();
        $em = static::entityManager();
        $report = new CitizenReport();
        $report->setReporterPhoneHash(hash('sha256', 'synthetic-early'));
        $report->setReportedLatitude(42.8);
        $report->setReportedLongitude(-8.5);
        $report->setValidationStatus(ValidationStatus::VALIDATED);
        $published = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $report->setPublishedAt($published);
        $em->persist($report);
        $em->flush();
        $id = $report->getId();
        $connection = $em->getConnection();
        $connection->executeStatement("INSERT INTO post_publication_checks(report_id,published_at,due_at) VALUES(CAST(? AS uuid),CAST(? AS timestamptz),CAST(? AS timestamptz) + INTERVAL '72 hours')", [$id->toRfc4122(), $published->format(\DATE_ATOM), $published->format(\DATE_ATOM)]);
        $handler = static::getContainer()->get(\App\Message\Handler\PostPublicationWatchHandler::class);
        self::assertInstanceOf(\App\Message\Handler\PostPublicationWatchHandler::class, $handler);

        try {
            $handler(new PostPublicationWatchCommand($id, $published));
            self::fail('Early check must be deferred');
        } catch (\Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException $exception) {
            self::assertGreaterThan(259190000, $exception->getRetryDelay());
            self::assertLessThanOrEqual(259200000, $exception->getRetryDelay());
        }
        $row = $connection->fetchAssociative('SELECT status,checked_at,nearby_published_count,stored_firms_matches FROM post_publication_checks WHERE report_id=CAST(? AS uuid)', [$id->toRfc4122()]);
        self::assertSame(['status' => 'scheduled', 'checked_at' => null, 'nearby_published_count' => null, 'stored_firms_matches' => null], $row);
    }

    public function testLocalReviewAfterIndependentWithdrawalIsMarkedObsolete(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $transport = $this->realTransport('post_publication_watcher');
        $em = static::entityManager();
        $report = new CitizenReport();
        $report->setReporterPhoneHash(hash('sha256', 'synthetic-withdrawal'));
        $report->setReportedLatitude(42.8);
        $report->setReportedLongitude(-8.5);
        $report->setValidationStatus(ValidationStatus::VALIDATED);
        $published = new \DateTimeImmutable('-4 days', new \DateTimeZone('UTC'));
        $report->setPublishedAt($published);
        $em->persist($report);
        $em->flush();
        $id = $report->getId();
        $em->getConnection()->executeStatement("INSERT INTO post_publication_checks(report_id,published_at,due_at) VALUES(CAST(? AS uuid),CAST(? AS timestamptz),CAST(? AS timestamptz) + INTERVAL '72 hours')", [$id->toRfc4122(), $published->format(\DATE_ATOM), $published->format(\DATE_ATOM)]);
        $independent = DriverManager::getConnection($em->getConnection()->getParams());

        try {
            $independent->executeStatement("UPDATE citizen_reports SET validation_status='rejected',published_at=NULL WHERE id=CAST(? AS uuid)", [$id->toRfc4122()]);
            $bus = static::getContainer()->get(MessageBusInterface::class);
            self::assertInstanceOf(MessageBusInterface::class, $bus);
            $bus->dispatch(new PostPublicationWatchCommand($id, $published));
            $this->consumeExactlyOne('post_publication_watcher', $transport);
            self::assertSame('obsolete', $independent->fetchOne('SELECT status FROM post_publication_checks WHERE report_id=CAST(? AS uuid)', [$id->toRfc4122()]));
            self::assertSame('rejected', $independent->fetchOne('SELECT validation_status FROM citizen_reports WHERE id=CAST(? AS uuid)', [$id->toRfc4122()]));
            self::assertNull($independent->fetchOne('SELECT published_at FROM citizen_reports WHERE id=CAST(? AS uuid)', [$id->toRfc4122()]));
        } finally {
            $independent->close();
        }
    }
}
