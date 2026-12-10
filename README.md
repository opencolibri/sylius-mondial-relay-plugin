# Mondial Relay for Sylius

Mondial Relay pickup points ("Points Relais") for Sylius 2. The plugin is a provider of the
[Setono pickup point plugin](https://github.com/Setono/SyliusPickupPointPlugin): Setono renders the pickup point
choice at checkout, validates it and stores it on the shipment; this plugin finds the Mondial Relay points near the
shipping address.

## Requirements

| Plugin | Sylius | PHP  | Setono pickup point plugin |
|--------|--------|------|----------------------------|
| 1.x    | ^2.0   | 8.2+ | ^2.0                       |

The PHP `soap` extension, and a Mondial Relay merchant account: its brand code ("code enseigne") and private key
("clé privée").

## Installation

### Step 1: Install the Setono pickup point plugin

Follow [its installation](https://github.com/Setono/SyliusPickupPointPlugin#installation): routes, the
`ShippingMethod` and `Shipment` resources, the database migration, the validation groups and the assets.

> Until the Setono plugin 2.0 is stable, allow its alpha in your `composer.json`:
> `composer require setono/sylius-pickup-point-plugin:^2.0@alpha`.

### Step 2: Install this plugin

```bash
composer require opencolibri/sylius-mondial-relay-plugin
```

Enable it in `config/bundles.php`, alongside the Setono plugin it requires (their order does not matter):

```php
return [
    // ...
    Setono\SyliusPickupPointPlugin\SetonoSyliusPickupPointPlugin::class => ['all' => true],
    OpenColibri\SyliusMondialRelayPlugin\OpenColibriSyliusMondialRelayPlugin::class => ['all' => true],
];
```

### Step 3: Configure your Mondial Relay account

```yaml
# config/packages/opencolibri_sylius_mondial_relay.yaml
opencolibri_sylius_mondial_relay:
    brand: '%env(MONDIAL_RELAY_BRAND)%'
    private_key: '%env(MONDIAL_RELAY_PRIVATE_KEY)%'
    # limit: 10    # relay points offered at checkout, nearest first (1 to 30)
    # timeout: 5   # seconds to wait for Mondial Relay before showing no relay point
```

```dotenv
# .env.local
MONDIAL_RELAY_BRAND=XXXXXXXX
MONDIAL_RELAY_PRIVATE_KEY=XXXXXXXX
```

### Step 4: Use it on a shipping method

In the admin, edit a shipping method and set its **Pickup point provider** to **Mondial Relay**. The shoppers who
choose it at checkout then pick one of the Mondial Relay points near their shipping address.

Several shipping methods can use pickup points, each with its own provider (Mondial Relay, GLS, PostNord…): each
method shows the points of its provider, and a provider that fails only empties its own list.

## How it works

The plugin calls the `WSI4_PointRelais_Recherche` method of the Mondial Relay SOAP web service (API v1): the REST
API v2 (Connect) has no relay point search. `MondialRelayClientInterface` can also be used on its own, outside the
checkout.

When Mondial Relay cannot be reached or rejects the request (wrong credentials, unknown postal code…), the error is
logged and the checkout shows no relay point for the method, without blocking the other methods.

## Not included yet

Shipment creation and labels (API v2 Connect).

## Development

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse
```
