<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Geocoding;

use App\Service\Geocoding\GeocodingService;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

final class GeocodingServiceTest extends TestCase
{
    public function testUnknownCoordinatesDoNotQueryDatabase(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('fetchAllAssociative');
        self::assertNull((new GeocodingService($connection))->resolve(89, -8)['source_version']);
    }

    public function testUnknownWhenDatabaseUnavailable(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchAllAssociative')->willThrowException(new \RuntimeException('Synthetic outage'));
        self::assertSame(['municipality' => '', 'province' => '', 'source_version' => null], (new GeocodingService($connection))->resolve(42.8, -8));
    }
}
