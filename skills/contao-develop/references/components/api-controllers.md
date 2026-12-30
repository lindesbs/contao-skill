# API controllers

| What | Where |
|---|---|
| Class | `src/Controller/Api/BranchListController.php`, one class per route |
| Path | `/api/acme-branch/…` |
| Route name | `acme_branch_api_…` |

The routes have to be loaded once per bundle, by `config/routes.yaml` and the plugin of the Contao Manager:

```yaml
acme_branch:
    resource: ../src/Controller/Api
    type: attribute
```

```php
class Plugin implements BundlePluginInterface, RoutingPluginInterface
{
    public function getRouteCollection(LoaderResolverInterface $resolver, KernelInterface $kernel): RouteCollection|null
    {
        $file = __DIR__.'/../../config/routes.yaml';

        $routes = $resolver->resolve($file) ?: null;
        $collection = $routes?->load($file);

        return $collection instanceof RouteCollection ? $collection : null;
    }
```

## Minimal

Public data, and cached until a branch changes:

`src/Controller/Api/BranchListController.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Controller\Api;

use Acme\BranchBundle\Dto\Branch;
use Acme\BranchBundle\Repository\BranchRepository;
use Contao\CoreBundle\Cache\CacheTagManager;
use Contao\StringUtil;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * @internal
 */
#[AsController]
#[Route('/api/acme-branch/branches', name: 'acme_branch_api_list', methods: ['GET'])]
class BranchListController
{
    public function __construct(
        private readonly BranchRepository $branchRepository,
        private readonly CacheTagManager $cacheTagManager,
    ) {
    }

    public function __invoke(): JsonResponse
    {
        // 5.7 stores values encoded, JSON needs plain text
        $data = array_map(
            static fn (Branch $branch) => [
                'id' => $branch->id,
                'name' => StringUtil::revertInputEncoding($branch->name),
                'city' => StringUtil::revertInputEncoding($branch->city),
                'phone' => StringUtil::revertInputEncoding($branch->phone),
            ],
            $this->branchRepository->findPublished(),
        );

        $this->cacheTagManager->tagWith('contao.db.tl_acme_branch');

        $response = new JsonResponse(['branches' => $data]);
        $response->setPublic();
        $response->setSharedMaxAge(3600);

        return $response;
    }
}
```

## Complete

Writing needs a token, a limit and an answer for every kind of wrong input:

`src/Controller/Api/BranchCreateController.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Controller\Api;

use Acme\BranchBundle\Dto\NewBranch;
use Acme\BranchBundle\Exception\InvalidBranchException;
use Acme\BranchBundle\Service\BranchCreator;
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
#[Route('/api/acme-branch/branches', name: 'acme_branch_api_create', methods: ['POST'])]
class BranchCreateController
{
    private const MAX_BYTES = 10_000;

    public function __construct(
        private readonly BranchCreator $branchCreator,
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
            return new JsonResponse(['error' => 'The request is too long.'], Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }

        $data = json_decode($request->getContent(), true);

        if (!\is_array($data) || !\is_string($data['name'] ?? null) || !\is_string($data['city'] ?? null) || !\is_string($data['phone'] ?? '')) {
            return new JsonResponse(['error' => 'The request must be a JSON object with the strings "name", "city" and optionally "phone".'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $id = $this->branchCreator->create(new NewBranch($data['name'], $data['city'], $data['phone'] ?? ''));
        } catch (InvalidBranchException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (null === $id) {
            return new JsonResponse(['error' => 'The branch already exists.'], Response::HTTP_CONFLICT);
        }

        return new JsonResponse(['id' => $id], Response::HTTP_CREATED);
    }
}
```

`config/services.yaml`:

```yaml
    Acme\BranchBundle\Controller\Api\BranchListController:
        arguments:
            - '@acme_branch.repository.branch'
            - '@contao.cache.tag_manager'

    Acme\BranchBundle\Controller\Api\BranchCreateController:
        arguments:
            - '@acme_branch.branch_creator'
            - '%acme_branch.api_token%'
```

The token is a setting of the bundle, and the user sets it to `'%env(ACME_BRANCH_API_TOKEN)%'`. How to define settings is in
[architecture.md](../architecture.md).

## Mistakes

- Returning a row or a model as it is. A new column is then public without anybody noticing. List the fields.
- HTML entities in JSON, because 5.7 stores values encoded.
- Status 200 with an error in the text. Clients look at the status.
- `defaults: ['_scope' => 'frontend']` for an API. Contao then demands a request token for POST.
- Changing or removing a published path, field or status. It is public, so it needs a new major version.

## Security

- No token configured means no access, not free access. Compare with `hash_equals()`, and send tokens in the header, not in
  the URL, where they end up in log files.
- Never `setPublic()` for a response that depends on the user or token.
- An API that anybody may write to needs a limit per client, see `symfony/rate-limiter`.

## Tests

`tests/Controller/Api/BranchCreateControllerTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Tests\Controller\Api;

use Acme\BranchBundle\Controller\Api\BranchCreateController;
use Acme\BranchBundle\Dto\NewBranch;
use Acme\BranchBundle\Exception\InvalidBranchException;
use Acme\BranchBundle\Service\BranchCreator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

class BranchCreateControllerTest extends TestCase
{
    #[DataProvider('requests')]
    public function testAnswers(string|null $apiToken, string $header, string $content, int $status): void
    {
        $creator = $this->createStub(BranchCreator::class);
        $creator
            ->method('create')
            ->willReturnCallback(
                static fn (NewBranch $branch): int|null => match ($branch->name) {
                    'New' => 7,
                    'Known' => null,
                    default => throw new InvalidBranchException('No name.'),
                },
            )
        ;

        $request = Request::create('/', 'POST', [], [], [], ['HTTP_AUTHORIZATION' => $header], $content);
        $response = (new BranchCreateController($creator, $apiToken))($request);

        $this->assertSame($status, $response->getStatusCode());
        $this->assertSame(201 === $status, '{"id":7}' === $response->getContent());
    }

    /**
     * @return iterable<string, array{string|null, string, string, int}>
     */
    public static function requests(): iterable
    {
        yield 'new' => ['secret', 'Bearer secret', '{"name":"New","city":"Berlin"}', 201];
        yield 'known' => ['secret', 'Bearer secret', '{"name":"Known","city":"Berlin"}', 409];
        yield 'invalid' => ['secret', 'Bearer secret', '{"name":"","city":"Berlin"}', 422];
        yield 'wrong type' => ['secret', 'Bearer secret', '{"name":"New","city":["Berlin"]}', 400];
        yield 'no JSON' => ['secret', 'Bearer secret', 'New', 400];
        yield 'too long' => ['secret', 'Bearer secret', str_repeat('a', 10_001), 413];
        yield 'wrong token' => ['secret', 'Bearer other', '{"name":"New","city":"Berlin"}', 401];
        yield 'no token configured' => [null, 'Bearer ', '{"name":"New","city":"Berlin"}', 401];
        yield 'empty token configured' => ['', 'Bearer ', '{"name":"New","city":"Berlin"}', 401];
    }
}
```

In a real Contao, `debug:router` shows the route, and a request through `http_kernel` in `probe.php` its answer.

## Versions

No differences between 5.7 and 6.0. Import `Route` from `Symfony\Component\Routing\Attribute`, `…\Annotation` is gone in
Symfony 8.

## Sources

- <https://docs.contao.org/5.x/dev/framework/routing/>, <https://docs.contao.org/5.x/dev/framework/caching/>
- <https://symfony.com/doc/current/routing.html>, <https://symfony.com/doc/current/http_cache.html>
