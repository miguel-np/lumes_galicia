<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\CitizenReport;
use App\Entity\User;

final readonly class ReportModeratedEvent
{
    public function __construct(
        public CitizenReport $report,
        public User $moderator,
        public string $action,
    ) {
    }
}
