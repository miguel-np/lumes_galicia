<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Geocoding\MunicipalBoundaryImporter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:geo:import', description: 'Import verified local IET municipal boundaries without network access')]
final class ImportMunicipalBoundariesCommand extends Command
{
    public function __construct(private readonly MunicipalBoundaryImporter $importer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('file', InputArgument::REQUIRED, 'Verified offline GeoJSON');
        $this->addArgument('sha256', InputArgument::REQUIRED, 'Expected SHA-256 of exactly this file');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $file = $input->getArgument('file');
            $sha256 = $input->getArgument('sha256');
            if (!is_string($file) || !is_string($sha256)) {
                return Command::INVALID;
            }
            $count = $this->importer->import($file, $sha256);
            $output->writeln(sprintf('Imported %d municipalities.', $count));

            return Command::SUCCESS;
        } catch (\Throwable) {
            $output->writeln('<error>Municipal dataset rejected; previous data retained.</error>');

            return Command::FAILURE;
        }
    }
}
