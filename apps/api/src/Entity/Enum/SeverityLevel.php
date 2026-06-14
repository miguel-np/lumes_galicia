<?php

declare(strict_types=1);

namespace App\Entity\Enum;

enum SeverityLevel: string
{
    case LOW      = 'low';
    case MEDIUM   = 'medium';
    case HIGH     = 'high';
    case CRITICAL = 'critical';

    public function label(): string
    {
        return match ($this) {
            self::LOW      => 'Baixo',
            self::MEDIUM   => 'Medio',
            self::HIGH     => 'Alto',
            self::CRITICAL => 'Crítico',
        };
    }

    public function numericValue(): int
    {
        return match ($this) {
            self::LOW      => 1,
            self::MEDIUM   => 2,
            self::HIGH     => 3,
            self::CRITICAL => 4,
        };
    }
}
