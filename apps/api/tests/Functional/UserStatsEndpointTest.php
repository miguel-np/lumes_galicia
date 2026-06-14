<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class UserStatsEndpointTest extends WebTestCase
{
    use AuthenticationHelperTrait;

    protected function tearDown(): void
    {
        parent::tearDown();

        $kernel = static::bootKernel();
        /** @var EntityManagerInterface $em */
        $em = $kernel->getContainer()->get(EntityManagerInterface::class);

        $em->createQuery('DELETE FROM App\Entity\UserReputation')->execute();
        $em->createQuery('DELETE FROM App\Entity\User')->execute();
    }

    private function requestWithToken(KernelBrowser $client, string $method, string $uri): void
    {
        $token = $this->authenticateAsModerator($client);

        $client->request($method, $uri, [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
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
        $user = $this->createModeratorUser();

        $client = static::createClient();
        $this->requestWithToken($client, 'GET', '/api/users/' . $user->getId()->toRfc4122() . '/stats');

        self::assertResponseStatusCodeSame(200);

        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('totalReports', $data);
        self::assertArrayHasKey('validatedReports', $data);
        self::assertArrayHasKey('rejectedReports', $data);
        self::assertArrayHasKey('reputationScore', $data);
    }

    public function testItReturnsDefaultValuesForNewUser(): void
    {
        $user = $this->createModeratorUser();

        $client = static::createClient();
        $this->requestWithToken($client, 'GET', '/api/users/' . $user->getId()->toRfc4122() . '/stats');

        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(0, $data['totalReports']);
        self::assertSame(0, $data['validatedReports']);
        self::assertSame(0, $data['rejectedReports']);
    }

    public function testItReturnsCorrectContentType(): void
    {
        $user = $this->createModeratorUser();

        $client = static::createClient();
        $this->requestWithToken($client, 'GET', '/api/users/' . $user->getId()->toRfc4122() . '/stats');

        self::assertResponseHeaderSame('content-type', 'application/json');
    }
}
