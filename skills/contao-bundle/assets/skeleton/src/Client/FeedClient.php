<?php

declare(strict_types=1);

namespace Acme\ExampleBundle\Client;

use Acme\ExampleBundle\Dto\FeedEntry;
use Acme\ExampleBundle\Exception\FeedException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Reads a JSON feed (https://www.jsonfeed.org).
 */
class FeedClient
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string|null $url,
    ) {
    }

    /**
     * @return list<FeedEntry>
     *
     * @throws FeedException
     */
    public function fetch(): array
    {
        if (!$this->url) {
            throw new FeedException('The option "acme_example.feed_url" is not set.');
        }

        try {
            $data = $this->httpClient->request('GET', $this->url, ['timeout' => 10, 'max_duration' => 30])->toArray();
        } catch (ExceptionInterface $exception) {
            throw new FeedException(\sprintf('The feed "%s" could not be read: %s', $this->url, $exception->getMessage()), previous: $exception);
        }

        if (!\is_array($data['items'] ?? null)) {
            throw new FeedException(\sprintf('The feed "%s" has no items.', $this->url));
        }

        $entries = [];

        foreach ($data['items'] as $item) {
            $title = \is_array($item) ? $item['title'] ?? null : null;
            $url = \is_array($item) ? $item['url'] ?? null : null;

            // Both are optional in the format. Other schemes such as "javascript:" would be
            // dangerous as a link.
            if (\is_string($title) && '' !== $title && \is_string($url) && preg_match('~^https?://~i', $url)) {
                $entries[] = new FeedEntry($title, $url);
            }
        }

        return $entries;
    }
}
