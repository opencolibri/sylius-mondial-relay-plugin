<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Tests\Unit;

use OpenColibri\SyliusMondialRelayPlugin\Client\MondialRelayClient;
use OpenColibri\SyliusMondialRelayPlugin\Client\MondialRelayClientInterface;
use OpenColibri\SyliusMondialRelayPlugin\OpenColibriSyliusMondialRelayPlugin;
use OpenColibri\SyliusMondialRelayPlugin\Provider\MondialRelayProvider;
use PHPUnit\Framework\TestCase;
use Setono\SyliusPickupPointPlugin\DependencyInjection\Compiler\RegisterProvidersPass;
use Setono\SyliusPickupPointPlugin\Registry\ProviderRegistry;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class OpenColibriSyliusMondialRelayPluginTest extends TestCase
{
    public function testItRegistersTheProviderInTheSetonoRegistry(): void
    {
        $container = self::container(['brand' => 'BDTEST13', 'private_key' => 'PrivateK', 'limit' => 7]);
        $container->register(ProviderRegistry::class, ProviderRegistry::class)->setPublic(true);
        $container->addCompilerPass(new RegisterProvidersPass());
        $container->getDefinition(MondialRelayProvider::class)->setPublic(true);
        $container->compile();

        self::assertSame(['mondial_relay' => 'Mondial Relay'], $container->getParameter('setono_sylius_pickup_point.providers'));

        $registry = $container->get(ProviderRegistry::class);
        self::assertInstanceOf(ProviderRegistry::class, $registry);
        self::assertTrue($registry->has('mondial_relay'));
    }

    public function testItPassesTheConfigurationToTheClientAndTheProvider(): void
    {
        $container = self::container(['brand' => 'BDTEST13', 'private_key' => 'PrivateK', 'limit' => 7]);

        self::assertSame('BDTEST13', $container->getDefinition(MondialRelayClient::class)->getArgument(1));
        self::assertSame('PrivateK', $container->getDefinition(MondialRelayClient::class)->getArgument(2));
        self::assertSame(7, $container->getDefinition(MondialRelayProvider::class)->getArgument(1));
        self::assertTrue($container->hasAlias(MondialRelayClientInterface::class));
        self::assertSame([5], array_slice($container->getDefinition('opencolibri_sylius_mondial_relay.transport')->getArguments(), 1));
    }

    public function testItRequiresTheBrandAndThePrivateKey(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        self::container([]);
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function container(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());

        $bundle = new OpenColibriSyliusMondialRelayPlugin();
        $extension = $bundle->getContainerExtension();
        self::assertNotNull($extension);

        $container->registerExtension($extension);
        $extension->load([$config], $container);

        return $container;
    }
}
