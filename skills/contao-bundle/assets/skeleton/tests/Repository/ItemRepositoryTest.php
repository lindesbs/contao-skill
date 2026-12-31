<?php

declare(strict_types=1);

namespace Acme\ExampleBundle\Tests\Repository;

// @if import
use Acme\ExampleBundle\Dto\FeedEntry;
// @endif
use Acme\ExampleBundle\Repository\ItemRepository;
// @if import
use Contao\CoreBundle\Framework\ContaoFramework;
// @endif
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[Group('integration')]
#[RequiresPhpExtension('pdo_sqlite')]
class ItemRepositoryTest extends TestCase
{
    public function testFindsAnAliasOfAnotherItem(): void
    {
        $connection = $this->createConnection();
        $connection->insert('tl_acme_example_item', ['id' => 1, 'alias' => 'taken']);
        // @if !import

        $repository = new ItemRepository($connection);
        // @endif
        // @if import

        $repository = new ItemRepository($connection, $this->createStub(ContaoFramework::class));
        // @endif

        $this->assertTrue($repository->aliasExists('taken'));
        $this->assertTrue($repository->aliasExists('taken', 2));
        $this->assertFalse($repository->aliasExists('taken', 1));
        $this->assertFalse($repository->aliasExists('free'));
    }
    // @if import

    public function testAddsAnEntry(): void
    {
        $repository = new ItemRepository($this->createConnection(), $this->createStub(ContaoFramework::class));

        $this->assertSame([], $repository->findUrls());

        $repository->add(new FeedEntry('Title', 'https://example.com/?a=1&b=2'), 'title');

        $this->assertSame(['https://example.com/?a=1&b=2'], $repository->findUrls());
        $this->assertTrue($repository->aliasExists('title'));
    }
    // @endif

    private function createConnection(): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement("CREATE TABLE tl_acme_example_item (id INTEGER PRIMARY KEY, tstamp INTEGER, title TEXT, alias TEXT, url TEXT DEFAULT '')");

        return $connection;
    }
}
