<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\XuntaArchivedEvidenceStore;
use App\Service\OfficialData\XuntaArchivedNoticeReader;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:official:xunta:ingest-archived-evidence', description: 'Store one reviewed archived Xunta document in a local sandbox, without inferring incident identity or current status')]
final class IngestXuntaArchivedEvidenceCommand extends Command
{
    public function __construct(private readonly XuntaArchivedNoticeReader $reader, private readonly XuntaArchivedEvidenceStore $store)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('url', InputArgument::REQUIRED, 'Exact official Galician Xunta notice URL');
        $this->addOption('multi', null, InputOption::VALUE_NONE, 'Inspect a multi-incident bulletin for review');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $url = $input->getArgument('url');
            if (!\is_string($url)) {
                throw new \InvalidArgumentException('Expected an official archived URL.');
            }
            $this->store->assertLocalSandbox();
            if ($input->getOption('multi')) {
                $document = $this->reader->inspectMultiDocument($url);
                $result = $this->store->recordMulti($document['raw'], $url, new \DateTimeImmutable($document['result']['retrieved_at']));
            } else {
                $document = $this->reader->readDocument($url);
                $result = $this->store->recordSingle($document['raw'], $url, new \DateTimeImmutable($document['result']['retrieved_at']));
            }
            $status = $result['inserted'] ? 'stored' : 'already_present';
            unset($result['inserted']);
            $output->writeln(json_encode(['status' => $status] + $result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        } catch (\Throwable) {
            $output->writeln('{"status":"unavailable_or_review_required"}');

            return Command::FAILURE;
        }
    }
}
