<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\DependencyInjection;

use OpenColibri\SyliusMondialRelayPlugin\Client\MondialRelayClient;
use OpenColibri\SyliusMondialRelayPlugin\Client\MondialRelayClientInterface;
use OpenColibri\SyliusMondialRelayPlugin\Client\Transport\MockTransport;
use OpenColibri\SyliusMondialRelayPlugin\Client\Transport\SoapTransport;
use OpenColibri\SyliusMondialRelayPlugin\Provider\MondialRelayProvider;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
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
        /** @var array{brand: string|null, private_key: string|null, mock: bool, limit: int, wsdl: string, timeout: int} $config */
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
    }

    /**
     * Registers a service under an id prefixed with the alias of the plugin, like the Sylius services. Only the
     * interfaces are aliased to their service, for autowiring: the classes are not.
     *
     * @param class-string $class
     */
    private function register(ContainerBuilder $container, string $id, string $class): Definition
    {
        return $container->register(self::ALIAS . '.' . $id, $class);
    }
}
