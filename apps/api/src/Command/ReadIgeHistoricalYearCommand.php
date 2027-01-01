<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\OfficialData\IgeHistoricalYearReader;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:official:ige:read-year', description: 'Validate one official public IGE year in local dev/test; no persistence')]
final class ReadIgeHistoricalYearCommand extends Command
{
    public function __construct(private readonly IgeHistoricalYearReader $reader)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('table', InputArgument::REQUIRED, 'IGE table 238 or 3726');
        $this->addArgument('year', InputArgument::REQUIRED, 'Completed four-digit year');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $table = $input->getArgument('table');
            $year = $input->getArgument('year');
            if (!\is_string($table) || !\in_array($table, ['238', '3726'], true) || !\is_string($year) || 1 !== preg_match('/\A[0-9]{4}\z/', $year)) {
                throw new \InvalidArgumentException('Unsupported IGE selection.');
            }
            $result = $this->reader->read((int) $table, (int) $year);
            $output->writeln(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        } catch (\Throwable) {
            $output->writeln('{"status":"unavailable"}');

            return Command::FAILURE;
        }
    }
}
