<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\OfficialData;

use App\Command\IngestIgeHistoricalYearCommand;
use App\Repository\IgeHistoricalSnapshotStore;
use App\Service\OfficialData\IgeHistoricalTableValidator;
use App\Service\OfficialData\IgeHistoricalYearContract;
use App\Service\OfficialData\IgeHistoricalYearReader;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;

final class IgeSnapshotSandboxGuardTest extends TestCase
{
    #[DataProvider('unsafeTargets')]
    public function testCommandRejectsUnsafeDatabaseBeforeNetworkOrDatabaseAccess(string $environment, string $host, string $database): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('getParams')->willReturn(['host' => $host, 'dbname' => $database]);
        $connection->expects(self::never())->method('fetchOne');
        $connection->expects(self::never())->method('executeStatement');
        $contract = new IgeHistoricalYearContract(new IgeHistoricalTableValidator());
        $store = new IgeHistoricalSnapshotStore($connection, $contract, $environment);
        $http = new MockHttpClient();
        $reader = new IgeHistoricalYearReader($http, $contract, $environment, new MockClock('2027-01-01T10:00:00Z'));
        $command = new CommandTester(new IngestIgeHistoricalYearCommand($reader, $store));
        self::assertSame(1, $command->execute(['table' => '238', 'year' => '2006']));
        self::assertSame(0, $http->getRequestsCount());
    }

    /** @return iterable<array{string,string,string}> */
    public static function unsafeTargets(): iterable
    {
        yield ['prod', '127.0.0.1', 'lumes_test'];
        yield ['test', 'example.invalid', 'lumes_test'];
        yield ['dev', '127.0.0.1', 'lumes'];
    }

    public function testConfiguredSandboxMustMatchActualDatabaseIdentity(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('getParams')->willReturn(['host' => '127.0.0.1', 'dbname' => 'lumes_test']);
        $connection->expects(self::once())->method('fetchOne')->with('SELECT current_database()')->willReturn('different_database');
        $connection->expects(self::never())->method('executeStatement');
        $store = new IgeHistoricalSnapshotStore($connection, new IgeHistoricalYearContract(new IgeHistoricalTableValidator()), 'test');
        $this->expectException(\LogicException::class);
        $store->assertLocalSandbox();
    }
}
