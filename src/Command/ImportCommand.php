<?php

declare(strict_types=1);

namespace App\Command;

use App\Import\ImportStarter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:import', description: 'Imports a supplier feed from a CSV file')]
final class ImportCommand extends Command
{
    public function __construct(private readonly ImportStarter $starter)
    {
        // Command has a constructor of its own. Ours replaces it, so it has to call it.
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('filepath', InputArgument::REQUIRED, 'The path to the CSV file');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $filePath = $input->getArgument('filepath');

        if (!is_file($filePath) || !is_readable($filePath)) {
            $io->error(sprintf('The file "%s" does not exist or cannot be read.', $filePath));

            return Command::FAILURE;
        }

        $import = $this->starter->start($filePath);

        $io->success(sprintf('Import created. Its ID is %s', $import->getId()));

        return Command::SUCCESS;
    }
}
