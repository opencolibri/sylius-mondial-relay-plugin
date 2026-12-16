<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Tests\Unit;

use OpenColibri\SyliusMondialRelayPlugin\Client\MondialRelayClient;
use OpenColibri\SyliusMondialRelayPlugin\Client\MondialRelayClientInterface;
use OpenColibri\SyliusMondialRelayPlugin\Client\Transport\MockTransport;
use OpenColibri\SyliusMondialRelayPlugin\Client\Transport\SoapTransport;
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
        $container->getDefinition('opencolibri_sylius_mondial_relay.provider')->setPublic(true);
        $container->compile();

        self::assertSame(['mondial_relay' => 'Mondial Relay'], $container->getParameter('setono_sylius_pickup_point.providers'));

        $registry = $container->get(ProviderRegistry::class);
        self::assertInstanceOf(ProviderRegistry::class, $registry);
        self::assertTrue($registry->has('mondial_relay'));
    }

    public function testItPassesTheConfigurationToTheClientAndTheProvider(): void
    {
        $container = self::container(['brand' => 'BDTEST13', 'private_key' => 'PrivateK', 'limit' => 7]);

        self::assertSame('BDTEST13', $container->getDefinition('opencolibri_sylius_mondial_relay.client')->getArgument(1));
        self::assertSame('PrivateK', $container->getDefinition('opencolibri_sylius_mondial_relay.client')->getArgument(2));
        self::assertSame(7, $container->getDefinition('opencolibri_sylius_mondial_relay.provider')->getArgument(1));
        self::assertTrue($container->hasAlias(MondialRelayClientInterface::class));
        self::assertSame([5], array_slice($container->getDefinition('opencolibri_sylius_mondial_relay.transport')->getArguments(), 1));
    }

    public function testItPrefixesTheServiceIdsWithTheAliasOfThePlugin(): void
    {
        $container = self::container(['brand' => 'BDTEST13', 'private_key' => 'PrivateK']);

        $services = [
            'opencolibri_sylius_mondial_relay.transport' => SoapTransport::class,
            'opencolibri_sylius_mondial_relay.client' => MondialRelayClient::class,
            'opencolibri_sylius_mondial_relay.provider' => MondialRelayProvider::class,
        ];
        $ids = array_filter(
            array_keys($container->getDefinitions()),
            static fn (string $id): bool => str_starts_with($id, 'opencolibri_sylius_mondial_relay.'),
        );
        self::assertEqualsCanonicalizing(array_keys($services), array_values($ids));

        foreach ($services as $id => $class) {
            self::assertSame($class, $container->getDefinition($id)->getClass());
            self::assertFalse($container->hasAlias($class), sprintf('Only the interfaces are aliased, not the class "%s".', $class));
        }

        self::assertSame('opencolibri_sylius_mondial_relay.client', (string) $container->getAlias(MondialRelayClientInterface::class));
    }

    public function testItRequiresTheBrandAndThePrivateKey(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        self::container([]);
    }

    public function testItNeverPrintsThePrivateKeyWhenTheBrandIsMissing(): void
    {
        try {
            self::container(['private_key' => 'S3cretKey']);
            self::fail('A missing brand should be rejected.');
        } catch (InvalidConfigurationException $e) {
            self::assertStringNotContainsString('S3cretKey', $e->getMessage());
        }
    }

    public function testItCallsTheWebServiceByDefault(): void
    {
        $container = self::container(['brand' => 'BDTEST13', 'private_key' => 'PrivateK']);

        self::assertSame(SoapTransport::class, $container->getDefinition('opencolibri_sylius_mondial_relay.transport')->getClass());
    }

    public function testTheMockNeedsNoCredentials(): void
    {
        $container = self::container(['mock' => true]);

        self::assertSame(MockTransport::class, $container->getDefinition('opencolibri_sylius_mondial_relay.transport')->getClass());
        self::assertSame('', $container->getDefinition('opencolibri_sylius_mondial_relay.client')->getArgument(1));
        self::assertSame('', $container->getDefinition('opencolibri_sylius_mondial_relay.client')->getArgument(2));
    }

    public function testTheMockStillUsesConfiguredCredentials(): void
    {
        // Symfony refuses configured environment variables that no service uses.
        $container = self::container(['brand' => '%env(MONDIAL_RELAY_BRAND)%', 'private_key' => '%env(MONDIAL_RELAY_PRIVATE_KEY)%', 'mock' => true]);

        self::assertSame(MockTransport::class, $container->getDefinition('opencolibri_sylius_mondial_relay.transport')->getClass());
        self::assertSame('%env(MONDIAL_RELAY_BRAND)%', $container->getDefinition('opencolibri_sylius_mondial_relay.client')->getArgument(1));
        self::assertSame('%env(MONDIAL_RELAY_PRIVATE_KEY)%', $container->getDefinition('opencolibri_sylius_mondial_relay.client')->getArgument(2));
    }

    public function testTheMockIsRefusedInProduction(): void
    {
        $this->expectException(\LogicException::class);

        self::container(['mock' => true], 'prod');
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function container(array $config, string $environment = 'test'): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', $environment);

        $extension = (new OpenColibriSyliusMondialRelayPlugin())->getContainerExtension();
        $container->registerExtension($extension);
        $extension->load([$config], $container);

        return $container;
    }
}
