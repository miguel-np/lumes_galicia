<?php

declare(strict_types=1);

namespace App\Entity\Enum;

enum ModerationStatus: string
{
    case PENDING   = 'pending';
    case IN_REVIEW = 'in_review';
    case APPROVED  = 'approved';
    case REJECTED  = 'rejected';
}
