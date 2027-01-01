<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\IngestionDiagnostics;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:diagnostics:ingestion', description: 'Read local persisted thermal-source freshness and queue aggregates')]
final class IngestionDiagnosticsCommand extends Command
{
    public function __construct(private readonly IngestionDiagnostics $diagnostics)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $output->writeln(json_encode($this->diagnostics->snapshot(), JSON_THROW_ON_ERROR));

            return Command::SUCCESS;
        } catch (\Throwable) {
            $output->writeln('{"status":"unavailable"}');

            return Command::FAILURE;
        }
    }
}
