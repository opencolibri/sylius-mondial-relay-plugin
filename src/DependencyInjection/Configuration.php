<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\DependencyInjection;

use OpenColibri\SyliusMondialRelayPlugin\Client\Transport\SoapTransport;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('opencolibri_sylius_mondial_relay');

        $treeBuilder->getRootNode()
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

        return $treeBuilder;
    }
}
