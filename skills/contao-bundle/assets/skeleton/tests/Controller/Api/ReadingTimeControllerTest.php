<?php

declare(strict_types=1);

namespace Acme\ExampleBundle\Tests\Controller\Api;

use Acme\ExampleBundle\Controller\Api\ReadingTimeController;
use Acme\ExampleBundle\Service\ReadingTime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

class ReadingTimeControllerTest extends TestCase
{
    #[DataProvider('requests')]
    public function testAnswers(string|null $apiToken, string|null $header, string $content, int $status): void
    {
        $request = Request::create('/', 'POST', [], [], [], null === $header ? [] : ['HTTP_AUTHORIZATION' => $header], $content);
        $response = (new ReadingTimeController(new ReadingTime(1), $apiToken))($request);

        $this->assertSame($status, $response->getStatusCode());
        $this->assertSame(200 === $status, '{"minutes":2}' === $response->getContent());
    }

    /**
     * @return iterable<string, array{string|null, string|null, string, int}>
     */
    public static function requests(): iterable
    {
        $valid = '{"text":"two words"}';

        yield 'valid' => ['secret', 'Bearer secret', $valid, 200];
        yield 'no token configured' => [null, 'Bearer ', $valid, 401];
        yield 'empty token configured' => ['', 'Bearer ', $valid, 401];
        yield 'no header' => ['secret', null, $valid, 401];
        yield 'wrong token' => ['secret', 'Bearer other', $valid, 401];
        yield 'token without scheme' => ['secret', 'secret', $valid, 401];
        yield 'no JSON' => ['secret', 'Bearer secret', 'text', 400];
        yield 'no text' => ['secret', 'Bearer secret', '{"text":["a"]}', 400];
        yield 'too long' => ['secret', 'Bearer secret', str_repeat('a', 1_000_001), 413];
    }
}
