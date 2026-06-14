<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\CitizenReport;

final readonly class ReportSubmittedEvent
{
    public function __construct(
        public CitizenReport $report,
    ) {
    }
}
