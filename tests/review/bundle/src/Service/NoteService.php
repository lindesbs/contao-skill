<?php

namespace Acme\BrokenBundle\Service;

use Acme\BrokenBundle\Repository\NoteRepository;
use Contao\Controller;
use Contao\System;
use Doctrine\DBAL\Connection;

class NoteService
{
    private const API_KEY = 'sk4f9a8b7c6d5e4f3a2b1c0d'; // SEC-008, not a real key

    public function __construct(private readonly Connection $connection, private readonly NoteRepository $noteRepository)
    {
    }

    public function wrong(array $ids, string $file, string $row): string
    {
        foreach ($ids as $id) {
            $this->noteRepository->findOne($id); // PERF-001
        }

        exec("convert $file"); // SEC-010
        $data = unserialize($row); // SEC-004
        dump($data); // PHP-008

        try {
            $value = @file_get_contents('https://example.com/feed'); // PHP-006, PERF-004
        } catch (\Exception) {
        }

        System::getContainer()->get('contao.framework'); // SF-001

        return Controller::replaceInsertTags($_GET['text']); // SEC-003, COMP-010, CTO-012
    }

    public function right(string $row, array $lines): array
    {
        // unserialize($row) and dump($row) are only mentioned
        $message = 'Do not use unserialize($row) or exit;';

        foreach ($lines as $line) {
            $message .= $line->text;
        }

        return [$message, unserialize($row, ['allowed_classes' => false])];
    }
}
