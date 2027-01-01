<?php

declare(strict_types=1);

namespace App\Tests\Functional;

final class AuthenticationEndpointTest extends IsolatedWebTestCase
{
    use AuthenticationHelperTrait;

    public function testLoginAndRefreshProduceUsableModeratorToken(): void
    {
        $client = static::createClient();
        $email = 'refresh-test@example.invalid';
        $password = 'synthetic-password-for-functional-test';
        $this->createModeratorUser($email, $password);

        $client->jsonRequest('POST', '/api/auth/login', ['email' => $email, 'password' => $password]);
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsString($data['token']);
        self::assertIsString($data['refresh_token']);
        $client->jsonRequest('POST', '/api/auth/refresh', ['refresh_token' => $data['refresh_token']]);
        self::assertResponseIsSuccessful();
        $refreshed = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsString($refreshed['token']);
        $client->request('GET', '/api/moderator/queue', [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$refreshed['token']]);
        self::assertResponseIsSuccessful();
    }

    public function testRejectsInvalidRefreshToken(): void
    {
        $client = static::createClient();
        $client->jsonRequest('POST', '/api/auth/refresh', ['refresh_token' => 'invalid-test-token']);
        self::assertResponseStatusCodeSame(401);
    }

    public function testLoginAndRefreshCarryStableAccountUuidAndExpiry(): void
    {
        $client = static::createClient();
        $email = 'account-uuid-test@example.invalid';
        $password = 'synthetic-password-for-functional-test';
        $user = $this->createModeratorUser($email, $password);
        $expectedId = $user->getId()->toRfc4122();
        $client->jsonRequest('POST', '/api/auth/login', ['email' => $email, 'password' => $password]);
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $token = $data['token'];
        $payload = json_decode((string) base64_decode(strtr(explode('.', $token)[1], '-_', '+/'), true), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($expectedId, $payload['sub'] ?? null);
        self::assertGreaterThan(time(), $payload['exp']);
        $client->request('GET', '/api/users/'.$expectedId.'/stats', [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);
        self::assertResponseIsSuccessful();
        $client->jsonRequest('POST', '/api/auth/refresh', ['refresh_token' => $data['refresh_token']]);
        self::assertResponseIsSuccessful();
        $refreshed = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $payload = json_decode((string) base64_decode(strtr(explode('.', $refreshed['token'])[1], '-_', '+/'), true), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($expectedId, $payload['sub'] ?? null);
    }

    /** @return array{token: string, refresh_token: string} */
    private function loginForRotation(\Symfony\Bundle\FrameworkBundle\KernelBrowser $client): array
    {
        $email = 'rotation-test@example.invalid';
        $password = 'synthetic-password-for-functional-test';
        $this->createModeratorUser($email, $password);
        $client->jsonRequest('POST', '/api/auth/login', ['email' => $email, 'password' => $password]);
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsString($data['token']);
        self::assertIsString($data['refresh_token']);

        return ['token' => $data['token'], 'refresh_token' => $data['refresh_token']];
    }

    public function testRefreshTokenIsHashedAndRotatedWithoutReplay(): void
    {
        $client = static::createClient();
        $data = $this->loginForRotation($client);
        $db = static::entityManager()->getConnection();
        $stored = $db->fetchOne('SELECT refresh_token FROM refresh_tokens WHERE username = :email', ['email' => 'rotation-test@example.invalid']);
        self::assertSame('sha256$'.hash('sha256', $data['refresh_token']), $stored);
        $client->jsonRequest('POST', '/api/auth/refresh', ['refresh_token' => $data['refresh_token']]);
        self::assertResponseIsSuccessful();
        $rotated = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertNotSame($data['refresh_token'], $rotated['refresh_token']);
        $client->jsonRequest('POST', '/api/auth/refresh', ['refresh_token' => $data['refresh_token']]);
        self::assertResponseStatusCodeSame(401);
        $client->jsonRequest('POST', '/api/auth/refresh', ['refresh_token' => $stored]);
        self::assertResponseStatusCodeSame(401);
        $client->jsonRequest('POST', '/api/auth/refresh', ['refresh_token' => $rotated['refresh_token']]);
        self::assertResponseIsSuccessful();
    }

    public function testRefreshCannotBePresentedInTheUrl(): void
    {
        $client = static::createClient();
        $data = $this->loginForRotation($client);
        $client->jsonRequest('POST', '/api/auth/refresh?refresh_token='.rawurlencode($data['refresh_token']), []);
        self::assertResponseStatusCodeSame(400);
        $client->jsonRequest('POST', '/api/auth/refresh', ['refresh_token' => $data['refresh_token']]);
        self::assertResponseIsSuccessful();
    }

    public function testRevocationIsIdempotentAndPreventsRefresh(): void
    {
        $client = static::createClient();
        $data = $this->loginForRotation($client);
        $client->jsonRequest('POST', '/api/auth/revoke', ['refresh_token' => $data['refresh_token']]);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('POST', '/api/auth/revoke', ['refresh_token' => $data['refresh_token']]);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('POST', '/api/auth/refresh', ['refresh_token' => $data['refresh_token']]);
        self::assertResponseStatusCodeSame(401);
    }

    public function testConcurrentRefreshIsRejectedWhileSameTokenIsLocked(): void
    {
        $client = static::createClient();
        $data = $this->loginForRotation($client);
        $key = 'lumes-refresh:'.hash('sha256', $data['refresh_token']);
        $other = \Doctrine\DBAL\DriverManager::getConnection(static::entityManager()->getConnection()->getParams());

        try {
            self::assertTrue((bool) $other->fetchOne('SELECT pg_try_advisory_lock(hashtextextended(:key, 91347))', ['key' => $key]));
            $client->jsonRequest('POST', '/api/auth/refresh', ['refresh_token' => $data['refresh_token']]);
            self::assertResponseStatusCodeSame(409);
            $client->jsonRequest('POST', '/api/auth/revoke', ['refresh_token' => $data['refresh_token']]);
            self::assertResponseStatusCodeSame(409);
            $other->fetchOne('SELECT pg_advisory_unlock(hashtextextended(:key, 91347))', ['key' => $key]);
            $client->jsonRequest('POST', '/api/auth/refresh', ['refresh_token' => $data['refresh_token']]);
            self::assertResponseIsSuccessful();
            $client->jsonRequest('POST', '/api/auth/refresh', ['refresh_token' => $data['refresh_token']]);
            self::assertResponseStatusCodeSame(401);
        } finally {
            $other->close();
        }
    }
}
