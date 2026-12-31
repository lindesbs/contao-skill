<?php

declare(strict_types=1);

namespace Acme\ExampleBundle\Service;

// @if twig
use Twig\Attribute\AsTwigFilter;
// @endif

class ReadingTime
{
    public function __construct(private readonly int $wordsPerMinute)
    {
    }

    /**
     * Returns the full minutes it takes to read a text or HTML, and 0 if there is
     * nothing to read.
     */
    // @if twig
    #[AsTwigFilter('acme_example_reading_time')]
    // @endif
    public function getMinutes(string $html): int
    {
        // Tags separate words, "<p>one</p><p>two</p>" are two
        $text = html_entity_decode((string) preg_replace('/<[^>]*>/', ' ', $html));
        $words = (int) preg_match_all('/[\p{L}\p{N}]+(?:[\'’-][\p{L}\p{N}]+)*/u', mb_scrub($text));

        return (int) ceil($words / $this->wordsPerMinute);
    }
}
