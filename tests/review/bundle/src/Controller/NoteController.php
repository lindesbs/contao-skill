<?php

declare(strict_types=1);

namespace Acme\BrokenBundle\Controller;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class NoteController
{
    #[Route('/acme/note/{id}', name: 'acme_note_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id): Response // SEC-005
    {
        return new Response();
    }

    #[Route('/acme/note/{id}', name: 'acme_note_show', methods: ['GET'])]
    public function show(int $id): Response
    {
        return new Response();
    }
}
