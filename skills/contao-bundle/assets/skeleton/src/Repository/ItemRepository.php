<?php

declare(strict_types=1);

namespace Acme\ExampleBundle\Repository;

// @if import
use Acme\ExampleBundle\Dto\FeedEntry;
use Contao\CoreBundle\DataContainer\RecordLabel;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\Input;
use Contao\InputEncodingMode;
// @endif
use Doctrine\DBAL\Connection;

/**
 * @internal
 */
class ItemRepository
{
    // @if !import
    public function __construct(private readonly Connection $connection)
    {
    }
    // @endif
    // @if import
    public function __construct(
        private readonly Connection $connection,
        private readonly ContaoFramework $framework,
    ) {
    }
    // @endif

    public function aliasExists(string $alias, int $exceptId = 0): bool
    {
        return false !== $this->connection->fetchOne(
            'SELECT id FROM tl_acme_example_item WHERE alias = ? AND id != ?',
            [$alias, $exceptId],
        );
    }
    // @if import

    /**
     * @return list<string>
     */
    public function findUrls(): array
    {
        /** @var list<string> */
        return $this->connection->fetchFirstColumn("SELECT url FROM tl_acme_example_item WHERE url != ''");
    }

    public function add(FeedEntry $entry, string $alias): void
    {
        $title = $entry->title;

        // Up to 5.7 Contao expects encoded values in the database and prints them as
        // they are in the back end. RecordLabel only exists from 6.0 on, where the
        // database holds raw values.
        if (!class_exists(RecordLabel::class)) {
            $this->framework->initialize();
            $title = $this->framework->getAdapter(Input::class)->encodeInput($title, InputEncodingMode::encodeAll);
        }

        $this->connection->insert('tl_acme_example_item', [
            'tstamp' => time(),
            'title' => $title,
            'alias' => $alias,
            'url' => $entry->url,
        ]);
    }
    // @endif
}
