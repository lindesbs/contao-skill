<?php

declare(strict_types=1);

namespace Acme\ExampleBundle\Service;

use Acme\ExampleBundle\Client\FeedClient;
use Acme\ExampleBundle\Exception\FeedException;
use Acme\ExampleBundle\Repository\ItemRepository;
use Contao\CoreBundle\Slug\Slug;

class ItemImporter
{
    public function __construct(
        private readonly FeedClient $feedClient,
        private readonly ItemRepository $itemRepository,
        private readonly Slug $slug,
    ) {
    }

    /**
     * Adds the entries that are not known yet as unpublished items and returns
     * their number.
     *
     * @throws FeedException
     */
    public function import(): int
    {
        $known = array_fill_keys($this->itemRepository->findUrls(), true);
        $count = 0;

        foreach ($this->feedClient->fetch() as $entry) {
            if (isset($known[$entry->url])) {
                continue;
            }

            $this->itemRepository->add($entry, $this->slug->generate($entry->title, [], $this->itemRepository->aliasExists(...)));

            $known[$entry->url] = true;
            ++$count;
        }

        return $count;
    }
}
