<?php

declare(strict_types=1);

namespace Acme\ExampleBundle\Command;

use Acme\ExampleBundle\Client\FeedClient;
use Acme\ExampleBundle\Exception\FeedException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * @internal
 */
#[AsCommand('acme-example:feed', 'Shows the entries of the configured feed.')]
class FeedCommand extends Command
{
    public function __construct(private readonly FeedClient $feedClient)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $entries = $this->feedClient->fetch();
        } catch (FeedException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->table(['Title', 'URL'], array_map(static fn ($entry) => [$entry->title, $entry->url], $entries));

        return Command::SUCCESS;
    }
}
