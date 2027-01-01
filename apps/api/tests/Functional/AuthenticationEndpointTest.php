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
}
