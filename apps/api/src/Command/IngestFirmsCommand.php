<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\FirmsIngestionService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:firms:ingest', description: 'Fetch and persist one NASA FIRMS area snapshot')]
final class IngestFirmsCommand extends Command
{
    public function __construct(private readonly FirmsIngestionService $ingestion)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('days', null, InputOption::VALUE_REQUIRED, 'Requested area days (1–5)', '1');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $days = $input->getOption('days');
        if (!is_string($days) || 1 !== preg_match('/^[1-5]$/D', $days)) {
            $output->writeln('<error>Days must be between 1 and 5.</error>');

            return Command::INVALID;
        }

        try {
            $status = $this->ingestion->ingest((int) $days);
        } catch (\Throwable) {
            $output->writeln('<error>FIRMS ingestion failed.</error>');

            return Command::FAILURE;
        }
        $output->writeln('FIRMS snapshot status: '.$status);

        return in_array($status, ['available', 'empty', 'superseded'], true) ? Command::SUCCESS : Command::FAILURE;
    }
}
