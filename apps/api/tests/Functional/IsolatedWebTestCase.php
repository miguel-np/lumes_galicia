<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class IsolatedWebTestCase extends WebTestCase
{
    private static int $clientCounter = 0;

    /**
     * @param array<string, mixed> $options
     * @param array<string, mixed> $server
     */
    protected static function createClient(array $options = [], array $server = []): KernelBrowser
    {
        $index = ++self::$clientCounter;
        $client = parent::createClient($options, $server + ['REMOTE_ADDR' => sprintf('198.18.%d.%d', intdiv($index, 254), ($index % 254) + 1)]);
        $em = static::entityManager();
        $connection = $em->getConnection();
        $params = $connection->getParams();
        $database = (string) $connection->fetchOne('SELECT current_database()');
        if ('test' !== static::$kernel?->getEnvironment() || !str_ends_with($database, '_test') || !in_array($params['host'] ?? null, ['127.0.0.1', 'localhost'], true)) {
            throw new \LogicException('Functional tests require a dedicated loopback test database.');
        }
        $connection->executeStatement('TRUNCATE TABLE xunta_archived_retrievals, xunta_archived_evidence, xunta_rural_feed_retrievals, xunta_rural_feed_snapshots, ige_historical_retrievals, ige_historical_snapshots, post_publication_checks, firms_source_snapshots, fire_detections, moderation_queues, audit_events, audit_identities, citizen_reports, user_reputations, users, municipality_risks, municipal_boundaries, refresh_tokens, messenger_messages RESTART IDENTITY CASCADE');

        return $client;
    }

    protected static function entityManager(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        if (!$em instanceof EntityManagerInterface) {
            throw new \LogicException('Functional tests require an entity manager');
        }

        return $em;
    }
}
