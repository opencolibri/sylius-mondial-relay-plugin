<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\DependencyInjection;

use OpenColibri\SyliusMondialRelayPlugin\Client\Transport\SoapTransport;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;

final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('opencolibri_sylius_mondial_relay');

        $treeBuilder->getRootNode()
            ->validate()
                ->ifTrue(static fn (array $config): bool => true !== ($config['mock'] ?? false)
                    && (null === ($config['brand'] ?? null) || null === ($config['private_key'] ?? null)))
                // Never echo the configured values: the message would print the private key.
                ->then(static fn (): never => throw new InvalidConfigurationException(
                    'Configure the "brand" and "private_key" of your Mondial Relay account, or enable "mock".',
                ))
            ->end()
            ->validate()
                ->ifTrue(static function (array $config): bool {
                    $labels = \is_array($config['labels'] ?? null) ? $config['labels'] : [];

                    return true !== ($config['mock'] ?? false)
                        && true === ($labels['enabled'] ?? false)
                        && (null === ($labels['login'] ?? null) || null === ($labels['password'] ?? null));
                })
                ->then(static fn (): never => throw new InvalidConfigurationException(
                    'Configure the "login" and "password" of the Mondial Relay shipment API under "labels", or enable "mock".',
                ))
            ->end()
            ->children()
                ->scalarNode('brand')
                    ->info('Your Mondial Relay brand code ("code enseigne"), e.g. %env(MONDIAL_RELAY_BRAND)%')
                    ->defaultNull()
                    ->cannotBeEmpty()
                ->end()
                ->scalarNode('private_key')
                    ->info('The private key of your brand ("clé privée"), e.g. %env(MONDIAL_RELAY_PRIVATE_KEY)%')
                    ->defaultNull()
                    ->cannotBeEmpty()
                ->end()
                ->booleanNode('mock')
                    ->info('Answer with fixed fictional relay points instead of calling Mondial Relay, without credentials: for tests, demos and local development, never in production')
                    ->defaultFalse()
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
                ->arrayNode('labels')
                    ->info('Shipments and PDF labels through the Mondial Relay shipment API (v2, "Connect"), exported from the admin by the BitBag shipping export plugin, which must be installed')
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('login')
                            ->info('The login of the shipment API, e.g. %env(MONDIAL_RELAY_API_LOGIN)%: generate it in Connect, under "Configuration des API", for "API V2.0"')
                            ->defaultNull()
                            ->cannotBeEmpty()
                        ->end()
                        ->scalarNode('password')
                            ->info('The password of the shipment API, e.g. %env(MONDIAL_RELAY_API_PASSWORD)%')
                            ->defaultNull()
                            ->cannotBeEmpty()
                        ->end()
                        ->scalarNode('customer_id')
                            ->info('The customer id of the shipment API, the brand code by default')
                            ->defaultNull()
                        ->end()
                        ->booleanNode('sandbox')
                            ->info('Register the shipments in the Mondial Relay test environment (sandbox), with its own credentials')
                            ->defaultFalse()
                        ->end()
                        ->integerNode('timeout')
                            ->info('Seconds to wait for the shipment API')
                            ->defaultValue(10)
                            ->min(1)
                        ->end()
                    ->end()
                ->end()
            ->end()
        ;

        return $treeBuilder;
    }
}
