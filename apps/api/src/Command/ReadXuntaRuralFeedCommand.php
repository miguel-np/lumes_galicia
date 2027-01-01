<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\OfficialData\XuntaRuralFeedReader;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:official:xunta:read-rural-feed', description: 'Validate the partial official Xunta Medio Rural RSS locally; no persistence or incident confirmation')]
final class ReadXuntaRuralFeedCommand extends Command
{
    public function __construct(private readonly XuntaRuralFeedReader $reader)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $result = $this->reader->read();
            $output->writeln(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        } catch (\Throwable) {
            $output->writeln('{"status":"unavailable"}');

            return Command::FAILURE;
        }
    }
}
