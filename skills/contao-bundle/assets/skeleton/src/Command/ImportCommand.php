<?php

declare(strict_types=1);

namespace Acme\ExampleBundle\Command;

use Acme\ExampleBundle\Exception\FeedException;
use Acme\ExampleBundle\Service\ItemImporter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * @internal
 */
#[AsCommand('acme-example:import', 'Imports new entries of the configured feed as unpublished items.')]
class ImportCommand extends Command
{
    public function __construct(private readonly ItemImporter $itemImporter)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $count = $this->itemImporter->import();
        } catch (FeedException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('%d new items.', $count));

        return Command::SUCCESS;
    }
}
