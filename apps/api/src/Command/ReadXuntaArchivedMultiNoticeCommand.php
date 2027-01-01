<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\OfficialData\XuntaArchivedNoticeReader;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:official:xunta:inspect-archived-multi', description: 'Inspect sections of one archived official Xunta bulletin locally for human review; no persistence or incident confirmation')]
final class ReadXuntaArchivedMultiNoticeCommand extends Command
{
    public function __construct(private readonly XuntaArchivedNoticeReader $reader)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('url', InputArgument::REQUIRED, 'Exact official Galician Xunta bulletin URL');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $url = $input->getArgument('url');
            if (!\is_string($url)) {
                throw new \InvalidArgumentException('Expected one official bulletin URL.');
            }
            $result = $this->reader->inspectMulti($url);
            $output->writeln(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        } catch (\Throwable) {
            $output->writeln('{"status":"unavailable_or_review_required"}');

            return Command::FAILURE;
        }
    }
}
