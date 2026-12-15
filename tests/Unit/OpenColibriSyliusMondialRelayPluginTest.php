<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Tests\Unit;

use BitBag\SyliusShippingExportPlugin\BitBagSyliusShippingExportPlugin;
use OpenColibri\SyliusMondialRelayPlugin\Client\MondialRelayClient;
use OpenColibri\SyliusMondialRelayPlugin\Client\MondialRelayClientInterface;
use OpenColibri\SyliusMondialRelayPlugin\Client\Transport\MockTransport;
use OpenColibri\SyliusMondialRelayPlugin\Client\Transport\SoapTransport;
use OpenColibri\SyliusMondialRelayPlugin\OpenColibriSyliusMondialRelayPlugin;
use OpenColibri\SyliusMondialRelayPlugin\Provider\MondialRelayProvider;
use OpenColibri\SyliusMondialRelayPlugin\Shipment\ConnectShipmentClient;
use OpenColibri\SyliusMondialRelayPlugin\Shipment\MockShipmentClient;
use OpenColibri\SyliusMondialRelayPlugin\Shipment\ShipmentClientInterface;
use OpenColibri\SyliusMondialRelayPlugin\ShippingExport\ExportShipmentListener;
use OpenColibri\SyliusMondialRelayPlugin\ShippingExport\MondialRelayShippingGatewayType;
use OpenColibri\SyliusMondialRelayPlugin\ShippingExport\ShipmentRequestFactory;
use PHPUnit\Framework\TestCase;
use Setono\SyliusPickupPointPlugin\DependencyInjection\Compiler\RegisterProvidersPass;
use Setono\SyliusPickupPointPlugin\Registry\ProviderRegistry;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class OpenColibriSyliusMondialRelayPluginTest extends TestCase
{
    private const WITH_SHIPPING_EXPORT = ['BitBagSyliusShippingExportPlugin' => BitBagSyliusShippingExportPlugin::class];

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
        $container = self::container([
            'brand' => 'BDTEST13',
            'private_key' => 'PrivateK',
            'labels' => ['login' => 'api@example.com', 'password' => 'S3cret'],
        ], bundles: self::WITH_SHIPPING_EXPORT);

        $services = [
            'opencolibri_sylius_mondial_relay.transport' => SoapTransport::class,
            'opencolibri_sylius_mondial_relay.client' => MondialRelayClient::class,
            'opencolibri_sylius_mondial_relay.provider' => MondialRelayProvider::class,
            'opencolibri_sylius_mondial_relay.shipment_client' => ConnectShipmentClient::class,
            'opencolibri_sylius_mondial_relay.shipping_export.shipment_request_factory' => ShipmentRequestFactory::class,
            'opencolibri_sylius_mondial_relay.shipping_export.gateway_type' => MondialRelayShippingGatewayType::class,
            'opencolibri_sylius_mondial_relay.shipping_export.export_shipment_listener' => ExportShipmentListener::class,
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
        self::assertSame('opencolibri_sylius_mondial_relay.shipment_client', (string) $container->getAlias(ShipmentClientInterface::class));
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

    public function testTheLabelsAreOptional(): void
    {
        $container = self::container(['brand' => 'BDTEST13', 'private_key' => 'PrivateK'], bundles: self::WITH_SHIPPING_EXPORT);

        self::assertFalse($container->has(ShipmentClientInterface::class));
        self::assertFalse($container->has('opencolibri_sylius_mondial_relay.shipping_export.export_shipment_listener'));
        self::assertFalse($container->has('opencolibri_sylius_mondial_relay.shipping_export.gateway_type'));
    }

    public function testTheLabelsNeedTheShippingExportPlugin(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('bitbag/shipping-export-plugin');

        self::container(['brand' => 'BDTEST13', 'private_key' => 'PrivateK', 'labels' => ['login' => 'api@example.com', 'password' => 'S3cret']]);
    }

    public function testTheLabelsNeedTheApiCredentials(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        self::container(['brand' => 'BDTEST13', 'private_key' => 'PrivateK', 'labels' => ['enabled' => true]], bundles: self::WITH_SHIPPING_EXPORT);
    }

    public function testItRegistersTheShippingGatewayOfTheLabels(): void
    {
        $container = self::container([
            'brand' => 'BDTEST13',
            'private_key' => 'PrivateK',
            'labels' => ['login' => 'api@example.com', 'password' => 'S3cret', 'sandbox' => true],
        ], bundles: self::WITH_SHIPPING_EXPORT);

        $client = $container->getDefinition('opencolibri_sylius_mondial_relay.shipment_client');
        self::assertSame(ConnectShipmentClient::class, $client->getClass());
        self::assertSame(['api@example.com', 'S3cret', 'BDTEST13', ConnectShipmentClient::SANDBOX_URL, 10], \array_slice($client->getArguments(), 0, 5), 'The customer id is the brand code by default.');

        self::assertSame(
            [['type' => 'mondial_relay', 'label' => 'Mondial Relay']],
            $container->getDefinition('opencolibri_sylius_mondial_relay.shipping_export.gateway_type')->getTag('bitbag.shipping_gateway_configuration_type'),
        );
        self::assertSame(
            [['event' => 'bitbag.shipping_export.export_shipment']],
            $container->getDefinition('opencolibri_sylius_mondial_relay.shipping_export.export_shipment_listener')->getTag('kernel.event_listener'),
        );
    }

    public function testTheLabelsUseTheProductionApiWithTheirOwnCustomerId(): void
    {
        $container = self::container([
            'brand' => 'BDTEST13',
            'private_key' => 'PrivateK',
            'labels' => ['login' => 'api@example.com', 'password' => 'S3cret', 'customer_id' => 'CC123456'],
        ], bundles: self::WITH_SHIPPING_EXPORT);

        $arguments = $container->getDefinition('opencolibri_sylius_mondial_relay.shipment_client')->getArguments();
        self::assertSame('CC123456', $arguments[2]);
        self::assertSame(ConnectShipmentClient::PRODUCTION_URL, $arguments[3]);
    }

    public function testTheMockLabelsNeedNoCredentials(): void
    {
        $container = self::container(['mock' => true, 'labels' => ['enabled' => true]], bundles: self::WITH_SHIPPING_EXPORT);

        self::assertSame(MockShipmentClient::class, $container->getDefinition('opencolibri_sylius_mondial_relay.shipment_client')->getClass());
    }

    /**
     * @param array<string, mixed>        $config
     * @param array<string, class-string> $bundles
     */
    private static function container(array $config, string $environment = 'test', array $bundles = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', $environment);
        $container->setParameter('kernel.bundles', $bundles);

        $extension = (new OpenColibriSyliusMondialRelayPlugin())->getContainerExtension();
        $container->registerExtension($extension);
        $extension->load([$config], $container);

        return $container;
    }
}
