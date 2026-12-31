<?php

declare(strict_types=1);

namespace Acme\ExampleBundle\Tests\EventListener\DataContainer;

use Acme\ExampleBundle\EventListener\DataContainer\ItemAliasListener;
use Acme\ExampleBundle\Repository\ItemRepository;
use Contao\CoreBundle\Slug\Slug;
use Contao\DataContainer;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

class ItemAliasListenerTest extends TestCase
{
    public function testGeneratesTheAliasFromTheTitle(): void
    {
        $this->assertSame('from-kaese', $this->createListener(false)('', $this->createDataContainer()));
    }

    public function testKeepsAnAliasThatIsFree(): void
    {
        $this->assertSame('my-alias', $this->createListener(false)('my-alias', $this->createDataContainer()));
    }

    public function testRefusesAnAliasThatIsTaken(): void
    {
        $this->expectExceptionObject(new \RuntimeException('ERR.aliasExists'));

        $this->createListener(true)('my-alias', $this->createDataContainer());
    }

    private function createListener(bool $aliasExists): ItemAliasListener
    {
        $repository = $this->createStub(ItemRepository::class);
        $repository
            ->method('aliasExists')
            ->willReturn($aliasExists)
        ;

        $slug = $this->createStub(Slug::class);
        $slug
            ->method('generate')
            ->willReturnCallback(static fn (string $title): string => 'Käse' === $title ? 'from-kaese' : '')
        ;

        $translator = $this->createStub(TranslatorInterface::class);
        $translator
            ->method('trans')
            ->willReturnArgument(0)
        ;

        return new ItemAliasListener($repository, $slug, $translator);
    }

    private function createDataContainer(): DataContainer
    {
        $dc = $this->createStub(DataContainer::class);
        $dc
            ->method('getCurrentRecord')
            ->willReturn(['title' => 'Käse'])
        ;

        return $dc;
    }
}
