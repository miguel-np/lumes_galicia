<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CitizenReport;
use App\Entity\Enum\ModerationStatus;
use App\Entity\Enum\SeverityLevel;
use App\Entity\ModerationQueue;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

trait AuthenticationHelperTrait
{
    private function fixtureEmail(string $email): string
    {
        if ('moderator@test.lumesgalicia.local' !== $email) {
            return $email;
        }

        return 'moderator+'.substr(hash('sha256', static::class.':'.$this->name()), 0, 16).'@test.lumesgalicia.local';
    }

    /** @param list<string> $roles */
    protected function createModeratorUser(string $email = 'moderator@test.lumesgalicia.local', string $password = 'moderator123', array $roles = ['ROLE_MODERATOR']): User
    {
        $email = $this->fixtureEmail($email);
        $container = static::getContainer();

        /** @var UserPasswordHasherInterface $passwordHasher */
        $passwordHasher = $container->get(UserPasswordHasherInterface::class);

        $user = new User();
        $user->setEmail($email);
        $user->setPassword($passwordHasher->hashPassword($user, $password));
        $user->setRoles($roles);

        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);
        $em->persist($user);
        $em->flush();

        return $user;
    }

    /** @param list<string> $roles */
    protected function authenticateAsModerator(KernelBrowser $client, string $email = 'moderator@test.lumesgalicia.local', string $password = 'moderator123', array $roles = ['ROLE_MODERATOR']): string
    {
        $email = $this->fixtureEmail($email);
        $em = static::entityManager();
        $existing = $em->getRepository(User::class)->findOneBy(['email' => $email]);
        if (null === $existing) {
            $this->createModeratorUser($email, $password, $roles);
        }

        $client->request('POST', '/api/auth/login', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([
            'email' => $email,
            'password' => $password,
        ], JSON_THROW_ON_ERROR));

        $response = $client->getResponse();

        if (200 !== $response->getStatusCode()) {
            throw new \RuntimeException('Authentication failed: '.$response->getContent());
        }

        /** @var array{token: string} $data */
        $data = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        return $data['token'];
    }

    /** @return array{report: CitizenReport, queueItem: ModerationQueue} */
    protected function createReportWithQueueItem(): array
    {
        $container = static::getContainer();

        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);

        $report = new CitizenReport();
        $report->setReporterPhoneHash(hash('sha256', '987654321'));
        $report->setReportedLatitude(42.8778);
        $report->setReportedLongitude(-8.5472);
        $report->setSeverityLevel(SeverityLevel::HIGH);
        $report->setReportDescription('Lume avistado preto da estrada');
        $report->setTechnicalScore(0.85);

        $em->persist($report);
        $em->flush();

        $queueItem = new ModerationQueue();
        $queueItem->setReport($report);
        $queueItem->setStatus(ModerationStatus::PENDING);
        $queueItem->setPriority(SeverityLevel::HIGH->numericValue());

        $em->persist($queueItem);
        $em->flush();

        return [
            'report' => $report,
            'queueItem' => $queueItem,
        ];
    }
}
