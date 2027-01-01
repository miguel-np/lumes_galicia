<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Notification;

use App\Service\Notification\EmailService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Twig\Environment;

final class EmailServiceTest extends TestCase
{
    public function testRegistrationTemplateFailureDoesNotLeakDetailsOrFailCommittedRegistration(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');
        $twig = $this->createMock(Environment::class);
        $twig->method('render')->willThrowException(new \RuntimeException('private@example.invalid synthetic rendering failure'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with('Registration notification unavailable');
        $logger->expects(self::never())->method('error');
        (new EmailService($mailer, $twig, $logger))->sendRegistrationConfirmation('private@example.invalid', 'fixture-id');
    }

    public function testNotificationTransportErrorsDoNotExposeRecipientOrException(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->willThrowException(new \RuntimeException('private@example.invalid synthetic transport failure'));
        $twig = $this->createMock(Environment::class);
        $twig->method('render')->willReturn('<p>Fixture</p>');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with('Report status notification unavailable');
        $logger->expects(self::never())->method('error');
        (new EmailService($mailer, $twig, $logger))->sendReportStatusUpdate('private@example.invalid', 'fixture-id', 'validated');
    }

    public function testSuccessfulRegistrationLogsNoRecipient(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send');
        $twig = $this->createMock(Environment::class);
        $twig->method('render')->willReturn('<p>Fixture</p>');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('info')->with('Registration notification sent');
        (new EmailService($mailer, $twig, $logger))->sendRegistrationConfirmation('private@example.invalid', 'fixture-id');
    }
}
