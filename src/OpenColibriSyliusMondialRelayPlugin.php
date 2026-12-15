<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin;

use OpenColibri\SyliusMondialRelayPlugin\DependencyInjection\OpenColibriSyliusMondialRelayExtension;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\HttpKernel\Bundle\Bundle;

final class OpenColibriSyliusMondialRelayPlugin extends Bundle
{
    public function getContainerExtension(): ExtensionInterface
    {
        // The alias "opencolibri_sylius_mondial_relay" does not follow the class name ("open_colibri_…"), which the
        // parent method would refuse.
        return new OpenColibriSyliusMondialRelayExtension();
    }

    public function getPath(): string
    {
        // The translations of the labels feature live in translations/, at the root of the package.
        return \dirname(__DIR__);
    }
}
