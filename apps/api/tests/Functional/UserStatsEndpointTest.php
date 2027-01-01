<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;

class UserStatsEndpointTest extends IsolatedWebTestCase
{
    use AuthenticationHelperTrait;

    private function requestWithToken(KernelBrowser $client, string $method, string $uri): void
    {
        $token = $this->authenticateAsModerator($client);

        $client->request($method, $uri, [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
        ]);
    }

    public function testItRequiresAuthentication(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/users/00000000-0000-0000-0000-000000000000/stats');
        self::assertResponseStatusCodeSame(401);
    }

    public function testItReturnsNotFoundForNonexistentUser(): void
    {
        $client = static::createClient();
        $this->requestWithToken($client, 'GET', '/api/users/00000000-0000-0000-0000-000000000000/stats');
        self::assertResponseStatusCodeSame(404);
    }

    public function testItReturnsStatsForExistingUser(): void
    {
        $client = static::createClient();
        $user = $this->createModeratorUser();

        $this->requestWithToken($client, 'GET', '/api/users/'.$user->getId()->toRfc4122().'/stats');

        self::assertResponseStatusCodeSame(200);

        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('totalReports', $data);
        self::assertArrayHasKey('validatedReports', $data);
        self::assertArrayHasKey('rejectedReports', $data);
        self::assertArrayHasKey('reputationScore', $data);
        self::assertFalse($data['reputationActive']);
    }

    public function testItReturnsDefaultValuesForNewUser(): void
    {
        $client = static::createClient();
        $user = $this->createModeratorUser();

        $this->requestWithToken($client, 'GET', '/api/users/'.$user->getId()->toRfc4122().'/stats');

        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(0, $data['totalReports']);
        self::assertSame(0, $data['validatedReports']);
        self::assertSame(0, $data['rejectedReports']);
    }

    public function testItReturnsCorrectContentType(): void
    {
        $client = static::createClient();
        $user = $this->createModeratorUser();

        $this->requestWithToken($client, 'GET', '/api/users/'.$user->getId()->toRfc4122().'/stats');

        self::assertResponseHeaderSame('content-type', 'application/json');
    }

    public function testModeratorCannotReadAnotherUsersStats(): void
    {
        $client = static::createClient();
        $other = $this->createModeratorUser('other-stats@test.lumesgalicia.local');
        $this->requestWithToken($client, 'GET', '/api/users/'.$other->getId()->toRfc4122().'/stats');
        self::assertResponseStatusCodeSame(404);
    }

    public function testAdministratorCanReadStats(): void
    {
        $client = static::createClient();
        $other = $this->createModeratorUser('other-stats@test.lumesgalicia.local');
        $token = $this->authenticateAsModerator($client, 'admin-stats@test.lumesgalicia.local', 'moderator123', ['ROLE_ADMIN']);
        $client->request('GET', '/api/users/'.$other->getId()->toRfc4122().'/stats', [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);
        self::assertResponseStatusCodeSame(200);
    }
}
