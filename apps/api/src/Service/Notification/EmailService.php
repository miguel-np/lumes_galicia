<?php

declare(strict_types=1);

namespace App\Service\Notification;

use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Twig\Environment;

final readonly class EmailService implements EmailServiceInterface
{
    public function __construct(
        private MailerInterface $mailer,
        private Environment $twig,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function sendRegistrationConfirmation(string $toEmail, string $userId): void
    {
        $html = $this->twig->render('emails/registration_confirmation.html.twig', [
            'email' => $toEmail,
            'userId' => $userId,
        ]);

        $email = (new Email())
            ->from('no-reply@lumegalicia.gal')
            ->to($toEmail)
            ->subject('Conta creada — Lume Galicia')
            ->html($html);

        try {
            $this->mailer->send($email);
            $this->logger?->info('EmailService: registration confirmation sent to {email}', ['email' => $toEmail]);
        } catch (\Throwable $e) {
            $this->logger?->error('EmailService: failed to send registration email: {message}', [
                'message' => $e->getMessage(),
            ]);
        }
    }

    public function sendReportStatusUpdate(string $toEmail, string $reportId, string $status, ?string $notes = null): void
    {
        $html = $this->twig->render('emails/report_status_update.html.twig', [
            'reportId' => $reportId,
            'status' => $status,
            'notes' => $notes,
        ]);

        $email = (new Email())
            ->from('no-reply@lumegalicia.gal')
            ->to($toEmail)
            ->subject('Actualización do teu reporte — Lume Galicia')
            ->html($html);

        try {
            $this->mailer->send($email);
            $this->logger?->info('EmailService: status update sent for report {reportId}', ['reportId' => $reportId]);
        } catch (\Throwable $e) {
            $this->logger?->error('EmailService: failed to send status update: {message}', [
                'message' => $e->getMessage(),
            ]);
        }
    }
}
