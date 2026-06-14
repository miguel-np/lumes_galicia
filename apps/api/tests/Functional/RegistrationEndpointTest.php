<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

class RegistrationEndpointTest extends WebTestCase
{
    private function validRegistrationPayload(): array
    {
        return [
            'email'    => 'test_' . Uuid::v4()->toRfc4122() . '@lumesgalicia.local',
            'password' => 'securePassword123',
        ];
    }

    private function postRegistration(KernelBrowser $client, array $payload): void
    {
        $client->request('POST', '/api/auth/register', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode($payload, JSON_THROW_ON_ERROR));
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        $kernel = static::bootKernel();
        /** @var EntityManagerInterface $em */
        $em = $kernel->getContainer()->get(EntityManagerInterface::class);

        $em->createQuery('DELETE FROM App\Entity\ModerationQueue')->execute();
        $em->createQuery('DELETE FROM App\Entity\AuditEvent')->execute();
        $em->createQuery('DELETE FROM App\Entity\CitizenReport')->execute();
        $em->createQuery('DELETE FROM App\Entity\UserReputation')->execute();
        $em->createQuery('DELETE FROM App\Entity\User')->execute();
    }

    public function testItRegistersNewUser(): void
    {
        $client = static::createClient();
        $this->postRegistration($client, $this->validRegistrationPayload());

        self::assertResponseStatusCodeSame(201);

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('id', $data);
        $this->assertArrayHasKey('email', $data);
        $this->assertArrayHasKey('message', $data);
        $this->assertNotEmpty($data['id']);
        $this->assertSame('Usuario registrado correctamente', $data['message']);
    }

    public function testItRejectsDuplicateEmail(): void
    {
        $client  = static::createClient();
        $payload = $this->validRegistrationPayload();

        $this->postRegistration($client, $payload);
        self::assertResponseStatusCodeSame(201);

        $client->request('POST', '/api/auth/register', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode($payload, JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(409);

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('error', $data);
        $this->assertSame('Este email ya está registrado', $data['error']);
    }

    public function testItRejectsInvalidEmail(): void
    {
        $client = static::createClient();
        $this->postRegistration($client, [
            'email'    => 'not-an-email',
            'password' => 'securePassword123',
        ]);

        self::assertResponseStatusCodeSame(400);

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('error', $data);
        $this->assertSame('Error de validación', $data['error']);
        $this->assertArrayHasKey('violations', $data);
    }

    public function testItRejectsShortPassword(): void
    {
        $client = static::createClient();
        $this->postRegistration($client, [
            'email'    => 'valid@lumesgalicia.local',
            'password' => 'short',
        ]);

        self::assertResponseStatusCodeSame(400);

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('error', $data);
        $this->assertSame('Error de validación', $data['error']);
        $this->assertArrayHasKey('violations', $data);
    }

    public function testItRateLimitsRegistrations(): void
    {
        $client = static::createClient();

        for ($i = 0; $i < 5; $i++) {
            $client->request('POST', '/api/auth/register', [], [], [
                'CONTENT_TYPE' => 'application/json',
            ], json_encode($this->validRegistrationPayload(), JSON_THROW_ON_ERROR));
        }

        $client->request('POST', '/api/auth/register', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode($this->validRegistrationPayload(), JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(429);

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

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
