<?php

declare(strict_types=1);

namespace App\Service\OfficialData;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class XuntaLocalSandboxGuard
{
    public function __construct(
        private Connection $connection,
        #[Autowire('%kernel.environment%')]
        private string $environment,
    ) {
    }

    public function assertLocalSandbox(): void
    {
        $params = $this->connection->getParams();
        $database = $params['dbname'] ?? null;
        if (!\in_array($this->environment, ['dev', 'test'], true)
            || !\in_array($params['host'] ?? null, ['127.0.0.1', 'localhost', '::1'], true)
            || !\is_string($database) || !(str_ends_with($database, '_test') || str_ends_with($database, '_xunta_sandbox'))) {
            throw new \LogicException('Xunta evidence requires a dedicated local sandbox database.');
        }
        if ($database !== $this->connection->fetchOne('SELECT current_database()')) {
            throw new \LogicException('Xunta sandbox database identity mismatch.');
        }
    }
}
