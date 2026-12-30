<?php

declare(strict_types=1);

namespace Acme\ExampleBundle;

// @if text|client
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
// @endif
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

class AcmeExampleBundle extends AbstractBundle
{
    // @if text|client
    public function configure(DefinitionConfigurator $definition): void
    {
        $options = $definition->rootNode()->children();
        // @if text
        $options
            ->integerNode('words_per_minute')
            ->info('How many words a visitor reads per minute.')
            ->min(1)
            ->defaultValue(200)
        ;
        // @endif
        // @if api
        $options
            ->scalarNode('api_token')
            ->info('Clients of the API have to send this token. Without a token the API denies every request.')
            ->defaultNull()
        ;
        // @endif
        // @if client
        $options
            ->scalarNode('feed_url')
            ->info('The address of the JSON feed to read.')
            ->defaultNull()
            ->validate()
            ->ifTrue(static fn (mixed $url): bool => !\is_string($url) || !preg_match('~^https?://[^/]~i', $url))
            ->thenInvalid('The feed URL %s must start with "http://" or "https://".')
        ;
        // @endif
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->import('../config/services.yaml');

        foreach ($config as $name => $value) {
            $container->parameters()->set('acme_example.'.$name, $value);
        }
    }
    // @endif
    // @if !text|client
    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->import('../config/services.yaml');
    }
    // @endif
}
