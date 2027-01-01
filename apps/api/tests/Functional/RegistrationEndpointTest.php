<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Uid\Uuid;

class RegistrationEndpointTest extends IsolatedWebTestCase
{
    /**
     * @return array{email: string, password: string}
     */
    private function validRegistrationPayload(): array
    {
        return [
            'email' => 'test_'.Uuid::v4()->toRfc4122().'@lumesgalicia.local',
            'password' => 'securePassword123',
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function postRegistration(KernelBrowser $client, array $payload): void
    {
        $client->request('POST', '/api/auth/register', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode($payload, JSON_THROW_ON_ERROR));
    }

    public function testItRegistersNewUser(): void
    {
        $client = static::createClient();
        $this->postRegistration($client, $this->validRegistrationPayload());

        self::assertResponseStatusCodeSame(201);

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('id', $data);
        $this->assertArrayHasKey('email', $data);
        $this->assertArrayHasKey('message', $data);
        $this->assertNotEmpty($data['id']);
        $this->assertSame('Usuario registrado correctamente', $data['message']);
    }

    public function testItRejectsDuplicateEmail(): void
    {
        $client = static::createClient();
        $payload = $this->validRegistrationPayload();

        $this->postRegistration($client, $payload);
        self::assertResponseStatusCodeSame(201);

        $client->request('POST', '/api/auth/register', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode($payload, JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(409);

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('error', $data);
        $this->assertSame('Este email ya está registrado', $data['error']);
    }

    public function testItRejectsInvalidEmail(): void
    {
        $client = static::createClient();
        $this->postRegistration($client, [
            'email' => 'not-an-email',
            'password' => 'securePassword123',
        ]);

        self::assertResponseStatusCodeSame(400);

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('error', $data);
        $this->assertSame('Error de validación', $data['error']);
        $this->assertArrayHasKey('violations', $data);
    }

    public function testItRejectsShortPassword(): void
    {
        $client = static::createClient();
        $this->postRegistration($client, [
            'email' => 'valid@lumesgalicia.local',
            'password' => 'short',
        ]);

        self::assertResponseStatusCodeSame(400);

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('error', $data);
        $this->assertSame('Error de validación', $data['error']);
        $this->assertArrayHasKey('violations', $data);
    }

    public function testOversizedRegistrationIsRejectedBeforePasswordHashing(): void
    {
        $client = static::createClient();
        $this->postRegistration($client, ['email' => 'example@example.invalid', 'password' => str_repeat('x', 40000)]);
        self::assertResponseStatusCodeSame(413);
        $this->postRegistration($client, ['email' => 'example@example.invalid', 'password' => str_repeat('x', 4097)]);
        self::assertResponseStatusCodeSame(400);
        self::assertSame(0, (int) static::entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM users'));
    }

    public function testMalformedAndOverlongRegistrationFieldsAreRejected(): void
    {
        $client = static::createClient();
        $this->postRegistration($client, ['email' => ['x'], 'password' => ['y']]);
        self::assertResponseStatusCodeSame(400);
        $longEmail = str_repeat('a', 50).'@'.str_repeat('b', 60).'.'.str_repeat('c', 60).'.example.invalid';
        $this->postRegistration($client, ['email' => $longEmail, 'password' => 'fixture-only-passphrase']);
        self::assertResponseStatusCodeSame(400);
        self::assertSame(0, (int) static::entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM users'));
    }

    public function testStaleDuplicateLookupStillReturnsConflictOnRealUniqueConstraint(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $payload = $this->validRegistrationPayload();
        $user = new \App\Entity\User();
        $user->setEmail($payload['email']);
        $user->setPassword('unused-fixture-hash');
        $em = static::entityManager();
        $em->persist($user);
        $em->flush();
        $repo = $this->createMock(\App\Repository\UserRepository::class);
        $repo->method('findOneByEmail')->willReturn(null); // deterministic stale read before competing insert
        static::getContainer()->set(\App\Repository\UserRepository::class, $repo);
        $mail = $this->createMock(\App\Service\Notification\EmailServiceInterface::class);
        $mail->expects(self::never())->method('sendRegistrationConfirmation');
        static::getContainer()->set(\App\Service\Notification\EmailServiceInterface::class, $mail);
        $this->postRegistration($client, $payload);
        self::assertResponseStatusCodeSame(409);
    }

    public function testCommittedRegistrationRemainsSuccessfulWhenNotificationFails(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $mail = $this->createMock(\App\Service\Notification\EmailServiceInterface::class);
        $mail->expects(self::once())->method('sendRegistrationConfirmation')->willThrowException(new \RuntimeException('synthetic notification outage'));
        static::getContainer()->set(\App\Service\Notification\EmailServiceInterface::class, $mail);

        $this->postRegistration($client, $this->validRegistrationPayload());
        self::assertResponseStatusCodeSame(201);
        self::assertSame(1, (int) static::entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM users'));
    }

    public function testRegistrationLimitDoesNotConsumeAnonymousReportQuota(): void
    {
        $client = static::createClient();
        for ($i = 0; $i < 5; ++$i) {
            $this->postRegistration($client, $this->validRegistrationPayload());
            self::assertResponseStatusCodeSame(201);
        }
        $this->postRegistration($client, $this->validRegistrationPayload());
        self::assertResponseStatusCodeSame(429);

        $client->jsonRequest('POST', '/api/reports', [
            'latitude' => 42.88, 'longitude' => -8.54,
            'phone_hash' => 'isolated-registration-report-fixture',
            'severity' => 'medium', 'description' => 'Synthetic local report',
        ]);
        self::assertResponseStatusCodeSame(201);
    }

    public function testItRateLimitsRegistrations(): void
    {
        $client = static::createClient();

        for ($i = 0; $i < 5; ++$i) {
            $client->request('POST', '/api/auth/register', [], [], [
                'CONTENT_TYPE' => 'application/json',
            ], json_encode($this->validRegistrationPayload(), JSON_THROW_ON_ERROR));
        }

        $client->request('POST', '/api/auth/register', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode($this->validRegistrationPayload(), JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(429);

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('error', $data);
        $this->assertStringContainsString('Demasiadas solicitudes', $data['error']);
    }

    public function testItReturnsJsonContentType(): void
    {
        $client = static::createClient();
        $this->postRegistration($client, $this->validRegistrationPayload());

        self::assertResponseStatusCodeSame(201);
        self::assertResponseHeaderSame('content-type', 'application/json');
    }
}
