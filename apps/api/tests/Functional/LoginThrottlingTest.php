<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class LoginThrottlingTest extends IsolatedWebTestCase
{
    use AuthenticationHelperTrait;

    private function login(KernelBrowser $client, string $email, string $password, ?string $ip = null): void
    {
        $server = null === $ip ? [] : ['REMOTE_ADDR' => $ip];
        $client->jsonRequest('POST', '/api/auth/login', ['email' => $email, 'password' => $password], $server);
    }

    public function testWrongAndUnknownCredentialsFailIdenticallyBeforeThrottling(): void
    {
        $client = static::createClient();
        $this->createModeratorUser('known@example.invalid', 'synthetic-correct-password');
        $this->login($client, 'known@example.invalid', 'wrong-password');
        self::assertResponseStatusCodeSame(401);
        $known = $client->getResponse()->getContent();
        $this->login($client, 'unknown@example.invalid', 'wrong-password');
        self::assertResponseStatusCodeSame(401);
        self::assertSame($known, $client->getResponse()->getContent());
    }

    public function testFiveFailuresBlockEvenCorrectPasswordFromSameIdentityAndIp(): void
    {
        $client = static::createClient();
        $this->createModeratorUser('known@example.invalid', 'synthetic-correct-password');
        for ($i = 0; $i < 5; ++$i) {
            $this->login($client, 'known@example.invalid', 'wrong-password');
            self::assertResponseStatusCodeSame(401);
        }
        $this->login($client, 'known@example.invalid', 'synthetic-correct-password');
        self::assertResponseStatusCodeSame(429);
        self::assertGreaterThan(0, (int) $client->getResponse()->headers->get('retry-after'));
        self::assertStringNotContainsString('known@example.invalid', (string) $client->getResponse()->getContent());
        self::assertStringNotContainsString('synthetic-correct-password', (string) $client->getResponse()->getContent());
        $this->login($client, 'known@example.invalid', 'synthetic-correct-password', '198.19.1.11');
        self::assertResponseStatusCodeSame(200);
    }

    public function testUnknownIdentityIsThrottledTheSameWay(): void
    {
        $client = static::createClient();
        for ($i = 0; $i < 5; ++$i) {
            $this->login($client, 'unknown@example.invalid', 'wrong-password');
            self::assertResponseStatusCodeSame(401);
        }
        $this->login($client, 'unknown@example.invalid', 'wrong-password');
        self::assertResponseStatusCodeSame(429);
    }

    public function testSharedIpLimitBlocksTryingManyDistinctIdentities(): void
    {
        $client = static::createClient();
        for ($i = 0; $i < 25; ++$i) {
            $this->login($client, 'unknown'.$i.'@example.invalid', 'wrong-password');
            self::assertResponseStatusCodeSame(401);
        }
        $this->login($client, 'new-identity@example.invalid', 'wrong-password');
        self::assertResponseStatusCodeSame(429);
    }

    public function testSuccessfulLoginResetsOnlyLocalIdentityLimit(): void
    {
        $client = static::createClient();
        $this->createModeratorUser('known@example.invalid', 'synthetic-correct-password');
        for ($i = 0; $i < 4; ++$i) {
            $this->login($client, 'known@example.invalid', 'wrong-password');
            self::assertResponseStatusCodeSame(401);
        }
        $this->login($client, 'known@example.invalid', 'synthetic-correct-password');
        self::assertResponseStatusCodeSame(200);
        for ($i = 0; $i < 5; ++$i) {
            $this->login($client, 'known@example.invalid', 'wrong-password');
            self::assertResponseStatusCodeSame(401);
        }
        $this->login($client, 'known@example.invalid', 'wrong-password');
        self::assertResponseStatusCodeSame(429);
    }
}
