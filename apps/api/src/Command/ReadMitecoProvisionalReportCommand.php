<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\OfficialData\MitecoProvisionalReportReader;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:official:miteco:read-provisional-report', description: 'Validate the provisional MITECO Galicia aggregate locally; it does not confirm current incidents')]
final class ReadMitecoProvisionalReportCommand extends Command
{
    public function __construct(private readonly MitecoProvisionalReportReader $reader)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $output->writeln(json_encode($this->reader->read(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        } catch (\Throwable) {
            $output->writeln('{"status":"unavailable","current_incident_status":"not_established"}');

            return Command::FAILURE;
        }
    }
}
