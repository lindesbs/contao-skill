<?php

declare(strict_types=1);

namespace Acme\ExampleBundle\Repository;

use Doctrine\DBAL\Connection;

/**
 * @internal
 */
class ArticleRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Returns the texts of all elements that are visible on a page.
     *
     * @return list<string>
     */
    public function findTextsByPage(int $pageId): array
    {
        $now = time();

        /** @var list<string> */
        return $this->connection->fetchFirstColumn(
            <<<'SQL'
                SELECT c.text
                FROM tl_content c
                INNER JOIN tl_article a ON a.id = c.pid AND c.ptable = 'tl_article'
                WHERE a.pid = :page
                    AND c.text IS NOT NULL
                    AND a.published = 1 AND (a.start = '' OR a.start <= :now) AND (a.stop = '' OR a.stop > :now)
                    AND c.invisible = 0 AND (c.start = '' OR c.start <= :now) AND (c.stop = '' OR c.stop > :now)
                ORDER BY a.sorting, c.sorting
                SQL,
            ['page' => $pageId, 'now' => $now],
        );
    }
}
