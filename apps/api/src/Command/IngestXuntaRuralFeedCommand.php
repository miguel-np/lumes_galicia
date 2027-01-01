<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\XuntaRuralFeedSnapshotStore;
use App\Service\OfficialData\XuntaRuralFeedReader;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:official:xunta:ingest-rural-feed', description: 'Store one partial RSS discovery snapshot in a local sandbox, no raw news or incident confirmation')]
final class IngestXuntaRuralFeedCommand extends Command
{
    public function __construct(private readonly XuntaRuralFeedReader $reader, private readonly XuntaRuralFeedSnapshotStore $store)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            // Validate destination before any HTTP request.
            $this->store->assertLocalSandbox();
            $document = $this->reader->readDocument();
            $result = $document['result'];
            $inserted = $this->store->record($document['raw'], new \DateTimeImmutable($result['retrieved_at']));
            $output->writeln(json_encode(['status' => $inserted ? 'stored' : 'already_present', 'candidate_count' => \count($result['candidates'])] + $result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        } catch (\Throwable) {
            $output->writeln('{"status":"unavailable"}');

            return Command::FAILURE;
        }
    }
}
