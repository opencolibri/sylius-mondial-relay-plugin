<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\DependencyInjection;

use OpenColibri\SyliusMondialRelayPlugin\Client\MondialRelayClient;
use OpenColibri\SyliusMondialRelayPlugin\Client\MondialRelayClientInterface;
use OpenColibri\SyliusMondialRelayPlugin\Client\Transport\SoapTransport;
use OpenColibri\SyliusMondialRelayPlugin\Provider\MondialRelayProvider;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Reference;

final class OpenColibriSyliusMondialRelayExtension extends Extension
{
    public const ALIAS = 'opencolibri_sylius_mondial_relay';

    public function getAlias(): string
    {
        return self::ALIAS;
    }

    public function load(array $configs, ContainerBuilder $container): void
    {
        /** @var array{brand: string, private_key: string, limit: int, wsdl: string, timeout: int} $config */
        $config = $this->processConfiguration(new Configuration(), $configs);

        $container->register('opencolibri_sylius_mondial_relay.transport', SoapTransport::class)
            ->setArguments([$config['wsdl'], $config['timeout']]);

        $container->register(MondialRelayClient::class, MondialRelayClient::class)
            ->setArguments([
                new Reference('opencolibri_sylius_mondial_relay.transport'),
                $config['brand'],
                $config['private_key'],
                new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ]);
        $container->setAlias(MondialRelayClientInterface::class, MondialRelayClient::class);

        $container->register(MondialRelayProvider::class, MondialRelayProvider::class)
            ->setArguments([new Reference(MondialRelayClientInterface::class), $config['limit']])
            ->addTag('setono_sylius_pickup_point.provider', [
                'code' => MondialRelayProvider::CODE,
                'name' => MondialRelayProvider::NAME,
            ]);
    }
}
