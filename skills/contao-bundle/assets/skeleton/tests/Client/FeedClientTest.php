<?php

declare(strict_types=1);

namespace Acme\ExampleBundle\Tests\Client;

use Acme\ExampleBundle\Client\FeedClient;
use Acme\ExampleBundle\Dto\FeedEntry;
use Acme\ExampleBundle\Exception\FeedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class FeedClientTest extends TestCase
{
    public function testReturnsTheUsableEntries(): void
    {
        $body = <<<'JSON'
            {"items": [
                {"title": "Käse & Brot", "url": "https://example.com/1"},
                {"title": "No link"},
                {"title": "Attack", "url": "javascript:alert(1)"},
                {"title": ["no text"], "url": "https://example.com/2"},
                "no object"
            ]}
            JSON;

        $client = new FeedClient(new MockHttpClient(new MockResponse($body)), 'https://example.com/feed.json');

        $this->assertEquals([new FeedEntry('Käse & Brot', 'https://example.com/1')], $client->fetch());
    }

    #[DataProvider('failures')]
    public function testReportsFailures(MockResponse $response, string|null $url, string $message): void
    {
        $this->expectException(FeedException::class);
        $this->expectExceptionMessage($message);

        (new FeedClient(new MockHttpClient($response), $url))->fetch();
    }

    /**
     * @return iterable<string, array{MockResponse, string|null, string}>
     */
    public static function failures(): iterable
    {
        yield 'no URL' => [new MockResponse(), null, 'The option "acme_example.feed_url" is not set.'];
        yield 'HTTP error' => [new MockResponse('{}', ['http_code' => 500]), 'https://example.com', 'The feed "https://example.com" could not be read: '];
        yield 'no JSON' => [new MockResponse('<html>'), 'https://example.com', 'The feed "https://example.com" could not be read: '];
        yield 'no connection' => [new MockResponse('', ['error' => 'Timeout']), 'https://example.com', 'Timeout'];
        yield 'no feed' => [new MockResponse('{}'), 'https://example.com', 'The feed "https://example.com" has no items.'];
    }
}
