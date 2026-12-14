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
            ->end()
        ;

        return $treeBuilder;
    }
}
