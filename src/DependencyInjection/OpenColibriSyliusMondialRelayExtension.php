<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\DependencyInjection;

use OpenColibri\SyliusMondialRelayPlugin\Client\MondialRelayClient;
use OpenColibri\SyliusMondialRelayPlugin\Client\MondialRelayClientInterface;
use OpenColibri\SyliusMondialRelayPlugin\Client\Transport\MockTransport;
use OpenColibri\SyliusMondialRelayPlugin\Client\Transport\SoapTransport;
use OpenColibri\SyliusMondialRelayPlugin\Provider\MondialRelayProvider;
use OpenColibri\SyliusMondialRelayPlugin\Shipment\ConnectShipmentClient;
use OpenColibri\SyliusMondialRelayPlugin\Shipment\MockShipmentClient;
use OpenColibri\SyliusMondialRelayPlugin\Shipment\ShipmentClientInterface;
use OpenColibri\SyliusMondialRelayPlugin\ShippingExport\ExportShipmentListener;
use OpenColibri\SyliusMondialRelayPlugin\ShippingExport\MondialRelayShippingGatewayType;
use OpenColibri\SyliusMondialRelayPlugin\ShippingExport\ShipmentRequestFactory;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Reference;

final class OpenColibriSyliusMondialRelayExtension extends Extension
{
    public const ALIAS = 'opencolibri_sylius_mondial_relay';

    private const SHIPPING_EXPORT_BUNDLE = 'BitBag\\SyliusShippingExportPlugin\\BitBagSyliusShippingExportPlugin';

    public function getAlias(): string
    {
        return self::ALIAS;
    }

    public function load(array $configs, ContainerBuilder $container): void
    {
        /** @var array{brand: string|null, private_key: string|null, mock: bool, limit: int, wsdl: string, timeout: int, labels: array{enabled: bool, login: string|null, password: string|null, customer_id: string|null, sandbox: bool, timeout: int}} $config */
        $config = $this->processConfiguration(new Configuration(), $configs);

        if ($config['mock']) {
            if ('prod' === $container->getParameter('kernel.environment')) {
                throw new \LogicException('The Mondial Relay mock answers with fictional relay points: disable "mock" in the prod environment.');
            }

            $container->register('opencolibri_sylius_mondial_relay.transport', MockTransport::class);
        } else {
            $container->register('opencolibri_sylius_mondial_relay.transport', SoapTransport::class)
                ->setArguments([$config['wsdl'], $config['timeout']]);
        }

        $this->register($container, 'client', MondialRelayClient::class)
            ->setArguments([
                new Reference('opencolibri_sylius_mondial_relay.transport'),
                // Passed even to the mock, which ignores them: Symfony refuses configured environment variables
                // that no service uses.
                $config['brand'] ?? '',
                $config['private_key'] ?? '',
                new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ]);
        $container->setAlias(MondialRelayClientInterface::class, self::ALIAS . '.client');

        $this->register($container, 'provider', MondialRelayProvider::class)
            ->setArguments([new Reference(self::ALIAS . '.client'), $config['limit']])
            ->addTag('setono_sylius_pickup_point.provider', [
                'code' => MondialRelayProvider::CODE,
                'name' => MondialRelayProvider::NAME,
            ]);

        if ($config['labels']['enabled']) {
            $this->loadLabels($config, $container);
        }
    }

    /**
     * @param array{brand: string|null, mock: bool, labels: array{login: string|null, password: string|null, customer_id: string|null, sandbox: bool, timeout: int}} $config
     */
    private function loadLabels(array $config, ContainerBuilder $container): void
    {
        /** @var array<string, class-string> $bundles */
        $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];
        if (!\in_array(self::SHIPPING_EXPORT_BUNDLE, $bundles, true)) {
            throw new \LogicException('The Mondial Relay labels are exported by the BitBag shipping export plugin: install bitbag/shipping-export-plugin and enable its bundle, or disable "labels".');
        }

        $labels = $config['labels'];
        if ($config['mock']) {
            $this->register($container, 'shipment_client', MockShipmentClient::class)
                ->setArguments([$labels['login'], $labels['password'], $labels['customer_id']]);
        } else {
            $this->register($container, 'shipment_client', ConnectShipmentClient::class)
                ->setArguments([
                    $labels['login'],
                    $labels['password'],
                    $labels['customer_id'] ?? $config['brand'],
                    $labels['sandbox'] ? ConnectShipmentClient::SANDBOX_URL : ConnectShipmentClient::PRODUCTION_URL,
                    $labels['timeout'],
                    new Reference('http_client', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                    new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                ]);
        }

        $container->setAlias(ShipmentClientInterface::class, self::ALIAS . '.shipment_client');

        $this->register($container, 'shipping_export.shipment_request_factory', ShipmentRequestFactory::class);

        $this->register($container, 'shipping_export.gateway_type', MondialRelayShippingGatewayType::class)
            ->addTag('form.type')
            ->addTag('bitbag.shipping_gateway_configuration_type', [
                'type' => MondialRelayShippingGatewayType::GATEWAY_CODE,
                'label' => MondialRelayProvider::NAME,
            ]);

        $this->register($container, 'shipping_export.export_shipment_listener', ExportShipmentListener::class)
            ->setArguments([
                new Reference(self::ALIAS . '.shipment_client'),
                new Reference(self::ALIAS . '.shipping_export.shipment_request_factory'),
                new Reference('bitbag.manager.shipping_export'),
                new Reference('filesystem'),
                new Reference('request_stack'),
                '%bitbag.shipping_labels_path%',
                new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ])
            ->addTag('kernel.event_listener', ['event' => 'bitbag.shipping_export.export_shipment']);
    }

    /**
     * Registers a service under an id prefixed with the alias of the plugin, like the Sylius services, and aliases its
     * class to it.
     *
     * @param class-string $class
     */
    private function register(ContainerBuilder $container, string $id, string $class): Definition
    {
        $id = self::ALIAS . '.' . $id;
        $container->setAlias($class, $id);

        return $container->register($id, $class);
    }
}
