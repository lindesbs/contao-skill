<?php

declare(strict_types=1);

namespace Acme\ExampleBundle\Controller\Api;

use Acme\ExampleBundle\Service\ReadingTime;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Has no "_scope", so Contao does not ask for a request token. The API token
 * takes its place.
 *
 * @internal
 */
#[AsController]
#[Route('/api/acme-example/reading-time', name: 'acme_example_reading_time', methods: ['POST'])]
class ReadingTimeController
{
    private const MAX_BYTES = 1_000_000;

    public function __construct(
        private readonly ReadingTime $readingTime,
        #[\SensitiveParameter]
        private readonly string|null $apiToken,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        if (!$this->apiToken || !hash_equals('Bearer '.$this->apiToken, $request->headers->get('Authorization', ''))) {
            return new JsonResponse(['error' => 'The API token is missing or wrong.'], Response::HTTP_UNAUTHORIZED, ['WWW-Authenticate' => 'Bearer']);
        }

        if (\strlen($request->getContent()) > self::MAX_BYTES) {
            return new JsonResponse(['error' => 'The text is too long.'], Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }

        $data = json_decode($request->getContent(), true);

        if (!\is_array($data) || !\is_string($data['text'] ?? null)) {
            return new JsonResponse(['error' => 'The request must be a JSON object with the string "text".'], Response::HTTP_BAD_REQUEST);
        }

        return new JsonResponse(['minutes' => $this->readingTime->getMinutes($data['text'])]);
    }
}
