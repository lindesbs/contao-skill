<?php

declare(strict_types=1);

namespace Acme\ExampleBundle\Tests\Repository;

use Acme\ExampleBundle\Repository\ArticleRepository;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[Group('integration')]
#[RequiresPhpExtension('pdo_sqlite')]
class ArticleRepositoryTest extends TestCase
{
    public function testOnlyFindsVisibleTextsOfThePage(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE tl_article (id INTEGER, pid INTEGER, sorting INTEGER, published INTEGER, start TEXT, stop TEXT)');
        $connection->executeStatement('CREATE TABLE tl_content (pid INTEGER, ptable TEXT, sorting INTEGER, text TEXT, invisible INTEGER, start TEXT, stop TEXT)');

        $future = (string) (time() + 3600);

        foreach ([[1, 7, 1, '', ''], [2, 7, 0, '', ''], [3, 7, 1, $future, ''], [4, 8, 1, '', '']] as [$id, $pid, $published, $start, $stop]) {
            $connection->insert('tl_article', ['id' => $id, 'pid' => $pid, 'sorting' => 1, 'published' => $published, 'start' => $start, 'stop' => $stop]);
        }

        $element = ['pid' => 1, 'ptable' => 'tl_article', 'sorting' => 1, 'text' => null, 'invisible' => 0, 'start' => '', 'stop' => ''];

        $connection->insert('tl_content', ['text' => 'second', 'sorting' => 2] + $element);
        $connection->insert('tl_content', ['text' => 'first'] + $element);
        $connection->insert('tl_content', $element);
        $connection->insert('tl_content', ['text' => 'invisible', 'invisible' => 1] + $element);
        $connection->insert('tl_content', ['text' => 'too early', 'start' => $future] + $element);
        $connection->insert('tl_content', ['text' => 'expired', 'stop' => '1'] + $element);
        $connection->insert('tl_content', ['text' => 'other table', 'ptable' => 'tl_news'] + $element);
        $connection->insert('tl_content', ['text' => 'unpublished article', 'pid' => 2] + $element);
        $connection->insert('tl_content', ['text' => 'article too early', 'pid' => 3] + $element);
        $connection->insert('tl_content', ['text' => 'other page', 'pid' => 4] + $element);

        $this->assertSame(['first', 'second'], (new ArticleRepository($connection))->findTextsByPage(7));
    }
}
