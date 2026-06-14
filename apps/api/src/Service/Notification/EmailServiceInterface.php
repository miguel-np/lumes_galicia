<?php

declare(strict_types=1);

namespace App\Service\Notification;

interface EmailServiceInterface
{
    public function sendRegistrationConfirmation(string $toEmail, string $userId): void;

    public function sendReportStatusUpdate(string $toEmail, string $reportId, string $status, ?string $notes = null): void;
}
