<?php

declare(strict_types=1);

namespace App\Message\Command;

use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;

readonly class PostPublicationWatchCommand
{
    public function __construct(
        public Uuid $reportId,
        public DateTimeImmutable $publishedAt,
    ) {
    }
}
