<?php

declare(strict_types=1);

namespace Acme\ExampleBundle\Tests\Service;

use Acme\ExampleBundle\Client\FeedClient;
use Acme\ExampleBundle\Dto\FeedEntry;
use Acme\ExampleBundle\Repository\ItemRepository;
use Acme\ExampleBundle\Service\ItemImporter;
use Contao\CoreBundle\Slug\Slug;
use PHPUnit\Framework\TestCase;

class ItemImporterTest extends TestCase
{
    public function testOnlyAddsNewEntries(): void
    {
        $new = new FeedEntry('New', 'https://example.com/new');

        $client = $this->createStub(FeedClient::class);
        $client
            ->method('fetch')
            ->willReturn([new FeedEntry('Old', 'https://example.com/old'), $new, $new])
        ;

        $repository = $this->createMock(ItemRepository::class);
        $repository
            ->method('findUrls')
            ->willReturn(['https://example.com/old'])
        ;
        $repository
            ->expects($this->once())
            ->method('add')
            ->with($new, 'new')
        ;

        $slug = $this->createStub(Slug::class);
        $slug
            ->method('generate')
            ->willReturn('new')
        ;

        $this->assertSame(1, (new ItemImporter($client, $repository, $slug))->import());
    }
}
