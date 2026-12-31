<?php

declare(strict_types=1);

namespace Acme\ExampleBundle\Dto;

final readonly class FeedEntry
{
    public function __construct(
        public string $title,
        public string $url,
    ) {
    }
}
