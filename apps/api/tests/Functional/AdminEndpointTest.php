<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class AdminEndpointTest extends WebTestCase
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
            'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testItReturnsDashboardMetrics(): void
    {
        $client = static::createClient();
        $token = $this->authenticateAsAdmin($client);

        $client->request('GET', '/api/admin/dashboard', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
        ]);

        self::assertResponseStatusCodeSame(200);

        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertArrayHasKey('total_users', $data);
        self::assertArrayHasKey('total_reports', $data);
        self::assertArrayHasKey('pending_reviews', $data);
    }

    public function testItListsUsersWithPagination(): void
    {
        $client = static::createClient();
        $token = $this->authenticateAsAdmin($client);

        $client->request('GET', '/api/admin/users', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
        ]);

        self::assertResponseStatusCodeSame(200);

        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertArrayHasKey('items', $data);
        self::assertIsArray($data['items']);
        self::assertArrayHasKey('total', $data);
        self::assertArrayHasKey('page', $data);
    }
}
