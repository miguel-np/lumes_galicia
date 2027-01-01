<?php

declare(strict_types=1);

namespace App\Service;

final class FirmsUnavailableException extends \RuntimeException
{
    public function __construct(public readonly string $state = 'unavailable')
    {
        parent::__construct('Satellite thermal detection source is not available.');
    }
}
