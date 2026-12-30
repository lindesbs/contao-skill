<?php

declare(strict_types=1);

namespace Acme\ExampleBundle\ContaoManager;

use Acme\ExampleBundle\AcmeExampleBundle;
use Contao\CoreBundle\ContaoCoreBundle;
use Contao\ManagerPlugin\Bundle\BundlePluginInterface;
use Contao\ManagerPlugin\Bundle\Config\BundleConfig;
use Contao\ManagerPlugin\Bundle\Parser\ParserInterface;
// @if api
use Contao\ManagerPlugin\Routing\RoutingPluginInterface;
use Symfony\Component\Config\Loader\LoaderResolverInterface;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\RouteCollection;
// @endif

// @if !api
class Plugin implements BundlePluginInterface
// @endif
// @if api
class Plugin implements BundlePluginInterface, RoutingPluginInterface
// @endif
{
    public function getBundles(ParserInterface $parser): array
    {
        return [
            BundleConfig::create(AcmeExampleBundle::class)
                ->setLoadAfter([ContaoCoreBundle::class]),
        ];
    }
    // @if api

    public function getRouteCollection(LoaderResolverInterface $resolver, KernelInterface $kernel): RouteCollection|null
    {
        $file = __DIR__.'/../../config/routes.yaml';

        $routes = $resolver->resolve($file) ?: null;
        $collection = $routes?->load($file);

        return $collection instanceof RouteCollection ? $collection : null;
    }
    // @endif
}
