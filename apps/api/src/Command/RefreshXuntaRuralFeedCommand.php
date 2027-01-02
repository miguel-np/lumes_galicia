<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\OfficialData\XuntaRuralFeedSnapshot;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:official:xunta:refresh-rural-feed', description: 'Refresh the cached links to Xunta Medio Rural notices')]
final class RefreshXuntaRuralFeedCommand extends Command
{
    public function __construct(private readonly XuntaRuralFeedSnapshot $snapshot)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $output->writeln('Xunta feed: '.$this->snapshot->refresh());

            return Command::SUCCESS;
        } catch (\Throwable) {
            $output->writeln('<error>Xunta feed refresh failed or disabled.</error>');

            return Command::FAILURE;
        }
    }
}
