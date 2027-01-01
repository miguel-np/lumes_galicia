<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\XuntaRuralFeedAvailabilityView;
use App\Repository\XuntaRuralFeedSnapshotStore;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:official:xunta:rural-feed-status', description: 'Inspect the latest successful local RSS evidence retrieval without network or incident claims')]
final class ReadXuntaRuralFeedAvailabilityCommand extends Command
{
    public function __construct(
        private readonly XuntaRuralFeedAvailabilityView $view,
        private readonly XuntaRuralFeedSnapshotStore $store,
        private readonly ClockInterface $clock = new NativeClock('UTC'),
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->store->assertLocalSandbox();
            $result = $this->view->view($this->clock->now());
            $output->writeln(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

            return 'unavailable' === $result['status'] ? Command::FAILURE : Command::SUCCESS;
        } catch (\Throwable) {
            $output->writeln('{"status":"unavailable","current_incident_status":"not_established"}');

            return Command::FAILURE;
        }
    }
}
