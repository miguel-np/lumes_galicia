<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\XuntaArchivedEvidenceReviewView;
use App\Service\OfficialData\XuntaLocalSandboxGuard;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:official:xunta:archived-evidence-review', description: 'Read one archived document revision in the local sandbox; no incident identity or current status is inferred')]
final class ReadXuntaArchivedEvidenceReviewCommand extends Command
{
    public function __construct(
        private readonly XuntaArchivedEvidenceReviewView $view,
        private readonly XuntaLocalSandboxGuard $guard,
        private readonly ClockInterface $clock = new NativeClock('UTC'),
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('notice-id', InputArgument::REQUIRED, 'Exact official archive document ID, not an incident ID');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->guard->assertLocalSandbox();
            $id = $input->getArgument('notice-id');
            if (!\is_string($id)) {
                throw new \InvalidArgumentException('Expected an official archive document ID.');
            }
            $result = $this->view->view($id, $this->clock->now());
            $output->writeln(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), OutputInterface::OUTPUT_RAW);

            return 'unavailable' === $result['status'] ? Command::FAILURE : Command::SUCCESS;
        } catch (\Throwable) {
            $output->writeln('{"status":"unavailable","current_incident_status":"not_established"}');

            return Command::FAILURE;
        }
    }
}
