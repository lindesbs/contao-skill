<?php

declare(strict_types=1);

namespace Acme\ExampleBundle\Tests;

use Acme\ExampleBundle\AcmeExampleBundle;
// @if text|client
use PHPUnit\Framework\Attributes\DataProvider;
// @endif
use PHPUnit\Framework\TestCase;
// @if text|client
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
// @endif
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

class AcmeExampleBundleTest extends TestCase
{
    public function testLoadsTheServicesWithoutConfiguration(): void
    {
        $container = $this->load([]);
        $classes = [];

        foreach ($container->getDefinitions() as $id => $definition) {
            if (str_starts_with($class = $definition->getClass() ?? $id, 'Acme\ExampleBundle\\')) {
                $classes[] = $class;
            }
        }

        $this->assertNotEmpty($classes);
        $this->assertSame([], array_filter($classes, static fn ($class) => !class_exists($class)));
        // @if text
        $this->assertSame(200, $container->getParameter('acme_example.words_per_minute'));
        // @endif
    }
    // @if text|client

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalidConfiguration')]
    public function testRefusesInvalidConfiguration(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load($config);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidConfiguration(): iterable
    {
        yield 'unknown option' => [['unknown' => 1]];
        // @if text
        yield 'no reading speed' => [['words_per_minute' => 0]];
        // @endif
        // @if client
        yield 'feed is a file' => [['feed_url' => 'file:///etc/passwd']];
        // @endif
    }
    // @endif

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config): ContainerBuilder
    {
        $extension = (new AcmeExampleBundle())->getContainerExtension();
        $this->assertInstanceOf(ExtensionInterface::class, $extension);
        $this->assertSame('acme_example', $extension->getAlias());

        $container = new ContainerBuilder(new ParameterBag(['kernel.environment' => 'test', 'kernel.build_dir' => sys_get_temp_dir()]));
        $extension->load([$config], $container);

        return $container;
    }
}
