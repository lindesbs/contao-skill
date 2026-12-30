<?php

declare(strict_types=1);

namespace Acme\ExampleBundle\Tests\Service;

use Acme\ExampleBundle\Service\ReadingTime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReadingTimeTest extends TestCase
{
    #[DataProvider('texts')]
    public function testCountsMinutes(string $html, int $expected): void
    {
        $this->assertSame($expected, (new ReadingTime(2))->getMinutes($html));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function texts(): iterable
    {
        yield 'nothing' => ['', 0];
        yield 'only tags' => ['<p> <br></p>', 0];
        yield 'exactly one minute' => ['two words', 1];
        yield 'rounds up' => ['three short words', 2];
        yield 'tags separate words' => ['<p>one</p><p>two</p><p>three</p>', 2];
        yield 'umlauts and entities' => ['Käse&nbsp;&amp; Brötchen', 1];
        yield 'encoded input of Contao 5.7' => ['Miller &#40;Ltd&#41;', 1];
        yield 'invalid UTF-8' => ["one \xFF two", 1];
    }
}
