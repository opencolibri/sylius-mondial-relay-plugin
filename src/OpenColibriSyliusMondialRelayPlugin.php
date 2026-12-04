<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin;

use OpenColibri\SyliusMondialRelayPlugin\Client\MondialRelayClient;
use OpenColibri\SyliusMondialRelayPlugin\Client\MondialRelayClientInterface;
use OpenColibri\SyliusMondialRelayPlugin\Client\Transport\SoapTransport;
use OpenColibri\SyliusMondialRelayPlugin\Provider\MondialRelayProvider;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class OpenColibriSyliusMondialRelayPlugin extends AbstractBundle
{
    protected string $extensionAlias = 'opencolibri_sylius_mondial_relay';

    public function configure(DefinitionConfigurator $definition): void
    {
        $rootNode = $definition->rootNode();
        if (!$rootNode instanceof ArrayNodeDefinition) {
            throw new \LogicException('The root node of the configuration must be an array node.');
        }

        $rootNode
            ->children()
                ->scalarNode('brand')
                    ->info('Your Mondial Relay brand code ("code enseigne"), e.g. %env(MONDIAL_RELAY_BRAND)%')
                    ->isRequired()
                    ->cannotBeEmpty()
                ->end()
                ->scalarNode('private_key')
                    ->info('The private key of your brand ("clé privée"), e.g. %env(MONDIAL_RELAY_PRIVATE_KEY)%')
                    ->isRequired()
                    ->cannotBeEmpty()
                ->end()
                ->integerNode('limit')
                    ->info('How many relay points to offer at checkout, nearest first')
                    ->defaultValue(10)
                    ->min(1)
                    ->max(30)
                ->end()
                ->scalarNode('wsdl')
                    ->info('The WSDL of the Mondial Relay web service')
                    ->defaultValue(SoapTransport::DEFAULT_WSDL)
                    ->cannotBeEmpty()
                ->end()
                ->integerNode('timeout')
                    ->info('Seconds to wait for the web service before giving up (the checkout then shows no relay point)')
                    ->defaultValue(5)
                    ->min(1)
                ->end()
            ->end()
        ;
    }

    /**
     * @param array{brand: string, private_key: string, limit: int, wsdl: string, timeout: int} $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $services = $container->services();

        $services->set('opencolibri_sylius_mondial_relay.transport', SoapTransport::class)
            ->args([$config['wsdl'], $config['timeout']]);

        $services->set(MondialRelayClient::class)
            ->args([
                new Reference('opencolibri_sylius_mondial_relay.transport'),
                $config['brand'],
                $config['private_key'],
                new Reference('logger', ContainerBuilder::NULL_ON_INVALID_REFERENCE),
            ]);
        $services->alias(MondialRelayClientInterface::class, MondialRelayClient::class);

        $services->set(MondialRelayProvider::class)
            ->args([new Reference(MondialRelayClientInterface::class), $config['limit']])
            ->tag('setono_sylius_pickup_point.provider', [
                'code' => MondialRelayProvider::CODE,
                'name' => MondialRelayProvider::NAME,
            ]);
    }
}
