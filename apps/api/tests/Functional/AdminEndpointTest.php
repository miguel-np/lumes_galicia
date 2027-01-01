<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

class AdminEndpointTest extends IsolatedWebTestCase
{
    use AuthenticationHelperTrait;

    private function authenticateAsAdmin(KernelBrowser $client): string
    {
        return $this->authenticateAsModerator($client, email: 'admin@test.lumesgalicia.local', password: 'admin123', roles: ['ROLE_ADMIN']);
    }

    public function testItRequiresAuthentication(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/admin/dashboard');

        self::assertResponseStatusCodeSame(401);
    }

    public function testItRequiresAdminRole(): void
    {
        $client = static::createClient();
        $token = $this->authenticateAsModerator($client);

        $client->request('GET', '/api/admin/dashboard', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testItReturnsDashboardMetrics(): void
    {
        $client = static::createClient();
        $token = $this->authenticateAsAdmin($client);

        $client->request('GET', '/api/admin/dashboard', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
        ]);

        self::assertResponseStatusCodeSame(200);

        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertArrayHasKey('total_users', $data);
        self::assertArrayHasKey('total_reports', $data);
        self::assertArrayHasKey('pending_reviews', $data);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidPagination(): iterable
    {
        yield 'zero limit' => ['limit=0'];
        yield 'negative limit' => ['limit=-1'];
        yield 'invalid limit' => ['limit=abc'];
        yield 'fractional limit' => ['limit=1.5'];
        yield 'overflowing limit' => ['limit=999999999999999999999999'];
        yield 'array limit' => ['limit%5B%5D=10'];
        yield 'zero page' => ['page=0'];
        yield 'negative page' => ['page=-1'];
        yield 'invalid page' => ['page=abc'];
        yield 'array page' => ['page%5B%5D=1'];
        yield 'overflowing page' => ['page=999999999999999999999999'];
    }

    #[DataProvider('invalidPagination')]
    public function testInvalidPaginationIsRecoverable(string $query): void
    {
        $client = static::createClient();
        $token = $this->authenticateAsAdmin($client);
        $client->request('GET', '/api/admin/users?'.$query, [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);
        self::assertResponseStatusCodeSame(400);
        self::assertResponseHeaderSame('content-type', 'application/json');
        self::assertTrue($client->getResponse()->headers->hasCacheControlDirective('no-store'));
    }

    public function testPageBeyondTotalIsEmptyWithoutUnboundedOffset(): void
    {
        $client = static::createClient();
        $token = $this->authenticateAsAdmin($client);
        $client->request('GET', '/api/admin/users?page='.(string) PHP_INT_MAX.'&limit=100', [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame([], $data['items']);
        self::assertSame(1, $data['totalPages']);
        self::assertSame(PHP_INT_MAX, $data['page']);
    }

    public function testPrivateAdminListIsNotCachedAndMarksLegacyReputationInactive(): void
    {
        $client = static::createClient();
        $token = $this->authenticateAsAdmin($client);
        $client->request('GET', '/api/admin/users?limit=101', [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);
        self::assertResponseIsSuccessful();
        self::assertTrue($client->getResponse()->headers->hasCacheControlDirective('no-store'));
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(100, $data['limit']);
        self::assertArrayHasKey('reputationScore', $data['items'][0]);
        self::assertFalse($data['items'][0]['reputationActive']);
    }

    public function testDashboardIsNotCached(): void
    {
        $client = static::createClient();
        $token = $this->authenticateAsAdmin($client);
        $client->request('GET', '/api/admin/dashboard', [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);
        self::assertResponseIsSuccessful();
        self::assertTrue($client->getResponse()->headers->hasCacheControlDirective('no-store'));
    }

    public function testModeratorCannotReadPrivateAccountList(): void
    {
        $client = static::createClient();
        $token = $this->authenticateAsModerator($client);
        $client->request('GET', '/api/admin/users', [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testItListsUsersWithPagination(): void
    {
        $client = static::createClient();
        $token = $this->authenticateAsAdmin($client);

        $client->request('GET', '/api/admin/users', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
        ]);

        self::assertResponseStatusCodeSame(200);

        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertArrayHasKey('items', $data);
        self::assertIsArray($data['items']);
        self::assertArrayHasKey('total', $data);
        self::assertArrayHasKey('page', $data);
    }
}
