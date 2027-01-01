<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\IgeHistoricalSnapshotStore;
use App\Service\OfficialData\IgeHistoricalYearReader;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:official:ige:ingest-year', description: 'Store one verified IGE annual document in a local sandbox only')]
final class IngestIgeHistoricalYearCommand extends Command
{
    public function __construct(private readonly IgeHistoricalYearReader $reader, private readonly IgeHistoricalSnapshotStore $store)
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
            $this->store->assertLocalSandbox();
            $document = $this->reader->readDocument((int) $table, (int) $year);
            $result = $document['result'];
            $inserted = $this->store->record((int) $table, (int) $year, new \DateTimeImmutable($result['retrieved_at']), $document['raw']);
            unset($result['data']);
            $output->writeln(json_encode(['status' => $inserted ? 'stored' : 'already_present'] + $result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        } catch (\Throwable) {
            $output->writeln('{"status":"unavailable"}');

            return Command::FAILURE;
        }
    }
}
