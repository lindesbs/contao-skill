<?php

declare(strict_types=1);

namespace Acme\BrokenBundle\Repository;

use Contao\Input;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

class NoteRepository
{
    private const TABLE = 'tl_acme_note';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function wrong(string $sorting, string $name, array $ids): void
    {
        $this->connection->fetchAllAssociative('SELECT * FROM tl_acme_note WHERE title = \''.Input::get('title')."'"); // SEC-001 critical
        $this->connection->fetchAllAssociative("SELECT * FROM tl_acme_note WHERE name = '$name'"); // SEC-001
        $this->connection->fetchAllAssociative('SELECT * FROM tl_acme_note WHERE published = 1 ORDER BY '.$sorting); // SEC-001
        $this->connection->fetchAllAssociative(
            <<<SQL
                SELECT * FROM tl_acme_note
                WHERE name = '{$name}'
                SQL,
        ); // SEC-001
        $this->connection->fetchAllAssociative('SELECT * FROM tl_acme_note WHERE id IN ('.implode(',', $ids).')'); // SEC-001
    }

    public function right(string $name, array $ids, int $limit): void
    {
        // 'SELECT * FROM tl_acme_note WHERE id = '.$id would be wrong
        $this->connection->fetchAllAssociative('SELECT * FROM '.self::TABLE.' WHERE name = ?', [$name]);
        $this->connection->fetchAllAssociative('SELECT * FROM tl_acme_note WHERE id IN (?)', [$ids], [ArrayParameterType::INTEGER]);
        $this->connection->fetchAllAssociative('SELECT * FROM tl_acme_note LIMIT '.(int) $limit);
        $this->connection->fetchAllAssociative('SELECT * FROM '.$this->connection->quoteIdentifier($name).' WHERE id = 1');
        $this->connection->fetchAllAssociative('SELECT * FROM tl_acme_note WHERE id IN ('.implode(',', array_map('intval', $ids)).')');

        throw new \RuntimeException('Please SELECT a name, not "'.$name.'".');
    }
}
